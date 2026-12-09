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
// صفحة Bio (روابط إنستغرام): بياناتها من لوحة التحكم ← الإعدادات ← صفحة Bio
Route::get('links', [\App\Http\Controllers\BioController::class, 'page']);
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
Route::get('feeds/google.xml', [StoreProductController::class, 'googleFeed'])->middleware('throttle:60,1,feed');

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
    Route::get('orders/invoice.pdf', [OrderController::class, 'invoicePdf'])->middleware('throttle:20,1,invoice');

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
    Route::prefix('admin')->middleware('auth:admin')->group(base_path('routes/admin.php'));

    // أي مسار API غير موجود
    // (مسارات تطبيق الآيفون /api/mobile/* في routes/mobile.php بدون جلسة أو CSRF)
    Route::any('{any}', fn () => response()->json(['error' => ['message' => 'المسار غير موجود.']], 404))
        ->where('any', '(?!mobile(/|$)).*');
});

// صفحة دخول لوحة التحكم: /admin أو الرابط السري الذي يختاره المالك (أي رابط آخر = الصفحة غير موجودة)
Route::get('{gate}', function (string $gate) {
    abort_unless(\App\Services\AdminGate::check($gate), 404);

    return response()->file(resource_path('pages/admin.html'), [
        'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer',
    ]);
})->where('gate', '[a-z0-9][a-z0-9_-]{4,63}');
