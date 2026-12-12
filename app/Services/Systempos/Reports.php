<?php

namespace App\Services\Systempos;

use App\Http\Controllers\Systempos\SupplierController;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * تقارير الفلوس والأرباح (المرحلة 2 و 6)
 * - المبيعات = فواتير المحل المكتملة (pos_sales) + الطلبات الأونلاين غير الملغية (orders) (159)
 * - التكلفة = تكلفة القطعة وقت البيع (pos_sale_items.unit_cost / order_items.unit_cost، وإلا متوسط التكلفة الحالي)
 * - صافي الربح = المبيعات − التكلفة + رسوم الشحن − تكلفة التوصيل الفعلية (160) − عمولات الدفع (161) − المصاريف (102)
 * التواريخ بتوقيت الكويت، والقاعدة تحفظ UTC (الكويت = UTC+3 بدون توقيت صيفي).
 */
class Reports
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = PosConfig::get();
    }

    /** [بداية UTC, نهاية UTC حصرية] لفترة بتواريخ الكويت */
    public static function utc(string $from, string $to): array
    {
        $a = Carbon::parse($from, 'Asia/Kuwait')->startOfDay()->utc()->toDateTimeString();
        $b = Carbon::parse($to, 'Asia/Kuwait')->addDay()->startOfDay()->utc()->toDateTimeString();

        return [$a, $b];
    }

    /** تاريخ الكويت في SQL */
    public static function kwDate(string $col): string
    {
        return "DATE(DATE_ADD({$col}, INTERVAL 3 HOUR))";
    }

    /** فواتير المحل المكتملة في الفترة */
    public function posSales(string $from, string $to)
    {
        [$a, $b] = self::utc($from, $to);

        return DB::table('pos_sales as s')->where('s.status', 'completed')->whereNotIn('s.kind', ['quote'])->where('s.completed_at', '>=', $a)->where('s.completed_at', '<', $b);
    }

    /** الطلبات الأونلاين التي تدخل الأرباح في الفترة */
    public function onlineOrders(string $from, string $to)
    {
        [$a, $b] = self::utc($from, $to);
        $q = DB::table('orders as o')->where('o.created_at', '>=', $a)->where('o.created_at', '<', $b);

        return $this->cfg['online_profit'] === 'completed' ? $q->where('o.status', 'completed') : $q->whereNotIn('o.status', ['cancelled', 'refunded']);
    }

    /** تكلفة التوصيل الفعلية للطلب (SQL) */
    private function deliveryCostSql(): string
    {
        $def = (float) $this->cfg['delivery_cost'];

        return "COALESCE(o.delivery_cost, CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(o.shipping_address, '$.pickup')) = 'true' THEN 0 ELSE {$def} END)";
    }

    /** ملخص الأرباح من تاريخ لتاريخ (111) */
    public function profit(string $from, string $to, bool $series = true): array
    {
        $pos = $this->posSales($from, $to);
        $posRow = (clone $pos)->selectRaw('COUNT(*) as n, COALESCE(SUM(s.total - s.refunded),0) as revenue, COALESCE(SUM(s.discount),0) as discount')->first();
        $posCost = (float) DB::table('pos_sale_items as i')->joinSub((clone $pos)->select('s.id'), 'x', 'x.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->selectRaw('COALESCE(SUM((i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0)),0) as c')->value('c');
        [$a, $b] = self::utc($from, $to);
        $posFees = (float) DB::table('pos_sale_payments')->where('created_at', '>=', $a)->where('created_at', '<', $b)->sum('fee');

        $on = $this->onlineOrders($from, $to);
        $dc = $this->deliveryCostSql();
        $onRow = (clone $on)->selectRaw("COUNT(*) as n, COALESCE(SUM(o.subtotal - o.discount),0) as revenue, COALESCE(SUM(o.shipping_fee),0) as shipping,
            COALESCE(SUM(o.discount),0) as discount, COALESCE(SUM({$dc}),0) as delivery")->first();
        $onCost = (float) DB::table('order_items as i')->joinSub((clone $on)->select('o.id'), 'x', 'x.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->selectRaw('COALESCE(SUM(i.qty * COALESCE(i.unit_cost, v.cost, 0)),0) as c')->value('c');
        $onFees = 0.0;
        if ($this->cfg['fees']['online_knet']) {
            foreach ((clone $on)->whereIn('o.payment_method', ['knet', 'card'])->get(['o.payment_method', 'o.total']) as $o) {
                $onFees += PosConfig::fee($o->payment_method, (float) $o->total, $this->cfg);
            }
        }
        $missing = DB::table('pos_sale_items as i')->joinSub((clone $pos)->select('s.id'), 'x', 'x.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->where('i.is_service', false)->whereNull('i.unit_cost')->whereNull('v.cost')->count()
            + DB::table('order_items as i')->joinSub((clone $on)->select('o.id'), 'x', 'x.id', '=', 'i.order_id')
                ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->whereNull('i.unit_cost')->whereNull('v.cost')->count();

        $exp = DB::table('pos_expenses as e')->leftJoin('pos_expense_categories as c', 'c.id', '=', 'e.category_id')
            ->whereBetween('e.spent_on', [$from, $to]);
        $expTotal = (float) (clone $exp)->sum('e.amount');
        $byCat = (clone $exp)->groupBy('e.category_id', 'c.name')->selectRaw('e.category_id as id, COALESCE(c.name, "بدون تصنيف") as name, SUM(e.amount) as amount')
            ->orderByDesc('amount')->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'amount' => round((float) $r->amount, 3)]);

        // الصيانة المسلّمة في الفترة (99): السعر إيراد وقطع الغيار تكلفة
        [$ra, $rb] = self::utc($from, $to);
        $rep = \Illuminate\Support\Facades\Schema::hasTable('pos_repairs') ? DB::table('pos_repairs')->where('status', 'delivered')->where('delivered_at', '>=', $ra)->where('delivered_at', '<', $rb)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(price),0) as revenue, COALESCE(SUM(parts_cost),0) as cost')->first() : (object) ['n' => 0, 'revenue' => 0, 'cost' => 0];

        $revenue = (float) $posRow->revenue + (float) $onRow->revenue + (float) $rep->revenue;
        $cogs = $posCost + $onCost + (float) $rep->cost;
        $gross = $revenue - $cogs;
        $fees = $posFees + $onFees;
        $net = $gross + (float) $onRow->shipping - (float) $onRow->delivery - $fees - $expTotal;
        $r3 = fn ($v) => round((float) $v, 3);

        $out = [
            'from' => $from, 'to' => $to,
            'pos' => ['count' => (int) $posRow->n, 'revenue' => $r3($posRow->revenue), 'cost' => $r3($posCost), 'profit' => $r3($posRow->revenue - $posCost), 'discount' => $r3($posRow->discount), 'fees' => $r3($posFees)],
            'online' => ['count' => (int) $onRow->n, 'revenue' => $r3($onRow->revenue), 'cost' => $r3($onCost), 'profit' => $r3($onRow->revenue - $onCost),
                'shipping' => $r3($onRow->shipping), 'delivery_cost' => $r3($onRow->delivery), 'discount' => $r3($onRow->discount), 'fees' => $r3($onFees)],
            'repairs' => ['count' => (int) $rep->n, 'revenue' => $r3($rep->revenue), 'cost' => $r3($rep->cost), 'profit' => $r3($rep->revenue - $rep->cost)],
            'revenue' => $r3($revenue), 'cogs' => $r3($cogs), 'gross_profit' => $r3($gross),
            'shipping_income' => $r3($onRow->shipping), 'delivery_cost' => $r3($onRow->delivery), 'fees' => $r3($fees),
            'expenses' => $r3($expTotal), 'expenses_by_category' => $byCat,
            'net_profit' => $r3($net), 'margin' => $revenue > 0 ? round($gross / $revenue * 100, 1) : null,
            'net_margin' => $revenue > 0 ? round($net / $revenue * 100, 1) : null,
            'missing_cost' => $missing,
            'orders' => (int) $posRow->n + (int) $onRow->n,
            'average' => ($posRow->n + $onRow->n) > 0 ? $r3($revenue / ($posRow->n + $onRow->n)) : 0,
        ];
        if ($series) {
            $out['days'] = $this->series($from, $to);
        }

        return $out;
    }

    /** المبيعات والربح الإجمالي لكل يوم */
    public function series(string $from, string $to): array
    {
        $days = [];
        $d = Carbon::parse($from);
        $end = Carbon::parse($to);
        if ($d->diffInDays($end) > 400) {
            return [];
        }
        for (; $d->lte($end); $d->addDay()) {
            $days[$d->toDateString()] = ['date' => $d->toDateString(), 'revenue' => 0.0, 'profit' => 0.0, 'count' => 0];
        }
        $kd = self::kwDate('s.completed_at');
        foreach ((clone $this->posSales($from, $to))->groupByRaw($kd)->selectRaw("{$kd} as d, COUNT(*) as n, SUM(s.total - s.refunded) as r")->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d]['revenue'] += (float) $r->r;
                $days[$r->d]['count'] += (int) $r->n;
            }
        }
        foreach (DB::table('pos_sale_items as i')->joinSub((clone $this->posSales($from, $to))->select('s.id', 's.completed_at'), 'x', 'x.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->groupByRaw(self::kwDate('x.completed_at'))->selectRaw(self::kwDate('x.completed_at').' as d, SUM((i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0)) as c')->get() as $r) {
            isset($days[$r->d]) && $days[$r->d]['profit'] -= (float) $r->c;
        }
        $ko = self::kwDate('o.created_at');
        foreach ((clone $this->onlineOrders($from, $to))->groupByRaw($ko)->selectRaw("{$ko} as d, COUNT(*) as n, SUM(o.subtotal - o.discount) as r")->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d]['revenue'] += (float) $r->r;
                $days[$r->d]['count'] += (int) $r->n;
            }
        }
        foreach (DB::table('order_items as i')->joinSub((clone $this->onlineOrders($from, $to))->select('o.id', 'o.created_at'), 'x', 'x.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->groupByRaw(self::kwDate('x.created_at'))->selectRaw(self::kwDate('x.created_at').' as d, SUM(i.qty * COALESCE(i.unit_cost, v.cost, 0)) as c')->get() as $r) {
            isset($days[$r->d]) && $days[$r->d]['profit'] -= (float) $r->c;
        }

        return array_values(array_map(fn ($x) => ['date' => $x['date'], 'count' => $x['count'], 'revenue' => round($x['revenue'], 3), 'profit' => round($x['revenue'] + $x['profit'], 3)], $days));
    }

    /**
     * بنود المبيعات (محل + أونلاين) بعد توزيع خصم الفاتورة والمرتجع — أساس تقارير المنتج/القسم/العلامة (113)
     * أعمدة: product_id, variant_id, qty, revenue, cost, list_value
     */
    public function lines(string $from, string $to)
    {
        $pos = DB::table('pos_sale_items as i')->joinSub((clone $this->posSales($from, $to))->select('s.id', 's.subtotal', 's.total'), 's', 's.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->where('i.qty', '>', 0)
            ->selectRaw("i.product_id, i.variant_id, MAX(i.name) as name, 'pos' as src, SUM(i.qty - i.returned_qty) as qty,
                SUM(i.line_total * (i.qty - i.returned_qty) / i.qty * (CASE WHEN s.subtotal > 0 THEN s.total / s.subtotal ELSE 1 END)) as revenue,
                SUM((i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0)) as cost, SUM((i.qty - i.returned_qty) * i.list_price) as list_value,
                SUM(CASE WHEN i.unit_cost IS NULL AND v.cost IS NULL AND i.is_service = 0 THEN 1 ELSE 0 END) as no_cost")
            ->groupBy('i.product_id', 'i.variant_id');
        $on = DB::table('order_items as i')->joinSub((clone $this->onlineOrders($from, $to))->select('o.id', 'o.subtotal', 'o.discount'), 'o', 'o.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->selectRaw("i.product_id, i.variant_id, MAX(i.name_ar) as name, 'online' as src, SUM(i.qty) as qty,
                SUM(i.line_total * (CASE WHEN o.subtotal > 0 THEN (o.subtotal - o.discount) / o.subtotal ELSE 1 END)) as revenue,
                SUM(i.qty * COALESCE(i.unit_cost, v.cost, 0)) as cost, SUM(i.line_total) as list_value,
                SUM(CASE WHEN i.unit_cost IS NULL AND v.cost IS NULL THEN 1 ELSE 0 END) as no_cost")
            ->groupBy('i.product_id', 'i.variant_id');

        return $pos->unionAll($on);
    }

    /** ربح كل منتج / قسم / علامة (113، 114) */
    public function breakdown(string $from, string $to, string $by, string $source = 'all'): array
    {
        $lines = DB::query()->fromSub($this->lines($from, $to), 'l')->when($source !== 'all', fn ($q) => $q->where('l.src', $source));
        $q = DB::query()->fromSub($lines, 'l')->leftJoin('products as p', 'p.id', '=', 'l.product_id');
        if ($by === 'category') {
            $q->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->groupBy('p.category_id', 'c.name_ar')
                ->selectRaw('p.category_id as id, COALESCE(c.name_ar, "بدون قسم") as name');
        } elseif ($by === 'brand') {
            $q->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')->groupBy('p.brand_id', 'b.name')
                ->selectRaw('p.brand_id as id, COALESCE(b.name, "بدون علامة") as name');
        } elseif ($by === 'source') {
            $q->groupBy('l.src')->selectRaw('l.src as id, l.src as name');
        } else {
            $q->groupBy('l.product_id')->selectRaw('l.product_id as id, COALESCE(MAX(p.name_ar), MAX(l.name)) as name');
        }
        $rows = $q->selectRaw('SUM(l.qty) as qty, SUM(l.revenue) as revenue, SUM(l.cost) as cost, SUM(l.no_cost) as no_cost')->orderByDesc('revenue')->limit(500)->get();
        $total = (float) $rows->sum('revenue');

        return $rows->map(function ($r) use ($total, $by) {
            $rev = (float) $r->revenue;
            $profit = $rev - (float) $r->cost;
            $m = $rev > 0 ? round($profit / $rev * 100, 1) : null;

            return [
                'id' => $r->id, 'name' => $by === 'source' ? ($r->name === 'pos' ? 'المحل' : 'الموقع والتطبيق') : $r->name,
                'qty' => (int) $r->qty, 'revenue' => round($rev, 3), 'cost' => round((float) $r->cost, 3), 'profit' => round($profit, 3),
                'margin' => $m, 'color' => $this->color($m), 'share' => $total > 0 ? round($rev / $total * 100, 1) : 0, 'no_cost' => (int) $r->no_cost,
            ];
        })->all();
    }

    /** لون هامش الربح (114) */
    public function color(?float $m): string
    {
        if ($m === null) {
            return 'none';
        }

        return $m < (float) $this->cfg['margin']['low'] ? 'red' : ($m < (float) $this->cfg['margin']['mid'] ? 'yellow' : 'green');
    }

    /** ربح كل فاتورة (115): فواتير المحل + الطلبات الأونلاين */
    public function invoices(string $from, string $to, string $source = 'all', int $page = 1, int $per = 50): array
    {
        $pos = DB::table('pos_sale_items as i')->joinSub((clone $this->posSales($from, $to))->select('s.*'), 's', 's.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->groupBy('s.id', 's.number', 's.completed_at', 's.total', 's.refunded', 's.customer_name', 's.customer_phone')
            ->selectRaw("'pos' as src, s.id, s.number, s.completed_at as at, s.total - s.refunded as revenue,
                SUM((i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0)) as cost, COALESCE(s.customer_name, s.customer_phone) as customer, 0 as shipping, 0 as delivery");
        $dc = $this->deliveryCostSql();
        $on = DB::table('order_items as i')->joinSub((clone $this->onlineOrders($from, $to))->select('o.*'), 'o', 'o.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->groupBy('o.id', 'o.order_number', 'o.created_at', 'o.subtotal', 'o.discount', 'o.customer_name', 'o.shipping_fee', 'o.delivery_cost', 'o.shipping_address')
            ->selectRaw("'online' as src, o.id, o.order_number as number, o.created_at as at, o.subtotal - o.discount as revenue,
                SUM(i.qty * COALESCE(i.unit_cost, v.cost, 0)) as cost, o.customer_name as customer, o.shipping_fee as shipping, {$dc} as delivery");
        $u = match ($source) {
            'pos' => $pos, 'online' => $on, default => $pos->unionAll($on),
        };
        $q = DB::query()->fromSub($u, 'x');
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('at')->forPage($page, $per)->get()->map(function ($r) {
            $rev = (float) $r->revenue;
            $profit = $rev - (float) $r->cost + (float) $r->shipping - (float) $r->delivery;
            $m = $rev > 0 ? round(($rev - (float) $r->cost) / $rev * 100, 1) : null;

            return ['src' => $r->src, 'id' => (int) $r->id, 'number' => $r->number, 'at' => $r->at, 'customer' => $r->customer,
                'revenue' => round($rev, 3), 'cost' => round((float) $r->cost, 3), 'shipping' => round((float) $r->shipping, 3), 'delivery' => round((float) $r->delivery, 3),
                'profit' => round($profit, 3), 'margin' => $m, 'color' => $this->color($m)];
        });

        return ['invoices' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per))];
    }

    /** المبالغ المستحقة على العملاء (الآجل، 60) */
    public static function receivables(): float
    {
        return round((float) DB::table('pos_sales')->where('status', 'completed')->selectRaw('COALESCE(SUM(GREATEST(total - refunded - paid, 0)),0) as d')->value('d'), 3);
    }

    /** عرابين وحجوزات مدفوعة لم تُسلَّم بعد (التزام على المحل) */
    public static function deposits(): float
    {
        return round((float) DB::table('pos_sales')->where('status', 'open')->sum('paid'), 3);
    }

    /** رأس المال الحالي (112) والميزانية (177) */
    public function capital(?string $asOf = null): array
    {
        $asOf ??= now('Asia/Kuwait')->toDateString();
        $inv = Inventory::value();
        $cash = Money::balances($asOf, true);
        $cashTotal = round(collect($cash)->sum('balance'), 3);
        $recv = self::receivables();
        $supDues = round(collect(SupplierController::openPurchases(null))->sum('remaining'), 3);
        $dueExp = round((float) DB::table('pos_expenses')->where('status', 'due')->sum('amount'), 3);
        $deposits = self::deposits();
        $assets = $cashTotal + $inv['cost_value'] + $recv;
        $liab = $supDues + $dueExp + $deposits;
        $ownerIn = (float) DB::table('pos_ledger')->where('type', 'owner_deposit')->where('entry_date', '<=', $asOf)->sum('amount');
        $ownerOut = -(float) DB::table('pos_ledger')->where('type', 'owner_withdraw')->where('entry_date', '<=', $asOf)->sum('amount');
        $opening = (float) DB::table('pos_accounts')->sum('opening_balance');
        $equity = $assets - $liab;
        $paidIn = $opening + $ownerIn - $ownerOut;

        return [
            'as_of' => $asOf,
            'assets' => ['cash' => $cashTotal, 'accounts' => $cash, 'inventory' => $inv['cost_value'], 'receivables' => $recv, 'total' => round($assets, 3)],
            'liabilities' => ['suppliers' => $supDues, 'expenses_due' => $dueExp, 'deposits' => $deposits, 'total' => round($liab, 3)],
            'equity' => [
                'net_worth' => round($equity, 3),
                'opening' => round($opening, 3), 'owner_deposits' => round($ownerIn, 3), 'owner_withdrawals' => round($ownerOut, 3),
                'paid_in' => round($paidIn, 3), 'retained' => round($equity - $paidIn, 3),
            ],
            'inventory' => $inv,
        ];
    }

    /** التدفق النقدي (176): الداخل والخارج حسب النوع والحساب */
    public function cashflow(string $from, string $to, ?int $accountId = null): array
    {
        $q = DB::table('pos_ledger')->whereBetween('entry_date', [$from, $to])->when($accountId, fn ($w) => $w->where('account_id', $accountId));
        $byType = (clone $q)->groupBy('type')->selectRaw('type, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as inflow, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as outflow')->get()
            ->map(fn ($r) => ['type' => $r->type, 'label' => Money::TYPES[$r->type] ?? $r->type, 'in' => round((float) $r->inflow, 3), 'out' => round((float) $r->outflow, 3)])->values();
        $prev = Carbon::parse($from)->subDay()->toDateString();
        $accounts = collect(Money::balances(null, true))->when($accountId, fn ($c) => $c->where('id', $accountId))->map(function ($a) use ($from, $to, $prev) {
            $before = (float) $a['opening_balance'] + (float) DB::table('pos_ledger')->where('account_id', $a['id'])->where('entry_date', '<=', $prev)->sum('amount');
            $in = (float) DB::table('pos_ledger')->where('account_id', $a['id'])->whereBetween('entry_date', [$from, $to])->where('amount', '>', 0)->sum('amount');
            $out = -(float) DB::table('pos_ledger')->where('account_id', $a['id'])->whereBetween('entry_date', [$from, $to])->where('amount', '<', 0)->sum('amount');

            return ['id' => $a['id'], 'name' => $a['name'], 'opening' => round($before, 3), 'in' => round($in, 3), 'out' => round($out, 3), 'closing' => round($before + $in - $out, 3)];
        })->values();
        $kd = 'entry_date';
        $days = (clone $q)->groupBy($kd)->orderBy($kd)->selectRaw("{$kd} as d, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as i, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as o")->get()
            ->map(fn ($r) => ['date' => $r->d, 'in' => round((float) $r->i, 3), 'out' => round((float) $r->o, 3)]);

        return [
            'from' => $from, 'to' => $to, 'by_type' => $byType, 'accounts' => $accounts, 'days' => $days,
            'in' => round($byType->sum('in'), 3), 'out' => round($byType->sum('out'), 3), 'net' => round($byType->sum('in') - $byType->sum('out'), 3),
        ];
    }

    /** ملخص يوم (117: تقرير نهاية اليوم Z) أو وردية */
    public function day(string $date, ?int $shiftId = null): array
    {
        [$a, $b] = self::utc($date, $date);
        $sales = DB::table('pos_sales')->where('status', 'completed')->where('kind', '!=', 'quote')
            ->when($shiftId, fn ($q) => $q->where('shift_id', $shiftId), fn ($q) => $q->where('completed_at', '>=', $a)->where('completed_at', '<', $b));
        $s = (clone $sales)->selectRaw('COUNT(*) as n, COALESCE(SUM(total),0) as total, COALESCE(SUM(discount),0) as discount, COALESCE(SUM(rounding),0) as rounding,
            COALESCE(SUM(refunded),0) as refunded, COALESCE(SUM(GREATEST(total - refunded - paid,0)),0) as credit')->first();
        $items = (int) DB::table('pos_sale_items')->whereIn('sale_id', (clone $sales)->select('id'))->sum('qty');
        $pay = DB::table('pos_sale_payments')->when($shiftId, fn ($q) => $q->where('shift_id', $shiftId), fn ($q) => $q->where('created_at', '>=', $a)->where('created_at', '<', $b))
            ->groupBy('method', 'kind')->selectRaw('method, kind, SUM(amount) as amount, SUM(fee) as fee, COUNT(*) as n')->get();
        $methods = [];
        foreach ($pay as $p) {
            $m = &$methods[$p->method];
            $m ??= ['method' => $p->method, 'amount' => 0.0, 'count' => 0, 'fee' => 0.0, 'sales' => 0.0, 'debts' => 0.0, 'deposits' => 0.0, 'refunds' => 0.0];
            $m['amount'] += (float) $p->amount;
            $m['count'] += (int) $p->n;
            $m['fee'] += (float) $p->fee;
            $key = ['payment' => 'sales', 'debt' => 'debts', 'deposit' => 'deposits', 'refund' => 'refunds'][$p->kind] ?? 'sales';
            $m[$key] += (float) $p->amount;
            unset($m);
        }
        $voids = DB::table('pos_sales')->where('status', 'void')
            ->when($shiftId, fn ($q) => $q->where('shift_id', $shiftId), fn ($q) => $q->where('voided_at', '>=', $a)->where('voided_at', '<', $b))
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total),0) as t')->first();
        $cashAcc = Money::accountFor('cash');
        $cashQ = DB::table('pos_ledger')->where('account_id', $cashAcc)->whereNotIn('type', ['sale', 'sale_void', 'debt_payment', 'deposit', 'refund']);
        if ($shiftId) {
            $sh = DB::table('pos_shifts')->find($shiftId);
            $cashQ->where('created_at', '>=', $sh->opened_at)->where('created_at', '<=', $sh->closed_at ?? now());
        } else {
            $cashQ->where('entry_date', $date);
        }
        $cashMoves = $cashQ->groupBy('type')->selectRaw('type, SUM(amount) as a')->pluck('a', 'type');
        $profit = $shiftId ? null : $this->profit($date, $date, false);
        $online = $shiftId ? null : (clone $this->onlineOrders($date, $date))->selectRaw('COUNT(*) as n, COALESCE(SUM(o.total),0) as t')->first();
        $top = DB::table('pos_sale_items')->whereIn('sale_id', (clone $sales)->select('id'))->groupBy('product_id')
            ->selectRaw('product_id, MAX(name) as name, SUM(qty) as qty, SUM(line_total) as total')->orderByDesc('qty')->limit(5)->get();

        return [
            'date' => $date, 'shift_id' => $shiftId,
            'sales' => ['count' => (int) $s->n, 'total' => round((float) $s->total, 3), 'items' => $items, 'discount' => round((float) $s->discount, 3),
                'rounding' => round((float) $s->rounding, 3), 'refunded' => round((float) $s->refunded, 3), 'credit' => round((float) $s->credit, 3),
                'average' => $s->n ? round((float) $s->total / $s->n, 3) : 0],
            'methods' => array_values(array_map(fn ($m) => array_map(fn ($v) => is_float($v) ? round($v, 3) : $v, $m), $methods)),
            'cash_sales' => round((float) ($methods['cash']['amount'] ?? 0), 3),
            'cash_moves' => collect($cashMoves)->map(fn ($v, $k) => ['type' => $k, 'label' => Money::TYPES[$k] ?? $k, 'amount' => round((float) $v, 3)])->values(),
            'voids' => ['count' => (int) $voids->n, 'total' => round((float) $voids->t, 3)],
            'online' => $online ? ['count' => (int) $online->n, 'total' => round((float) $online->t, 3)] : null,
            'profit' => $profit,
            'top' => $top,
        ];
    }

    /** شاشة «اليوم» للمالك (181) */
    public function today(): array
    {
        $today = now('Asia/Kuwait')->toDateString();
        $yday = now('Asia/Kuwait')->subDay()->toDateString();
        $t = $this->profit($today, $today, false);
        $y = $this->profit($yday, $yday, false);
        [$a, $b] = self::utc($today, $today);
        $hours = array_fill(0, 24, 0.0);
        foreach (DB::table('pos_sales')->where('status', 'completed')->where('completed_at', '>=', $a)->where('completed_at', '<', $b)
            ->selectRaw('HOUR(DATE_ADD(completed_at, INTERVAL 3 HOUR)) as h, SUM(total - refunded) as t')->groupBy('h')->get() as $r) {
            $hours[(int) $r->h] += (float) $r->t;
        }
        foreach (DB::table('orders')->whereNotIn('status', ['cancelled', 'refunded'])->where('created_at', '>=', $a)->where('created_at', '<', $b)
            ->selectRaw('HOUR(DATE_ADD(created_at, INTERVAL 3 HOUR)) as h, SUM(subtotal - discount) as t')->groupBy('h')->get() as $r) {
            $hours[(int) $r->h] += (float) $r->t;
        }
        $top = collect($this->breakdown($today, $today, 'product'))->take(5)->values();
        $recent = DB::table('pos_sales')->where('status', 'completed')->orderByDesc('completed_at')->limit(6)
            ->get(['id', 'number', 'total', 'completed_at', 'customer_name'])->map(fn ($r) => ['src' => 'pos', 'id' => $r->id, 'number' => $r->number, 'total' => (float) $r->total, 'at' => $r->completed_at, 'customer' => $r->customer_name]);
        $recentOn = DB::table('orders')->orderByDesc('id')->limit(6)->get(['id', 'order_number', 'total', 'created_at', 'customer_name', 'status'])
            ->map(fn ($r) => ['src' => 'online', 'id' => $r->id, 'number' => $r->order_number, 'total' => (float) $r->total, 'at' => $r->created_at, 'customer' => $r->customer_name, 'status' => $r->status]);
        $day = $this->day($today);
        $dueExp = DB::table('pos_expenses')->where('status', 'due')->whereNotNull('due_date')->where('due_date', '<=', now('Asia/Kuwait')->addDays(3)->toDateString())
            ->orderBy('due_date')->limit(5)->get(['id', 'title', 'amount', 'due_date']);

        return [
            'date' => $today, 'today' => $t, 'yesterday' => ['revenue' => $y['revenue'], 'net_profit' => $y['net_profit'], 'orders' => $y['orders'], 'gross_profit' => $y['gross_profit']],
            'hours' => array_map(fn ($v) => round($v, 3), $hours), 'top' => $top,
            'recent' => $recent->concat($recentOn)->sortByDesc('at')->take(8)->values(),
            'methods' => $day['methods'], 'open_shift' => DB::table('pos_shifts')->where('status', 'open')->count(),
            'receivables' => self::receivables(), 'expenses_due' => $dueExp,
            'low_stock' => DB::table('product_variants')->where('is_active', true)->where('stock_qty', '>', 0)->whereColumn('stock_qty', '<=', 'low_stock_threshold')->count(),
        ];
    }

    /**
     * تقارير الرقابة (المرحلة 6): مبيعات كل كاشير (120)، الفواتير الملغاة والمعدّلة (121)، البيع بأقل من السعر والخصومات (122).
     */
    public function control(string $from, string $to): array
    {
        [$a, $b] = self::utc($from, $to);
        $who = 'COALESCE(u.name, ad.name, \'—\')';
        $base = fn () => DB::table('pos_sales as s')->leftJoin('pos_users as u', 'u.id', '=', 's.pos_user_id')->leftJoin('admins as ad', 'ad.id', '=', 's.admin_id');
        $done = $base()->where('s.status', 'completed')->where('s.kind', '!=', 'quote')->where('s.completed_at', '>=', $a)->where('s.completed_at', '<', $b);
        $cashiers = (clone $done)->groupBy('s.pos_user_id', 's.admin_id')
            ->selectRaw("s.pos_user_id, s.admin_id, MAX({$who}) as name, COUNT(*) as n, SUM(s.total) as total, SUM(s.discount) as discount, SUM(s.refunded) as refunded,
                SUM(s.total - s.refunded - s.cost_total) as profit, SUM(CASE WHEN s.discount > 0 THEN 1 ELSE 0 END) as discounted")
            ->orderByDesc('total')->get();
        $voidQ = $base()->leftJoin('admins as vb', 'vb.id', '=', 's.voided_by')->where('s.status', 'void')->where('s.voided_at', '>=', $a)->where('s.voided_at', '<', $b);
        $voidBy = (clone $voidQ)->groupBy('s.pos_user_id', 's.admin_id')->selectRaw('s.pos_user_id, s.admin_id, COUNT(*) as n, SUM(s.total) as t')->get();
        $voids = (clone $voidQ)->orderByDesc('s.voided_at')->limit(200)
            ->get(['s.id', 's.number', 's.total', 's.void_reason', 's.voided_at', 's.customer_name', DB::raw("{$who} as cashier"), 'vb.name as voided_by']);
        $refunds = (clone $done)->where('s.refunded', '>', 0)->orderByDesc('s.completed_at')->limit(200)
            ->get(['s.id', 's.number', 's.total', 's.refunded', 's.completed_at', DB::raw("{$who} as cashier")]);
        $acts = DB::table('pos_activity as x')->leftJoin('pos_users as u', 'u.id', '=', 'x.pos_user_id')->leftJoin('admins as ad', 'ad.id', '=', 'x.admin_id')
            ->whereIn('x.action', ['held.delete', 'return', 'drawer'])->where('x.created_at', '>=', $a)->where('x.created_at', '<', $b)
            ->orderByDesc('x.id')->limit(200)->get(['x.id', 'x.action', 'x.details', 'x.created_at', 'x.ref_id', DB::raw("{$who} as cashier")])
            ->map(fn ($r) => ['id' => $r->id, 'action' => $r->action, 'label' => ['held.delete' => 'حذف فاتورة معلّقة', 'return' => 'مرتجع', 'drawer' => 'فتح الدرج'][$r->action],
                'details' => json_decode((string) $r->details, true) ?: [], 'at' => $r->created_at, 'ref_id' => $r->ref_id, 'cashier' => $r->cashier]);
        $below = [];
        $disc = [];
        foreach ((clone $done)->where(fn ($w) => $w->where('s.discount', '>', 0)->orWhere('s.meta', 'like', '%"below_cost":[{%')->orWhereRaw('s.total < CAST(JSON_UNQUOTE(JSON_EXTRACT(s.meta, \'$.list_total\')) AS DECIMAL(12,3)) - 0.0005'))
            ->orderByDesc('s.completed_at')->limit(500)
            ->get(['s.id', 's.number', 's.total', 's.discount', 's.discount_reason', 's.cost_total', 's.meta', 's.completed_at', DB::raw("{$who} as cashier")]) as $r) {
            $m = json_decode((string) $r->meta, true) ?: [];
            $list = (float) ($m['list_total'] ?? $r->total);
            $row = ['id' => $r->id, 'number' => $r->number, 'cashier' => $r->cashier, 'at' => $r->completed_at, 'total' => (float) $r->total, 'list_total' => round($list, 3),
                'off' => round(max(0, $list - (float) $r->total), 3), 'pct' => $list > 0 ? round(max(0, $list - (float) $r->total) / $list * 100, 1) : 0, 'reason' => $r->discount_reason];
            if (! empty($m['below_cost'])) {
                $below[] = $row + ['items' => $m['below_cost'], 'loss' => round(array_sum(array_map(fn ($i) => max(0, ($i['cost'] ?? 0) - ($i['price'] ?? 0)), $m['below_cost'])), 3)];
            }
            if ($row['off'] > 0) {
                $disc[] = $row;
            }
        }
        $vb = $voidBy->keyBy(fn ($r) => $r->pos_user_id.'-'.$r->admin_id);
        $rows = $cashiers->map(function ($c) use ($vb, $disc) {
            $v = $vb[$c->pos_user_id.'-'.$c->admin_id] ?? null;

            return ['pos_user_id' => $c->pos_user_id, 'admin_id' => $c->admin_id, 'name' => $c->name, 'count' => (int) $c->n, 'total' => round((float) $c->total, 3),
                'average' => $c->n ? round((float) $c->total / $c->n, 3) : 0, 'discount' => round((float) $c->discount, 3), 'discounted' => (int) $c->discounted,
                'refunded' => round((float) $c->refunded, 3), 'profit' => round((float) $c->profit, 3), 'voids' => (int) ($v->n ?? 0), 'voids_total' => round((float) ($v->t ?? 0), 3),
                'off_total' => round(array_sum(array_map(fn ($d) => $d['cashier'] === $c->name ? $d['off'] : 0, $disc)), 3)];
        })->values();

        return [
            'cashiers' => $rows,
            'voids' => $voids->map(fn ($r) => (array) $r + ['total' => (float) $r->total])->values(),
            'refunds' => $refunds,
            'activity' => $acts,
            'below' => $below,
            'discounts' => $disc,
            'totals' => ['voids' => $voids->count(), 'voids_total' => round($voids->sum('total'), 3), 'below' => count($below), 'below_loss' => round(array_sum(array_column($below, 'loss')), 3),
                'discounts' => count($disc), 'off' => round(array_sum(array_column($disc, 'off')), 3), 'refunded' => round($refunds->sum('refunded'), 3)],
        ];
    }

    /** نص التقرير اليومي لواتساب (118) */
    public function dailyText(string $date): string
    {
        $d = $this->day($date);
        $p = $d['profit'];
        $store = app(\App\Services\Settings::class)->get('store')['name_ar'] ?? '';
        $m = fn ($v) => number_format((float) $v, 3);
        $lines = ["📊 تقرير يوم {$date}".($store ? " — {$store}" : ''), ''];
        $lines[] = "🛒 مبيعات المحل: {$m($d['sales']['total'])} د.ك ({$d['sales']['count']} فاتورة)";
        $lines[] = "🌐 الطلبات الأونلاين: {$m($p['online']['revenue'])} د.ك ({$p['online']['count']} طلب)";
        $lines[] = "💰 إجمالي المبيعات: {$m($p['revenue'])} د.ك";
        $lines[] = "📈 الربح الإجمالي: {$m($p['gross_profit'])} د.ك";
        $lines[] = "🧾 المصاريف: {$m($p['expenses'])} د.ك";
        $lines[] = "✅ صافي الربح: {$m($p['net_profit'])} د.ك";
        if ($d['methods']) {
            $lines[] = '';
            $names = ['cash' => 'كاش', 'knet' => 'كي نت', 'card' => 'بطاقة', 'credit' => 'آجل', 'bank' => 'تحويل', 'link' => 'رابط دفع', 'balance' => 'رصيد'];
            foreach ($d['methods'] as $x) {
                $lines[] = '• '.($names[$x['method']] ?? $x['method']).": {$m($x['amount'])}";
            }
        }
        if ($d['voids']['count']) {
            $lines[] = "⚠️ فواتير ملغاة: {$d['voids']['count']} ({$m($d['voids']['total'])} د.ك)";
        }

        return implode("\n", $lines);
    }
}
