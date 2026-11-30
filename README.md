# متجري

متجر إلكتروني: واجهة HTML + Laravel 13 + MySQL / MariaDB.

## هيكل المشروع

| المجلد | المحتوى |
|---|---|
| `public/` | صفحات المتجر ولوحة التحكم (HTML و CSS و JS) + `index.php` + `install.php` |
| `app/` | الكود: النماذج (Models) والمتحكمات (Controllers) والخدمات |
| `database/migrations/` | جداول قاعدة البيانات |
| `database/seeders/` | البيانات الأساسية والمدير الأول |
| `routes/web.php` | مسارات الـ API |

## الـ API الحالي

| المسار | الوظيفة |
|---|---|
| `GET /api/health` | فحص الموقع وقاعدة البيانات |
| `GET /api/csrf` | رمز الحماية قبل أول طلب |
| `POST /api/admin/auth/login` | دخول المدير باسم المستخدم أو البريد |
| `POST /api/admin/auth/verify` | رمز التحقق بخطوتين |
| `POST /api/admin/auth/resend` | إعادة إرسال الرمز (بعد 30 ثانية) |
| `POST /api/admin/auth/forgot` | طلب استعادة كلمة المرور |
| `POST /api/admin/auth/logout` | الخروج |
| `GET /api/admin/auth/me` | بيانات المدير الحالي |

## للمطوّر

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve
```

ملف التركيب للسيرفر: `./build.sh` ← `dist/matjari.zip`. طريقة التركيب في `INSTALL.md`.
