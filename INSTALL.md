# تركيب متجري على aaPanel (بدون أوامر)

المثال هنا لموقع `topadstore.com`، ومساره في aaPanel:
`/www/wwwroot/topadstore.com`

## 1) إعداد PHP 8.3

1. **Website** ← اضغط على اسم الموقع ← **PHP version** ← اختر **PHP-83** ← **Switch**.
2. **App Store** ← ابحث عن **PHP-8.3** ← **Setting**:
   - **Disabled functions**: احذف `putenv` من القائمة (Laravel يحتاجها).
   - **Install extensions**: تأكد أن `fileinfo` مثبتة، وثبّتها إن لم تكن.

## 2) إنشاء قاعدة البيانات

1. **Databases ← Add database**.
2. اكتب اسم قاعدة البيانات، مثلاً `matjari`، واسم مستخدم وكلمة مرور.
3. اضغط **Submit**، واحتفظ بالاسم والمستخدم وكلمة المرور.

## 3) رفع الملفات

1. **Files** ← ادخل `/www/wwwroot/topadstore.com`.
2. احذف الملفات الافتراضية الموجودة فيه، مثل `index.html` و `404.html`. **لا تحذف** الملف `.user.ini` إن ظهر.
3. ارفع `matjari.zip` داخل هذا المجلد.
4. اضغط على الملف بالزر الأيمن ← **Unzip**.

النتيجة:

```
topadstore.com/
├── matjari-app/    ← ملفات النظام
├── public_html/    ← ملفات المتجر
└── INSTALL.md
```

## 4) توجيه الموقع إلى public_html (مهم للحماية)

1. **Website** ← اضغط على اسم الموقع ← **Site directory**.
2. في **Running directory** اختر `/public_html` ← **Save**.

بهذا يفتح المتصفح مجلد `public_html` فقط، ولا يستطيع أحد الوصول إلى `matjari-app`.

## 5) قواعد الروابط

- **إذا كان السيرفر OpenLiteSpeed أو Apache**: لا تفعل شيئاً، ملف `.htaccess` موجود ويعمل تلقائياً.
- **إذا كان السيرفر Nginx**: **Website** ← الموقع ← **URL rewrite** ← اختر **laravel5** من القائمة ← **Save**.

## 6) التركيب من المتصفح

1. افتح `https://topadstore.com`، فيفتح معالج التركيب تلقائياً.
2. تأكد أن كل بنود الفحص عليها ✓. إذا ظهر ✕ فالمعالج يشرح لك الحل.
3. اكتب بيانات قاعدة البيانات من الخطوة 2.
4. حساب المدير: اسم المستخدم `admin` وكلمة المرور `admin` (للتجربة).
5. اضغط **تركيب المتجر**.

بعد النجاح يحذف المعالج نفسه.

## 7) التجربة

- المتجر: `https://topadstore.com`
- لوحة التحكم: `https://topadstore.com/admin.html`

⚠ `admin` / `admin` للتجربة فقط. غيّرها قبل فتح المتجر للعملاء.

## تحديث المتجر لاحقاً

ارفع ملف التحديث وفكّه في نفس المكان واختر **استبدال** الملفات. لا تحذف `matjari-app/.env`، فهو يحتوي على إعدادات قاعدة البيانات.

- لا تحذف مجلد `public_html/uploads`: فيه الصور التي رفعتها من لوحة التحكم.
- إذا كان التحديث فيه جداول جديدة، يظهر لك في أعلى لوحة التحكم شريط **«يوجد تحديث لقاعدة البيانات»**. اضغط **تحديث الآن** (يظهر للمالك فقط). بياناتك الحالية لا تتأثر.
- ملف `install.php` سيرجع مع التحديث، لكنه لا يعمل لأن المتجر مركّب. تقدر تحذفه.

## إذا ظهرت مشكلة

| المشكلة | الحل |
|---|---|
| تظهر قائمة ملفات أو خطأ 403 بدل المتجر | راجع الخطوة 4: Running directory يجب أن يكون `/public_html` |
| صفحة 404 عند تسجيل الدخول | راجع الخطوة 5 (قواعد الروابط) |
| `Call to undefined function putenv()` | راجع الخطوة 1: احذف `putenv` من Disabled functions |
| `open_basedir restriction` | **Website** ← الموقع ← **Site directory** ← أطفئ **Anti-XSS attack** ← Save |
| «تعذّر الاتصال بقاعدة البيانات» | تأكد من الاسم والمستخدم وكلمة المرور من الخطوة 2 |
| خطأ بعد التركيب | السجلات في `matjari-app/storage/logs` |
| «تعذّر إنشاء مجلد الصور» عند رفع صورة قسم | **Files** ← `public_html/uploads` ← **Permission**: `755` والمالك `www` ← طبّقها على المجلدات الفرعية |
| «حجم الملف أكبر من المسموح» | **App Store** ← PHP ← **Setting** ← **Configuration** ← ارفع `upload_max_filesize` و `post_max_size` إلى `10M` |

## واتساب مجاني: Evolution API على نفس السيرفر

برنامج مجاني يرسل رسائل واتساب من رقم المتجر. يُركّب مرة واحدة من aaPanel عن طريق Docker.
نستخدم الإصدار **v2.3.8** تحديداً: الإصدارات الأحدث (2.4) تطلب تفعيل ترخيص.

1. aaPanel ← **Docker** (إن لم يكن مثبتاً اضغط تثبيت وانتظر).
2. Docker ← **Compose** (أو «تنسيق الحاويات») ← **إضافة**: الاسم `evolution`، والصق المحتوى التالي.
   غيّر `ضع-مفتاحا-طويلا-هنا` إلى كلمة سر طويلة من حروف وأرقام إنجليزية (احفظها)، وغيّر `كلمة-سر-قاعدة-البيانات`.

```yaml
services:
  evolution:
    image: evoapicloud/evolution-api:v2.3.8
    restart: always
    ports:
      - "127.0.0.1:8080:8080"
    environment:
      SERVER_URL: http://127.0.0.1:8080
      AUTHENTICATION_API_KEY: ضع-مفتاحا-طويلا-هنا
      DATABASE_ENABLED: "true"
      DATABASE_PROVIDER: postgresql
      DATABASE_CONNECTION_URI: postgresql://evolution:كلمة-سر-قاعدة-البيانات@postgres:5432/evolution?schema=public
      DATABASE_CONNECTION_CLIENT_NAME: evolution
      DATABASE_SAVE_DATA_INSTANCE: "true"
      DATABASE_SAVE_NEW_MESSAGE: "false"
      DATABASE_SAVE_MESSAGE_UPDATE: "false"
      DATABASE_SAVE_DATA_CONTACTS: "false"
      DATABASE_SAVE_DATA_CHATS: "false"
      DATABASE_SAVE_DATA_LABELS: "false"
      DATABASE_SAVE_DATA_HISTORIC: "false"
      CACHE_REDIS_ENABLED: "false"
      CACHE_LOCAL_ENABLED: "true"
      CONFIG_SESSION_PHONE_CLIENT: Topad Store
      DEL_INSTANCE: "false"
      TELEMETRY_ENABLED: "false"
    volumes:
      - evolution_instances:/evolution/instances
    depends_on:
      - postgres
  postgres:
    image: postgres:16-alpine
    restart: always
    environment:
      POSTGRES_USER: evolution
      POSTGRES_PASSWORD: كلمة-سر-قاعدة-البيانات
      POSTGRES_DB: evolution
    volumes:
      - evolution_db:/var/lib/postgresql/data
volumes:
  evolution_instances:
  evolution_db:
```

3. اضغط **تأكيد/تشغيل** وانتظر دقيقتين حتى يتنزّل ويعمل.
4. لوحة تحكم المتجر ← الإعدادات ← **الإشعارات** ← واتساب: اختر **Evolution API**، والرابط `http://127.0.0.1:8080`،
   والمفتاح نفس `AUTHENTICATION_API_KEY`، فعّل واتساب واضغط **حفظ**.
5. اضغط **ربط رقم واتساب** وامسح الرمز من جوال المتجر: واتساب ← الإعدادات ← الأجهزة المرتبطة ← ربط جهاز.
6. جرّب «إرسال رسالة تجريبية».

ملاحظات: المنفذ 8080 مربوط على `127.0.0.1` فقط، فلا يصل إليه أحد من الإنترنت (لا تفتحه في الجدار الناري).
يبقى الرقم مربوطاً حتى بعد إعادة تشغيل السيرفر. إذا فصلته من جوالك اربطه من جديد من نفس الصفحة.
استخدم رقماً خاصاً بالمتجر، ولا ترسل رسائل جماعية لأرقام لا تعرفك (قد يحظر واتساب الرقم).
