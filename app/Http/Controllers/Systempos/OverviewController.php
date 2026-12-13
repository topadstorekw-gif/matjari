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
}
