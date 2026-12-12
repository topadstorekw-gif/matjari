<?php

namespace App\Http\Controllers\Systempos;

use App\Services\ImageUploader;
use App\Services\Systempos\Inventory;
use App\Services\Systempos\Money;
use App\Services\Systempos\PosConfig;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** المصاريف مع صورة الفاتورة (102)، المستحقة والمتكررة وتذكيرها (175)، التصنيفات وميزانيتها الشهرية (106) */
class ExpenseController extends Base
{
    public const REPEAT = ['none' => 'مرة واحدة', 'weekly' => 'أسبوعي', 'monthly' => 'شهري', 'yearly' => 'سنوي'];

    /** GET systempos/expenses?status=&category_id=&from=&to=&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $q = DB::table('pos_expenses as e')->leftJoin('pos_expense_categories as c', 'c.id', '=', 'e.category_id')
            ->leftJoin('pos_accounts as a', 'a.id', '=', 'e.account_id')->leftJoin('admins as ad', 'ad.id', '=', 'e.admin_id')
            ->when($request->query('status'), fn ($w, $v) => $v === 'overdue' ? $w->where('e.status', 'due')->where('e.due_date', '<', self::today()) : $w->where('e.status', $v))
            ->when($request->integer('category_id'), fn ($w, $v) => $w->where('e.category_id', $v))
            ->when($request->query('from'), fn ($w, $v) => $w->where('e.spent_on', '>=', $v))
            ->when($request->query('to'), fn ($w, $v) => $w->where('e.spent_on', '<=', $v))
            ->when(trim((string) $request->query('q')), fn ($w, $v) => $w->where(fn ($x) => $x->where('e.title', 'like', "%{$v}%")->orWhere('e.number', 'like', "%{$v}%")->orWhere('e.note', 'like', "%{$v}%")));
        $total = (clone $q)->count();
        $sum = round((float) (clone $q)->sum('e.amount'), 3);
        $page = max(1, $request->integer('page', 1));
        $rows = $q->orderByRaw("e.status = 'due' DESC")->orderByDesc('e.spent_on')->orderByDesc('e.id')->forPage($page, 50)
            ->get(['e.*', 'c.name as category', 'a.name as account', 'ad.name as admin'])->map(fn ($e) => self::row($e));

        return response()->json([
            'expenses' => $rows, 'total' => $total, 'sum' => $sum, 'page' => $page, 'pages' => max(1, (int) ceil($total / 50)),
            'due' => self::dueSummary(),
        ]);
    }

    public static function row(object $e): array
    {
        $today = now('Asia/Kuwait')->toDateString();

        return [
            'id' => $e->id, 'number' => $e->number, 'title' => $e->title, 'amount' => (float) $e->amount, 'spent_on' => $e->spent_on,
            'status' => $e->status, 'due_date' => $e->due_date, 'overdue' => $e->status === 'due' && $e->due_date && $e->due_date < $today,
            'category_id' => $e->category_id, 'category' => $e->category ?? null, 'account_id' => $e->account_id, 'account' => $e->account ?? null,
            'paid_on' => $e->paid_on, 'repeat' => $e->repeat, 'repeat_label' => self::REPEAT[$e->repeat] ?? '', 'image' => $e->image, 'note' => $e->note,
            'admin' => $e->admin ?? null, 'created_at' => $e->created_at,
        ];
    }

    /** المصاريف المستحقة: متأخرة + خلال 7 أيام (175) */
    public static function dueSummary(): array
    {
        $today = now('Asia/Kuwait')->toDateString();
        $soon = now('Asia/Kuwait')->addDays(7)->toDateString();
        $q = DB::table('pos_expenses')->where('status', 'due');

        return [
            'total' => round((float) (clone $q)->sum('amount'), 3),
            'overdue' => round((float) (clone $q)->where('due_date', '<', $today)->sum('amount'), 3),
            'overdue_count' => (clone $q)->where('due_date', '<', $today)->count(),
            'soon' => (clone $q)->whereNotNull('due_date')->where('due_date', '<=', $soon)->orderBy('due_date')->limit(10)->get(['id', 'title', 'amount', 'due_date'])
                ->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'amount' => (float) $r->amount, 'due_date' => $r->due_date, 'overdue' => $r->due_date < $today]),
        ];
    }

    /** POST systempos/expenses (multipart: image اختياري) */
    public function store(Request $request, ImageUploader $up): JsonResponse
    {
        $d = $this->valid($request);
        $now = now();
        $id = DB::transaction(function () use ($d, $request, $up, $now) {
            $id = DB::table('pos_expenses')->insertGetId($d + ['admin_id' => $this->adminId($request), 'created_at' => $now, 'updated_at' => $now]);
            DB::table('pos_expenses')->where('id', $id)->update(['number' => Inventory::number('pos_expenses', 'EXP', $id)]);
            if ($request->hasFile('image')) {
                DB::table('pos_expenses')->where('id', $id)->update(['image' => $up->store($request->file('image'), 'expenses', 1600)]);
            }
            $this->ledger($id);

            return $id;
        });
        $this->audit($request, 'expense.create', 'expense', $id, ['amount' => $d['amount'], 'title' => $d['title']]);

        return response()->json(['message' => $d['status'] === 'due' ? 'تم تسجيل المصروف كمستحق.' : 'تم تسجيل المصروف.', 'id' => $id], 201);
    }

    /** POST systempos/expenses/{id} */
    public function update(Request $request, int $id, ImageUploader $up): JsonResponse
    {
        $e = DB::table('pos_expenses')->find($id) ?? abort(404, 'المصروف غير موجود.');
        PosConfig::locked($e->spent_on) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
        $d = $this->valid($request);
        DB::transaction(function () use ($d, $id, $request, $up, $e) {
            DB::table('pos_expenses')->where('id', $id)->update($d + ['updated_at' => now()]);
            if ($request->hasFile('image')) {
                $up->delete($e->image);
                DB::table('pos_expenses')->where('id', $id)->update(['image' => $up->store($request->file('image'), 'expenses', 1600)]);
            } elseif ($request->boolean('remove_image') && $e->image) {
                $up->delete($e->image);
                DB::table('pos_expenses')->where('id', $id)->update(['image' => null]);
            }
            Money::removeRef('expense', $id);
            $this->ledger($id);
        });
        $this->audit($request, 'expense.update', 'expense', $id, ['amount' => $d['amount']]);

        return response()->json(['message' => 'تم حفظ المصروف.']);
    }

    /** POST systempos/expenses/{id}/pay {account_id, paid_on} — دفع مصروف مستحق (والمتكرر يُنشئ المستحق التالي) */
    public function pay(Request $request, int $id): JsonResponse
    {
        $e = DB::table('pos_expenses')->find($id) ?? abort(404, 'المصروف غير موجود.');
        $e->status === 'due' || abort(422, 'المصروف مدفوع مسبقاً.');
        $d = $request->validate(['account_id' => ['required', 'integer', 'exists:pos_accounts,id'], 'paid_on' => ['nullable', 'date'], 'amount' => ['nullable', 'numeric', 'gt:0']],
            ['account_id.*' => 'اختر الحساب الذي دُفع منه.']);
        $paidOn = $d['paid_on'] ?? self::today();
        PosConfig::locked($paidOn) && throw ValidationException::withMessages(['paid_on' => 'هذه الفترة مقفلة (قفل الشهر).']);
        $next = DB::transaction(function () use ($e, $d, $paidOn, $request) {
            DB::table('pos_expenses')->where('id', $e->id)->update(['status' => 'paid', 'account_id' => $d['account_id'], 'paid_on' => $paidOn,
                'amount' => isset($d['amount']) ? round($d['amount'], 3) : $e->amount, 'updated_at' => now()]);
            $this->ledger($e->id);

            return $this->scheduleNext($e, $request);
        });
        $this->audit($request, 'expense.pay', 'expense', $id, ['account' => $d['account_id']]);

        return response()->json(['message' => 'تم الدفع.'.($next ? ' وأُضيف المستحق القادم.' : ''), 'next_id' => $next]);
    }

    /** DELETE systempos/expenses/{id} (المالك والمدير) */
    public function destroy(Request $request, int $id, ImageUploader $up): JsonResponse
    {
        $e = DB::table('pos_expenses')->find($id) ?? abort(404, 'المصروف غير موجود.');
        PosConfig::locked($e->spent_on) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
        DB::transaction(function () use ($id) {
            Money::removeRef('expense', $id);
            DB::table('pos_expenses')->where('id', $id)->delete();
        });
        $up->delete($e->image);
        $this->audit($request, 'expense.delete', 'expense', $id, ['amount' => (float) $e->amount, 'title' => $e->title]);

        return response()->json(['message' => 'تم حذف المصروف.']);
    }

    private function valid(Request $request): array
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'category_id' => ['nullable', 'integer', 'exists:pos_expense_categories,id'],
            'spent_on' => ['nullable', 'date'],
            'status' => ['nullable', 'in:paid,due'],
            'due_date' => ['nullable', 'date'],
            'account_id' => ['nullable', 'integer', 'exists:pos_accounts,id'],
            'repeat' => ['nullable', 'in:'.implode(',', array_keys(self::REPEAT))],
            'note' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'max:8192'],
        ], ['title.*' => 'اكتب وصف المصروف.', 'amount.*' => 'اكتب المبلغ.', 'image.*' => 'الصورة غير صالحة (حتى 8 ميغا).']);
        $status = $d['status'] ?? 'paid';
        if ($status === 'paid' && empty($d['account_id'])) {
            $d['account_id'] = Money::accountFor('cash');
        }
        $spent = $d['spent_on'] ?? self::today();
        PosConfig::locked($spent) && throw ValidationException::withMessages(['spent_on' => 'هذه الفترة مقفلة (قفل الشهر).']);

        return [
            'title' => $d['title'], 'amount' => round((float) $d['amount'], 3), 'category_id' => $d['category_id'] ?? null,
            'spent_on' => $spent, 'status' => $status,
            'due_date' => $status === 'due' ? ($d['due_date'] ?? $spent) : null,
            'account_id' => $status === 'paid' ? $d['account_id'] : null, 'paid_on' => $status === 'paid' ? $spent : null,
            'repeat' => $d['repeat'] ?? 'none', 'note' => $d['note'] ?? null,
        ];
    }

    /** المصروف المدفوع = مبلغ خارج من الحساب */
    private function ledger(int $id): void
    {
        $e = DB::table('pos_expenses')->find($id);
        if ($e->status === 'paid' && $e->account_id) {
            Money::entry((int) $e->account_id, -(float) $e->amount, 'expense', 'expense', $id, $e->title, $e->paid_on ?: $e->spent_on);
        }
    }

    /** المتكرر: ينشئ المستحق القادم بعد الدفع */
    private function scheduleNext(object $e, Request $request): ?int
    {
        if ($e->repeat === 'none') {
            return null;
        }
        $base = Carbon::parse($e->due_date ?: $e->spent_on);
        $next = (match ($e->repeat) {
            'weekly' => $base->addWeek(), 'yearly' => $base->addYear(), default => $base->addMonthNoOverflow(),
        })->toDateString();
        if (DB::table('pos_expenses')->where('title', $e->title)->where('status', 'due')->where('due_date', $next)->exists()) {
            return null;
        }
        $id = DB::table('pos_expenses')->insertGetId([
            'category_id' => $e->category_id, 'title' => $e->title, 'amount' => $e->amount, 'spent_on' => $next, 'status' => 'due', 'due_date' => $next,
            'repeat' => $e->repeat, 'note' => $e->note, 'admin_id' => $this->adminId($request), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pos_expenses')->where('id', $id)->update(['number' => Inventory::number('pos_expenses', 'EXP', $id)]);

        return $id;
    }

    // ===== التصنيفات والميزانية =====

    /** GET systempos/expense-categories?month=YYYY-MM — التصنيفات مع مصروف الشهر مقابل الميزانية (106) */
    public function categories(Request $request): JsonResponse
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : now('Asia/Kuwait')->format('Y-m');
        $from = $month.'-01';
        $to = Carbon::parse($from)->endOfMonth()->toDateString();
        $spent = DB::table('pos_expenses')->whereBetween('spent_on', [$from, $to])->groupBy('category_id')->selectRaw('category_id, SUM(amount) as s')->pluck('s', 'category_id');
        $cats = DB::table('pos_expense_categories')->orderBy('sort_order')->orderBy('id')->get()->map(function ($c) use ($spent) {
            $s = round((float) ($spent[$c->id] ?? 0), 3);
            $b = $c->monthly_budget !== null ? (float) $c->monthly_budget : null;

            return ['id' => $c->id, 'name' => $c->name, 'monthly_budget' => $b, 'is_active' => (bool) $c->is_active, 'spent' => $s,
                'used_pct' => $b ? round($s / $b * 100, 1) : null, 'over' => $b !== null && $s > $b];
        });
        $budget = $cats->sum(fn ($c) => $c['monthly_budget'] ?? 0);

        return response()->json(['month' => $month, 'categories' => $cats, 'budget' => round($budget, 3),
            'spent' => round((float) $spent->sum(), 3), 'uncategorized' => round((float) ($spent[''] ?? 0), 3), 'repeat' => self::REPEAT]);
    }

    /** POST systempos/expense-categories {id?, name, monthly_budget, is_active} */
    public function saveCategory(Request $request): JsonResponse
    {
        $d = $request->validate([
            'id' => ['nullable', 'integer', 'exists:pos_expense_categories,id'],
            'name' => ['required', 'string', 'max:100'],
            'monthly_budget' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'is_active' => ['nullable', 'boolean'],
        ], ['name.*' => 'اكتب اسم التصنيف.']);
        $row = ['name' => $d['name'], 'monthly_budget' => isset($d['monthly_budget']) && $d['monthly_budget'] !== '' ? round((float) $d['monthly_budget'], 3) : null, 'is_active' => (bool) ($d['is_active'] ?? true)];
        if (! empty($d['id'])) {
            DB::table('pos_expense_categories')->where('id', $d['id'])->update($row);
        } else {
            $d['id'] = DB::table('pos_expense_categories')->insertGetId($row + ['sort_order' => (int) DB::table('pos_expense_categories')->max('sort_order') + 1]);
        }

        return response()->json(['message' => 'تم الحفظ.', 'id' => $d['id']]);
    }
}
