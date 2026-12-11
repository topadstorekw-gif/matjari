<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * إعدادات المتجر المحفوظة في جدول settings (مفتاح ← قيمة JSON)
 * القيم الافتراضية هنا تُستخدم إذا لم يُحفظ الإعداد بعد.
 */
class Settings
{
    public const DEFAULTS = [
        'store' => [
            'name_ar' => 'متجري',
            'name_en' => 'Matjari',
            'email' => '',
            'phone' => '',
            // شعار المتجر (يظهر في رسائل البريد والفاتورة): 512px وصورة صغيرة 192px
            'logo' => 'images/store-logo.png',
            'logo_small' => 'images/store-logo-192.png',
        ],
        // تنبيه خارج أوقات عمل التوصيل في السلة وصفحة الدفع (الإعدادات ← الشحن) — بتوقيت الكويت
        'delivery_hours' => [
            'enabled' => true,
            'from' => '23:00',          // يظهر التنبيه من هذه الساعة…
            'to' => '14:00',            // …إلى هذه الساعة (يمكن أن تعبر منتصف الليل)
            'message' => 'طلبك الآن خارج أوقات عمل التوصيل، وسيتم توصيله في اليوم التالي.',
            'countries' => ['KW'],      // فارغة = كل الدول
            'show_cart' => true,
            'show_checkout' => true,
        ],
        // الكوبونات والعروض (لوحة التحكم ← الكوبونات والعروض)
        'coupons' => [
            'codes_enabled' => true,    // خانة «كود الخصم» في السلة والدفع
            'offers_enabled' => true,   // العروض التلقائية (بدون كود)
        ],
        'customer_accounts' => [
            'login_enabled' => true,      // السماح للعملاء بتسجيل الدخول
            'register_enabled' => true,   // السماح بفتح حسابات جديدة
            'email_verification' => true, // الحساب الجديد لا يعمل إلا بعد تفعيله من رابط البريد
            'reset_whatsapp' => true,     // استعادة كلمة المرور برمز يصل على واتساب (يعمل فقط إذا كان واتساب مضبوطاً)
        ],
        // البريد الصادر (SMTP) لرسائل التفعيل واستعادة كلمة المرور
        'mail' => [
            'host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '',
            'password' => '',   // مشفّرة
            'from_address' => '', 'from_name' => '',
        ],
        // حالة المتجر: إغلاق الموقع للزوار (صيانة) أو إيقاف الشراء فقط
        'store_status' => [
            'site_enabled' => true,
            'site_message' => 'نعمل على تحديث المتجر، وسنعود قريباً.',
            'purchase_enabled' => true,
            'purchase_message' => 'الطلبات متوقفة مؤقتاً. تستطيع تصفّح المنتجات وسنعود لاستقبال الطلبات قريباً.',
        ],
        // الفوتر: عناوين الأعمدة، نبذة، روابط التواصل الاجتماعي، وطرق الدفع
        'footer' => [
            'col1_title' => 'تعرّف علينا',
            'col2_title' => 'دعنا نساعدك',
            'quick_title' => 'تسوّق',
            'show_quick' => true,           // روابط سريعة: العروض، العلامات التجارية، حسابي، طلباتي، السلة
            'show_track' => true,           // «تتبع طلبك» (/track) أول رابط في عمود «دعنا نساعدك»
            'about' => '',                  // نبذة قصيرة تحت الشعار
            'show_payments' => true,
            'copyright' => '',              // فارغ = «© السنة اسم المتجر. جميع الحقوق محفوظة.»
            'instagram' => '', 'snapchat' => '', 'tiktok' => '', 'x' => '', 'youtube' => '', 'facebook' => '', 'whatsapp' => '',
        ],
        // SEO ومحركات البحث (لوحة التحكم ← SEO ومحركات البحث)
        'seo' => [
            'home_title' => '',            // عنوان الصفحة الرئيسية في جوجل (فارغ = «اسم المتجر | وصف قصير»)
            'home_description' => '',      // وصف المتجر في نتائج البحث
            'keywords' => '',              // كلمات مفتاحية (اختياري)
            'og_image' => '',              // صورة المشاركة الافتراضية (واتساب، تويتر، فيسبوك...)
            'google_verification' => '',   // Google Search Console
            'bing_verification' => '',     // Bing Webmaster Tools
            'ga4_id' => '',                // Google Analytics 4: G-XXXXXXX
            'gtm_id' => '',                // Google Tag Manager: GTM-XXXXXX
        ],
        // Google Merchant Center: ملف المنتجات، وسياسة الاسترجاع ومدة تجهيز الطلب (لجوجل)
        'merchant' => [
            'feed_enabled' => true,        // /feeds/google.xml
            'returns_enabled' => true,
            'return_days' => 7,
            'return_fees' => 'customer',   // free | customer
            'return_method' => 'mail',     // mail (مندوب يستلم المنتج) | store (في المحل)
            'handling_min' => 0,           // أيام تجهيز الطلب قبل الشحن
            'handling_max' => 1,
        ],
        // أمان لوحة التحكم: الرابط السري لصفحة الدخول (فارغ = /admin)
        'security' => ['admin_path' => ''],
        // تتبع نشاط العملاء: التشغيل ومدة الاحتفاظ بالسجلات (بالأيام) ثم تُحذف تلقائياً
        'tracking' => ['enabled' => true, 'retention_days' => 90],
        // سلايدر الصفحة الرئيسية (واجهة المتجر ← السلايدر): الشرائح بصورها وروابطها
        'slider' => ['enabled' => true, 'autoplay' => true, 'interval' => 5, 'effect' => 'slide',
            'shadow' => ['enabled' => true, 'strength' => 40, 'color' => '#0f1111'], 'slides' => []],
        // البنر الرئيسي في الصفحة الرئيسية
        'hero' => [
            'enabled' => true,
            'title' => "أفضل إكسسوارات الألعاب\nبأسعار تناسبك",
            'text' => 'سماعات، شواحن، مراوح تبريد وهواتف ألعاب. توصيل سريع والدفع عند الاستلام.',
            'button_text' => 'تسوّق الآن',
            'button_link' => '',            // فارغ = يفتح نافذة الأقسام
            'image' => '',                  // صورة خلفية (اختياري)
        ],
        // إشعارات الطلبات: واتساب (للتاجر وللعميل) وإشعارات الجوال للتاجر
        'notifications' => [
            'whatsapp_enabled' => false,
            'provider' => 'ultramsg',              // ultramsg | meta | evolution
            'ultramsg_instance' => '', 'ultramsg_token' => '',              // التوكن مشفّر
            'evo_url' => '', 'evo_key' => '', 'evo_instance' => 'topad',     // Evolution API على سيرفرك (المفتاح مشفّر)
            'meta_phone_id' => '', 'meta_token' => '', 'meta_lang' => 'ar', // التوكن مشفّر
            'meta_tpl_merchant' => '', 'meta_tpl_placed' => '', 'meta_tpl_status' => '', 'meta_tpl_otp' => '',
            // للتاجر
            'merchant_whatsapp' => true,
            'merchant_numbers' => [],              // ["+96551234567", ...]
            'merchant_push' => true,
            'merchant_email' => true,
            'merchant_emails' => [],               // فارغ = بريد المتجر في الإعدادات العامة
            // للعميل
            'customer_placed' => true,
            'customer_invoice' => true,            // إرسال الفاتورة PDF كملف بعد رسالة تأكيد الطلب (Evolution / UltraMsg)
            'customer_status' => true,
            // نصوص الرسائل (للمزود UltraMsg و Evolution API)
            'tpl_merchant' => "🛒 طلب جديد {number}\nالعميل: {full_name} — {phone}\nالدولة: {country}\nالإجمالي: {total}\nالمنتجات:\n{items}\n\nفتح الطلب: {admin_link}",
            'tpl_placed' => "مرحباً {name} 👋\nتم استلام طلبك رقم {number} من {store} بنجاح ✅\n\nالإجمالي: {total} ({payment})\nالتوصيل المتوقع: {eta}\n\nتفاصيل الطلب والفاتورة:\n{link}\n\nشكراً لتسوقك معنا 💛",
            'tpl_otp' => "رمز استعادة كلمة المرور في {store}: *{code}*\nالرمز صالح لمدة 10 دقائق.\n\nلا تشارك هذا الرمز مع أي أحد. إذا لم تطلبه تجاهل الرسالة.",
            'tpl_track' => "رمز تتبع طلباتك في {store}: *{code}*\nالرمز صالح لمدة 10 دقائق.\n\nلا تشارك هذا الرمز مع أي أحد. إذا لم تطلبه تجاهل الرسالة.",
            'tpl_status' => "مرحباً {name}،\nتم تحديث حالة طلبك {number} إلى: *{status}*\n{note}\nتفاصيل الطلب:\n{link}\n\n{store}",
        ],
        // إشعارات تطبيق الجوال (Firebase): حساب الخدمة مشفّر، وإعدادات التطبيق من ملفات Firebase
        'app_push' => [
            'enabled' => false,
            'service_account' => '',   // مشفّر
            'android' => [],           // من google-services.json
            'ios' => [],               // من GoogleService-Info.plist
            'order_status' => true,    // إشعار العميل في التطبيق عند تغيير حالة طلبه
            // تذكير السلة المتروكة: إشعار واحد بعد عدة ساعات من آخر تعديل للسلة (من 10 ص إلى 10 م بتوقيت الكويت فقط)
            'cart_reminder' => true,
            'cart_hours' => 3,
            'cart_title' => 'نسيت شي في سلتك؟ 🛒',
            'cart_body' => 'عندك {count} بانتظارك في السلة ({items}). أكمل طلبك قبل ما تنفد الكمية!',
            'stock_push' => true,      // «أعلمني عند التوفر» بإشعار على الجوال
        ],
        // إشعارات تطبيق الإدارة على الآيفون عبر Apple Push Notification Service (مفتاح .p8 من حساب Apple Developer)
        'apns' => [
            'enabled' => false,
            'key_id' => '',
            'team_id' => '',
            'bundle_id' => 'com.topadstore.admin',
            'key' => '',              // محتوى ملف AuthKey_XXXX.p8 (مشفّر)
        ],
        // صفحة Bio (روابط إنستغرام) على /links — لوحة التحكم ← الإعدادات ← صفحة Bio (App\Services\BioPage)
        // النصوص الفارغة تأخذ قيمة افتراضية: الاسم والشعار من إعدادات المتجر، والإنجليزي من العربي
        'bio' => [
            'enabled' => true,
            'lang_switch' => true,          // زر العربي / English أعلى الصفحة
            'name' => '', 'name_en' => '',  // فارغ = اسم المتجر
            'tagline' => 'إكسسوارات وأجهزة تقنية أصلية بأفضل الأسعار في الكويت',
            'tagline_en' => 'Original tech gadgets & accessories at the best prices in Kuwait',
            'logo' => '',                   // فارغ = شعار المتجر
            'verified' => true,             // علامة التوثيق بجانب الاسم
            'perks' => [
                ['icon' => 'truck', 'text' => 'توصيل سريع', 'text_en' => 'Fast delivery'],
                ['icon' => 'cash', 'text' => 'الدفع عند الاستلام', 'text_en' => 'Cash on delivery'],
                ['icon' => 'shield', 'text' => 'منتجات أصلية', 'text_en' => '100% original'],
            ],
            'shop_enabled' => true,
            'shop_label' => 'تسوّق الآن', 'shop_label_en' => 'Shop now',
            'shop_hint' => 'تصفّح أحدث المنتجات والعروض', 'shop_hint_en' => 'Browse the latest products & deals',
            'shop_url' => '/',
            'showcase' => ['images/headset.webp', 'images/earphones.webp', 'images/hub.webp', 'images/fan.webp'],
            'contact_enabled' => true,
            'contact_title' => 'تواصل معنا', 'contact_title_en' => 'Get in touch',
            // value الفارغ: واتساب والاتصال من رقم المتجر، وحسابات التواصل من إعدادات الفوتر
            'links' => [
                ['type' => 'whatsapp', 'enabled' => true, 'value' => '', 'label' => 'تواصل عبر واتساب', 'label_en' => 'Chat on WhatsApp', 'sub' => 'نرد عليك بأسرع وقت', 'sub_en' => 'We reply fast'],
                ['type' => 'location', 'enabled' => true, 'value' => '', 'label' => 'موقع المحل', 'label_en' => 'Store location', 'sub' => 'افتح الموقع في خرائط Google', 'sub_en' => 'Open in Google Maps'],
                ['type' => 'phone', 'enabled' => true, 'value' => '', 'label' => 'اتصل بنا', 'label_en' => 'Call us', 'sub' => '', 'sub_en' => ''],
                ['type' => 'instagram', 'enabled' => true, 'value' => '', 'label' => 'تابعنا على إنستغرام', 'label_en' => 'Follow us on Instagram', 'sub' => '', 'sub_en' => ''],
            ],
            'apps_enabled' => true,
            'apps_title' => 'حمّل تطبيق المتجر', 'apps_title_en' => 'Get our app',
            'apps_text' => 'تسوّق أسرع، وتابع طلباتك، ووصلك العروض أولاً بأول', 'apps_text_en' => 'Shop faster, track orders and get deals first',
            'apps_icon' => '',              // فارغ = شعار الصفحة
            'ios_url' => '', 'android_url' => '',
            'footer_text' => '', 'footer_text_en' => '',  // فارغ = «جميع الحقوق محفوظة»
        ],
        // إعدادات أخرى
        'features' => [
            'back_in_stock' => true,   // «أعلمني عند التوفر» للمنتجات النافدة في صفحة المنتج
            'reviews' => true,         // تقييمات ومراجعات المنتجات (للمشترين فقط، وبموافقة الإدارة)
            'low_stock' => true,       // عبارة «آخر قطعة / آخر 3 قطع» تحت المنتج عندما يقل المخزون
        ],
        // طرق الدفع: الدفع عند الاستلام (تشغيل/إيقاف، وكل الدول أو دول محددة)
        'payments' => [
            'cod' => [
                'enabled' => true,
                'all_countries' => true,          // true = كل دول الشحن، false = الدول المحددة فقط
                'countries' => ['KW'],
                'title' => 'الدفع عند الاستلام',
                'description' => 'ادفع نقداً أو بالرابط عند وصول الطلب',
                'order_status' => 'new',          // حالة الطلب عند إنشائه: new | processing | on_hold | cancelled | completed
            ],
        ],
        // الشحن: الكويت بسعر ثابت (سريع وعادي)، وباقي الدول بالوزن (أول كيلو + كل كيلو إضافي)
        'shipping' => [
            'default_weight_kg' => 0.5,   // للمنتجات التي لم يُحدد وزنها
            'kw' => [
                'enabled' => true,
                'express_enabled' => true, 'express_price' => 3, 'express_eta' => 'خلال 3-4 ساعات',
                'standard_enabled' => true, 'standard_price' => 2, 'standard_eta' => 'خلال 24 ساعة',
                'free_over' => null,
            ],
            'countries' => [
                'SA' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null],
                'AE' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null],
                'QA' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null],
                'OM' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-6 أيام عمل', 'free_over' => null],
            ],
        ],
    ];

    /** أسماء الدول للشحن */
    public const COUNTRY_NAMES = ['KW' => 'الكويت', 'SA' => 'السعودية', 'AE' => 'الإمارات', 'QA' => 'قطر', 'OM' => 'عُمان'];

    public function get(string $key): array
    {
        $saved = Cache::rememberForever("settings.{$key}", function () use ($key) {
            $value = DB::table('settings')->where('key', $key)->value('value');

            return $value ? json_decode($value, true) : [];
        });

        return array_merge(self::DEFAULTS[$key] ?? [], $saved);
    }

    public function set(string $key, array $value): array
    {
        $merged = array_merge($this->get($key), $value);
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($merged, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]
        );
        Cache::forget("settings.{$key}");

        return $merged;
    }

    /** الإعدادات التي يحتاجها المتجر (بدون أي بيانات خاصة بالإدارة) */
    public function public(): array
    {
        $store = $this->get('store');
        $accounts = $this->get('customer_accounts');

        $status = $this->get('store_status');
        $ship = $this->get('shipping');

        return [
            'site_enabled' => (bool) $status['site_enabled'],
            'site_message' => $status['site_message'],
            'purchase_enabled' => (bool) $status['purchase_enabled'],
            'purchase_message' => $status['purchase_message'],
            // الدول المتاح الشحن لها (بالترتيب)
            'shipping_countries' => array_values(array_filter(array_keys(self::COUNTRY_NAMES), fn ($c) => $c === 'KW'
                ? ! empty($ship['kw']['enabled'])
                : ! empty($ship['countries'][$c]['enabled']))),
            'payment_methods' => $this->paymentMethods(),
            'back_in_stock' => (bool) ($this->get('features')['back_in_stock'] ?? true),
            'reviews' => (bool) ($this->get('features')['reviews'] ?? true),
            'low_stock' => (bool) ($this->get('features')['low_stock'] ?? true),
            'store_name' => $store['name_ar'],
            'store_logo' => $store['logo'] ?: null,
            'contact_email' => $store['email'],
            'contact_phone' => $store['phone'],
            'login_enabled' => (bool) $accounts['login_enabled'],
            'register_enabled' => (bool) $accounts['register_enabled'],
            'reset_whatsapp' => app(WhatsApp::class)->otpReady(),
            'coupons_enabled' => (bool) ($this->get('coupons')['codes_enabled'] ?? true),
            // تنبيه خارج أوقات التوصيل (لتطبيق الجوال؛ الموقع يرسمه من الخادم في السلة/الدفع)
            'delivery_notice' => app(DeliveryHours::class)->state(),
            // رقم واتساب المتجر لتطبيق الجوال (رقم واتساب الفوتر، وإلا رقم المتجر؛ 8 أرقام = الكويت)
            'whatsapp' => $this->whatsappNumber(),
        ];
    }

    /** أرقام فقط بمفتاح الدولة، أو null */
    public function whatsappNumber(): ?string
    {
        $raw = (string) (($this->get('footer')['whatsapp'] ?? '') ?: ($this->get('store')['phone'] ?? ''));
        if (preg_match('#wa\.me/(\d+)#', $raw, $m)) {
            $raw = $m[1];
        }
        $n = ltrim(preg_replace('/\D/', '', $raw), '0');
        if (strlen($n) === 8) {
            $n = '965'.$n;
        }

        return strlen($n) >= 10 && strlen($n) <= 15 ? $n : null;
    }

    /** طرق الدفع المفعّلة، ومع كل طريقة الدول التي تعمل بها */
    public function paymentMethods(): array
    {
        $out = [];
        foreach ($this->get('payments') as $code => $m) {
            if (! is_array($m) || empty($m['enabled'])) {
                continue;
            }
            $countries = ! empty($m['all_countries']) ? array_keys(self::COUNTRY_NAMES)
                : array_values(array_intersect(array_keys(self::COUNTRY_NAMES), $m['countries'] ?? []));
            if ($countries) {
                $out[] = ['code' => $code, 'title' => $m['title'] ?? $code, 'description' => $m['description'] ?? '', 'countries' => $countries];
            }
        }

        return $out;
    }

    /** رابط كامل لشعار المتجر (للبريد)، أو null */
    public function logoUrl(bool $small = true): ?string
    {
        $store = $this->get('store');
        $path = $small ? ($store['logo_small'] ?: $store['logo']) : ($store['logo'] ?: $store['logo_small']);

        return $path ? url('/'.ltrim($path, '/')) : null;
    }
}
