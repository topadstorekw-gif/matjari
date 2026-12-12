<?php

namespace App\Http\Controllers\Systempos;

use App\Services\ImageUploader;
use App\Services\Systempos\Money;
use App\Services\Systempos\Orders;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Sales;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * نقطة البيع — المرحلة 7: التوصيل
 * 138 صفحة المندوب، 139 تسوية كاش المندوب، 141 «المندوب في الطريق» واتساب، 142 إثبات التسليم،
 * 140 ترتيب الطلبات حسب المنطقة، 157 التوصيل بموعد (التاريخ due_date + الفترة delivery.slot)
 */
class DeliveryController extends Base
{
    /** GET systempos/couriers/{id} — طلبات المندوب المفتوحة مرتبة بالمنطقة + الكاش الذي معه + التسويات */
    public function show(int $id): JsonResponse
    {
        $c = DB::table('pos_couriers')->find($id) ?? abort(404, 'المندوب غير موجود.');

        return response()->json(['courier' => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'fee' => (float) $c->fee, 'is_active' => (bool) $c->is_active],
            'orders' => self::deliveries(fn ($q) => $q->where('courier_id', $id)),
            'cash' => self::unsettled($id),
            'settlements' => DB::table('pos_courier_settlements as t')->leftJoin('admins as a', 'a.id', '=', 't.admin_id')->where('t.courier_id', $id)
                ->orderByDesc('t.id')->limit(30)->get(['t.*', 'a.name as by'])->map(fn ($t) => ['id' => $t->id, 'expected' => (float) $t->expected, 'amount' => (float) $t->amount,
                    'diff' => round((float) $t->amount - (float) $t->expected, 3), 'count' => (int) $t->count, 'note' => $t->note, 'by' => $t->by, 'at' => $t->created_at]),
        ]);
    }

    /** GET systempos/deliveries?date=&courier_id=&area= — لوحة التوصيل بالموعد والمنطقة */
    public function index(Request $request): JsonResponse
    {
        $date = $request->query('date');
        $rows = self::deliveries(function ($q) use ($request, $date) {
            $q->when($request->integer('courier_id'), fn ($w, $v) => $w->where('courier_id', $v))
                ->when($request->query('courier_id') === '0', fn ($w) => $w->whereNull('courier_id'))
                ->when(is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), fn ($w) => $w->where(fn ($x) => $x->where('due_date', '<=', $date)->orWhereNull('due_date')));
        });
        if ($a = trim((string) $request->query('area'))) {
            $rows = $rows->filter(fn ($r) => ($r['area'] ?? '') === $a)->values();
        }

        return response()->json(['orders' => $rows, 'areas' => $rows->pluck('area')->filter()->countBy()->sortKeys()->map(fn ($n, $a) => ['area' => $a, 'count' => $n])->values(),
            'couriers' => DB::table('pos_couriers')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'phone', 'fee'])]);
    }

    /** طلبات التوصيل المفتوحة: المنطقة ثم الموعد (140، 157) */
    private static function deliveries(callable $scope)
    {
        $q = DB::table('pos_sales')->where('status', 'open')->where('kind', 'delivery');
        $scope($q);
        $sales = $q->get();
        $items = DB::table('pos_sale_items')->whereIn('sale_id', $sales->pluck('id'))->get(['sale_id', 'name', 'variant_name', 'qty'])->groupBy('sale_id');
        $couriers = DB::table('pos_couriers')->pluck('name', 'id');
        $today = now('Asia/Kuwait')->toDateString();

        return $sales->map(function ($s) use ($items, $couriers, $today) {
            $d = json_decode((string) $s->delivery, true) ?: [];

            return ['id' => $s->id, 'number' => $s->number, 'customer' => $s->customer_name, 'phone' => $d['phone'] ?? $s->customer_phone,
                'address' => $d['address'] ?? null, 'area' => $d['area'] ?? null, 'slot' => $d['slot'] ?? null, 'notes' => $d['notes'] ?? null, 'date' => $s->due_date,
                'late' => $s->due_date && $s->due_date < $today, 'today' => $s->due_date === $today,
                'total' => (float) $s->total, 'left' => round((float) $s->total - (float) $s->paid, 3), 'fee' => (float) $s->delivery_fee,
                'status' => $s->out_at ? 'out' : ($s->pickup_status === 'ready' ? 'ready' : 'waiting'), 'out_at' => $s->out_at,
                'courier_id' => $s->courier_id, 'courier' => $couriers[$s->courier_id] ?? null,
                'items' => ($items[$s->id] ?? collect())->map(fn ($i) => $i->name.($i->variant_name ? ' — '.$i->variant_name : '').' × '.$i->qty)->values()];
        })->sortBy(fn ($r) => [mb_strtolower($r['area'] ?? 'ي'), $r['date'] ?? '9999', $r['slot'] ?? '', $r['id']])->values();
    }

    /** الكاش الذي حصّله المندوب ولم يسلّمه بعد */
    private static function unsettled(int $courierId): array
    {
        $rows = DB::table('pos_sale_payments as p')->join('pos_sales as s', 's.id', '=', 'p.sale_id')
            ->where('p.method', 'courier')->whereNull('p.settlement_id')->where('s.courier_id', $courierId)
            ->orderBy('p.id')->get(['p.id', 'p.amount', 'p.created_at', 's.id as sale_id', 's.number', 's.customer_name']);

        return ['total' => round((float) $rows->sum('amount'), 3), 'count' => $rows->count(),
            'rows' => $rows->map(fn ($r) => ['id' => $r->id, 'sale_id' => $r->sale_id, 'number' => $r->number, 'customer' => $r->customer_name, 'amount' => (float) $r->amount, 'at' => $r->created_at])];
    }

    /** POST systempos/sales/{id}/out {notify} — خرج مع المندوب + واتساب «في الطريق» (141) */
    public function out(Request $request, int $id, WhatsApp $wa): JsonResponse
    {
        $d = $request->validate(['courier_id' => ['nullable', 'integer', 'exists:pos_couriers,id']]);
        $s = DB::table('pos_sales')->where('id', $id)->where('status', 'open')->first() ?? abort(404, 'الطلب غير موجود أو مغلق.');
        $s->kind === 'delivery' || abort(422, 'هذا ليس طلب توصيل.');
        $courierId = $d['courier_id'] ?? $s->courier_id;
        $courierId || abort(422, 'اختر المندوب أولاً.');
        DB::table('pos_sales')->where('id', $id)->update(['courier_id' => $courierId, 'out_at' => now(), 'pickup_status' => 'ready', 'ready_at' => $s->ready_at ?? now(), 'updated_at' => now()]);
        $c = DB::table('pos_couriers')->find($courierId);
        Sales::activity('out', 'sale', $id, ['number' => $s->number, 'courier' => $c->name], $this->ctx($request));
        $out = [];
        $dl = json_decode((string) $s->delivery, true) ?: [];
        $phone = $dl['phone'] ?? $s->customer_phone;
        if ($request->boolean('notify', true) && $phone) {
            $text = WhatsApp::fill(PosConfig::get()['wa']['courier'], ['name' => $s->customer_name ?: 'عميلنا العزيز', 'number' => $s->number, 'courier' => $c->name.($c->phone ? ' (+'.$c->phone.')' : ''),
                'amount' => number_format(max(0, (float) $s->total - (float) $s->paid), 3), 'store' => Sales::receiptStore()['name']]);
            $link = 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
            if (! $wa->configured()) {
                $out = ['link' => $link];
            } else {
                $err = $wa->sendText($phone, $text);
                $out = $err ? ['link' => $link, 'msg' => ' (لم تُرسل رسالة واتساب: '.$err.')'] : ['msg' => ' وأُرسلت رسالة «في الطريق» للعميل.'];
            }
        }
        // رسالة للمندوب بتفاصيل الطلب (تُفتح في واتساب)
        $courierLink = $c->phone ? 'https://wa.me/'.$c->phone.'?text='.rawurlencode("طلب {$s->number}\n".($s->customer_name ?: '').' +'.$phone."\n".($dl['address'] ?? '').($dl['area'] ? ' — '.$dl['area'] : '')
            .($dl['slot'] ?? null ? "\nالموعد: ".$dl['slot'] : '')."\nالمطلوب تحصيله: ".number_format(max(0, (float) $s->total - (float) $s->paid), 3).' د.ك') : null;

        return response()->json(['message' => 'خرج الطلب مع '.$c->name.'.'.($out['msg'] ?? ''), 'wa_link' => $out['link'] ?? null, 'courier_link' => $courierLink]);
    }

    /** POST systempos/sales/{id}/proof (multipart: name, photo, signature) — إثبات التسليم (142) */
    public function proof(Request $request, int $id, ImageUploader $up): JsonResponse
    {
        $request->validate(['name' => ['nullable', 'string', 'max:120'], 'photo' => ['nullable', 'image', 'max:8192'], 'signature' => ['nullable', 'image', 'max:2048'], 'note' => ['nullable', 'string', 'max:300']]);
        $s = DB::table('pos_sales')->find($id) ?? abort(404);
        in_array($s->kind, ['delivery', 'later', 'reserve', 'special'], true) || abort(422, 'لا يوجد تسليم لهذه الفاتورة.');
        $old = json_decode((string) $s->proof, true) ?: [];
        $proof = array_filter([
            'name' => trim((string) $request->input('name')) ?: ($old['name'] ?? null),
            'note' => trim((string) $request->input('note')) ?: ($old['note'] ?? null),
            'photo' => $request->file('photo') ? $up->store($request->file('photo'), 'proofs', 1400) : ($old['photo'] ?? null),
            'signature' => $request->file('signature') ? $up->store($request->file('signature'), 'proofs', 900) : ($old['signature'] ?? null),
            'at' => now()->toIso8601String(), 'by' => $this->adminId($request),
        ], fn ($v) => $v !== null);
        DB::table('pos_sales')->where('id', $id)->update(['proof' => json_encode($proof, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

        return response()->json(['message' => 'تم حفظ إثبات التسليم.', 'proof' => self::proofUrls($proof)]);
    }

    public static function proofUrls(?array $p): ?array
    {
        if (! $p) {
            return null;
        }
        foreach (['photo', 'signature'] as $k) {
            if (! empty($p[$k])) {
                $p[$k] = asset($p[$k]);
            }
        }

        return $p;
    }

    /** POST systempos/couriers/{id}/settle {amount, note} — المندوب سلّم الكاش (139) */
    public function settle(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['amount' => ['required', 'numeric', 'min:0', 'max:999999'], 'note' => ['nullable', 'string', 'max:300']]);
        DB::table('pos_couriers')->where('id', $id)->exists() || abort(404, 'المندوب غير موجود.');
        $res = DB::transaction(function () use ($id, $d, $request) {
            $ids = DB::table('pos_sale_payments as p')->join('pos_sales as s', 's.id', '=', 'p.sale_id')->where('p.method', 'courier')->whereNull('p.settlement_id')
                ->where('s.courier_id', $id)->lockForUpdate()->pluck('p.id');
            $expected = round((float) DB::table('pos_sale_payments')->whereIn('id', $ids)->sum('amount'), 3);
            $amount = round((float) $d['amount'], 3);
            ($expected > 0 || $amount > 0) || abort(422, 'لا يوجد كاش مع المندوب للتسوية.');
            $acc = Money::accountFor('cash');
            $diff = round($amount - $expected, 3);
            $note = trim(($d['note'] ?? '').($diff != 0.0 ? ' (فرق '.number_format($diff, 3).')' : ''));
            $sid = DB::table('pos_courier_settlements')->insertGetId(['courier_id' => $id, 'expected' => $expected, 'amount' => $amount, 'count' => $ids->count(),
                'account_id' => $acc, 'note' => $note ?: null, 'admin_id' => $this->adminId($request), 'created_at' => now()]);
            DB::table('pos_sale_payments')->whereIn('id', $ids)->update(['settlement_id' => $sid, 'account_id' => $acc]);
            $name = DB::table('pos_couriers')->where('id', $id)->value('name');
            Money::entry($acc, $amount, 'courier', 'courier_settlement', $sid, 'تسوية مندوب: '.$name.($diff != 0.0 ? ' — فرق '.number_format($diff, 3) : ''), null, $this->adminId($request));
            Sales::activity('courier.settle', 'courier', $id, ['expected' => $expected, 'amount' => $amount, 'diff' => $diff], $this->ctx($request));
            if ($diff < -0.0005) {
                Sales::alert('عجز في تسوية مندوب', "{$name}: المتوقع ".number_format($expected, 3).' والمستلم '.number_format($amount, 3), null, $this->ctx($request), 'courier_short');
            }

            return ['expected' => $expected, 'amount' => $amount, 'diff' => $diff];
        });

        return response()->json(['message' => 'تمت التسوية: استُلم '.number_format($res['amount'], 3).' د.ك'.($res['diff'] != 0.0 ? ' (فرق '.number_format($res['diff'], 3).')' : '').'.'] + $res);
    }
}
