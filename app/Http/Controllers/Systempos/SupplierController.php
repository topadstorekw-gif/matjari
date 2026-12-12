<?php

namespace App\Http\Controllers\Systempos;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الموردين (1) + الدفع للمورد كامل/جزئي وكشف الحساب (4) + ديون الموردين ومواعيدها
 * رصيد المورد = مجموع فواتير الشراء المستلمة − مجموع الدفعات (موجب = علينا له)
 */
class SupplierController extends Base
{
    public const METHODS = ['cash' => 'كاش', 'knet' => 'كي نت', 'bank' => 'تحويل بنكي', 'other' => 'أخرى'];

    /** GET systempos/suppliers?q=&all=1 */
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $rows = DB::table('pos_suppliers')
            ->when(! $request->boolean('all'), fn ($w) => $w->where('is_active', true))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")->orWhere('contact_name', 'like', "%$q%")))
            ->orderBy('name')->get();
        $bal = self::balances($rows->pluck('id')->all());

        return response()->json([
            'suppliers' => $rows->map(fn ($s) => $this->present($s, $bal[$s->id] ?? null)),
            'total_due' => round(array_sum(array_map(fn ($b) => max(0, $b['balance']), $bal)), 3),
        ]);
    }

    /** GET systempos/suppliers/{id} — بيانات المورد + كشف الحساب */
    public function show(int $id): JsonResponse
    {
        $s = DB::table('pos_suppliers')->find($id) ?? abort(404, 'المورد غير موجود.');
        $purchases = DB::table('pos_purchases')->where('supplier_id', $id)->where('status', 'received')
            ->get(['id', 'number', 'supplier_ref', 'purchase_date', 'due_date', 'total', 'received_at']);
        $payments = DB::table('pos_supplier_payments as sp')->leftJoin('pos_purchases as pu', 'pu.id', '=', 'sp.purchase_id')
            ->leftJoin('admins as a', 'a.id', '=', 'sp.admin_id')
            ->where('sp.supplier_id', $id)->get(['sp.*', 'pu.number as purchase_number', 'a.name as admin']);
        // كشف الحساب بالترتيب الزمني مع الرصيد التراكمي
        $lines = [];
        foreach ($purchases as $p) {
            $lines[] = ['date' => $p->purchase_date, 'sort' => $p->purchase_date.' 0 '.$p->id, 'kind' => 'purchase', 'id' => (int) $p->id,
                'title' => 'فاتورة شراء '.$p->number.($p->supplier_ref ? ' (فاتورة المورد '.$p->supplier_ref.')' : ''),
                'debit' => self::money($p->total), 'credit' => 0, 'due_date' => $p->due_date];
        }
        foreach ($payments as $p) {
            $lines[] = ['date' => $p->paid_on, 'sort' => $p->paid_on.' 1 '.$p->id, 'kind' => 'payment', 'id' => (int) $p->id,
                'title' => 'دفعة '.(self::METHODS[$p->method] ?? $p->method).($p->purchase_number ? ' — '.$p->purchase_number : '').($p->note ? ' — '.$p->note : ''),
                'debit' => 0, 'credit' => self::money($p->amount), 'admin' => $p->admin];
        }
        usort($lines, fn ($a, $b) => strcmp($a['sort'], $b['sort']));
        $run = 0;
        foreach ($lines as &$l) {
            $run = round($run + $l['debit'] - $l['credit'], 3);
            $l['balance'] = $run;
            unset($l['sort']);
        }
        unset($l);
        $bal = self::balances([$id])[$id] ?? null;

        return response()->json([
            'supplier' => $this->present($s, $bal),
            'statement' => array_reverse($lines),
            'open_purchases' => self::openPurchases($id),
            'methods' => collect(self::METHODS)->map(fn ($l, $k) => ['id' => $k, 'label' => $l])->values(),
        ]);
    }

    /** POST systempos/suppliers */
    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request);
        $id = DB::table('pos_suppliers')->insertGetId($d + ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 'supplier.create', 'supplier', $id, ['name' => $d['name']]);

        return response()->json(['supplier' => $this->present(DB::table('pos_suppliers')->find($id), null), 'message' => 'تمت إضافة المورد.'], 201);
    }

    /** POST systempos/suppliers/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        DB::table('pos_suppliers')->where('id', $id)->exists() || abort(404, 'المورد غير موجود.');
        $d = $this->validated($request) + ['is_active' => $request->boolean('is_active', true)];
        DB::table('pos_suppliers')->where('id', $id)->update($d + ['updated_at' => now()]);

        return response()->json(['supplier' => $this->present(DB::table('pos_suppliers')->find($id), self::balances([$id])[$id] ?? null), 'message' => 'تم حفظ المورد.']);
    }

    /** POST systempos/suppliers/{id}/payments {amount, method, paid_on, purchase_id?, note?} */
    public function pay(Request $request, int $id): JsonResponse
    {
        DB::table('pos_suppliers')->where('id', $id)->exists() || abort(404, 'المورد غير موجود.');
        $d = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'method' => ['required', 'in:'.implode(',', array_keys(self::METHODS))],
            'paid_on' => ['nullable', 'date'],
            'purchase_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:300'],
            'account_id' => ['nullable', 'integer'],
        ], ['amount.*' => 'اكتب مبلغ الدفعة.', 'method.*' => 'اختر طريقة الدفع.']);
        \App\Services\Systempos\PosConfig::locked($d['paid_on'] ?? null) && throw ValidationException::withMessages(['paid_on' => 'هذه الفترة مقفلة (قفل الشهر).']);
        if (! empty($d['purchase_id']) && ! DB::table('pos_purchases')->where('id', $d['purchase_id'])->where('supplier_id', $id)->where('status', 'received')->exists()) {
            throw ValidationException::withMessages(['purchase_id' => 'فاتورة الشراء غير موجودة لهذا المورد.']);
        }
        $pid = DB::table('pos_supplier_payments')->insertGetId([
            'supplier_id' => $id, 'purchase_id' => $d['purchase_id'] ?? null, 'amount' => round($d['amount'], 3),
            'method' => $d['method'], 'paid_on' => $d['paid_on'] ?? self::today(), 'note' => $d['note'] ?? null,
            'admin_id' => $this->adminId($request), 'created_at' => now(),
        ]);
        self::ledger($pid);
        $this->audit($request, 'supplier.pay', 'supplier', $id, ['amount' => (float) $d['amount'], 'payment' => $pid]);

        return response()->json(['message' => 'تم تسجيل الدفعة.', 'balance' => self::balances([$id])[$id] ?? null], 201);
    }

    /** يسجّل دفعة المورد كمبلغ خارج من الحساب (الدرج/كي نت/البنك) — المرحلة 2 */
    public static function ledger(int $paymentId, ?int $accountId = null): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('pos_ledger')) {
            return;
        }
        $p = DB::table('pos_supplier_payments as p')->leftJoin('pos_suppliers as s', 's.id', '=', 'p.supplier_id')->where('p.id', $paymentId)->first(['p.*', 's.name']);
        $acc = $accountId ?: (request()->integer('account_id') ?: null);
        $acc = $acc && DB::table('pos_accounts')->where('id', $acc)->exists() ? $acc : \App\Services\Systempos\Money::accountFor($p->method);
        DB::table('pos_supplier_payments')->where('id', $paymentId)->update(['account_id' => $acc]);
        \App\Services\Systempos\Money::entry($acc, -(float) $p->amount, 'supplier_payment', 'supplier_payment', $paymentId, 'دفعة للمورد '.$p->name, $p->paid_on);
    }

    /** DELETE systempos/payments/{id} — حذف دفعة خاطئة (المالك فقط) */
    public function deletePayment(Request $request, int $id): JsonResponse
    {
        $p = DB::table('pos_supplier_payments')->find($id) ?? abort(404, 'الدفعة غير موجودة.');
        \App\Services\Systempos\PosConfig::locked($p->paid_on) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
        DB::table('pos_supplier_payments')->where('id', $id)->delete();
        \App\Services\Systempos\Money::removeRef('supplier_payment', $id);
        $this->audit($request, 'supplier.payment_delete', 'supplier', (int) $p->supplier_id, ['amount' => (float) $p->amount]);

        return response()->json(['message' => 'تم حذف الدفعة.']);
    }

    /** GET systempos/suppliers/dues — ديون الموردين ومواعيدها (فواتير غير مسددة) */
    public function dues(): JsonResponse
    {
        $rows = self::openPurchases(null);
        $today = self::today();

        return response()->json([
            'dues' => $rows,
            'overdue' => round(collect($rows)->filter(fn ($r) => $r['due_date'] && $r['due_date'] < $today)->sum('remaining'), 3),
            'total' => round(collect($rows)->sum('remaining'), 3),
        ]);
    }

    /**
     * الفواتير المستلمة غير المسددة: الدفعات المربوطة بفاتورة تُخصم منها،
     * والدفعات العامة (بدون فاتورة) تسدد الأقدم أولاً
     */
    public static function openPurchases(?int $supplierId): array
    {
        $purchases = DB::table('pos_purchases as pu')->leftJoin('pos_suppliers as s', 's.id', '=', 'pu.supplier_id')
            ->where('pu.status', 'received')->whereNotNull('pu.supplier_id')
            ->when($supplierId, fn ($q) => $q->where('pu.supplier_id', $supplierId))
            ->orderBy('pu.purchase_date')->orderBy('pu.id')
            ->get(['pu.id', 'pu.number', 'pu.supplier_id', 'pu.supplier_ref', 'pu.purchase_date', 'pu.due_date', 'pu.total', 's.name as supplier']);
        $pays = DB::table('pos_supplier_payments')->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))->get(['supplier_id', 'purchase_id', 'amount']);
        $linked = [];
        $general = [];
        foreach ($pays as $p) {
            if ($p->purchase_id) {
                $linked[$p->purchase_id] = ($linked[$p->purchase_id] ?? 0) + (float) $p->amount;
            } else {
                $general[$p->supplier_id] = ($general[$p->supplier_id] ?? 0) + (float) $p->amount;
            }
        }
        $out = [];
        foreach ($purchases as $pu) {
            $rem = round((float) $pu->total - ($linked[$pu->id] ?? 0), 3);
            if ($rem > 0 && ($general[$pu->supplier_id] ?? 0) > 0) {
                $use = min($rem, $general[$pu->supplier_id]);
                $rem = round($rem - $use, 3);
                $general[$pu->supplier_id] -= $use;
            }
            if ($rem > 0.0005) {
                $out[] = ['id' => (int) $pu->id, 'number' => $pu->number, 'supplier_id' => (int) $pu->supplier_id, 'supplier' => $pu->supplier,
                    'supplier_ref' => $pu->supplier_ref, 'purchase_date' => $pu->purchase_date, 'due_date' => $pu->due_date,
                    'total' => self::money($pu->total), 'paid' => round((float) $pu->total - $rem, 3), 'remaining' => $rem];
            }
        }

        return $out;
    }

    /** [supplier_id => [purchases, paid, balance]] */
    public static function balances(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $pur = DB::table('pos_purchases')->whereIn('supplier_id', $ids)->where('status', 'received')->groupBy('supplier_id')->pluck(DB::raw('SUM(total)'), 'supplier_id');
        $paid = DB::table('pos_supplier_payments')->whereIn('supplier_id', $ids)->groupBy('supplier_id')->pluck(DB::raw('SUM(amount)'), 'supplier_id');
        $out = [];
        foreach ($ids as $id) {
            $p = round((float) ($pur[$id] ?? 0), 3);
            $d = round((float) ($paid[$id] ?? 0), 3);
            $out[$id] = ['purchases' => $p, 'paid' => $d, 'balance' => round($p - $d, 3)];
        }

        return $out;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\s()-]*$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['name.required' => 'اكتب اسم المورد.', 'phone.regex' => 'رقم الهاتف غير صحيح.', 'email.email' => 'البريد غير صحيح.']);
    }

    private function present(object $s, ?array $bal): array
    {
        return [
            'id' => (int) $s->id, 'name' => $s->name, 'contact_name' => $s->contact_name, 'phone' => $s->phone,
            'email' => $s->email, 'address' => $s->address, 'notes' => $s->notes, 'is_active' => (bool) $s->is_active,
            'purchases' => $bal['purchases'] ?? 0, 'paid' => $bal['paid'] ?? 0, 'balance' => $bal['balance'] ?? 0,
        ];
    }
}
