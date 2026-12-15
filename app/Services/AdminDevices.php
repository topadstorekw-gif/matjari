<?php

namespace App\Services;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * الأجهزة الموثوقة للمديرين: بعد إدخال رمز التحقق الصحيح نحفظ الجهاز (كوكي مشفّرة httpOnly)
 * فلا يُطلب الرمز مرة ثانية على نفس الجهاز إلا إذا حُذف من لوحة التحكم أو انتهت مدته.
 */
class AdminDevices
{
    public const COOKIE = 'mj_admin_device';

    public const DAYS = 180;

    /** رمز التحقق (OTP) لدخول لوحة التحكم مفعّل؟ — ADMIN_OTP في .env (افتراضي true) + خيار المالك في الإعدادات ← الأمان */
    public static function otpOn(): bool
    {
        return (bool) config('app.admin_otp') && (bool) (app(Settings::class)->get('security')['admin_otp'] ?? true);
    }

    /** هل هذا الجهاز موثوق لهذا المدير؟ (ويحدّث آخر استخدام) */
    public function trusted(Request $request, Admin $admin): bool
    {
        $token = (string) $request->cookie(self::COOKIE);
        if (strlen($token) < 40) {
            return false;
        }
        $row = DB::table('admin_devices')->where('token_hash', hash('sha256', $token))->first();
        if (! $row || (int) $row->admin_id !== $admin->id || now()->greaterThan($row->expires_at)) {
            return false;
        }
        DB::table('admin_devices')->where('id', $row->id)->update(['last_used_at' => now(), 'ip' => $request->ip()]);

        return true;
    }

    /** يحفظ الجهاز الحالي كموثوق ويضع الكوكي */
    public function remember(Request $request, Admin $admin): void
    {
        $token = Str::random(64);
        DB::table('admin_devices')->insert([
            'admin_id' => $admin->id,
            'token_hash' => hash('sha256', $token),
            'name' => self::describe((string) $request->userAgent()),
            'ip' => $request->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // تنظيف الأجهزة المنتهية
        DB::table('admin_devices')->where('expires_at', '<', now())->delete();

        Cookie::queue(Cookie::make(self::COOKIE, $token, self::DAYS * 24 * 60, '/', null, $request->isSecure(), true, false, 'lax'));
    }

    /** أجهزة المدير للعرض في لوحة التحكم */
    public function list(Request $request, Admin $admin): array
    {
        $current = hash('sha256', (string) $request->cookie(self::COOKIE));

        return DB::table('admin_devices')->where('admin_id', $admin->id)->where('expires_at', '>', now())
            ->orderByDesc('last_used_at')->get()
            ->map(fn ($d) => [
                'id' => $d->id,
                'name' => $d->name ?: 'جهاز',
                'ip' => $d->ip,
                'last_used_at' => $d->last_used_at,
                'created_at' => $d->created_at,
                'current' => hash_equals($d->token_hash, $current),
            ])->all();
    }

    public function forget(Admin $admin, ?int $id = null, bool $exceptCurrent = false, ?Request $request = null): int
    {
        $q = DB::table('admin_devices')->where('admin_id', $admin->id);
        if ($id) {
            $q->where('id', $id);
        }
        if ($exceptCurrent && $request) {
            $q->where('token_hash', '!=', hash('sha256', (string) $request->cookie(self::COOKIE)));
        }

        return $q->delete();
    }

    /** وصف مختصر للجهاز من المتصفح: «آيفون · Safari» */
    public static function describe(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'آيفون',
            str_contains($ua, 'iPad') => 'آيباد',
            str_contains($ua, 'Android') => 'أندرويد',
            str_contains($ua, 'Windows') => 'ويندوز',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'ماك',
            str_contains($ua, 'Linux') => 'لينكس',
            default => 'جهاز',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung',
            str_contains($ua, 'CriOS') || str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'FxiOS') || str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => '',
        };

        return $browser ? "{$os} · {$browser}" : $os;
    }
}
