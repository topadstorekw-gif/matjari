<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Settings;
use App\Services\Systempos\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** الشاشة الرئيسية لنقطة البيع + بيانات الإعداد (المدير، الصلاحيات، الأقسام) */
class OverviewController extends Base
{
    /** GET systempos/boot — أول طلب عند فتح /systempos أو شاشة نقطة البيع في التطبيق */
    public function boot(Request $request, Settings $settings): JsonResponse
    {
        $a = $request->user('admin');
        $store = $settings->get('store');
        if (Inventory::complete()) {
            dispatch(fn () => ReportController::runDaily())->afterResponse();
        }
        $manage = in_array($a->role, ['owner', 'manager'], true);

        return response()->json([
            'ready' => Inventory::complete(),
            'admin' => ['id' => $a->id, 'name' => $a->name, 'role' => $a->role],
            'can' => [
                'see_cost' => $manage, 'edit_products' => $manage, 'purchases' => $manage, 'suppliers' => $manage,
                'count' => true, 'apply_count' => $manage, 'delete_payments' => $a->role === 'owner',
            ],
            'store' => ['name' => $store['name'] ?? '', 'logo' => $store['logo'] ?? null, 'currency' => 'د.ك'],
            'categories' => DB::table('categories')->orderBy('name_ar')->get(['id', 'name_ar as name', 'parent_id']),
            'brands' => DB::table('brands')->orderBy('name')->get(['id', 'name']),
            'version' => 1,
            'phase' => 3,
        ]);
    }

    /** GET systempos/overview */
    public function index(Request $request): JsonResponse
    {
        if (! Inventory::complete()) {
            return response()->json(['ready' => false]);
        }
        $seesCost = $this->seesCost($request);
        $v = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)')->where('p.is_service', false);
        $data = [
            'ready' => true,
            'products' => DB::table('products')->count(),
            'pos_only' => DB::table('products')->where('is_visible', false)->count(),
            'low' => (clone $v)->where('v.stock_qty', '>', 0)->whereColumn('v.stock_qty', '<=', 'v.low_stock_threshold')->count(),
            'out' => (clone $v)->where('v.stock_qty', 0)->count(),
            'open_counts' => DB::table('pos_stock_counts')->where('status', 'open')->count(),
            'draft_purchases' => DB::table('pos_purchases')->where('status', 'draft')->count(),
            'recent' => DB::table('pos_stock_movements as m')->leftJoin('products as p', 'p.id', '=', 'm.product_id')->leftJoin('admins as a', 'a.id', '=', 'm.admin_id')
                ->orderByDesc('m.id')->limit(8)->get(['m.*', 'p.name_ar as product', 'a.name as admin'])->map(fn ($m) => MovementController::row($m, $seesCost)),
        ];
        if ($seesCost) {
            $data['value'] = Inventory::value();
            $dues = SupplierController::openPurchases(null);
            $today = self::today();
            $data['dues'] = [
                'total' => round(collect($dues)->sum('remaining'), 3),
                'overdue' => round(collect($dues)->filter(fn ($r) => $r['due_date'] && $r['due_date'] < $today)->sum('remaining'), 3),
                'soon' => collect($dues)->filter(fn ($r) => $r['due_date'])->sortBy('due_date')->take(5)->values(),
            ];
        }

        return response()->json($data);
    }
}
