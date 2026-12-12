<?php

namespace App\Services\Systempos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * المرحلة 4: الطلبات المفتوحة في المحل (فاتورة بحالة open حتى التسليم)
 * - reserve  حجز قطعة لعميل (201): تُخصم من المخزون فوراً (لا تُباع أونلاين) + reserved_qty، عربون اختياري (59)
 * - later    ادفع الآن واستلم لاحقاً / استلام من المحل (199): دفع كامل أو جزئي (عربون)، تُخصم من المخزون، الباقي عند الاستلام
 * - special  طلب خاص بعربون (101): منتج غير متوفر أو غير موجود أصلاً (سطر حر)، يُخصم من المخزون عند التسليم
 * - delivery بيع في المحل مع توصيل (200): عنوان + رسوم توصيل + مندوب (pos_couriers)، يُخصم من المخزون فوراً، الباقي عند التسليم
 * - quote    عرض سعر (86): بدون مخزون ولا دفع، يتحول لفاتورة (أو حجز) لاحقاً، صلاحية حتى due_date
 * الإيراد يُحسب عند التسليم (completed_at)، والعربون التزام على المحل حتى ذلك (Reports::deposits).
 */
class Orders
{
    public const RESERVING = ['reserve', 'later', 'delivery'];

    public const PICKUP = ['waiting' => 'بانتظار التجهيز', 'ready' => 'جاهز للاستلام', 'delivered' => 'تم التسليم'];

    public static function create(array $in, array $ctx): int
    {
        $kind = (string) ($in['kind'] ?? '');
        isset(Sales::KINDS[$kind]) && $kind !== 'sale' || throw ValidationException::withMessages(['kind' => 'نوع غير صحيح.']);
        if (! empty($in['client_ref']) && ($dup = DB::table('pos_sales')->where('client_ref', $in['client_ref'])->value('id'))) {
            return (int) $dup;
        }
        $cfg = PosConfig::get();

        return DB::transaction(function () use ($in, $ctx, $kind, $cfg) {
            $items = array_values(array_filter($in['items'] ?? [], fn ($i) => ! empty($i['variant_id'])));
            $custom = $kind === 'special' || $kind === 'quote' ? array_values(array_filter($in['items'] ?? [], fn ($i) => empty($i['variant_id']) && trim((string) ($i['name'] ?? '')) !== '')) : [];
            if (! $items && ! $custom) {
                throw ValidationException::withMessages(['items' => 'الفاتورة فارغة.']);
            }
            $b = $items ? Sales::build(['items' => $items, 'discount' => 0] + $in, $ctx + ['supervisor' => $ctx['supervisor'] ?? false], in_array($kind, self::RESERVING, true))
                : ['lines' => [], 'subtotal' => 0.0, 'discount' => 0.0, 'rounding' => 0.0, 'total' => 0.0, 'cost' => 0.0, 'below' => [], 'list_total' => 0.0, 'saved' => 0.0];
            foreach ($custom as $k => $c) {
                $qty = max(1, (int) ($c['qty'] ?? 1));
                $price = round(max(0, (float) ($c['price'] ?? 0)), 3);
                $b['lines'][] = ['product_id' => null, 'variant_id' => null, 'name' => mb_substr(trim($c['name']), 0, 190), 'variant_name' => null, 'sku' => null, 'qty' => $qty,
                    'list_price' => $price, 'unit_price' => $price, 'unit_cost' => isset($c['cost']) && $c['cost'] !== '' ? round((float) $c['cost'], 3) : null, 'discount' => 0,
                    'line_total' => round($price * $qty, 3), 'is_service' => false, 'note' => isset($c['note']) ? mb_substr((string) $c['note'], 0, 200) : null];
            }
            // الإجمالي مع الخصم والتوصيل (الخصم يُطبّق على الكل)
            $subtotal = round(array_sum(array_column($b['lines'], 'line_total')), 3);
            $discount = round(min($subtotal, max(0, (float) ($in['discount'] ?? 0))), 3);
            if ($discount > 0 && trim((string) ($in['discount_reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['discount_reason' => 'اكتب سبب الخصم.']);
            }
            $courier = null;
            if ($kind === 'delivery' && ! empty($in['courier_id'])) {
                $courier = DB::table('pos_couriers')->where('id', (int) $in['courier_id'])->where('is_active', true)->first()
                    ?? throw ValidationException::withMessages(['courier_id' => 'المندوب غير موجود.']);
            }
            $fee = $kind === 'delivery' ? round(max(0, (float) ($in['delivery_fee'] ?? ($courier->fee ?? 0))), 3) : 0.0;
            $pre = round($subtotal - $discount, 3);
            $goods = PosConfig::round($pre, $cfg);
            $total = round($goods + $fee, 3);

            $cust = Sales::customer($in['customer']['phone'] ?? null, $in['customer']['name'] ?? null);
            if (! $cust && $kind !== 'quote') {
                throw ValidationException::withMessages(['customer.phone' => 'اكتب رقم جوال العميل.']);
            }
            $delivery = null;
            if ($kind === 'delivery') {
                $d = $in['delivery'] ?? [];
                trim((string) ($d['address'] ?? '')) !== '' || throw ValidationException::withMessages(['delivery.address' => 'اكتب عنوان التوصيل.']);
                $delivery = array_filter(['address' => mb_substr(trim($d['address']), 0, 300), 'area' => mb_substr(trim((string) ($d['area'] ?? '')), 0, 100) ?: null,
                    'phone' => Sales::phone($d['phone'] ?? null) ?? $cust->phone, 'slot' => mb_substr(trim((string) ($d['slot'] ?? '')), 0, 60) ?: null,
                    'notes' => mb_substr(trim((string) ($d['notes'] ?? '')), 0, 300) ?: null], fn ($v) => $v !== null);
            }
            $pays = ['pays' => [], 'paid' => 0.0, 'change' => 0.0, 'due' => $total];
            if ($kind !== 'quote') {
                $pays = Sales::payments(array_filter($in['payments'] ?? [], fn ($p) => ($p['method'] ?? '') !== 'credit'), $total, false, true);
            }
            $shift = Sales::shift($ctx);
            $now = now();
            $id = DB::table('pos_sales')->insertGetId([
                'status' => 'open', 'kind' => $kind, 'customer_id' => $cust->id ?? null, 'customer_name' => $cust->name ?? (trim((string) ($in['customer']['name'] ?? '')) ?: null),
                'customer_phone' => $cust->phone ?? null, 'pos_user_id' => $ctx['pos_user_id'] ?? null, 'admin_id' => $ctx['admin_id'] ?? null, 'shift_id' => $shift,
                'register' => $ctx['register'] ?? 'main', 'subtotal' => $subtotal, 'discount' => $discount, 'discount_reason' => ($in['discount_reason'] ?? null) ?: null,
                'rounding' => round($goods - $pre, 3), 'total' => $total, 'paid' => $pays['paid'], 'change_given' => $pays['change'],
                'cost_total' => round(array_sum(array_map(fn ($l) => ($l['unit_cost'] ?? 0) * $l['qty'], $b['lines'])), 3),
                'due_date' => ! empty($in['due_date']) ? substr((string) $in['due_date'], 0, 10) : ($kind === 'quote' ? now('Asia/Kuwait')->addDays(7)->toDateString() : null),
                'pickup_status' => $kind === 'quote' ? null : 'waiting', 'courier_id' => $courier->id ?? null, 'delivery' => $delivery ? json_encode($delivery, JSON_UNESCAPED_UNICODE) : null, 'delivery_fee' => $fee,
                'note' => isset($in['note']) ? mb_substr((string) $in['note'], 0, 500) : null, 'lang' => ($in['lang'] ?? 'ar') === 'en' ? 'en' : 'ar',
                'receipt_key' => Str::lower(Str::random(24)), 'client_ref' => ($in['client_ref'] ?? null) ?: null,
                'meta' => json_encode(['below_cost' => $b['below'], 'list_total' => $b['list_total']], JSON_UNESCAPED_UNICODE),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $num = $kind === 'quote' ? 'QT-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT) : Sales::assignNumber($id);
            if ($kind === 'quote') {
                DB::table('pos_sales')->where('id', $id)->update(['number' => $num]);
            }
            $lines = $b['lines'];
            if ($kind !== 'quote') {
                Sales::sellSerials($id, $lines, false);
            }
            DB::table('pos_sale_items')->insert(Sales::itemRows($id, $lines));
            if (in_array($kind, self::RESERVING, true)) {
                Sales::moveStock($b['lines'], -1, 'reserve', $id, $num, $ctx['admin_id'] ?? null);
                self::reserved($b['lines'], 1);
            }
            Sales::recordPayments($id, $pays['pays'], $ctx, $shift, 'deposit', $num);
            Sales::activity($kind === 'quote' ? 'quote' : 'reserve', 'sale', $id, ['number' => $num, 'kind' => $kind, 'total' => $total, 'paid' => $pays['paid']], $ctx);

            return $id;
        });
    }

    /** المحجوز للعملاء (198) */
    public static function reserved(iterable $lines, int $sign): void
    {
        foreach ($lines as $l) {
            $l = (array) $l;
            if (empty($l['variant_id']) || ! empty($l['is_service'])) {
                continue;
            }
            $q = (int) $l['qty'] - (int) ($l['returned_qty'] ?? 0);
            if ($q <= 0) {
                continue;
            }
            $sign > 0 ? DB::table('product_variants')->where('id', $l['variant_id'])->increment('reserved_qty', $q)
                : DB::table('product_variants')->where('id', $l['variant_id'])->update(['reserved_qty' => DB::raw('GREATEST(CAST(reserved_qty AS SIGNED) - '.$q.', 0)')]);
        }
    }

    /** دفعة إضافية (عربون) على طلب مفتوح */
    public static function deposit(int $id, array $payments, array $ctx): float
    {
        return DB::transaction(function () use ($id, $payments, $ctx) {
            $s = self::open($id);
            $s->kind !== 'quote' || abort(422, 'عرض السعر لا يقبل دفعات. حوّله لفاتورة أو حجز.');
            $left = round((float) $s->total - (float) $s->paid, 3);
            $left > 0 || abort(422, 'المبلغ مدفوع بالكامل.');
            $p = Sales::payments($payments, $left, false, true);
            Sales::recordPayments($id, $p['pays'], $ctx, Sales::shift($ctx), 'deposit', $s->number);
            DB::table('pos_sales')->where('id', $id)->update(['paid' => DB::raw('paid + '.$p['paid']), 'change_given' => DB::raw('change_given + '.$p['change']), 'updated_at' => now()]);
            Sales::activity('deposit', 'sale', $id, ['amount' => $p['paid']], $ctx);

            return $p['paid'];
        });
    }

    /** جاهز للاستلام (+ رسالة واتساب للعميل) */
    public static function ready(int $id, array $ctx): object
    {
        $s = self::open($id);
        $s->kind !== 'quote' || abort(422, 'عرض السعر لا يُجهَّز.');
        DB::table('pos_sales')->where('id', $id)->update(['pickup_status' => 'ready', 'ready_at' => now(), 'updated_at' => now()]);
        Sales::activity('ready', 'sale', $id, ['number' => $s->number], $ctx);

        return $s;
    }

    /**
     * التسليم = إتمام الفاتورة: يُحصَّل الباقي (أو آجل للعميل)، والطلب الخاص يُخصم من المخزون الآن، وتنتقل للإيراد بتاريخ اليوم
     */
    public static function deliver(int $id, array $payments, array $ctx, bool $allowCredit = false, bool $courierCash = false): void
    {
        DB::transaction(function () use ($id, $payments, $ctx, $allowCredit, $courierCash) {
            $s = self::open($id);
            $s->kind !== 'quote' || abort(422, 'حوّل عرض السعر لفاتورة أولاً.');
            $left = round((float) $s->total - (float) $s->paid, 3);
            $p = ['pays' => [], 'paid' => 0.0, 'change' => 0.0, 'due' => 0.0];
            if ($left > 0.0005) {
                $p = Sales::payments($payments, $left, $allowCredit && $s->customer_id && PosConfig::get()['sell']['credit']);
            }
            $lines = DB::table('pos_sale_items')->where('sale_id', $id)->get()->map(fn ($l) => (array) $l)->all();
            if ($s->kind === 'special') {
                // كل بند مربوط بمنتج يُخصم الآن (يجب أن يكون وصل للمخزون)
                foreach ($lines as &$l) {
                    if ($l['variant_id'] && $l['unit_cost'] === null) {
                        $l['unit_cost'] = DB::table('product_variants')->where('id', $l['variant_id'])->value('cost');
                        DB::table('pos_sale_items')->where('id', $l['id'])->update(['unit_cost' => $l['unit_cost']]);
                    }
                }
                unset($l);
                Sales::moveStock($lines, -1, 'pos_sale', $id, $s->number, $ctx['admin_id'] ?? null);
            } else {
                self::reserved($lines, -1);
            }
            // الكاش الذي حصّله المندوب عند الباب لا يدخل الدرج إلا عند تسوية المندوب (139)
            if ($courierCash && $s->courier_id) {
                $p['pays'] = array_map(fn ($x) => $x['method'] === 'cash' ? ['method' => 'courier', 'tendered' => null] + $x : $x, $p['pays']);
            }
            $shift = Sales::shift($ctx);
            Sales::recordPayments($id, $p['pays'], $ctx, $shift, 'payment', $s->number);
            if ($p['due'] > 0) {
                DB::table('pos_sale_payments')->insert(['sale_id' => $id, 'method' => 'credit', 'amount' => $p['due'], 'fee' => 0, 'shift_id' => $shift,
                    'pos_user_id' => $ctx['pos_user_id'] ?? null, 'admin_id' => $ctx['admin_id'] ?? null, 'kind' => 'payment', 'created_at' => now()]);
            }
            DB::table('pos_sales')->where('id', $id)->update([
                'status' => 'completed', 'pickup_status' => 'delivered', 'delivered_at' => now(), 'completed_at' => now(), 'shift_id' => $shift,
                'paid' => DB::raw('paid + '.$p['paid']), 'change_given' => DB::raw('change_given + '.$p['change']),
                'cost_total' => round(array_sum(array_map(fn ($l) => ((float) ($l['unit_cost'] ?? 0)) * $l['qty'], $lines)), 3), 'updated_at' => now(),
            ]);
            Sales::activity('deliver', 'sale', $id, ['number' => $s->number, 'amount' => $p['paid'], 'credit' => $p['due']], $ctx);
        });
    }

    /** بعد تحويل عرض السعر لفاتورة/حجز */
    public static function markConverted(int $quoteId, int $toId): void
    {
        $q = DB::table('pos_sales')->where('id', $quoteId)->where('kind', 'quote')->first();
        if (! $q) {
            return;
        }
        $meta = json_decode((string) $q->meta, true) ?: [];
        $meta['converted_to'] = ['id' => $toId, 'number' => DB::table('pos_sales')->where('id', $toId)->value('number')];
        DB::table('pos_sales')->where('id', $quoteId)->update(['meta' => json_encode($meta, JSON_UNESCAPED_UNICODE), 'pickup_status' => 'delivered', 'updated_at' => now()]);
        $to = json_decode((string) DB::table('pos_sales')->where('id', $toId)->value('meta'), true) ?: [];
        $to['converted_from'] = ['id' => $quoteId, 'number' => $q->number];
        DB::table('pos_sales')->where('id', $toId)->update(['meta' => json_encode($to, JSON_UNESCAPED_UNICODE)]);
    }

    private static function open(int $id): object
    {
        $s = DB::table('pos_sales')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الطلب غير موجود.');
        $s->status === 'open' || abort(422, 'هذا الطلب ليس مفتوحاً.');

        return $s;
    }
}
