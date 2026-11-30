<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * تقييد مسار بصلاحيات معيّنة للمدير
 * مثال: ->middleware('admin.role:owner,manager')
 */
class AdminRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! in_array($request->user('admin')?->role, $roles, true)) {
            return response()->json(['error' => ['message' => 'ليست لديك صلاحية لهذا الإجراء.']], 403);
        }

        return $next($request);
    }
}
