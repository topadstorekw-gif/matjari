<?php

namespace App\Http\Controllers\Systempos;

use App\Services\OrderNumber;
use App\Services\Systempos\Orders;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Sales;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * المرحلة 4: الحجز والعربون (59، 201)، ادفع الآن واستلم لاحقاً (199)، بيع مع توصيل (200)، طلب خاص (101)، عرض سعر (86)،
 * وشاشة «الاستلام من المحل» (137) التي تجمع طلبات المحل المفتوحة وطلبات الموقع/التطبيق بخيار «استلام من المحل»
 */
class OrderKindsController extends Base
{
    /** POST systempos/sales {kind: reserve|later|special|delivery|quote, ...} — من SaleController::store */
    public function create(Request $request): JsonResponse
    {
        $request->validate([
            'kind' => ['required', 'in:reserve,later,special,delivery,quote'],
            'items' => ['required', 'array', 'min:1', 'max:300'], 'items.*.variant_id' => ['nullable', 'integer'], 'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.name' => ['nullable', 'string', 'max:190'], 'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'], 'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:999'], 'delivery.address' => ['nullable', 'string', 'max:300'],
            'payments' => ['nullable', 'array', 'max:6'], 'quote_id' => ['nullable', 'integer'], 'courier_id' => ['nullable', 'integer'],
        ], ['items.*' => 'الفاتورة فارغة.']);
        $id = Orders::create($request->all(), $this->ctx($request));
        if ($q = $request->integer('quote_id')) {
            Orders::markConverted($q, $id);
        }
        $labels = ['reserve' => 'تم الحجز.', 'later' => 'تم الدفع — التسليم لاحقاً.', 'special' => 'تم تسجيل الطلب الخاص.', 'delivery' => 'تم تسجيل البيع مع التوصيل.', 'quote' => 'تم حفظ عرض السعر.'];

        return response()->json(['message' => $labels[$request->input('kind')], 'sale' => Sales::present($id, $this->seesCost($request))], 201);
    }

    /**
     * GET systempos/pickups?status=waiting|ready|all&kind=
     * طلبات المحل المفتوحة + طلبات الموقع للاستلام من المحل
     */
    public function index(Request $request): JsonResponse
    {
        $st = $request->query('status', 'all');
        $q = DB::table('pos_sales')->where('status', 'open')
            ->when($request->query('kind'), fn ($w, $v) => $w->where('kind', $v), fn ($w) => $w->where('kind', '!=', 'quote'))
            ->when(in_array($st, ['waiting', 'ready'], true), fn ($w) => $w->where('pickup_status', $st));
        $pos = $q->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderByDesc('id')->limit(200)->get();
        $items = DB::table('pos_sale_items')->whereIn('sale_id', $pos->pluck('id'))->get(['sale_id', 'name', 'variant_name', 'qty'])->groupBy('sale_id');
        $today = now('Asia/Kuwait')->toDateString();
        $couriers = DB::table('pos_couriers')->pluck('name', 'id');
        $rows = $pos->map(fn ($s) => [
            'src' => 'pos', 'id' => $s->id, 'number' => $s->number, 'kind' => $s->kind, 'kind_label' => Sales::KINDS[$s->kind] ?? $s->kind,
            'pickup_status' => $s->pickup_status, 'pickup_label' => Orders::PICKUP[$s->pickup_status] ?? '', 'customer' => $s->customer_name, 'phone' => $s->customer_phone,
            'total' => (float) $s->total, 'paid' => (float) $s->paid, 'left' => round((float) $s->total - (float) $s->paid, 3), 'due_date' => $s->due_date,
            'late' => $s->due_date && $s->due_date < $today, 'delivery' => json_decode((string) $s->delivery, true), 'courier' => $couriers[$s->courier_id] ?? null, 'at' => $s->created_at,
            'items' => ($items[$s->id] ?? collect())->map(fn ($i) => $i->name.($i->variant_name ? ' — '.$i->variant_name : '').' × '.$i->qty)->values(),
        ]);
        $online = collect();
        if ($request->query('kind') === null || $request->query('kind') === 'online') {
            $oq = DB::table('orders')->where('shipping_address', 'like', '%"pickup":true%')->whereNotIn('status', ['completed', 'cancelled', 'refunded'])
                ->when($st === 'ready', fn ($w) => $w->whereNotNull('pickup_ready_at'))->when($st === 'waiting', fn ($w) => $w->whereNull('pickup_ready_at'));
            $orders = $oq->orderByDesc('id')->limit(100)->get();
            $oi = DB::table('order_items')->whereIn('order_id', $orders->pluck('id'))->get(['order_id', 'name_ar', 'variant_ar', 'qty'])->groupBy('order_id');
            $online = $orders->map(fn ($o) => [
                'src' => 'online', 'id' => $o->id, 'number' => OrderNumber::of($o), 'kind' => 'online', 'kind_label' => 'طلب أونلاين — استلام من المحل',
                'pickup_status' => $o->pickup_ready_at ? 'ready' : 'waiting', 'pickup_label' => $o->pickup_ready_at ? 'جاهز للاستلام' : 'بانتظار التجهيز',
                'customer' => $o->customer_name, 'phone' => preg_replace('/\D/', '', (string) $o->customer_phone), 'total' => (float) $o->total,
                'paid' => $o->payment_status === 'paid' ? (float) $o->total : 0.0, 'left' => $o->payment_status === 'paid' ? 0.0 : (float) $o->total,
                'payment_method' => $o->payment_method, 'order_status' => $o->status, 'due_date' => null, 'late' => false, 'at' => $o->created_at,
                'items' => ($oi[$o->id] ?? collect())->map(fn ($i) => $i->name_ar.($i->variant_ar ? ' — '.$i->variant_ar : '').' × '.$i->qty)->values(),
            ]);
        }
        $all = $rows->concat($online)->values();

        return response()->json(['orders' => $all, 'counts' => [
            'waiting' => $all->where('pickup_status', 'waiting')->count(), 'ready' => $all->where('pickup_status', 'ready')->count(),
            'late' => $all->where('late', true)->count(), 'deposits' => round((float) $rows->sum('paid'), 3),
        ], 'statuses' => Orders::PICKUP]);
    }

    /** GET systempos/quotes?q=&page= */
    public function quotes(Request $request): JsonResponse
    {
        $q = DB::table('pos_sales')->where('kind', 'quote')->whereIn('status', ['open', 'void'])
            ->when(trim((string) $request->query('q')), fn ($w, $v) => $w->where(fn ($x) => $x->where('number', 'like', "%{$v}%")->orWhere('customer_name', 'like', "%{$v}%")));
        $total = (clone $q)->count();
        $page = max(1, $request->integer('page', 1));
        $today = now('Asia/Kuwait')->toDateString();

        return response()->json(['quotes' => $q->orderByDesc('id')->forPage($page, 40)->get()->map(function ($s) use ($today) {
            $meta = json_decode((string) $s->meta, true) ?: [];

            return ['id' => $s->id, 'number' => $s->number, 'customer' => $s->customer_name, 'phone' => $s->customer_phone, 'total' => (float) $s->total,
                'valid_until' => $s->due_date, 'expired' => $s->due_date && $s->due_date < $today, 'converted' => $meta['converted_to'] ?? null, 'void' => $s->status === 'void', 'at' => $s->created_at];
        }), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 40))]);
    }

    /** POST systempos/sales/{id}/deposit {payments[]} */
    public function deposit(Request $request, int $id): JsonResponse
    {
        $request->validate(['payments' => ['required', 'array', 'min:1', 'max:4']]);
        $paid = Orders::deposit($id, $request->input('payments'), $this->ctx($request));

        return response()->json(['message' => 'تم تسجيل الدفعة '.number_format($paid, 3).' د.ك', 'sale' => Sales::present($id, $this->seesCost($request))]);
    }

    /** POST systempos/sales/{id}/ready {notify} — جاهز للاستلام + واتساب للعميل */
    public function ready(Request $request, int $id, WhatsApp $wa): JsonResponse
    {
        $s = Orders::ready($id, $this->ctx($request));
        $out = $this->notifyReady($request, $wa, $s->customer_phone, $s->customer_name, $s->number);

        return response()->json(['message' => 'جاهز للاستلام.'.($out['msg'] ?? ''), 'wa_link' => $out['link'] ?? null, 'sale' => Sales::present($id, $this->seesCost($request))]);
    }

    /** POST systempos/sales/{id}/deliver {payments[]} — تسليم وإتمام */
    public function deliver(Request $request, int $id): JsonResponse
    {
        $request->validate(['payments' => ['nullable', 'array', 'max:6'], 'courier_cash' => ['nullable', 'boolean']]);
        Orders::deliver($id, $request->input('payments', []), $this->ctx($request), true, $request->boolean('courier_cash'));

        return response()->json(['message' => 'تم التسليم وإتمام الفاتورة.', 'sale' => Sales::present($id, $this->seesCost($request))]);
    }

    /** POST systempos/pickups/online/{id}/ready {notify} */
    public function onlineReady(Request $request, int $id, WhatsApp $wa): JsonResponse
    {
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');
        DB::table('orders')->where('id', $id)->update(['pickup_ready_at' => now(), 'updated_at' => now()]);
        Sales::activity('ready', 'order', $id, ['number' => OrderNumber::of($o)], $this->ctx($request));
        $out = $this->notifyReady($request, $wa, Sales::phone($o->customer_phone), $o->customer_name, OrderNumber::of($o));

        return response()->json(['message' => 'جاهز للاستلام.'.($out['msg'] ?? ''), 'wa_link' => $out['link'] ?? null]);
    }

    /** POST systempos/pickups/online/{id}/picked — العميل استلم ← الطلب «مكتمل» (والدفع عند الاستلام = مدفوع) */
    public function onlinePicked(Request $request, int $id): JsonResponse
    {
        DB::transaction(function () use ($id, $request) {
            $o = DB::table('orders')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الطلب غير موجود.');
            in_array($o->status, ['cancelled', 'refunded', 'completed'], true) && abort(422, 'لا يمكن تسليم هذا الطلب.');
            $upd = ['status' => 'completed', 'updated_at' => now()];
            if ($o->payment_status === 'pending') {
                $upd += ['payment_status' => 'paid', 'paid_at' => now()];
            }
            DB::table('orders')->where('id', $id)->update($upd);
            DB::table('order_status_history')->insert(['order_id' => $id, 'from_status' => $o->status, 'to_status' => 'completed',
                'note' => 'استلمه العميل من المحل (نقطة البيع)', 'admin_id' => $this->adminId($request), 'created_at' => now()]);
            Sales::activity('deliver', 'order', $id, ['number' => OrderNumber::of($o)], $this->ctx($request));
        });

        return response()->json(['message' => 'تم التسليم — الطلب مكتمل.']);
    }

    /** GET systempos/couriers — المناديب (138) */
    public function couriers(Request $request): JsonResponse
    {
        $open = DB::table('pos_sales')->where('status', 'open')->where('kind', 'delivery')->whereNotNull('courier_id')
            ->selectRaw('courier_id, COUNT(*) n, SUM(total - paid) due')->groupBy('courier_id')->get()->keyBy('courier_id');
        // كاش مع المندوب لم يُسلَّم بعد (139)
        $cash = DB::table('pos_sale_payments as p')->join('pos_sales as s', 's.id', '=', 'p.sale_id')->where('p.method', 'courier')->whereNull('p.settlement_id')
            ->groupBy('s.courier_id')->selectRaw('s.courier_id, SUM(p.amount) a')->pluck('a', 'courier_id');

        return response()->json(['couriers' => DB::table('pos_couriers')->orderByDesc('is_active')->orderBy('name')->get()->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'fee' => (float) $c->fee, 'is_active' => (bool) $c->is_active,
            'open' => (int) ($open[$c->id]->n ?? 0), 'to_collect' => round((float) ($open[$c->id]->due ?? 0), 3), 'cash' => round((float) ($cash[$c->id] ?? 0), 3),
        ])]);
    }

    /** POST systempos/couriers {id?, name, phone, fee, is_active} */
    public function saveCourier(Request $request): JsonResponse
    {
        $d = $request->validate(['id' => ['nullable', 'integer'], 'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:999'], 'is_active' => ['nullable', 'boolean']]);
        $row = ['name' => trim($d['name']), 'phone' => Sales::phone($d['phone'] ?? null), 'fee' => round((float) ($d['fee'] ?? 0), 3),
            'is_active' => $request->boolean('is_active', true), 'updated_at' => now()];
        if (! empty($d['id'])) {
            DB::table('pos_couriers')->where('id', $d['id'])->update($row) || DB::table('pos_couriers')->where('id', $d['id'])->exists() || abort(404);
            $id = (int) $d['id'];
        } else {
            $id = DB::table('pos_couriers')->insertGetId($row + ['created_at' => now()]);
        }
        Sales::activity('courier', 'courier', $id, ['name' => $row['name']], $this->ctx($request));

        return response()->json(['message' => 'تم الحفظ.', 'id' => $id]);
    }

    private function notifyReady(Request $request, WhatsApp $wa, ?string $phone, ?string $name, ?string $number): array
    {
        if (! $request->boolean('notify', true) || ! $phone) {
            return [];
        }
        $text = WhatsApp::fill(PosConfig::get()['wa']['ready'], ['name' => $name ?: 'عميلنا العزيز', 'number' => $number, 'store' => Sales::receiptStore()['name']]);
        $link = 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
        if (! $wa->configured()) {
            return ['link' => $link];
        }
        $err = $wa->sendText($phone, $text);

        return $err ? ['link' => $link, 'msg' => ' (لم تُرسل رسالة واتساب: '.$err.')'] : ['msg' => ' وأُرسلت رسالة واتساب للعميل.'];
    }
}
