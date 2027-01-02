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
    /** أشكال صفحة تسجيل الدخول في التطبيق: 0 الحالي، والباقي بأرقام المعاينة اللي اعتمدها المالك (AuthDesigns.styles في التطبيق) */
    public const AUTH_STYLES = [0, 1, 2, 4, 6, 7, 12, 15, 16];

    /** أشكال صفحة «حسابي» في التطبيق (نفس AccountDesigns.styles، من 1.0.29) */
    public const ACCOUNT_STYLES = [0, 1, 2, 3, 4, 5, 6];

    public const DEFAULTS = [
        // الوضع الليلي للمتجر: يتبع إعداد جهاز العميل تلقائياً (لوحة التحكم ← واجهة المتجر)
        'appearance' => [
            'dark_mode' => true,
            // السعر السابق (المشطوب) بجانب سعر الخصم
            'old_price' => true,
            // علامتا «جديد» و«الأكثر مبيعاً» على صور المنتجات (المتجر والتطبيق) وعلى كم منتج تظهر كل واحدة: Catalog::newest / best
            'badge_new' => true,
            'badge_new_count' => Catalog::NEW_COUNT,
            'badge_best' => true,
            'badge_best_count' => Catalog::BEST_COUNT,
            // دوائر ألوان المنتج تحت صورته في البطاقة (المتجر والتطبيق): ProductOptions::withColors
            'card_colors' => true,
            // تصميم صفحة المنتج: Site::PRODUCT_STYLES
            'product_style' => 'classic',
            // شكل الهيدر والشريط السفلي في الجوال: Site::HEADER_STYLES و Site::NBAR_STYLES
            'header_style' => 'classic',
            'nbar_style' => 'classic',
            // الشريط السفلي يختفي عند النزول ويرجع عند الصعود (js/nbar-hide.js)
            'nbar_hide' => false,
            // حجم زر واتساب العائم في المتجر (نسبة مئوية 60–160)
            'wa_size' => 100,
            // زر واتساب العائم ظاهر في المتجر
            'wa_float' => true,
            // شريط الشحن أعلى المتجر (App\Services\ShipBar)
            'ship_bar' => true,
            // مربعات التحميل نصف ثانية في الرئيسية (js/home.js)
            'home_loading' => true,
            // شكل نافذة الأقسام: Site::DRAWER_STYLES
            'drawer_style' => 'classic',
            // نافذة الدخول، صفحة السلة، إتمام الطلب، السلة الجانبية: Site::AUTH_STYLES …
            'auth_style' => 'classic',
            'cart_style' => 'classic',
            'checkout_style' => 'classic',
            'minicart_style' => 'classic',
            // عرض صفحات المتجر عدا الرئيسية: Site::PAGE_WIDTHS (classic = Box، full = Full Width)
            'page_width' => 'classic',
            // خط المتجر: Site::FONTS (default = خط جهاز العميل)
            'font' => 'default',
        ],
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
            'login_whatsapp' => true,     // الدخول في التطبيق برمز يصل على واتساب (يعمل فقط إذا كان واتساب مضبوطاً)
        ],
        // النسخ الاحتياطي التلقائي (App\Services\BackupAuto) — الساعة بتوقيت الكويت
        'backup_auto' => [
            'enabled' => true,          // نسخة كاملة يومية على السيرفر
            'hour' => 3,
            'keep_days' => 7,
            'email_enabled' => false,   // رابط تحميل النسخة إلى البريد بعد كل نسخة
            'email' => '',              // فارغ = بريد المالك
            'last_run' => null, 'last_status' => null, 'last_error' => null, 'last_name' => null, 'last_size' => null,
            'last_email' => null, 'last_email_error' => null,
        ],
        // الحفظ خارج السيرفر في Cloudflare R2 (App\Services\BackupR2) — secret و password مشفّران
        'backup_r2' => [
            'enabled' => false, 'host' => '', 'bucket' => '', 'access_key' => '', 'secret' => '', 'password' => '',
            'keep_days' => 7,
        ],
        // حالة الرفع في مفتاح منفصل: الرفع الطويل لا يكتب فوق إعدادات عدّلها المالك أثناءه
        'backup_r2_status' => [
            'last_run' => null, 'last_status' => null, 'last_error' => null, 'last_ok' => null, 'last_name' => null, 'last_size' => null,
            'total_count' => null, 'total_size' => null,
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
            'show_apps' => true,            // «حمّل تطبيق المتجر»: أزرار App Store / Google Play (تظهر فقط إذا يوجد رابط)
            'ios_url' => '', 'android_url' => '',   // فارغ = روابط صفحة Bio
            'copyright' => '',              // فارغ = «© السنة اسم المتجر. جميع الحقوق محفوظة.»
            'style' => 'classic',           // شكل الفوتر Site::FOOTER_STYLES
            'color' => '#f2f3f5',           // لون خلفية الشكل 7 «قائمة بأسهم» (orange) — النص يتغير تلقائياً حسب اللون
            'icons' => [],                  // أيقونات: col1 col2 quick (عناوين الأعمدة) أو رابط الصفحة => اسم من Site::FOOTER_ICONS
            'instagram' => '', 'snapchat' => '', 'tiktok' => '', 'x' => '', 'youtube' => '', 'facebook' => '', 'whatsapp' => '',
        ],
        // نافذة أول زيارة في المتجر (لوحة التحكم ← إعلانات popup): App\Services\StorePopup — الأشكال StorePopup::STYLES
        'popup' => [
            'enabled' => false, 'style_m' => 'card', 'style_d' => 'photo',
            'apps' => true, 'shot' => '',   // فارغ = صورة صفحة المنتج في التطبيق بشكلها المختار
            'nets' => ['instagram', 'snapchat', 'tiktok', 'x', 'youtube', 'facebook'],   // تظهر المضاف رابطها فقط
            'texts' => [],                  // [الشكل => [title, text, social, close]] والفارغ = StorePopup::TEXTS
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
        // admin_otp: رمز التحقق على البريد عند دخول اللوحة من جهاز جديد؛ idle_lock/idle_seconds: قفل اللوحة بعد عدم الاستخدام (AdminLock) — الإعدادات ← الأمان
        'security' => ['admin_path' => '', 'admin_otp' => true, 'idle_lock' => false, 'idle_seconds' => 60],
        // رموز PIN لفتح اللوحة المقفلة لكل مدير {a<id>: hash} (AdminLock::setPin)
        'admin_pins' => [],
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
            'tpl_login' => "رمز الدخول إلى حسابك في {store}: *{code}*\nالرمز صالح لمدة 10 دقائق.\n\nلا تشارك هذا الرمز مع أي أحد. إذا لم تطلبه تجاهل الرسالة.",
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
            'price_drop' => true,          // تنبيه نزول السعر لمنتجات المفضلة في التطبيق
            // «قيّم طلبك»: إشعار واحد بعد اكتمال الطلب بعدة ساعات يطلب تقييم المنتجات (10 ص – 10 م بتوقيت الكويت)
            'review_request' => true,
            'review_hours' => 24,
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
            'style' => 'classic',           // شكل الصفحة: BioPage::STYLES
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
        // الاستلام من المحل (طريقة توصيل إضافية بدون رسوم) — الإعدادات ← الشحن
        'pickup' => [
            'enabled' => false,
            'title' => 'استلام من المحل',
            'address' => '',            // عنوان المحل
            'hours' => '',              // أوقات الاستلام، مثل: يومياً 10 ص – 10 م
            'map_url' => '',            // رابط خرائط جوجل
            'note' => 'نرسل لك رسالة عندما يكون طلبك جاهزاً للاستلام.',
            'countries' => ['KW'],
        ],
        // الطلبات: إلغاء العميل قبل التجهيز، والإرجاع/الاستبدال بعد الاستلام
        'orders' => [
            'customer_cancel' => true,
            'returns_enabled' => true,
            'returns_days' => 14,       // كم يوماً بعد اكتمال الطلب
        ],
        // تطبيق الجوال: التحديث الإجباري ورسالة الصيانة (لوحة التحكم ← إشعارات التطبيق ← إعدادات التطبيق)
        // زر «حدّث المتجر»: مفتاح GitHub (قراءة فقط، مشفّر) وآخر تحديث
        'updater' => ['token' => '', 'last_at' => null, 'last_version' => null],
        'app_control' => [
            'min_version' => '',        // أقل إصدار مسموح (الأقدم منه يُطلب منه التحديث إجبارياً)، مثل 0.11.0
            'latest_version' => '',     // أحدث إصدار (الأقدم منه يرى تنبيهاً يمكن إغلاقه)
            'update_message' => 'نسخة جديدة من التطبيق متوفرة فيها مزايا وتحسينات. حدّث الآن.',
            'maintenance' => false,
            'maintenance_message' => 'التطبيق تحت الصيانة لفترة قصيرة، وسنعود قريباً.',
            'card_style' => 0,          // شكل بطاقة المنتج في التطبيق (0 = الأساسي، 1–12 التصاميم الأخرى) — يتغير بدون تحديث التطبيق
            'font_style' => 0,          // خط التطبيق: 0 الافتراضي (آيفون SF، أندرويد Cairo)، 1 Cairo، 2 IBM Plex Sans Arabic
            'nav_style' => 0,           // شكل الشريط السفلي في التطبيق (0 الكبسولة البيضاء، 1–6 التصاميم الجديدة، 7 أمازون العائم من 0.11.26)
            'cats_style' => 0,          // شكل صفحة الأقسام في التطبيق (0 الأساسي، 1–6)
            'product_style' => 0,       // شكل صفحة المنتج في التطبيق (0 الأساسي، 1–3، من نسخة 1.0.8)
            'brand_style' => 0,         // بطاقة العلامة في صفحة المنتج بالتطبيق (0 الحالي، 1 صور من منتجاتها، 2 نظيف مع زر، 3 لون العلامة، 4 شريط منتجات، من 1.0.20)
            'brand_style_web' => null,  // نفس الأشكال لصفحة المنتج في المتجر (null = لم يُختر بعد: مثل التطبيق) — storeBrandStyle()
            'account_style' => 0,       // شكل صفحة «حسابي» وصفحاتها في التطبيق (0 الحالي، ACCOUNT_STYLES، من 1.0.29)
            'auth_style' => 0,          // شكل صفحة تسجيل الدخول في التطبيق (0 الحالي، والباقي AUTH_STYLES، من 1.0.28)
            'bar_style' => 0,           // شكل شريط البحث والتصفية في صفحات الأقسام بالتطبيق (0 الأساسي، 1–3، من 0.11.57)
            'card_gallery' => true,     // تقليب صور المنتج داخل البطاقة بالسحب في التطبيق (من 0.11.58)
            'suggest_style' => 0,       // شكل اقتراحات البحث أثناء الكتابة في التطبيق (0 الأساسي، 1–3، من 0.11.60)
        ],
        // «ستوري المنتجات» تحت البحث في رئيسية التطبيق (AppStories، من نسخة 1.0.13)
        'app_stories' => [
            'enabled' => false,
            'web' => null,              // الظهور في واجهة المتجر (null = مثل enabled، حفظ قديم)
            'product_ids' => [],        // المنتجات وحدها بالترتيب (حتى AppStories::MAX)
            'items' => null,            // الكل بالترتيب: {type product, id, short?} أو {type image, id, image, title, link_type, link_id, link_url} أو {type category, category_id, count, sort, title?}؛ null = المنتجات فقط (حفظ قديم)
            'seconds' => 6,             // كم ثانية يبقى المنتج مفتوحاً
        ],
        // «منتج الأسبوع» في رئيسية التطبيق (لوحة التحكم ← التطبيق: تحكم وإحصاءات)
        'app_week' => [
            'enabled' => false,
            'product_id' => null,       // أول منتج (للنسخ القديمة من التطبيق)
            'product_ids' => [],        // كل المنتجات بالترتيب (حتى 10) — التطبيق 0.11.54+ يمرّرها في البطاقة
            'title' => 'منتج الأسبوع',
            'note' => '',               // سطر قصير تحت الاسم (اختياري)
            'style' => 'classic',       // شكل البطاقة في المتجر والتطبيق (ProductWeek::STYLES: classic الأصلي، hero البطاقة الصفراء الكبيرة)
            'ends_at' => null,          // UTC — بعده تختفي البطاقة تلقائياً
            'timer' => true,            // عدّاد الوقت: false = بدون عدّاد ولا نهاية (البطاقة تبقى حتى إيقافها)
            'auto' => true,             // الشكل الأصفر بأكثر من منتج: البطاقة تتغير تلقائياً في الجوال والآيباد
            'seconds' => 3,             // كل كم ثانية تتغير (ProductWeek::SECONDS)
        ],
        // نافذة إعلانية عند فتح التطبيق
        'app_popup' => [
            'enabled' => false,
            'image' => '',              // من مكتبة الوسائط
            'link' => '',               // /p/.. /c/.. /b/.. /deals أو رابط كامل
            'button' => 'تسوّق الآن',
            'frequency' => 'once',      // once = مرة واحدة لكل إعلان | daily = مرة كل يوم | always = كل فتح
            'starts_at' => null,        // UTC
            'ends_at' => null,
            'version' => 1,             // يزيد مع كل حفظ (حتى يظهر الإعلان الجديد لمن رأى القديم)
        ],
        // إعدادات أخرى
        'features' => [
            'back_in_stock' => true,   // «أعلمني عند التوفر» للمنتجات النافدة في صفحة المنتج
            'reviews' => true,         // تقييمات ومراجعات المنتجات (للمشترين فقط، وبموافقة الإدارة)
            'low_stock' => true,       // عبارة «آخر قطعة / آخر 3 قطع» تحت المنتج عندما يقل المخزون
            'low_stock_max' => 5,      // تظهر العبارة عندما تكون الكمية هذا الرقم أو أقل (197)
            'questions' => true,       // أسئلة وأجوبة المنتجات (تظهر بعد رد المتجر)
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
                'min_order' => null,      // حد أدنى لقيمة المنتجات (د.ك)، null = بدون
                'courier_cost' => 3,      // أجرة المندوب على المتجر لكل طلب (لا تظهر للعميل) — DeliveryCost
            ],
            'countries' => [
                'SA' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null, 'min_order' => null],
                'AE' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null, 'min_order' => null],
                'QA' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null, 'min_order' => null],
                'OM' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-6 أيام عمل', 'free_over' => null, 'min_order' => null],
            ],
        ],
    ];

    /** أسماء الدول للشحن */
    public const COUNTRY_NAMES = ['KW' => 'الكويت', 'SA' => 'السعودية', 'AE' => 'الإمارات', 'QA' => 'قطر', 'OM' => 'عُمان'];

    /** نسخة في الذاكرة لكل طلب: كل إعداد يُقرأ من الكاش مرة واحدة فقط بدل 10–20 مرة في الصفحة */
    private static array $memo = [];

    /** يُستدعى عند بداية كل طلب (AppServiceProvider) حتى لا تبقى قيم قديمة بين الطلبات */
    public static function flushMemo(): void
    {
        self::$memo = [];
    }

    public function get(string $key): array
    {
        $saved = self::$memo[$key] ??= Cache::rememberForever("settings.{$key}", function () use ($key) {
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
        unset(self::$memo[$key]);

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
            'low_stock_max' => max(1, min(20, (int) ($this->get('features')['low_stock_max'] ?? 5))),
            // علامة «جديد» في التطبيق على صور هذه المنتجات (المتجر: data-nw في Seo)
            'new_products' => Catalog::newest(),
            'best_products' => Catalog::best(),   // و«الأكثر مبيعاً» (المتجر: data-bs)
            'store_name' => $store['name_ar'],
            'store_logo' => $store['logo'] ?: null,
            'contact_email' => $store['email'],
            'contact_phone' => $store['phone'],
            'login_enabled' => (bool) $accounts['login_enabled'],
            'register_enabled' => (bool) $accounts['register_enabled'],
            'reset_whatsapp' => app(WhatsApp::class)->otpReady(),
            'login_whatsapp' => app(WhatsApp::class)->loginReady(),
            'coupons_enabled' => (bool) ($this->get('coupons')['codes_enabled'] ?? true),
            // تنبيه خارج أوقات التوصيل (لتطبيق الجوال؛ الموقع يرسمه من الخادم في السلة/الدفع)
            'delivery_notice' => app(DeliveryHours::class)->state(),
            // رقم واتساب المتجر لتطبيق الجوال (رقم واتساب الفوتر، وإلا رقم المتجر؛ 8 أرقام = الكويت)
            'whatsapp' => $this->whatsappNumber(),
            'questions' => (bool) ($this->get('features')['questions'] ?? true),
            // الحد الأدنى للطلب لكل دولة (قيمة المنتجات قبل الخصم والتوصيل)، الدول بدون حد لا تظهر
            'min_order' => $this->minOrders(),
            'pickup' => $this->pickup(),
            'orders' => $this->orderOptions(),
            // تطبيق الجوال: التحديث الإجباري/الصيانة، والنافذة الإعلانية عند الفتح
            'app' => $this->appControl(),
            'app_popup' => $this->appPopup(),
        ];
    }

    /** ['KW' => 5.0, ...] للدول التي لها حد أدنى */
    public function minOrders(): array
    {
        $ship = $this->get('shipping');
        $out = [];
        foreach (array_keys(self::COUNTRY_NAMES) as $c) {
            $v = $c === 'KW' ? ($ship['kw']['min_order'] ?? null) : ($ship['countries'][$c]['min_order'] ?? null);
            if ($v !== null && $v !== '' && (float) $v > 0) {
                $out[$c] = round((float) $v, 3);
            }
        }

        return $out;
    }

    public function minOrder(string $country): ?float
    {
        return $this->minOrders()[$country] ?? null;
    }

    /** الاستلام من المحل إن كان مفعّلاً، وإلا null */
    public function pickup(): ?array
    {
        $p = $this->get('pickup');
        if (empty($p['enabled'])) {
            return null;
        }
        $countries = array_values(array_intersect(array_keys(self::COUNTRY_NAMES), (array) ($p['countries'] ?? ['KW'])));

        return $countries ? ['title' => (string) ($p['title'] ?: 'استلام من المحل'), 'address' => (string) $p['address'], 'hours' => (string) $p['hours'],
            'map_url' => (string) $p['map_url'], 'note' => (string) $p['note'], 'countries' => $countries] : null;
    }

    public function orderOptions(): array
    {
        $o = $this->get('orders');

        return ['customer_cancel' => (bool) $o['customer_cancel'], 'returns' => (bool) $o['returns_enabled'], 'returns_days' => max(1, (int) $o['returns_days'])];
    }

    /** شكل بطاقة العلامة في صفحة المنتج بالمتجر (0–4)، مستقل عن شكل التطبيق بعد أول اختيار */
    public function storeBrandStyle(): int
    {
        $a = $this->get('app_control');

        return max(0, min(4, (int) ($a['brand_style_web'] ?? $a['brand_style'] ?? 0)));
    }

    public function appControl(): array
    {
        $a = $this->get('app_control');
        $f = $this->get('footer');

        return [
            'min_version' => (string) $a['min_version'], 'latest_version' => (string) $a['latest_version'], 'update_message' => (string) $a['update_message'],
            'maintenance' => (bool) $a['maintenance'], 'maintenance_message' => (string) $a['maintenance_message'],
            'card_style' => max(0, min(12, (int) ($a['card_style'] ?? 0))),
            'font_style' => max(0, min(2, (int) ($a['font_style'] ?? 0))),
            'nav_style' => max(0, min(7, (int) ($a['nav_style'] ?? 0))),
            'cats_style' => max(0, min(6, (int) ($a['cats_style'] ?? 0))),
            'product_style' => max(0, min(3, (int) ($a['product_style'] ?? 0))),
            'brand_style' => max(0, min(4, (int) ($a['brand_style'] ?? 0))),
            'account_style' => in_array((int) ($a['account_style'] ?? 0), self::ACCOUNT_STYLES, true) ? (int) $a['account_style'] : 0,
            'auth_style' => in_array((int) ($a['auth_style'] ?? 0), self::AUTH_STYLES, true) ? (int) $a['auth_style'] : 0,
            'bar_style' => max(0, min(3, (int) ($a['bar_style'] ?? 0))),
            'card_gallery' => (bool) ($a['card_gallery'] ?? true),
            'suggest_style' => max(0, min(3, (int) ($a['suggest_style'] ?? 0))),
            // شريط الشحن أعلى الرئيسية في التطبيق (من 1.0.2) — نفس مفتاح المتجر appearance.ship_bar
            'ship_bar' => ShipBar::enabled(),
            'android_url' => (string) ($f['android_url'] ?? ''), 'ios_url' => (string) ($f['ios_url'] ?? ''),
        ];
    }

    /** النافذة الإعلانية إن كانت مفعّلة وضمن مدتها، وإلا null */
    public function appPopup(): ?array
    {
        $p = $this->get('app_popup');
        if (empty($p['enabled']) || empty($p['image'])) {
            return null;
        }
        $now = now();
        if ((! empty($p['starts_at']) && $now->lt(\Carbon\Carbon::parse($p['starts_at']))) || (! empty($p['ends_at']) && $now->gte(\Carbon\Carbon::parse($p['ends_at'])))) {
            return null;
        }
        $img = (string) $p['image'];

        return ['id' => (int) ($p['version'] ?? 1), 'image' => str_starts_with($img, 'http') ? $img : url('/'.ltrim($img, '/')),
            'link' => (string) $p['link'], 'button' => (string) $p['button'], 'frequency' => in_array($p['frequency'], ['once', 'daily', 'always'], true) ? $p['frequency'] : 'once'];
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

    /** رابط كامل لشعار المتجر (للبريد) على عنوان المتجر، أو null */
    public function logoUrl(bool $small = true): ?string
    {
        $store = $this->get('store');
        $path = $small ? ($store['logo_small'] ?: $store['logo']) : ($store['logo'] ?: $store['logo_small']);

        return $path ? SiteUrl::to($path) : null;
    }
}
