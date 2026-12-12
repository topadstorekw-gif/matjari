<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Sales;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** عملاء المحل: جوال العميل يجلب بياناته (190)، ملف موحّد مع طلبات الموقع (87)، الآجل وكشف الحساب والتذكير (60) */
class CustomerController extends Base
{
    /** طلبات المتجر لنفس الجوال (حسابه أو الطلبات بدون حساب) */
    private function onlineOrders(string $phone, ?int $customerId)
    {
        $local = substr($phone, -8);

        return DB::table('orders')->where(fn ($q) => $q->where('customer_phone', 'like', '%'.$local)->when($customerId, fn ($w) => $w->orWhere('customer_id', $customerId)));
    }

    /** ملخص العميل الموحّد (المحل + الموقع + التطبيق) */
    private function profile(object $c, bool $full = false): array
    {
        $sales = DB::table('pos_sales')->where('customer_id', $c->id)->where('status', 'completed');
        $s = (clone $sales)->selectRaw('COUNT(*) as n, COALESCE(SUM(total - refunded),0) as t, COALESCE(SUM(GREATEST(total - refunded - paid,0)),0) as due, MAX(completed_at) as last')->first();
        $on = $this->onlineOrders($c->phone, $c->customer_id)->whereNotIn('status', ['cancelled', 'refunded']);
        $o = (clone $on)->selectRaw('COUNT(*) as n, COALESCE(SUM(total),0) as t, MAX(created_at) as last')->first();
        $acc = $c->customer_id ? DB::table('customers')->where('id', $c->customer_id)->first(['id', 'full_name', 'email', 'created_at']) : null;
        $open = DB::table('pos_sales')->where('customer_id', $c->id)->where('status', 'open')->selectRaw('COUNT(*) as n, COALESCE(SUM(paid),0) as p')->first();
        $out = [
            'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'notes' => $c->notes, 'created_at' => $c->created_at,
            'account' => $acc ? ['id' => $acc->id, 'name' => $acc->full_name, 'email' => $acc->email, 'since' => $acc->created_at] : null,
            'pos' => ['count' => (int) $s->n, 'total' => round((float) $s->t, 3), 'last' => $s->last],
            'online' => ['count' => (int) $o->n, 'total' => round((float) $o->t, 3), 'last' => $o->last],
            'total_spent' => round((float) $s->t + (float) $o->t, 3),
            'due' => round((float) $s->due, 3),
            'open_orders' => ['count' => (int) $open->n, 'paid' => round((float) $open->p, 3)],
        ];
        if ($full) {
            $out['sales'] = DB::table('pos_sales')->where('customer_id', $c->id)->whereIn('status', ['completed', 'void', 'open'])->orderByDesc('id')->limit(50)
                ->get(['id', 'number', 'status', 'kind', 'total', 'paid', 'refunded', 'completed_at', 'created_at'])
                ->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'kind' => $r->kind, 'kind_label' => Sales::KINDS[$r->kind] ?? $r->kind,
                    'total' => (float) $r->total, 'due' => $r->status === 'completed' ? round(max(0, $r->total - $r->refunded - $r->paid), 3) : 0, 'at' => $r->completed_at ?: $r->created_at]);
            $out['orders'] = $this->onlineOrders($c->phone, $c->customer_id)->orderByDesc('id')->limit(30)->get(['id', 'order_number', 'status', 'total', 'created_at'])
                ->map(fn ($r) => ['id' => $r->id, 'number' => $r->order_number, 'status' => $r->status, 'total' => (float) $r->total, 'at' => $r->created_at]);
            // آخر المنتجات التي اشتراها
            $out['products'] = DB::table('pos_sale_items as i')->join('pos_sales as s', 's.id', '=', 'i.sale_id')->where('s.customer_id', $c->id)->where('s.status', 'completed')
                ->groupBy('i.product_id')->selectRaw('i.product_id, MAX(i.name) as name, SUM(i.qty) as qty, MAX(s.completed_at) as last')->orderByDesc('last')->limit(12)->get();
        }

        return $out;
    }

    /** GET systempos/customers/lookup?phone= — يجلب بيانات العميل من رقمه (190) حتى لو لم يشترِ من المحل من قبل */
    public function lookup(Request $request): JsonResponse
    {
        $ph = Sales::phone($request->query('phone'));
        if (! $ph) {
            return response()->json(['customer' => null]);
        }
        $c = DB::table('pos_customers')->where('phone', $ph)->first();
        if ($c) {
            return response()->json(['customer' => $this->profile($c)]);
        }
        // غير موجود في المحل: نبحث في حسابات المتجر وطلباته
        $acc = Sales::storeAccount($ph);
        $last = DB::table('orders')->where('customer_phone', 'like', '%'.substr($ph, -8))->orderByDesc('id')->first(['customer_name', 'customer_email']);
        $o = DB::table('orders')->where('customer_phone', 'like', '%'.substr($ph, -8))->whereNotIn('status', ['cancelled', 'refunded'])->selectRaw('COUNT(*) as n, COALESCE(SUM(total),0) as t')->first();

        return response()->json(['customer' => null, 'suggest' => ($acc || $last) ? [
            'phone' => $ph, 'name' => $acc->full_name ?? $last->customer_name ?? null, 'email' => $acc->email ?? $last->customer_email ?? null,
            'account' => (bool) $acc, 'online' => ['count' => (int) $o->n, 'total' => round((float) $o->t, 3)],
        ] : null]);
    }

    /** GET systempos/customers?q=&due=1&page= */
    public function index(Request $request): JsonResponse
    {
        $due = DB::table('pos_sales')->where('status', 'completed')->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(GREATEST(total - refunded - paid,0)) as due, SUM(total - refunded) as spent, COUNT(*) as n, MAX(completed_at) as last');
        $q = DB::table('pos_customers as c')->leftJoinSub($due, 'd', 'd.customer_id', '=', 'c.id')
            ->when(trim((string) $request->query('q')), function ($w, $v) {
                $ph = preg_replace('/\D/', '', $v);
                $w->where(fn ($x) => $x->where('c.name', 'like', "%{$v}%")->when(strlen($ph) >= 3, fn ($y) => $y->orWhere('c.phone', 'like', "%{$ph}%")));
            })
            ->when($request->boolean('due'), fn ($w) => $w->where('d.due', '>', 0.0005));
        $total = (clone $q)->count();
        $sumDue = (float) (clone $q)->sum('d.due');
        $page = max(1, $request->integer('page', 1));
        $rows = $q->orderByDesc($request->boolean('due') ? 'd.due' : 'c.updated_at')->forPage($page, 40)->get(['c.*', 'd.due', 'd.spent', 'd.n', 'd.last']);

        return response()->json(['customers' => $rows->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'due' => round((float) $c->due, 3),
            'spent' => round((float) $c->spent, 3), 'count' => (int) $c->n, 'last' => $c->last, 'linked' => (bool) $c->customer_id]),
            'total' => $total, 'due_total' => round($sumDue, 3), 'page' => $page, 'pages' => max(1, (int) ceil($total / 40))]);
    }

    /** GET systempos/customers/{id} — الملف الموحّد (87) */
    public function show(int $id): JsonResponse
    {
        $c = DB::table('pos_customers')->find($id) ?? abort(404, 'العميل غير موجود.');

        return response()->json(['customer' => $this->profile($c, true)]);
    }

    /** POST systempos/customers {phone, name, email?, notes?} — إضافة/تعديل */
    public function save(Request $request): JsonResponse
    {
        $d = $request->validate(['phone' => ['required', 'string', 'max:20'], 'name' => ['nullable', 'string', 'max:150'], 'email' => ['nullable', 'email', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500']], ['phone.*' => 'اكتب رقم الجوال.']);
        Sales::phone($d['phone']) || abort(422, 'رقم الجوال غير صحيح.');
        $c = Sales::customer($d['phone'], $d['name'] ?? null);
        DB::table('pos_customers')->where('id', $c->id)->update(array_filter(['email' => $d['email'] ?? null, 'notes' => $d['notes'] ?? null], fn ($v) => $v !== null) + ['updated_at' => now()]);

        return response()->json(['message' => 'تم حفظ العميل.', 'customer' => $this->profile(DB::table('pos_customers')->find($c->id))]);
    }

    /** GET systempos/customers/{id}/statement — كشف حساب الآجل (60) */
    public function statement(int $id): JsonResponse
    {
        $c = DB::table('pos_customers')->find($id) ?? abort(404, 'العميل غير موجود.');
        $rows = [];
        foreach (DB::table('pos_sales')->where('customer_id', $id)->where('status', 'completed')->orderBy('completed_at')->get() as $s) {
            $rows[] = ['date' => $s->completed_at, 'type' => 'sale', 'label' => 'فاتورة '.$s->number, 'sale_id' => $s->id, 'debit' => (float) $s->total, 'credit' => 0.0];
            if ((float) $s->refunded > 0) {
                $rows[] = ['date' => $s->updated_at, 'type' => 'refund', 'label' => 'مرتجع '.$s->number, 'sale_id' => $s->id, 'debit' => 0.0, 'credit' => (float) $s->refunded];
            }
        }
        foreach (DB::table('pos_sale_payments as p')->join('pos_sales as s', 's.id', '=', 'p.sale_id')->where('s.customer_id', $id)->where('s.status', 'completed')
            ->where('p.method', '!=', 'credit')->where('p.amount', '>', 0)->get(['p.*', 's.number']) as $p) {
            $rows[] = ['date' => $p->created_at, 'type' => $p->kind, 'label' => ($p->kind === 'debt' ? 'تحصيل آجل ' : 'دفع ').$p->number.' ('.(Sales::METHODS[$p->method] ?? $p->method).')',
                'sale_id' => $p->sale_id, 'debit' => 0.0, 'credit' => (float) $p->amount];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['date'], (string) $b['date']));
        $bal = 0.0;
        foreach ($rows as &$r) {
            $bal = round($bal + $r['debit'] - $r['credit'], 3);
            $r['balance'] = $bal;
        }

        return response()->json(['customer' => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone], 'rows' => $rows, 'balance' => $bal]);
    }

    /** POST systempos/customers/{id}/pay {method, amount} — تحصيل من رصيد الآجل (يسدد الأقدم أولاً) */
    public function pay(Request $request, int $id): JsonResponse
    {
        DB::table('pos_customers')->where('id', $id)->exists() || abort(404, 'العميل غير موجود.');
        $d = $request->validate(['method' => ['required', 'in:cash,knet,card,bank,link'], 'amount' => ['required', 'numeric', 'gt:0']], ['amount.*' => 'اكتب المبلغ.']);
        $left = round((float) $d['amount'], 3);
        $ctx = $this->ctx($request);
        foreach (DB::table('pos_sales')->where('customer_id', $id)->where('status', 'completed')->whereRaw('total - refunded - paid > 0.0005')->orderBy('completed_at')->pluck('id') as $sid) {
            if ($left <= 0) {
                break;
            }
            $left = round($left - Sales::payDebt((int) $sid, $d['method'], $left, $ctx), 3);
        }
        $paid = round((float) $d['amount'] - $left, 3);
        $paid > 0 || abort(422, 'لا يوجد مبلغ مستحق على العميل.');

        return response()->json(['message' => 'تم تحصيل '.number_format($paid, 3).' د.ك'.($left > 0 ? ' (الباقي '.number_format($left, 3).' أكثر من الدين)' : ''), 'paid' => $paid]);
    }

    /** POST systempos/customers/{id}/remind — تذكير بالمبلغ المستحق على واتساب (60) */
    public function remind(Request $request, int $id, WhatsApp $wa): JsonResponse
    {
        $c = DB::table('pos_customers')->find($id) ?? abort(404, 'العميل غير موجود.');
        $due = (float) DB::table('pos_sales')->where('customer_id', $id)->where('status', 'completed')->selectRaw('COALESCE(SUM(GREATEST(total - refunded - paid,0)),0) as d')->value('d');
        $due > 0 || abort(422, 'لا يوجد مبلغ مستحق على العميل.');
        $text = WhatsApp::fill(PosConfig::get()['wa']['debt'], ['name' => $c->name ?: 'عميلنا العزيز', 'amount' => number_format($due, 3), 'store' => Sales::receiptStore()['name']]);
        $link = 'https://wa.me/'.$c->phone.'?text='.rawurlencode($text);
        if (! $wa->configured() || ($err = $wa->sendText($c->phone, $text))) {
            return response()->json(['message' => isset($err) ? $err : 'افتح واتساب لإرسال التذكير.', 'wa_link' => $link, 'sent' => false]);
        }
        Sales::activity('remind', 'customer', $id, ['due' => $due], $this->ctx($request));

        return response()->json(['message' => 'تم إرسال التذكير.', 'sent' => true]);
    }
}
