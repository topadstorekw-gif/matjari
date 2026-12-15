<?php

namespace App\Http\Middleware;

use App\Services\AdminLock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** لوحة التحكم المقفلة بعد عدم الاستخدام: كل واجهات admin/* (الويب فقط) ترجع 423 حتى يُدخل رمز PIN */
class AdminIdleLock
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && AdminLock::locked($request)) {
            return response()->json(['error' => ['message' => 'لوحة التحكم مقفلة. أدخل رمز PIN لفتحها.', 'code' => 'admin_locked']], 423);
        }

        return $next($request);
    }
}
