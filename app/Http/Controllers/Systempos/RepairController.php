<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Money;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Sales;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * نقطة البيع — المرحلة 7: الصيانة (99)
 * استلام جهاز ← حالات (فحص، قطع غيار، إصلاح، جاهز، تسليم) مع رسالة واتساب للعميل عند كل حالة، عربون ودفعات تدخل الحسابات
 * (نوع الحركة repair)، وعند التسليم يدخل السعر للأرباح وتكلفة القطع للتكلفة.
 */
class RepairController extends Base
{
    public const STATUSES = [
        'received' => 'تم استلام الجهاز', 'checking' => 'قيد الفحص', 'waiting_parts' => 'بانتظار قطع غيار', 'repairing' => 'قيد الإصلاح',
        'ready' => 'جاهز للاستلام ✅', 'delivered' => 'تم التسليم', 'cancelled' => 'لم يتم الإصلاح (يُرجع للعميل)',
    ];

    private const METHODS = ['cash', 'knet', 'card', 'bank', 'link'];

    /** GET systempos/repairs?status=open|all|<status>&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $st = (string) $request->query('status', 'open');
        $q = DB::table('pos_repairs')
            ->when($st === 'open', fn ($w) => $w->whereNotIn('status', ['delivered', 'cancelled']), fn ($w) => $w->when(isset(self::STATUSES[$st]), fn ($x) => $x->where('status', $st)))
            ->when(trim((string) $request->query('q')), fn ($w, $v) => $w->where(fn ($x) => $x->where('number', 'like', "%{$v}%")->orWhere('customer_name', 'like', "%{$v}%")
                ->orWhere('customer_phone', 'like', '%'.preg_replace('/\D/', '', $v).'%')->orWhere('device', 'like', "%{$v}%")->orWhere('serial', 'like', "%{$v}%")));
        $total = (clone $q)->count();
        $page = max(1, $request->integer('page', 1));
        $today = now('Asia/Kuwait')->toDateString();
        $counts = DB::table('pos_repairs')->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status');

        return response()->json([
            'repairs' => $q->orderByRaw("FIELD(status, 'ready', 'received', 'checking', 'repairing', 'waiting_parts', 'delivered', 'cancelled')")->orderByDesc('id')
                ->forPage($page, 40)->get()->map(fn ($r) => $this->row($r, $today)),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 40)),
            'counts' => collect(self::STATUSES)->map(fn ($l, $k) => (int) ($counts[$k] ?? 0)), 'statuses' => self::STATUSES,
        ]);
    }

    private function row(object $r, string $today): array
    {
        return ['id' => $r->id, 'number' => $r->number, 'customer' => $r->customer_name, 'phone' => $r->customer_phone, 'device' => $r->device, 'serial' => $r->serial,
            'problem' => $r->problem, 'status' => $r->status, 'status_label' => self::STATUSES[$r->status] ?? $r->status, 'technician' => $r->technician,
            'estimate' => $r->estimate !== null ? (float) $r->estimate : null, 'price' => (float) $r->price, 'paid' => (float) $r->paid,
            'left' => round(max(0, (float) $r->price - (float) $r->paid), 3), 'due_date' => $r->due_date,
            'late' => $r->due_date && $r->due_date < $today && ! in_array($r->status, ['ready', 'delivered', 'cancelled'], true), 'at' => $r->created_at];
    }

    private function full(int $id, Request $request): array
    {
        $r = DB::table('pos_repairs')->find($id) ?? abort(404, 'طلب الصيانة غير موجود.');
        $logs = DB::table('pos_repair_logs as l')->leftJoin('admins as a', 'a.id', '=', 'l.admin_id')->where('l.repair_id', $id)->orderByDesc('l.id')
            ->get(['l.*', 'a.name as by'])->map(fn ($l) => ['status' => $l->status, 'label' => $l->status ? (self::STATUSES[$l->status] ?? $l->status) : null, 'note' => $l->note,
                'amount' => $l->amount !== null ? (float) $l->amount : null, 'method' => $l->method, 'notified' => (bool) $l->notified, 'by' => $l->by, 'at' => $l->created_at]);
        $sees = $this->seesCost($request);

        return $this->row($r, now('Asia/Kuwait')->toDateString()) + ['accessories' => $r->accessories, 'passcode' => $r->passcode, 'note' => $r->note,
            'parts_cost' => $sees ? (float) $r->parts_cost : null, 'delivered_at' => $r->delivered_at, 'logs' => $logs,
            'wa_text' => $this->text($r, self::STATUSES[$r->status] ?? $r->status)];
    }

    /** GET systempos/repairs/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['repair' => $this->full($id, $request), 'statuses' => self::STATUSES]);
    }

    private function rules(bool $create): array
    {
        return [
            'customer.phone' => [$create ? 'required' : 'nullable', 'string', 'max:30'], 'customer.name' => ['nullable', 'string', 'max:150'],
            'device' => [$create ? 'required' : 'sometimes', 'string', 'max:150'], 'serial' => ['nullable', 'string', 'max:80'],
            'problem' => [$create ? 'required' : 'sometimes', 'string', 'max:1000'], 'accessories' => ['nullable', 'string', 'max:300'],
            'passcode' => ['nullable', 'string', 'max:60'], 'estimate' => ['nullable', 'numeric', 'min:0', 'max:99999'], 'price' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'parts_cost' => ['nullable', 'numeric', 'min:0', 'max:99999'], 'technician' => ['nullable', 'string', 'max:120'], 'due_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** POST systempos/repairs {customer{phone,name}, device, serial, problem, accessories, passcode, estimate, due_date, technician, note, deposit{method, amount}, notify} */
    public function store(Request $request, WhatsApp $wa): JsonResponse
    {
        $d = $request->validate($this->rules(true) + ['deposit.method' => ['nullable', 'in:'.implode(',', self::METHODS)], 'deposit.amount' => ['nullable', 'numeric', 'min:0', 'max:99999']]);
        $cust = Sales::customer($d['customer']['phone'], $d['customer']['name'] ?? null) ?? throw ValidationException::withMessages(['customer.phone' => 'رقم الجوال غير صحيح.']);
        $ctx = $this->ctx($request);
        $id = DB::transaction(function () use ($d, $cust, $ctx) {
            $id = DB::table('pos_repairs')->insertGetId([
                'customer_id' => $cust->id, 'customer_name' => $cust->name, 'customer_phone' => $cust->phone,
                'device' => trim($d['device']), 'serial' => ($d['serial'] ?? null) ?: null, 'problem' => trim($d['problem']), 'accessories' => ($d['accessories'] ?? null) ?: null,
                'passcode' => ($d['passcode'] ?? null) ?: null, 'estimate' => $d['estimate'] ?? null, 'price' => (float) ($d['estimate'] ?? 0),
                'technician' => ($d['technician'] ?? null) ?: null, 'due_date' => ! empty($d['due_date']) ? substr($d['due_date'], 0, 10) : null, 'note' => ($d['note'] ?? null) ?: null,
                'status' => 'received', 'track_key' => Str::lower(Str::random(24)), 'admin_id' => $ctx['admin_id'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('pos_repairs')->where('id', $id)->update(['number' => 'RP-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT)]);
            DB::table('pos_repair_logs')->insert(['repair_id' => $id, 'status' => 'received', 'admin_id' => $ctx['admin_id'], 'created_at' => now()]);
            $amt = round((float) ($d['deposit']['amount'] ?? 0), 3);
            if ($amt > 0) {
                $this->recordPay($id, $d['deposit']['method'] ?? 'cash', $amt, 'عربون', $ctx);
            }
            Sales::activity('repair', 'repair', $id, ['device' => $d['device']], $ctx);

            return $id;
        });
        $out = $this->notify($request, $wa, $id, 'received');

        return response()->json(['message' => 'تم استلام الجهاز.'.($out['msg'] ?? ''), 'wa_link' => $out['link'] ?? null, 'repair' => $this->full($id, $request)], 201);
    }

    /** PUT systempos/repairs/{id} — تعديل البيانات والسعر */
    public function update(Request $request, int $id): JsonResponse
    {
        $d = $request->validate($this->rules(false));
        $r = DB::table('pos_repairs')->find($id) ?? abort(404);
        $upd = array_intersect_key($d, array_flip(['device', 'serial', 'problem', 'accessories', 'passcode', 'estimate', 'price', 'technician', 'note']));
        if (array_key_exists('due_date', $d)) {
            $upd['due_date'] = $d['due_date'] ? substr($d['due_date'], 0, 10) : null;
        }
        if (array_key_exists('parts_cost', $d) && $this->seesCost($request)) {
            $upd['parts_cost'] = (float) $d['parts_cost'];
        }
        if (! empty($d['customer']['phone']) && ($c = Sales::customer($d['customer']['phone'], $d['customer']['name'] ?? null))) {
            $upd += ['customer_id' => $c->id, 'customer_name' => $c->name, 'customer_phone' => $c->phone];
        }
        $r->status === 'delivered' && isset($upd['price']) && (float) $upd['price'] !== (float) $r->price && abort(422, 'لا يمكن تغيير سعر جهاز تم تسليمه.');
        DB::table('pos_repairs')->where('id', $id)->update($upd + ['updated_at' => now()]);

        return response()->json(['message' => 'تم الحفظ.', 'repair' => $this->full($id, $request)]);
    }

    /** POST systempos/repairs/{id}/status {status, note, notify, price?, payment{method, amount}} */
    public function status(Request $request, int $id, WhatsApp $wa): JsonResponse
    {
        $d = $request->validate(['status' => ['required', 'in:'.implode(',', array_keys(self::STATUSES))], 'note' => ['nullable', 'string', 'max:500'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999'], 'payment.method' => ['nullable', 'in:'.implode(',', self::METHODS)], 'payment.amount' => ['nullable', 'numeric', 'min:0', 'max:99999']]);
        $ctx = $this->ctx($request);
        DB::transaction(function () use ($id, $d, $ctx) {
            $r = DB::table('pos_repairs')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            in_array($r->status, ['delivered', 'cancelled'], true) && abort(422, 'طلب الصيانة مغلق.');
            $upd = ['status' => $d['status'], 'updated_at' => now()];
            if (isset($d['price'])) {
                $upd['price'] = round((float) $d['price'], 3);
            }
            $amt = round((float) ($d['payment']['amount'] ?? 0), 3);
            if ($amt > 0) {
                $this->recordPay($id, $d['payment']['method'] ?? 'cash', $amt, $d['status'] === 'delivered' ? 'دفعة التسليم' : 'دفعة', $ctx);
            }
            if ($d['status'] === 'delivered') {
                $upd['delivered_at'] = now();
            }
            if ($d['status'] === 'cancelled') {
                $upd['price'] = round((float) DB::table('pos_repairs')->where('id', $id)->value('paid'), 3);   // رسوم الفحص إن دُفعت
            }
            DB::table('pos_repairs')->where('id', $id)->update($upd);
            DB::table('pos_repair_logs')->insert(['repair_id' => $id, 'status' => $d['status'], 'note' => ($d['note'] ?? null) ?: null, 'admin_id' => $ctx['admin_id'], 'created_at' => now()]);
        });
        $out = $this->notify($request, $wa, $id, $d['status'], $d['note'] ?? null);

        return response()->json(['message' => 'تم التحديث: '.self::STATUSES[$d['status']].'.'.($out['msg'] ?? ''), 'wa_link' => $out['link'] ?? null, 'repair' => $this->full($id, $request)]);
    }

    /** POST systempos/repairs/{id}/pay {method, amount} */
    public function pay(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['method' => ['required', 'in:'.implode(',', self::METHODS)], 'amount' => ['required', 'numeric', 'min:0.001', 'max:99999']]);
        DB::table('pos_repairs')->where('id', $id)->exists() || abort(404);
        DB::transaction(fn () => $this->recordPay($id, $d['method'], round((float) $d['amount'], 3), 'دفعة', $this->ctx($request)));

        return response()->json(['message' => 'تم تسجيل الدفعة.', 'repair' => $this->full($id, $request)]);
    }

    private function recordPay(int $id, string $method, float $amount, string $label, array $ctx): void
    {
        $num = DB::table('pos_repairs')->where('id', $id)->value('number');
        DB::table('pos_repairs')->where('id', $id)->update(['paid' => DB::raw('paid + '.$amount), 'updated_at' => now()]);
        DB::table('pos_repair_logs')->insert(['repair_id' => $id, 'note' => $label, 'amount' => $amount, 'method' => $method, 'admin_id' => $ctx['admin_id'], 'created_at' => now()]);
        Money::entry(Money::accountFor($method), $amount, 'repair', 'repair', $id, 'صيانة '.$num.' — '.$label, null, $ctx['admin_id']);
    }

    private function text(object $r, string $statusLabel, ?string $note = null): string
    {
        return WhatsApp::fill(PosConfig::get()['wa']['repair'], ['name' => $r->customer_name ?: 'عميلنا العزيز', 'device' => $r->device, 'number' => $r->number,
            'status' => $statusLabel, 'store' => Sales::receiptStore()['name']])
            .($r->status === 'ready' && (float) $r->price > (float) $r->paid ? "\nالمبلغ المطلوب: ".number_format((float) $r->price - (float) $r->paid, 3).' د.ك' : '')
            .($note ? "\n".$note : '');
    }

    private function notify(Request $request, WhatsApp $wa, int $id, string $status, ?string $note = null): array
    {
        $r = DB::table('pos_repairs')->find($id);
        if (! $request->boolean('notify', true) || ! $r->customer_phone) {
            return [];
        }
        $text = $this->text($r, self::STATUSES[$status] ?? $status, $note);
        $link = 'https://wa.me/'.$r->customer_phone.'?text='.rawurlencode($text);
        if (! $wa->configured()) {
            return ['link' => $link];
        }
        $err = $wa->sendText($r->customer_phone, $text);
        if (! $err) {
            DB::table('pos_repair_logs')->where('repair_id', $id)->orderByDesc('id')->limit(1)->update(['notified' => true]);
        }

        return $err ? ['link' => $link, 'msg' => ' (لم تُرسل رسالة واتساب: '.$err.')'] : ['msg' => ' وأُرسلت رسالة واتساب للعميل.'];
    }
}
