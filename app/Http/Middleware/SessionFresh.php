<?php

namespace App\Http\Middleware;

use App\Services\CustomerDevices;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * بعد تغيير كلمة المرور (أو إيقاف حساب المدير) كل الجلسات المفتوحة على الأجهزة الأخرى تخرج فوراً:
 * نحفظ في الجلسة بصمة كلمة المرور وقت الدخول، وإذا تغيّرت كلمة المرور تُسجَّل الجلسة خروجاً.
 * الجهاز الذي غيّر كلمة المرور يحدّث بصمته بـ SessionFresh::refresh فيبقى داخلاً.
 */
class SessionFresh
{
    public const GUARDS = ['admin', 'customer'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            foreach (self::GUARDS as $g) {
                $guard = Auth::guard($g);
                if (! $guard->check()) {
                    continue;
                }
                $u = $guard->user();
                $key = 'pw_stamp_'.$g;
                $saved = (string) $request->session()->get($key, '');
                $stamp = self::stamp($u);
                $inactive = $g === 'admin' && ! $u->is_active;   // العميل الموقوف يتعامل معه CustomerActive برسالته
                $sameUser = str_starts_with($saved, $u->getAuthIdentifier().':');
                if ($inactive || ($sameUser && ! hash_equals($saved, $stamp))) {
                    // العميل: هذا الجهاز فقط، لأن logout() يلغي «تذكّرني» للجهاز الذي غيّر كلمة المرور أيضاً
                    $g === 'customer' ? $guard->logoutCurrentDevice() : $guard->logout();
                    $request->session()->forget($key);
                } elseif (! $sameUser) {
                    $request->session()->put($key, $stamp);
                }
            }
            CustomerDevices::check($request);   // الجوال الزائد عن 3 يخرج
        }

        return $next($request);
    }

    /** يحدّث بصمة الجلسة الحالية بعد تغيير كلمة المرور منها */
    public static function refresh(Request $request, string $guard): void
    {
        $u = Auth::guard($guard)->user();
        if ($u && $request->hasSession()) {
            $request->session()->put('pw_stamp_'.$guard, self::stamp($u));
        }
    }

    private static function stamp($u): string
    {
        return $u->getAuthIdentifier().':'.hash('sha256', (string) $u->getAuthPassword());
    }
}
