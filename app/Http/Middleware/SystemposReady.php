<?php

namespace App\Http\Middleware;

use App\Services\Systempos\Inventory;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** واجهات نقطة البيع تحتاج جداولها: قبل «تحديث الآن» نرجع رسالة واضحة بدل خطأ */
class SystemposReady
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Inventory::complete()) {
            return response()->json(['error' => ['message' => 'نقطة البيع تحتاج تحديث قاعدة البيانات: لوحة التحكم ← «تحديث الآن».', 'code' => 'systempos_not_ready']], 503);
        }

        return $next($request);
    }
}
