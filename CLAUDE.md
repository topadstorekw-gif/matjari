# ملاحظات المشروع

- المتجر الرئيسي (الإنتاج): **https://topadstore.com** (سيرفر aaPanel + OpenLiteSpeed + PHP 8.3).
  الدومين القديم new.topadstore.com لم يعد مستخدماً.
- مسار الموقع على السيرفر: /www/wwwroot/topadstore.com وفيه matjari-app/ و public_html/ بجانب بعض.
- التحديثات تُبنى بـ ./build.sh وتُرفع كـ zip، ثم «تحديث الآن» من لوحة التحكم لتشغيل الـ migrations.
- لا يوجد دومين مكتوب داخل الكود؛ الروابط تأتي من APP_URL في matjari-app/.env.

## ملخص حالة المشروع (12 ديسمبر 2026) — اقرأه أولاً
- **المستودعان:** المتجر `topadstorekw-gif/matjari` (خاص: Laravel + PHP 8.3 + MySQL، الواجهة HTML/JS في public/، لوحة التحكم dashboard)
  والتطبيق `topadstorekw-gif/AndroidApp` (**عام**: Flutter لأندرويد وآيفون، نفس API المتجر). المالك لا يبرمج ويطلب بالعربي.
- **آخر إصدار للتطبيق: 0.11.2+15** (commit a6362c6). IPA 0.11 و0.11.1 بُنيا؛ IPA 0.11.2 بدأ بناؤه (run 48966508513).
  **APK أندرويد لم يُبنَ منذ 0.10** — أول بناء يؤكد Firebase والمكتبات الجديدة (local_auth، image_picker، quick_actions…).
- **ما تم:** أساسيات المتجر والتطبيق حتى 0.10 (9 ميزات)، ثم 0.11 (16 ميزة: تنبيه نزول السعر، فلتر متقدم، وضع ليلي، إنجليزي، اختصارات الأيقونة،
  أسئلة المنتج، الاستلام من المحل، نافذة إعلانية، تحديث إجباري/صيانة، إحصاءات التطبيق، شاشة لا يوجد إنترنت، إلغاء الطلب، الإرجاع، الحجز المسبق،
  الحد الأدنى للطلب، مراقبة الموقع)، ثم 0.11.1 (شريط أمازون والتخفيضات بالوسط، العلامات تحت الأقسام، نسبة صورة المنتج، حركة زر السلة)،
  ثم 0.11.2 (خط Cairo، الشعار يملأ مربعه، زر إضافة أصفر أمازون 44).
- **نقطة البيع (SYSTEMPOS سابقاً):** مدموجة داخل لوحة التحكم (`/dashboard#pos/…`، زر «نقطة البيع» في الأعلى). **المراحل 1–8 كلها مكتملة** (بدون الصيانة — حُذفت). **عملاء المحل والآجل (pos_customers) منفصلون تماماً عن عملاء المتجر (customers)**: لا ربط ولا جلب بيانات بينهما + فواتير المحل في صفحة الطلبات (with_pos=1) + حقول نقطة البيع في محرر المنتجات — التفاصيل في docs/POS_README.md و docs/POS_API.md. **حُذف بطلب المالك:** الاستلام والتوصيل، المناديب، الوردية والدرج، صفحة الحسابات، تقرير Z والتقرير اليومي، ملصقات الرف، الأسعار بالجملة، عروض الأسعار، الحجز والعربون، الشحنات القادمة، اقتراح الطلب، الجرد (جداوله حُذفت) — كل فاتورة `kind=sale` فقط. **كل التقارير في «تقارير الشركة»** (`#pos/reports/…`، js/pos/reports.js: نظرة عامة/اليوم/الأرباح/المنتجات/الفواتير/رأس المال/الرقابة). **يحتاج «تحديث الآن»** (migrations systempos_phase5 و systempos_phase7 و remove_repairs_split_customers و pos_cleanup_orders_shifts و drop_pos_price و pos_serials_cleanup و drop_pos_stock_counts). **سعر المحل = سعر المتجر** (لا pos_price). **التحرير السريع** للمنتج من أيقونة القلم في قائمة المنتجات (PATCH admin/products/{id}/quick). **شاشة البيع:** جميع المنتجات + فلتر العلامة التجارية، و«الدفع عند الاستلام» (method `cod` = الفاتورة مستحقة على العميل حتى التحصيل). **فواتير المحل:** ربح كل فاتورة، تحديد/تحديد الكل بمجموع المبيعات والأرباح، فلاتر مدفوعة/مستحقة/عند الاستلام، وحذف نهائي للمالك (DELETE sales/{id}). **الأرباح لا تشمل رسوم الشحن/التوصيل.** **الأرقام التسلسلية/IMEI:** يُقبل أي رقم عند البيع، وتنحذف من pos_serials عند الإلغاء/الحذف/المرتجع (`Sales::releaseSerials`؛ المستلمة من شراء ترجع للمخزون) + migration pos_serials_cleanup.
- **المتجر:** آخر دفعة 92c394b (migration 2026_12_25_000001_questions_returns_preorder، اختبارات 80/80 ناجحة).
  **على المالك رفع التحديث والضغط «تحديث الآن»** وإلا لا تعمل الأسئلة/الإرجاع/الحجز المسبق.
- **قواعد العمل:** الرد بالعربي ببساطة؛ لا APK/IPA إلا بطلب صريح (commit + push فقط)؛ مع كل تحديث مدخل في أول `resources/changelog.json`
  (type app, version, built:false, ask, commit) ورفع الإصدار في `pubspec.yaml` و`Push.version` وذكره في الـ commit؛ `flutter analyze` نظيف ثم
  `dart format -l 120 lib`؛ أي نص جديد داخل `tr()` مع ترجمته في `i18n_en.dart`؛ لا `const` مع `AppColors` ولا `Colors.white` كخلفية
  (`card/soft/border`، و`onAccent` فوق الأصفر)؛ **لا تأخذ صور شاشة (طلب المالك 15 ديسمبر) — عدّل مباشرة وأبلغه بالنص فقط**؛ لا تطلب أسراراً في المحادثة.
- **قرارات:** الترجمة بمفتاح عربي؛ رسائل الخادم عربية (يُرسل Accept-Language)؛ المحافظات تُرسل بالعربي؛ تغيير الوضع/اللغة يعيد بناء كل الشاشات؛
  صور المنتجات على خلفية بيضاء حتى في الليلي؛ زر السلة بدون أرقام وبدون أخضر؛ AppGate يعيد الفحص كل 5 دقائق عند الرجوع.
- **معلّق / لم يُطلب بعد:** بناء APK؛ رؤوس `X-App-Version`/`X-Device-Model`/`X-OS-Version` مع POST /api/orders (قسم «مصدر الطلب» أدناه)؛
  ntfy (secret NTFY_TOPIC)؛ تجربة الإشعارات على جهاز؛ حساب Apple Developer ومتطلبات App Store؛ مقترحات 200–266
  (المنصوح بها: 200، 204، 207، 208، 218، 222، 225، 227، 230، 244، 247، 249، 254، 255، 259، 262)؛ في الموقع: وضع ليلي، إنجليزي، نافذة إعلانية، بريد نزول السعر.
- **أدوات:** البناء `gh api -X POST repos/topadstorekw-gif/AndroidApp/actions/workflows/build-ipa.yml/dispatches -f ref=main` (أو build-apk.yml)
  ثم المتابعة وإعطاء المالك رابط صفحة التشغيل (Artifacts: topad-ipa / topad-apk، الآيفون يُثبَّت بـ Sideloadly). الرفع: `git -c push.negotiate=true push -q origin main`.
  اختبارات المتجر: `mariadbd --user=mysql &` ثم `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=mj_test DB_USERNAME=mj DB_PASSWORD=mj php vendor/bin/phpunit`.

## آخر التحديثات (للمحادثات الجديدة)
- قوالب صفحات المتجر في resources/pages/ (تُخدم عبر Laravel)، والجافاسكربت والـCSS في public/.
- دخول لوحة التحكم: رمز تحقق على بريد المدير عند جهاز جديد (admin_devices)، ورابط دخول سري يغيّره المالك
  من الإعدادات (AdminGate؛ /admin يعمل فقط إن لم يُفعَّل الرابط السري). تغيير اسم المستخدم وكلمة المرور من الإعدادات.
- روابط نظيفة بدون .html (/account /cart /checkout /order /search /brands /dashboard).
- أرقام الطلبات 6 أرقام عشوائية (App\Services\OrderNumber) وتقبل الأرقام القديمة M-xxxx.
- «عرض المزيد» في بطاقة الأقسام → /h/{section}/{card}.
- SEO: App\Services\Seo + Middleware StoreSeo + صفحة «SEO ومحركات البحث» في اللوحة، وحقول SEO للأقسام والعلامات.
- التقييمات: جدول reviews، يقيّم فقط من لديه طلب «مكتمل» فيه المنتج، تقييم واحد لكل عميل/منتج، تُنشر بعد موافقة
  المدير (لوحة التحكم ← التقييمات)، رد المتجر، Review schema. الملفات: App\Services\Reviews,
  StoreReviewController, Admin\ReviewController, public/js/product-reviews.js, public/js/dashboard-reviews.js.
- المستخدم لا يبرمج: الرد بالعربي، بدون صور شاشة، zip فقط عند الطلب («ارسله zip»)، commit + push بعد كل ميزة.
- تتبع نشاط العملاء + حظر IP: جداول activity_visits / activity_logs / ip_blocks. App\Services\Activity (log/logSearch/touch/
  closeIdle/prune، كوكي الزائر mj_vid)، App\Services\ClientIp (IP آمن: CF-Connecting-IP فقط من شبكة Cloudflare، و
  X-Forwarded-For فقط من TRUSTED_PROXIES في .env)، App\Services\IpBlocks، Middleware BlockIps + TrackActivity (مجموعة web).
  أحداث السلة من cart.js → POST /api/track (TrackController). اللوحة: Admin\ActivityController + public/js/dashboard-activity.js
  (قسم مباشر أسفل الرئيسية يتحدث كل 10 ثوانٍ + صفحة «تتبع النشاط»). الاحتفاظ افتراضياً 90 يوماً (activity:prune كل ساعة
  + تنظيف تلقائي عند فتح اللوحة). المتصفحات الآلية (Headless/bots) لا تُسجَّل إلا أحداث الدخول والأمان.
- مهم: throttle بدون اسم في Laravel يشترك بعدّاد واحد لكل IP؛ المسارات الكثيفة (search, track, blocks…) لها بادئة خاصة
  مثل throttle:120,1,search حتى لا تمنع الدخول/الطلب.
- إشعارات تطبيق الجوال (Firebase FCM HTTP v1، بدون مكتبات): جداول app_devices / app_notifications، App\Services\AppPush
  (توقيع JWT بحساب الخدمة، إرسال Http::pool دفعات 100، حذف الرموز UNREGISTERED، runDue للمجدولة: cron app-push:due كل دقيقة
  أو تلقائياً عند فتح التطبيق/اللوحة). إعدادات app_push في Settings (حساب الخدمة مشفّر + إعدادات أندرويد/آيفون من الملفات).
  التطبيق: GET /api/app/config و POST /api/app/devices (AppDeviceController). اللوحة: Admin\AppPushController +
  public/js/dashboard-apppush.js (صفحة «إشعارات التطبيق» للمالك والمدير). إشعار حالة الطلب في OrderNotifier (عند «إشعار العميل»).
  اختبارات: tests/Feature/AppPushTest.php (تحتاج MySQL: DB_CONNECTION=mysql …).
- تطبيق الجوال — تذكير السلة المتروكة و«أعلمني عند التوفر» بالإشعار: migration app_cart_and_stock_alerts (app_devices.cart_count/cart_total/
  cart_names/cart_updated_at/cart_reminded_at + جدول app_stock_alerts device_id/product_id). POST api/app/cart {token, count, total, names[]} (التطبيق
  يرسلها عند تغيّر السلة؛ count=0 يمسح)، AppPush::runCartReminders (من runDue كل دقيقة: سلة لم تتغير منذ cart_hours ولم يمر عليها 3 أيام، إشعار
  واحد لكل سلة، 10ص–10م بتوقيت الكويت فقط، الرابط /cart). POST api/app/stock-alert {token, product_id} ← AppPush::stockAlerts من StockAlerts::later
  (إشعار واحد ثم يُحذف). إعدادات app_push: cart_reminder, cart_hours, cart_title, cart_body ({count} {items}), stock_push — في صفحة «إشعارات التطبيق».
  settings/public.whatsapp = رقم واتساب المتجر (أرقام بمفتاح الدولة) لزر واتساب في التطبيق. اختبارات في AppPushTest.
- تطبيق الجوال (Flutter، أندرويد وآيفون) في مستودع منفصل `topadstorekw-gif/AndroidApp` وله ملف CLAUDE.md فيه حالته.
  يستخدم نفس الـ API. أي تغيير في استجابات /api/* (المنتجات، الحساب، الطلبات، التقييمات، app/*) يؤثر على التطبيق.
- حالة الإشعارات (ديسمبر 2026): الكود جاهز ومختبَر بـ Firebase وهمي، ولم يُفعَّل على السيرفر بعد. المطلوب من المالك:
  «تحديث الآن» (migration app_push)، مشروع Firebase، تطبيق أندرويد `com.topadstore.app` + ملف حساب الخدمة في
  لوحة التحكم ← إشعارات التطبيق. آيفون (`com.topadstore.topad`) بعد حساب Apple Developer + مفتاح APNs.
- واتساب عبر Evolution API (مجاني، Docker على سيرفر المتجر، الإصدار v2.3.8 لأن 2.4 يطلب ترخيصاً): provider=evolution في
  Settings notifications (evo_url, evo_key مشفّر, evo_instance=topad). App\Services\WhatsApp (evo/evoState/evoConnect/evoLogout،
  الإرسال POST message/sendText/{instance} {number,text} برأس apikey). مسارات: admin/notifications/evolution (+ /connect /logout).
  الربط بـ QR من لوحة التحكم ← الإشعارات. طريقة التركيب (docker-compose) في INSTALL.md. اختبار: tests/Feature/WhatsAppEvolutionTest.php.
- استعادة كلمة المرور عبر واتساب: في «نسيت كلمة المرور» (main.js forgotPanel/codePanel) تبويب واتساب يظهر إذا
  settings/public.reset_whatsapp (customer_accounts.reset_whatsapp + واتساب مضبوط؛ Meta يحتاج meta_tpl_otp). POST account/forgot-phone
  (رمز 6 أرقام مشفّر في الكاش 10 دقائق، طلب كل 60 ثانية للرقم و5/30 دقيقة لكل IP، رد عام لا يكشف وجود الحساب) ثم
  account/forgot-phone/verify (5 محاولات) ← نفس جلسة customer_reset ← account/reset (بدون دخول تلقائي: رسالة «سجّل دخولك» في تبويب الدخول). نص الرسالة tpl_otp. اختبار PasswordResetWhatsAppTest.
- تطبيق إدارة المتجر على الآيفون (Flutter) في مستودع `topadstorekw-gif/ControlAppAdmin` (Bundle ID `com.topadstore.admin`).
  الواجهات: routes/mobile.php تحت /api/mobile (مجموعة api: بدون جلسة/CSRF، توكن Bearer أو X-Admin-Token). كل واجهات لوحة الويب
  نُقلت إلى routes/admin.php وتُحمَّل مرتين: /api/admin/* (الويب) و /api/mobile/admin/* (التطبيق، Middleware mobile.auth يضع المدير
  على حارس admin فتعمل admin.role كما هي). جدول admin_app_sessions (توكن sha256، رمز APNs، تفضيلات الإشعارات). الدخول
  App\Http\Controllers\Mobile\AuthController (نفس القفل/الرابط السري/رمز البريد؛ trust_token يُحفظ في admin_devices).
  App\Http\Controllers\Mobile\AppController: dashboard, sync, device, push/test, apns (المالك), products/{id}/stock, store-status.
  إشعارات الآيفون: App\Services\Apns (APNs مباشرة HTTP/2 + JWT ES256، مفتاح .p8 في Settings apns مشفّر أو APNS_* في .env).
  الأحداث: order_new (OrderNotifier admin_new)، order_status/order_updated (Admin\OrderController، لا تصل لمن قام بالإجراء)،
  low_stock (OrderStock عند عبور حد التنبيه)، review_new (StoreReviewController). اختبار: tests/Feature/MobileApiTest.php.
- Google Merchant Center (تسوق جوجل): App\Services\Merchant — ملف المنتجات /feeds/google.xml (كاش 30 دقيقة، يُمسح عند تعديل
  المنتجات/الشحن/الإعدادات؛ يستبعد المخفي وبدون صورة/سعر؛ الشحن للكويت فقط في الملف)، وفي Schema المنتج: shippingDetails (من إعدادات
  الشحن، المدة تُستخرج من نص eta) + hasMerchantReturnPolicy + StrikethroughPrice للخصم. إعدادات Settings «merchant» (feed_enabled,
  returns_*, handling_min/max) من صفحة «SEO ومحركات البحث» ← قسم تسوق جوجل (PUT admin/seo/merchant). اختبار MerchantFeedTest.
- صفحة Bio (روابط بايو إنستغرام) على /links — مربوطة بلوحة التحكم ← الإعدادات ← تبويب «صفحة Bio» (وفي القائمة الجانبية تحت التسويق).
  الإعدادات في Settings «bio» (الاسم/الشعار/الوصف/علامة التوثيق/زر اللغة، المزايا حتى 4، زر تسوّق الآن + رابطه + صور المنتجات حتى 4،
  أزرار التواصل حتى 12 بأنواع: whatsapp phone location instagram snapchat tiktok x youtube facebook email link — مع الترتيب والإيقاف،
  تطبيق المتجر: روابط App Store/Google Play + أيقونة، نص التذييل؛ وكل نص له نسخة _en). الحقول الفارغة: الاسم والشعار من إعدادات المتجر،
  واتساب/الاتصال من رقم المتجر، والحسابات من الفوتر؛ الزر بدون قيمة صالحة لا يظهر. App\Services\BioPage (الأنواع، الروابط، config للصفحة)،
  App\Http\Controllers\BioController (يحقن window.LINKS_CONFIG في resources/pages/links.html؛ الصفحة المتوقفة تحوّل للرئيسية، و?preview=1
  للمدير)، Admin\BioController: GET/PUT admin/bio (الحفظ للمالك والمدير) + POST admin/bio/preview (معاينة مباشرة بدون حفظ عبر postMessage).
  الواجهة: public/js/links.js + public/css/links.css، واللوحة: public/js/dashboard-bio.js (+ قسم #bio في dashboard.html؛ ترتيب الأزرار بالسحب من مقبض .bio-drag بأحداث pointer للماوس واللمس، أو بالأسهم). «links» محجوز في
  AdminGate. اختبار BioPageTest. لم تُضف migrations (الإعدادات في جدول settings).
- فواتير PDF: مكتبة mpdf/mpdf (عربي RTL، خط Tajawal في resources/fonts؛ build.sh يحذف ttfonts/tests/utils من المكتبة ~90MB).
  App\Services\InvoicePdf (render/html/filename؛ الصور من public فقط وwebp يُحوّل PNG) + القالب resources/views/invoice-pdf.blade.php
  (بيانات OrderController::present). العميل: GET /api/orders/invoice.pdf?n=&k=[&download=1] (نفس مفتاح رابط الطلب؛ أزرار في صفحة الطلب
  أسفل الفاتورة وفي «طلباتي» invoice_pdf_url). المدير/التطبيق: GET admin/orders/{id}/invoice.pdf (زر «طباعة الفاتورة» بإطار مخفي على الكمبيوتر،
  وفتح تبويب على الجوال + «تحميل PDF»). مرفق تلقائي في بريد placed/updated/admin_new (OrderEmail::attachments؛ يُرسل بدونه عند الخطأ).
  واتساب: بعد رسالة تأكيد الطلب يُرسل الملف (WhatsApp::sendDocument — Evolution message/sendMedia أو UltraMsg messages/document؛ Meta لا)، خيار
  notifications.customer_invoice. صور webp تُحوّل PNG مصغّرة (GD أو Imagick)؛ InvoicePdf::problems() يظهر كتحذير في صفحة الطلب باللوحة. اختبار InvoicePdfTest.
- تتبع الطلب + انتهاء رابط الطلب: صفحة /track (resources/pages/track.html + public/js/track.js، رابط «تتبع طلبك» أول عمود «دعنا نساعدك» في الفوتر،
  إيقافه من الفوتر footer.show_track؛ حقل الجوال برمز الدولة .phone-field[data-ship-only] يعرض دول الشحن المفعّلة فقط عبر limitTo في main.js، أو «البريد بدلاً من الجوال»). App\Http\Controllers\OrderTrackController: POST api/track-order/lookup {order, contact} (رقم الطلب + الجوال
  بآخر الأرقام أو البريد/بريد حساب صاحبه، الخاطئة 10/15 دقيقة لكل IP)، send {contact} (رمز 6 أرقام: واتساب لرقم الطلب نفسه tpl_track — Meta يستخدم
  meta_tpl_otp — أو بريد StoreEmail code؛ مرة/60ث للجهة و5/30د لكل IP؛ رد عام)، verify {contact, code} (5 محاولات) ← قائمة الطلبات.
  App\Services\OrderAccess: رابط /order?n=&k= وفاتورته يعملان 24 ساعة فقط، بعدها: صاحب الطلب المسجّل، أو المدير، أو إذن جلسة 12 ساعة بعد التتبع؛
  وإلا orders/view ← 403 error.code=order_link_expired (صفحة الطلب تعرض بوابة: الجوال/البريد أو تسجيل الدخول أو /track)، وinvoice.pdf يحوّل لصفحة الطلب.
  اختبار OrderTrackTest. بدون migrations.
- الكوبونات والعروض: migration extend_coupons (title, note, is_auto, free_shipping, applies_to all|products|categories|brands، target_ids/exclude_ids json،
  exclude_sale, countries json, customer_scope all|registered|new, min_items؛ وأوقف الكوبونات التجريبية SALE10/WELCOME5/FREESHIP). App\Services\Coupons
  (lines/evaluate/bestAuto/label/present — نفس الحساب في السلة والطلب؛ الأقسام تشمل الفروع؛ النسبة على مجموع المنتجات المشمولة مع max_discount؛
  «عميل جديد» و per_customer_limit بالحساب أو الجوال أو البريد؛ الدولة تُفحص فقط عند معرفتها). خصم واحد لكل طلب: الكود المكتوب أولاً وإلا أفضل عرض تلقائي.
  Settings «coupons» (codes_enabled = خانة الكود في السلة، offers_enabled) و settings/public.coupons_enabled. الواجهة: POST /api/cart/discount
  (CartDiscountController؛ throttle discount، الأكواد الخاطئة 15/10د لكل IP) من cart-page.js و checkout.js (لا أكواد مكتوبة في الجافاسكربت).
  OrderController::store يعيد التحقق داخل المعاملة مع قفل الكوبون؛ orders.coupon_code = الكود أو اسم العرض التلقائي. اللوحة: Admin\CouponController
  (admin/coupons + products picker + settings؛ التعديل للمالك والمدير؛ التواريخ بتوقيت الكويت تُحفظ UTC) + public/js/dashboard-coupons.js
  (قسم #coupons: تبويبات الحالة، إحصاءات الاستخدام من الطلبات، نسخة مكررة). اختبار CouponsTest.
- تنبيه خارج أوقات عمل التوصيل: Settings «delivery_hours» (enabled, from, to بصيغة H:i بتوقيت الكويت ويمكن أن تعبر منتصف الليل — الافتراضي 23:00←14:00،
  message مع {from} {to}، countries فارغة = الكل، show_cart, show_checkout). App\Services\DeliveryHours (inWindow/secondsToFlip/state/banner):
  StoreHomeController::private يحقن div#dhNotice بعد .crumbs في cart/checkout (من الخادم بدون وميض؛ data-active/data-flip/data-countries)،
  و main.js يطبّق الدولة (sessionStorage cart-country أو window.DeliveryNotice.setCountry من checkout.js) ويقلب الظهور عند انتهاء الفترة.
  اللوحة: الإعدادات ← الشحن ← بطاقة #dhCard (ضمن حفظ الإعدادات العام، PUT admin/settings delivery_hours اختياري). اختبار DeliveryHoursTest. بدون migrations.
  تطبيق الجوال يقرأ الحالة من settings/public.delivery_notice (= DeliveryHours::state: enabled, active, flip_in, message, countries, show_cart, show_checkout).
- سلايدر الصفحة الرئيسية: Settings «slider» {enabled, autoplay, interval 3-15, slides حتى 10: [{id, active, alt, image:{desktop مطلوبة, tablet?, mobile?: {url,w,h}},
  link_type none|category|product|brand|url, link_id, link_url, new_tab}]}. المقاسات المقترحة HomeSlider::SIZES: كمبيوتر 1600×500، تابلت 1200×450، جوال 800×400
  (نفس نسب الإطار في CSS؛ الجوال/التابلت: بعرض الشاشة كاملاً بلا حواف، ملاصق للناف بار وللقسم تحته، النقاط فوق الصورة). App\Services\HomeSlider (slides/href/html/preloads/publicData): StoreHomeController::home يرسم السلايدر من الخادم أول main.home
  (<picture> لكل شاشة، أول صورة fetchpriority=high + preload لكل شاشة بعد وسم viewport، الباقي lazy؛ الشريحة بدون صورة جوال/تابلت data-fit-* تُعرض كاملة بلا قص؛
  الصورة المحذوفة أو الرابط المخفي يُتجاهل). public/js/slider.js (scroll-snap أصلي + أسهم/نقاط/لوحة مفاتيح/سحب بالماوس/تشغيل تلقائي يتوقف عند المرور/اللمس/الخروج من الشاشة)
  + CSS .hs* في style.css. /api/home فيه slider للتطبيق. اللوحة: واجهة المتجر ← بطاقة #slForm أعلاها (+ «البنرات والسلايدر» في القائمة) public/js/dashboard-slider.js،
  Admin\SliderController GET/PUT admin/slider (الحفظ للمالك والمدير، كل تغيير يُحفظ فوراً) + GET admin/slider/products. الصور من مكتبة الوسائط. الحركة effect: slide|fade|zoom|parallax|cube|cards (HomeSlider::EFFECTS؛ data-effect على .hs، slider.js يضع --p/--a/--o لكل شريحة
  والحركة في CSS على <picture>؛ reduced-motion = slide) + ظل أسفل السلايدر للجوال/التابلت shadow {enabled, strength 0-100, color #hex} → HomeSlider::shadowCss
  في --hs-sh (نفس الحساب في dashboard-slider.js للمعاينة الحية .sl-demo). الحقلان اختياريان في PUT (يبقيان إن لم يُرسلا). /api/home slider.effect، ولكل شريحة fit {tablet, mobile} (صورة احتياطية تُعرض كاملة في التطبيق). اختبار HomeSliderTest. بدون migrations.
- بطاقات الأقسام في الرئيسية: بلوكات «بطاقات الأقسام» المتتالية تُدمج في صف واحد (.acr واحد)، و home.js يضع data-n (عدد البطاقات حتى 4) على .acr، و3 بطاقات = 3 أعمدة على الكمبيوتر والتابلت (عمودان على الجوال).
- ✅ شكل بطاقات الأقسام (بدون migration): config.style في home_sections لكل بلوك بطاقات — HomeSectionController::CARD_STYLES classic|soft|circles|dark|pastel|feature (cardStyle؛ الافتراضي classic = التصميم الأصلي). POST admin/home-sections/{id} ‏style اختياري (بدونه يبقى السابق)، present و /api/home ‏sections[].style. المتجر: home.js يضيف st-<style> على كل .ac (البلوكات المدموجة يبقى لكل بطاقة شكلها) + CSS .st-* في style.css. اللوحة: «شكل البطاقات» #ccStyles بمعاينات مصغّرة .cs-prev في نافذة بطاقات الأقسام (dashboard-home.js). اختبار HomeCardStylesTest. التطبيق لا يستخدم style بعد.
- ✅ شكل بطاقات المنتجات لأقسام المنتجات في الرئيسية (بدون migration): config.style في home_sections (type=products) — HomeSectionController::PRODUCT_STYLES (21: classic الأصلي + clean circle fab dark tag band row tall shelf mini polaroid ovbtn orange navy top price overlay sticker pastel line؛ productStyle — في 15 ديسمبر استُبدلت lift outline float sheet gray ticket بستة جديدة). POST admin/home-sections(/{id}) ‏style اختياري (بدونه يبقى السابق)، present و /api/home ‏sections[].style. المتجر: Catalog.row(…, style) في products.js يضيف ps-<style> على .prow + CSS .ps-* في style.css. اللوحة: «شكل بطاقات المنتجات» #hsStyles في نافذة قسم المنتجات (صور معاينة كبيرة public/images/ps/<style>.webp ‏480×468 لبطاقتين، 3 أعمدة/2/عمود واحد على الجوال). اختبار HomeProductStylesTest. التطبيق لا يستخدم style بعد. **صفوف أسفل صفحة المنتج** (Settings product_page.blocks[].style، PUT admin/product-page ‏style اختياري — بدونه يبقى شكل الصف بنفس id؛ GET api/products/{id}/blocks ‏blocks[].style ← product-page.js Catalog.row): زر .pp-style لكل صف في dashboard-product-page.js يفتح نافذة #ppStyleDlg (window.ProductStyles من dashboard-home.js). اختبار ProductPageStylesTest.
- ✅ **الوضع الليلي للمتجر** (بدون migration): Settings «appearance».dark_mode (افتراضي true) — لوحة التحكم ← واجهة المتجر ← بطاقة #dkCard (GET/PUT admin/appearance، الحفظ للمالك والمدير). Seo::darkTags (من Seo::finish لكل صفحات المتجر) يضيف `<meta name="color-scheme" content="light dark">` + `/css/dark.css` (و links-dark.css لصفحة Bio) بـ media="screen and (prefers-color-scheme: dark)" — يتبع جهاز العميل تلقائياً، والطباعة تبقى فاتحة. **dark.css و links-dark.css مُولَّدان** من style.css و links.css بـ App\Support\DarkCss (الخلفيات الفاتحة ← داكنة، النص الغامق ← فاتح، الأزرار الزاهية تبقى، مربعات الصور البيضاء ← رمادي فاتح DarkCss::TILE #d5d9de والصور فيها بـ multiply في dark-extra) + إصلاحات يدوية في resources/dark/*.css: **بعد أي تعديل في style.css أو links.css شغّل `php artisan store:dark-css`** (اختبار DarkModeTest يفشل إن نُسي). **السعر السابق:** appearance.old_price (افتراضي true، بطاقة #opCard تحت #dkCard، PUT admin/appearance ‏{old_price} — الحقل غير المرسل يبقى) — عند false يضيف Seo::oldPriceTag ‏`<style id="noOldPrice">` يخفي .pc-old .pd-old .ci-price s .dl-prices s .sr-side s (نسبة الخصم تبقى؛ الـ API والتطبيق لم يتغيرا).
- الشحن ورقم التتبع: migration add_shipment_to_orders (orders.shipping_carrier courier|dhl|aramex|arabex|fedex|other، shipping_carrier_name لـ other،
  tracking_number، tracking_url يدوي). App\Services\Shipment (CARRIERS بروابط تتبع {n} — ارابكس وother بدون رابط تلقائي فيُلصق الرابط يدوياً؛ present/text/options).
  OrderController::present → shipment (صفحة الطلب «تم الطلب بنجاح» #odShip + الفاتورة على الصفحة invShipViaBox، الفاتورة PDF، البريد order.blade/order-text،
  تتبع /track ‏summary.shipment، حسابي account/orders و orders/{n}). اللوحة: بطاقة #orShipForm في صفحة الطلب (PUT admin/orders/{id}/shipment {shipment|null, notify})،
  و POST admin/orders/{id}/status يقبل shipment عند shipped. واتساب: متغير {tracking} ويُضاف تلقائياً قبل {note} في رسالة حالة «تم الشحن»؛ إشعار التطبيق يذكر الشركة ورقم التتبع.
  اختبار ShipmentTest. يحتاج «تحديث الآن».
- **سجل التحديثات (مهم لكل محادثة):** لوحة التحكم ← «سجل التحديثات» (#changelog، public/js/dashboard-changelog.js، Admin\ChangelogController ← GET admin/changelog)
  يقرأ resources/changelog.json. **مع كل تحديث للمتجر أو للتطبيق أضف مدخلاً في أول entries**: {id, date YYYY-MM-DD, type store|app, version (للتطبيق),
  title, items[] (بلغة بسيطة للمالك), migration (true إذا يحتاج «تحديث الآن»), needs?, built (للتطبيق: false حتى تُبنى النسخة ثم true), ask (للتطبيق: نص الطلب
  الجاهز لبناء النسخة)، commit}. الأحدث أولاً (اختبار ChangelogTest يتحقق). تحديثات التطبيق تُكتب هنا أيضاً (في مستودع المتجر) لأن المالك يراها في اللوحة.
- دفعة ديسمبر 2026 (migration questions_returns_preorder):
  أسئلة المنتجات: جدول product_questions، ProductQuestionController (GET/POST api/products/{id}/questions، السؤال للعميل المسجّل، 5 أسئلة معلقة كحد)،
  Admin\QuestionController + public/js/dashboard-questions.js (#questions)، public/js/product-questions.js في صفحة المنتج، features.questions.
  الإلغاء والإرجاع: App\Services\OrderRequests (الإلغاء في new|on_hold يرجع المخزون؛ الإرجاع بعد completed خلال orders.returns_days، طلب نشط واحد، 3 صور
  عبر ImageUploader 'returns')، OrderActionsController (GET orders/reasons، POST orders/cancel و orders/return بمفتاح الطلب n/k)، present() فيه
  can_cancel/can_return/return_until/returns/cancel_reason/source. اللوحة Admin\ReturnController + dashboard-returns.js (#returns + إعدادات orders).
  الاستلام من المحل: Settings pickup (ShippingController::calculate يضيف خيار id=pickup بسعر 0؛ الطلب بـ delivery=pickup بدون عنوان، address.pickup=true).
  الحد الأدنى: shipping.kw.min_order / countries.*.min_order ← Settings::minOrder، الطلب يفشل بـ code=min_order، settings/public.min_order.
  الحجز المسبق: products.preorder/preorder_note، order_items.preorder (لا يُخصم/يُرجع مخزون: OrderStock::ofOrder)، Catalog::preorderCol() في قوائم المنتجات.
  التطبيق: orders.source (android|ios من رأس X-App-Platform) و app_device_id (device_token)، app_favorites + POST app/favorites {token, ids} و AppPush::runPriceDrops
  (نزول ≥1%، 10ص–10م، app_push.price_drop)، Settings app_control (min/latest_version, maintenance) و app_popup ← settings/public.app و app_popup،
  Admin\AppManageController (admin/app-manage + control/popup/stats) + dashboard-appmanage.js (#appmanage). اختبار OrderRequestsTest.
  مراقبة الموقع: .github/workflows/uptime.yml في مستودع التطبيق العام (كل 10 دقائق على /api/health، الفشل = بريد GitHub، ntfy اختياري بسر NTFY_TOPIC).
- مصدر الطلب وتفاصيل العميل (migration add_origin_to_orders: orders.channel, client_ip, client_meta json): App\Services\TrafficSource (القنوات google google_ads bing
  tiktok instagram facebook snapchat whatsapp x youtube telegram email bio app referral direct… من utm_* / gclid / ttclid / fbclid / ScCid / Referer / المتصفح الداخلي)،
  Middleware CaptureSource (مجموعة web، صفحات HTML فقط) يحفظ كوكي mj_src 30 يوماً مع first (أول قناة)؛ App\Services\UserAgent (الجهاز/النظام/المتصفح/المتصفح الداخلي)،
  ClientIp::country (CF-IPCountry من Cloudflare فقط). App\Services\OrderOrigin::capture في OrderController::store (التطبيق: channel=app + رؤوس X-App-Version
  X-Device-Model X-OS-Version) و present() ← admin orders/{id} ‏order.origin (كامل للمالك والمدير؛ الموظف: platform/channel فقط). قائمة الطلبات: channel_label، فلتر
  ?channel= (android|ios|قناة)، channels (آخر 30 يوماً)، q=IP. اللوحة: بطاقة #orOrigin + #orChannel في dashboard-orders.js. واتساب غالباً بدون Referer ← «مباشر»
  إلا مع ?utm_source=whatsapp. اختبار OrderOriginTest.
- **نقطة البيع والمخزون (داخل لوحة التحكم، المراحل 1–4 مكتملة):** القسم #pos في dashboard.html + public/js/dashboard-pos.js (محمّل صغير: القائمة والتوجيه
  `#pos/<صفحة>/<id>` وتحميل public/css/pos.css و public/js/pos/*.js عند أول فتح فقط). لا توجد صفحة /systempos (تحوّل إلى #pos/sell) ولا مجلد SYSTEMPOS.
  المنتجات تُدار من صفحة منتجات اللوحة. الخطة docs/POS_PLAN.md، التقدّم docs/POS_README.md، الواجهات docs/POS_API.md
  (routes/systempos.php تحت admin/systempos ← /api/admin/systempos و /api/mobile/admin/systempos).
  migration systempos_phase1: products.in_dashboard/is_service، product_variants.barcode، جداول pos_* (موردين، مشتريات، دفعات، حركات مخزون، جرد، سجل أسعار).
  App\Services\Systempos\Inventory (log/receive بمتوسط التكلفة/setQty/value). كل تغيير مخزون (طلبات المتجر/التطبيق/اللوحة) يُسجَّل في pos_stock_movements.
  products.is_visible=false = للمحل فقط (210)، in_dashboard=false = لا يظهر في لوحة التحكم (211). اختبار SystemposTest.
  المرحلة 2 (migration systempos_phase2): pos_accounts + pos_ledger (Money)، pos_expenses/categories، order_items.unit_cost، orders.delivery_cost؛ Reports/Export؛
  الإعدادات في Settings «systempos» (PosConfig). المرحلة 3 (systempos_phase3): pos_sales/items/payments، pos_customers، pos_users/sessions (PIN برأس X-POS-User،
  Middleware PosCashier)، pos_activity؛ Sales::complete، إيصال /r/{key}. الواجهة: js/pos/core.js قابل للتوسيع (window.POS.view/nav/hooks) + money.js reports.js
  sell.js sales.js stock.js extras.js. Inventory::LATEST = آخر جدول موجود ('pos_serials'). اختبار SystemposSellTest.
  المرحلة 4: **حُذفت كلها بطلب المالك** (migration 2027_01_02_000001_pos_cleanup_orders_shifts يحذف أعمدتها وجداولها، يرجع المحجوز للمخزون ويلغي الطلبات المفتوحة، ويحذف pos_shifts و pos_couriers و pos_price_batches). اختبار SystemposOrdersTest (فواتير المحل مع طلبات المتجر فقط).
  المرحلة 5 (systempos_phase5): (صفحتا الشحنات القادمة واقتراح الطلب حُذفتا) أوامر الشراء ordered + PDF /po/{key}، pos_serials (Serial/IMEI)، الضمان، تاريخ الانتهاء، شبكة المقاسات، الجرد المفاجئ — StockController، js/pos/stock.js، اختبار SystemposStockTest.
  المرحلة 6: reports/control (الكاشيرية، الملغاة، أقل من السعر/التكلفة) — تبويب «الرقابة» في «تقارير الشركة» (js/pos/reports.js)، اختبار SystemposControlTest.
  المرحلة 7: **التوصيل والمناديب والصيانة حُذفت بطلب المالك**. اختبار SystemposDeliveryTest (فصل عملاء المحل فقط).
  المرحلة 8: البحث الشامل + بالصورة (ImageSearch)، المرتجع والتالف (Sales::returnItems)، شاشة العميل #pos/display، ملء الشاشة، الاختصارات — js/pos/extras.js، اختبار SystemposExtrasTest.
  **مع كل مرحلة:** حدّث docs/POS_README.md و docs/POS_API.md و changelog.json.
- ✅ 12 ديسمبر: تصميم فاتورة الشراء الجديد (purchaseEditor بالصور)، العميل يُختار كل مرة في البيع (custCard)، الدفع: مكان (محل/عند الاستلام) + حالة (مدفوع/غير مدفوع: `unpaid`/`cod` في POST sales)، ألوان أزرار شاشة البيع.
- ✅ نافذة العميل في البيع: بحث مباشر برقم الجوال (customers?q=) + «إضافة العميل» لو غير موجود (POST customers).
- ✅ الأرقام التسلسلية: تنظيف إجباري Sales::pruneSerials (صفحة serials + بعد حذف الفاتورة + migration 2027_01_06_000001_pos_serials_force_cleanup) + حذف يدوي DELETE serials/{id} (المالك).
- ✅ التحرير السريع للمنتج فيه SKU (PATCH admin/products/{id}/quick ‏sku اختياري، فريد).
- ✅ عنوان التوصيل لعملاء المحل: pos_customers.address + pos_sales.customer_address (migration 2027_01_07_000001_pos_customer_address)، في POST customers و POST sales customer.address، ويظهر في الفاتورة والإيصال.
- ✅ IMEI/السيريال + مدة الكفالة وبدايتها ونهايتها في الإيصال وصفحة الفاتورة (warranty_start/warranty_months في Sales::present).
- ✅ حُذفت صفحة «تاريخ الانتهاء» (#pos/expiry، GET expiry، خانة الاستلام) بطلب المالك.
- ✅ تقارير الشركة: «المستحق غير مدفوع» تحت المصاريف (← #pos/customers/due)، «الأكثر ربحاً» الجديد ← #pos/product-sales/{id} (GET reports/product-sales)، وإصلاح الرجوع من #pos/product/{id} (location.replace).
- ✅ بعد البيع: صندوق واتساب في «تم البيع» (حجم 80mm/A4 + رقم برمز الدولة + إرسال تلقائي، `POST sales/{id}/whatsapp {phone, paper}`) بدون فتح الفاتورة؛ قالب A4 جديد pos-invoice-a4 (`?paper=a4` في /r و PDF)؛ رمز الدولة في حقول جوال العملاء (phoneField/phoneValue في core.js).
- ✅ الفاتورتان (pos-receipt 80mm و pos-invoice-a4): الإجمالي + طريقة الدفع + نوع الدفع (آجل/عند الاستلام) + المدفوع + الباقي + المتبقي + الحالة؛ إيصال 80mm بدون شعار.
- ✅ المنتجات: فلتر «فيها تكلفة» (filter=has_cost + cost_summary) والتكلفة تحت السعر في القائمة.
- ✅ حذف فواتير الشراء نهائياً (المالك): purchases/{id}/purge + purchases/bulk-delete (يعكس المخزون والتكلفة ودفعات المورد).
- ✅ بعد التحصيل: رسالة شكر واتساب (مع الفاتورة/بدون) — sales/{id}/thanks و customers/{id}/thanks، نص wa.paid.
- ✅ حذف جماعي (المالك): sales/bulk-delete و customers/bulk-delete + DELETE customers/{id} (الفواتير تبقى)؛ تصميم جديد لصفحة عملاء المحل والآجل.
- ✅ **زر «حدّث المتجر» (بدل zip، المالك):** .github/workflows/release.yml يشتغل عند الدفع لفرع `deploy` (أو يدوياً): build.sh ← Release بالوسم `store-latest` فيه matjari.zip + notes.json (آخر 40 مدخل من السجل) والـ body = رقم النسخة (version.txt). App\Services\Updater + Admin\UpdaterController (admin/updater: show، PUT token مفتاح GitHub fine-grained قراءة فقط مشفّر في Settings updater.token، check كاش 5 دقائق، install = تنزيل + نسخ الملفات المختلفة فقط فوق base_path/public_path بدون .env و storage/ و uploads/ و install.php مع نسخة احتياطية storage/app/updates/backup-*، finish = migrate + optimize:clear، rollback). يعمل فقط على السيرفر (matjari-app بجانب public_html). الواجهة: بطاقة #clDeploy في «سجل التحديثات» + نقطة حمراء .has-upd على القائمة. **لما يقول المالك «ارفعه»:** `git push origin main:deploy` (بدون -f) (يبني النسخة خلال ~3 دقائق) ثم قل له يضغط «حدّث المتجر الآن».
- ✅ قائمة الأقسام الجانبية (main.js): البطاقات بصورها تُرسم أول ما تنفتح القائمة فقط (MutationObserver على body.drawer-open) — كانت صور الأقسام في كل صفحة وجوجل يأخذ صورة قسم كصورة لنتيجة المنتج. categories:ready و window.StoreCategories تبقى عند التحميل.
- ✅ بوكس العروض (home_sections.type=deals، بدون migration): المنتجات المخفّضة تلقائياً (compare_at_price > price، المتوفر ثم الخصم الأكبر، حتى item_limit) — HomeSectionController: store/update {type:deals, title, bg #rrggbb (config.bg، الافتراضي DEALS_BG #ec6b2c), item_limit, show_link} (dealsValidated/dealsBg)، publicData ← {type:deals, id, title, bg, link:/deals|null, products} (لا يظهر بدون منتجات؛ تطبيق الجوال يعرضه من الإصدار 0.11.15 (DealsBox)). المتجر: home.js dealsHtml/dealCard (.deals-wrap > .deals بـ --dl-bg و --dl-fg تلقائي حسب سطوع اللون، .dl-card بدون زر سلة) + CSS .dl-* في style.css. اللوحة: زر #hsAddDeals + نافذة #dlDlg (ألوان جاهزة + input color + «تلقائي» + معاينة #dlDemo) في dashboard-home.js. اختبار HomeDealsTest.
- ✅ **المنتج الخارق** (migration 2027_01_13_000001_super_product: products.super_content JSON): بلوكات عرض فخمة تحت معلومات المنتج (بعد `</article>` في resources/pages/product.html، الوصف والمواصفات القديمة باقية). App\Services\SuperProduct (TYPES: hero duo grid split icons specs video stats compare slider hotspots faq box؛ THEMES light/soft/dark/brand + color؛ ICONS؛ clean = تنظيف كل الحقول وروابط الصور https أو uploads/ والفيديو يوتيوب/mp4 فقط؛ forStore يحذف المخفي والفارغ؛ faq ← FAQPage في head). الحفظ: حقل `super` {enabled, animate, sticky, blocks} في POST admin/products(/{id}) (بدون بلوكات = NULL، الطلب بدون super لا يلمسه، duplicate ينسخه)، GET admin/products/{id} ‏super، GET admin/products/super-sources?q= للنسخ. المتجر: StoreProductController::data ‏super ← public/js/super-product.js (SuperProduct.render: حركة الظهور، العدّاد، قبل/بعد، السلايدر، النقاط، يوتيوب youtube-nocookie عند الضغط، الشريط العلوي الثابت .sp-bar يضغط #pdAdd) + public/css/super-product.css (خط Cairo، بعرض الشاشة كاملاً؛ كلاس القسم sp-k-<type>). اللوحة: بطاقة #spEd في محرر المنتج + public/js/dashboard-super.js (window.SuperEditor set/get/configure — fill/payload في dashboard-products.js؛ قوالب، نسخ من منتج، رفع صور دفعة، حقول EN، معاينة public/super-preview.html بـ postMessage). زر #peSuper «تحويله لمنتج خارق» أعلى المحرر (يظهر للمنتج غير المفعّل فقط: يشغّله وينزل للبطاقة ويفتح القوالب إن لم توجد بلوكات). تطبيق الجوال يعرضه من الإصدار 0.11.16 (SuperProductView؛ sticky غير مطبّق). اختبار SuperProductTest.
- ✅ محرر المنتج وزر الرجوع (dashboard-products.js): openEditor يضيف خطوة في السجل history.pushState({pe:1}, #products/<id|new>) — رجوع المتصفح/سفاري (popstate) يقفل المحرر ويعرض القائمة (مع سؤال «تجاهل التغييرات؟» وإعادة الخطوة عند الإلغاء)، وزر الرجوع داخل الصفحة يستهلك الخطوة (history.back). باقي صفحات اللوحة ما زالت replaceState.
- ✅ النسخ الاحتياطي التلقائي (App\Services\BackupAuto، Settings «backup_auto»: enabled, hour بتوقيت الكويت (3)، keep_days 7|14|30، email_enabled, email (فارغ = بريد المالك)، last_*): كل يوم **نسخة واحدة كاملة** على السيرفر باسم matjari-auto-* (قاعدة البيانات + الصور + secrets) + حذف التلقائية الأقدم (prune يبقي الأحدث، اليدوية لا تُلمس). إن فُعّل البريد وبعد نجاح النسخة فقط: StoreEmail «نسخة اليوم جاهزة» بزر «تحميل النسخة» ← url(/dashboard)#backups/<name> (بدون مرفق ولا كلمة مرور — حُذفت نسخة البيانات المشفّرة و BackupEmail و password؛ saveAuto يمسح password القديمة). dashboard-backups.js: #backups/<name> يبرز النسخة (.bk-hl) ويضغط «تنزيل» (GET admin/backups/{name}/download للمالك فقط)، والنسخة المحذوفة = رسالة. dashboard.js: لو مو داخل يحفظ الرابط في sessionStorage mj-after-login (30 دقيقة) ويرجعه بعد الدخول. التشغيل: Schedule backup:auto كل ساعة + BackupAuto::tick في terminating (فحص كاش كل 10 دقائق + قفل backup_auto.lock؛ لا يعمل في الاختبارات/الكونسول). الواجهة: بطاقة #bkAuto — PUT admin/backups/auto، POST admin/backups/auto/run (المالك فقط). اختبار BackupAutoTest.
- ✅ ملصقات الباركود (core.js Labels): مقاس thermal25 = 50×25 ملم (الافتراضي) + thermal 50×30 + a4 (SIZES ← @page)، وخط Cairo (public/fonts/cairo.woff2 متغيّر 300–900، عربي+لاتيني، رخصة Cairo-OFL.txt؛ @font-face في pos.css) بوزن ضعيف 300/عادي 400/Bold 700/عريض 900 عبر --lw. الاختيار في localStorage pos-lbl-mode / pos-lbl-weight. المحاذاة يمين/وسط/يسار (.lbl.al-*) وخلفية سوداء خلف الاسم/السعر (.lbl.inv-n / .inv-p، print-color-adjust: exact) في pos-lbl-look. كلاس المقاس على #printArea نفسه (.pz.lbl-thermal25).
- ✅ صفحة المنتجات: #pCap = رأس مال كل المنتجات المطابقة للبحث/الفلاتر في كل الصفحات وكل الخيارات (GET admin/products ‏capital {value, units, missing_cost, hidden_value}؛ بدون أي بحث/فلتر يشمل in_dashboard=false والمستعمل = نفس reports/capital-products لمن يرى التكلفة، وإلا null). التحرير السريع: زر «مسح» بجانب SKU يفتح قارئ نقطة البيع (window.PosLoadScanner في dashboard-pos.js يحمّل css/pos.css + js/pos/scanner.js وحدهما؛ PosScanner.open يقبل parent — داخل النافذة div.pz.qe-scanhost).
- ✅ حركة المخزون بتصميم جديد (core.js mvTr/moveTable): قائمة .mv-list بدل الجدول، كل صف .mv-r k-buy|k-sell|k-edit|k-del (أزرق/برتقالي/رمادي/أحمر، MV_KIND) + اسم المنتج + التاريخ/المرجع/الطرف + التغيير ± والرصيد؛ الفلاتر: الكل/مشتريات/مبيعات/معدّل/محذوف.
- ✅ رأس المال حسب المنتج: GET reports/capital-products (كل خيار متوفر: الكمية، سعر الشراء، رأس المال = الكمية × التكلفة، يشمل المخفي والأجهزة المستعملة used/ram؛ total/used_total/units/missing_cost) — تبويب «رأس المال» في تقارير الشركة (بحث + الكل/المنتجات/المستعملة + المجموع أسفل القائمة، كلاسات .cpx-*). صفحة منتجات اللوحة (dashboard-products.js): خانة «رأس المال» لكل منتج (الكمية × التكلفة) + #pCap مجموع رأس مال منتجات الصفحة الحالية فقط، وتصميم جوال جديد (.pnums بطاقات السعر/الكمية/رأس المال، الفلاتر صف أفقي .pf-sel).
- ✅ حُذفت صفحة «المخزون» (#pos/home، Home في core.js، GET systempos/overview، hooks.home) بطلب المالك: نقطة البيع تفتح على شاشة البيع، وأي رابط قديم/غير معروف (#pos/home) يحوّل إلى #pos/sell. لا يوجد شيء محفوظ لها في قاعدة البيانات.
- ✅ الأجهزة المستعملة (#pos/used، js/pos/used.js، Systempos\UsedController): GET used?q=&status=in|sold|all (devices + summary count/capital/sell)، POST used {name, cost, price, qty, ram, serials, media_id?|remove_image?} (المالك/المدير؛ الصورة من POST /api/admin/media أو من مكتبة الصور MediaLibrary.pick ← media_id، وتُحفظ في product_images)، POST used/{id}، DELETE used/{id}. كل جهاز منتج عادي: is_visible=false (لا يظهر في المتجر)، in_dashboard=false، products.is_used/used_ram/used_serials (migration 2027_01_11_000001_used_devices)؛ الكمية تدخل بـ Inventory::receive بسعر الشراء (رأس المال والأرباح). شاشة البيع: البحث بالسيريال (Sales::search)، المسح بالسيريال (sell/lookup)، الرام على البطاقة (Sales::sellCols/withUsed ← used {ram, serials المتاحة})، وأول سيريال متاح يُضاف للسطر تلقائياً. السيريال المباع = pos_serials status=sold.
- ✅ مرفقات فاتورة الشراء: Systempos\PurchaseFileController — POST purchases/files (رفع صورة/PDF ≤10MB إلى storage/app/purchase-files باسم عشوائي)، GET purchases/files/{file} (للمدير فقط)، POST purchases/{id}/files {attachments:[{file,name}]} (القائمة كاملة، المحذوف يُحذف ملفه، حتى 10). pos_purchases.attachments (migration 2027_01_10_000001_purchase_attachments)؛ full() فيه attachments؛ حذف/purge الفاتورة يحذف ملفاتها. الواجهة attachBox في core.js (المحرر + صفحة الفاتورة). الموردين: قيمة المشتريات/المدفوع/«مطلوب منك للمورد» أو «مطلوب من المورد لك» (supBal).
- ✅ حركة المخزون جدول (core.js moveTable، يُستخدم في #pos/movements وتبويب «حركة المخزون» في التقارير): النوع/المنتج/التغيير/الكمية الجديدة/التاريخ/المرجع/العميل-المورد؛ GET movements?type= يقبل عدة أنواع بفاصلة، والصف فيه party (المورد للشراء، العميل لفاتورة المحل/الطلب، وإلا المدير). حذف المنتج يسجل حركة type=deleted ويحفظ الاسم في pos_stock_movements.product_name (migration 2027_01_09_000001_movement_product_name). «رأس المال» أول تبويب في التقارير.
- ✅ تقارير الشركة مختصرة بطلب المالك (js/pos/reports.js): تاريخ من/إلى (dateBar، الافتراضي أول الشهر) + 5 تبويبات فقط: الأرباح (الربح بعد التوصيل − المصاريف وعمولات الدفع = net_profit)، حسب المنتج (breakdown by=product)، حسب الفاتورة (reports/invoices)، المستحقات (customers?due=1 + no_customer_due)، رأس المال (equity.capital). حُذفت من الواجهة: نظرة عامة، اليوم، الأقسام/العلامات/المصدر، الرقابة، الميزانية، التصدير (الواجهات الخلفية باقية).
- ✅ رئيسية اللوحة (Admin\OverviewController): المبيعات = orders + pos_sales المكتملة (total − refunded، الدولة KW)، `split {online, pos, online_count, pos_count}`، latest فيها src=pos (يفتح #pos/sale/{id})، top يجمع pos_sale_items. حُذفت بطاقتا «قيمته بسعر البيع» و«الربح المتوقع» من صفحة المخزون (core.js). أرباح المنتجات (Reports::lines/productSales) تشمل حصة كل بند من رسوم التوصيل وأجرته بنسبة line_total/subtotal.
- ✅ أجرة التوصيل على المتجر: `App\Services\DeliveryCost` — إعدادات shipping.kw.courier_cost (افتراضي 3) و shipping.countries.XX.carrier_cost (فارغة = غير محسوبة). تُحفظ على الطلب وقت إنشائه: orders.delivery_cost (OrderController::store و Admin\OrderController::save) و pos_sales.delivery_fee/delivery_cost (migration 2027_01_08_000001_delivery_cost؛ POST sales {cod, delivery:{enabled, fee, cost}} — الرسوم داخل total، الأجرة لا تظهر للعميل). NULL = طلب قديم لا يدخل حساب التوصيل. الأرباح (Reports::profit): revenue = المنتجات + رسوم التوصيل المحسوبة، gross_profit = ربح المنتجات، delivery {count, charged, cost, net}، net_profit يخصم الأجرة؛ invoices/control/series وربح فاتورة المحل تشمل الأجرة؛ breakdown يوزّع total بدون delivery_fee. PUT admin/orders/{id}/delivery-cost (المالك/المدير) + order.delivery_cost في GET admin/orders/{id}. اختبار DeliveryCostTest.
- ✅ السرعة: `Settings::get` يحفظ كل إعداد في الذاكرة طوال الطلب (`Settings::flushMemo`)، و`App\Support\Has::table/column` بدل `Schema::hasTable/hasColumn` في كل الكود (نتيجة محفوظة؛ تُمسح بعد كل طلب وبعد الـ migrations في AppServiceProvider) — **استخدم Has:: في أي كود جديد**. build.sh يحذف توثيق/أمثلة/اختبارات المكتبات و splitsh-lite و docs/*.md من الـ zip. حُذفت CSS/JS ميتة (shelf-l, count-hero, sig/proof, pay-where, Soon).
- ✅ رأس المال = البضاعة بسعر التكلفة بدون الربح (equity.capital في reports/capital)؛ المعادلة الكاملة = «صافي قيمة المحل» (net_worth).
- ✅ IMEI/السيريال في فواتير الشراء والبحث: POST purchases(/{id}) بنود `serials[]` (pos_purchase_items.serials، ≤ الكمية وإلا 422، تُنظَّف وتُوحَّد؛ الواجهة: خانة «IMEI / السيريال» لكل سطر في purchaseEditor بـ core.js + عدّاد ويرفع الكمية تلقائياً؛ receiveForm يأخذها). الاستلام يرفض IMEI موجود in_stock من فاتورة أخرى. GET purchases?q= يبحث في رقم الفاتورة/المورد/اسم المنتج/السيريالات ويرجع `hits` [{serial, name}|{name, qty}] (PurchaseController::hits، حتى 6). GET purchases/{id} ‏items[].serial_sales {serial: {id, number}} للمباع ← شرائح .sn-chip «في المخزون / مباع ← INV». GET sales?q= يبحث في pos_sale_items.serials ويرجع `hits` (يشمل المستعمل). window.PosSnHits في core.js يُستخدم في sales.js. اختبار SystemposImeiSearchTest.
- ✅ الأجهزة المستعملة: GET used?q= يبحث في كل الأجهزة (يتجاهل status مع q) ويشمل pos_serials، والجهاز فيه `match[]` (الأرقام المطابقة) و `sold_in {serial: {id, number}}` (فاتورة البيع) — used.js يعرضها شرائح .sn-hit («مباع ← INV» تفتح #pos/sale/id). `warranty` (تشغيل/إيقاف؛ مطفي = warranty_months NULL) + `warranty_months` (1–120، إلزامي مع warranty=true) في POST used(/{id}) — زر .tgl «الضمان» في النموذج ← الضمان وبدايته ونهايته في الإيصال 80mm و A4. اختبار SystemposImeiSearchTest.
- ✅ IMEI والضمان في طلبات المتجر (migration 2027_01_14_000001_order_item_serials: order_items.serials JSON + warranty_months = مدة ضمان المنتج وقت الطلب في OrderController::store، وتعديل الطلب من اللوحة يحافظ عليهما). PUT admin/orders/{id}/serials {items:[{id, serials[]|نص}]} (أي مدير، العدد ≤ الكمية؛ طلب قديم بلا مدة يأخذ ضمان المنتج الحالي). OrderController::itemWarranty ← present() items[].serials/warranty_months/warranty_start (يوم الطلب بتوقيت الكويت)/warranty_until: صفحة الطلب (order-page.js .inv-sn/.inv-wr)، الفاتورة PDF، لوحة التحكم (dashboard-orders.js .or-sn/.or-wr + نموذج [data-sn-form]). صفحة المنتج: StoreProductController::data ‏warranty_months ← #pdWarranty «🛡 ضمان N شهر». اختبار OrderSerialsTest. يحتاج «تحديث الآن».
- ✅ IMEI الطلب الأونلاين ↔ pos_serials (migration 2027_01_14_000002_pos_serials_order: pos_serials.order_id): App\Services\OrderSerials::sync بعد PUT orders/{id}/serials وإنشاء/تعديل الطلب وتغيير الحالة وإلغاء العميل (OrderRequests) — الرقم مباع بـ order_id (sale_id NULL، sold_at = تاريخ الطلب، warranty_until)؛ الممسوح/الطلب الملغي أو المسترجع ← Sales::releaseSerials (يرجع in_stock لو من شراء وإلا يُحذف، ويمسح order_id)؛ release قبل حذف الطلب. Sales::pruneSerials يعتبر المباع في طلب قائم سليماً؛ البيع في المحل يمسح order_id. فاتورة الشراء serial_sales {order: true, id, number} ← «مباع ← طلب #» (#orders/id)، وصفحة serials فيها order_id/order_number. اختبار OrderSerialsTest.
