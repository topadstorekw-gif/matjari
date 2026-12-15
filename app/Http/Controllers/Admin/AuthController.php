<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\StoreEmail;
use App\Models\Admin;
use App\Services\AdminDevices;
use App\Services\AdminGate;
use App\Services\OneTimeCodes;
use App\Services\Settings;
use App\Services\StoreMailer;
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

    public function __construct(private OneTimeCodes $codes, private AdminDevices $devices, private StoreMailer $mailer) {}

    /** POST /api/admin/auth/login  { login, password, remember } */
    public function login(Request $request): JsonResponse
    {
        $login = trim((string) $request->input('login'));
        $password = (string) $request->input('password');
        $remember = $request->boolean('remember');

        // الدخول يُقبل فقط من صفحة الدخول الصحيحة (الرابط السري إن وُجد)
        if (! AdminGate::check($request->input('gate'))) {
            return $this->error('البيانات غير صحيحة.', 401);
        }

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
            \App\Services\Activity::log('admin_login_failed', 'اسم الدخول: '.mb_substr($login, 0, 3).'***', null, null, ['known' => (bool) $admin], null);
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

        // جهاز جديد: رمز تحقق على بريد المدير، ونحفظه "بانتظار الرمز" بدون تسجيل دخوله
        if ($this->needsCode($request, $admin)) {
            $request->session()->regenerate();
            $request->session()->put(self::PENDING_KEY, ['id' => $admin->id, 'remember' => $remember]);
            if ($err = $this->sendCode($request, $admin)) {
                return $this->error($err, 503);
            }

            return response()->json(['twoFactor' => true, 'emailHint' => self::maskEmail($admin->email)]);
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
        $this->devices->remember($request, $admin);   // لا نطلب الرمز على هذا الجهاز مرة ثانية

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
        if ($err = $this->sendCode($request, $admin)) {
            return $this->error($err, 503);
        }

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

    /** GET /api/admin/devices  أجهزة الدخول الموثوقة للمدير الحالي */
    public function devices(Request $request): JsonResponse
    {
        return response()->json([
            'devices' => $this->devices->list($request, $request->user('admin')),
            'enabled' => (bool) config('app.admin_otp'),
            'otp' => (bool) (app(Settings::class)->get('security')['admin_otp'] ?? true),
            'can_toggle' => $request->user('admin')->role === 'owner',
            'mail_ready' => $this->mailer->configured(),
            'email' => $request->user('admin')->email,
        ]);
    }

    /** DELETE /api/admin/devices/{id}  أو  DELETE /api/admin/devices (كل الأجهزة عدا الحالي) */
    public function forgetDevice(Request $request, ?int $id = null): JsonResponse
    {
        $n = $this->devices->forget($request->user('admin'), $id, $id === null, $request);

        return response()->json(['ok' => true, 'removed' => $n]);
    }

    /** PUT /api/admin/account  تغيير اسم المستخدم والبريد وكلمة المرور للمدير الحالي (يحتاج كلمة المرور الحالية) */
    public function updateAccount(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $d = $request->validate([
            'current_password' => ['required', 'string'],
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:admins,username,'.$admin->id],
            'email' => ['required', 'email', 'max:150', 'unique:admins,email,'.$admin->id],
            'password' => ['nullable', 'string', 'min:8', 'max:100', 'confirmed', 'regex:/[A-Za-z]/', 'regex:/\d/'],
        ], [
            'current_password.required' => 'اكتب كلمة المرور الحالية للتأكيد.',
            'name.required' => 'اكتب الاسم.', 'name.min' => 'الاسم قصير جداً.',
            'username.required' => 'اكتب اسم المستخدم.', 'username.min' => 'اسم المستخدم 3 أحرف على الأقل.',
            'username.regex' => 'اسم المستخدم بالأحرف الإنجليزية والأرقام و . _ - فقط (بدون مسافات).',
            'username.unique' => 'اسم المستخدم مستخدم لمدير آخر.',
            'email.required' => 'اكتب البريد الإلكتروني.', 'email.email' => 'البريد الإلكتروني غير صحيح.', 'email.unique' => 'البريد مستخدم لمدير آخر.',
            'password.min' => 'كلمة المرور الجديدة 8 أحرف على الأقل.', 'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
            'password.regex' => 'كلمة المرور يجب أن تحتوي حروفاً وأرقاماً.',
        ]);
        if (! Hash::check($d['current_password'], $admin->password)) {
            return response()->json(['error' => ['message' => 'كلمة المرور الحالية غير صحيحة.', 'fields' => ['current_password' => 'كلمة المرور الحالية غير صحيحة.']]], 422);
        }
        $changed = [];
        foreach (['name', 'username', 'email'] as $f) {
            if ($admin->{$f} !== $d[$f]) {
                $changed[] = $f;
            }
        }
        $admin->fill(['name' => trim($d['name']), 'username' => $d['username'], 'email' => strtolower($d['email'])]);
        if (! empty($d['password'])) {
            $admin->password = $d['password'];
            $changed[] = 'password';
            // كلمة مرور جديدة: كل الأجهزة الأخرى تحتاج رمز تحقق من جديد
            $this->devices->forget($admin, null, true, $request);
            \App\Services\MobileSessions::revokeOthers($admin->id, $request->attributes->get('mobile_session')?->id);
            $admin->setRememberToken(\Illuminate\Support\Str::random(60));
        }
        $admin->save();
        Log::info('[أمان] تعديل حساب المدير', ['admin' => $admin->id, 'changed' => $changed, 'ip' => $request->ip()]);

        return response()->json(['admin' => $admin->toPublic(), 'message' => in_array('password', $changed, true)
            ? 'تم الحفظ وتغيير كلمة المرور. الأجهزة الأخرى ستحتاج رمز تحقق عند دخولها القادم.' : 'تم حفظ بيانات الحساب.']);
    }

    /** GET /api/admin/security  رابط صفحة الدخول (المالك) */
    public function security(): JsonResponse
    {
        return response()->json($this->gateInfo());
    }

    /** PUT /api/admin/security  { current_password, mode: secret|default, path? } */
    public function updateSecurity(Request $request, Settings $settings): JsonResponse
    {
        $admin = $request->user('admin');
        if (! Hash::check((string) $request->input('current_password'), $admin->password)) {
            return response()->json(['error' => ['message' => 'كلمة المرور الحالية غير صحيحة.', 'fields' => ['current_password' => 'كلمة المرور الحالية غير صحيحة.']]], 422);
        }
        if (config('app.admin_path')) {
            return $this->error('الرابط محدد من ملف .env (ADMIN_PATH). عدّله أو احذفه من هناك.', 422);
        }
        $path = '';
        if ($request->input('mode') === 'secret') {
            $path = strtolower(trim((string) $request->input('path'), '/ ')) ?: AdminGate::random();
            if ($err = AdminGate::invalid($path)) {
                return response()->json(['error' => ['message' => $err, 'fields' => ['path' => $err]]], 422);
            }
        }
        $settings->set('security', ['admin_path' => $path]);
        Log::warning('[أمان] تغيير رابط دخول لوحة التحكم', ['admin' => $admin->id, 'secret' => $path !== '', 'ip' => $request->ip()]);

        return response()->json($this->gateInfo() + ['message' => $path ? 'تم تفعيل الرابط السري. احفظه الآن، الرابط /admin لم يعد يعمل.' : 'رجع رابط الدخول إلى /admin.']);
    }

    /** PUT /api/admin/security/otp  { enabled, current_password? } — المالك: تشغيل/إيقاف رمز التحقق لدخول اللوحة (الإيقاف يحتاج كلمة المرور الحالية) */
    public function updateOtp(Request $request, Settings $settings): JsonResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']], ['enabled.required' => 'اختر تشغيل أو إيقاف.']);
        $admin = $request->user('admin');
        $on = $request->boolean('enabled');
        if (! $on && ! Hash::check((string) $request->input('current_password'), $admin->password)) {
            return response()->json(['error' => ['message' => 'كلمة المرور الحالية غير صحيحة.', 'fields' => ['current_password' => 'كلمة المرور الحالية غير صحيحة.']]], 422);
        }
        $settings->set('security', ['admin_otp' => $on]);
        Log::warning('[أمان] '.($on ? 'تشغيل' : 'إيقاف').' رمز التحقق لدخول لوحة التحكم', ['admin' => $admin->id, 'ip' => $request->ip()]);

        return response()->json(['otp' => $on, 'message' => $on
            ? 'تم تشغيل رمز التحقق: الدخول من جهاز جديد يحتاج رمزاً على البريد.'
            : 'تم إيقاف رمز التحقق: الدخول بكلمة المرور فقط.']);
    }

    private function gateInfo(): array
    {
        $path = AdminGate::path();

        return ['secret' => AdminGate::isSecret(), 'path' => $path, 'url' => url('/'.$path), 'from_env' => (bool) config('app.admin_path'), 'suggest' => AdminGate::random()];
    }

    private function completeLogin(Request $request, Admin $admin, bool $remember): JsonResponse
    {
        Auth::guard('admin')->login($admin, $remember);
        $request->session()->regenerate();   // رقم جلسة جديد بعد الدخول
        $admin->forceFill(['last_login_at' => now()])->save();

        return response()->json(['twoFactor' => false, 'admin' => $admin->toPublic()]);
    }

    /** هل يحتاج هذا الدخول رمز تحقق؟ (جهاز غير موثوق، والبريد مضبوط حتى يصل الرمز) */
    private function needsCode(Request $request, Admin $admin): bool
    {
        if (! AdminDevices::otpOn() || ! $admin->email) {
            return false;
        }
        if (! $this->mailer->configured()) {
            Log::warning('[أمان] دخول لوحة التحكم بدون رمز تحقق لأن إعدادات البريد غير مضبوطة', ['admin' => $admin->id]);

            return false;
        }

        return ! $this->devices->trusted($request, $admin);
    }

    /** يرسل رمز الدخول على بريد المدير. يرجع null عند النجاح أو رسالة خطأ */
    public function sendCode(Request $request, Admin $admin): ?string
    {
        $code = $this->codes->issue('admin', $admin->id, 'login_2fa');
        $store = app(Settings::class)->get('store')['name_ar'] ?? 'متجري';
        $device = AdminDevices::describe((string) $request->userAgent());
        $when = now()->timezone('Asia/Kuwait')->format('Y-m-d h:i A');
        $err = $this->mailer->send($admin->email, new StoreEmail(
            subjectLine: "رمز الدخول إلى لوحة التحكم: {$code} | {$store}",
            heading: 'رمز التحقق لدخول لوحة التحكم',
            lines: ["مرحباً {$admin->name}،", 'طلبتَ تسجيل الدخول إلى لوحة تحكم المتجر من جهاز جديد. أدخل هذا الرمز لإكمال الدخول:'],
            after: [
                'الرمز صالح لمدة 10 دقائق ويُستخدم مرة واحدة.',
                "الجهاز: {$device} · IP: {$request->ip()} · {$when}",
                '⚠️ إذا لم تكن أنت، لا تُعطِ الرمز لأحد وغيّر كلمة مرور لوحة التحكم فوراً.',
            ],
            storeName: $store, storeUrl: url('/'), preheader: "رمز الدخول: {$code}", code: $code,
        ));
        if ($err !== null) {
            // البريد لم يُرسل: نكتب الرمز في سجل الموقع (storage/logs) حتى لا يُقفل صاحب المتجر خارج لوحته
            Log::error("[login_2fa] تعذّر إرسال الرمز إلى {$admin->email}: {$err}. الرمز: {$code}");

            return 'تعذّر إرسال رمز التحقق على البريد. تأكد من إعدادات البريد (SMTP) ثم حاول مرة أخرى.';
        }

        return null;
    }

    /** to••••@gmail.com */
    public static function maskEmail(string $email): string
    {
        [$u, $d] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($u, 0, 2).'••••@'.$d;
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['message' => $message]], $status);
    }
}
