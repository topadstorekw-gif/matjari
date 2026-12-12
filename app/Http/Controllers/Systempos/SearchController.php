<?php

namespace App\Http\Controllers\Systempos;

use App\Services\OrderNumber;
use App\Services\Systempos\ImageSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * نقطة البيع — المرحلة 8: البحث الشامل (178) والبحث بالصورة (44)
 */
class SearchController extends Base
{
    /** GET systempos/search?q= — منتجات، فواتير المحل، طلبات الموقع، عملاء، صيانة، أرقام تسلسلية، موردين، مشتريات */
    public function search(Request $request): JsonResponse
    {
        $q = trim(mb_substr((string) $request->query('q'), 0, 80));
        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        $digits = preg_replace('/\D/', '', $q);
        $phone = strlen($digits) >= 4 ? '%'.$digits.'%' : null;
        $staff = $request->attributes->get('pos_user')?->role === 'cashier';
        $g = [];

        $products = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where(fn ($w) => $w->where('p.name_ar', 'like', $like)->orWhere('p.name_en', 'like', $like)->orWhere('v.sku', 'like', $like)->orWhere('v.barcode', $q)->orWhere('v.name_ar', 'like', $like))
            ->orderByRaw('v.barcode = ? DESC', [$q])->orderBy('p.name_ar')->limit(8)
            ->get(['p.id', 'v.id as variant_id', 'p.name_ar', 'v.name_ar as variant', 'v.price', 'v.stock_qty', 'v.barcode', 'p.is_visible']);
        $g[] = ['key' => 'products', 'label' => 'المنتجات', 'items' => $products->map(fn ($r) => ['title' => $r->name_ar.($r->variant ? ' — '.$r->variant : ''),
            'sub' => 'المخزون '.$r->stock_qty.($r->barcode ? ' · '.$r->barcode : '').($r->is_visible ? '' : ' · للمحل فقط'), 'amount' => (float) $r->price, 'href' => '#products/'.$r->id])];

        $sales = DB::table('pos_sales')->whereNotIn('status', ['held'])
            ->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('customer_name', 'like', $like)->when($phone, fn ($x) => $x->orWhere('customer_phone', 'like', $phone)))
            ->orderByDesc('id')->limit(6)->get(['id', 'number', 'customer_name', 'customer_phone', 'total', 'status', 'kind', 'created_at']);
        $g[] = ['key' => 'sales', 'label' => 'فواتير المحل', 'items' => $sales->map(fn ($r) => ['title' => ($r->number ?: '#'.$r->id).($r->customer_name ? ' · '.$r->customer_name : ''),
            'sub' => ['completed' => 'مكتملة', 'void' => 'ملغاة', 'open' => 'مفتوحة'][$r->status] ?? $r->status, 'amount' => (float) $r->total, 'at' => $r->created_at, 'href' => '#pos/sale/'.$r->id])];

        if (! $staff) {
            $orders = DB::table('orders')->where(fn ($w) => $w->where('order_number', 'like', $like)->orWhere('customer_name', 'like', $like)->orWhere('customer_email', 'like', $like)
                ->when($phone, fn ($x) => $x->orWhere('customer_phone', 'like', $phone)))->orderByDesc('id')->limit(6)
                ->get(['id', 'order_number', 'customer_name', 'total', 'status', 'created_at']);
            $g[] = ['key' => 'orders', 'label' => 'طلبات الموقع والتطبيق', 'items' => $orders->map(fn ($r) => ['title' => OrderNumber::of($r).($r->customer_name ? ' · '.$r->customer_name : ''),
                'sub' => $r->status, 'amount' => (float) $r->total, 'at' => $r->created_at, 'href' => '#orders/'.$r->id])];
        }

        $cust = DB::table('pos_customers')->where(fn ($w) => $w->where('name', 'like', $like)->when($phone, fn ($x) => $x->orWhere('phone', 'like', $phone)))
            ->orderByDesc('id')->limit(6)->get(['id', 'name', 'phone']);
        $g[] = ['key' => 'customers', 'label' => 'عملاء المحل', 'items' => $cust->map(fn ($r) => ['title' => $r->name ?: 'عميل', 'sub' => '+'.$r->phone, 'href' => '#pos/customer/'.$r->id])];

        $rep = DB::table('pos_repairs')->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('device', 'like', $like)->orWhere('customer_name', 'like', $like)
            ->orWhere('serial', 'like', $like)->when($phone, fn ($x) => $x->orWhere('customer_phone', 'like', $phone)))->orderByDesc('id')->limit(5)->get(['id', 'number', 'device', 'customer_name', 'status']);
        $g[] = ['key' => 'repairs', 'label' => 'الصيانة', 'items' => $rep->map(fn ($r) => ['title' => $r->number.' · '.$r->device, 'sub' => ($r->customer_name ?: '').' — '.(RepairController::STATUSES[$r->status] ?? $r->status), 'href' => '#pos/repair/'.$r->id])];

        $sn = DB::table('pos_serials as s')->join('products as p', 'p.id', '=', 's.product_id')->where('s.serial', 'like', $like)->limit(5)->get(['s.serial', 's.status', 'p.name_ar']);
        $g[] = ['key' => 'serials', 'label' => 'الأرقام التسلسلية', 'items' => $sn->map(fn ($r) => ['title' => $r->serial, 'sub' => $r->name_ar.' — '.(['in_stock' => 'في المخزون', 'sold' => 'مباع', 'returned' => 'مرتجع'][$r->status] ?? $r->status), 'href' => '#pos/serials/'.rawurlencode($r->serial)])];

        if (! $staff) {
            $sup = DB::table('pos_suppliers')->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('contact_name', 'like', $like)->when($phone, fn ($x) => $x->orWhere('phone', 'like', $phone)))
                ->limit(5)->get(['id', 'name', 'phone']);
            $g[] = ['key' => 'suppliers', 'label' => 'الموردين', 'items' => $sup->map(fn ($r) => ['title' => $r->name, 'sub' => $r->phone ? '+'.$r->phone : '', 'href' => '#pos/supplier/'.$r->id])];
            $pur = DB::table('pos_purchases as u')->leftJoin('pos_suppliers as s', 's.id', '=', 'u.supplier_id')->where(fn ($w) => $w->where('u.number', 'like', $like)->orWhere('u.supplier_ref', 'like', $like))
                ->orderByDesc('u.id')->limit(5)->get(['u.id', 'u.number', 'u.total', 'u.status', 's.name']);
            $g[] = ['key' => 'purchases', 'label' => 'المشتريات', 'items' => $pur->map(fn ($r) => ['title' => $r->number.($r->name ? ' · '.$r->name : ''), 'sub' => $r->status, 'amount' => (float) $r->total, 'href' => '#pos/purchase/'.$r->id])];
        }

        return response()->json(['q' => $q, 'groups' => array_values(array_filter($g, fn ($x) => count($x['items']) > 0))]);
    }

    /** POST systempos/search/image (multipart image) — أقرب المنتجات شكلاً لصورة الكاميرا (44) */
    public function image(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'image', 'max:8192']]);

        return response()->json(['products' => ImageSearch::match($request->file('image')->getRealPath(), 8)]);
    }
}
