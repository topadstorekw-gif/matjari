<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** إعدادات المتجر في لوحة التحكم */
class SettingsController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** GET /api/admin/settings */
    public function show(): JsonResponse
    {
        return response()->json([
            'store' => $this->settings->get('store'),
            'customer_accounts' => $this->settings->get('customer_accounts'),
            'store_status' => $this->settings->get('store_status'),
            'shipping' => $this->settings->get('shipping'),
            'country_names' => Settings::COUNTRY_NAMES,
            'mail' => $this->mailPublic(),
        ]);
    }

    /** إعدادات البريد بدون كلمة المرور (نرسل فقط هل هي محفوظة) */
    private function mailPublic(): array
    {
        $m = $this->settings->get('mail');
        $m['has_password'] = ! empty($m['password']);
        unset($m['password']);

        return $m;
    }

    /** POST /api/admin/settings/test-mail — رسالة تجريبية للتأكد من إعدادات البريد */
    public function testMail(Request $request, \App\Services\StoreMailer $mailer): JsonResponse
    {
        $to = $request->validate(['to' => ['required', 'email']], ['to.*' => 'اكتب بريداً صحيحاً لإرسال الرسالة التجريبية.'])['to'];
        if (! $mailer->configured()) {
            return response()->json(['error' => ['message' => 'احفظ إعدادات البريد أولاً (الخادم وبريد المرسل).']], 422);
        }
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $err = $mailer->send($to, new \App\Mail\StoreEmail(
            subjectLine: "رسالة تجريبية من {$store}",
            heading: 'إعدادات البريد تعمل ✓',
            lines: ['هذه رسالة تجريبية من لوحة التحكم.', 'إذا وصلتك، فرسائل تفعيل الحسابات واستعادة كلمة المرور ستصل لعملائك أيضاً.'],
            storeName: $store, storeUrl: url('/'),
        ));

        return $err
            ? response()->json(['error' => ['message' => 'تعذّر الإرسال: '.\Illuminate\Support\Str::limit($err, 200)]], 422)
            : response()->json(['message' => "تم إرسال رسالة تجريبية إلى {$to}. تحقق من البريد الوارد والرسائل غير المرغوبة."]);
    }

    /** PUT /api/admin/settings */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store.name_ar' => ['required', 'string', 'max:100'],
            'store.name_en' => ['nullable', 'string', 'max:100'],
            'store.email' => ['nullable', 'email', 'max:150'],
            'store.phone' => ['nullable', 'regex:/^\+?[0-9 ]{6,20}$/'],
            'customer_accounts.login_enabled' => ['required', 'boolean'],
            'customer_accounts.register_enabled' => ['required', 'boolean'],
            'customer_accounts.email_verification' => ['sometimes', 'boolean'],
            // البريد الصادر
            'mail' => ['sometimes', 'array'],
            'mail.host' => ['nullable', 'string', 'max:150', 'regex:/^[A-Za-z0-9.-]+$/'],
            'mail.port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail.encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail.username' => ['nullable', 'string', 'max:150'],
            'mail.password' => ['nullable', 'string', 'max:300'],
            'mail.from_address' => ['nullable', 'email', 'max:150'],
            'mail.from_name' => ['nullable', 'string', 'max:80'],
            // حالة المتجر
            'store_status.site_enabled' => ['sometimes', 'boolean'],
            'store_status.site_message' => ['nullable', 'string', 'max:300'],
            'store_status.purchase_enabled' => ['sometimes', 'boolean'],
            'store_status.purchase_message' => ['nullable', 'string', 'max:300'],
            // الشحن
            'shipping' => ['sometimes', 'array'],
            'shipping.default_weight_kg' => ['required_with:shipping', 'numeric', 'min:0', 'max:100'],
            'shipping.kw.enabled' => ['required_with:shipping', 'boolean'],
            'shipping.kw.express_enabled' => ['required_with:shipping', 'boolean'],
            'shipping.kw.express_price' => ['required_with:shipping', 'numeric', 'min:0', 'max:1000'],
            'shipping.kw.express_eta' => ['nullable', 'string', 'max:60'],
            'shipping.kw.standard_enabled' => ['required_with:shipping', 'boolean'],
            'shipping.kw.standard_price' => ['required_with:shipping', 'numeric', 'min:0', 'max:1000'],
            'shipping.kw.standard_eta' => ['nullable', 'string', 'max:60'],
            'shipping.kw.free_over' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'shipping.countries' => ['required_with:shipping', 'array'],
            'shipping.countries.*.enabled' => ['required', 'boolean'],
            'shipping.countries.*.first_kg' => ['required', 'numeric', 'min:0', 'max:1000'],
            'shipping.countries.*.per_kg' => ['required', 'numeric', 'min:0', 'max:1000'],
            'shipping.countries.*.eta' => ['nullable', 'string', 'max:60'],
            'shipping.countries.*.free_over' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ], [
            'store_status.*.max' => 'الرسالة طويلة جداً (300 حرف كحد أقصى).',
            'mail.host.regex' => 'اسم الخادم غير صحيح، مثل: smtp.gmail.com',
            'mail.port.*' => 'رقم المنفذ غير صحيح (مثل 587 أو 465).',
            'mail.from_address.email' => 'بريد المرسل غير صحيح.',
            'shipping.*.*.numeric' => 'اكتب رقماً صحيحاً.',
            'shipping.*.numeric' => 'اكتب رقماً صحيحاً.',
            'shipping.countries.*.*.required' => 'هذا الحقل مطلوب.',
            'shipping.countries.*.*.numeric' => 'اكتب رقماً صحيحاً.',
            'shipping.countries.*.*.min' => 'لا يمكن أن يكون السعر سالباً.',
            'shipping.kw.*.min' => 'لا يمكن أن يكون السعر سالباً.',
            'store.name_ar.required' => 'اكتب اسم المتجر بالعربي.',
            'store.name_ar.max' => 'اسم المتجر طويل جداً.',
            'store.email.email' => 'البريد الإلكتروني غير صحيح.',
            'store.phone.regex' => 'رقم التواصل غير صحيح. اكتب أرقاماً فقط مع رمز الدولة، مثل +96551234567',
            '*.boolean' => 'قيمة غير صحيحة.',
        ]);

        $before = ['store' => $this->settings->get('store'), 'customer_accounts' => $this->settings->get('customer_accounts')];

        // الشحن: دولة واحدة على الأقل، وفي الكويت طريقة توصيل واحدة على الأقل
        if (isset($data['shipping'])) {
            $sh = $data['shipping'];
            $countries = array_intersect_key($sh['countries'] ?? [], array_flip(array_diff(array_keys(Settings::COUNTRY_NAMES), ['KW'])));
            $anyCountry = ! empty($sh['kw']['enabled']) || collect($countries)->contains(fn ($c) => ! empty($c['enabled']));
            if (! $anyCountry) {
                throw \Illuminate\Validation\ValidationException::withMessages(['shipping' => 'فعّل الشحن لدولة واحدة على الأقل.']);
            }
            if (! empty($sh['kw']['enabled']) && empty($sh['kw']['express_enabled']) && empty($sh['kw']['standard_enabled'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['shipping.kw.standard_enabled' => 'فعّل طريقة توصيل واحدة على الأقل داخل الكويت.']);
            }
            $num = fn ($v) => $v === null || $v === '' ? null : round((float) $v, 3);
            $shipping = $this->settings->set('shipping', [
                'default_weight_kg' => round((float) $sh['default_weight_kg'], 3),
                'kw' => [
                    'enabled' => (bool) $sh['kw']['enabled'],
                    'express_enabled' => (bool) $sh['kw']['express_enabled'], 'express_price' => $num($sh['kw']['express_price']), 'express_eta' => trim((string) ($sh['kw']['express_eta'] ?? '')),
                    'standard_enabled' => (bool) $sh['kw']['standard_enabled'], 'standard_price' => $num($sh['kw']['standard_price']), 'standard_eta' => trim((string) ($sh['kw']['standard_eta'] ?? '')),
                    'free_over' => $num($sh['kw']['free_over'] ?? null),
                ],
                'countries' => array_map(fn ($c) => [
                    'enabled' => (bool) $c['enabled'], 'first_kg' => $num($c['first_kg']), 'per_kg' => $num($c['per_kg']),
                    'eta' => trim((string) ($c['eta'] ?? '')), 'free_over' => $num($c['free_over'] ?? null),
                ], $countries),
            ]);
        }
        if (isset($data['store_status'])) {
            $cur = $this->settings->get('store_status');
            $status = $this->settings->set('store_status', [
                'site_enabled' => (bool) ($data['store_status']['site_enabled'] ?? $cur['site_enabled']),
                'site_message' => trim((string) ($data['store_status']['site_message'] ?? '')) ?: Settings::DEFAULTS['store_status']['site_message'],
                'purchase_enabled' => (bool) ($data['store_status']['purchase_enabled'] ?? $cur['purchase_enabled']),
                'purchase_message' => trim((string) ($data['store_status']['purchase_message'] ?? '')) ?: Settings::DEFAULTS['store_status']['purchase_message'],
            ]);
        }

        $store = $this->settings->set('store', array_map(fn ($v) => $v ?? '', $data['store']));
        $accounts = $this->settings->set('customer_accounts', [
            'login_enabled' => (bool) $data['customer_accounts']['login_enabled'],
            'register_enabled' => (bool) $data['customer_accounts']['register_enabled'],
            'email_verification' => (bool) ($data['customer_accounts']['email_verification'] ?? $this->settings->get('customer_accounts')['email_verification']),
        ]);
        if (isset($data['mail'])) {
            $cur = $this->settings->get('mail');
            $m = $data['mail'];
            $this->settings->set('mail', [
                'host' => trim((string) ($m['host'] ?? '')),
                'port' => (int) ($m['port'] ?? 587) ?: 587,
                'encryption' => $m['encryption'] ?? 'tls',
                'username' => trim((string) ($m['username'] ?? '')),
                // كلمة المرور: فارغة = بدون تغيير
                'password' => ($m['password'] ?? '') !== '' ? \Illuminate\Support\Facades\Crypt::encryptString($m['password']) : $cur['password'],
                'from_address' => trim((string) ($m['from_address'] ?? '')),
                'from_name' => trim((string) ($m['from_name'] ?? '')),
            ]);
        }

        // سجل العمليات: من غيّر الإعدادات ومتى
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id,
            'action' => 'settings.update',
            'entity' => 'settings',
            'details' => json_encode(['before' => $before, 'after' => ['store' => $store, 'customer_accounts' => $accounts]], JSON_UNESCAPED_UNICODE),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->json([
            'store' => $store, 'customer_accounts' => $accounts,
            'store_status' => $status ?? $this->settings->get('store_status'),
            'shipping' => $shipping ?? $this->settings->get('shipping'),
            'country_names' => Settings::COUNTRY_NAMES,
            'mail' => $this->mailPublic(),
            'message' => 'تم حفظ الإعدادات.',
        ]);
    }
}
