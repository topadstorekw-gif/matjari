# ملاحظات المشروع

- المتجر الرئيسي (الإنتاج): **https://topadstore.com** (سيرفر aaPanel + OpenLiteSpeed + PHP 8.3).
  الدومين القديم new.topadstore.com لم يعد مستخدماً.
- مسار الموقع على السيرفر: /www/wwwroot/topadstore.com وفيه matjari-app/ و public_html/ بجانب بعض.
- التحديثات تُبنى بـ ./build.sh وتُرفع كـ zip، ثم «تحديث الآن» من لوحة التحكم لتشغيل الـ migrations.
- لا يوجد دومين مكتوب داخل الكود؛ الروابط تأتي من APP_URL في matjari-app/.env.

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
