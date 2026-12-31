<?php

namespace App\Http\Controllers;

use App\Mail\StoreEmail;
use App\Models\Customer;
use App\Services\Activity;
use App\Services\CustomerDevices;
use App\Services\CodeQuota;
use App\Services\Settings;
use App\Services\SiteUrl;
use App\Services\StoreMailer;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * حسابات العملاء: إنشاء حساب، تفعيله من رابط البريد، الدخول، واستعادة كلمة المرور
 * روابط التفعيل والاستعادة موقّعة ولها مدة صلاحية، ورابط الاستعادة يُستخدم مرة واحدة
 */
class CustomerAuthController extends Controller
{
    /** أقصى كلمات مرور خاطئة للحساب الواحد في الساعة من كل الأجهزة والشبكات */
    public const LOGIN_HOURLY = 30;

    private const PHONE_OK = 'wa_phone_ok';

    public function __construct(private Settings $settings, private StoreMailer $mailer) {}

    private function guard()
    {
        return Auth::guard('customer');
    }

    /** POST /api/account/register */
    public function register(Request $request): JsonResponse
    {
        $acc = $this->settings->get('customer_accounts');
        if (empty($acc['register_enabled'])) {
            return $this->fail('فتح الحسابات متوقف حالياً.', 403);
        }
        $needVerify = ! empty($acc['email_verification']);
        if ($needVerify && ! $this->mailer->configured()) {
            report(new \RuntimeException('Customer registration blocked: SMTP is not configured.'));

            return $this->fail('إنشاء الحسابات غير متاح حالياً. حاول لاحقاً أو أكمل الطلب بدون حساب.', 503);
        }

        $request->merge([
            'email' => Str::lower(trim(\App\Support\Input::str($request->input('email')))),
            'phone' => ltrim(preg_replace('/\D/', '', \App\Support\Input::str($request->input('phone'))), '0'),
            'phone_country' => strtoupper(\App\Support\Input::str($request->input('phone_country', 'KW'))),
            'full_name' => trim(preg_replace('/\s+/u', ' ', \App\Support\Input::str($request->input('full_name')))),
        ]);
        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('customers', 'email')],
            'phone_country' => ['required', Rule::exists('countries', 'code')],
            'phone' => ['required', 'digits_between:7,12'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'terms' => ['accepted'],
        ], [
            'full_name.required' => 'اكتب اسمك.',
            'full_name.min' => 'الاسم قصير جداً.',
            'email.required' => 'اكتب بريدك الإلكتروني.',
            'email.email' => 'البريد الإلكتروني غير صحيح.',
            'email.unique' => 'هذا البريد مسجّل لدينا. سجّل دخولك، أو استخدم «نسيت كلمة المرور».',
            'phone.required' => 'اكتب رقم الجوال.',
            'phone.digits_between' => 'رقم الجوال غير صحيح.',
            'phone_country.exists' => 'الدولة غير مدعومة.',
            'password.required' => 'اكتب كلمة المرور.',
            'password.confirmed' => 'كلمتا المرور غير متطابقتين.',
            'password.min' => 'كلمة المرور 8 أحرف على الأقل.',
            'password.letters' => 'كلمة المرور يجب أن تحتوي على حرف واحد على الأقل.',
            'password.numbers' => 'كلمة المرور يجب أن تحتوي على رقم واحد على الأقل.',
            'terms.accepted' => 'يجب الموافقة على الشروط.',
        ]);
        $this->checkPhone($data['phone_country'], $data['phone']);
        if (Customer::where('phone_country', $data['phone_country'])->where('phone', $data['phone'])->exists()) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال مسجّل في حساب آخر.']);
        }
        // حساب محذوف محظور بنفس الجوال أو البريد (الحسابات المحذوفة في لوحة التحكم)
        if ($blocked = \App\Services\DeletedAccounts::blockedFor($data['phone_country'], $data['phone'], $data['email'])) {
            Activity::log('register_blocked', '***'.substr($data['phone'], -3), null, null, ['deleted_id' => $blocked->id]);

            return $this->fail('لا يمكن فتح حساب بهذه البيانات. تواصل مع المتجر.', 403);
        }
        $matches = \App\Services\DeletedAccounts::matches($data['phone_country'], $data['phone'], $data['email'], [$request->ip()]);
        $flag = $matches ? ['matches_deleted' => array_column($matches, 'id')] : [];

        $customer = Customer::create([
            'full_name' => $data['full_name'], 'email' => $data['email'],
            'phone_country' => $data['phone_country'], 'phone' => $data['phone'],
            'password' => $data['password'], 'status' => 'active',
        ]);
        // من أين سجّل (الموقع / تطبيق أندرويد / آيفون) + IP والمتصفح والدولة — «معلومات العميل» في لوحة التحكم
        if ($signup = \App\Services\CustomerInfo::capture($request)) {
            $customer->forceFill($signup)->save();
        }
        $this->confirmPhone($request, $customer);   // فتح الحساب بعد رمز واتساب صحيح لنفس الرقم
        \App\Services\CustomerInfo::logEvent($request, $customer->id, 'register');   // سجل الدخول في «معلومات العميل»

        if (! $needVerify) {
            $customer->forceFill(['email_verified_at' => now()])->save();
            // التطبيق يبقى داخلاً مثل تسجيل الدخول (بدونها يصير ضيفاً بعد ساعات ولا تصله إشعاراته)
            $this->loginNow($request, $customer, CustomerDevices::fromApp($request));
            Activity::log('register', $flag ? 'مطابق لحساب محذوف' : null, null, null, $flag, $customer->id);

            return response()->json(['status' => 'ok', 'customer' => $customer->toPublic(), 'message' => 'تم إنشاء حسابك. أهلاً بك!'], 201);
        }

        if ($err = $this->sendVerification($customer)) {
            $customer->delete();   // لا نترك حساباً لا يمكن تفعيله

            return $this->fail('تعذّر إرسال رسالة التفعيل إلى بريدك. تأكد من البريد أو حاول لاحقاً.', 503);
        }
        RateLimiter::hit('cust-verify:'.$customer->email, 60);
        Activity::log('register', 'بانتظار تفعيل البريد'.($flag ? ' · مطابق لحساب محذوف' : ''), null, null, $flag, $customer->id);

        return response()->json(['status' => 'verify', 'email' => $customer->email, 'message' => 'أرسلنا رابط التفعيل إلى بريدك.'], 201);
    }

    /** POST /api/account/login */
    public function login(Request $request): JsonResponse
    {
        $acc = $this->settings->get('customer_accounts');
        if (empty($acc['login_enabled'])) {
            return $this->fail('تسجيل الدخول متوقف حالياً.', 403);
        }
        $data = $request->validate([
            'email' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'phone_country' => ['nullable', 'string', 'size:2'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['nullable', 'boolean'],
        ], ['password.required' => 'اكتب كلمة المرور.']);
        $email = Str::lower(trim((string) ($data['email'] ?? '')));
        $phone = ltrim(preg_replace('/\D/', '', (string) ($data['phone'] ?? '')), '0');
        if ($email === '' && $phone === '') {
            throw ValidationException::withMessages(['email' => 'اكتب بريدك الإلكتروني أو رقم جوالك.']);
        }
        $key = 'cust-login:'.sha1(($email ?: $phone).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $min = (int) ceil(RateLimiter::availableIn($key) / 60);
            Activity::log('login_failed', $email !== '' ? Activity::maskEmail($email) : '***'.substr($phone, -3), null, null, ['reason' => 'locked']);

            return $this->fail("محاولات كثيرة. حاول مرة أخرى بعد {$min} دقيقة.", 429);
        }
        $customer = $email !== ''
            ? Customer::where('email', $email)->first()
            : Customer::where('phone_country', strtoupper($data['phone_country'] ?? 'KW'))->where('phone', $phone)->first();
        // حد ثانٍ للحساب نفسه من كل الأجهزة والشبكات (بالبريد أو الجوال). الحساب غير الموجود له نفس الرد
        $accKey = $customer ? self::loginKey($customer) : 'cust-login-acc:'.sha1($email ?: $phone);
        if (RateLimiter::tooManyAttempts($accKey, self::LOGIN_HOURLY)) {
            $min = max(1, (int) ceil(RateLimiter::availableIn($accKey) / 60));
            Activity::log('login_failed', $email !== '' ? Activity::maskEmail($email) : '***'.substr($phone, -3), null, null, ['reason' => 'locked'], $customer?->id);

            return $this->fail("محاولات كثيرة على هذا الحساب. حاول بعد {$min} دقيقة، أو استخدم «نسيت كلمة المرور».", 429);
        }

        if (! $customer || ! Hash::check($data['password'], $customer->password)) {
            RateLimiter::hit($key, 15 * 60);
            RateLimiter::hit($accKey, 3600);
            Activity::log('login_failed', $email !== '' ? Activity::maskEmail($email) : '***'.substr($phone, -3), null, null,
                ['reason' => $customer ? 'wrong_password' : 'no_account'], $customer?->id);

            return $this->fail($email !== '' ? 'البريد الإلكتروني أو كلمة المرور غير صحيحة.' : 'رقم الجوال أو كلمة المرور غير صحيحة.', 422);
        }
        if ($customer->status === 'blocked') {
            Activity::log('login_failed', 'حساب موقوف', null, null, ['reason' => 'account_blocked'], $customer->id);

            return $this->fail('هذا الحساب موقوف. تواصل مع المتجر.', 403);
        }
        if (! $customer->isVerified()) {
            return response()->json(['error' => [
                'message' => 'حسابك غير مفعّل بعد. افتح رسالة التفعيل التي أرسلناها إلى بريدك.',
                'code' => 'unverified', 'email' => $customer->email,
            ]], 403);
        }
        RateLimiter::clear($key);
        $this->confirmPhone($request, $customer);
        $this->loginNow($request, $customer, (bool) ($data['remember'] ?? false));
        Activity::log('login', null, null, null, [], $customer->id);
        \App\Services\CustomerInfo::logEvent($request, $customer->id, 'login', 'password');

        return response()->json(['customer' => $customer->toPublic(), 'message' => 'أهلاً بعودتك!']);
    }

    /** POST /api/account/logout */
    public function logout(Request $request): JsonResponse
    {
        if ($id = $this->guard()->id()) {
            Activity::log('logout', null, null, null, [], (int) $id);
            CustomerDevices::remove($request, (int) $id);
        }
        // هذا الجهاز فقط: logout() العادي يلغي «تذكّرني» لكل أجهزة العميل، فتصير بعد ساعات ضيفاً ولا تصلها إشعاراته
        $this->guard()->logoutCurrentDevice();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'تم تسجيل الخروج.']);
    }

    /** GET /api/account/me */
    public function me(Request $request): JsonResponse
    {
        $c = $this->guard()->user();
        if ($c) {
            CustomerDevices::seen($request, (int) $c->id);
        }

        // signed_out: خرج تلقائياً لأن الحساب داخل من جوالات أكثر من الحد (التطبيق يعرض السبب مرة واحدة)
        return response()->json(['customer' => $c?->toPublic()] + (! $c && CustomerDevices::guest($request) ? ['signed_out' => true] : []));
    }

    /** POST /api/account/resend — إعادة إرسال رابط التفعيل (رد موحّد لا يكشف وجود البريد) */
    public function resend(Request $request): JsonResponse
    {
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:150']], ['email.*' => 'البريد الإلكتروني غير صحيح.'])['email']));
        $key = 'cust-verify:'.$email;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return $this->fail('انتظر '.RateLimiter::availableIn($key).' ثانية قبل إعادة الإرسال.', 429);
        }
        if ($full = CodeQuota::email($email)) {
            return $this->fail($full, 429);
        }
        RateLimiter::hit($key, 60);
        $c = Customer::where('email', $email)->first();
        Activity::log('password_reset_request', Activity::maskEmail($email), null, null, [], $c?->id);
        if ($c && ! $c->isVerified()) {
            $this->sendVerification($c);
        }

        return response()->json(['message' => 'إذا كان البريد مسجّلاً وغير مفعّل، ستصلك رسالة تفعيل جديدة خلال دقائق.']);
    }

    /** POST /api/account/forgot */
    public function forgot(Request $request): JsonResponse
    {
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:150']], ['email.*' => 'اكتب بريداً إلكترونياً صحيحاً.'])['email']));
        $key = 'cust-forgot:'.$email;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return $this->fail('انتظر '.RateLimiter::availableIn($key).' ثانية قبل طلب رابط جديد.', 429);
        }
        if ($full = CodeQuota::email($email)) {
            return $this->fail($full, 429);
        }
        RateLimiter::hit($key, 60);
        $c = Customer::where('email', $email)->first();
        if ($c && $c->status === 'active') {
            $this->sendResetLink($c);
        }

        return response()->json(['message' => 'إذا كان البريد مسجّلاً لدينا، ستصلك رسالة فيها رابط لاختيار كلمة مرور جديدة.']);
    }

    public function sendResetLink(Customer $c): void
    {
        $store = $this->store();
        $url = SiteUrl::signed('customer.reset', now()->addMinutes(60), ['id' => $c->id, 'h' => $this->passHash($c)]);
        $this->mailer->send($c->email, new StoreEmail(
            subjectLine: "استعادة كلمة المرور | {$store['name']}",
            heading: 'استعادة كلمة المرور',
            lines: ["مرحباً {$this->firstName($c)}،", 'طلبت تغيير كلمة المرور لحسابك. اضغط الزر لاختيار كلمة مرور جديدة.'],
            buttonText: 'اختيار كلمة مرور جديدة',
            buttonUrl: $url,
            after: ['الرابط صالح لمدة ساعة واحدة ويعمل مرة واحدة فقط.', 'إذا لم تطلب ذلك، تجاهل هذه الرسالة وستبقى كلمة مرورك كما هي.'],
            storeName: $store['name'], storeUrl: $store['url'], preheader: 'رابط اختيار كلمة مرور جديدة لحسابك', app: true,
        ));
    }

    /**
     * POST /api/account/forgot-phone {phone, phone_country}
     * استعادة كلمة المرور برقم الجوال: نرسل رمزاً من 6 أرقام على واتساب (صالح 10 دقائق)
     */
    public function forgotPhone(Request $request): JsonResponse
    {
        $wa = app(WhatsApp::class);
        if (! $wa->otpReady()) {
            return $this->fail('الاستعادة عن طريق واتساب غير متاحة حالياً. استخدم البريد الإلكتروني.', 403);
        }
        [$country, $phone] = $this->phoneInput($request);
        $key = 'cust-forgot-wa:'.$country.$phone;
        $ipKey = 'cust-forgot-wa-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return $this->fail('انتظر '.RateLimiter::availableIn($key).' ثانية قبل طلب رمز جديد.', 429);
        }
        if (RateLimiter::tooManyAttempts($ipKey, 5)) {
            return $this->fail('طلبات كثيرة. حاول بعد '.ceil(RateLimiter::availableIn($ipKey) / 60).' دقيقة.', 429);
        }
        if ($full = CodeQuota::whatsapp($phone)) {
            return $this->fail($full, 429);
        }
        RateLimiter::hit($key, 60);
        RateLimiter::hit($ipKey, 30 * 60);

        $c = Customer::where('phone_country', $country)->where('phone', $phone)->first();
        if ($c && $c->status === 'active' && ! $c->phone_verified_at) {
            // الرقم لم يتأكد أنه لصاحب الحساب: الرابط يذهب لبريد الحساب بدل الرمز (والرد نفسه)
            if (! CodeQuota::email($c->email)) {
                $this->sendResetLink($c);
            }
            Activity::log('password_reset_request', 'عن طريق الجوال (رابط على البريد)', null, null, ['via' => 'email'], $c->id);
        } elseif ($c && $c->status === 'active') {
            $code = (string) random_int(100000, 999999);
            Cache::put($this->otpKey($country, $phone), ['id' => $c->id, 'hash' => Hash::make($code), 'tries' => 0, 'exp' => now()->addMinutes(10)->timestamp], now()->addMinutes(10));
            $dial = (string) DB::table('countries')->where('code', $country)->value('dial_code');
            $store = $this->store()['name'];
            $err = $wa->send('+'.$dial.$phone, 'otp', ['code' => $code, 'store' => $store, 'name' => $this->firstName($c)], [$code]);
            if ($err) {
                Log::warning('[reset_whatsapp] تعذّر إرسال رمز الاستعادة للعميل '.$c->id.': '.$err);
            } else {
                CodeQuota::whatsappSent();
            }
            Activity::log('password_reset_request', 'عن طريق واتساب', null, null, ['via' => 'whatsapp'], $c->id);
        }

        return response()->json(['message' => $this->mailer->configured()
            ? 'إذا كان الرقم مسجّلاً لدينا، سيصلك خلال لحظات رمز من 6 أرقام على واتساب، أو رابط على بريدك المسجّل.'
            : 'إذا كان الرقم مسجّلاً ومؤكداً لدينا، سيصلك خلال لحظات رمز من 6 أرقام على واتساب. إذا لم يصلك تواصل مع المتجر.']);
    }

    /**
     * POST /api/account/forgot-phone/verify {phone, phone_country, code}
     * رمز صحيح ← نفتح نموذج كلمة المرور الجديدة (نفس خطوة رابط البريد)
     */
    public function verifyPhoneCode(Request $request): JsonResponse
    {
        [$country, $phone] = $this->phoneInput($request);
        $code = preg_replace('/\D/', '', \App\Support\Input::str($request->input('code')));
        if (strlen($code) !== 6) {
            throw ValidationException::withMessages(['code' => 'اكتب الرمز المكوّن من 6 أرقام.']);
        }
        [$st, $r, $left] = \App\Services\CachedCode::check($this->otpKey($country, $phone), $code);   // بقفل: 5 محاولات فعلاً حتى مع الطلبات المتزامنة
        if ($st === 'missing') {
            return $this->fail('انتهت صلاحية الرمز أو لم يُطلب. اطلب رمزاً جديداً.', 410);
        }
        if ($st === 'busy') {
            return $this->fail('حاول مرة أخرى بعد لحظات.', 429);
        }
        if ($st === 'locked') {
            Activity::log('login_failed', 'رمز واتساب خاطئ 5 مرات', null, null, ['reason' => 'otp_locked'], $r['id']);

            return $this->fail('أخطأت في الرمز 5 مرات. اطلب رمزاً جديداً.', 429);
        }
        if ($st === 'wrong') {
            throw ValidationException::withMessages(['code' => 'الرمز غير صحيح. تبقّى '.$left.' محاولات.']);
        }
        $c = Customer::find($r['id']);
        if (! $c || $c->status !== 'active') {
            return $this->fail('تعذّر استعادة هذا الحساب. تواصل مع المتجر.', 403);
        }
        $request->session()->put('customer_reset', ['id' => $c->id, 'until' => now()->addMinutes(20)->timestamp, 'via' => 'whatsapp']);

        return response()->json(['ok' => true]);
    }

    /**
     * POST /api/account/login-whatsapp {phone, phone_country} — الدخول برمز على واتساب (التطبيق)
     * الرمز يُرسل لأي رقم صحيح (حتى لو غير مسجّل) ولا يكشف الرد وجود الحساب؛ بعد التحقق: دخول، أو فتح حساب بالرقم
     */
    public function loginWhatsApp(Request $request): JsonResponse
    {
        $wa = app(WhatsApp::class);
        if (! $wa->loginReady()) {
            return $this->fail('الدخول عن طريق واتساب غير متاح حالياً. سجّل دخولك بكلمة المرور.', 403);
        }
        [$country, $phone] = $this->phoneInput($request);
        $this->checkPhone($country, $phone);
        $key = 'cust-login-wa:'.$country.$phone;
        $ipKey = 'cust-login-wa-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return $this->fail('انتظر '.RateLimiter::availableIn($key).' ثانية قبل طلب رمز جديد.', 429);
        }
        if (RateLimiter::tooManyAttempts($ipKey, 5)) {
            return $this->fail('طلبات كثيرة. حاول بعد '.ceil(RateLimiter::availableIn($ipKey) / 60).' دقيقة.', 429);
        }
        if ($full = CodeQuota::whatsapp($phone)) {
            return $this->fail($full, 429);
        }
        RateLimiter::hit($key, 60);
        RateLimiter::hit($ipKey, 30 * 60);

        $c = Customer::where('phone_country', $country)->where('phone', $phone)->first();
        $code = (string) random_int(100000, 999999);
        Cache::put($this->loginOtpKey($country, $phone), ['id' => $c?->id, 'hash' => Hash::make($code), 'tries' => 0, 'exp' => now()->addMinutes(10)->timestamp], now()->addMinutes(10));
        $dial = (string) DB::table('countries')->where('code', $country)->value('dial_code');
        $event = ($wa->cfg()['provider'] ?? '') === 'meta' ? 'otp' : 'login';   // Meta: قالب الرمز المعتمد نفسه
        $err = $wa->send('+'.$dial.$phone, $event, ['code' => $code, 'store' => $this->store()['name'], 'name' => $c ? $this->firstName($c) : ''], [$code]);
        if ($err) {
            Log::warning('[login_whatsapp] تعذّر إرسال رمز الدخول: '.$err);
            CodeQuota::whatsappFailed($phone);

            return $this->fail('تعذّر إرسال الرمز على واتساب. تأكد أن الرقم عليه واتساب، أو سجّل دخولك بكلمة المرور.', 502);
        }
        CodeQuota::whatsappSent();

        return response()->json(['message' => 'أرسلنا رمزاً من 6 أرقام على واتساب إلى رقمك.', 'expires_in' => 600]);
    }

    /** POST /api/account/login-whatsapp/verify {phone, phone_country, code, remember?} */
    public function loginWhatsAppVerify(Request $request): JsonResponse
    {
        if (! app(WhatsApp::class)->loginReady()) {
            return $this->fail('الدخول عن طريق واتساب غير متاح حالياً. سجّل دخولك بكلمة المرور.', 403);
        }
        [$country, $phone] = $this->phoneInput($request);
        $code = preg_replace('/\D/', '', \App\Support\Input::str($request->input('code')));
        if (strlen($code) !== 6) {
            throw ValidationException::withMessages(['code' => 'اكتب الرمز المكوّن من 6 أرقام.']);
        }
        [$st, $r, $left] = \App\Services\CachedCode::check($this->loginOtpKey($country, $phone), $code);
        if ($st === 'missing') {
            return $this->fail('انتهت صلاحية الرمز أو لم يُطلب. اطلب رمزاً جديداً.', 410);
        }
        if ($st === 'busy') {
            return $this->fail('حاول مرة أخرى بعد لحظات.', 429);
        }
        if ($st === 'locked') {
            Activity::log('login_failed', '***'.substr($phone, -3), null, null, ['reason' => 'otp_locked', 'via' => 'whatsapp'], $r['id'] ?? null);

            return $this->fail('أخطأت في الرمز 5 مرات. اطلب رمزاً جديداً.', 429);
        }
        if ($st === 'wrong') {
            throw ValidationException::withMessages(['code' => 'الرمز غير صحيح. تبقّى '.$left.' محاولات.']);
        }
        $c = ! empty($r['id']) ? Customer::find($r['id']) : null;
        // الرمز الصحيح يثبت أن الرقم مع صاحب هذا الجهاز: يُحفظ في جلسته لفتح الحساب أو لأول دخول بكلمة المرور
        $request->session()->put(self::PHONE_OK, ['phone' => $country.'|'.$phone, 'until' => now()->addMinutes(30)->timestamp]);
        if (! $c) {
            // رقم غير مسجّل: الرقم تأكد أنه للعميل ← صفحة فتح حساب بالرقم معبّأ
            if (\App\Services\DeletedAccounts::blockedFor($country, $phone, null)) {
                return $this->fail('لا يمكن فتح حساب بهذا الرقم. تواصل مع المتجر.', 403);
            }
            $acc = $this->settings->get('customer_accounts');

            return response()->json(['register' => true, 'register_enabled' => ! empty($acc['register_enabled']), 'phone' => $phone, 'phone_country' => $country,
                'message' => empty($acc['register_enabled']) ? 'لا يوجد حساب بهذا الرقم، وفتح الحسابات متوقف حالياً.' : 'لا يوجد حساب بهذا الرقم. افتح حسابك الآن.']);
        }
        if ($c->status === 'blocked') {
            Activity::log('login_failed', 'حساب موقوف', null, null, ['reason' => 'account_blocked', 'via' => 'whatsapp'], $c->id);

            return $this->fail('هذا الحساب موقوف. تواصل مع المتجر.', 403);
        }
        if (! $c->isVerified()) {
            return response()->json(['error' => [
                'message' => 'حسابك غير مفعّل بعد. افتح رسالة التفعيل التي أرسلناها إلى بريدك.',
                'code' => 'unverified', 'email' => $c->email,
            ]], 403);
        }
        if (! $c->phone_verified_at) {
            // الجوال كُتب في الحساب ولم يتأكد أنه لصاحبه: نطلب كلمة المرور مرة واحدة، وبعدها الدخول بواتساب عادي
            return response()->json(['error' => [
                'message' => 'رقمك صحيح ✓ ولحماية حسابك سجّل دخولك الآن بكلمة المرور مرة واحدة فقط، وبعدها يعمل الدخول بواتساب. إذا نسيتها استخدم «نسيت كلمة المرور»، وإذا لم يكن الحساب لك تواصل مع المتجر.',
                'code' => 'password_once',
            ]], 403);
        }
        $request->session()->forget(self::PHONE_OK);
        $this->loginNow($request, $c, (bool) $request->boolean('remember'));
        Activity::log('login', 'عن طريق واتساب', null, null, ['via' => 'whatsapp'], $c->id);
        \App\Services\CustomerInfo::logEvent($request, $c->id, 'login', 'whatsapp');

        return response()->json(['customer' => $c->toPublic(), 'message' => 'أهلاً بعودتك!']);
    }

    private function loginOtpKey(string $country, string $phone): string
    {
        return 'cust-login-otp:'.sha1($country.'|'.$phone);
    }

    private function phoneInput(Request $request): array
    {
        $d = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'phone_country' => ['required', 'string', 'size:2'],
        ], ['phone.required' => 'اكتب رقم الجوال.', 'phone_country.*' => 'اختر الدولة.']);
        $phone = ltrim(preg_replace('/\D/', '', $d['phone']), '0');
        if (strlen($phone) < 7 || strlen($phone) > 12) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال غير صحيح.']);
        }

        return [strtoupper($d['phone_country']), $phone];
    }

    private function otpKey(string $country, string $phone): string
    {
        return 'cust-reset-otp:'.sha1($country.'|'.$phone);
    }

    /** GET /account/verify/{id} — رابط التفعيل في البريد */
    public function verify(Request $request, int $id): RedirectResponse
    {
        $c = Customer::find($id);
        if (! $c || ! hash_equals(sha1($c->email), \App\Support\Input::str($request->query('h')))) {
            return redirect('/account?verify=invalid');
        }
        if (! $request->hasValidSignature()) {
            return redirect('/account?verify=expired&email='.rawurlencode($c->email));
        }
        if ($c->isVerified()) {
            return redirect('/account?verified=1');
        }
        $c->forceFill(['email_verified_at' => now()])->save();
        $this->sendWelcome($c);
        // لا دخول تلقائي (طلب المالك): رسالة «تم تفعيل حسابك بنجاح» والعميل يسجّل دخوله بنفسه
        Activity::log('email_verified', null, null, null, [], $c->id);

        return redirect('/account?verified=1');
    }

    /** GET /account/reset/{id} — رابط الاستعادة في البريد: نتحقق منه ثم نفتح نموذج كلمة المرور الجديدة */
    public function resetLink(Request $request, int $id): RedirectResponse
    {
        $c = Customer::find($id);
        if (! $c || ! $request->hasValidSignature() || ! hash_equals($this->passHash($c), \App\Support\Input::str($request->query('h')))) {
            return redirect('/account?reset=invalid');
        }
        $request->session()->put('customer_reset', ['id' => $c->id, 'until' => now()->addMinutes(20)->timestamp]);

        return redirect('/account?reset=1');
    }

    /** POST /api/account/reset */
    public function reset(Request $request): JsonResponse
    {
        $r = $request->session()->get('customer_reset');
        if (! $r || $r['until'] < now()->timestamp || ! ($c = Customer::find($r['id']))) {
            return $this->fail('انتهت صلاحية الرابط. اطلب رابطاً جديداً من «نسيت كلمة المرور».', 410);
        }
        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()]], [
            'password.required' => 'اكتب كلمة المرور الجديدة.',
            'password.confirmed' => 'كلمتا المرور غير متطابقتين.',
            'password.min' => 'كلمة المرور 8 أحرف على الأقل.',
            'password.letters' => 'كلمة المرور يجب أن تحتوي على حرف واحد على الأقل.',
            'password.numbers' => 'كلمة المرور يجب أن تحتوي على رقم واحد على الأقل.',
        ]);
        $c->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        if (! $c->isVerified() && ($r['via'] ?? 'email') === 'email') {
            $c->forceFill(['email_verified_at' => now()])->save();   // فتح رابط البريد يثبت ملكيته (رمز واتساب لا يثبت البريد)
        }
        $request->session()->forget('customer_reset');
        RateLimiter::clear(self::loginKey($c));   // من أخطأ كثيراً قبل الاستعادة يدخل بالجديدة مباشرة
        // لا نسجّل دخوله تلقائياً: يدخل بنفسه بكلمة المرور الجديدة
        Activity::log('password_reset', ($r['via'] ?? 'email') === 'whatsapp' ? 'عن طريق واتساب' : 'عن طريق البريد', null, null, [], $c->id);

        return response()->json(['message' => 'تم تغيير كلمة المرور بنجاح. سجّل دخولك بكلمة المرور الجديدة.', 'email' => $c->email]);
    }

    // ===== أدوات =====

    public function sendVerification(Customer $c): ?string
    {
        $store = $this->store();
        $url = SiteUrl::signed('customer.verify', now()->addHours(48), ['id' => $c->id, 'h' => sha1($c->email)]);

        return $this->mailer->send($c->email, new StoreEmail(
            subjectLine: "فعّل حسابك في {$store['name']}",
            heading: "أهلاً {$this->firstName($c)}، خطوة أخيرة!",
            lines: ["شكراً لإنشاء حسابك في {$store['name']}.", 'اضغط الزر لتأكيد بريدك الإلكتروني وتفعيل حسابك، وبعدها تستطيع تسجيل الدخول ومتابعة طلباتك وحفظ عناوينك.'],
            buttonText: 'تفعيل حسابي',
            buttonUrl: $url,
            after: ['رابط التفعيل صالح لمدة 48 ساعة.', 'إذا لم تنشئ حساباً لدينا، تجاهل هذه الرسالة ولن يُفعّل أي حساب.'],
            storeName: $store['name'], storeUrl: $store['url'], preheader: 'اضغط زر التفعيل لإكمال إنشاء حسابك', app: true,
        ));
    }

    private function sendWelcome(Customer $c): void
    {
        $store = $this->store();
        $this->mailer->send($c->email, new StoreEmail(
            subjectLine: "تم تفعيل حسابك في {$store['name']}",
            heading: 'تم تفعيل حسابك بنجاح 🎉',
            lines: ["مرحباً {$this->firstName($c)}،", 'حسابك جاهز الآن. تستطيع تتبّع طلباتك، وحفظ عناوين الشحن، والطلب بسرعة في كل مرة.'],
            buttonText: 'ابدأ التسوّق',
            buttonUrl: $store['url'],
            storeName: $store['name'], storeUrl: $store['url'], preheader: 'حسابك جاهز، ابدأ التسوّق الآن', app: true,
        ));
    }

    public static function loginKey(Customer $c): string
    {
        return 'cust-login-acc:c'.$c->id;
    }

    /** كلمة المرور صحيحة (أو حساب جديد) ورمز واتساب صحيح لنفس الرقم في نفس الجلسة = الجوال لصاحب الحساب */
    private function confirmPhone(Request $request, Customer $c): void
    {
        $ok = $request->session()->get(self::PHONE_OK);
        if (! is_array($ok) || $ok['until'] < now()->timestamp || $ok['phone'] !== $c->phone_country.'|'.$c->phone) {
            return;
        }
        $request->session()->forget(self::PHONE_OK);
        if (! $c->phone_verified_at) {
            $c->forceFill(['phone_verified_at' => now()])->save();
        }
    }

    private function loginNow(Request $request, Customer $c, bool $remember): void
    {
        $this->guard()->login($c, $remember);
        $request->session()->regenerate();
        \App\Http\Middleware\SessionFresh::refresh($request, 'customer');   // بصمة كلمة المرور من دخول سابق في نفس الجلسة لا تُخرجه
        CustomerDevices::add($request, (int) $c->id);   // التطبيق: 3 جوالات بحد أقصى
        $c->forceFill(['last_login_at' => now()])->save();
    }

    private function checkPhone(string $country, string $phone): void
    {
        $pattern = DB::table('countries')->where('code', $country)->value('phone_pattern');
        if ($pattern && @preg_match('/'.trim($pattern, '/').'/', '') !== false && ! preg_match('/'.trim($pattern, '/').'/', $phone)) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال غير صحيح لهذه الدولة.']);
        }
    }

    private function passHash(Customer $c): string
    {
        return substr(hash_hmac('sha256', $c->password, (string) config('app.key')), 0, 24);
    }

    private function firstName(Customer $c): string
    {
        return explode(' ', trim($c->full_name))[0] ?: $c->full_name;
    }

    private function store(): array
    {
        return ['name' => $this->settings->get('store')['name_ar'] ?? 'متجري', 'url' => SiteUrl::to('/')];
    }

    private function fail(string $msg, int $status): JsonResponse
    {
        return response()->json(['error' => ['message' => $msg]], $status);
    }
}
