<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Money;
use App\Services\Systempos\PosConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** الحسابات وأرصدتها (104)، سحوبات/إيداعات المالك (105)، التحويل بين الحسابات، إدخال/سحب من الدرج */
class MoneyController extends Base
{
    /** GET systempos/accounts */
    public function index(): JsonResponse
    {
        return response()->json(['accounts' => Money::balances(null, true), 'total' => Money::total(), 'kinds' => Money::KINDS, 'types' => Money::TYPES]);
    }

    /** POST systempos/accounts {name, kind, opening_balance} */
    public function store(Request $request): JsonResponse
    {
        $d = $this->valid($request);
        $id = DB::table('pos_accounts')->insertGetId($d + ['sort_order' => (int) DB::table('pos_accounts')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 'account.create', 'account', $id, $d);

        return response()->json(['message' => 'تمت إضافة الحساب.', 'id' => $id], 201);
    }

    /** POST systempos/accounts/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        DB::table('pos_accounts')->where('id', $id)->exists() || abort(404, 'الحساب غير موجود.');
        $d = $this->valid($request, true);
        DB::table('pos_accounts')->where('id', $id)->update($d + ['updated_at' => now()]);
        $this->audit($request, 'account.update', 'account', $id, $d);

        return response()->json(['message' => 'تم حفظ الحساب.']);
    }

    private function valid(Request $request, bool $update = false): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', 'in:'.implode(',', array_keys(Money::KINDS))],
            'opening_balance' => ['nullable', 'numeric', 'min:-9999999', 'max:9999999'],
            'is_active' => ['nullable', 'boolean'],
        ], ['name.*' => 'اكتب اسم الحساب.', 'kind.*' => 'اختر نوع الحساب.']);
        $d['opening_balance'] = round((float) ($d['opening_balance'] ?? 0), 3);
        $d['is_active'] = (bool) ($d['is_active'] ?? true);

        return $d;
    }

    /** GET systempos/ledger?account_id=&type=&from=&to=&page= — حركة الفلوس */
    public function ledger(Request $request): JsonResponse
    {
        $q = DB::table('pos_ledger as l')->join('pos_accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('admins as ad', 'ad.id', '=', 'l.admin_id')
            ->when($request->integer('account_id'), fn ($w, $v) => $w->where('l.account_id', $v))
            ->when($request->query('type'), fn ($w, $v) => $w->where('l.type', $v))
            ->when($request->query('from'), fn ($w, $v) => $w->where('l.entry_date', '>=', $v))
            ->when($request->query('to'), fn ($w, $v) => $w->where('l.entry_date', '<=', $v));
        $total = (clone $q)->count();
        $sum = (clone $q)->selectRaw('COALESCE(SUM(CASE WHEN l.amount>0 THEN l.amount END),0) as i, COALESCE(SUM(CASE WHEN l.amount<0 THEN -l.amount END),0) as o')->first();
        $page = max(1, $request->integer('page', 1));
        $rows = $q->orderByDesc('l.entry_date')->orderByDesc('l.id')->forPage($page, 50)
            ->get(['l.*', 'a.name as account', 'ad.name as admin'])
            ->map(fn ($r) => ['id' => $r->id, 'date' => $r->entry_date, 'account_id' => $r->account_id, 'account' => $r->account, 'amount' => (float) $r->amount,
                'type' => $r->type, 'type_label' => Money::TYPES[$r->type] ?? $r->type, 'ref_type' => $r->ref_type, 'ref_id' => $r->ref_id,
                'note' => $r->note, 'admin' => $r->admin, 'at' => $r->created_at]);

        return response()->json(['entries' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 50)),
            'in' => round((float) $sum->i, 3), 'out' => round((float) $sum->o, 3)]);
    }

    /**
     * POST systempos/money {type: owner_withdraw|owner_deposit|transfer|cash_in|cash_out|adjustment, amount, account_id, to_account_id?, date?, note?}
     * سحب المالك/إيداع رأس مال (105)، تحويل بين الحسابات (إيداع الكاش في البنك…)، إدخال/سحب من الدرج
     */
    public function move(Request $request): JsonResponse
    {
        $d = $request->validate([
            'type' => ['required', 'in:owner_withdraw,owner_deposit,transfer,cash_in,cash_out,adjustment'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'account_id' => ['required', 'integer', 'exists:pos_accounts,id'],
            'to_account_id' => ['nullable', 'required_if:type,transfer', 'integer', 'exists:pos_accounts,id', 'different:account_id'],
            'date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:300'],
            'direction' => ['nullable', 'in:in,out'],
        ], ['amount.*' => 'اكتب المبلغ.', 'account_id.*' => 'اختر الحساب.', 'to_account_id.*' => 'اختر الحساب المحوَّل إليه (مختلف).']);
        $date = $d['date'] ?? self::today();
        PosConfig::locked($date) && throw ValidationException::withMessages(['date' => 'هذه الفترة مقفلة (قفل الشهر).']);
        $amt = round((float) $d['amount'], 3);
        $note = $d['note'] ?? null;
        $shift = DB::table('pos_shifts')->where('status', 'open')->orderByDesc('id')->value('id');
        DB::transaction(function () use ($d, $amt, $date, $note, $shift) {
            switch ($d['type']) {
                case 'owner_withdraw':
                    Money::entry($d['account_id'], -$amt, 'owner_withdraw', null, null, $note ?: 'سحب المالك', $date);
                    break;
                case 'owner_deposit':
                    Money::entry($d['account_id'], $amt, 'owner_deposit', null, null, $note ?: 'إيداع رأس مال', $date);
                    break;
                case 'transfer':
                    $from = DB::table('pos_accounts')->find($d['account_id']);
                    $to = DB::table('pos_accounts')->find($d['to_account_id']);
                    $out = Money::entry($from->id, -$amt, 'transfer_out', null, null, ($note ? $note.' — ' : '').'إلى '.$to->name, $date);
                    $in = Money::entry($to->id, $amt, 'transfer_in', 'ledger', $out, ($note ? $note.' — ' : '').'من '.$from->name, $date);
                    DB::table('pos_ledger')->where('id', $out)->update(['ref_type' => 'ledger', 'ref_id' => $in]);
                    break;
                case 'cash_in':
                case 'cash_out':
                    Money::entry($d['account_id'], $d['type'] === 'cash_in' ? $amt : -$amt, $d['type'], $shift ? 'shift' : null, $shift, $note, $date);
                    break;
                default:
                    Money::entry($d['account_id'], ($d['direction'] ?? 'in') === 'out' ? -$amt : $amt, 'adjustment', null, null, $note ?: 'تسوية رصيد', $date);
            }
        });
        $this->audit($request, 'money.'.$d['type'], 'account', (int) $d['account_id'], ['amount' => $amt, 'to' => $d['to_account_id'] ?? null]);

        return response()->json(['message' => 'تم التسجيل.', 'accounts' => Money::balances()], 201);
    }

    /** DELETE systempos/ledger/{id} — حذف حركة يدوية خاطئة (المالك فقط؛ حركات البيع والمصاريف تُلغى من مصدرها) */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $e = DB::table('pos_ledger')->find($id) ?? abort(404, 'الحركة غير موجودة.');
        in_array($e->type, ['owner_withdraw', 'owner_deposit', 'transfer_in', 'transfer_out', 'cash_in', 'cash_out', 'adjustment'], true)
            || abort(422, 'هذه الحركة مرتبطة بعملية (بيع/مصروف/مورد): ألغِها من مكانها.');
        PosConfig::locked($e->entry_date) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
        DB::table('pos_ledger')->where('id', $id)->delete();
        if (in_array($e->type, ['transfer_in', 'transfer_out'], true) && $e->ref_type === 'ledger') {
            DB::table('pos_ledger')->where('id', $e->ref_id)->delete();
        }
        $this->audit($request, 'money.delete', 'ledger', $id, ['amount' => (float) $e->amount, 'type' => $e->type]);

        return response()->json(['message' => 'تم حذف الحركة.']);
    }
}
