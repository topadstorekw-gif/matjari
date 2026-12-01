# تركيب متجري على aaPanel (بدون أوامر)

المثال هنا لموقع `new.topadstore.com`، ومساره في aaPanel:
`/www/wwwroot/new.topadstore.com`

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

1. **Files** ← ادخل `/www/wwwroot/new.topadstore.com`.
2. احذف الملفات الافتراضية الموجودة فيه، مثل `index.html` و `404.html`. **لا تحذف** الملف `.user.ini` إن ظهر.
3. ارفع `matjari.zip` داخل هذا المجلد.
4. اضغط على الملف بالزر الأيمن ← **Unzip**.

النتيجة:

```
new.topadstore.com/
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

1. افتح `http://new.topadstore.com`، فيفتح معالج التركيب تلقائياً.
2. تأكد أن كل بنود الفحص عليها ✓. إذا ظهر ✕ فالمعالج يشرح لك الحل.
3. اكتب بيانات قاعدة البيانات من الخطوة 2.
4. حساب المدير: اسم المستخدم `admin` وكلمة المرور `admin` (للتجربة).
5. اضغط **تركيب المتجر**.

بعد النجاح يحذف المعالج نفسه.

## 7) التجربة

- المتجر: `http://new.topadstore.com`
- لوحة التحكم: `http://new.topadstore.com/admin.html`

⚠ `admin` / `admin` للتجربة فقط. غيّرها قبل فتح المتجر للعملاء.

## تحديث المتجر لاحقاً

ارفع ملف التحديث وفكّه في نفس المكان واختر **استبدال** الملفات. لا تحذف `matjari-app/.env`، فهو يحتوي على إعدادات قاعدة البيانات.

- لا تحذف مجلد `public_html/uploads`: فيه الصور التي رفعتها من لوحة التحكم.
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
