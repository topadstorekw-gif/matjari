<?php

namespace App\Http\Middleware;

use App\Services\Systempos\PosConfig;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * جهاز الكاشير (الويب فقط): بعد دخول كاشير أو مشرف برمزه في هذا المتصفح و«PIN إلزامي» مفعّل،
 * تبقى صفحات لوحة التحكم خارج نقطة البيع مقفلة لهذه الجلسة (حتى لو فتح تبويباً جديداً أو خرج من رمزه).
 * يرجع الجهاز طبيعياً: دخول «مدير» برمزه في نقطة البيع، أو «نسيت الرمز؟» بكلمة مرور المالك، أو الخروج من اللوحة والدخول من جديد.
 */
class PosDeviceLock
{
    public const KEY = 'pos_device_role';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->session()->has(self::KEY) || ! self::active()) {
            return $next($request);
        }
        $path = $request->decodedPath();
        // الصور: عرض المكتبة ورفع صورة للمنتج فقط (بدون حذف أو نقل أو مجلدات)
        $media = $path === 'api/admin/media' && in_array($request->method(), ['GET', 'HEAD', 'POST'], true);
        if (str_starts_with($path, 'api/admin/systempos/') || $path === 'api/admin/systempos' || $media) {
            return $next($request);
        }

        return response()->json(['error' => ['message' => 'هذا الجهاز في وضع الكاشير: نقطة البيع فقط.', 'code' => 'pos_device']], 403);
    }

    /** القفل يعمل فقط إذا «PIN إلزامي» مفعّل وفيه كاشير نشط (نفس شرط PosCashier) */
    public static function active(): bool
    {
        if (! \App\Support\Has::table('pos_users')) {
            return false;
        }
        $pin = PosConfig::get()['pin'] ?? [];

        return ! empty($pin['required']) && DB::table('pos_users')->where('is_active', true)->exists();
    }

    /** هل جلسة هذا الطلب في وضع الكاشير؟ (لـ auth/me) */
    public static function on(Request $request): bool
    {
        return $request->hasSession() && $request->session()->has(self::KEY) && self::active();
    }
}
