<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Inventory;
use App\Services\Systempos\Money;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Reports;
use App\Services\Systempos\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** الورديات (54): فتح برصيد الدرج، إدخال/سحب، إغلاق بعدّ الكاش والفرق، وإغلاق اليوم بضغطة (208) */
class ShiftController extends Base
{
    /** المتوقع في الدرج = رصيد الفتح + الكاش المحصّل (بيع/آجل/عربون − مرتجع) + إدخال − سحب − مصاريف من الدرج خلال الوردية */
    public static function expected(object $sh): array
    {
        $cash = (float) DB::table('pos_sale_payments')->where('shift_id', $sh->id)->where('method', 'cash')->sum('amount');
        $acc = Money::accountFor('cash');
        $moves = DB::table('pos_ledger')->where('account_id', $acc)->whereNotIn('type', ['sale', 'sale_void', 'debt_payment', 'deposit', 'refund'])
            ->where('created_at', '>=', $sh->opened_at)->where('created_at', '<=', $sh->closed_at ?? now())
            ->groupBy('type')->selectRaw('type, SUM(amount) as a')->pluck('a', 'type');
        $other = (float) $moves->sum();

        return ['opening' => (float) $sh->opening_cash, 'cash_payments' => round($cash, 3), 'moves' => $moves->map(fn ($v, $k) => ['type' => $k, 'label' => Money::TYPES[$k] ?? $k, 'amount' => round((float) $v, 3)])->values(),
            'expected' => round((float) $sh->opening_cash + $cash + $other, 3)];
    }

    private function row(object $sh): array
    {
        return ['id' => $sh->id, 'number' => $sh->number, 'register' => $sh->register, 'status' => $sh->status, 'opening_cash' => (float) $sh->opening_cash,
            'expected_cash' => $sh->expected_cash !== null ? (float) $sh->expected_cash : null, 'counted_cash' => $sh->counted_cash !== null ? (float) $sh->counted_cash : null,
            'difference' => $sh->difference !== null ? (float) $sh->difference : null, 'opened_at' => $sh->opened_at, 'closed_at' => $sh->closed_at,
            'cashier' => $sh->cashier ?? null, 'admin' => $sh->admin ?? null, 'note' => $sh->note, 'totals' => json_decode((string) $sh->totals, true)];
    }

    private function find(int $id): object
    {
        return DB::table('pos_shifts as s')->leftJoin('pos_users as u', 'u.id', '=', 's.pos_user_id')->leftJoin('admins as a', 'a.id', '=', 's.admin_id')
            ->where('s.id', $id)->first(['s.*', 'u.name as cashier', 'a.name as admin']) ?? abort(404, 'الوردية غير موجودة.');
    }

    /** GET systempos/shifts/current — الوردية المفتوحة لهذا الجهاز مع المتوقع في الدرج */
    public function current(Request $request, Reports $r): JsonResponse
    {
        $reg = $this->ctx($request)['register'];
        $id = DB::table('pos_shifts')->where('status', 'open')->where('register', $reg)->orderByDesc('id')->value('id');
        if (! $id) {
            return response()->json(['shift' => null]);
        }
        $sh = $this->find($id);

        return response()->json(['shift' => $this->row($sh) + self::expected($sh), 'summary' => $r->day(self::today(), $id)]);
    }

    /** POST systempos/shifts/open {opening_cash} */
    public function open(Request $request): JsonResponse
    {
        $d = $request->validate(['opening_cash' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'note' => ['nullable', 'string', 'max:300']]);
        $ctx = $this->ctx($request);
        DB::table('pos_shifts')->where('status', 'open')->where('register', $ctx['register'])->exists() && abort(422, 'توجد وردية مفتوحة على هذا الجهاز.');
        $id = DB::table('pos_shifts')->insertGetId(['register' => $ctx['register'], 'pos_user_id' => $ctx['pos_user_id'], 'admin_id' => $ctx['admin_id'],
            'opening_cash' => round((float) ($d['opening_cash'] ?? 0), 3), 'note' => $d['note'] ?? null, 'opened_at' => now()]);
        DB::table('pos_shifts')->where('id', $id)->update(['number' => Inventory::number('pos_shifts', 'SH', $id)]);
        Sales::activity('shift.open', 'shift', $id, ['opening_cash' => (float) ($d['opening_cash'] ?? 0)], $ctx);

        return response()->json(['message' => 'تم فتح الوردية.', 'id' => $id], 201);
    }

    /** POST systempos/shifts/{id}/close {counted_cash, note, deposit_account_id?, deposit_amount?} */
    public function close(Request $request, int $id, Reports $r): JsonResponse
    {
        $d = $request->validate([
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:500'],
            'deposit_account_id' => ['nullable', 'integer', 'exists:pos_accounts,id'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
        ], ['counted_cash.*' => 'اكتب الكاش الموجود في الدرج.']);
        $ctx = $this->ctx($request);
        $out = DB::transaction(function () use ($id, $d, $ctx, $r) {
            $sh = DB::table('pos_shifts')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الوردية غير موجودة.');
            $sh->status === 'open' || abort(422, 'الوردية مغلقة مسبقاً.');
            $exp = self::expected($sh);
            $counted = round((float) $d['counted_cash'], 3);
            $diff = round($counted - $exp['expected'], 3);
            // الفرق يُسجَّل تسوية على الدرج حتى يطابق الرصيد الحقيقي
            if (abs($diff) >= 0.001) {
                Money::entry(Money::accountFor('cash'), $diff, 'adjustment', 'shift', $id, ($diff > 0 ? 'زيادة' : 'عجز').' في الدرج — وردية '.$sh->number);
            }
            // إيداع الكاش في البنك/حساب آخر عند الإغلاق
            $dep = round((float) ($d['deposit_amount'] ?? 0), 3);
            if ($dep > 0 && ! empty($d['deposit_account_id'])) {
                $cash = Money::accountFor('cash');
                $o = Money::entry($cash, -$dep, 'transfer_out', 'shift', $id, 'إيداع من الدرج — وردية '.$sh->number);
                Money::entry((int) $d['deposit_account_id'], $dep, 'transfer_in', 'ledger', $o, 'إيداع من الدرج — وردية '.$sh->number);
            }
            $summary = $r->day(self::today(), $id);
            DB::table('pos_shifts')->where('id', $id)->update(['status' => 'closed', 'expected_cash' => $exp['expected'], 'counted_cash' => $counted, 'difference' => $diff,
                'totals' => json_encode(['sales' => $summary['sales'], 'methods' => $summary['methods'], 'voids' => $summary['voids'], 'deposit' => $dep], JSON_UNESCAPED_UNICODE),
                'note' => trim(($sh->note ? $sh->note."\n" : '').($d['note'] ?? '')) ?: null, 'closed_at' => now(), 'closed_by' => $ctx['admin_id']]);
            Sales::activity('shift.close', 'shift', $id, ['expected' => $exp['expected'], 'counted' => $counted, 'difference' => $diff], $ctx);
            $lim = (float) PosConfig::get()['alerts']['drawer_diff'];
            if ($lim > 0 && abs($diff) >= $lim) {
                Sales::alert(($diff < 0 ? 'عجز' : 'زيادة').' في الدرج '.number_format(abs($diff), 3).' د.ك', 'وردية '.$sh->number.' — '.Sales::who($ctx).': المتوقع '.number_format($exp['expected'], 3).' والموجود '.number_format($counted, 3), null, $ctx, 'drawer');
            }

            return ['expected' => $exp['expected'], 'counted' => $counted, 'difference' => $diff, 'summary' => $summary];
        });

        return response()->json(['message' => 'تم إغلاق الوردية.'] + $out);
    }

    /** POST systempos/shifts/close-day {counted_cash, send_report?} — إغلاق اليوم بضغطة (208): يغلق الوردية + تقرير Z + واتساب */
    public function closeDay(Request $request, Reports $r): JsonResponse
    {
        $ctx = $this->ctx($request);
        $id = DB::table('pos_shifts')->where('status', 'open')->where('register', $ctx['register'])->orderByDesc('id')->value('id');
        $closed = null;
        if ($id) {
            $closed = $this->close($request, (int) $id, $r)->getData(true);
        }
        $report = $r->day(self::today());
        $sent = false;
        if ($request->boolean('send_report', true) && PosConfig::get()['daily_report']['numbers']) {
            $wa = app(\App\Services\WhatsApp::class);
            foreach (PosConfig::get()['daily_report']['numbers'] as $n) {
                $sent = ! $wa->sendText($n, $r->dailyText(self::today())) || $sent;
            }
        }

        return response()->json(['message' => 'تم إغلاق اليوم.'.($sent ? ' وأُرسل التقرير على واتساب.' : ''), 'shift' => $closed, 'report' => $report]);
    }

    /** GET systempos/shifts?page= */
    public function index(Request $request): JsonResponse
    {
        $q = DB::table('pos_shifts as s')->leftJoin('pos_users as u', 'u.id', '=', 's.pos_user_id')->leftJoin('admins as a', 'a.id', '=', 's.admin_id');
        $total = (clone $q)->count();
        $page = max(1, $request->integer('page', 1));

        return response()->json(['shifts' => $q->orderByDesc('s.id')->forPage($page, 30)->get(['s.*', 'u.name as cashier', 'a.name as admin'])->map(fn ($s) => $this->row($s)),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 30))]);
    }

    /** GET systempos/shifts/{id} */
    public function show(int $id, Reports $r): JsonResponse
    {
        $sh = $this->find($id);

        return response()->json(['shift' => $this->row($sh) + self::expected($sh), 'summary' => $r->day(substr((string) $sh->opened_at, 0, 10), $id)]);
    }

    /** POST systempos/shifts/drawer {type: cash_in|cash_out, amount, note} — إدخال/سحب من الدرج أثناء الوردية */
    public function drawer(Request $request): JsonResponse
    {
        $d = $request->validate(['type' => ['required', 'in:cash_in,cash_out'], 'amount' => ['required', 'numeric', 'gt:0', 'max:999999'], 'note' => ['required', 'string', 'max:300']],
            ['amount.*' => 'اكتب المبلغ.', 'note.*' => 'اكتب السبب.']);
        $ctx = $this->ctx($request);
        $shift = Sales::shift($ctx);
        Money::entry(Money::accountFor('cash'), $d['type'] === 'cash_in' ? (float) $d['amount'] : -(float) $d['amount'], $d['type'], 'shift', $shift, $d['note']);
        Sales::activity('drawer', 'shift', $shift, $d, $ctx);

        return response()->json(['message' => 'تم التسجيل.']);
    }
}
