<?php

namespace App\Services\Systempos;

use App\Services\Apns;
use App\Services\External;
use App\Services\ProductOptions;
use App\Services\Settings;
use App\Services\WhatsApp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * البيع في المحل (المرحلة 3): حساب الفاتورة، الدفع، خصم المخزون، الحسابات، الإلغاء، تحصيل الآجل، العملاء، التنبيهات.
 * يُستخدم من SaleController (الويب وتطبيق الآيفون بنفس المنطق).
 *
 * $ctx: ['admin_id' => ?int, 'pos_user_id' => ?int, 'supervisor' => bool, 'register' => string, 'ip' => ?string]
 */
class Sales
{
    public const METHODS = ['cash' => 'كاش', 'knet' => 'كي نت', 'card' => 'بطاقة', 'bank' => 'تحويل بنكي', 'link' => 'رابط دفع', 'credit' => 'آجل', 'cod' => 'عند الاستلام'];

    /** طرق «غير مدفوعة»: مبلغها دين على العميل (الآجل، والدفع عند الاستلام) */
    public const DUE_METHODS = ['credit', 'cod'];

    public const KINDS = ['sale' => 'بيع'];

    /** الجوال بصيغة دولية بدون +: 8 أرقام = الكويت */
    public static function phone(?string $p): ?string
    {
        $d = preg_replace('/\D/', '', (string) $p);
        if ($d === '') {
            return null;
        }
        $d = str_starts_with($d, '00') ? substr($d, 2) : $d;
        if (strlen($d) === 8) {
            $d = '965'.$d;
        }

        return strlen($d) >= 8 && strlen($d) <= 15 ? $d : null;
    }

    /** سعر البيع في المحل = نفس سعر المتجر */
    public static function price(object $v, ?array $cfg = null): float
    {
        return round((float) $v->price, 3);
    }

    /** المتغيرات مع بيانات المنتج (للبحث والمسح والبيع) */
    public static function variants()
    {
        return DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('product_images as im', fn ($j) => $j->on('im.product_id', '=', 'p.id')
                ->whereRaw('im.id = (select id from product_images where product_id = p.id order by sort_order, id limit 1)'));
    }

    public const VARIANT_COLS = ['v.id as variant_id', 'v.product_id', 'p.name_ar', 'p.name_en', 'v.name_ar as variant_name', 'v.sku', 'v.barcode', 'v.price',
        'v.compare_at_price', 'v.cost', 'v.stock_qty', 'v.low_stock_threshold', 'v.is_active', 'p.is_service', 'p.is_visible', 'p.category_id', 'im.url as image',
        'p.track_serial', 'p.warranty_months'];

    public static function variantRow(object $r, bool $seesCost, ?array $cfg = null): array
    {
        $out = [
            'variant_id' => (int) $r->variant_id, 'product_id' => (int) $r->product_id, 'name' => $r->name_ar, 'name_en' => $r->name_en,
            'variant' => $r->variant_name, 'sku' => $r->sku, 'barcode' => $r->barcode,
            'price' => self::price($r, $cfg), 'web_price' => (float) $r->price, 'compare_at' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
            'stock' => (int) $r->stock_qty, 'low_stock' => (int) $r->low_stock_threshold, 'is_service' => (bool) $r->is_service,
            'is_visible' => (bool) $r->is_visible, 'image' => $r->image ? ltrim($r->image, '/') : null,
            'track_serial' => (bool) ($r->track_serial ?? false), 'warranty_months' => $r->warranty_months ?? null,
        ];
        // منتج خارجي: بدون تكلفة، والكمية فقط «متوفر» أو «متوقف»
        if (! empty($r->is_external)) {
            $out['is_external'] = true;
            $r->cost = null;
        }
        $out['min_price'] = $r->cost !== null ? (float) $r->cost : null;   // للتحقق من البيع بخسارة في الواجهة
        if ($seesCost) {
            $out['cost'] = $r->cost !== null ? (float) $r->cost : null;
        } else {
            unset($out['min_price']);
        }

        return $out;
    }

    /** بحث ذكي (185): يتجاهل الهمزات والتاء المربوطة والألف المقصورة، وكل كلمة تكفي في أي مكان من الاسم/SKU/الباركود */
    public static function search($q, string $text): void
    {
        $norm = fn (string $col) => "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER({$col}),'أ','ا'),'إ','ا'),'آ','ا'),'ة','ه'),'ى','ي'),'ـ','')";
        $words = array_filter(preg_split('/\s+/u', mb_strtolower(trim($text))));
        foreach (array_slice($words, 0, 6) as $w) {
            $w = strtr($w, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ـ' => '']);
            $like = '%'.addcslashes($w, '%_\\').'%';
            $q->where(fn ($x) => $x->whereRaw($norm('p.name_ar').' LIKE ?', [$like])->orWhereRaw($norm("COALESCE(p.name_en,'')").' LIKE ?', [$like])
                ->orWhereRaw($norm("COALESCE(v.name_ar,'')").' LIKE ?', [$like])->orWhere('v.sku', 'like', $like)->orWhere('v.barcode', 'like', $like)
                ->when(\App\Support\Has::column('products', 'used_serials'), fn ($y) => $y->orWhere('p.used_serials', 'like', $like)));
        }
    }

    /** VARIANT_COLS + علامة «منتج خارجي» */
    public static function cols(): array
    {
        return [...self::VARIANT_COLS, External::col()];
    }

    /** أعمدة شاشة البيع: VARIANT_COLS + بيانات الجهاز المستعمل (إن وُجدت الأعمدة) */
    public static function sellCols(): array
    {
        return \App\Support\Has::column('products', 'is_used') ? [...self::cols(), 'p.is_used', 'p.used_ram', 'p.used_serials'] : self::cols();
    }

    /**
     * يضيف used {ram, serials المتاحة} لصفوف الأجهزة المستعملة (المتاحة = المسجلة − المباعة في pos_serials).
     *
     * @param  array<int, array>  $rows  ناتج variantRow
     * @param  iterable  $raw  الصفوف الأصلية (sellCols)
     */
    public static function withUsed(array $rows, iterable $raw): array
    {
        $used = collect($raw)->filter(fn ($r) => ! empty($r->is_used))->keyBy('variant_id');
        if ($used->isEmpty()) {
            return $rows;
        }
        $sold = \App\Support\Has::table('pos_serials') ? DB::table('pos_serials')->whereIn('product_id', $used->pluck('product_id'))->where('status', 'sold')
            ->get(['product_id', 'serial'])->groupBy('product_id')->map(fn ($g) => $g->pluck('serial')->all()) : collect();
        foreach ($rows as &$row) {
            if ($r = $used[$row['variant_id']] ?? null) {
                $all = array_values(array_filter(explode("\n", (string) $r->used_serials)));
                $row['used'] = ['ram' => $r->used_ram, 'serials' => array_values(array_diff($all, $sold[$r->product_id] ?? []))];
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * شاشة البيع ?group=1: بطاقة واحدة للمنتج بكل خياراته (ألوان، سعات…) والكاشير يحدد الخيار عند البيع.
     * منتج بخيار واحد = صفه كما هو في القائمة العادية. المنتج بأكثر من خيار: variant_id = null (لا يُباع بدون اختيار)،
     * stock = المجموع، price = أقل سعر متوفر و from = الأسعار تختلف، و
     * options {groups [{name, type c|t, vals [{id, t, c?, image?}]}], variants [صف كامل + key مثل v1-v11], match (الخيار الوحيد المطابق للبحث)|null}.
     * منتج قديم بمقاسات نقطة البيع (بدون option_key) ← مجموعة واحدة «الخيار» بأسماء الخيارات.
     *
     * @param  \Illuminate\Database\Query\Builder  $q  variants() بعد الفلاتر
     */
    public static function grouped($q, int $page, int $per, bool $sees, array $cfg, bool $searching): array
    {
        $ids = (clone $q)->groupBy('v.product_id')->orderByRaw('MIN(v.stock_qty = 0 AND p.is_service = 0)')->orderByRaw('MAX(p.updated_at) DESC')->orderByDesc('v.product_id')
            ->forPage($page, $per)->pluck('v.product_id')->all();
        if (! $ids) {
            return [];
        }
        $on = ProductOptions::enabled();
        $raw = self::variants()->where('v.is_active', true)->whereIn('v.product_id', $ids)->orderBy('v.sort_order')->orderBy('v.id')
            ->get([...self::sellCols(), 'v.sort_order', 'v.id', ...($on ? ['v.option_key', 'p.options'] : [])]);
        $rows = collect(self::withUsed($raw->map(fn ($r) => self::variantRow($r, $sees, $cfg))->all(), $raw))->keyBy('variant_id');
        $by = $raw->groupBy('product_id');
        $multi = $by->filter(fn ($g) => $g->count() > 1)->keys()->all();
        $pics = $multi && $on ? DB::table('product_images')->whereIn('product_id', $multi)->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url', 'option_value'])->groupBy('product_id') : collect();
        $hits = $searching && $multi ? (clone $q)->whereIn('v.product_id', $multi)->get(['v.id', 'v.product_id'])->groupBy('product_id') : collect();

        return array_values(array_filter(array_map(function ($pid) use ($by, $rows, $pics, $hits) {
            $vs = $by[$pid] ?? collect();
            if ($vs->count() < 2) {
                return $vs->isEmpty() ? null : $rows[$vs[0]->variant_id];
            }
            $o = ProductOptions::decode($vs[0]->options ?? null);
            $keyed = $o && $vs->every(fn ($v) => count(explode('-', (string) $v->option_key)) === count($o['groups']));
            $img = $pics[$pid] ?? collect();
            if ($keyed) {
                $used = $vs->flatMap(fn ($v) => explode('-', $v->option_key))->flip();
                $groups = array_map(fn ($g) => ['name' => $g['name'], 'type' => $g['type'], 'vals' => array_values(array_map(
                    fn ($x) => $x + (($u = $img->firstWhere('option_value', $x['id'])) ? ['image' => ltrim($u->url, '/')] : []),
                    array_filter($g['vals'], fn ($x) => isset($used[$x['id']]))))], $o['groups']);
            } else {
                $groups = [['name' => 'الخيار', 'type' => 't', 'vals' => $vs->map(fn ($v) => ['id' => (string) $v->variant_id, 't' => $v->variant_name ?: ($v->sku ?: $v->name_ar)])->all()]];
            }
            $list = $vs->map(function ($v) use ($rows, $keyed, $img) {
                $r = $rows[$v->variant_id];
                $u = $keyed ? ProductOptions::imageOf($img, $v->option_key) : null;

                return ['key' => $keyed ? $v->option_key : (string) $v->variant_id, 'image' => $u ? ltrim($u, '/') : $r['image']] + $r;
            })->values();
            $can = $list->filter(fn ($r) => $r['is_service'] || $r['stock'] > 0);
            $can = $can->isEmpty() ? $list : $can;
            $hit = $hits[$pid] ?? collect();
            $first = $rows[$vs[0]->variant_id];
            unset($first['cost'], $first['min_price'], $first['used']);

            return array_merge($first, [
                'variant_id' => null, 'variant' => null, 'sku' => null, 'barcode' => null, 'compare_at' => null,
                'price' => $can->min('price'), 'web_price' => $can->min('web_price'), 'from' => $can->min('price') !== $can->max('price'), 'stock' => $list->sum(fn ($r) => max(0, $r['stock'])),
                'options' => ['groups' => $groups, 'variants' => $list->all(), 'match' => $hit->count() === 1 ? (int) $hit[0]->id : null],
            ]);
        }, $ids)));
    }

    /** يجد عميل المحل بالجوال أو ينشئه (190). عملاء المحل منفصلون تماماً عن حسابات المتجر (customers) */
    public static function customer(?string $phone, ?string $name = null, ?string $address = null): ?object
    {
        $address = $address !== null ? (mb_substr(trim($address), 0, 500) ?: null) : null;
        $ph = self::phone($phone);
        if (! $ph) {
            return null;
        }
        $c = DB::table('pos_customers')->where('phone', $ph)->first();
        $name = $name !== null ? trim($name) : null;
        if (! $c) {
            $id = DB::table('pos_customers')->insertGetId(['phone' => $ph, 'name' => $name ?: null, 'address' => $address, 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('pos_customers')->find($id);
        }
        if ($name && $name !== $c->name) {
            DB::table('pos_customers')->where('id', $c->id)->update(['name' => $name, 'updated_at' => now()]);
            $c->name = $name;
        }
        if ($address && $address !== ($c->address ?? null)) {
            DB::table('pos_customers')->where('id', $c->id)->update(['address' => $address, 'updated_at' => now()]);
            $c->address = $address;
        }

        return $c;
    }

    /**
     * يحسب بنود الفاتورة والإجمالي من القاعدة (لا يُعتمد على أسعار الواجهة إلا كتعديل مسموح بسبب)
     *
     * @return array{lines: array, subtotal: float, discount: float, rounding: float, total: float, cost: float, below: array, list_total: float}
     */
    public static function build(array $in, array $ctx, bool $checkStock = true): array
    {
        $cfg = PosConfig::get();
        $items = $in['items'] ?? [];
        if (! $items) {
            throw ValidationException::withMessages(['items' => 'الفاتورة فارغة.']);
        }
        $ids = array_map(fn ($i) => (int) ($i['variant_id'] ?? 0), $items);
        $vs = self::variants()->whereIn('v.id', $ids)->get(self::cols())->keyBy('variant_id');
        $lines = [];
        $need = [];
        $below = [];
        $hasDiscount = false;
        foreach ($items as $k => $i) {
            $v = $vs[(int) ($i['variant_id'] ?? 0)] ?? throw ValidationException::withMessages(["items.$k" => 'منتج غير موجود في الفاتورة.']);
            $qty = (int) ($i['qty'] ?? 0);
            if ($qty < 1 || $qty > 100000) {
                throw ValidationException::withMessages(["items.$k" => 'كمية غير صحيحة: '.$v->name_ar]);
            }
            $list = self::price($v, $cfg);
            $unit = isset($i['price']) && $i['price'] !== '' && $i['price'] !== null ? round(max(0, (float) $i['price']), 3) : $list;
            $ld = round(max(0, (float) ($i['discount'] ?? 0)), 3);
            $lt = round($unit * $qty - $ld, 3);
            if ($lt < 0) {
                throw ValidationException::withMessages(["items.$k" => 'الخصم أكبر من قيمة السطر: '.$v->name_ar]);
            }
            if ($unit < $list || $ld > 0) {
                $hasDiscount = true;
            }
            $ext = (bool) $v->is_external;
            if ($ext && $checkStock && (int) $v->stock_qty <= 0) {
                throw ValidationException::withMessages(['items' => 'غير متوفر للبيع: '.$v->name_ar]);
            }
            $cost = $v->cost !== null && ! $ext ? (float) $v->cost : null;
            if ($cost !== null && ! $v->is_service && $lt / $qty + 0.0005 < $cost) {
                $below[] = ['name' => $v->name_ar, 'price' => round($lt / $qty, 3), 'cost' => $cost];
            }
            if (! $v->is_service && ! $ext) {
                $need[$v->variant_id] = ($need[$v->variant_id] ?? 0) + $qty;
            }
            $lines[] = [
                'product_id' => $v->product_id, 'variant_id' => $v->variant_id, 'name' => $v->name_ar, 'variant_name' => $v->variant_name, 'sku' => $v->sku,
                'qty' => $qty, 'list_price' => $list, 'unit_price' => $unit, 'unit_cost' => $cost, 'discount' => $ld, 'line_total' => $lt,
                'is_service' => (bool) $v->is_service, 'note' => isset($i['note']) ? mb_substr((string) $i['note'], 0, 200) : null,
                // الضمان (21): من تاريخ البيع + مدة ضمان المنتج
                'warranty_until' => $v->warranty_months ? now('Asia/Kuwait')->addMonths((int) $v->warranty_months)->toDateString() : null,
                'serials' => null,
                '_stock' => (int) $v->stock_qty, '_serials' => array_values(array_filter(array_map(fn ($x) => trim((string) $x), (array) ($i['serials'] ?? [])), fn ($x) => $x !== '')),
                '_track' => (bool) $v->track_serial,
            ] + (External::enabled() ? ['is_external' => $ext] : []);
        }
        if ($checkStock) {
            foreach ($need as $vid => $q) {
                $v = $vs[$vid];
                if ($q > (int) $v->stock_qty) {
                    throw ValidationException::withMessages(['items' => "الكمية غير كافية: {$v->name_ar} (المتوفر ".(int) $v->stock_qty.')'])->status(422);
                }
            }
        }
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 3);
        $discount = round(max(0, (float) ($in['discount'] ?? 0)), 3);
        if ($discount > $subtotal) {
            throw ValidationException::withMessages(['discount' => 'الخصم أكبر من الإجمالي.']);
        }
        if (($discount > 0 || $hasDiscount) && trim((string) ($in['discount_reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['discount_reason' => 'اكتب سبب الخصم.']);
        }
        // خصم الفاتورة يوزَّع على البنود في فحص الخسارة
        if ($discount > 0 && $subtotal > 0) {
            $f = ($subtotal - $discount) / $subtotal;
            $below = [];
            foreach ($lines as $l) {
                if ($l['unit_cost'] !== null && ! $l['is_service'] && $l['line_total'] * $f / $l['qty'] + 0.0005 < $l['unit_cost']) {
                    $below[] = ['name' => $l['name'], 'price' => round($l['line_total'] * $f / $l['qty'], 3), 'cost' => $l['unit_cost']];
                }
            }
        }
        if ($below && $cfg['below_cost'] === 'block' && ! (($in['override'] ?? false) && ($ctx['supervisor'] ?? false))) {
            throw ValidationException::withMessages(['below_cost' => 'لا يمكن البيع بأقل من التكلفة: '.implode('، ', array_column($below, 'name')).(($ctx['supervisor'] ?? false) ? ' — فعّل «تجاوز» للمتابعة.' : ' — يحتاج موافقة المدير.')]);
        }
        $pre = round($subtotal - $discount, 3);
        $total = PosConfig::round($pre, $cfg);
        $listTotal = round(array_sum(array_map(fn ($l) => $l['list_price'] * $l['qty'], $lines)), 3);

        return ['lines' => $lines, 'subtotal' => $subtotal, 'discount' => $discount, 'rounding' => round($total - $pre, 3), 'total' => $total,
            'cost' => round(array_sum(array_map(fn ($l) => ($l['unit_cost'] ?? 0) * $l['qty'], $lines)), 3), 'below' => $below, 'list_total' => $listTotal,
            'saved' => round($listTotal - $total, 3)];
    }

    /** يحلل الدفعات: [method, amount (المطبّق), tendered, change] + الآجل */
    public static function payments(array $raw, float $total, bool $allowCredit, bool $allowPartial = false, bool $hasCustomer = false): array
    {
        $pays = [];
        $credit = false;
        $cod = false;
        foreach ($raw as $k => $p) {
            $m = (string) ($p['method'] ?? '');
            if (! isset(self::METHODS[$m])) {
                throw ValidationException::withMessages(["payments.$k" => 'طريقة دفع غير معروفة.']);
            }
            if ($m === 'credit' || $m === 'cod') {
                $credit = true;
                $cod = $cod || $m === 'cod';

                continue;
            }
            $a = round((float) ($p['amount'] ?? 0), 3);
            if ($a < 0) {
                throw ValidationException::withMessages(["payments.$k" => 'مبلغ غير صحيح.']);
            }
            if ($a > 0) {
                $pays[] = ['method' => $m, 'amount' => $a, 'tendered' => $m === 'cash' ? $a : null, 'ref' => isset($p['ref']) ? mb_substr((string) $p['ref'], 0, 60) : null];
            }
        }
        $sum = round(array_sum(array_column($pays, 'amount')), 3);
        $change = 0.0;
        if ($sum > $total) {
            $over = round($sum - $total, 3);
            $cashIdx = array_key_last(array_filter($pays, fn ($p) => $p['method'] === 'cash'));
            if ($cashIdx === null || $pays[$cashIdx]['amount'] < $over) {
                throw ValidationException::withMessages(['payments' => 'المبلغ المدفوع بالبطاقة أكبر من الإجمالي.']);
            }
            $pays[$cashIdx]['amount'] = round($pays[$cashIdx]['amount'] - $over, 3);
            $change = $over;
            $sum = $total;
        }
        $due = round($total - $sum, 3);
        if ($due > 0.0005 && ! $credit && ! $allowPartial) {
            throw ValidationException::withMessages(['payments' => 'المدفوع أقل من الإجمالي. الباقي: '.number_format($due, 3)]);
        }
        if ($due > 0.0005 && $cod && ! $hasCustomer) {
            throw ValidationException::withMessages(['payments' => 'الدفع عند الاستلام يحتاج اختيار العميل (رقم الجوال).']);
        }
        if ($due > 0.0005 && $credit && ! $cod && ! $allowCredit) {
            throw ValidationException::withMessages(['payments' => 'البيع بالآجل يحتاج اختيار العميل (رقم الجوال).']);
        }

        return ['due_method' => $cod ? 'cod' : 'credit', 'pays' => array_values(array_filter($pays, fn ($p) => $p['amount'] > 0 || $p['method'] === 'cash' && $p['tendered'] > 0)), 'paid' => $sum, 'change' => $change, 'due' => max(0, $due)];
    }

    /** يسجّل الدفعات (pos_sale_payments + pos_ledger) */
    public static function recordPayments(int $saleId, array $pays, array $ctx, string $kind = 'payment', ?string $number = null): void
    {
        $cfg = PosConfig::get();
        foreach ($pays as $p) {
            if ($p['amount'] == 0) {
                continue;
            }
            $acc = Money::accountFor($p['method']);
            $fee = $kind === 'refund' ? 0 : PosConfig::fee($p['method'], (float) $p['amount'], $cfg);
            DB::table('pos_sale_payments')->insert([
                'sale_id' => $saleId, 'method' => $p['method'], 'amount' => $p['amount'], 'tendered' => $p['tendered'] ?? null, 'fee' => $fee,
                'account_id' => $acc, 'pos_user_id' => $ctx['pos_user_id'] ?? null, 'admin_id' => $ctx['admin_id'] ?? null,
                'ref' => $p['ref'] ?? null, 'kind' => $kind, 'created_at' => now(),
            ]);
            $type = ['payment' => 'sale', 'debt' => 'debt_payment', 'deposit' => 'deposit', 'refund' => 'refund'][$kind] ?? 'sale';
            Money::entry($acc, (float) $p['amount'], $type, 'sale', $saleId, trim(Money::TYPES[$type].' '.($number ?? '')), null, $ctx['admin_id'] ?? null);
        }
    }

    /** رقم الفاتورة التسلسلي بدون فجوات (165) */
    public static function assignNumber(int $saleId): string
    {
        $seq = (int) DB::table('pos_sales')->whereNotNull('seq')->lockForUpdate()->max('seq') + 1;
        $num = 'INV-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
        DB::table('pos_sales')->where('id', $saleId)->update(['seq' => $seq, 'number' => $num]);

        return $num;
    }

    /** يخصم/يرجع مخزون بنود فاتورة */
    public static function moveStock(array $lines, int $sign, string $type, int $saleId, ?string $number, ?int $adminId): void
    {
        foreach ($lines as $l) {
            if (! empty($l['is_service']) || ! empty($l['is_external']) || ! $l['variant_id'] || External::variant((int) $l['variant_id'])) {
                continue;
            }
            $q = (int) $l['qty'];
            if ($q <= 0) {
                continue;
            }
            $l['variant_id'] = \App\Services\ProductOptions::home((int) $l['variant_id']);   // خياراته أُوقفت: الكمية على صف المنتج
            if ($sign < 0) {
                $ok = DB::table('product_variants')->where('id', $l['variant_id'])->where('stock_qty', '>=', $q)->decrement('stock_qty', $q);
                if (! $ok) {
                    throw ValidationException::withMessages(['items' => 'الكمية غير كافية: '.$l['name']]);
                }
            } else {
                DB::table('product_variants')->where('id', $l['variant_id'])->increment('stock_qty', $q);
            }
            Inventory::log((int) $l['variant_id'], $sign * $q, $type, 'sale', $saleId, $number, $l['unit_cost'] ?? null, $adminId);
        }
    }

    /**
     * إتمام فاتورة بيع (31، 50–53، 60، 62، 64، 165، 188)
     * $in: items[], discount, discount_reason, override, customer{phone,name}, payments[], note, lang, held_id, client_ref, kind
     */
    public static function complete(array $in, array $ctx): int
    {
        if (! empty($in['client_ref']) && ($dup = DB::table('pos_sales')->where('client_ref', $in['client_ref'])->value('id'))) {
            return (int) $dup;   // نفس الفاتورة أُرسلت مرتين (انقطاع الإنترنت) — لا تُسجَّل مرتين
        }
        $cfg = PosConfig::get();

        return DB::transaction(function () use ($in, $ctx, $cfg) {
            $b = self::build($in, $ctx);
            // «عند الاستلام» مع توصيل: رسوم التوصيل على العميل تُضاف للإجمالي، وأجرة المندوب تُحفظ للأرباح فقط
            $dlv = self::delivery($in);
            if ($dlv['delivery_fee']) {
                $b['total'] = round($b['total'] + $dlv['delivery_fee'], 3);
            }
            $cust = self::customer($in['customer']['phone'] ?? null, $in['customer']['name'] ?? null, $in['customer']['address'] ?? null);
            // «غير مدفوع» من شاشة الدفع (unpaid) يسمح بالدين على العميل حتى لو خيار الآجل مخفي
            $p = self::payments($in['payments'] ?? [], $b['total'], ! empty($in['unpaid']) || ((bool) $cust && $cfg['sell']['credit']), false, (bool) $cust || ! empty($in['unpaid']));
            $now = now();
            $row = [
                'status' => 'completed', 'kind' => 'sale', 'customer_id' => $cust->id ?? null, 'customer_name' => $cust->name ?? (trim((string) ($in['customer']['name'] ?? '')) ?: null),
                'customer_phone' => $cust->phone ?? null, 'customer_address' => $cust->address ?? null, 'pos_user_id' => $ctx['pos_user_id'] ?? null, 'admin_id' => $ctx['admin_id'] ?? null,
                'register' => $ctx['register'] ?? 'main',
                'subtotal' => $b['subtotal'], 'discount' => $b['discount'], 'discount_reason' => ($in['discount_reason'] ?? null) ?: null, 'rounding' => $b['rounding'],
                'total' => $b['total'], 'paid' => $p['paid'], 'change_given' => $p['change'], 'cost_total' => $b['cost'],
                'note' => isset($in['note']) ? mb_substr((string) $in['note'], 0, 500) : null, 'lang' => in_array($in['lang'] ?? 'ar', ['ar', 'en'], true) ? ($in['lang'] ?? 'ar') : 'ar',
                'receipt_key' => Str::lower(Str::random(24)), 'client_ref' => ($in['client_ref'] ?? null) ?: null,
                'meta' => json_encode(['saved' => $b['saved'], 'below_cost' => $b['below'], 'list_total' => $b['list_total']], JSON_UNESCAPED_UNICODE),
                'completed_at' => $now, 'updated_at' => $now,
            ] + (\App\Support\Has::column('pos_sales', 'delivery_fee') ? $dlv : []);
            if (! empty($in['held_id']) && ($held = DB::table('pos_sales')->where('id', $in['held_id'])->where('status', 'held')->lockForUpdate()->first())) {
                DB::table('pos_sales')->where('id', $held->id)->update($row);
                DB::table('pos_sale_items')->where('sale_id', $held->id)->delete();
                $id = (int) $held->id;
            } else {
                $id = DB::table('pos_sales')->insertGetId($row + ['created_at' => $now]);
            }
            $num = self::assignNumber($id);
            self::sellSerials($id, $b['lines'], true);
            DB::table('pos_sale_items')->insert(self::itemRows($id, $b['lines']));
            self::moveStock($b['lines'], -1, 'pos_sale', $id, $num, $ctx['admin_id'] ?? null);
            self::recordPayments($id, $p['pays'], $ctx, 'payment', $num);
            if ($p['due'] > 0) {
                DB::table('pos_sale_payments')->insert(['sale_id' => $id, 'method' => $p['due_method'], 'amount' => $p['due'], 'fee' => 0,
                    'pos_user_id' => $ctx['pos_user_id'] ?? null, 'admin_id' => $ctx['admin_id'] ?? null, 'kind' => 'payment', 'created_at' => now()]);
            } elseif (! empty($in['cod'])) {
                // «عند الاستلام + مدفوع»: علامة بمبلغ صفر حتى تظهر في فلتر «عند الاستلام»
                DB::table('pos_sale_payments')->insert(['sale_id' => $id, 'method' => 'cod', 'amount' => 0, 'fee' => 0,
                    'pos_user_id' => $ctx['pos_user_id'] ?? null, 'admin_id' => $ctx['admin_id'] ?? null, 'kind' => 'payment', 'created_at' => now()]);
            }
            self::activity('sale', 'sale', $id, ['number' => $num, 'total' => $b['total'], 'discount' => $b['discount'], 'credit' => $p['due']], $ctx);
            self::afterSale($id, $num, $b, $p, $in, $ctx, $cfg);

            return $id;
        });
    }

    /**
     * التوصيل في فاتورة المحل (فقط مع «عند الاستلام»): delivery {fee: رسوم على العميل, cost: أجرة المندوب على المحل}.
     * الأجرة الفارغة تُؤخذ من الإعدادات (DeliveryCost::courier) وقت البيع، فتغيير الإعدادات لا يغيّر الفواتير القديمة.
     */
    public static function delivery(array $in): array
    {
        $d = $in['delivery'] ?? null;
        if (empty($in['cod']) || ! is_array($d) || empty($d['enabled'])) {
            return ['delivery_fee' => null, 'delivery_cost' => null];
        }
        $num = function ($v, string $field) {
            if ($v === null || $v === '') {
                return null;
            }
            if (! is_numeric($v) || $v < 0 || $v > 10000) {
                throw ValidationException::withMessages([$field => 'المبلغ غير صحيح.']);
            }

            return round((float) $v, 3);
        };
        $fee = $num($d['fee'] ?? null, 'delivery.fee') ?? 0.0;
        $cost = array_key_exists('cost', $d) ? $num($d['cost'], 'delivery.cost') : null;

        return ['delivery_fee' => $fee, 'delivery_cost' => $cost ?? \App\Services\DeliveryCost::courier() ?? 0.0];
    }

    /** صفوف pos_sale_items بدون الحقول المؤقتة (_stock, _serials, _track) */
    public static function itemRows(int $saleId, array $lines): array
    {
        // أعمدة موحدة لكل الأسطر (السطر المخصص لا يملك ضماناً/أرقاماً تسلسلية) حتى يقبلها insert الجماعي
        return array_map(fn ($l) => array_diff_key($l, ['_stock' => 1, '_serials' => 1, '_track' => 1]) + ['sale_id' => $saleId, 'serials' => null, 'warranty_until' => null], $lines);
    }

    /**
     * الأرقام التسلسلية (20): المنتج الذي يتطلبها يحتاج رقماً لكل قطعة. الرقم المسجّل في المخزون يصبح «مباعاً»،
     * والرقم غير المسجّل (بضاعة قديمة قبل التفعيل) يُسجَّل مباشرة كمباع. تُحفظ في سطر الفاتورة مع تاريخ نهاية الضمان.
     */
    public static function sellSerials(int $saleId, array &$lines, bool $require): void
    {
        foreach ($lines as $k => &$l) {
            $sn = $l['_serials'] ?? [];
            if (! $sn && ! ($require && ($l['_track'] ?? false))) {
                continue;
            }
            if ($require && ($l['_track'] ?? false) && count($sn) !== (int) $l['qty']) {
                throw ValidationException::withMessages(["items.$k.serials" => "اكتب الرقم التسلسلي لكل قطعة: {$l['name']} ({$l['qty']})"]);
            }
            if (count($sn) !== count(array_unique($sn)) || count($sn) > (int) $l['qty']) {
                throw ValidationException::withMessages(["items.$k.serials" => "أرقام تسلسلية مكررة أو أكثر من الكمية: {$l['name']}"]);
            }
            // يقبل أي رقم/IMEI: لو كان مسجلاً على فاتورة قديمة ينتقل لهذه الفاتورة (طلب المالك)
            foreach ($sn as $x) {
                DB::table('pos_serials')->updateOrInsert(['product_id' => $l['product_id'], 'serial' => $x], [
                    'variant_id' => $l['variant_id'], 'status' => 'sold', 'sale_id' => $saleId, 'sold_at' => now(), 'warranty_until' => $l['warranty_until'],
                ] + self::noOrder() + [
                    'updated_at' => now(), 'created_at' => DB::raw('COALESCE(created_at, NOW())'),
                ]);
            }
            $l['serials'] = json_encode($sn, JSON_UNESCAPED_UNICODE);
        }
        unset($l);
    }

    /**
     * يحرّر أرقاماً تسلسلية (إلغاء/حذف فاتورة/مرتجع): المسجّل عند البيع يُحذف من القاعدة،
     * والمستلم من فاتورة شراء يرجع «في المخزون» — فيُقبل الرقم نفسه في بيعة جديدة.
     */
    public static function releaseSerials($query): void
    {
        if (! \App\Support\Has::table('pos_serials')) {
            return;
        }
        (clone $query)->whereNull('purchase_id')->delete();
        (clone $query)->whereNotNull('purchase_id')->update(['status' => 'in_stock', 'sale_id' => null, 'sold_at' => null, 'warranty_until' => null, 'updated_at' => now()] + self::noOrder());
    }

    /**
     * تنظيف إجباري للأرقام التسلسلية/الضمان: أي رقم فاتورته محذوفة أو ملغاة أو مرتجع
     * يُحذف (لو سُجّل عند البيع) أو يرجع «في المخزون» (لو مستلم من فاتورة شراء موجودة).
     */
    /** @return array{order_id?: null} فك ربط الرقم بطلب المتجر (لو العمود موجود) */
    private static function noOrder(): array
    {
        return \App\Support\Has::column('pos_serials', 'order_id') ? ['order_id' => null] : [];
    }

    public static function pruneSerials(): int
    {
        if (! \App\Support\Has::table('pos_serials')) {
            return 0;
        }
        // المباع في طلب أونلاين قائم (غير ملغي/مسترجع) سليم — App\Services\OrderSerials
        $byOrder = \App\Support\Has::column('pos_serials', 'order_id');
        $bad = fn () => DB::table('pos_serials')->where(fn ($w) => $w->where('status', 'returned')
            ->orWhere(fn ($x) => $x->where('status', 'sold')->where(fn ($y) => $y->whereNull('sale_id')
                ->orWhereNotExists(fn ($z) => $z->from('pos_sales as s')->whereColumn('s.id', 'pos_serials.sale_id')->where('s.status', 'completed')))
                ->when($byOrder, fn ($y) => $y->whereNot(fn ($z) => $z->whereNull('sale_id')->whereExists(fn ($e) => $e->from('orders as o')->whereColumn('o.id', 'pos_serials.order_id')
                    ->whereNotIn('o.status', ['cancelled', 'refunded'])))))
            ->orWhere(fn ($x) => $x->where('status', 'in_stock')->whereNull('purchase_id')));
        $hasPurchase = fn ($q) => $q->whereNotNull('purchase_id')->whereExists(fn ($z) => $z->from('pos_purchases as pu')->whereColumn('pu.id', 'pos_serials.purchase_id'));
        $n = $bad()->where(fn ($w) => $w->whereNull('purchase_id')->orWhereNotExists(fn ($z) => $z->from('pos_purchases as pu')->whereColumn('pu.id', 'pos_serials.purchase_id')))->delete();
        $n += $hasPurchase($bad())->where('status', '!=', 'in_stock')->update(['status' => 'in_stock', 'sale_id' => null, 'sold_at' => null, 'warranty_until' => null, 'updated_at' => now()] + self::noOrder());

        return $n;
    }

    /** تنبيه المالك (132) وإشعار البيعة (144) */
    private static function afterSale(int $id, string $num, array $b, array $p, array $in, array $ctx, array $cfg): void
    {
        $al = $cfg['alerts'];
        $who = self::who($ctx);
        $pct = $b['list_total'] > 0 ? ($b['list_total'] - $b['total']) / $b['list_total'] * 100 : 0;
        if ($al['discount_pct'] > 0 && $pct >= (float) $al['discount_pct'] && $b['list_total'] - $b['total'] > 0.001) {
            self::alert('خصم كبير '.round($pct).'%', "{$who} — فاتورة {$num}: خصم ".number_format($b['list_total'] - $b['total'], 3).' د.ك. السبب: '.($in['discount_reason'] ?? '-'), $id, $ctx, 'discount');
        }
        if ($b['below'] && $al['below_cost']) {
            self::alert('بيع بأقل من التكلفة', "{$who} — فاتورة {$num}: ".implode('، ', array_column($b['below'], 'name')), $id, $ctx, 'below_cost');
        }
        if ($al['sale_push']) {
            $mx = self::METHODS;
            $methods = implode(' + ', array_map(fn ($x) => $mx[$x['method']] ?? $x['method'], $p['pays'])).($p['due'] > 0 ? ' + آجل' : '');
            Apns::later('pos_sale', 'بيعة في المحل: '.number_format($b['total'], 3).' د.ك', "{$num} · {$methods} · {$who}", ['sale_id' => $id], $ctx['admin_id'] ?? null, ['owner', 'manager']);
        }
    }

    /** اسم البائع (الكاشير أو حساب المدير) */
    public static function who(array $ctx): string
    {
        if (! empty($ctx['pos_user_id'])) {
            return (string) DB::table('pos_users')->where('id', $ctx['pos_user_id'])->value('name');
        }

        return (string) DB::table('admins')->where('id', $ctx['admin_id'] ?? 0)->value('name');
    }

    /** سجل العمليات (131) */
    public static function activity(string $action, ?string $refType, ?int $refId, array $details, array $ctx, bool $alert = false): void
    {
        DB::table('pos_activity')->insert([
            'pos_user_id' => $ctx['pos_user_id'] ?? null, 'admin_id' => $ctx['admin_id'] ?? null, 'action' => $action, 'ref_type' => $refType, 'ref_id' => $refId,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'alert' => $alert, 'ip' => $ctx['ip'] ?? null, 'created_at' => now(),
        ]);
    }

    /** تنبيه المالك: إشعار الآيفون + واتساب اختياري (132) */
    public static function alert(string $title, string $body, ?int $saleId, array $ctx, string $kind): void
    {
        self::activity('alert.'.$kind, $saleId ? 'sale' : null, $saleId, ['title' => $title, 'body' => $body], $ctx, true);
        Apns::later('pos_alert', '⚠️ '.$title, $body, ['sale_id' => $saleId, 'kind' => $kind], null, ['owner']);
        if (PosConfig::get()['alerts']['whatsapp']) {
            $nums = app(Settings::class)->get('notifications')['merchant_numbers'];
            dispatch(function () use ($nums, $title, $body) {
                $wa = app(WhatsApp::class);
                foreach ($nums as $n) {
                    $wa->sendText($n, "⚠️ {$title}\n{$body}");
                }
            })->afterResponse();
        }
    }

    /** إلغاء فاتورة (164): لا تُحذف أبداً — ترجع البضاعة والمبالغ وتبقى ظاهرة «ملغاة» مع السبب */
    public static function void(int $id, string $reason, array $ctx): void
    {
        DB::transaction(function () use ($id, $reason, $ctx) {
            $s = DB::table('pos_sales')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الفاتورة غير موجودة.');
            $s->status === 'completed' || abort(422, 'لا يمكن إلغاء هذه الفاتورة.');
            PosConfig::locked(self::kwDate($s->completed_at ?: $s->created_at)) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
            $lines = DB::table('pos_sale_items')->where('sale_id', $id)->get()->map(fn ($l) => ['variant_id' => $l->variant_id, 'qty' => $l->qty - $l->returned_qty,
                'is_service' => $l->is_service, 'is_external' => $l->is_external ?? false, 'name' => $l->name, 'unit_cost' => $l->unit_cost])->all();
            if ($s->status === 'completed') {
                self::moveStock($lines, 1, 'pos_void', $id, $s->number, $ctx['admin_id'] ?? null);
            }
            // المبالغ المحصّلة ترجع للعميل (حركة سالبة بنفس الطريقة)
            $paid = DB::table('pos_sale_payments')->where('sale_id', $id)->whereNotIn('method', self::DUE_METHODS)->groupBy('method')->selectRaw('method, SUM(amount) as a')->pluck('a', 'method');
            $refunds = [];
            foreach ($paid as $m => $a) {
                if ((float) $a > 0) {
                    $refunds[] = ['method' => $m, 'amount' => -round((float) $a, 3)];
                }
            }
            self::recordPayments($id, $refunds, $ctx, 'refund', $s->number);
            DB::table('pos_ledger')->where('ref_type', 'sale')->where('ref_id', $id)->where('type', 'refund')->update(['type' => 'sale_void']);
            self::releaseSerials(DB::table('pos_serials')->where('sale_id', $id));
            DB::table('pos_sales')->where('id', $id)->update(['status' => 'void', 'void_reason' => mb_substr($reason, 0, 300), 'voided_by' => $ctx['admin_id'] ?? null,
                'voided_at' => now(), 'updated_at' => now()]);
            self::activity('void', 'sale', $id, ['number' => $s->number, 'total' => (float) $s->total, 'reason' => $reason], $ctx, true);
            if (PosConfig::get()['alerts']['void']) {
                self::alert('إلغاء فاتورة '.$s->number, self::who($ctx).': '.number_format((float) $s->total, 3).' د.ك — السبب: '.$reason, $id, $ctx, 'void');
            }
        });
    }

    /** تاريخ الفاتورة بتوقيت الكويت (الأوقات محفوظة UTC) — لقفل الشهر: فاتورة 1 الشهر قبل 3 الفجر كانت تُحسب على الشهر السابق */
    public static function kwDate(?string $at): ?string
    {
        return $at ? \Illuminate\Support\Carbon::parse($at, 'UTC')->setTimezone('Asia/Kuwait')->toDateString() : null;
    }

    /**
     * حذف فاتورة نهائياً «من جذورها» (المالك): كأنها لم تكن.
     * يعكس صافي حركات المخزون المسجّلة عليها (بيع، إلغاء، مرتجع، تالف) ثم يحذفها، ويحذف الدفعات وقيود الحسابات،
     * ويرجع الأرقام التسلسلية للمخزون، ثم يحذف الفاتورة وأصنافها. يبقى سطر واحد في سجل النشاط.
     */
    public static function destroy(int $id, array $ctx): string
    {
        return DB::transaction(function () use ($id, $ctx) {
            $s = DB::table('pos_sales')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الفاتورة غير موجودة.');
            PosConfig::locked(self::kwDate($s->completed_at ?: $s->created_at)) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
            $num = $s->number ?: ('#'.$s->id);
            $mv = DB::table('pos_stock_movements')->where('ref_type', 'sale')->where('ref_id', $id);
            // قطع أُلغيت أو رُجّعت والمنتج خارجي (بدون حركة): كميته كُتبت من جديد بعدها، فلا ترجع مرة ثانية
            $gave = External::own(DB::table('pos_sale_items as i'), 'i')->where('i.sale_id', $id)->whereNotNull('i.variant_id')->where('i.is_service', false)
                ->groupBy('i.variant_id')->selectRaw('i.variant_id, SUM('.($s->status === 'void' ? 'i.qty' : 'i.returned_qty').') as q')->pluck('q', 'variant_id');
            // خيارات أُوقفت بعد البيع: حركاتها وحركات رجوعها على صف المنتج الأساسي تُجمع معاً
            $home = fn ($id) => \App\Services\ProductOptions::home((int) $id);
            $sum = [];
            foreach ($gave as $vid => $q) {
                $sum[$home($vid)] = ($sum[$home($vid)] ?? 0) + (int) $q;
            }
            $gave = $sum;
            $rows = (clone $mv)->groupBy('variant_id')->selectRaw('variant_id, SUM(qty_change) as net, SUM(CASE WHEN qty_change > 0 THEN qty_change ELSE 0 END) as back')->get()
                ->groupBy(fn ($m) => $m->variant_id ? $home($m->variant_id) : 0)->map(fn ($g, $vid) => (object) ['variant_id' => $vid, 'net' => $g->sum('net'), 'back' => $g->sum('back')]);
            foreach ($rows as $m) {
                $net = (int) $m->net + (External::enabled() ? max(0, (int) ($gave[$m->variant_id] ?? 0) - (int) $m->back) : 0);
                if ($m->variant_id && $net !== 0 && ! External::variant((int) $m->variant_id)) {
                    DB::table('product_variants')->where('id', $m->variant_id)->increment('stock_qty', -$net);
                    if ($net < 0) {
                        \App\Services\Preorders::later((int) $m->variant_id);   // كمية رجعت ← الطلبات المحجوزة مسبقاً
                    }
                }
            }
            $mv->delete();
            DB::table('pos_ledger')->where('ref_type', 'sale')->where('ref_id', $id)->delete();
            DB::table('pos_sale_payments')->where('sale_id', $id)->delete();
            self::releaseSerials(DB::table('pos_serials')->where('sale_id', $id));
            DB::table('pos_sale_items')->where('sale_id', $id)->delete();
            DB::table('pos_sales')->where('id', $id)->delete();
            self::pruneSerials();
            self::activity('delete', 'sale', $id, ['number' => $num, 'total' => (float) $s->total, 'status' => $s->status], $ctx, true);

            return $num;
        });
    }

    /**
     * مرتجع جزئي أو كامل لفاتورة مكتملة (76): السليم يرجع للمخزون، والتالف يُسجَّل «تالف» ولا يُباع.
     * المبلغ بنسبة السعر بعد الخصم؛ يُخصم أولاً من الآجل المستحق ثم يُرجع للعميل بالطريقة المختارة.
     * $items: [{item_id, qty, damaged}]
     */
    public static function returnItems(int $id, array $items, string $method, ?string $reason, array $ctx): array
    {
        return DB::transaction(function () use ($id, $items, $method, $reason, $ctx) {
            $s = DB::table('pos_sales')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الفاتورة غير موجودة.');
            $s->status === 'completed' || abort(422, 'المرتجع للفواتير المكتملة فقط.');
            PosConfig::locked(now('Asia/Kuwait')->toDateString()) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
            $days = (int) (PosConfig::get()['returns']['days'] ?? 14);
            if ($days > 0 && $s->completed_at && now()->diffInDays($s->completed_at, true) > $days && ! ($ctx['supervisor'] ?? false)) {
                abort(422, "مرّ أكثر من {$days} يوماً على الفاتورة — المرتجع يحتاج موافقة المدير.");
            }
            in_array($method, ['cash', 'knet', 'card', 'bank', 'link'], true) || abort(422, 'طريقة إرجاع المبلغ غير صحيحة.');
            $rows = DB::table('pos_sale_items')->where('sale_id', $id)->get()->keyBy('id');
            $sumLines = (float) $rows->sum('line_total');
            $f = $fx = $sumLines > 0 ? (float) $s->total / $sumLines : 1.0;   // خصم الفاتورة والتقريب بالنسبة
            // المنتج الخارجي لا يحمل شيئاً من التوصيل إذا معه بضاعة من المتجر: التوصيل كله على بضاعة المتجر
            $fee = (float) ($s->delivery_fee ?? 0);
            $own = $rows->filter(fn ($r) => empty($r->is_external));
            $sumOwn = (float) $own->sum('line_total');
            $gift = false;   // بضاعة المتجر كلها هدية (0): التوصيل يرجع مع آخر قطعة منها
            if ($fee > 0 && $sumLines > 0 && $own->isNotEmpty() && $own->count() < $rows->count()) {
                $fx = ((float) $s->total - $fee) / $sumLines;
                $gift = $sumOwn <= 0;
                $f = $gift ? $fx : $fx + $fee / $sumOwn;
            }
            $back = $dmg = $used = [];
            $amount = 0.0;
            $loss = 0.0;
            $names = [];
            foreach ($items as $k => $it) {
                $row = $rows[(int) ($it['item_id'] ?? 0)] ?? throw ValidationException::withMessages(["items.$k" => 'الصنف ليس في هذه الفاتورة.']);
                $q = (int) ($it['qty'] ?? 0);
                if ($q <= 0) {
                    continue;
                }
                $used[$row->id] = ($used[$row->id] ?? 0) + $q;
                $used[$row->id] <= $row->qty - $row->returned_qty || throw ValidationException::withMessages(["items.$k" => 'الكمية أكبر من المتبقي: '.$row->name]);
                $amount += round((float) $row->line_total / max(1, $row->qty) * $q * (empty($row->is_external) ? $f : $fx), 3);
                $line = ['variant_id' => $row->variant_id, 'qty' => $q, 'is_service' => $row->is_service, 'is_external' => $row->is_external ?? false, 'name' => $row->name, 'unit_cost' => $row->unit_cost];
                $back[] = $line;
                if (! empty($it['damaged']) && $row->variant_id && ! $row->is_service && empty($row->is_external)) {
                    $dmg[] = $line;
                    $loss += $q * (float) ($row->unit_cost ?? 0);
                }
                DB::table('pos_sale_items')->where('id', $row->id)->increment('returned_qty', $q);
                $names[] = $row->name.' × '.$q.(! empty($it['damaged']) ? ' (تالف)' : '');
            }
            $back || throw ValidationException::withMessages(['items' => 'اختر الأصناف المرتجعة.']);
            $left = $own->sum(fn ($r) => $r->qty - $r->returned_qty);
            if ($gift && $left > 0 && $left <= $own->sum(fn ($r) => $used[$r->id] ?? 0)) {
                $amount += $fee;
            }
            $amount = round(min($amount, (float) $s->total - (float) $s->refunded), 3);
            self::moveStock($back, 1, 'pos_return', $id, $s->number, $ctx['admin_id'] ?? null);
            if ($dmg) {
                self::moveStock($dmg, -1, 'damaged', $id, $s->number, $ctx['admin_id'] ?? null);
            }
            // الأرقام التسلسلية للأصناف المرتجعة
            foreach ($back as $l) {
                if ($l['variant_id']) {
                    $sn = DB::table('pos_serials')->where('sale_id', $id)->where('variant_id', $l['variant_id'])->where('status', 'sold')->limit($l['qty'])->pluck('id');
                    self::releaseSerials(DB::table('pos_serials')->whereIn('id', $sn));
                }
            }
            $due = max(0, round((float) $s->total - (float) $s->refunded - (float) $s->paid, 3));
            $cash = round(max(0, $amount - $due), 3);   // الجزء الذي يُرجع فعلاً (الباقي يُسقط من الآجل)
            if ($cash > 0) {
                self::recordPayments($id, [['method' => $method, 'amount' => -$cash]], $ctx, 'refund', $s->number);
            }
            DB::table('pos_sales')->where('id', $id)->update(['refunded' => DB::raw('refunded + '.$amount), 'paid' => DB::raw('paid - '.$cash), 'updated_at' => now()]);
            self::activity('return', 'sale', $id, ['number' => $s->number, 'total' => $amount, 'refund' => $cash, 'items' => $names, 'damaged_loss' => round($loss, 3), 'reason' => $reason], $ctx);
            if ($amount > 0 && PosConfig::get()['alerts']['void']) {
                self::alert('مرتجع '.$s->number, self::who($ctx).': '.number_format($amount, 3).' د.ك — '.implode('، ', $names).($reason ? ' — '.$reason : ''), $id, $ctx, 'return');
            }

            return ['amount' => $amount, 'refund' => $cash, 'from_due' => round($amount - $cash, 3), 'damaged_loss' => round($loss, 3)];
        });
    }

    /** تحصيل مبلغ آجل لفاتورة (60) */
    public static function payDebt(int $id, string $method, float $amount, array $ctx, ?string $ref = null): float
    {
        return DB::transaction(function () use ($id, $method, $amount, $ctx, $ref) {
            $s = DB::table('pos_sales')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الفاتورة غير موجودة.');
            $s->status === 'completed' || abort(422, 'الفاتورة غير مكتملة.');
            $due = round((float) $s->total - (float) $s->refunded - (float) $s->paid, 3);
            $due > 0 || abort(422, 'لا يوجد مبلغ مستحق على هذه الفاتورة.');
            $amount = round(min($amount, $due), 3);
            in_array($method, ['cash', 'knet', 'card', 'bank', 'link'], true) || abort(422, 'طريقة دفع غير صحيحة.');
            self::recordPayments($id, [['method' => $method, 'amount' => $amount, 'ref' => $ref]], $ctx, 'debt', $s->number);
            DB::table('pos_sales')->where('id', $id)->update(['paid' => DB::raw('paid + '.$amount), 'updated_at' => now()]);
            self::activity('debt_payment', 'sale', $id, ['amount' => $amount, 'method' => $method], $ctx);

            return $amount;
        });
    }

    /** بيانات الفاتورة كاملة (للعرض والإيصال) */
    public static function present(int $id, bool $seesCost = false): array
    {
        $s = DB::table('pos_sales as s')->leftJoin('pos_users as u', 'u.id', '=', 's.pos_user_id')->leftJoin('admins as a', 'a.id', '=', 's.admin_id')
            ->leftJoin('admins as va', 'va.id', '=', 's.voided_by')->where('s.id', $id)
            ->first(['s.*', 'u.name as cashier', 'a.name as admin', 'va.name as voided_by_name']) ?? abort(404, 'الفاتورة غير موجودة.');
        $items = DB::table('pos_sale_items as i')->leftJoin('product_images as im', fn ($j) => $j->on('im.product_id', '=', 'i.product_id')
            ->whereRaw('im.id = (select id from product_images where product_id = i.product_id order by sort_order, id limit 1)'))
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->where('i.sale_id', $id)->orderBy('i.id')->get(['i.*', 'im.url as image', 'v.barcode']);
        $pays = DB::table('pos_sale_payments as p')->leftJoin('pos_users as u', 'u.id', '=', 'p.pos_user_id')->where('p.sale_id', $id)->orderBy('p.id')->get(['p.*', 'u.name as cashier']);
        $meta = json_decode((string) $s->meta, true) ?: [];
        $due = $s->status === 'completed' ? round(max(0, (float) $s->total - (float) $s->refunded - (float) $s->paid), 3) : 0;
        // الكفالة تبدأ من يوم البيع (بتوقيت الكويت) ومدتها بالأشهر من تاريخ الانتهاء المحفوظ على السطر
        $wStart = \Illuminate\Support\Carbon::parse($s->completed_at ?: $s->created_at)->timezone('Asia/Kuwait')->startOfDay();
        $wMonths = fn ($until) => $until ? max(0, (int) round($wStart->floatDiffInMonths(\Illuminate\Support\Carbon::parse($until, 'Asia/Kuwait')))) : null;
        $out = [
            'id' => (int) $s->id, 'number' => $s->number, 'status' => $s->status, 'kind' => $s->kind, 'kind_label' => self::KINDS[$s->kind] ?? $s->kind,
            'customer' => $s->customer_id || $s->customer_phone ? ['id' => $s->customer_id, 'name' => $s->customer_name, 'phone' => $s->customer_phone, 'address' => $s->customer_address ?? null] : ($s->customer_name ? ['name' => $s->customer_name] : null),
            'cashier' => $s->cashier ?: $s->admin, 'register' => $s->register,
            'subtotal' => (float) $s->subtotal, 'discount' => (float) $s->discount, 'discount_reason' => $s->discount_reason, 'rounding' => (float) $s->rounding,
            'total' => (float) $s->total, 'paid' => (float) $s->paid, 'change' => (float) $s->change_given, 'refunded' => (float) $s->refunded, 'due' => $due,
            'delivery_fee' => isset($s->delivery_fee) ? (float) $s->delivery_fee : null,
            'saved' => (float) ($meta['saved'] ?? 0), 'note' => $s->note, 'label' => $s->label, 'lang' => $s->lang, 'meta' => $meta,
            'created_at' => $s->created_at, 'completed_at' => $s->completed_at,
            'void' => $s->status === 'void' ? ['reason' => $s->void_reason, 'by' => $s->voided_by_name, 'at' => $s->voided_at] : null,
            'receipt_url' => $s->receipt_key ? url('/r/'.$s->receipt_key) : null,
            'items' => $items->map(fn ($i) => array_merge([
                'id' => (int) $i->id, 'product_id' => $i->product_id, 'variant_id' => $i->variant_id, 'name' => $i->name, 'variant' => $i->variant_name, 'sku' => $i->sku,
                'barcode' => $i->barcode, 'qty' => (int) $i->qty, 'returned_qty' => (int) $i->returned_qty, 'list_price' => (float) $i->list_price,
                'unit_price' => (float) $i->unit_price, 'discount' => (float) $i->discount, 'line_total' => (float) $i->line_total, 'is_service' => (bool) $i->is_service, 'is_external' => (bool) ($i->is_external ?? false),
                'note' => $i->note, 'image' => $i->image ? ltrim($i->image, '/') : null,
                'serials' => json_decode($i->serials ?? '[]', true) ?: [], 'warranty_until' => $i->warranty_until ?? null,
                'warranty_start' => ($i->warranty_until ?? null) ? $wStart->toDateString() : null, 'warranty_months' => $wMonths($i->warranty_until ?? null),
            ], $seesCost ? ['unit_cost' => $i->unit_cost !== null ? (float) $i->unit_cost : null] : []))->all(),
            'payments' => $pays->map(fn ($p) => ['id' => (int) $p->id, 'method' => $p->method, 'method_label' => self::METHODS[$p->method] ?? $p->method, 'amount' => (float) $p->amount,
                'tendered' => $p->tendered !== null ? (float) $p->tendered : null, 'kind' => $p->kind, 'ref' => $p->ref, 'at' => $p->created_at, 'cashier' => $p->cashier])->all(),
        ];
        if ($seesCost) {
            $own = $items->filter(fn ($i) => empty($i->is_external));   // المنتجات الخارجية لا تدخل الأرباح
            $all = $items->isNotEmpty() && $own->isEmpty();   // كلها منتجات خارجية: لا ربح ولا خسارة، حتى التوصيل
            $cost = $own->sum(fn ($i) => ($i->qty - $i->returned_qty) * (float) ($i->unit_cost ?? 0));
            $out['cost'] = round($cost, 3);
            // الربح = المبيعات (مع رسوم التوصيل) − تكلفة القطع − أجرة المندوب
            $out['delivery_cost'] = isset($s->delivery_cost) && ! $all ? (float) $s->delivery_cost : null;
            $ext = (float) External::joinSales(DB::table('pos_sales as s'))->where('s.id', $id)->selectRaw(External::saleAmount('s').' as x')->value('x');
            $out['profit'] = $all ? 0.0 : round((float) $s->total - (float) $s->refunded - $ext - $cost - (float) ($s->delivery_cost ?? 0), 3);
        }
        return $out;
    }

    /** بيانات المحل للإيصال (77–82) */
    public static function receiptStore(): array
    {
        $st = app(Settings::class)->get('store');
        $r = PosConfig::get()['receipt'];

        return [
            'name' => $st['name_ar'] ?? '', 'name_en' => $st['name_en'] ?? '', 'logo' => app(Settings::class)->logoUrl(false),
            'phone' => $r['phone'] ?: ($st['phone'] ?? ''), 'receipt' => $r,
        ];
    }
}
