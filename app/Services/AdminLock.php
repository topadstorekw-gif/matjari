<?php

namespace App\Services;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * قفل لوحة التحكم عند عدم الاستخدام (الإعدادات ← الأمان): بعد مدة بدون أي حركة من المدير
 * تُقفل الجلسة في الخادم (كل واجهات admin/* ترجع 423 admin_locked) حتى يدخل رمز PIN الخاص به
 * (أو كلمة المرور إذا لم يضع رمزاً). الطلبات التلقائية في الخلفية لا تُحسب حركة؛ الحركة من admin/auth/ping.
 * الإعداد: Settings security.idle_lock / idle_seconds، ورموز المديرين: Settings admin_pins {a<id>: hash}.
 */
class AdminLock
{
    public const SECONDS = [30, 60, 120, 300, 600, 900];

    private const LAST = 'admin_last_active';

    private const LOCKED = 'admin_locked';

    private const FAILS = 'admin_unlock_fails';

    public const MAX_FAILS = 5;

    private const GRACE = 10;

    public static function config(): array
    {
        $s = app(Settings::class)->get('security');
        $sec = (int) ($s['idle_seconds'] ?? 60);

        return ['enabled' => (bool) ($s['idle_lock'] ?? false), 'seconds' => in_array($sec, self::SECONDS, true) ? $sec : 60];
    }

    public static function hasPin(Admin $admin): bool
    {
        return ! empty(app(Settings::class)->get('admin_pins')['a'.$admin->id] ?? null);
    }

    public static function setPin(Admin $admin, ?string $pin): void
    {
        $pins = app(Settings::class)->get('admin_pins');
        if ($pin === null) {
            unset($pins['a'.$admin->id]);
        } else {
            $pins['a'.$admin->id] = Hash::make($pin);
        }
        DB::table('settings')->updateOrInsert(['key' => 'admin_pins'], ['value' => json_encode((object) $pins), 'updated_at' => now()]);
        Cache::forget('settings.admin_pins');
        Settings::flushMemo();
    }

    /** هل الجلسة مقفلة الآن؟ (ويقفلها إذا انتهت مدة عدم الاستخدام) */
    public static function locked(Request $request): bool
    {
        $cfg = self::config();
        $s = $request->session();
        if (! $cfg['enabled']) {
            $s->forget(self::LOCKED);

            return false;
        }
        if ($s->get(self::LOCKED)) {
            return true;
        }
        $last = (int) $s->get(self::LAST, 0);
        // جلسة بدون وقت آخر حركة = دخلت بـ «تذكرني» بعد إغلاق المتصفح (أو قبل تشغيل الميزة) ← تحتاج الرمز
        // GRACE: هامش لأن الواجهة ترسل الحركة كل بضع ثوانٍ (الواجهة نفسها تقفل في الوقت المضبوط بالضبط)
        if ($last === 0 || now()->getTimestamp() - $last >= $cfg['seconds'] + self::GRACE) {
            $s->put(self::LOCKED, true);

            return true;
        }

        return false;
    }

    public static function touch(Request $request): void
    {
        if (! self::locked($request)) {
            $request->session()->put(self::LAST, now()->getTimestamp());
        }
    }

    public static function lock(Request $request): void
    {
        if (self::config()['enabled']) {
            $request->session()->put(self::LOCKED, true);
        }
    }

    /** بعد الدخول: الجلسة مفتوحة والعدّاد يبدأ من الآن */
    public static function fresh(Request $request): void
    {
        $request->session()->put(self::LAST, now()->getTimestamp());
        $request->session()->forget([self::LOCKED, self::FAILS]);
    }

    /** @return string ok | wrong | logout */
    public static function unlock(Request $request, Admin $admin, string $secret): string
    {
        $pin = app(Settings::class)->get('admin_pins')['a'.$admin->id] ?? null;
        $ok = $pin ? (preg_match('/^\d{4,6}$/', $secret) && Hash::check($secret, $pin)) : Hash::check($secret, $admin->password);
        if ($ok) {
            self::fresh($request);

            return 'ok';
        }
        $fails = (int) $request->session()->get(self::FAILS, 0) + 1;
        $request->session()->put(self::FAILS, $fails);

        return $fails >= self::MAX_FAILS ? 'logout' : 'wrong';
    }

    public static function state(Request $request, Admin $admin): array
    {
        return self::config() + ['locked' => self::locked($request), 'has_pin' => self::hasPin($admin)];
    }
}
