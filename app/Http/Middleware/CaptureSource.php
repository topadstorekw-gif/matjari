<?php

namespace App\Http\Middleware;

use App\Services\TrafficSource;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** يحفظ مصدر الزيارة (جوجل، تيك توك، واتساب …) في كوكي mj_src عند الدخول من مصدر خارجي — يُرفق مع الطلب لاحقاً */
class CaptureSource
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        try {
            if ($request->isMethod('GET') && ! $request->is('api/*', 'dashboard*', 'admin*', 'feeds/*') && $response->getStatusCode() === 200
                && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
                $src = TrafficSource::detect($request);
                // صفحة الروابط (Bio): الزائر الذي يضغط منها يُنسب لها إن لم يكن له مصدر أدق
                if (! $src && str_starts_with((string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH), '/links')
                    && parse_url((string) $request->headers->get('referer'), PHP_URL_HOST) === $request->getHost()) {
                    $src = ['ch' => 'bio', 'land' => '/'.ltrim($request->path(), '/'), 'at' => now()->toIso8601String()];
                    $prev = TrafficSource::fromCookie($request);
                    if ($prev && $prev['ch'] !== 'bio' && now()->diffInMinutes($prev['at'] ?? now()) < 60) {
                        $src = null;   // جاء من إنستغرام ← Bio ← المتجر: نبقي «إنستغرام»
                    }
                }
                $prev = TrafficSource::fromCookie($request);
                // التصفح داخل متصفح نفس التطبيق (إنستغرام…) لا يغيّر وقت/صفحة الدخول الأولى
                if ($src && $prev && $prev['ch'] === $src['ch'] && empty($src['ref']) && empty($src['utm']) && empty($src['click'])) {
                    $src = null;
                }
                if ($src) {
                    $src['first'] = $prev ? ($prev['first'] ?? $prev['ch']) : $src['ch'];
                    $response->headers->setCookie(cookie(TrafficSource::COOKIE, json_encode($src, JSON_UNESCAPED_UNICODE), 60 * 24 * 30, '/', null, $request->isSecure(), true, false, 'Lax'));
                }
            }
        } catch (\Throwable) {
            // لا يؤثر على المتجر
        }

        return $response;
    }
}
