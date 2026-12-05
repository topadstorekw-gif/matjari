<?php

namespace App\Http\Middleware;

use App\Services\Activity;
use App\Services\ClientIp;
use App\Services\IpBlocks;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * يمنع عناوين IP المحظورة من الوصول للمتجر وكل الـ API (حظر فعلي من الخادم وليس إخفاء واجهة)
 * - المدير المسجّل دخوله لا يُحظر أبداً (حتى لا يقفل نفسه بالخطأ)
 * - كل محاولة وصول من عنوان محظور تُسجَّل (مرة كل دقيقة لكل عنوان) وتظهر تنبيهاً في لوحة التحكم
 */
class BlockIps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! IpBlocks::list()) {
            return $next($request);
        }
        $ip = ClientIp::get($request);
        $entry = IpBlocks::match($ip);
        if (! $entry || Auth::guard('admin')->check()) {
            return $next($request);
        }

        if (Cache::add('ipblk:'.$ip, 1, 60)) {
            try {
                DB::table('ip_blocks')->where('ip', $entry)->update(['attempts' => DB::raw('attempts + 1'), 'last_attempt_at' => now()]);
                Activity::log('blocked_attempt', $request->method().' /'.ltrim($request->path(), '/'), null, null, $entry !== $ip ? ['range' => $entry] : []);
            } catch (\Throwable) {
                // الحظر يعمل حتى لو فشل التسجيل
            }
        }

        $msg = 'تم حظر الوصول إلى المتجر من عنوانك. إذا كنت تعتقد أن هذا خطأ تواصل مع المتجر.';
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['error' => ['message' => $msg, 'code' => 'ip_blocked']], 403);
        }

        return response()->view('blocked', ['message' => $msg], 403)
            ->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
