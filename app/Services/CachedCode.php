<?php

namespace App\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * التحقق من رمز من 6 أرقام محفوظ في الكاش ({hash, tries, ...}) مع قفل،
 * حتى لا تتجاوز الطلبات المتزامنة حد المحاولات (5) — رموز واتساب لاستعادة كلمة المرور وتتبع الطلب.
 */
class CachedCode
{
    public const MAX = 5;

    /**
     * @return array{0: string, 1: ?array, 2: int} [ok|missing|wrong|locked|busy, الصف, المحاولات المتبقية]
     */
    public static function check(string $key, string $code): array
    {
        try {
            return Cache::lock($key.':lock', 10)->block(5, function () use ($key, $code) {
                $row = Cache::get($key);
                if (! $row) {
                    return ['missing', null, 0];
                }
                if (! Hash::check($code, $row['hash'])) {
                    $row['tries'] = ($row['tries'] ?? 0) + 1;
                    if ($row['tries'] >= self::MAX) {
                        Cache::forget($key);

                        return ['locked', $row, 0];
                    }
                    $row['exp'] ??= now()->addMinutes(10)->timestamp;   // لا نمدّد صلاحية الرمز مع كل محاولة
                    Cache::put($key, $row, max(1, $row['exp'] - now()->timestamp));

                    return ['wrong', $row, self::MAX - $row['tries']];
                }
                Cache::forget($key);   // رمز لمرة واحدة

                return ['ok', $row, 0];
            });
        } catch (LockTimeoutException) {
            return ['busy', null, 0];
        }
    }
}
