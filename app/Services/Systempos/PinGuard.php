<?php

namespace App\Services\Systempos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * عدّاد يومي لرموز PIN الخاطئة لكل حساب لوحة (فوق حد «5 كل 15 دقيقة»):
 * بعد LIMIT رمزاً خاطئاً خلال 24 ساعة يتوقف رمز المشرف والمدير فقط (الرد نفس «رمز غير صحيح»)، والكاشير يكمل البيع عادي.
 * لا يصفّره رمز صحيح؛ يصفّره دخول المالك بكلمة مروره أو «نسيت الرمز؟»، أو مرور 24 ساعة.
 */
class PinGuard
{
    public const LIMIT = 30;

    /** الأدوار التي تفتح أكثر من البيع */
    public const STRONG = ['supervisor', 'manager'];

    private static function key(?int $adminId): string
    {
        return 'pos-pin-day:'.(int) $adminId;
    }

    public static function blocked(?int $adminId, string $role): bool
    {
        return in_array($role, self::STRONG, true) && RateLimiter::tooManyAttempts(self::key($adminId), self::LIMIT);
    }

    /** رمز خاطئ: يُحسب، وعند الوصول للحد ننبّه المالك مرة واحدة */
    public static function fail(?int $adminId, array $ctx): void
    {
        if (RateLimiter::hit(self::key($adminId), 24 * 3600) === self::LIMIT) {
            $name = (string) DB::table('admins')->where('id', $adminId)->value('name');
            Sales::alert('رموز خاطئة كثيرة في نقطة البيع', self::LIMIT." رمزاً خاطئاً خلال 24 ساعة على حساب «{$name}». توقف دخول المشرف والمدير برمزهم على هذا الحساب مؤقتاً، والكاشير يكمل البيع عادي. لإرجاعه: ادخل لوحة التحكم بكلمة مرورك من جديد.", null, $ctx, 'pin');
        }
    }

    public static function clear(): void
    {
        foreach (DB::table('admins')->pluck('id') as $id) {
            RateLimiter::clear(self::key((int) $id));
        }
    }
}
