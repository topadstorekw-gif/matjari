<?php

namespace App\Http\Middleware;

use App\Services\Seo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** يضيف وسوم SEO المشتركة لكل صفحات المتجر (لوحة التحكم وصفحة الدخول تُرسل كملفات فلا تتأثر) */
class StoreSeo
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->isMethod('GET') && ! $request->is('api/*') && $response instanceof \Illuminate\Http\Response
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            try {
                $response->setContent(Seo::finish((string) $response->getContent()));
            } catch (\Throwable $e) {
                report($e);   // SEO لا يوقف عرض الصفحة أبداً
            }
        }

        return $response;
    }
}
