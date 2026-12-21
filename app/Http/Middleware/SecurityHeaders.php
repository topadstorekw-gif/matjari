<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** رؤوس حماية أساسية لكل الردود */
class SecurityHeaders
{
    /** مسارات تُحفظ في متصفح الزائر 60 ثانية (تُطلب في كل صفحة) — api.js يعيد جلبها بعد أي حفظ في لوحة التحكم */
    public const BROWSER_CACHE = ['api/site', 'api/categories', 'api/brands'];

    /** رأس الحفظ لهذه المسارات (private: لا يحفظها Cloudflare أو أي كاش مشترك) */
    public const BROWSER_CACHE_HEADER = 'private, max-age=60';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // الكاميرا مسموحة لصفحات الموقع نفسه فقط (مسح الباركود في نقطة البيع والجرد)
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');

        // HSTS: المتصفح يفتح المتجر دائماً بـ https (سنة). فقط إذا المتجر نفسه على https، وبدون النطاقات الفرعية
        if ($request->isSecure() || str_starts_with((string) config('app.url'), 'https://')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // ردود الـ API لا تُحفظ، عدا البيانات العامة لكل الصفحات: تبقى بالرأس الذي وضعه مسارها (private, max-age=60 في متصفح الزائر فقط)
        if ($request->is('api/*') && ! ($request->isMethodCacheable() && in_array($request->path(), self::BROWSER_CACHE, true)
            && $response->getStatusCode() === 200 && $response->headers->hasCacheControlDirective('max-age'))) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
