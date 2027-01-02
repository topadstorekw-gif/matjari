<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\StoreEmail;
use App\Services\Catalog;
use App\Services\OwnerConfirm;
use App\Services\Settings;
use App\Services\Site;
use App\Services\StoreMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'features' => $this->settings->get('features') + ['waiting_alerts' => \App\Support\Has::table('stock_alerts') ? DB::table('stock_alerts')->count() : 0],
            'shipping' => $this->settings->get('shipping'),
            'delivery_hours' => $this->settings->get('delivery_hours'),
            'pickup' => $this->settings->get('pickup'),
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

    /** هل تغيّر ربط البريد (الخادم أو الحساب أو كلمة المرور أو بريد المرسل)؟ اسم المرسل وحده لا يُحسب */
    private function mailChanged(array $m): bool
    {
        $cur = $this->settings->get('mail');
        $norm = fn (array $x) => [
            trim((string) ($x['host'] ?? '')), (int) ($x['port'] ?? 587) ?: 587, (string) ($x['encryption'] ?? 'tls'),
            trim((string) ($x['username'] ?? '')), trim((string) ($x['from_address'] ?? '')),
        ];

        return ($m['password'] ?? '') !== '' || $norm($m) !== $norm($cur);
    }

    /** POST /api/admin/settings/test-mail — رسالة تجريبية للتأكد من إعدادات البريد */
    public function testMail(Request $request, StoreMailer $mailer): JsonResponse
    {
        $to = $request->validate(['to' => ['required', 'email']], ['to.*' => 'اكتب بريداً صحيحاً لإرسال الرسالة التجريبية.'])['to'];
        if (! $mailer->configured()) {
            return response()->json(['error' => ['message' => 'احفظ إعدادات البريد أولاً (الخادم وبريد المرسل).']], 422);
        }
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $err = $mailer->send($to, new StoreEmail(
            subjectLine: "رسالة تجريبية من {$store}",
            heading: 'إعدادات البريد تعمل ✓',
            lines: ['هذه رسالة تجريبية من لوحة التحكم.', 'إذا وصلتك، فرسائل تفعيل الحسابات واستعادة كلمة المرور ستصل لعملائك أيضاً.'],
            storeName: $store, storeUrl: url('/'),
        ));

        return $err
            ? response()->json(['error' => ['message' => 'تعذّر الإرسال: '.Str::limit($err, 200)]], 422)
            : response()->json(['message' => "تم إرسال رسالة تجريبية إلى {$to}. تحقق من البريد الوارد والرسائل غير المرغوبة."]);
    }

    /** POST /api/admin/settings/logo — رفع شعار المتجر (يُحفظ PNG مربع 512 و 192 بكسل) */
    public function logo(Request $request): JsonResponse
    {
        $request->validate(['file' => ['bail', 'required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=64,min_height=64,max_width=6000,max_height=6000']], [
            'file.required' => 'اختر صورة الشعار.',
            'file.mimes' => 'الشعار يجب أن يكون JPG أو PNG أو WebP.',
            'file.max' => 'حجم الصورة كبير جداً (الحد 5 ميجا).',
            'file.dimensions' => 'أبعاد الشعار غير مناسبة (أقل شيء 64 بكسل).',
        ]);
        $src = @imagecreatefromstring((string) file_get_contents($request->file('file')->getRealPath()));
        if (! $src) {
            throw ValidationException::withMessages(['file' => 'تعذّرت قراءة الصورة.']);
        }
        $dir = public_path('uploads/store');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = 'logo-'.Str::lower(Str::random(10));
        $w = imagesx($src);
        $h = imagesy($src);
        foreach ([512 => "{$name}.png", 192 => "{$name}-192.png"] as $size => $file) {
            // مربع بخلفية شفافة والشعار في الوسط بدون قص
            $dst = imagecreatetruecolor($size, $size);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
            imagealphablending($dst, true);
            $scale = min($size / $w, $size / $h);
            $nw = (int) round($w * $scale);
            $nh = (int) round($h * $scale);
            imagecopyresampled($dst, $src, (int) (($size - $nw) / 2), (int) (($size - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
            imagepng($dst, "{$dir}/{$file}", 8);
            imagedestroy($dst);
        }
        imagedestroy($src);
        $old = $this->settings->get('store');
        foreach (['logo', 'logo_small'] as $k) {
            if (! empty($old[$k]) && str_starts_with($old[$k], 'uploads/store/') && is_file(public_path($old[$k]))) {
                @unlink(public_path($old[$k]));
            }
        }
        $store = $this->settings->set('store', ['logo' => "uploads/store/{$name}.png", 'logo_small' => "uploads/store/{$name}-192.png"]);

        Site::flush();

        return response()->json(['store' => $store, 'message' => 'تم حفظ الشعار. سيظهر في رسائل البريد والفواتير.']);
    }

    /** DELETE /api/admin/settings/logo — الرجوع للشعار الافتراضي */
    public function resetLogo(): JsonResponse
    {
        $old = $this->settings->get('store');
        foreach (['logo', 'logo_small'] as $k) {
            if (! empty($old[$k]) && str_starts_with($old[$k], 'uploads/store/') && is_file(public_path($old[$k]))) {
                @unlink(public_path($old[$k]));
            }
        }
        $store = $this->settings->set('store', ['logo' => Settings::DEFAULTS['store']['logo'], 'logo_small' => Settings::DEFAULTS['store']['logo_small']]);

        Site::flush();

        return response()->json(['store' => $store, 'message' => 'تم الرجوع للشعار الافتراضي.']);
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
            'customer_accounts.reset_whatsapp' => ['sometimes', 'boolean'],
            'customer_accounts.login_whatsapp' => ['sometimes', 'boolean'],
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
            'features.back_in_stock' => ['sometimes', 'boolean'],
            'features.reviews' => ['sometimes', 'boolean'],
            'features.low_stock' => ['sometimes', 'boolean'],
            'features.low_stock_max' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'features.questions' => ['sometimes', 'boolean'],
            'shipping.kw.min_order' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'shipping.countries.*.min_order' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'pickup' => ['sometimes', 'array'],
            'pickup.enabled' => ['required_with:pickup', 'boolean'],
            'pickup.title' => ['nullable', 'string', 'max:60'],
            'pickup.address' => ['required_if:pickup.enabled,true', 'nullable', 'string', 'max:200'],
            'pickup.hours' => ['nullable', 'string', 'max:100'],
            'pickup.map_url' => ['nullable', 'url:https,http', 'max:500'],
            'pickup.note' => ['nullable', 'string', 'max:300'],
            'pickup.countries' => ['nullable', 'array'],
            'pickup.countries.*' => ['string', Rule::in(array_keys(Settings::COUNTRY_NAMES))],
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
            'shipping.kw.courier_cost' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'shipping.countries' => ['required_with:shipping', 'array'],
            'shipping.countries.*.enabled' => ['required', 'boolean'],
            'shipping.countries.*.first_kg' => ['required', 'numeric', 'min:0', 'max:1000'],
            'shipping.countries.*.per_kg' => ['required', 'numeric', 'min:0', 'max:1000'],
            'shipping.countries.*.eta' => ['nullable', 'string', 'max:60'],
            'shipping.countries.*.free_over' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'shipping.countries.*.carrier_cost' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            // تنبيه خارج أوقات عمل التوصيل
            'delivery_hours' => ['sometimes', 'array'],
            'delivery_hours.enabled' => ['required_with:delivery_hours', 'boolean'],
            'delivery_hours.from' => ['required_with:delivery_hours', 'date_format:H:i'],
            'delivery_hours.to' => ['required_with:delivery_hours', 'date_format:H:i', 'different:delivery_hours.from'],
            'delivery_hours.message' => ['required_if:delivery_hours.enabled,true', 'nullable', 'string', 'max:300'],
            'delivery_hours.countries' => ['nullable', 'array'],
            'delivery_hours.countries.*' => ['string', Rule::in(array_keys(Settings::COUNTRY_NAMES))],
            'delivery_hours.show_cart' => ['sometimes', 'boolean'],
            'delivery_hours.show_checkout' => ['sometimes', 'boolean'],
        ], [
            'delivery_hours.from.*' => 'اختر وقت البداية.',
            'delivery_hours.to.date_format' => 'اختر وقت النهاية.',
            'delivery_hours.to.required_with' => 'اختر وقت النهاية.',
            'pickup.address.required_if' => 'اكتب عنوان المحل.',
            'pickup.map_url.url' => 'رابط الخريطة غير صحيح.',
            'delivery_hours.to.different' => 'وقت النهاية يجب أن يختلف عن وقت البداية.',
            'delivery_hours.message.required_if' => 'اكتب نص التنبيه.',
            'delivery_hours.message.max' => 'النص طويل جداً (300 حرف كحد أقصى).',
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

        // ربط البريد: يغيّره المالك فقط وبكلمة مروره (نفس القيم المحفوظة = بدون تغيير، فتُحفظ باقي الإعدادات عادي)
        $mailChanged = isset($data['mail']) && $this->mailChanged($data['mail']);
        if ($mailChanged && ($no = OwnerConfirm::check($request, 'إعدادات البريد (SMTP)'))) {
            return $no;
        }

        $before = ['store' => $this->settings->get('store'), 'customer_accounts' => $this->settings->get('customer_accounts')];

        // الشحن: دولة واحدة على الأقل، وفي الكويت طريقة توصيل واحدة على الأقل
        if (isset($data['shipping'])) {
            $sh = $data['shipping'];
            $countries = array_intersect_key($sh['countries'] ?? [], array_flip(array_diff(array_keys(Settings::COUNTRY_NAMES), ['KW'])));
            $anyCountry = ! empty($sh['kw']['enabled']) || collect($countries)->contains(fn ($c) => ! empty($c['enabled']));
            if (! $anyCountry) {
                throw ValidationException::withMessages(['shipping' => 'فعّل الشحن لدولة واحدة على الأقل.']);
            }
            if (! empty($sh['kw']['enabled']) && empty($sh['kw']['express_enabled']) && empty($sh['kw']['standard_enabled'])) {
                throw ValidationException::withMessages(['shipping.kw.standard_enabled' => 'فعّل طريقة توصيل واحدة على الأقل داخل الكويت.']);
            }
            $num = fn ($v) => $v === null || $v === '' ? null : round((float) $v, 3);
            \App\Services\Merchant::forget();
            $shipping = $this->settings->set('shipping', [
                'default_weight_kg' => round((float) $sh['default_weight_kg'], 3),
                'kw' => [
                    'enabled' => (bool) $sh['kw']['enabled'],
                    'express_enabled' => (bool) $sh['kw']['express_enabled'], 'express_price' => $num($sh['kw']['express_price']), 'express_eta' => trim((string) ($sh['kw']['express_eta'] ?? '')),
                    'standard_enabled' => (bool) $sh['kw']['standard_enabled'], 'standard_price' => $num($sh['kw']['standard_price']), 'standard_eta' => trim((string) ($sh['kw']['standard_eta'] ?? '')),
                    'free_over' => $num($sh['kw']['free_over'] ?? null),
                    'min_order' => $num($sh['kw']['min_order'] ?? null) ?: null,
                    'courier_cost' => array_key_exists('courier_cost', $sh['kw']) ? $num($sh['kw']['courier_cost']) : \App\Services\DeliveryCost::courier(),
                ],
                'countries' => array_map(fn ($c) => [
                    'enabled' => (bool) $c['enabled'], 'first_kg' => $num($c['first_kg']), 'per_kg' => $num($c['per_kg']),
                    'eta' => trim((string) ($c['eta'] ?? '')), 'free_over' => $num($c['free_over'] ?? null),
                    'min_order' => $num($c['min_order'] ?? null) ?: null,
                    'carrier_cost' => $num($c['carrier_cost'] ?? null),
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
            'reset_whatsapp' => (bool) ($data['customer_accounts']['reset_whatsapp'] ?? $this->settings->get('customer_accounts')['reset_whatsapp'] ?? true),
            'login_whatsapp' => (bool) ($data['customer_accounts']['login_whatsapp'] ?? $this->settings->get('customer_accounts')['login_whatsapp'] ?? true),
        ]);
        if (isset($data['features'])) {
            $this->settings->set('features', [
                'back_in_stock' => (bool) ($data['features']['back_in_stock'] ?? true),
                'reviews' => (bool) ($data['features']['reviews'] ?? $this->settings->get('features')['reviews'] ?? true),
                'low_stock' => (bool) ($data['features']['low_stock'] ?? $this->settings->get('features')['low_stock'] ?? true),
                'low_stock_max' => (int) ($data['features']['low_stock_max'] ?? $this->settings->get('features')['low_stock_max'] ?? 5),
                'questions' => (bool) ($data['features']['questions'] ?? $this->settings->get('features')['questions'] ?? true),
            ]);
        }
        if (isset($data['mail'])) {
            $cur = $this->settings->get('mail');
            $m = $data['mail'];
            $this->settings->set('mail', [
                'host' => trim((string) ($m['host'] ?? '')),
                'port' => (int) ($m['port'] ?? 587) ?: 587,
                'encryption' => $m['encryption'] ?? 'tls',
                'username' => trim((string) ($m['username'] ?? '')),
                // كلمة المرور: فارغة = بدون تغيير
                'password' => ($m['password'] ?? '') !== '' ? Crypt::encryptString($m['password']) : $cur['password'],
                'from_address' => trim((string) ($m['from_address'] ?? '')),
                'from_name' => trim((string) ($m['from_name'] ?? '')),
            ]);
        }

        if (isset($data['delivery_hours'])) {
            $dh = $data['delivery_hours'];
            $this->settings->set('delivery_hours', [
                'enabled' => (bool) $dh['enabled'],
                'from' => $dh['from'],
                'to' => $dh['to'],
                'message' => trim((string) ($dh['message'] ?? '')) ?: Settings::DEFAULTS['delivery_hours']['message'],
                'countries' => array_values(array_unique($dh['countries'] ?? [])),
                'show_cart' => (bool) ($dh['show_cart'] ?? true),
                'show_checkout' => (bool) ($dh['show_checkout'] ?? true),
            ]);
        }

        if (isset($data['pickup'])) {
            $pk = $data['pickup'];
            $this->settings->set('pickup', [
                'enabled' => (bool) $pk['enabled'],
                'title' => trim((string) ($pk['title'] ?? '')) ?: Settings::DEFAULTS['pickup']['title'],
                'address' => trim((string) ($pk['address'] ?? '')), 'hours' => trim((string) ($pk['hours'] ?? '')),
                'map_url' => trim((string) ($pk['map_url'] ?? '')), 'note' => trim((string) ($pk['note'] ?? '')),
                'countries' => array_values(array_unique($pk['countries'] ?? ['KW'])) ?: ['KW'],
            ]);
        }

        Site::flush();
        // سجل العمليات: من غيّر الإعدادات ومتى
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id,
            'action' => 'settings.update',
            'entity' => 'settings',
            'details' => json_encode(['before' => $before, 'after' => ['store' => $store, 'customer_accounts' => $accounts]] + ($mailChanged ? ['mail_changed' => true] : []), JSON_UNESCAPED_UNICODE),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->json([
            'store' => $store, 'customer_accounts' => $accounts,
            'store_status' => $status ?? $this->settings->get('store_status'),
            'features' => $this->settings->get('features') + ['waiting_alerts' => DB::table('stock_alerts')->count()],
            'shipping' => $shipping ?? $this->settings->get('shipping'),
            'delivery_hours' => $this->settings->get('delivery_hours'),
            'pickup' => $this->settings->get('pickup'),
            'country_names' => Settings::COUNTRY_NAMES,
            'mail' => $this->mailPublic(),
            'message' => 'تم حفظ الإعدادات.',
        ]);
    }

    /** GET /api/admin/appearance — الوضع الليلي للمتجر */
    public function appearance(): JsonResponse
    {
        return response()->json(['appearance' => $this->appearanceData()]);
    }

    private function appearanceData(): array
    {
        $a = $this->settings->get('appearance');

        $per = [];
        foreach (array_keys(Site::DEVICE_STYLES) as $k) {
            $per[$k] = Site::deviceStyles($k);
        }

        // header_style … = شكل الكمبيوتر، و per_device = شكل كل جهاز {d, t, m}
        return ['dark_mode' => (bool) ($a['dark_mode'] ?? true), 'old_price' => (bool) ($a['old_price'] ?? true), 'ship_bar' => (bool) ($a['ship_bar'] ?? true), 'home_loading' => (bool) ($a['home_loading'] ?? true), 'card_colors' => (bool) ($a['card_colors'] ?? true), 'badge_new' => (bool) ($a['badge_new'] ?? true), 'badge_new_count' => (int) ($a['badge_new_count'] ?? Catalog::NEW_COUNT), 'badge_best' => (bool) ($a['badge_best'] ?? true), 'badge_best_count' => (int) ($a['badge_best_count'] ?? Catalog::BEST_COUNT),
            'wa_size' => Site::waSize(), 'wa_float' => Site::waFloatOn(), 'nbar_style' => Site::nbarStyle(), 'nbar_hide' => Site::nbarHide(), 'font' => Site::font()]
            + array_map(fn ($m) => $m['d'], $per) + ['per_device' => $per];
    }

    /** PUT /api/admin/appearance {dark_mode?, old_price?, card_colors?, badge_new?, badge_new_count? (1–50), badge_best?, badge_best_count?, ship_bar?, home_loading?, wa_size? (60–160), wa_float?, nbar_hide?, product_style?, header_style?, nbar_style?, drawer_style?, auth_style?, cart_style?, checkout_style?, minicart_style?, page_width?, font?, devices?: [d|t|m]} (المالك والمدير؛ الحقل غير المرسل يبقى كما هو) */
    public function saveAppearance(Request $request): JsonResponse
    {
        $d = $request->validate([
            'dark_mode' => ['required_without_all:old_price,ship_bar,home_loading,wa_size,wa_float,nbar_hide,product_style,header_style,nbar_style,drawer_style,auth_style,cart_style,checkout_style,minicart_style,page_width,font,badge_new,badge_new_count,badge_best,badge_best_count,card_colors', 'boolean'],
            'card_colors' => ['sometimes', 'boolean'],
            'badge_new' => ['sometimes', 'boolean'],
            'badge_new_count' => ['sometimes', 'integer', 'between:1,50'],
            'badge_best' => ['sometimes', 'boolean'],
            'badge_best_count' => ['sometimes', 'integer', 'between:1,50'],
            'old_price' => ['sometimes', 'boolean'],
            'ship_bar' => ['sometimes', 'boolean'],
            'home_loading' => ['sometimes', 'boolean'],
            'wa_size' => ['sometimes', 'integer', 'between:60,160'],
            'wa_float' => ['sometimes', 'boolean'],
            'nbar_hide' => ['sometimes', 'boolean'],
            'product_style' => ['sometimes', Rule::in(Site::PRODUCT_STYLES)],
            'header_style' => ['sometimes', Rule::in(Site::HEADER_STYLES)],
            'nbar_style' => ['sometimes', Rule::in(Site::NBAR_STYLES)],
            'drawer_style' => ['sometimes', Rule::in(Site::DRAWER_STYLES)],
            'auth_style' => ['sometimes', Rule::in(Site::AUTH_STYLES)],
            'cart_style' => ['sometimes', Rule::in(Site::CART_STYLES)],
            'checkout_style' => ['sometimes', Rule::in(Site::CHECKOUT_STYLES)],
            'minicart_style' => ['sometimes', Rule::in(Site::MINICART_STYLES)],
            'page_width' => ['sometimes', Rule::in(Site::PAGE_WIDTHS)],
            'font' => ['sometimes', Rule::in(Site::FONTS)],
        ], ['badge_new_count.between' => 'العدد بين 1 و 50 منتجاً.', 'badge_best_count.between' => 'العدد بين 1 و 50 منتجاً.', 'wa_size.between' => 'حجم زر واتساب بين 60% و 160%.', 'product_style.in' => 'تصميم صفحة المنتج غير معروف.', 'header_style.in' => 'شكل الهيدر غير معروف.', 'nbar_style.in' => 'شكل الشريط السفلي غير معروف.', 'drawer_style.in' => 'شكل نافذة الأقسام غير معروف.', 'auth_style.in' => 'شكل نافذة الدخول غير معروف.', 'cart_style.in' => 'شكل صفحة السلة غير معروف.', 'checkout_style.in' => 'شكل صفحة إتمام الطلب غير معروف.', 'minicart_style.in' => 'شكل السلة الجانبية غير معروف.', 'page_width.in' => 'عرض الصفحات: Box أو Full Width فقط.', 'font.in' => 'الخط غير معروف.']);
        // devices: الأجهزة اللي يظهر عليها الشكل المختار (بدونها = كل الأجهزة)؛ الأجهزة الأخرى تبقى على شكلها
        $devs = $request->validate(['devices' => ['sometimes', 'array', 'min:1'], 'devices.*' => ['string', Rule::in(Site::DEVICES)]],
            ['devices.min' => 'اختر جهازاً واحداً على الأقل.', 'devices.*.in' => 'جهاز غير معروف.'])['devices'] ?? Site::DEVICES;
        $new = $this->appearanceData();
        foreach ($d as $k => $v) {
            if (isset(Site::DEVICE_STYLES[$k])) {
                foreach (array_unique($devs) as $dv) {
                    $new['per_device'][$k][$dv] = $v;
                }
                $new[$k] = $new['per_device'][$k]['d'];
            } else {
                $new[$k] = is_string($v) || is_int($v) ? $v : (bool) $v;
            }
        }
        $this->settings->set('appearance', $new);
        if (array_key_exists('card_colors', $d)) {
            Cache::forget(HomeSectionController::CACHE_KEY);   // منتجات الرئيسية محفوظة 5 دقائق
        }
        $message = match (true) {
            array_key_exists('wa_size', $d) => 'تم حفظ حجم زر واتساب: '.$d['wa_size'].'%.',
            array_key_exists('badge_new_count', $d) => 'تم الحفظ: علامة «جديد» على آخر '.$d['badge_new_count'].' منتجاً.',
            array_key_exists('badge_best_count', $d) => 'تم الحفظ: علامة «الأكثر مبيعاً» على أكثر '.$d['badge_best_count'].' منتجاً مبيعاً.',
            array_key_exists('card_colors', $d) => $d['card_colors'] ? 'تم تشغيل ألوان المنتج على البطاقات في المتجر والتطبيق.' : 'تم إيقاف ألوان المنتج على البطاقات في المتجر والتطبيق.',
            array_key_exists('badge_new', $d) => $d['badge_new'] ? 'تم تشغيل علامة «جديد» في المتجر والتطبيق.' : 'تم إيقاف علامة «جديد» في المتجر والتطبيق.',
            array_key_exists('badge_best', $d) => $d['badge_best'] ? 'تم تشغيل علامة «الأكثر مبيعاً» في المتجر والتطبيق.' : 'تم إيقاف علامة «الأكثر مبيعاً» في المتجر والتطبيق.',
            array_key_exists('wa_float', $d) => $d['wa_float'] ? 'تم تشغيل زر واتساب العائم في المتجر.' : 'تم إيقاف زر واتساب العائم: لا يظهر في المتجر.',
            array_key_exists('nbar_hide', $d) => $d['nbar_hide'] ? 'تم التشغيل: الشريط السفلي يختفي عند النزول ويرجع عند الصعود.' : 'تم الإيقاف: الشريط السفلي ظاهر دائماً.',
            array_key_exists('font', $d) => $d['font'] === 'default' ? 'تم الحفظ: المتجر يستخدم خط جهاز العميل.' : 'تم حفظ خط المتجر، ويظهر الآن في كل الصفحات.',
            array_key_exists('page_width', $d) => 'تم الحفظ: صفحات المتجر الآن '.($d['page_width'] === 'full' ? 'Full Width (بعرض الشاشة)' : 'Box (داخل صندوق)').'.',
            array_key_exists('product_style', $d) => 'تم حفظ تصميم صفحة المنتج.',
            (bool) array_intersect(array_keys($d), ['header_style', 'nbar_style', 'drawer_style', 'auth_style', 'cart_style', 'checkout_style', 'minicart_style']) => 'تم حفظ الشكل.',
            array_key_exists('home_loading', $d) => $d['home_loading'] ? 'تم تشغيل مربعات التحميل: تظهر نصف ثانية عند فتح الرئيسية.' : 'تم إيقاف مربعات التحميل: المنتجات تظهر مباشرة في الرئيسية.',
            array_key_exists('ship_bar', $d) => $d['ship_bar'] ? 'تم تشغيل شريط الشحن أعلى المتجر.' : 'تم إيقاف شريط الشحن: لا يظهر في المتجر.',
            array_key_exists('dark_mode', $d) => $d['dark_mode'] ? 'تم تشغيل الوضع الليلي: المتجر يتبع إعداد جهاز العميل.' : 'تم إيقاف الوضع الليلي: المتجر فاتح دائماً.',
            default => $d['old_price'] ? 'تم تشغيل السعر السابق: يظهر مشطوباً بجانب سعر الخصم.' : 'تم إيقاف السعر السابق: يظهر سعر الخصم فقط.',
        };

        return response()->json(['appearance' => $new, 'message' => $message]);
    }
}
