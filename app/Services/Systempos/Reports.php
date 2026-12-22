<?php

namespace App\Services\Systempos;

use App\Services\External;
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

    /** فواتير المحل المكتملة في الفترة — بدون الفواتير التي كلها منتجات خارجية (لا تدخل أبداً، حتى توصيلها) */
    public function posSales(string $from, string $to)
    {
        [$a, $b] = self::utc($from, $to);

        return External::joinSales(DB::table('pos_sales as s'))->whereRaw(External::saleCounts().' = 1')
            ->where('s.status', 'completed')->where('s.completed_at', '>=', $a)->where('s.completed_at', '<', $b);
    }

    /** الطلبات الأونلاين التي تدخل الأرباح في الفترة — بدون الطلبات التي كلها منتجات خارجية */
    public function onlineOrders(string $from, string $to)
    {
        [$a, $b] = self::utc($from, $to);
        $q = External::joinOrders(DB::table('orders as o'))->whereRaw(External::orderCounts().' = 1')->where('o.created_at', '>=', $a)->where('o.created_at', '<', $b);

        return $this->cfg['online_profit'] === 'completed' ? $q->where('o.status', 'completed') : $q->whereNotIn('o.status', ['cancelled', 'refunded']);
    }

    /** تعبيرات SQL لرسوم التوصيل وأجرة المندوب في فواتير المحل (قبل migration delivery_cost = صفر) */
    private static function posDelivery(): array
    {
        return \App\Support\Has::column('pos_sales', 'delivery_fee')
            ? ['COALESCE(s.delivery_fee, 0)', 'COALESCE(s.delivery_cost, 0)'] : ['0', '0'];
    }

    /** عمود رسوم التوصيل لاختيارات joinSub (قبل الـ migration: صفر بنفس الاسم) */
    private static function posFeeCol(): array
    {
        return \App\Support\Has::column('pos_sales', 'delivery_fee') ? ['s.delivery_fee', 's.delivery_cost']
            : [DB::raw('0 as delivery_fee'), DB::raw('NULL as delivery_cost')];
    }

    /** ملخص الأرباح من تاريخ لتاريخ (111) */
    public function profit(string $from, string $to, bool $series = true): array
    {
        $pos = $this->posSales($from, $to);
        // التوصيل: رسوم التوصيل على العميل وأجرة المندوب/شركة الشحن — تُحسب فقط حيث سُجّلت الأجرة (الطلبات الجديدة)
        [$pFee, $pCost] = self::posDelivery();
        // المنتجات الخارجية (External) تُطرح من المبيعات والعدد والخصم والعمولة — لا تدخل أي رقم
        [$xNet, $xGross, $xOwn, $xLines] = [External::saleAmount(), External::saleGross(), External::saleCounts(), External::saleLines()];
        [$oExt, $oOwn, $oLines] = [External::orderAmount(), External::orderCounts(), External::orderLines()];
        $posRow = (clone $pos)->selectRaw("COALESCE(SUM({$xOwn}),0) as n, COALESCE(SUM(s.total - s.refunded - {$pFee} - {$xNet}),0) as revenue,
            COALESCE(SUM(s.discount * COALESCE(1 - {$xLines} / NULLIF(s.subtotal, 0), 1)),0) as discount,
            COALESCE(SUM({$pFee}),0) as dfee, COALESCE(SUM({$pCost}),0) as dcost, COALESCE(SUM(CASE WHEN {$pCost} > 0 OR {$pFee} > 0 THEN 1 ELSE 0 END),0) as dn")->first();
        $posCost = (float) External::own(DB::table('pos_sale_items as i'), 'i')->joinSub((clone $pos)->select('s.id'), 'x', 'x.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->selectRaw('COALESCE(SUM((i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0)),0) as c')->value('c');
        [$a, $b] = self::utc($from, $to);
        $posFees = (float) External::joinSales(DB::table('pos_sale_payments as pp')->leftJoin('pos_sales as s', 's.id', '=', 'pp.sale_id'))
            ->where('pp.created_at', '>=', $a)->where('pp.created_at', '<', $b)
            ->selectRaw("COALESCE(SUM(pp.fee * COALESCE(1 - {$xGross} / NULLIF(s.total, 0), 1)),0) as f")->value('f');

        $on = $this->onlineOrders($from, $to);
        // رسوم الشحن تدخل فقط مع أجرتها (orders.delivery_cost)؛ الطلبات القديمة بدون أجرة: لا تُضاف ولا تُخصم
        $onRow = (clone $on)->selectRaw("COALESCE(SUM({$oOwn}),0) as n, COALESCE(SUM(o.subtotal - o.discount - {$oExt}),0) as revenue,
            COALESCE(SUM(o.discount * COALESCE(1 - {$oLines} / NULLIF(o.subtotal, 0), 1)),0) as discount,
            COALESCE(SUM(CASE WHEN o.delivery_cost IS NOT NULL THEN o.shipping_fee ELSE 0 END),0) as dfee, COALESCE(SUM(o.delivery_cost),0) as dcost,
            COALESCE(SUM(CASE WHEN o.delivery_cost IS NOT NULL THEN 1 ELSE 0 END),0) as dn")->first();
        $onCost = (float) External::own(DB::table('order_items as i'), 'i')->joinSub((clone $on)->select('o.id'), 'x', 'x.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->selectRaw('COALESCE(SUM(i.qty * COALESCE(i.unit_cost, v.cost, 0)),0) as c')->value('c');
        $onFees = 0.0;
        if ($this->cfg['fees']['online_knet']) {
            foreach ((clone $on)->whereIn('o.payment_method', ['knet', 'card'])->get(['o.payment_method', 'o.total', DB::raw("{$oExt} as ext")]) as $o) {
                $onFees += PosConfig::fee($o->payment_method, (float) $o->total, $this->cfg) * ($o->total > 0 ? 1 - (float) $o->ext / (float) $o->total : 1);
            }
        }
        $missing = External::own(DB::table('pos_sale_items as i'), 'i')->joinSub((clone $pos)->select('s.id'), 'x', 'x.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->where('i.is_service', false)->whereNull('i.unit_cost')->whereNull('v.cost')->count()
            + External::own(DB::table('order_items as i'), 'i')->joinSub((clone $on)->select('o.id'), 'x', 'x.id', '=', 'i.order_id')
                ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->whereNull('i.unit_cost')->whereNull('v.cost')->count();

        $exp = DB::table('pos_expenses as e')->leftJoin('pos_expense_categories as c', 'c.id', '=', 'e.category_id')
            ->whereBetween('e.spent_on', [$from, $to]);
        $expTotal = (float) (clone $exp)->sum('e.amount');
        $byCat = (clone $exp)->groupBy('e.category_id', 'c.name')->selectRaw('e.category_id as id, COALESCE(c.name, "بدون تصنيف") as name, SUM(e.amount) as amount')
            ->orderByDesc('amount')->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'amount' => round((float) $r->amount, 3)]);

        $products = (float) $posRow->revenue + (float) $onRow->revenue;
        $dFee = (float) $posRow->dfee + (float) $onRow->dfee;
        $dCost = (float) $posRow->dcost + (float) $onRow->dcost;
        $revenue = $products + $dFee;          // المبيعات = المنتجات + رسوم التوصيل (ما دفعه العملاء)
        $cogs = $posCost + $onCost;
        $gross = $products - $cogs;            // ربح المنتجات
        $fees = $posFees + $onFees;
        $net = $gross + ($dFee - $dCost) - $fees - $expTotal;   // أجرة المندوب تنخصم هنا
        $r3 = fn ($v) => round((float) $v, 3);

        $out = [
            'from' => $from, 'to' => $to,
            'pos' => ['count' => (int) $posRow->n, 'revenue' => $r3($posRow->revenue), 'cost' => $r3($posCost), 'profit' => $r3($posRow->revenue - $posCost), 'discount' => $r3($posRow->discount), 'fees' => $r3($posFees),
                'delivery_net' => $r3($posRow->dfee - $posRow->dcost)],
            'online' => ['count' => (int) $onRow->n, 'revenue' => $r3($onRow->revenue), 'cost' => $r3($onCost), 'profit' => $r3($onRow->revenue - $onCost),
                'discount' => $r3($onRow->discount), 'fees' => $r3($onFees), 'delivery_net' => $r3($onRow->dfee - $onRow->dcost)],
            'revenue' => $r3($revenue), 'products_revenue' => $r3($products), 'cogs' => $r3($cogs), 'gross_profit' => $r3($gross),
            'delivery' => ['count' => (int) $posRow->dn + (int) $onRow->dn, 'charged' => $r3($dFee), 'cost' => $r3($dCost), 'net' => $r3($dFee - $dCost)],
            'fees' => $r3($fees),
            'expenses' => $r3($expTotal), 'expenses_by_category' => $byCat,
            'net_profit' => $r3($net), 'margin' => $products > 0 ? round($gross / $products * 100, 1) : null,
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
        [, $pCost] = self::posDelivery();
        foreach ((clone $this->posSales($from, $to))->groupByRaw($kd)->selectRaw("{$kd} as d, SUM(".External::saleCounts().') as n, SUM(s.total - s.refunded - '.External::saleAmount().") as r, SUM({$pCost}) as dc")->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d]['revenue'] += (float) $r->r;
                $days[$r->d]['profit'] -= (float) $r->dc;
                $days[$r->d]['count'] += (int) $r->n;
            }
        }
        foreach (External::own(DB::table('pos_sale_items as i'), 'i')->joinSub((clone $this->posSales($from, $to))->select('s.id', 's.completed_at'), 'x', 'x.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->groupByRaw(self::kwDate('x.completed_at'))->selectRaw(self::kwDate('x.completed_at').' as d, SUM((i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0)) as c')->get() as $r) {
            isset($days[$r->d]) && $days[$r->d]['profit'] -= (float) $r->c;
        }
        $ko = self::kwDate('o.created_at');
        foreach ((clone $this->onlineOrders($from, $to))->groupByRaw($ko)->selectRaw("{$ko} as d, SUM(".External::orderCounts().') as n,
            SUM(o.subtotal - o.discount - '.External::orderAmount()." + CASE WHEN o.delivery_cost IS NOT NULL THEN o.shipping_fee ELSE 0 END) as r, SUM(COALESCE(o.delivery_cost, 0)) as dc")->get() as $r) {
            if (isset($days[$r->d])) {
                $days[$r->d]['revenue'] += (float) $r->r;
                $days[$r->d]['profit'] -= (float) $r->dc;
                $days[$r->d]['count'] += (int) $r->n;
            }
        }
        foreach (External::own(DB::table('order_items as i'), 'i')->joinSub((clone $this->onlineOrders($from, $to))->select('o.id', 'o.created_at'), 'x', 'x.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->groupByRaw(self::kwDate('x.created_at'))->selectRaw(self::kwDate('x.created_at').' as d, SUM(i.qty * COALESCE(i.unit_cost, v.cost, 0)) as c')->get() as $r) {
            isset($days[$r->d]) && $days[$r->d]['profit'] -= (float) $r->c;
        }

        return array_values(array_map(fn ($x) => ['date' => $x['date'], 'count' => $x['count'], 'revenue' => round($x['revenue'], 3), 'profit' => round($x['revenue'] + $x['profit'], 3)], $days));
    }

    /**
     * بنود المبيعات (محل + أونلاين) بعد توزيع خصم الفاتورة والمرتجع — أساس تقارير المنتج/القسم/العلامة (113)
     * أعمدة: product_id, variant_id, qty, revenue, cost, list_value
     * المنتجات الخارجية لا تدخل، ورسوم التوصيل وأجرته توزَّع على بضاعة المتجر في الفاتورة (xg = مجموع الأسطر الخارجية)
     */
    public function lines(string $from, string $to)
    {
        $pos = External::own(DB::table('pos_sale_items as i'), 'i')->joinSub((clone $this->posSales($from, $to))->select('s.id', 's.subtotal', 's.total', DB::raw(External::saleLines().' as xg'), ...self::posFeeCol()), 's', 's.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->where('i.qty', '>', 0)
            ->selectRaw("i.product_id, i.variant_id, MAX(i.name) as name, 'pos' as src, SUM(i.qty - i.returned_qty) as qty,
                SUM(i.line_total * (i.qty - i.returned_qty) / i.qty * (CASE WHEN s.subtotal > 0 THEN (s.total - COALESCE(s.delivery_fee, 0)) / s.subtotal ELSE 1 END)
                    + COALESCE(COALESCE(s.delivery_fee, 0) * i.line_total / NULLIF(s.subtotal - s.xg, 0), 0)) as revenue,
                SUM((i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0) + COALESCE(COALESCE(s.delivery_cost, 0) * i.line_total / NULLIF(s.subtotal - s.xg, 0), 0)) as cost,
                SUM((i.qty - i.returned_qty) * i.list_price) as list_value,
                SUM(CASE WHEN i.unit_cost IS NULL AND v.cost IS NULL AND i.is_service = 0 THEN 1 ELSE 0 END) as no_cost, 0 as is_delivery")
            ->groupBy('i.product_id', 'i.variant_id');
        $on = External::own(DB::table('order_items as i'), 'i')->joinSub((clone $this->onlineOrders($from, $to))->select('o.id', 'o.subtotal', 'o.discount', 'o.shipping_fee', 'o.delivery_cost', DB::raw(External::orderLines().' as xg')), 'o', 'o.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->selectRaw("i.product_id, i.variant_id, MAX(i.name_ar) as name, 'online' as src, SUM(i.qty) as qty,
                SUM(i.line_total * (CASE WHEN o.subtotal > 0 THEN (o.subtotal - o.discount) / o.subtotal ELSE 1 END)
                    + COALESCE(CASE WHEN o.delivery_cost IS NOT NULL THEN o.shipping_fee ELSE 0 END * i.line_total / NULLIF(o.subtotal - o.xg, 0), 0)) as revenue,
                SUM(i.qty * COALESCE(i.unit_cost, v.cost, 0) + COALESCE(COALESCE(o.delivery_cost, 0) * i.line_total / NULLIF(o.subtotal - o.xg, 0), 0)) as cost, SUM(i.line_total) as list_value,
                SUM(CASE WHEN i.unit_cost IS NULL AND v.cost IS NULL THEN 1 ELSE 0 END) as no_cost, 0 as is_delivery")
            ->groupBy('i.product_id', 'i.variant_id');
        $pos->unionAll($on);
        if (External::enabled()) {
            // فاتورة بضاعة المتجر فيها مجانية (0) ومعها منتج خارجي: التوصيل يبقى محسوباً في سطر مستقل حتى يطابق صفحة الأرباح
            [$pFee, $pCost] = self::posDelivery();
            [$xl, $ol] = [External::saleLines(), External::orderLines()];
            $cols = "NULL as product_id, NULL as variant_id, 'توصيل' as name";
            $pos->unionAll($this->posSales($from, $to)->whereRaw("{$xl} > 0 AND s.subtotal - {$xl} = 0 AND ({$pFee} > 0 OR {$pCost} > 0)")
                ->selectRaw("{$cols}, 'pos' as src, 0 as qty, {$pFee} as revenue, {$pCost} as cost, 0 as list_value, 0 as no_cost, 1 as is_delivery"))
                ->unionAll($this->onlineOrders($from, $to)->whereNotNull('o.delivery_cost')->whereRaw("{$ol} > 0 AND o.subtotal - {$ol} = 0")
                    ->selectRaw("{$cols}, 'online' as src, 0 as qty, o.shipping_fee as revenue, o.delivery_cost as cost, 0 as list_value, 0 as no_cost, 1 as is_delivery"));
        }

        return $pos;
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
            $q->groupBy('l.product_id', 'l.is_delivery')->selectRaw('l.product_id as id, COALESCE(MAX(p.name_ar), MAX(l.name)) as name');
        }
        $rows = $q->selectRaw('SUM(l.qty) as qty, SUM(l.revenue) as revenue, SUM(l.cost) as cost, SUM(l.no_cost) as no_cost')->orderByDesc('revenue')->limit(500)->get();
        $total = (float) $rows->sum('revenue');
        $imgs = $by === 'product' ? DB::table('product_images')->whereIn('product_id', $rows->pluck('id')->filter())->orderBy('sort_order')->orderBy('id')
            ->get(['product_id', 'url'])->groupBy('product_id')->map(fn ($g) => ltrim((string) $g->first()->url, '/')) : collect();

        return $rows->map(function ($r) use ($total, $by, $imgs) {
            $rev = (float) $r->revenue;
            $profit = $rev - (float) $r->cost;
            $m = $rev > 0 ? round($profit / $rev * 100, 1) : null;

            return [
                'id' => $by === 'source' || $r->id === null ? $r->id : (int) $r->id, 'name' => $by === 'source' ? ($r->name === 'pos' ? 'المحل' : 'الموقع والتطبيق') : $r->name,
                'qty' => (int) $r->qty, 'revenue' => round($rev, 3), 'cost' => round((float) $r->cost, 3), 'profit' => round($profit, 3),
                'margin' => $m, 'color' => $this->color($m), 'share' => $total > 0 ? round($rev / $total * 100, 1) : 0, 'no_cost' => (int) $r->no_cost,
            ] + ($by === 'product' ? ['image' => $imgs[$r->id] ?? null] : []);
        })->all();
    }

    /**
     * كل مبيعات منتج واحد (المحل + الأونلاين) في الفترة — صفحة «مبيعات المنتج» من «تقارير الشركة»
     * الإيراد بعد توزيع خصم الفاتورة والمرتجع (نفس حساب lines)، والتكلفة وقت البيع وإلا متوسط التكلفة.
     */
    public function productSales(int $pid, string $from, string $to): array
    {
        $p = DB::table('products')->find($pid);
        $pos = External::own(DB::table('pos_sale_items as i'), 'i')->joinSub((clone $this->posSales($from, $to))->select('s.id', 's.number', 's.completed_at', 's.subtotal', 's.total', DB::raw(External::saleLines().' as xg'), 's.customer_name', 's.customer_phone', ...self::posFeeCol()), 's', 's.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->where('i.product_id', $pid)->where('i.qty', '>', 0)
            ->groupBy('s.id', 's.number', 's.completed_at', 's.customer_name', 's.customer_phone')
            ->selectRaw("'pos' as src, s.id, s.number, s.completed_at as at, COALESCE(s.customer_name, s.customer_phone) as customer,
                MAX(i.variant_name) as variant, SUM(i.qty - i.returned_qty) as qty, SUM(i.returned_qty) as returned,
                SUM(i.line_total * (i.qty - i.returned_qty) / i.qty * (CASE WHEN s.subtotal > 0 THEN (s.total - COALESCE(s.delivery_fee, 0)) / s.subtotal ELSE 1 END)
                    + COALESCE(COALESCE(s.delivery_fee, 0) * i.line_total / NULLIF(s.subtotal - s.xg, 0), 0)) as revenue,
                SUM((i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0) + COALESCE(COALESCE(s.delivery_cost, 0) * i.line_total / NULLIF(s.subtotal - s.xg, 0), 0)) as cost");
        $on = External::own(DB::table('order_items as i'), 'i')->joinSub((clone $this->onlineOrders($from, $to))->select('o.id', 'o.order_number', 'o.created_at', 'o.subtotal', 'o.discount', DB::raw(External::orderLines().' as xg'), 'o.customer_name', 'o.shipping_fee', 'o.delivery_cost'), 'o', 'o.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->where('i.product_id', $pid)
            ->groupBy('o.id', 'o.order_number', 'o.created_at', 'o.customer_name')
            ->selectRaw("'online' as src, o.id, o.order_number as number, o.created_at as at, o.customer_name as customer,
                NULL as variant, SUM(i.qty) as qty, 0 as returned,
                SUM(i.line_total * (CASE WHEN o.subtotal > 0 THEN (o.subtotal - o.discount) / o.subtotal ELSE 1 END)
                    + COALESCE(CASE WHEN o.delivery_cost IS NOT NULL THEN o.shipping_fee ELSE 0 END * i.line_total / NULLIF(o.subtotal - o.xg, 0), 0)) as revenue,
                SUM(i.qty * COALESCE(i.unit_cost, v.cost, 0) + COALESCE(COALESCE(o.delivery_cost, 0) * i.line_total / NULLIF(o.subtotal - o.xg, 0), 0)) as cost");
        $rows = DB::query()->fromSub($pos->unionAll($on), 'x')->orderByDesc('at')->limit(1000)->get()->map(function ($r) {
            $rev = (float) $r->revenue;
            $profit = $rev - (float) $r->cost;

            return ['src' => $r->src, 'id' => (int) $r->id, 'number' => $r->number, 'at' => $r->at, 'customer' => $r->customer, 'variant' => $r->variant,
                'qty' => (int) $r->qty, 'returned' => (int) $r->returned, 'revenue' => round($rev, 3), 'cost' => round((float) $r->cost, 3),
                'profit' => round($profit, 3), 'margin' => $rev > 0 ? round($profit / $rev * 100, 1) : null];
        });
        $rev = (float) $rows->sum('revenue');
        $cost = (float) $rows->sum('cost');
        $img = DB::table('product_images')->where('product_id', $pid)->orderBy('sort_order')->orderBy('id')->value('url');

        return [
            'product' => ['id' => $pid, 'name' => $p->name_ar ?? ($rows->first()['name'] ?? 'منتج محذوف'), 'exists' => (bool) $p, 'image' => $img ? ltrim($img, '/') : null],
            'from' => $from, 'to' => $to, 'sales' => $rows->values()->all(),
            'totals' => ['count' => $rows->count(), 'qty' => (int) $rows->sum('qty'), 'revenue' => round($rev, 3), 'cost' => round($cost, 3), 'profit' => round($rev - $cost, 3),
                'margin' => $rev > 0 ? round(($rev - $cost) / $rev * 100, 1) : null,
                'pos' => (int) $rows->where('src', 'pos')->sum('qty'), 'online' => (int) $rows->where('src', 'online')->sum('qty')],
        ];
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
        [, $pCost] = self::posDelivery();
        // المنتج الخارجي لا يدخل: يُطرح من مبيعات الفاتورة، والفاتورة التي كلها خارجية لا تظهر
        $own = External::ownLine('i');
        $pos = DB::table('pos_sale_items as i')->joinSub((clone $this->posSales($from, $to))->select('s.*', DB::raw(External::saleAmount().' as xn')), 's', 's.id', '=', 'i.sale_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->groupBy('s.id', 's.number', 's.completed_at', 's.total', 's.refunded', 's.customer_name', 's.customer_phone')
            ->selectRaw("'pos' as src, s.id, s.number, s.completed_at as at, s.total - s.refunded - MAX(s.xn) as revenue,
                SUM(CASE WHEN {$own} THEN (i.qty - i.returned_qty) * COALESCE(i.unit_cost, v.cost, 0) ELSE 0 END) + MAX({$pCost}) as cost, COALESCE(s.customer_name, s.customer_phone) as customer");
        $on = DB::table('order_items as i')->joinSub((clone $this->onlineOrders($from, $to))->select('o.*', DB::raw(External::orderAmount().' as xn')), 'o', 'o.id', '=', 'i.order_id')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->groupBy('o.id', 'o.order_number', 'o.created_at', 'o.subtotal', 'o.discount', 'o.customer_name', 'o.shipping_fee', 'o.delivery_cost')
            ->selectRaw("'online' as src, o.id, o.order_number as number, o.created_at as at,
                o.subtotal - o.discount - MAX(o.xn) + CASE WHEN o.delivery_cost IS NOT NULL THEN o.shipping_fee ELSE 0 END as revenue,
                SUM(CASE WHEN {$own} THEN i.qty * COALESCE(i.unit_cost, v.cost, 0) ELSE 0 END) + COALESCE(o.delivery_cost, 0) as cost, o.customer_name as customer");
        $u = match ($source) {
            'pos' => $pos, 'online' => $on, default => $pos->unionAll($on),
        };
        $q = DB::query()->fromSub($u, 'x');
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('at')->forPage($page, $per)->get()->map(function ($r) {
            $rev = (float) $r->revenue;
            $profit = $rev - (float) $r->cost;
            $m = $rev > 0 ? round(($rev - (float) $r->cost) / $rev * 100, 1) : null;

            return ['src' => $r->src, 'id' => (int) $r->id, 'number' => $r->number, 'at' => $r->at, 'customer' => $r->customer,
                'revenue' => round($rev, 3), 'cost' => round((float) $r->cost, 3),
                'profit' => round($profit, 3), 'margin' => $m, 'color' => $this->color($m)];
        });

        return ['invoices' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per))];
    }

    /** المبالغ المستحقة على العملاء (الآجل، 60) */
    public static function receivables(): float
    {
        return round((float) DB::table('pos_sales')->where('status', 'completed')->selectRaw('COALESCE(SUM(GREATEST(total - refunded - paid, 0)),0) as d')->value('d'), 3);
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
        $assets = $cashTotal + $inv['cost_value'] + $recv;
        $liab = $supDues + $dueExp;
        $ownerIn = (float) DB::table('pos_ledger')->where('type', 'owner_deposit')->where('entry_date', '<=', $asOf)->sum('amount');
        $ownerOut = -(float) DB::table('pos_ledger')->where('type', 'owner_withdraw')->where('entry_date', '<=', $asOf)->sum('amount');
        $opening = (float) DB::table('pos_accounts')->sum('opening_balance');
        $equity = $assets - $liab;
        $paidIn = $opening + $ownerIn - $ownerOut;

        return [
            'as_of' => $asOf,
            'assets' => ['cash' => $cashTotal, 'accounts' => $cash, 'inventory' => $inv['cost_value'], 'receivables' => $recv, 'total' => round($assets, 3)],
            'liabilities' => ['suppliers' => $supDues, 'expenses_due' => $dueExp, 'total' => round($liab, 3)],
            'equity' => [
                // رأس المال = البضاعة الموجودة بسعر التكلفة (بدون الربح المتوقع)
                'capital' => $inv['cost_value'],
                'net_worth' => round($equity, 3),
                'opening' => round($opening, 3), 'owner_deposits' => round($ownerIn, 3), 'owner_withdrawals' => round($ownerOut, 3),
                'paid_in' => round($paidIn, 3), 'retained' => round($equity - $paidIn, 3),
            ],
            'inventory' => $inv,
        ];
    }

    /** ملخص يوم (لشاشة «اليوم» والتقرير اليومي على واتساب) */
    public function day(string $date): array
    {
        [$a, $b] = self::utc($date, $date);
        $sales = $this->posSales($date, $date);
        // بدون المنتجات الخارجية؛ الآجل يبقى كاملاً (دين على العميل)
        [$xNet, $xGross, $xOwn, $xLines] = [External::saleAmount(), External::saleGross(), External::saleCounts(), External::saleLines()];
        $s = (clone $sales)->selectRaw("COALESCE(SUM({$xOwn}),0) as n, COALESCE(SUM(s.total - {$xGross}),0) as total,
            COALESCE(SUM(s.discount * COALESCE(1 - {$xLines} / NULLIF(s.subtotal, 0), 1)),0) as discount, COALESCE(SUM(s.rounding),0) as rounding,
            COALESCE(SUM(s.refunded - ({$xGross} - {$xNet})),0) as refunded")->first();
        $credit = (float) DB::table('pos_sales')->where('status', 'completed')->where('completed_at', '>=', $a)->where('completed_at', '<', $b)
            ->selectRaw('COALESCE(SUM(GREATEST(total - refunded - paid,0)),0) as c')->value('c');
        $items = (int) External::own(DB::table('pos_sale_items as i'), 'i')->whereIn('i.sale_id', (clone $sales)->select('s.id'))->sum('i.qty');
        $pay = DB::table('pos_sale_payments')->where('created_at', '>=', $a)->where('created_at', '<', $b)
            ->groupBy('method', 'kind')->selectRaw('method, kind, SUM(amount) as amount, SUM(fee) as fee, COUNT(*) as n')->get();
        $methods = [];
        foreach ($pay as $p) {
            $m = &$methods[$p->method];
            $m ??= ['method' => $p->method, 'amount' => 0.0, 'count' => 0, 'fee' => 0.0, 'sales' => 0.0, 'debts' => 0.0, 'refunds' => 0.0];
            $m['amount'] += (float) $p->amount;
            $m['count'] += (int) $p->n;
            $m['fee'] += (float) $p->fee;
            $key = ['payment' => 'sales', 'debt' => 'debts', 'refund' => 'refunds'][$p->kind] ?? 'sales';
            $m[$key] += (float) $p->amount;
            unset($m);
        }
        $voids = External::joinSales(DB::table('pos_sales as s'))->where('s.status', 'void')->where('s.voided_at', '>=', $a)->where('s.voided_at', '<', $b)
            ->selectRaw("COALESCE(SUM({$xOwn}),0) as n, COALESCE(SUM(s.total - {$xGross}),0) as t")->first();
        $profit = $this->profit($date, $date, false);
        $online = (clone $this->onlineOrders($date, $date))->selectRaw('COALESCE(SUM('.External::orderCounts().'),0) as n, COALESCE(SUM(o.total - '.External::orderAmount().'),0) as t')->first();
        $top = External::own(DB::table('pos_sale_items as i'), 'i')->whereIn('i.sale_id', (clone $sales)->select('s.id'))->groupBy('i.product_id')
            ->selectRaw('i.product_id, MAX(i.name) as name, SUM(i.qty) as qty, SUM(i.line_total) as total')->orderByDesc('qty')->limit(5)->get();

        return [
            'date' => $date,
            'sales' => ['count' => (int) $s->n, 'total' => round((float) $s->total, 3), 'items' => $items, 'discount' => round((float) $s->discount, 3),
                'rounding' => round((float) $s->rounding, 3), 'refunded' => round((float) $s->refunded, 3), 'credit' => round($credit, 3),
                'average' => $s->n ? round((float) $s->total / $s->n, 3) : 0],
            'methods' => array_values(array_map(fn ($m) => array_map(fn ($v) => is_float($v) ? round($v, 3) : $v, $m), $methods)),
            'cash_sales' => round((float) ($methods['cash']['amount'] ?? 0), 3),
            'voids' => ['count' => (int) $voids->n, 'total' => round((float) $voids->t, 3)],
            'online' => ['count' => (int) $online->n, 'total' => round((float) $online->t, 3)],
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
        foreach ($this->posSales($today, $today)
            ->selectRaw('HOUR(DATE_ADD(s.completed_at, INTERVAL 3 HOUR)) as h, SUM(s.total - s.refunded - '.External::saleAmount().') as t')->groupBy('h')->get() as $r) {
            $hours[(int) $r->h] += (float) $r->t;
        }
        foreach (External::joinOrders(DB::table('orders as o'))->whereRaw(External::orderCounts().' = 1')->whereNotIn('o.status', ['cancelled', 'refunded'])->where('o.created_at', '>=', $a)->where('o.created_at', '<', $b)
            ->selectRaw('HOUR(DATE_ADD(o.created_at, INTERVAL 3 HOUR)) as h, SUM(o.subtotal - o.discount - '.External::orderAmount().') as t')->groupBy('h')->get() as $r) {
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
            'date' => $today, 'today' => $t, 'yesterday' => ['revenue' => $y['revenue'], 'net_profit' => $y['net_profit'], 'orders' => $y['orders'], 'gross_profit' => $y['gross_profit'], 'delivery' => $y['delivery']],
            'hours' => array_map(fn ($v) => round($v, 3), $hours), 'top' => $top,
            'recent' => $recent->concat($recentOn)->sortByDesc('at')->take(8)->values(),
            'methods' => $day['methods'],
            'receivables' => self::receivables(), 'expenses_due' => $dueExp,
            'low_stock' => External::ownVariants(DB::table('product_variants'))->where('is_active', true)->where('stock_qty', '>', 0)->whereColumn('stock_qty', '<=', 'low_stock_threshold')->count(),
        ];
    }

    /**
     * تقارير الرقابة (المرحلة 6): مبيعات كل كاشير (120)، الفواتير الملغاة والمعدّلة (121)، البيع بأقل من السعر والخصومات (122).
     */
    public function control(string $from, string $to): array
    {
        [, $pCost] = self::posDelivery();
        [$a, $b] = self::utc($from, $to);
        $who = 'COALESCE(u.name, ad.name, \'—\')';
        // المنتجات الخارجية لا تدخل: تُطرح حصتها من مبلغ الفاتورة وخصمها ومرتجعها، والفاتورة التي كلها خارجية لا تُعدّ
        [$xNet, $xGross, $xOwn, $xLines] = [External::saleAmount(), External::saleGross(), External::saleCounts(), External::saleLines()];
        $base = fn () => External::joinSales(DB::table('pos_sales as s'))->whereRaw("{$xOwn} = 1")->leftJoin('pos_users as u', 'u.id', '=', 's.pos_user_id')->leftJoin('admins as ad', 'ad.id', '=', 's.admin_id');
        $done = $base()->where('s.status', 'completed')->where('s.completed_at', '>=', $a)->where('s.completed_at', '<', $b);
        $cashiers = (clone $done)->groupBy('s.pos_user_id', 's.admin_id')
            ->selectRaw("s.pos_user_id, s.admin_id, MAX({$who}) as name, COUNT(*) as n, SUM(s.total - {$xGross}) as total,
                SUM(s.discount * COALESCE(1 - {$xLines} / NULLIF(s.subtotal, 0), 1)) as discount, SUM(s.refunded - ({$xGross} - {$xNet})) as refunded,
                SUM(s.total - s.refunded - {$xNet} - s.cost_total - {$pCost}) as profit, SUM(CASE WHEN s.discount > 0 THEN 1 ELSE 0 END) as discounted")
            ->orderByDesc('total')->get();
        $voidQ = $base()->leftJoin('admins as vb', 'vb.id', '=', 's.voided_by')->where('s.status', 'void')->where('s.voided_at', '>=', $a)->where('s.voided_at', '<', $b);
        $voidBy = (clone $voidQ)->groupBy('s.pos_user_id', 's.admin_id')->selectRaw("s.pos_user_id, s.admin_id, COUNT(*) as n, SUM(s.total - {$xGross}) as t")->get();
        $voids = (clone $voidQ)->orderByDesc('s.voided_at')->limit(200)
            ->get(['s.id', 's.number', DB::raw("ROUND(s.total - {$xGross}, 3) as total"), 's.void_reason', 's.voided_at', 's.customer_name', DB::raw("{$who} as cashier"), 'vb.name as voided_by']);
        $refunds = (clone $done)->whereRaw("s.refunded - ({$xGross} - {$xNet}) > 0.0005")->orderByDesc('s.completed_at')->limit(200)
            ->get(['s.id', 's.number', DB::raw("ROUND(s.total - {$xGross}, 3) as total"), DB::raw("ROUND(s.refunded - ({$xGross} - {$xNet}), 3) as refunded"), 's.completed_at', DB::raw("{$who} as cashier")]);
        $acts = DB::table('pos_activity as x')->leftJoin('pos_users as u', 'u.id', '=', 'x.pos_user_id')->leftJoin('admins as ad', 'ad.id', '=', 'x.admin_id')
            ->whereIn('x.action', ['held.delete', 'delete', 'return', 'drawer'])->where('x.created_at', '>=', $a)->where('x.created_at', '<', $b)
            ->orderByDesc('x.id')->limit(200)->get(['x.id', 'x.action', 'x.details', 'x.created_at', 'x.ref_id', DB::raw("{$who} as cashier")])
            ->map(fn ($r) => ['id' => $r->id, 'action' => $r->action, 'label' => ['held.delete' => 'حذف فاتورة معلّقة', 'delete' => 'حذف فاتورة نهائياً', 'return' => 'مرتجع', 'drawer' => 'فتح الدرج'][$r->action],
                'details' => json_decode((string) $r->details, true) ?: [], 'at' => $r->created_at, 'ref_id' => $r->ref_id, 'cashier' => $r->cashier]);
        $below = [];
        $disc = [];
        foreach ((clone $done)->where(fn ($w) => $w->where('s.discount', '>', 0)->orWhere('s.meta', 'like', '%"below_cost":[{%')->orWhereRaw("s.total - {$xGross} < CAST(JSON_UNQUOTE(JSON_EXTRACT(s.meta, '$.list_total')) AS DECIMAL(12,3)) - ".External::saleList().' - 0.0005'))
            ->orderByDesc('s.completed_at')->limit(500)
            ->get(['s.id', 's.number', 's.total', DB::raw("{$xGross} as ext"), DB::raw(External::saleList().' as ext_list'), 's.discount', 's.discount_reason', 's.cost_total', 's.meta', 's.completed_at', DB::raw("{$who} as cashier")]) as $r) {
            $m = json_decode((string) $r->meta, true) ?: [];
            $list = (float) ($m['list_total'] ?? $r->total) - (float) $r->ext_list;
            $r->total = round((float) $r->total - (float) $r->ext, 3);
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


}
