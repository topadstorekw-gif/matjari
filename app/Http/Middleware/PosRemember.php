<?php

namespace App\Http\Middleware;

use App\Services\Systempos\PosConfig;
use Closure;
use Illuminate\Auth\Recaller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * «تذكرني» على جهاز الكاشير: بعد دخول كاشير أو مشرف برمزه ننقل كوكي «تذكرني» إلى كوكي خاص بنا (مشفّر)،
 * فإذا انتهت الجلسة يرجع الجهاز داخلاً بنفس الحساب لكن في وضع الكاشير (PosDeviceLock) وليس مفتوحاً بالكامل.
 * حذف الكوكي = خروج كامل ويحتاج كلمة المرور. رمز «مدير» أو «نسيت الرمز؟» يرجع «تذكرني» كما كان.
 */
class PosRemember
{
    public const COOKIE = 'pos_remember';

    private const MINUTES = 576000;   // نفس مدة «تذكرني» في Laravel

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->cookies->has(self::COOKIE)) {
            $this->login($request);
        }

        $response = $next($request);
        // جهاز في وضع الكاشير وما زال «تذكرني» العادي عليه (دخل برمزه قبل هذا التحديث أو قبل تفعيل «PIN إلزامي»).
        // بعد الطلب وليس قبله: رمز المدير أو «نسيت الرمز؟» في نفس الطلب يرجّع الجهاز طبيعياً
        if (PosDeviceLock::on($request)) {
            self::hold($request);
        }

        return $response;
    }

    /** الجلسة انتهت: ندخل الحساب من الكوكي في وضع الكاشير */
    private function login(Request $request): void
    {
        $guard = Auth::guard('admin');
        if ($guard->check()) {
            return;
        }
        $r = new Recaller((string) $request->cookies->get(self::COOKIE));
        $admin = $r->valid() ? $guard->getProvider()->retrieveByToken($r->id(), $r->token()) : null;
        if (! $admin || ! $admin->is_active || ! hash_equals($guard->hashPasswordForCookie($admin->getAuthPassword()), (string) $r->hash())) {
            self::forget($request);   // تغيّرت كلمة المرور أو أُوقف الحساب أو سُجّل خروجه

            return;
        }
        $guard->login($admin);
        // الإعداد نفسه وليس PosDeviceLock::active(): لو توقف كل الكاشيرية مؤقتاً يبقى الجهاز جهاز كاشير
        if (! empty(PosConfig::get()['pin']['required'])) {
            $request->session()->put(PosDeviceLock::KEY, 'cashier');
        } else {
            self::release($request);   // «PIN إلزامي» توقف: الجهاز طبيعي
        }
    }

    /** دخل كاشير/مشرف: «تذكرني» العادي يتوقف على هذا الجهاز ويحل محله كوكي وضع الكاشير */
    public static function hold(Request $request): void
    {
        $name = Auth::guard('admin')->getRecallerName();
        $value = $request->cookies->get($name);
        if (is_string($value) && $value !== '') {
            Cookie::queue(Cookie::make(self::COOKIE, $value, self::MINUTES));
            Cookie::queue(Cookie::forget($name));
        }
    }

    /** رجع الجهاز طبيعياً: نرجّع «تذكرني» العادي */
    public static function release(Request $request): void
    {
        $value = $request->cookies->get(self::COOKIE);
        if (is_string($value) && $value !== '') {
            Cookie::queue(Cookie::make(Auth::guard('admin')->getRecallerName(), $value, self::MINUTES));
        }
        self::forget($request);
    }

    public static function forget(Request $request): void
    {
        if ($request->cookies->has(self::COOKIE)) {
            Cookie::queue(Cookie::forget(self::COOKIE));
        }
    }
}
