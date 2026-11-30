<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\OneTimeCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * تسجيل دخول المدير: الدخول، التحقق بخطوتين، الخروج، بيانات المدير الحالي
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;   // محاولات خاطئة قبل القفل

    private const LOCK_MINUTES = 15;

    // hash لكلمة عشوائية، يُستخدم عندما لا يوجد الحساب
    private const DUMMY_HASH = '$2y$12$s/Lemi.uoqVAoJCoRtsmW.3FAHVBOg0g3sY2LdOQv.Ar/OswqSCCu';

    private const PENDING_KEY = 'admin_2fa_pending';   // مدير أدخل كلمة المرور وينتظر الرمز

    public function __construct(private OneTimeCodes $codes) {}

    /** POST /api/admin/auth/login  { login, password, remember } */
    public function login(Request $request): JsonResponse
    {
        $login = trim((string) $request->input('login'));
        $password = (string) $request->input('password');
        $remember = $request->boolean('remember');

        if ($login === '' || $password === '') {
            return $this->error('اكتب البريد الإلكتروني أو اسم المستخدم وكلمة المرور.', 422);
        }

        $admin = Admin::where('email', $login)->orWhere('username', $login)->first();

        if ($admin?->isLocked()) {
            $mins = (int) ceil(now()->diffInSeconds($admin->locked_until) / 60);

            return $this->error("الحساب موقوف مؤقتاً بسبب محاولات خاطئة. حاول بعد {$mins} دقيقة.", 423);
        }

        // نفحص كلمة المرور حتى لو لم يوجد الحساب، حتى لا يُعرف وجوده من سرعة الرد
        $valid = Hash::check($password, $admin?->password ?? self::DUMMY_HASH);

        if (! $admin || ! $valid || ! $admin->is_active) {
            if (! $admin) {
                return $this->error('البيانات غير صحيحة.', 401);
            }

            $admin->increment('failed_attempts');
            if ($admin->failed_attempts >= self::MAX_ATTEMPTS) {
                $admin->forceFill(['failed_attempts' => 0, 'locked_until' => now()->addMinutes(self::LOCK_MINUTES)])->save();
                Log::warning("[أمان] قفل حساب المدير {$admin->email} بعد محاولات خاطئة", ['ip' => $request->ip()]);

                return $this->error('محاولات كثيرة. تم إيقاف الحساب لمدة '.self::LOCK_MINUTES.' دقيقة.', 423);
            }

            $left = self::MAX_ATTEMPTS - $admin->failed_attempts;

            return $this->error("البيانات غير صحيحة. المحاولات المتبقية: {$left}", 401);
        }

        $admin->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();

        // التحقق بخطوتين: نحفظ المدير "بانتظار الرمز" بدون تسجيل دخوله
        if ($admin->two_factor) {
            $request->session()->regenerate();
            $request->session()->put(self::PENDING_KEY, ['id' => $admin->id, 'remember' => $remember]);
            $this->sendCode($admin);

            return response()->json(['twoFactor' => true, 'phoneHint' => $admin->phone ? substr($admin->phone, -2) : null]);
        }

        return $this->completeLogin($request, $admin, $remember);
    }

    /** POST /api/admin/auth/verify  { code } */
    public function verify(Request $request): JsonResponse
    {
        $pending = $request->session()->get(self::PENDING_KEY);
        if (! $pending) {
            return $this->error('انتهت الجلسة. سجّل الدخول من جديد.', 401);
        }

        $code = preg_replace('/\D/', '', (string) $request->input('code'));
        if (strlen($code) !== 6) {
            return $this->error('أدخل الرمز كاملاً (6 أرقام).', 422);
        }

        $result = $this->codes->verify('admin', $pending['id'], 'login_2fa', $code);
        if ($result !== 'ok') {
            return $this->error(match ($result) {
                'expired' => 'انتهت صلاحية الرمز. اطلب رمزاً جديداً.',
                'too_many' => 'محاولات كثيرة. اطلب رمزاً جديداً.',
                default => 'الرمز غير صحيح.',
            }, 422);
        }

        $admin = Admin::where('id', $pending['id'])->where('is_active', true)->first();
        if (! $admin) {
            return $this->error('انتهت الجلسة. سجّل الدخول من جديد.', 401);
        }
        $request->session()->forget(self::PENDING_KEY);

        return $this->completeLogin($request, $admin, $pending['remember']);
    }

    /** POST /api/admin/auth/resend */
    public function resend(Request $request): JsonResponse
    {
        $pending = $request->session()->get(self::PENDING_KEY);
        $admin = $pending ? Admin::find($pending['id']) : null;
        if (! $admin) {
            return $this->error('لا يوجد دخول بانتظار التحقق.', 400);
        }
        if ($this->codes->sentRecently('admin', $admin->id, 'login_2fa')) {
            return $this->error('انتظر 30 ثانية قبل طلب رمز جديد.', 429);
        }
        $this->sendCode($admin);

        return response()->json(['ok' => true]);
    }

    /** POST /api/admin/auth/forgot  { email }  — نفس الرد دائماً حتى لا نكشف هل البريد مسجل */
    public function forgot(Request $request): JsonResponse
    {
        $email = trim((string) $request->input('email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->error('اكتب بريداً إلكترونياً صحيحاً.', 422);
        }
        // TODO: إرسال رابط الاستعادة بعد ربط خدمة البريد
        Log::info("[استعادة كلمة المرور] طلب للبريد {$email}");

        return response()->json(['ok' => true, 'message' => 'إذا كان البريد مسجلاً ستصلك رسالة خلال دقائق.']);
    }

    /** POST /api/admin/auth/logout */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    /** GET /api/admin/auth/me */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['admin' => $request->user('admin')->toPublic()]);
    }

    private function completeLogin(Request $request, Admin $admin, bool $remember): JsonResponse
    {
        Auth::guard('admin')->login($admin, $remember);
        $request->session()->regenerate();   // رقم جلسة جديد بعد الدخول
        $admin->forceFill(['last_login_at' => now()])->save();

        return response()->json(['twoFactor' => false, 'admin' => $admin->toPublic()]);
    }

    private function sendCode(Admin $admin): void
    {
        $code = $this->codes->issue('admin', $admin->id, 'login_2fa');
        $this->codes->deliver($admin->phone ?: $admin->email, $code, 'login_2fa');
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['message' => $message]], $status);
    }
}
