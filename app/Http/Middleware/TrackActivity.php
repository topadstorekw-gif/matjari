<?php

namespace App\Http\Middleware;

use App\Services\Activity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * يسجّل تصفح صفحات المتجر تلقائياً من الخادم (بعد إرسال الصفحة بنجاح):
 * الرئيسية، الأقسام، العلامات، المنتجات، السلة، إتمام الطلب، الحساب …
 * لا يسجّل لوحة التحكم ولا الملفات ولا طلبات الـ API (أحداث الـ API تُسجَّل من مكانها).
 */
class TrackActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->method() !== 'GET' || $response->getStatusCode() !== 200 || $request->is('api/*')) {
            return $response;
        }
        if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }
        try {
            $this->track($request);
        } catch (\Throwable) {
            // التتبع لا يؤثر على المتجر
        }

        return $response;
    }

    private function track(Request $request): void
    {
        $uri = $request->route()?->uri();
        $slug = (string) $request->route('slug');
        match ($uri) {
            '/' => Activity::log('page_view', 'الصفحة الرئيسية'),
            'brands' => Activity::log('page_view', 'كل العلامات التجارية'),
            'deals' => Activity::log('page_view', 'العروض والتخفيضات'),
            'products' => Activity::log('page_view', 'كل المنتجات'),
            'cart' => Activity::log('view_cart'),
            'checkout' => Activity::log('checkout', 'صفحة إتمام الطلب'),
            'account' => Activity::log('view_account'),
            'order' => Activity::log('view_order', 'صفحة تأكيد الطلب / الفاتورة'),
            'p/{slug}' => $this->ref('view_product', 'products', 'product', $slug, 'name_ar'),
            'c/{slug}' => $this->ref('view_category', 'categories', 'category', $slug, 'name_ar'),
            'b/{slug}' => $this->ref('view_brand', 'brands', 'brand', $slug, 'COALESCE(name_ar, name)'),
            'h/{section}/{card}' => Activity::log('view_collection', 'عرض المزيد من بطاقة الأقسام'),
            'page/{slug}' => Activity::log('page_view', DB::table('pages')->where('slug', $slug)->value('title') ?: $slug),
            default => null,   // /search: البحث يُسجَّل من الـ API مع الكلمة وعدد النتائج
        };
    }

    private function ref(string $type, string $table, string $refType, string $slug, string $col): void
    {
        $row = DB::table($table)->where('slug', $slug)->selectRaw("id, {$col} as name")->first();
        if ($row) {
            Activity::log($type, $row->name, $refType, (int) $row->id);
        }
    }
}
