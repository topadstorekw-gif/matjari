<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Export;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Reports;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * تقارير الأرباح والفلوس (المرحلة 2) + تقارير الرقابة (المرحلة 6). كلها تقبل ?format=csv|pdf للتصدير (128).
 * للمالك والمدير فقط.
 */
class ReportController extends Base
{
    private const METHODS = ['cash' => 'كاش', 'knet' => 'كي نت', 'card' => 'بطاقة', 'credit' => 'آجل', 'cod' => 'عند الاستلام', 'bank' => 'تحويل بنكي', 'link' => 'رابط دفع', 'balance' => 'رصيد العميل'];

    private function range(Request $request, int $defDays = 0): array
    {
        $to = $this->date($request->query('to')) ?? self::today();
        $from = $this->date($request->query('from')) ?? Carbon::parse($to)->subDays($defDays)->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 1100) {
            $from = Carbon::parse($to)->subDays(1100)->toDateString();
        }

        return [$from, $to];
    }

    private function date($v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    private static function m($v): string
    {
        return number_format((float) $v, 3, '.', '');
    }

    /** GET systempos/reports/profit?from=&to= (111، 159، 160، 161، 177 قائمة الدخل) */
    public function profit(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 29);
        $p = $r->profit($from, $to);
        if ($f = $request->query('format')) {
            $rows = [
                ['مبيعات المحل', self::m($p['pos']['revenue'])], ['مبيعات الموقع والتطبيق', self::m($p['online']['revenue'])],
                ...($p['delivery']['count'] ? [['رسوم التوصيل من العملاء', self::m($p['delivery']['charged'])]] : []),
                ['إجمالي المبيعات', self::m($p['revenue'])],
                ['تكلفة البضاعة المباعة', self::m(-$p['cogs'])],
                ...($p['delivery']['count'] ? [['أجرة المندوب وشركات الشحن', self::m(-$p['delivery']['cost'])]] : []),
                ['الربح الإجمالي', self::m($p['gross_profit'] + $p['delivery']['net'])],
                ['عمولات كي نت والبطاقات', self::m(-$p['fees'])],
            ];
            foreach ($p['expenses_by_category'] as $c) {
                $rows[] = ['مصروف: '.$c['name'], self::m(-$c['amount'])];
            }
            $rows[] = ['صافي الربح', self::m($p['net_profit'])];

            return Export::as($f, "profit-{$from}-{$to}", 'قائمة الدخل (الأرباح)', ['البند', 'المبلغ د.ك'], $rows,
                ['عدد الفواتير والطلبات' => $p['orders'], 'هامش الربح الإجمالي' => ($p['margin'] ?? 0).'%', 'هامش الصافي' => ($p['net_margin'] ?? 0).'%'], "من {$from} إلى {$to}");
        }

        return response()->json($p + ['margin_colors' => PosConfig::get()['margin']]);
    }

    /** GET systempos/reports/today (181، 143) */
    public function todayReport(Reports $r): Response
    {
        return response()->json($r->today());
    }

    /** GET systempos/reports/breakdown?by=product|category|brand|source&source=all|pos|online (113، 114) */
    public function breakdown(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 29);
        $by = in_array($request->query('by'), ['product', 'category', 'brand', 'source'], true) ? $request->query('by') : 'product';
        $src = in_array($request->query('source'), ['pos', 'online'], true) ? $request->query('source') : 'all';
        $rows = $r->breakdown($from, $to, $by, $src);
        if ($f = $request->query('format')) {
            $t = ['product' => 'المنتج', 'category' => 'القسم', 'brand' => 'العلامة', 'source' => 'المصدر'][$by];

            return Export::as($f, "profit-{$by}-{$from}-{$to}", 'الربح حسب '.$t, [$t, 'الكمية', 'المبيعات', 'التكلفة', 'الربح', 'الهامش %', 'النسبة من المبيعات %'],
                array_map(fn ($x) => [$x['name'], $x['qty'], self::m($x['revenue']), self::m($x['cost']), self::m($x['profit']), $x['margin'], $x['share']], $rows), [], "من {$from} إلى {$to}");
        }

        return response()->json(['from' => $from, 'to' => $to, 'by' => $by, 'rows' => $rows, 'margin_colors' => PosConfig::get()['margin']]);
    }

    /** GET systempos/reports/invoices?source=&page= (115) */
    public function invoices(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 6);
        $src = in_array($request->query('source'), ['pos', 'online'], true) ? $request->query('source') : 'all';
        if ($f = $request->query('format')) {
            $d = $r->invoices($from, $to, $src, 1, 5000);

            return Export::as($f, "invoices-{$from}-{$to}", 'ربح كل فاتورة', ['المصدر', 'الرقم', 'التاريخ', 'العميل', 'المبيعات', 'التكلفة', 'الربح', 'الهامش %'],
                $d['invoices']->map(fn ($x) => [$x['src'] === 'pos' ? 'المحل' : 'أونلاين', $x['number'], Carbon::parse($x['at'])->tz('Asia/Kuwait')->format('Y-m-d H:i'), $x['customer'],
                    self::m($x['revenue']), self::m($x['cost']), self::m($x['profit']), $x['margin']])->all(), [], "من {$from} إلى {$to}");
        }

        return response()->json(['from' => $from, 'to' => $to] + $r->invoices($from, $to, $src, max(1, $request->integer('page', 1))));
    }

    /** GET systempos/reports/control?from=&to=&tab=cashiers|voids|below|discounts (المرحلة 6: 120، 121، 122) */
    public function control(Request $request, Reports $r): Response
    {
        [$from, $to] = $this->range($request, 29);
        $d = $r->control($from, $to);
        if ($f = $request->query('format')) {
            $dt = fn ($v) => $v ? Carbon::parse($v)->tz('Asia/Kuwait')->format('Y-m-d H:i') : '';
            $sub = "من {$from} إلى {$to}";

            return match ($request->query('tab')) {
                'voids' => Export::as($f, "voids-{$from}-{$to}", 'الفواتير الملغاة', ['الرقم', 'التاريخ', 'الكاشير', 'ألغاها', 'المبلغ', 'السبب'],
                    $d['voids']->map(fn ($x) => [$x['number'], $dt($x['voided_at']), $x['cashier'], $x['voided_by'], self::m($x['total']), $x['void_reason']])->all(), [], $sub),
                'below' => Export::as($f, "below-cost-{$from}-{$to}", 'البيع بأقل من التكلفة', ['الرقم', 'التاريخ', 'الكاشير', 'المنتجات', 'الخسارة'],
                    array_map(fn ($x) => [$x['number'], $dt($x['at']), $x['cashier'], implode('، ', array_column($x['items'], 'name')), self::m($x['loss'])], $d['below']), [], $sub),
                'discounts' => Export::as($f, "discounts-{$from}-{$to}", 'البيع بأقل من السعر (الخصومات)', ['الرقم', 'التاريخ', 'الكاشير', 'السعر الأصلي', 'المدفوع', 'الخصم', '%', 'السبب'],
                    array_map(fn ($x) => [$x['number'], $dt($x['at']), $x['cashier'], self::m($x['list_total']), self::m($x['total']), self::m($x['off']), $x['pct'], $x['reason']], $d['discounts']), [], $sub),
                default => Export::as($f, "cashiers-{$from}-{$to}", 'مبيعات كل كاشير', ['الكاشير', 'الفواتير', 'المبيعات', 'متوسط الفاتورة', 'الخصومات', 'المرتجع', 'الملغاة', 'الربح'],
                    $d['cashiers']->map(fn ($x) => [$x['name'], $x['count'], self::m($x['total']), self::m($x['average']), self::m($x['off_total']), self::m($x['refunded']), $x['voids'].' ('.self::m($x['voids_total']).')', self::m($x['profit'])])->all(), [], $sub),
            };
        }

        return response()->json(['from' => $from, 'to' => $to] + $d);
    }

    /** GET systempos/reports/capital?as_of= (112 رأس المال الحالي، 177 الميزانية) */
    /** GET systempos/reports/product-sales?product_id=&from=&to= — كل مبيعات منتج (المحل + الأونلاين) */
    public function productSales(Request $request, Reports $r): \Illuminate\Http\JsonResponse
    {
        $pid = $request->integer('product_id') ?: abort(422, 'اختر المنتج.');
        [$from, $to] = $this->range($request, 29);

        return response()->json($r->productSales($pid, $from, $to));
    }

    public function capital(Request $request, Reports $r): Response
    {
        $d = $r->capital($this->date($request->query('as_of')));
        if ($f = $request->query('format')) {
            $rows = [['الأصول', ''], ...array_map(fn ($a) => ['  '.$a['name'], self::m($a['balance'])], $d['assets']['accounts']),
                ['  المخزون (بالتكلفة)', self::m($d['assets']['inventory'])], ['  ديون على العملاء (آجل)', self::m($d['assets']['receivables'])], ['إجمالي الأصول', self::m($d['assets']['total'])],
                ['الالتزامات', ''], ['  ديون الموردين', self::m($d['liabilities']['suppliers'])], ['  مصاريف مستحقة', self::m($d['liabilities']['expenses_due'])],
                ['إجمالي الالتزامات', self::m($d['liabilities']['total'])],
                ['رأس المال (البضاعة بسعر التكلفة بدون الربح)', self::m($d['equity']['capital'] ?? $d['inventory']['cost_value'])],
                ['صافي قيمة المحل (الفلوس + البضاعة + الديون − الالتزامات)', self::m($d['equity']['net_worth'])]];

            return Export::as($f, 'balance-'.$d['as_of'], 'الميزانية ورأس المال', ['البند', 'د.ك'], $rows, [], 'حتى '.$d['as_of']);
        }

        return response()->json($d);
    }

    /**
     * GET systempos/reports/capital-products — رأس المال حسب المنتج: كل خيار متوفر (الكمية > 0) بكميته وسعر شرائه
     * ورأس ماله (الكمية × التكلفة)، يشمل المنتجات المخفية والأجهزة المستعملة (used=true). total = مجموعها كلها.
     */
    public function capitalProducts(Request $request): JsonResponse
    {
        $used = \App\Support\Has::column('products', 'is_used');
        $rows = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('product_images as im', fn ($j) => $j->on('im.product_id', '=', 'p.id')
                ->whereRaw('im.id = (select id from product_images where product_id = p.id order by sort_order, id limit 1)'))
            ->where('v.stock_qty', '>', 0)->where('p.is_service', false)->whereRaw(\App\Services\External::ownLine('p'))
            ->orderByRaw('v.stock_qty * COALESCE(v.cost, 0) DESC')->orderBy('p.name_ar')->limit(5000)
            ->get(['p.id', 'p.name_ar', 'v.name_ar as variant', 'v.stock_qty', 'v.cost', 'im.url as image', ...($used ? ['p.is_used', 'p.used_ram'] : [])]);
        $items = $rows->map(fn ($r) => [
            'id' => (int) $r->id, 'name' => $r->name_ar, 'variant' => $r->variant, 'image' => $r->image ? '/'.ltrim($r->image, '/') : null,
            'qty' => (int) $r->stock_qty, 'cost' => $r->cost !== null ? round((float) $r->cost, 3) : null,
            'capital' => round((int) $r->stock_qty * (float) ($r->cost ?? 0), 3),
            'used' => (bool) ($r->is_used ?? false), 'ram' => $r->used_ram ?? null,
        ]);

        return response()->json([
            'items' => $items->values(),
            'total' => round($items->sum('capital'), 3),
            'units' => $items->sum('qty'),
            'used_total' => round($items->where('used', true)->sum('capital'), 3),
            'missing_cost' => $items->whereNull('cost')->count(),
        ]);
    }

    /** GET systempos/reports/stocktake.pdf?orientation=portrait|landscape&kind=all|new|used&q= — «جرد المخزون» A4 أسود للطباعة */
    public function stocktake(Request $request): Response
    {
        $data = $request->validate([
            'orientation' => ['nullable', 'in:portrait,landscape'],
            'kind' => ['nullable', 'in:all,new,used'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $pdf = \App\Services\Systempos\StocktakePdf::render($data['orientation'] ?? 'portrait', $data['kind'] ?? 'all', trim((string) ($data['q'] ?? '')));

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="stocktake-'.now('Asia/Kuwait')->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** GET systempos/reports/expenses-export (128) */
    public function expensesExport(Request $request): Response
    {
        [$from, $to] = $this->range($request, 29);
        $rows = DB::table('pos_expenses as e')->leftJoin('pos_expense_categories as c', 'c.id', '=', 'e.category_id')->whereBetween('e.spent_on', [$from, $to])
            ->orderBy('e.spent_on')->get(['e.*', 'c.name as category'])
            ->map(fn ($e) => [$e->number, $e->spent_on, $e->title, $e->category, $e->status === 'due' ? 'مستحق' : 'مدفوع', self::m($e->amount)])->all();

        return Export::as($request->query('format', 'csv'), "expenses-{$from}-{$to}", 'المصاريف', ['الرقم', 'التاريخ', 'الوصف', 'التصنيف', 'الحالة', 'المبلغ'], $rows,
            ['الإجمالي' => self::m(collect($rows)->sum(fn ($r) => (float) $r[5]))], "من {$from} إلى {$to}");
    }
}
