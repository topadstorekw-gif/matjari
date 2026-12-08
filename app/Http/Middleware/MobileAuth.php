<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Services\MobileSessions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * دخول تطبيق الآيفون: Authorization: Bearer <token> (أو X-Admin-Token)
 * بعد التحقق نضع المدير على حارس admin حتى تعمل كل متحكمات لوحة التحكم وصلاحياتها (admin.role) كما هي.
 */
class MobileAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        // X-Admin-Token احتياطي لبعض السيرفرات التي تحذف رأس Authorization
        $row = MobileSessions::find($request->bearerToken() ?: $request->header('X-Admin-Token'));
        $admin = $row ? Admin::find($row->admin_id) : null;
        if (! $row || ! $admin || ! $admin->is_active) {
            return response()->json(['error' => ['message' => 'انتهت الجلسة. سجّل الدخول من جديد.', 'code' => 'unauthenticated']], 401);
        }
        if ($admin->isLocked()) {
            return response()->json(['error' => ['message' => 'الحساب موقوف مؤقتاً.', 'code' => 'locked']], 423);
        }
        Auth::guard('admin')->setUser($admin);
        Auth::shouldUse('admin');
        $request->attributes->set('mobile_session', $row);
        MobileSessions::touch($row, $request);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
