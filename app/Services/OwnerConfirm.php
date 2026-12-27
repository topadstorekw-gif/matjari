<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * تعديل حساس في لوحة التحكم (ربط البريد وواتساب): للمالك فقط ومع كلمة مروره في نفس الطلب (current_password).
 * الأكواد التي تفهمها الواجهة (AskOwnerPass في dashboard.js): password_required ثم password_wrong.
 */
class OwnerConfirm
{
    /** null = مسموح، وإلا الرد الجاهز */
    public static function check(Request $request, string $what): ?JsonResponse
    {
        $admin = $request->user('admin');
        if (! $admin || $admin->role !== 'owner') {
            return self::error($what.' يغيّرها المالك فقط.', 'owner_only', 403);
        }
        $pass = Input::str($request->input('current_password'));
        if ($pass === '') {
            return self::error($what.' تحتاج كلمة مرور المالك لتغييرها. غيّرها من لوحة التحكم في المتصفح.', 'password_required');
        }
        $key = 'owner-confirm:'.$admin->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return self::error('محاولات كثيرة. حاول بعد '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' دقيقة.', 'password_locked', 429);
        }
        if (! Hash::check($pass, $admin->password)) {
            RateLimiter::hit($key, 15 * 60);

            return self::error('كلمة المرور غير صحيحة.', 'password_wrong');
        }
        RateLimiter::clear($key);

        return null;
    }

    private static function error(string $message, string $code, int $status = 422): JsonResponse
    {
        return response()->json(['error' => ['message' => $message, 'code' => $code]], $status);
    }
}
