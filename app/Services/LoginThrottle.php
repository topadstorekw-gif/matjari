<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * محاولات الدخول الخاطئة للمدير: القفل على (اسم الدخول + IP المحاول) وليس على الحساب نفسه،
 * حتى لا يقدر أحد يقفل حساب صاحب المتجر من جهاز آخر. نفس الرسالة سواء كان الحساب موجوداً أو لا.
 */
class LoginThrottle
{
    public const MAX = 5;

    public const MINUTES = 15;

    public static function key(string $scope, string $login, Request $request): string
    {
        return 'login-fail:'.$scope.':'.sha1(mb_strtolower(trim($login)).'|'.ClientIp::get($request));
    }

    /** دقائق الانتظار المتبقية إن كان مقفولاً، وإلا 0 */
    public static function blockedMinutes(string $key): int
    {
        return RateLimiter::tooManyAttempts($key, self::MAX) ? max(1, (int) ceil(RateLimiter::availableIn($key) / 60)) : 0;
    }

    /** يسجّل محاولة خاطئة ويرجع المحاولات المتبقية */
    public static function fail(string $key): int
    {
        RateLimiter::hit($key, self::MINUTES * 60);

        return max(0, self::MAX - RateLimiter::attempts($key));
    }

    public static function clear(string $key): void
    {
        RateLimiter::clear($key);
    }
}
