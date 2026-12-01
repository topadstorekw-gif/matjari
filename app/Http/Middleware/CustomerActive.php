<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** العميل الذي عطّلته الإدارة يُسجَّل خروجه فوراً حتى لو كان داخلاً */
class CustomerActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $c = Auth::guard('customer')->user();
        if ($c && $c->status === 'blocked') {
            Auth::guard('customer')->logout();
            if ($request->is('api/account/me')) {
                return response()->json(['customer' => null]);
            }

            return response()->json(['error' => ['message' => 'هذا الحساب موقوف. تواصل مع المتجر.', 'code' => 'blocked']], 403);
        }

        return $next($request);
    }
}
