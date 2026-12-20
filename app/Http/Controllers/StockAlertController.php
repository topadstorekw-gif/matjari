<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** POST /api/products/{id}/notify — تسجيل بريد العميل في «أعلمني عند التوفر» */
class StockAlertController extends Controller
{
    public function store(Request $request, int $id, Settings $settings): JsonResponse
    {
        if (empty($settings->get('features')['back_in_stock'])) {
            return response()->json(['error' => ['message' => 'هذه الخدمة غير متاحة حالياً.']], 403);
        }
        $request->merge(['email' => Str::lower(trim(\App\Support\Input::str($request->input('email'))))]);
        $email = $request->validate(['email' => ['required', 'email:rfc', 'max:150']], [
            'email.required' => 'اكتب بريدك الإلكتروني.',
            'email.*' => 'البريد الإلكتروني غير صحيح.',
        ])['email'];
        $p = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->where('p.id', $id)->where('p.is_visible', true)->first(['p.id', 'v.stock_qty']) ?? abort(404, 'المنتج غير موجود.');
        if ($p->stock_qty > 0) {
            return response()->json(['message' => 'المنتج متوفر الآن! تستطيع طلبه مباشرة.', 'available' => true]);
        }
        DB::table('stock_alerts')->updateOrInsert(
            ['product_id' => $id, 'email' => $email],
            ['customer_id' => Auth::guard('customer')->id(), 'created_at' => now()]
        );

        \App\Services\Activity::log('stock_alert', DB::table('products')->where('id', $id)->value('name_ar'), 'product', $id);

        return response()->json(['message' => "تم! سنرسل لك رسالة على {$email} أول ما يتوفر المنتج."]);
    }
}
