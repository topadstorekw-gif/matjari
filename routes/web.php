<?php

use App\Http\Controllers\Admin\AuthController as AdminAuth;
use App\Http\Controllers\Admin\BrandController as AdminBrands;
use App\Http\Controllers\Admin\CategoryController as AdminCategories;
use App\Http\Controllers\Admin\HomeSectionController as AdminHome;
use App\Http\Controllers\AppDeviceController;
use App\Http\Controllers\BioController;
use App\Http\Controllers\CustomerAccountController as Account;
use App\Http\Controllers\CustomerAuthController as CustomerAuth;
use App\Http\Controllers\OrderActionsController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductQuestionController;
use App\Http\Controllers\OrderTrackController;
use App\Http\Controllers\ShippingController;
use App\Http\Controllers\StockAlertController;
use App\Http\Controllers\StoreBrandController;
use App\Http\Controllers\StoreAllController;
use App\Http\Controllers\StoreCategoryController;
use App\Http\Controllers\StoreCollectionController;
use App\Http\Controllers\StoreDealsController;
use App\Http\Controllers\StoreHomeController;
use App\Http\Controllers\StorePageController;
use App\Http\Controllers\StoreProductController;
use App\Http\Controllers\StoreReviewController;
use App\Http\Controllers\StoreSearchController;
use App\Http\Controllers\TrackController;
use App\Http\Middleware\SecurityHeaders;
use App\Services\AdminGate;
use App\Services\Settings;
use App\Services\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * صفحات المتجر ملفات HTML ثابتة داخل public/ ويعرضها السيرفر مباشرة.
 * هنا فقط مسارات الـ API، وكلها داخل مجموعة web لتعمل الجلسات وحماية CSRF.
 */

// الصفحة الرئيسية (لو كان index.php قبل index.html في إعدادات السيرفر)
Route::get('/', [StoreHomeController::class, 'home']);

// روابط بدون .html: /account /cart /checkout /admin /dashboard ... (والروابط القديمة .html تُحوَّل لها في .htaccess)
Route::get('brands', [StoreHomeController::class, 'brands']);
foreach (['account', 'cart', 'checkout', 'order', 'search', 'track'] as $page) {
    Route::get($page, fn () => app(StoreHomeController::class)->private($page));
}
// صفحة Bio (روابط إنستغرام): بياناتها من لوحة التحكم ← الإعدادات ← صفحة Bio
Route::get('links', [BioController::class, 'page']);
// نقطة البيع والمخزون أصبحت داخل لوحة التحكم (#pos)، والرابط القديم يحوّل لها. الواجهات في routes/systempos.php
Route::redirect('systempos', '/dashboard#pos/sell');
// إيصال نقطة البيع (رابط سري من QR الإيصال أو واتساب)
Route::get('r/{key}', [\App\Http\Controllers\Systempos\ReceiptController::class, 'show'])->where('key', '[a-z0-9]{24}')->middleware('throttle:60,1,receipt');
Route::get('r/{key}/pdf', [\App\Http\Controllers\Systempos\ReceiptController::class, 'pdf'])->where('key', '[a-z0-9]{24}')->middleware('throttle:30,1,receipt');
// أمر الشراء للمورد (رابط في رسالة الواتساب)
Route::get('po/{key}', [\App\Http\Controllers\Systempos\PurchaseController::class, 'shared'])->where('key', '[a-z0-9]{24}')->middleware('throttle:30,1,receipt');
Route::get('dashboard', fn () => response()->file(public_path('dashboard.html'), ['Cache-Control' => 'no-cache', 'X-Robots-Tag' => 'noindex, nofollow']));

// صفحة المنتج بوسوم SEO من الخادم، وخريطة الموقع وملف robots لمحركات البحث
Route::get('p/{slug}', [StoreProductController::class, 'page'])->where('slug', '[^/]+');
Route::get('c/{slug}', [StoreCategoryController::class, 'page'])->where('slug', '[^/]+');
Route::get('b/{slug}', [StoreBrandController::class, 'page'])->where('slug', '[^/]+');
Route::get('deals', [StoreDealsController::class, 'page']);
Route::get('products', [StoreAllController::class, 'page']);   // «كل المنتجات»
Route::get('h/{section}/{card}', [StoreCollectionController::class, 'page'])->whereNumber(['section', 'card']);
Route::get('page/{slug}', [StorePageController::class, 'page'])->where('slug', '[^/]+');
// رابط قصير للمنتج برقمه (من السلة): يحوّل لصفحة المنتج
Route::get('item/{id}', function (int $id) {
    $slug = DB::table('products')->where('id', $id)->value('slug');

    return $slug ? redirect('/p/'.rawurlencode($slug), 301) : redirect('/search');
})->whereNumber('id');
Route::get('sitemap.xml', [StoreProductController::class, 'sitemap']);
Route::get('robots.txt', [StoreProductController::class, 'robots']);
// روابط المنتجات والأقسام والعلامات تفتح في تطبيق الآيفون إذا كان مثبتاً (Universal Links، من التطبيق 1.0.3):
// أبل تقرأ هذا الملف من الدومين. المعرّف = Team ID + Bundle ID، وباقي الروابط (السلة، الدفع، الطلب...) تبقى في المتصفح
Route::get('.well-known/apple-app-site-association', fn () => response()->json(['applinks' => ['details' => [[
    'appIDs' => ['9FXY974VSP.com.topadstore.topad'],
    'components' => [['/' => '/p/*'], ['/' => '/c/*'], ['/' => '/b/*']],
]]]], 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES));
// نفسه لتطبيق الأندرويد (App Links): بصمات شهادات التوقيع، وهي علنية وليست المفتاح. تُقبل أي واحدة منها، فلا تُحذف القديمة
Route::get('.well-known/assetlinks.json', fn () => response()->json([[
    'relation' => ['delegate_permission/common.handle_all_urls'],
    'target' => ['namespace' => 'android_app', 'package_name' => 'com.topadstore.app', 'sha256_cert_fingerprints' => [
        'BA:23:BB:E0:B1:26:7A:93:FB:BC:28:ED:AD:FC:17:12:2E:BF:76:64:D0:35:74:1E:2E:5D:A0:B9:B7:0C:E1:C3', // Google Play: أندرويد 16 وأقل
        '51:7D:52:41:45:83:C0:62:27:0F:7F:DA:98:16:BA:E8:8D:38:63:DA:9C:CA:4B:12:CA:5E:FA:0D:98:85:42:8E', // Google Play: أندرويد 17 وأعلى
        '2B:51:03:F9:F1:5E:21:5B:21:02:45:78:F3:91:2B:B5:7B:66:7F:15:00:83:07:AD:E5:76:0A:9C:FB:9C:DA:8F', // Google Play: أندرويد 17 وأعلى (المفتاح الثاني)
        'D9:FD:49:0E:2B:FE:CF:4C:24:89:84:94:A3:E3:59:9C:B8:F8:D5:40:36:C2:AE:CF:C5:F4:29:DF:56:75:44:C2', // مفتاح الرفع: هواوي ونسخ التجربة
    ]],
]], 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES));
// رابط واحد للتطبيق (رمز QR في نافذة أول زيارة على الكمبيوتر): الآيفون لـ App Store والأندرويد لـ Google Play، وغيرهم لصفحة الروابط
Route::get('app', function (\Illuminate\Http\Request $r) {
    $a = \App\Services\StorePopup::apps();
    $ua = (string) $r->userAgent();
    $to = match (true) {
        (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => $a['ios'],
        (bool) preg_match('/Android/i', $ua) => $a['android'],
        default => null,
    };

    return redirect()->away($to ?? url('/links'), 302, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
});
Route::get('app/qr', fn () => response(\App\Services\Systempos\Qr::svg(\App\Services\SiteUrl::to('/app')), 200,
    ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=3600', 'X-Robots-Tag' => 'noindex']))->middleware('throttle:60,1,appqr');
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
            Route::post('reset', [AdminAuth::class, 'reset']);
        });
        Route::post('logout', [AdminAuth::class, 'logout']);
        Route::get('me', [AdminAuth::class, 'me'])->middleware('auth:admin');
        // قفل اللوحة عند عدم الاستخدام (AdminLock): الحركة، القفل، الفتح برمز PIN
        Route::middleware('auth:admin')->group(function () {
            Route::post('ping', [AdminAuth::class, 'ping'])->middleware('throttle:60,1,admin-ping');
            Route::post('lock', [AdminAuth::class, 'lock']);
            Route::post('unlock', [AdminAuth::class, 'unlock'])->middleware('throttle:10,1,admin-unlock');
        });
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
            Route::post('login-whatsapp', [CustomerAuth::class, 'loginWhatsApp']);
            Route::post('login-whatsapp/verify', [CustomerAuth::class, 'loginWhatsAppVerify']);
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
            Route::get('reviews', [Account::class, 'reviews']);
            Route::get('questions', [Account::class, 'questions']);
        });
    });

    // حساب الشحن في صفحة الدفع (الكويت سعر ثابت، وباقي الدول بالوزن)
    Route::post('shipping/quote', [ShippingController::class, 'quote'])->middleware('throttle:60,1,quote');

    // الطلبات: إنشاء الطلب (تحقق كامل من المخزون والأسعار) وصفحة «تم الطلب» والفاتورة
    Route::post('orders', [OrderController::class, 'store'])->middleware(['throttle:10,1', 'customer.active']);   // العميل الموقوف لا يطلب حتى لو كان داخلاً
    Route::get('orders/view', [OrderController::class, 'view'])->middleware('throttle:60,1,orderview');
    Route::get('orders/invoice.pdf', [OrderController::class, 'invoicePdf'])->middleware('throttle:20,1,invoice');
    // إلغاء الطلب وطلب الإرجاع/الاستبدال من العميل (بمفتاح رابط الطلب)
    Route::get('orders/reasons', [OrderActionsController::class, 'reasons'])->middleware('throttle:60,1,orderreasons');
    Route::post('orders/cancel', [OrderActionsController::class, 'cancel'])->middleware('throttle:10,1,ordercancel');
    Route::post('orders/return', [OrderActionsController::class, 'return'])->middleware('throttle:10,1,orderreturn');
    Route::post('orders/delivery-feedback', [OrderActionsController::class, 'deliveryFeedback'])->middleware('throttle:10,1,orderfeedback');
    // الكوبونات والعروض: حساب الخصم في السلة وصفحة الدفع
    Route::post('cart/discount', [\App\Http\Controllers\CartDiscountController::class, 'check'])->middleware('throttle:60,1,discount');
    // تتبع الطلب (/track): رقم الطلب + الجوال/البريد، أو رمز تحقق على الجوال (واتساب) أو البريد
    Route::prefix('track-order')->middleware('throttle:20,1,trackorder')->group(function () {
        Route::post('lookup', [OrderTrackController::class, 'lookup']);
        Route::post('send', [OrderTrackController::class, 'send']);
        Route::post('verify', [OrderTrackController::class, 'verify']);
    });

    // شجرة أقسام المتجر الظاهرة (نافذة الأقسام في كل الصفحات)
    Route::get('categories', fn () => response()->json(['categories' => AdminCategories::publicTree()])->header('Cache-Control', SecurityHeaders::BROWSER_CACHE_HEADER));

    // الصفحة الرئيسية للمتجر: الأقسام بالترتيب ومنتجاتها
    Route::get('home', fn () => StoreHomeController::apiData() + \App\Services\AppStories::payload());   // stories للتطبيق فقط (ليست في صفحة المتجر)
    // اسم المتجر وشعاره والفوتر لكل الصفحات
    Route::get('site', fn () => response()->json(Site::data())->header('Cache-Control', SecurityHeaders::BROWSER_CACHE_HEADER));

    // البحث في المنتجات (البحث المباشر وصفحة النتائج)
    Route::get('search', [StoreSearchController::class, 'search'])->middleware('throttle:120,1,search');
    Route::get('products/{id}/blocks', [StoreProductController::class, 'blocks'])->whereNumber('id')->middleware('throttle:120,1,blocks');
    Route::get('recommend', [StoreProductController::class, 'recommend'])->middleware('throttle:120,1,recommend');
    Route::post('products/{id}/notify', [StockAlertController::class, 'store'])->whereNumber('id')->middleware('throttle:10,1');

    // تتبع أحداث السلة (السلة في متصفح الزائر)
    Route::post('track', [TrackController::class, 'store'])->middleware('throttle:120,1,track');

    // تقييمات المنتجات: العرض للجميع، والإضافة والتعديل والحذف للعميل الذي اشترى المنتج
    // تطبيق الجوال: إعدادات الإشعارات وتسجيل الجهاز
    Route::get('app/config', [AppDeviceController::class, 'config'])->middleware('throttle:60,1,appcfg');
    Route::post('app/devices', [AppDeviceController::class, 'register'])->middleware('throttle:30,1,appdev');
    Route::post('app/cart', [AppDeviceController::class, 'cart'])->middleware('throttle:60,1,appcart');
    Route::post('app/errors', [AppDeviceController::class, 'error'])->middleware('throttle:20,1,apperrors');
    Route::post('app/stock-alert', [AppDeviceController::class, 'stockAlert'])->middleware('throttle:20,1,appstock');
    Route::post('app/inbox', [AppDeviceController::class, 'inbox'])->middleware('throttle:60,1,appinbox');
    Route::post('app/inbox/read', [AppDeviceController::class, 'inboxRead'])->middleware('throttle:60,1,appinboxr');
    Route::post('app/favorites', [AppDeviceController::class, 'favorites'])->middleware('throttle:30,1,appfav');
    Route::get('products/{id}/questions', [ProductQuestionController::class, 'index'])->whereNumber('id')->middleware('throttle:120,1,questions');
    Route::post('products/{id}/questions', [ProductQuestionController::class, 'store'])->whereNumber('id')
        ->middleware(['auth:customer', 'customer.active', 'throttle:10,1,askq']);
    Route::get('products/{id}/reviews', [StoreReviewController::class, 'index'])->whereNumber('id')->middleware('throttle:120,1,reviews');
    Route::middleware(['auth:customer', 'customer.active', 'throttle:10,1'])->group(function () {
        Route::post('products/{id}/reviews', [StoreReviewController::class, 'store'])->whereNumber('id');
        Route::put('reviews/{id}', [StoreReviewController::class, 'update'])->whereNumber('id');
        Route::delete('reviews/{id}', [StoreReviewController::class, 'destroy'])->whereNumber('id');
    });

    // صفحة القسم: القسم وأقسامه الفرعية ومنتجاته
    Route::get('categories/{slug}', [StoreCategoryController::class, 'json'])->where('slug', '[^/]+');
    Route::get('brands/{slug}', [StoreBrandController::class, 'json'])->where('slug', '[^/]+');
    Route::get('deals', [StoreDealsController::class, 'json']);
    Route::get('catalog', [StoreAllController::class, 'json']);   // «كل المنتجات» — للتطبيق
    // «عرض المزيد» في بطاقة الأقسام (/h/{section}/{card}) — للتطبيق
    Route::get('collections/{section}/{card}', [StoreCollectionController::class, 'json'])->whereNumber(['section', 'card']);

    // منتجات بأرقامها (مفضلة تطبيق الجوال)
    Route::get('products', [StoreProductController::class, 'byIds'])->middleware('throttle:120,1,productids');

    // بيانات منتج للعملاء
    Route::get('products/{slug}', [StoreProductController::class, 'json'])->where('slug', '[^/]+');

    // العلامات التجارية الظاهرة (الصفحة الرئيسية وصفحة كل الشركات)
    Route::get('brands', fn () => response()->json(['brands' => AdminBrands::publicListWithCounts()])->header('Cache-Control', SecurityHeaders::BROWSER_CACHE_HEADER));

    // ===== لوحة التحكم (تتطلب دخول المدير) =====
    // AdminIdleLock: اللوحة المقفلة بعد عدم الاستخدام ترجع 423 حتى يُدخل رمز PIN (الويب فقط، لا تطبيق الآيفون)
    Route::prefix('admin')->middleware(['auth:admin', \App\Http\Middleware\AdminIdleLock::class, \App\Http\Middleware\PosDeviceLock::class])->group(base_path('routes/admin.php'));

    // أي مسار API غير موجود
    // (مسارات تطبيق الآيفون /api/mobile/* في routes/mobile.php بدون جلسة أو CSRF)
    Route::any('{any}', fn () => response()->json(['error' => ['message' => 'المسار غير موجود.']], 404))
        ->where('any', '(?!mobile(/|$)).*');
});

// رابط استعادة كلمة مرور المدير من البريد (موقّع): يفتح نموذج كلمة المرور الجديدة في صفحة الدخول نفسها
Route::get('{gate}/reset/{id}', [AdminAuth::class, 'resetLink'])->where(['gate' => '[a-z0-9][a-z0-9_-]{4,63}', 'id' => '[0-9]{1,18}'])
    ->middleware('throttle:30,1,adminreset')->name('admin.reset');

// صفحة دخول لوحة التحكم: /admin أو الرابط السري الذي يختاره المالك (أي رابط آخر = الصفحة غير موجودة)
Route::get('{gate}', function (string $gate) {
    abort_unless(AdminGate::check($gate), 404);

    return response()->file(resource_path('pages/admin.html'), [
        'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer',
    ]);
})->where('gate', '[a-z0-9][a-z0-9_-]{4,63}');
