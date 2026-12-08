<?php

use App\Http\Controllers\Admin\AuthController as AdminAuth;
use App\Http\Controllers\Admin\BrandController as AdminBrands;
use App\Http\Controllers\Admin\CategoryController as AdminCategories;
use App\Http\Controllers\Admin\BackupController as AdminBackups;
use App\Http\Controllers\Admin\NotificationController as AdminNotifications;
use App\Http\Controllers\Admin\OrderController as AdminOrders;
use App\Http\Controllers\Admin\OverviewController as AdminOverview;
use App\Http\Controllers\Admin\PageController as AdminPages;
use App\Http\Controllers\Admin\PaymentController as AdminPayments;
use App\Http\Controllers\Admin\ProductPageController as AdminProductPage;
use App\Http\Controllers\Admin\CustomerController as AdminCustomers;
use App\Http\Controllers\Admin\HomeSectionController as AdminHome;
use App\Http\Controllers\Admin\MediaController as AdminMedia;
use App\Http\Controllers\Admin\ProductController as AdminProducts;
use App\Http\Controllers\CustomerAccountController as Account;
use App\Http\Controllers\CustomerAuthController as CustomerAuth;
use App\Http\Controllers\ShippingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\StoreBrandController;
use App\Http\Controllers\StoreCategoryController;
use App\Http\Controllers\StoreDealsController;
use App\Http\Controllers\StoreProductController;
use App\Http\Controllers\StoreSearchController;
use App\Http\Controllers\Admin\SystemController as AdminSystem;
use App\Http\Controllers\Admin\SettingsController as AdminSettings;
use App\Services\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * صفحات المتجر ملفات HTML ثابتة داخل public/ ويعرضها السيرفر مباشرة.
 * هنا فقط مسارات الـ API، وكلها داخل مجموعة web لتعمل الجلسات وحماية CSRF.
 */

// الصفحة الرئيسية (لو كان index.php قبل index.html في إعدادات السيرفر)
Route::get('/', [\App\Http\Controllers\StoreHomeController::class, 'home']);

// روابط بدون .html: /account /cart /checkout /admin /dashboard ... (والروابط القديمة .html تُحوَّل لها في .htaccess)
Route::get('brands', [\App\Http\Controllers\StoreHomeController::class, 'brands']);
foreach (['account', 'cart', 'checkout', 'order', 'search'] as $page) {
    Route::get($page, fn () => app(\App\Http\Controllers\StoreHomeController::class)->private($page));
}
Route::get('dashboard', fn () => response()->file(public_path('dashboard.html'), ['Cache-Control' => 'no-cache', 'X-Robots-Tag' => 'noindex, nofollow']));

// صفحة المنتج بوسوم SEO من الخادم، وخريطة الموقع وملف robots لمحركات البحث
Route::get('p/{slug}', [StoreProductController::class, 'page'])->where('slug', '[^/]+');
Route::get('c/{slug}', [StoreCategoryController::class, 'page'])->where('slug', '[^/]+');
Route::get('b/{slug}', [StoreBrandController::class, 'page'])->where('slug', '[^/]+');
Route::get('deals', [StoreDealsController::class, 'page']);
Route::get('h/{section}/{card}', [\App\Http\Controllers\StoreCollectionController::class, 'page'])->whereNumber(['section', 'card']);
Route::get('page/{slug}', [\App\Http\Controllers\StorePageController::class, 'page'])->where('slug', '[^/]+');
// رابط قصير للمنتج برقمه (من السلة): يحوّل لصفحة المنتج
Route::get('item/{id}', function (int $id) {
    $slug = \Illuminate\Support\Facades\DB::table('products')->where('id', $id)->value('slug');

    return $slug ? redirect('/p/'.rawurlencode($slug), 301) : redirect('/search');
})->whereNumber('id');
Route::get('sitemap.xml', [StoreProductController::class, 'sitemap']);
Route::get('robots.txt', [StoreProductController::class, 'robots']);

// روابط البريد: تفعيل الحساب واستعادة كلمة المرور (روابط موقّعة)
Route::get('account/verify/{id}', [CustomerAuth::class, 'verify'])->whereNumber('id')->name('customer.verify');
Route::get('account/reset/{id}', [CustomerAuth::class, 'resetLink'])->whereNumber('id')->name('customer.reset');

Route::prefix('api')->group(function () {

    // فحص أن الموقع وقاعدة البيانات يعملان
    Route::get('health', function () {
        DB::select('SELECT 1');

        return ['ok' => true, 'time' => now()->toIso8601String()];
    });

    // يضع كوكي حماية CSRF قبل أول طلب POST من الواجهة
    Route::get('csrf', fn () => response()->noContent());

    // ===== دخول المدير =====
    Route::prefix('admin/auth')->group(function () {
        Route::middleware('throttle:admin-auth')->group(function () {
            Route::post('login', [AdminAuth::class, 'login']);
            Route::post('verify', [AdminAuth::class, 'verify']);
            Route::post('resend', [AdminAuth::class, 'resend']);
            Route::post('forgot', [AdminAuth::class, 'forgot']);
        });
        Route::post('logout', [AdminAuth::class, 'logout']);
        Route::get('me', [AdminAuth::class, 'me'])->middleware('auth:admin');
    });

    // إعدادات المتجر العامة (يقرؤها المتجر: هل تسجيل الدخول وفتح الحسابات مفعّلان)
    // is_admin: المدير المسجّل يرى المتجر حتى لو كان مغلقاً للزوار
    Route::get('settings/public', fn (Settings $settings) => $settings->public() + ['is_admin' => auth('admin')->check()]);

    // ===== حسابات العملاء =====
    Route::prefix('account')->group(function () {
        Route::middleware('throttle:10,1')->group(function () {
            Route::post('register', [CustomerAuth::class, 'register']);
            Route::post('login', [CustomerAuth::class, 'login']);
            Route::post('resend', [CustomerAuth::class, 'resend']);
            Route::post('forgot', [CustomerAuth::class, 'forgot']);
            Route::post('forgot-phone', [CustomerAuth::class, 'forgotPhone']);
            Route::post('forgot-phone/verify', [CustomerAuth::class, 'verifyPhoneCode']);
            Route::post('reset', [CustomerAuth::class, 'reset']);
        });
        Route::get('me', [CustomerAuth::class, 'me'])->middleware('customer.active');
        Route::post('logout', [CustomerAuth::class, 'logout']);
        Route::middleware(['auth:customer', 'customer.active'])->group(function () {
            Route::put('profile', [Account::class, 'profile']);
            Route::put('password', [Account::class, 'password']);
            Route::delete('/', [Account::class, 'destroy']);
            Route::get('addresses', [Account::class, 'addresses']);
            Route::post('addresses', [Account::class, 'saveAddress']);
            Route::put('addresses/{id}', [Account::class, 'saveAddress'])->whereNumber('id');
            Route::post('addresses/{id}/default', [Account::class, 'defaultAddress'])->whereNumber('id');
            Route::delete('addresses/{id}', [Account::class, 'deleteAddress'])->whereNumber('id');
            Route::get('orders', [Account::class, 'orders']);
            Route::get('orders/{number}', [Account::class, 'order']);
        });
    });

    // حساب الشحن في صفحة الدفع (الكويت سعر ثابت، وباقي الدول بالوزن)
    Route::post('shipping/quote', [ShippingController::class, 'quote'])->middleware('throttle:60,1,quote');

    // الطلبات: إنشاء الطلب (تحقق كامل من المخزون والأسعار) وصفحة «تم الطلب» والفاتورة
    Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:10,1');
    Route::get('orders/view', [OrderController::class, 'view'])->middleware('throttle:60,1,orderview');

    // شجرة أقسام المتجر الظاهرة (نافذة الأقسام في كل الصفحات)
    Route::get('categories', fn () => ['categories' => AdminCategories::publicTree()]);

    // الصفحة الرئيسية للمتجر: الأقسام بالترتيب ومنتجاتها
    Route::get('home', fn () => AdminHome::publicData() + ['hero' => app(\App\Services\Settings::class)->get('hero')]);
    // اسم المتجر وشعاره والفوتر لكل الصفحات
    Route::get('site', fn () => response()->json(\App\Services\Site::data())->header('Cache-Control', 'public, max-age=60'));

    // البحث في المنتجات (البحث المباشر وصفحة النتائج)
    Route::get('search', [StoreSearchController::class, 'search'])->middleware('throttle:120,1,search');
    Route::get('products/{id}/blocks', [StoreProductController::class, 'blocks'])->whereNumber('id')->middleware('throttle:120,1,blocks');
    Route::get('recommend', [StoreProductController::class, 'recommend'])->middleware('throttle:120,1,recommend');
    Route::post('products/{id}/notify', [\App\Http\Controllers\StockAlertController::class, 'store'])->whereNumber('id')->middleware('throttle:10,1');

    // تتبع أحداث السلة (السلة في متصفح الزائر)
    Route::post('track', [\App\Http\Controllers\TrackController::class, 'store'])->middleware('throttle:120,1,track');

    // تقييمات المنتجات: العرض للجميع، والإضافة والتعديل والحذف للعميل الذي اشترى المنتج
    // تطبيق الجوال: إعدادات الإشعارات وتسجيل الجهاز
    Route::get('app/config', [\App\Http\Controllers\AppDeviceController::class, 'config'])->middleware('throttle:60,1,appcfg');
    Route::post('app/devices', [\App\Http\Controllers\AppDeviceController::class, 'register'])->middleware('throttle:30,1,appdev');
    Route::get('products/{id}/reviews', [\App\Http\Controllers\StoreReviewController::class, 'index'])->whereNumber('id')->middleware('throttle:120,1,reviews');
    Route::middleware(['auth:customer', 'customer.active', 'throttle:10,1'])->group(function () {
        Route::post('products/{id}/reviews', [\App\Http\Controllers\StoreReviewController::class, 'store'])->whereNumber('id');
        Route::put('reviews/{id}', [\App\Http\Controllers\StoreReviewController::class, 'update'])->whereNumber('id');
        Route::delete('reviews/{id}', [\App\Http\Controllers\StoreReviewController::class, 'destroy'])->whereNumber('id');
    });

    // صفحة القسم: القسم وأقسامه الفرعية ومنتجاته
    Route::get('categories/{slug}', [StoreCategoryController::class, 'json'])->where('slug', '[^/]+');
    Route::get('brands/{slug}', [StoreBrandController::class, 'json'])->where('slug', '[^/]+');
    Route::get('deals', [StoreDealsController::class, 'json']);

    // بيانات منتج للعملاء
    Route::get('products/{slug}', [StoreProductController::class, 'json'])->where('slug', '[^/]+');

    // العلامات التجارية الظاهرة (الصفحة الرئيسية وصفحة كل الشركات)
    Route::get('brands', fn () => ['brands' => AdminBrands::publicListWithCounts()]);

    // ===== لوحة التحكم (تتطلب دخول المدير) =====
    Route::prefix('admin')->middleware('auth:admin')->group(function () {
        // الطلبات والصفحة الرئيسية
        Route::get('overview', [AdminOverview::class, 'index']);
        Route::get('devices', [AdminAuth::class, 'devices']);
        Route::get('seo', [\App\Http\Controllers\Admin\SeoController::class, 'show']);
        Route::put('seo', [\App\Http\Controllers\Admin\SeoController::class, 'update'])->middleware('admin.role:owner,manager');
        Route::put('account', [AdminAuth::class, 'updateAccount'])->middleware('throttle:10,1');
        Route::get('security', [AdminAuth::class, 'security'])->middleware('admin.role:owner');
        Route::put('security', [AdminAuth::class, 'updateSecurity'])->middleware(['admin.role:owner', 'throttle:10,1']);
        Route::delete('devices', [AdminAuth::class, 'forgetDevice']);
        Route::delete('devices/{id}', [AdminAuth::class, 'forgetDevice'])->whereNumber('id');
        Route::get('orders', [AdminOrders::class, 'index']);
        Route::get('orders/products', [AdminOrders::class, 'products']);
        Route::get('orders/{id}', [AdminOrders::class, 'show'])->whereNumber('id');
        Route::post('orders/{id}/status', [AdminOrders::class, 'status'])->whereNumber('id')->middleware('throttle:60,1');
        Route::post('orders/{id}/email', [AdminOrders::class, 'email'])->whereNumber('id')->middleware('throttle:20,1');
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('orders', [AdminOrders::class, 'store']);
            Route::post('orders/{id}', [AdminOrders::class, 'update'])->whereNumber('id');
            Route::delete('orders/{id}', [AdminOrders::class, 'destroy'])->whereNumber('id');
        });
        Route::get('product-page', [AdminProductPage::class, 'show']);
        Route::put('product-page', [AdminProductPage::class, 'update'])->middleware('admin.role:owner,manager');
        // الإشعارات: واتساب وإشعارات الجوال
        Route::get('notifications', [AdminNotifications::class, 'show']);
        Route::put('notifications', [AdminNotifications::class, 'update'])->middleware('admin.role:owner,manager');
        Route::post('notifications/test-whatsapp', [AdminNotifications::class, 'testWhatsApp'])->middleware(['admin.role:owner,manager', 'throttle:6,1']);
        Route::get('notifications/evolution', [AdminNotifications::class, 'evoStatus'])->middleware(['admin.role:owner,manager', 'throttle:60,1,evo']);
        Route::post('notifications/evolution/connect', [AdminNotifications::class, 'evoConnect'])->middleware(['admin.role:owner,manager', 'throttle:20,1,evoc']);
        Route::post('notifications/evolution/logout', [AdminNotifications::class, 'evoLogout'])->middleware(['admin.role:owner,manager', 'throttle:6,1,evol']);
        Route::post('push/subscribe', [AdminNotifications::class, 'subscribe'])->middleware('throttle:20,1');
        Route::delete('push/subscribe', [AdminNotifications::class, 'unsubscribe']);
        Route::post('push/test', [AdminNotifications::class, 'testPush'])->middleware('throttle:10,1');
        // النسخ الاحتياطي (المالك فقط)
        Route::middleware('admin.role:owner')->group(function () {
            Route::get('backups', [AdminBackups::class, 'index']);
            Route::post('backups', [AdminBackups::class, 'store'])->middleware('throttle:6,1');
            Route::post('backups/restore', [AdminBackups::class, 'restore'])->middleware('throttle:3,1');
            Route::get('backups/{name}/download', [AdminBackups::class, 'download'])->where('name', '[A-Za-z0-9._-]+\.zip');
            Route::delete('backups/{name}', [AdminBackups::class, 'destroy'])->where('name', '[A-Za-z0-9._-]+\.zip');
        });
        // الصفحات والفوتر والبنر الرئيسي
        Route::get('pages', [AdminPages::class, 'index']);
        Route::get('hero', [AdminPages::class, 'hero']);
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('pages', [AdminPages::class, 'store']);
            Route::post('pages/reorder', [AdminPages::class, 'reorder']);
            Route::post('pages/{id}', [AdminPages::class, 'update'])->whereNumber('id');
            Route::patch('pages/{id}', [AdminPages::class, 'quick'])->whereNumber('id');
            Route::delete('pages/{id}', [AdminPages::class, 'destroy'])->whereNumber('id');
            Route::put('footer', [AdminPages::class, 'footer']);
            Route::put('hero', [AdminPages::class, 'saveHero']);
        });
        Route::get('payments', [AdminPayments::class, 'show']);
        Route::put('payments', [AdminPayments::class, 'update'])->middleware('admin.role:owner,manager');
        Route::get('settings', [AdminSettings::class, 'show']);
        Route::put('settings', [AdminSettings::class, 'update'])->middleware('admin.role:owner,manager');
        Route::post('settings/test-mail', [AdminSettings::class, 'testMail'])->middleware(['admin.role:owner,manager', 'throttle:6,1']);
        Route::post('settings/logo', [AdminSettings::class, 'logo'])->middleware(['admin.role:owner,manager', 'throttle:20,1']);
        Route::delete('settings/logo', [AdminSettings::class, 'resetLogo'])->middleware('admin.role:owner,manager');

        // الأقسام: الجميع يعرض، والتعديل للمالك والمدير
        Route::get('categories', [AdminCategories::class, 'index']);
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('categories', [AdminCategories::class, 'store']);
            Route::post('categories/bulk', [AdminCategories::class, 'bulk']);
            Route::post('categories/{id}', [AdminCategories::class, 'update'])->whereNumber('id');
            Route::patch('categories/{id}/active', [AdminCategories::class, 'toggle'])->whereNumber('id');
            Route::post('categories/{id}/move', [AdminCategories::class, 'move'])->whereNumber('id');
            Route::delete('categories/{id}', [AdminCategories::class, 'destroy'])->whereNumber('id');
        });

        // واجهة المتجر (ترتيب أقسام الصفحة الرئيسية)
        Route::get('home-sections', [AdminHome::class, 'index']);
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('home-sections', [AdminHome::class, 'store']);
            Route::post('home-sections/reorder', [AdminHome::class, 'reorder']);
            Route::post('home-sections/{id}', [AdminHome::class, 'update'])->whereNumber('id');
            Route::patch('home-sections/{id}/active', [AdminHome::class, 'toggle'])->whereNumber('id');
            Route::post('home-sections/{id}/move', [AdminHome::class, 'move'])->whereNumber('id');
            Route::delete('home-sections/{id}', [AdminHome::class, 'destroy'])->whereNumber('id');
        });

        // العملاء
        Route::get('customers', [AdminCustomers::class, 'index']);
        Route::get('customers/{id}', [AdminCustomers::class, 'show'])->whereNumber('id');
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('customers/{id}', [AdminCustomers::class, 'update'])->whereNumber('id');
            Route::post('customers/{id}/action', [AdminCustomers::class, 'action'])->whereNumber('id')->middleware('throttle:30,1');
            Route::post('customers/{id}/addresses', [AdminCustomers::class, 'saveAddress'])->whereNumber('id');
            Route::post('customers/{id}/addresses/{aid}', [AdminCustomers::class, 'saveAddress'])->whereNumber(['id', 'aid']);
            Route::post('customers/{id}/addresses/{aid}/default', [AdminCustomers::class, 'defaultAddress'])->whereNumber(['id', 'aid']);
            Route::delete('customers/{id}/addresses/{aid}', [AdminCustomers::class, 'deleteAddress'])->whereNumber(['id', 'aid']);
        });

        // المنتجات
        Route::get('products', [AdminProducts::class, 'index']);
        Route::get('products/{id}', [AdminProducts::class, 'show'])->whereNumber('id');
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('products', [AdminProducts::class, 'store']);
            Route::post('products/bulk', [AdminProducts::class, 'bulk']);
            Route::post('products/{id}', [AdminProducts::class, 'update'])->whereNumber('id');
            Route::patch('products/{id}/visible', [AdminProducts::class, 'toggle'])->whereNumber('id');
            Route::post('products/{id}/duplicate', [AdminProducts::class, 'duplicate'])->whereNumber('id');
            Route::delete('products/{id}', [AdminProducts::class, 'destroy'])->whereNumber('id');
        });

        // العلامات التجارية
        Route::get('brands', [AdminBrands::class, 'index']);
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('brands', [AdminBrands::class, 'store']);
            Route::post('brands/bulk', [AdminBrands::class, 'bulk']);
            Route::post('brands/{id}', [AdminBrands::class, 'update'])->whereNumber('id');
            Route::patch('brands/{id}/active', [AdminBrands::class, 'toggle'])->whereNumber('id');
            Route::post('brands/{id}/move', [AdminBrands::class, 'move'])->whereNumber('id');
            Route::delete('brands/{id}', [AdminBrands::class, 'destroy'])->whereNumber('id');
        });

        // مكتبة الوسائط: الجميع يتصفح، والرفع والتعديل والحذف للمالك والمدير
        Route::get('media', [AdminMedia::class, 'index']);
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('media', [AdminMedia::class, 'store'])->middleware('throttle:120,1,media');
            Route::post('media/bulk', [AdminMedia::class, 'bulk']);
            Route::post('media/folders', [AdminMedia::class, 'storeFolder']);
            Route::post('media/folders/{id}', [AdminMedia::class, 'updateFolder'])->whereNumber('id');
            Route::delete('media/folders/{id}', [AdminMedia::class, 'destroyFolder'])->whereNumber('id');
            Route::post('media/{id}', [AdminMedia::class, 'update'])->whereNumber('id');
            Route::delete('media/{id}', [AdminMedia::class, 'destroy'])->whereNumber('id');
        });

        // إشعارات تطبيق الجوال (المالك والمدير)
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::get('app-push', [\App\Http\Controllers\Admin\AppPushController::class, 'index']);
            Route::put('app-push/settings', [\App\Http\Controllers\Admin\AppPushController::class, 'settings']);
            Route::post('app-push', [\App\Http\Controllers\Admin\AppPushController::class, 'store'])->middleware('throttle:20,1,apppush');
            Route::post('app-push/test', [\App\Http\Controllers\Admin\AppPushController::class, 'test'])->middleware('throttle:20,1,apppush');
            Route::post('app-push/{id}/cancel', [\App\Http\Controllers\Admin\AppPushController::class, 'cancel'])->whereNumber('id');
            Route::delete('app-push/{id}', [\App\Http\Controllers\Admin\AppPushController::class, 'destroy'])->whereNumber('id');
        });

        // تقييمات المنتجات: المراجعة والموافقة والرد والحذف
        Route::get('reviews', [\App\Http\Controllers\Admin\ReviewController::class, 'index']);
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::post('reviews/bulk', [\App\Http\Controllers\Admin\ReviewController::class, 'bulk']);
            Route::post('reviews/{id}/status', [\App\Http\Controllers\Admin\ReviewController::class, 'status'])->whereNumber('id');
            Route::post('reviews/{id}/reply', [\App\Http\Controllers\Admin\ReviewController::class, 'reply'])->whereNumber('id');
            Route::delete('reviews/{id}', [\App\Http\Controllers\Admin\ReviewController::class, 'destroy'])->whereNumber('id');
        });

        // تتبع نشاط العملاء وحظر عناوين IP (المالك والمدير فقط)
        Route::middleware('admin.role:owner,manager')->group(function () {
            Route::get('activity/live', [\App\Http\Controllers\Admin\ActivityController::class, 'live']);
            Route::get('activity', [\App\Http\Controllers\Admin\ActivityController::class, 'index']);
            Route::get('activity/export', [\App\Http\Controllers\Admin\ActivityController::class, 'export'])->middleware('throttle:10,1');
            Route::get('activity/ips', [\App\Http\Controllers\Admin\ActivityController::class, 'ips']);
            Route::get('activity/subject', [\App\Http\Controllers\Admin\ActivityController::class, 'subject']);
            Route::get('activity/settings', [\App\Http\Controllers\Admin\ActivityController::class, 'settings']);
            Route::put('activity/settings', [\App\Http\Controllers\Admin\ActivityController::class, 'updateSettings']);
            Route::post('activity/prune', [\App\Http\Controllers\Admin\ActivityController::class, 'prune'])->middleware('throttle:6,1');
            Route::get('ip-blocks', [\App\Http\Controllers\Admin\ActivityController::class, 'blocks']);
            Route::post('ip-blocks', [\App\Http\Controllers\Admin\ActivityController::class, 'storeBlock']);
            Route::put('ip-blocks/{id}', [\App\Http\Controllers\Admin\ActivityController::class, 'updateBlock'])->whereNumber('id');
            Route::delete('ip-blocks/{id}', [\App\Http\Controllers\Admin\ActivityController::class, 'destroyBlock'])->whereNumber('id');
        });

        // تحديث قاعدة البيانات بعد رفع نسخة جديدة (المالك فقط)
        Route::get('system/status', [AdminSystem::class, 'status']);
        Route::post('system/migrate', [AdminSystem::class, 'migrate'])->middleware('admin.role:owner');
    });

    // أي مسار API غير موجود
    Route::any('{any}', fn () => response()->json(['error' => ['message' => 'المسار غير موجود.']], 404))
        ->where('any', '.*');
});

// صفحة دخول لوحة التحكم: /admin أو الرابط السري الذي يختاره المالك (أي رابط آخر = الصفحة غير موجودة)
Route::get('{gate}', function (string $gate) {
    abort_unless(\App\Services\AdminGate::check($gate), 404);

    return response()->file(resource_path('pages/admin.html'), [
        'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer',
    ]);
})->where('gate', '[a-z0-9][a-z0-9_-]{4,63}');
