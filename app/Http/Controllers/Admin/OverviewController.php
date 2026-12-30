<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerAccountController;
use App\Services\External;
use App\Services\OrderStock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** الصفحة الرئيسية في لوحة التحكم: مبيعات المتجر (الموقع والتطبيق) + نقطة البيع، والطلبات والعملاء من قاعدة البيانات */
class OverviewController extends Controller
{
    /** GET /api/admin/overview?days=14  أو  ?from=Y-m-d&to=Y-m-d (فترة محددة — شكل «المربعات») */
    public function index(Request $request): JsonResponse
    {
        $days = in_array($request->integer('days', 14), [7, 14, 30], true) ? $request->integer('days', 14) : 14;
        $tz = 'Asia/Kuwait';
        $today = CarbonImmutable::now($tz)->startOfDay();
        $from = $today->subDays($days - 1);          // بداية الفترة الحالية
        $range = $this->range($request, $tz, $today);
        if ($range) {
            [$from, $today] = $range;                 // $today = آخر يوم في الفترة
            $days = (int) $from->diffInDays($today) + 1;
        }
        $until = $today->addDay();                    // نهاية الفترة (بداية اليوم التالي)
        $prevFrom = $from->subDays($days);           // بداية الفترة السابقة
        $utc = fn (CarbonImmutable $d) => $d->utc()->toDateTimeString();

        // المنتجات الخارجية لا تدخل المبيعات ولا العدد (التوصيل يبقى كما هو)
        $orders = External::joinOrders(DB::table('orders as o'))->whereNotIn('o.status', OrderStock::INACTIVE)
            ->where('o.created_at', '>=', $utc($prevFrom))->where('o.created_at', '<', $utc($until))
            ->get(['o.id', DB::raw('o.total - '.External::orderAmount().' as total'), DB::raw(External::orderCounts().' as own'), 'o.created_at', 'o.shipping_country'])
            ->each(fn ($o) => $o->src = 'online');
        // فواتير نقطة البيع المكتملة (بعد المرتجع) — المحل في الكويت
        $pos = \App\Support\Has::table('pos_sales') ? External::joinSales(DB::table('pos_sales as s'))->where('s.status', 'completed')->where('s.completed_at', '>=', $utc($prevFrom))->where('s.completed_at', '<', $utc($until))
            ->get(['s.id', DB::raw('s.total - s.refunded - '.External::saleAmount().' as total'), DB::raw(External::saleCounts().' as own'), 's.completed_at as created_at', DB::raw("'KW' as shipping_country")])->each(fn ($o) => $o->src = 'pos') : collect();
        $orders = $orders->concat($pos);
        $split = ['online' => 0.0, 'pos' => 0.0];
        $splitN = ['online' => 0, 'pos' => 0];
        $cur = array_fill(0, $days, 0.0);
        $prev = array_fill(0, $days, 0.0);
        $curOrders = 0;
        $prevOrders = 0;
        $byCountry = [];
        foreach ($orders as $o) {
            $local = CarbonImmutable::parse($o->created_at, 'UTC')->setTimezone($tz)->startOfDay();
            if ($local->gte($from)) {
                $cur[(int) $local->diffInDays($today)] += (float) $o->total;   // 0 = اليوم
                $curOrders += (int) $o->own;
                $split[$o->src] += (float) $o->total;
                $splitN[$o->src] += (int) $o->own;
                $byCountry[$o->shipping_country] = ($byCountry[$o->shipping_country] ?? 0) + (float) $o->total;
            } else {
                $i = (int) $local->diffInDays($from->subDay());
                if ($i >= 0 && $i < $days) {
                    $prev[$i] += (float) $o->total;
                }
                $prevOrders += (int) $o->own;
            }
        }
        $sum = array_sum($cur);
        $psum = array_sum($prev);
        $newCust = DB::table('customers')->where('created_at', '>=', $utc($from))->where('created_at', '<', $utc($until))->count();
        $prevCust = DB::table('customers')->whereBetween('created_at', [$utc($prevFrom), $utc($from)])->count();
        // عملاء المحل الجدد (لشكل «المربعات»)
        $posCust = $prevPosCust = 0;
        if (\App\Support\Has::table('pos_customers')) {
            $posCust = DB::table('pos_customers')->where('created_at', '>=', $utc($from))->where('created_at', '<', $utc($until))->count();
            $prevPosCust = DB::table('pos_customers')->whereBetween('created_at', [$utc($prevFrom), $utc($from)])->count();
        }
        arsort($byCountry);
        $pct = fn ($a, $b) => $b > 0 ? round(($a / $b - 1) * 100) : null;

        $latest = DB::table('orders')->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get()
            ->map(fn ($o) => ['id' => $o->id, 'src' => 'online', 'number' => \App\Services\OrderNumber::of($o), 'customer' => $o->customer_name, 'country' => $o->shipping_country,
                'status' => $o->status, 'status_ar' => CustomerAccountController::STATUS[$o->status] ?? $o->status, 'total' => (float) $o->total, 'created_at' => $o->created_at]);
        if ($pos->isNotEmpty() || \App\Support\Has::table('pos_sales')) {
            $latest = $latest->concat(DB::table('pos_sales')->whereIn('status', ['completed', 'void'])->orderByDesc('completed_at')->orderByDesc('id')->limit(6)->get()
                ->map(function ($s) {
                    $due = $s->status === 'completed' && $s->total - $s->refunded - $s->paid > 0.0005;
                    [$st, $ar] = $s->status === 'void' ? ['cancelled', 'ملغاة'] : ($due ? ['on_hold', 'مستحقة'] : ['completed', 'مكتملة']);

                    return ['id' => $s->id, 'src' => 'pos', 'number' => $s->number, 'customer' => $s->customer_name ?: ($s->customer_phone ? '+'.$s->customer_phone : 'عميل نقدي'),
                        'country' => 'KW', 'status' => $st, 'status_ar' => $ar, 'total' => (float) $s->total, 'created_at' => $s->completed_at ?: $s->created_at];
                }))->sortByDesc('created_at')->take(6)->values();
        }
        // الأكثر مبيعاً: المتجر + المحل (بعد المرتجع)
        $topQ = External::own(DB::table('order_items as i'), 'i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->whereNotIn('o.status', OrderStock::INACTIVE)->where('o.created_at', '>=', $utc($from))->where('o.created_at', '<', $utc($until))
            ->select('i.name_ar', 'i.qty');
        if (\App\Support\Has::table('pos_sales')) {
            $topQ->unionAll(External::own(DB::table('pos_sale_items as i'), 'i')->join('pos_sales as s', 's.id', '=', 'i.sale_id')
                ->where('s.status', 'completed')->where('s.completed_at', '>=', $utc($from))->where('s.completed_at', '<', $utc($until))
                ->select('i.name as name_ar', DB::raw('i.qty - i.returned_qty as qty')));
        }
        $top = DB::query()->fromSub($topQ, 'x')->groupBy('x.name_ar')->orderByDesc(DB::raw('SUM(x.qty)'))->limit(5)
            ->get(['x.name_ar', DB::raw('SUM(x.qty) as qty')]);
        $low = External::own(DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id'), 'p')
            ->where('v.is_active', true)->whereColumn('v.stock_qty', '<=', 'v.low_stock_threshold')
            ->orderBy('v.stock_qty')->limit(8)->get(['p.id', 'p.name_ar', 'v.stock_qty', ...(\App\Services\ProductOptions::enabled() ? ['v.option_key', 'v.name_ar as variant'] : [])]);

        return response()->json([
            'days' => $days,
            'from' => $from->toDateString(), 'to' => $today->toDateString(),
            // شكل الصفحة الرئيسية: list القائمة | tiles المربعات (من إعدادات نقطة البيع)
            'layout' => \App\Services\Systempos\PosConfig::get()['home_layout'] === 'tiles' ? 'tiles' : 'list',
            'sales' => round($sum, 3), 'sales_change' => $pct($sum, $psum),
            'orders' => $curOrders, 'orders_change' => $pct($curOrders, $prevOrders),
            'avg' => $curOrders ? round($sum / $curOrders, 3) : 0, 'avg_change' => $pct($curOrders ? $sum / $curOrders : 0, $prevOrders ? $psum / $prevOrders : 0),
            'customers' => $newCust, 'customers_change' => $pct($newCust, $prevCust),
            'pos_customers' => $posCust, 'pos_customers_prev' => $prevPosCust, 'customers_prev' => $prevCust,
            'series' => array_map(fn ($v) => round($v, 3), $cur), 'previous' => array_map(fn ($v) => round($v, 3), $prev),
            'countries' => collect($byCountry)->map(fn ($v, $c) => ['code' => $c, 'total' => round($v, 3), 'share' => $sum > 0 ? round($v / $sum * 100) : 0])->values(),
            'split' => ['online' => round($split['online'], 3), 'pos' => round($split['pos'], 3), 'online_count' => $splitN['online'], 'pos_count' => $splitN['pos']],
            'latest' => $latest->values(),
            'top' => $top->map(fn ($t) => ['name' => $t->name_ar, 'qty' => (int) $t->qty]),
            'low_stock' => $low->map(fn ($l) => ['id' => $l->id, 'name' => $l->name_ar.(($l->option_key ?? null) !== null ? ' — '.$l->variant : ''), 'stock' => (int) $l->stock_qty]),
            'new_orders' => DB::table('orders')->where('status', 'new')->count(),
        ]);
    }

    /** فترة from/to (Y-m-d بتوقيت الكويت) — حتى سنة، ولا تتجاوز اليوم؛ null = استخدم days */
    private function range(Request $request, string $tz, CarbonImmutable $today): ?array
    {
        $f = (string) $request->query('from', '');
        $t = (string) $request->query('to', '');
        $ok = fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
        if (! $ok($f) || ! $ok($t)) {
            return null;
        }
        $from = CarbonImmutable::parse($f, $tz)->startOfDay();
        $to = CarbonImmutable::parse($t, $tz)->startOfDay();
        if ($to->gt($today)) {
            $to = $today;
        }
        if ($from->gt($to)) {
            return null;
        }
        if ($from->diffInDays($to) > 365) {
            $from = $to->subDays(365);
        }

        return [$from, $to];
    }
}
