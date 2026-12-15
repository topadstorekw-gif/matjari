<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Admin\AuthController as AdminAuth;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Activity;
use App\Services\AdminDevices;
use App\Services\AdminGate;
use App\Services\ClientIp;
use App\Services\MobileSessions;
use App\Services\OneTimeCodes;
use App\Services\Settings;
use App\Services\StoreMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * دخول تطبيق الآيفون (بدون كوكيز أو CSRF): نفس قواعد لوحة الويب
 * (قفل بعد 5 محاولات، رمز تحقق على البريد للجهاز الجديد، الرابط السري إن كان مفعّلاً)
 * والنتيجة توكن Bearer يُحفظ في Keychain داخل التطبيق.
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;

    private const DUMMY_HASH = '$2y$12$s/Lemi.uoqVAoJCoRtsmW.3FAHVBOg0g3sY2LdOQv.Ar/OswqSCCu';

    public function __construct(private OneTimeCodes $codes, private StoreMailer $mailer) {}

    /** GET /api/mobile/info — معلومات عامة يعرضها التطبيق قبل الدخول (اسم المتجر وشعاره) */
    public function info(Settings $settings): JsonResponse
    {
        $s = $settings->get('store');

        return response()->json([
            'name_ar' => $s['name_ar'], 'name_en' => $s['name_en'],
            'logo' => url($s['logo_small'] ?: $s['logo']),
            'secret_gate' => AdminGate::isSecret(),
            'api' => 1,
        ]);
    }

    /** POST /api/mobile/auth/login {login, password, gate?, device_id, device_name, app_version, trust_token?} */
    public function login(Request $request): JsonResponse
    {
        $login = trim((string) $request->input('login'));
        $password = (string) $request->input('password');
        if (! AdminGate::check($request->input('gate') ?: AdminGate::DEFAULT)) {
            return $this->error('البيانات غير صحيحة.', 401, 'gate');
        }
        if ($login === '' || $password === '') {
            return $this->error('اكتب البريد الإلكتروني أو اسم المستخدم وكلمة المرور.', 422);
        }
        $admin = Admin::where('email', $login)->orWhere('username', $login)->first();
        if ($admin?->isLocked()) {
            $mins = (int) ceil(now()->diffInSeconds($admin->locked_until) / 60);

            return $this->error("الحساب موقوف مؤقتاً بسبب محاولات خاطئة. حاول بعد {$mins} دقيقة.", 423);
        }
        $valid = Hash::check($password, $admin?->password ?? self::DUMMY_HASH);
        if (! $admin || ! $valid || ! $admin->is_active) {
            Activity::log('admin_login_failed', 'تطبيق الآيفون: '.mb_substr($login, 0, 3).'***', null, null, ['known' => (bool) $admin, 'app' => true], null);
            if (! $admin) {
                return $this->error('البيانات غير صحيحة.', 401);
            }
            $admin->increment('failed_attempts');
            if ($admin->failed_attempts >= self::MAX_ATTEMPTS) {
                $admin->forceFill(['failed_attempts' => 0, 'locked_until' => now()->addMinutes(self::LOCK_MINUTES)])->save();
                Log::warning("[أمان] قفل حساب المدير {$admin->email} بعد محاولات خاطئة من التطبيق", ['ip' => ClientIp::get($request)]);

                return $this->error('محاولات كثيرة. تم إيقاف الحساب لمدة '.self::LOCK_MINUTES.' دقيقة.', 423);
            }

            return $this->error('البيانات غير صحيحة. المحاولات المتبقية: '.(self::MAX_ATTEMPTS - $admin->failed_attempts), 401);
        }
        $admin->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();

        if ($this->needsCode($request, $admin)) {
            $pending = Str::random(48);
            Cache::put('mobile_2fa.'.hash('sha256', $pending), ['id' => $admin->id], now()->addMinutes(10));
            if ($err = app(AdminAuth::class)->sendCode($request, $admin)) {
                return $this->error($err, 503);
            }

            return response()->json(['two_factor' => true, 'pending' => $pending, 'email_hint' => AdminAuth::maskEmail($admin->email)]);
        }

        return $this->complete($request, $admin, false);
    }

    /** POST /api/mobile/auth/verify {pending, code} */
    public function verify(Request $request): JsonResponse
    {
        $key = 'mobile_2fa.'.hash('sha256', (string) $request->input('pending'));
        $pending = Cache::get($key);
        if (! $pending) {
            return $this->error('انتهت الجلسة. سجّل الدخول من جديد.', 401, 'expired');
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
            return $this->error('انتهت الجلسة. سجّل الدخول من جديد.', 401, 'expired');
        }
        Cache::forget($key);

        return $this->complete($request, $admin, true);
    }

    /** POST /api/mobile/auth/resend {pending} */
    public function resend(Request $request): JsonResponse
    {
        $pending = Cache::get('mobile_2fa.'.hash('sha256', (string) $request->input('pending')));
        $admin = $pending ? Admin::find($pending['id']) : null;
        if (! $admin) {
            return $this->error('لا يوجد دخول بانتظار التحقق.', 400, 'expired');
        }
        if ($this->codes->sentRecently('admin', $admin->id, 'login_2fa')) {
            return $this->error('انتظر 30 ثانية قبل طلب رمز جديد.', 429);
        }
        if ($err = app(AdminAuth::class)->sendCode($request, $admin)) {
            return $this->error($err, 503);
        }

        return response()->json(['ok' => true]);
    }

    /** GET /api/mobile/auth/me */
    public function me(Request $request): JsonResponse
    {
        $admin = $request->user('admin');
        $row = $request->attributes->get('mobile_session');

        return response()->json(['admin' => $admin->toPublic(), 'permissions' => self::permissions($admin->role), 'session_id' => $row->id,
            'push' => ['prefs' => MobileSessions::prefs($row), 'registered' => (bool) $row->apns_token, 'server_ready' => app(\App\Services\Apns::class)->ready()]]);
    }

    /** POST /api/mobile/auth/logout */
    public function logout(Request $request): JsonResponse
    {
        DB::table('admin_app_sessions')->where('id', $request->attributes->get('mobile_session')->id)->delete();

        return response()->json(['ok' => true]);
    }

    /** GET /api/mobile/sessions — أجهزة التطبيق المسجّلة للمدير الحالي */
    public function sessions(Request $request): JsonResponse
    {
        $current = $request->attributes->get('mobile_session')->id;

        return response()->json(['sessions' => DB::table('admin_app_sessions')->where('admin_id', $request->user('admin')->id)
            ->where('expires_at', '>', now())->orderByDesc('last_used_at')->get()
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->device_name, 'platform' => $s->platform, 'app_version' => $s->app_version,
                'ip' => $s->last_ip, 'last_used_at' => $s->last_used_at, 'created_at' => $s->created_at,
                'push' => (bool) $s->apns_token, 'current' => $s->id === $current])]);
    }

    /** DELETE /api/mobile/sessions/{id} */
    public function revoke(Request $request, int $id): JsonResponse
    {
        $n = DB::table('admin_app_sessions')->where('admin_id', $request->user('admin')->id)->where('id', $id)->delete();

        return $n ? response()->json(['message' => 'تم تسجيل خروج الجهاز.']) : $this->error('الجهاز غير موجود.', 404);
    }

    /** ما يستطيع المدير فعله في التطبيق (نفس صلاحيات لوحة الويب) */
    public static function permissions(string $role): array
    {
        $manage = in_array($role, ['owner', 'manager'], true);

        return [
            'role' => $role,
            'orders_view' => true, 'orders_status' => true, 'orders_edit' => $manage, 'orders_delete' => $manage,
            'products_view' => true, 'products_edit' => $manage, 'stock_edit' => $manage,
            'customers_view' => true, 'customers_edit' => $manage,
            'reviews_view' => true, 'reviews_manage' => $manage,
            'settings_view' => true, 'settings_edit' => $manage, 'payments_edit' => $manage,
            'store_status_edit' => $manage, 'notifications_manage' => $manage, 'app_push_send' => $manage,
            'activity_view' => $manage, 'security_manage' => $role === 'owner', 'backups' => $role === 'owner',
            'apns_manage' => $role === 'owner', 'system_migrate' => $role === 'owner',
        ];
    }

    private function needsCode(Request $request, Admin $admin): bool
    {
        if (! \App\Services\AdminDevices::otpOn() || ! $admin->email || ! $this->mailer->configured()) {
            return false;
        }
        $trust = (string) $request->input('trust_token');
        if (strlen($trust) === 64) {
            $row = DB::table('admin_devices')->where('token_hash', hash('sha256', $trust))->first();
            if ($row && (int) $row->admin_id === $admin->id && now()->lessThan($row->expires_at)) {
                DB::table('admin_devices')->where('id', $row->id)->update(['last_used_at' => now(), 'ip' => ClientIp::get($request)]);

                return false;
            }
        }

        return true;
    }

    private function complete(Request $request, Admin $admin, bool $verified): JsonResponse
    {
        $session = MobileSessions::issue($admin, $request);
        $admin->forceFill(['last_login_at' => now()])->save();
        $out = ['two_factor' => false, 'token' => $session['token'], 'expires_at' => $session['expires_at'],
            'admin' => $admin->toPublic(), 'permissions' => self::permissions($admin->role)];
        if ($verified) {
            // جهاز موثوق: لا نطلب الرمز مرة ثانية (يظهر في «الأجهزة الموثوقة» في لوحة الويب ويمكن حذفه منها)
            $trust = Str::random(64);
            DB::table('admin_devices')->insert([
                'admin_id' => $admin->id, 'token_hash' => hash('sha256', $trust),
                'name' => mb_substr(trim((string) $request->input('device_name')) ?: 'iPhone', 0, 80).' · تطبيق الإدارة',
                'ip' => ClientIp::get($request), 'last_used_at' => now(), 'expires_at' => now()->addDays(AdminDevices::DAYS),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $out['trust_token'] = $trust;
        }

        return response()->json($out);
    }

    private function error(string $message, int $status, ?string $code = null): JsonResponse
    {
        return response()->json(['error' => array_filter(['message' => $message, 'code' => $code])], $status);
    }
}
