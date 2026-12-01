<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerAccountController;
use App\Services\OrderStock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** الصفحة الرئيسية في لوحة التحكم: المبيعات والطلبات والعملاء من قاعدة البيانات */
class OverviewController extends Controller
{
    /** GET /api/admin/overview?days=14 */
    public function index(Request $request): JsonResponse
    {
        $days = in_array($request->integer('days', 14), [7, 14, 30], true) ? $request->integer('days', 14) : 14;
        $tz = 'Asia/Kuwait';
        $today = CarbonImmutable::now($tz)->startOfDay();
        $from = $today->subDays($days - 1);          // بداية الفترة الحالية
        $prevFrom = $from->subDays($days);           // بداية الفترة السابقة
        $utc = fn (CarbonImmutable $d) => $d->utc()->toDateTimeString();

        $orders = DB::table('orders')->whereNotIn('status', OrderStock::INACTIVE)
            ->where('created_at', '>=', $utc($prevFrom))->get(['id', 'total', 'created_at', 'shipping_country']);
        $cur = array_fill(0, $days, 0.0);
        $prev = array_fill(0, $days, 0.0);
        $curOrders = 0;
        $prevOrders = 0;
        $byCountry = [];
        foreach ($orders as $o) {
            $local = CarbonImmutable::parse($o->created_at, 'UTC')->setTimezone($tz)->startOfDay();
            if ($local->gte($from)) {
                $cur[(int) $local->diffInDays($today)] += (float) $o->total;   // 0 = اليوم
                $curOrders++;
                $byCountry[$o->shipping_country] = ($byCountry[$o->shipping_country] ?? 0) + (float) $o->total;
            } else {
                $i = (int) $local->diffInDays($from->subDay());
                if ($i >= 0 && $i < $days) {
                    $prev[$i] += (float) $o->total;
                }
                $prevOrders++;
            }
        }
        $sum = array_sum($cur);
        $psum = array_sum($prev);
        $newCust = DB::table('customers')->where('created_at', '>=', $utc($from))->count();
        $prevCust = DB::table('customers')->whereBetween('created_at', [$utc($prevFrom), $utc($from)])->count();
        arsort($byCountry);
        $pct = fn ($a, $b) => $b > 0 ? round(($a / $b - 1) * 100) : null;

        $latest = DB::table('orders')->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get();
        $top = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->whereNotIn('o.status', OrderStock::INACTIVE)->where('o.created_at', '>=', $utc($from))
            ->groupBy('i.name_ar')->orderByDesc(DB::raw('SUM(i.qty)'))->limit(5)
            ->get(['i.name_ar', DB::raw('SUM(i.qty) as qty')]);
        $low = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('v.is_active', true)->whereColumn('v.stock_qty', '<=', 'v.low_stock_threshold')
            ->orderBy('v.stock_qty')->limit(8)->get(['p.id', 'p.name_ar', 'v.stock_qty']);

        return response()->json([
            'days' => $days,
            'sales' => round($sum, 3), 'sales_change' => $pct($sum, $psum),
            'orders' => $curOrders, 'orders_change' => $pct($curOrders, $prevOrders),
            'avg' => $curOrders ? round($sum / $curOrders, 3) : 0, 'avg_change' => $pct($curOrders ? $sum / $curOrders : 0, $prevOrders ? $psum / $prevOrders : 0),
            'customers' => $newCust, 'customers_change' => $pct($newCust, $prevCust),
            'series' => array_map(fn ($v) => round($v, 3), $cur), 'previous' => array_map(fn ($v) => round($v, 3), $prev),
            'countries' => collect($byCountry)->map(fn ($v, $c) => ['code' => $c, 'total' => round($v, 3), 'share' => $sum > 0 ? round($v / $sum * 100) : 0])->values(),
            'latest' => $latest->map(fn ($o) => ['id' => $o->id, 'number' => $o->order_number ?: 'M-'.(1000 + $o->id), 'customer' => $o->customer_name, 'country' => $o->shipping_country,
                'status' => $o->status, 'status_ar' => CustomerAccountController::STATUS[$o->status] ?? $o->status, 'total' => (float) $o->total, 'created_at' => $o->created_at]),
            'top' => $top->map(fn ($t) => ['name' => $t->name_ar, 'qty' => (int) $t->qty]),
            'low_stock' => $low->map(fn ($l) => ['id' => $l->id, 'name' => $l->name_ar, 'stock' => (int) $l->stock_qty]),
            'new_orders' => DB::table('orders')->where('status', 'new')->count(),
        ]);
    }
}
