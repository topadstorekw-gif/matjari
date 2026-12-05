<?php

namespace App\Http\Controllers;

use App\Mail\StoreEmail;
use App\Models\Customer;
use App\Services\Settings;
use App\Services\StoreMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
            'email' => Str::lower(trim((string) $request->input('email'))),
            'phone' => ltrim(preg_replace('/\D/', '', (string) $request->input('phone')), '0'),
            'phone_country' => strtoupper((string) $request->input('phone_country', 'KW')),
            'full_name' => trim(preg_replace('/\s+/u', ' ', (string) $request->input('full_name'))),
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

        $customer = Customer::create([
            'full_name' => $data['full_name'], 'email' => $data['email'],
            'phone_country' => $data['phone_country'], 'phone' => $data['phone'],
            'password' => $data['password'], 'status' => 'active',
        ]);

        if (! $needVerify) {
            $customer->forceFill(['email_verified_at' => now()])->save();
            $this->loginNow($request, $customer, false);
            \App\Services\Activity::log('register', null, null, null, [], $customer->id);

            return response()->json(['status' => 'ok', 'customer' => $customer->toPublic(), 'message' => 'تم إنشاء حسابك. أهلاً بك!'], 201);
        }

        if ($err = $this->sendVerification($customer)) {
            $customer->delete();   // لا نترك حساباً لا يمكن تفعيله

            return $this->fail('تعذّر إرسال رسالة التفعيل إلى بريدك. تأكد من البريد أو حاول لاحقاً.', 503);
        }
        RateLimiter::hit('cust-verify:'.$customer->email, 60);
        \App\Services\Activity::log('register', 'بانتظار تفعيل البريد', null, null, [], $customer->id);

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
            \App\Services\Activity::log('login_failed', $email !== '' ? \App\Services\Activity::maskEmail($email) : '***'.substr($phone, -3), null, null, ['reason' => 'locked']);

            return $this->fail("محاولات كثيرة. حاول مرة أخرى بعد {$min} دقيقة.", 429);
        }
        $customer = $email !== ''
            ? Customer::where('email', $email)->first()
            : Customer::where('phone_country', strtoupper($data['phone_country'] ?? 'KW'))->where('phone', $phone)->first();

        if (! $customer || ! Hash::check($data['password'], $customer->password)) {
            RateLimiter::hit($key, 15 * 60);
            \App\Services\Activity::log('login_failed', $email !== '' ? \App\Services\Activity::maskEmail($email) : '***'.substr($phone, -3), null, null,
                ['reason' => $customer ? 'wrong_password' : 'no_account'], $customer?->id);

            return $this->fail($email !== '' ? 'البريد الإلكتروني أو كلمة المرور غير صحيحة.' : 'رقم الجوال أو كلمة المرور غير صحيحة.', 422);
        }
        if ($customer->status === 'blocked') {
            \App\Services\Activity::log('login_failed', 'حساب موقوف', null, null, ['reason' => 'account_blocked'], $customer->id);

            return $this->fail('هذا الحساب موقوف. تواصل مع المتجر.', 403);
        }
        if (! $customer->isVerified()) {
            return response()->json(['error' => [
                'message' => 'حسابك غير مفعّل بعد. افتح رسالة التفعيل التي أرسلناها إلى بريدك.',
                'code' => 'unverified', 'email' => $customer->email,
            ]], 403);
        }
        RateLimiter::clear($key);
        $this->loginNow($request, $customer, (bool) ($data['remember'] ?? false));
        \App\Services\Activity::log('login', null, null, null, [], $customer->id);

        return response()->json(['customer' => $customer->toPublic(), 'message' => 'أهلاً بعودتك!']);
    }

    /** POST /api/account/logout */
    public function logout(Request $request): JsonResponse
    {
        if ($id = $this->guard()->id()) {
            \App\Services\Activity::log('logout', null, null, null, [], (int) $id);
        }
        $this->guard()->logout();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'تم تسجيل الخروج.']);
    }

    /** GET /api/account/me */
    public function me(): JsonResponse
    {
        $c = $this->guard()->user();

        return response()->json(['customer' => $c?->toPublic()]);
    }

    /** POST /api/account/resend — إعادة إرسال رابط التفعيل (رد موحّد لا يكشف وجود البريد) */
    public function resend(Request $request): JsonResponse
    {
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:150']], ['email.*' => 'البريد الإلكتروني غير صحيح.'])['email']));
        $key = 'cust-verify:'.$email;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return $this->fail('انتظر '.RateLimiter::availableIn($key).' ثانية قبل إعادة الإرسال.', 429);
        }
        RateLimiter::hit($key, 60);
        $c = Customer::where('email', $email)->first();
        \App\Services\Activity::log('password_reset_request', \App\Services\Activity::maskEmail($email), null, null, [], $c?->id);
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
        RateLimiter::hit($key, 60);
        $c = Customer::where('email', $email)->first();
        if ($c && $c->status === 'active') {
            $store = $this->store();
            $url = URL::temporarySignedRoute('customer.reset', now()->addMinutes(60), ['id' => $c->id, 'h' => $this->passHash($c)]);
            $this->mailer->send($c->email, new StoreEmail(
                subjectLine: "استعادة كلمة المرور | {$store['name']}",
                heading: 'استعادة كلمة المرور',
                lines: ["مرحباً {$this->firstName($c)}،", 'طلبت تغيير كلمة المرور لحسابك. اضغط الزر لاختيار كلمة مرور جديدة.'],
                buttonText: 'اختيار كلمة مرور جديدة',
                buttonUrl: $url,
                after: ['الرابط صالح لمدة ساعة واحدة ويعمل مرة واحدة فقط.', 'إذا لم تطلب ذلك، تجاهل هذه الرسالة وستبقى كلمة مرورك كما هي.'],
                storeName: $store['name'], storeUrl: $store['url'], preheader: 'رابط اختيار كلمة مرور جديدة لحسابك',
            ));
        }

        return response()->json(['message' => 'إذا كان البريد مسجّلاً لدينا، ستصلك رسالة فيها رابط لاختيار كلمة مرور جديدة.']);
    }

    /** GET /account/verify/{id} — رابط التفعيل في البريد */
    public function verify(Request $request, int $id): RedirectResponse
    {
        $c = Customer::find($id);
        if (! $c || ! hash_equals(sha1($c->email), (string) $request->query('h'))) {
            return redirect('/account?verify=invalid');
        }
        if (! $request->hasValidSignature()) {
            return redirect('/account?verify=expired&email='.rawurlencode($c->email));
        }
        if (! $c->isVerified()) {
            $c->forceFill(['email_verified_at' => now()])->save();
            $this->sendWelcome($c);
        }
        if ($c->status === 'active') {
            $this->loginNow($request, $c, false);
        }
        \App\Services\Activity::log('email_verified', null, null, null, [], $c->id);

        return redirect('/account?verified=1');
    }

    /** GET /account/reset/{id} — رابط الاستعادة في البريد: نتحقق منه ثم نفتح نموذج كلمة المرور الجديدة */
    public function resetLink(Request $request, int $id): RedirectResponse
    {
        $c = Customer::find($id);
        if (! $c || ! $request->hasValidSignature() || ! hash_equals($this->passHash($c), (string) $request->query('h'))) {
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
        if (! $c->isVerified()) {
            $c->forceFill(['email_verified_at' => now()])->save();   // فتح رابط البريد يثبت ملكيته
        }
        $request->session()->forget('customer_reset');
        $this->loginNow($request, $c, false);
        \App\Services\Activity::log('password_reset', null, null, null, [], $c->id);

        return response()->json(['customer' => $c->toPublic(), 'message' => 'تم تغيير كلمة المرور، وتم تسجيل دخولك.']);
    }

    // ===== أدوات =====

    public function sendVerification(Customer $c): ?string
    {
        $store = $this->store();
        $url = URL::temporarySignedRoute('customer.verify', now()->addHours(48), ['id' => $c->id, 'h' => sha1($c->email)]);

        return $this->mailer->send($c->email, new StoreEmail(
            subjectLine: "فعّل حسابك في {$store['name']}",
            heading: "أهلاً {$this->firstName($c)}، خطوة أخيرة!",
            lines: ["شكراً لإنشاء حسابك في {$store['name']}.", 'اضغط الزر لتأكيد بريدك الإلكتروني وتفعيل حسابك، وبعدها تستطيع تسجيل الدخول ومتابعة طلباتك وحفظ عناوينك.'],
            buttonText: 'تفعيل حسابي',
            buttonUrl: $url,
            after: ['رابط التفعيل صالح لمدة 48 ساعة.', 'إذا لم تنشئ حساباً لدينا، تجاهل هذه الرسالة ولن يُفعّل أي حساب.'],
            storeName: $store['name'], storeUrl: $store['url'], preheader: 'اضغط زر التفعيل لإكمال إنشاء حسابك',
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
            storeName: $store['name'], storeUrl: $store['url'], preheader: 'حسابك جاهز، ابدأ التسوّق الآن',
        ));
    }

    private function loginNow(Request $request, Customer $c, bool $remember): void
    {
        $this->guard()->login($c, $remember);
        $request->session()->regenerate();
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
        return ['name' => $this->settings->get('store')['name_ar'] ?? 'متجري', 'url' => url('/')];
    }

    private function fail(string $msg, int $status): JsonResponse
    {
        return response()->json(['error' => ['message' => $msg]], $status);
    }
}
