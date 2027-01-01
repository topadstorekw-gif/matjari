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
 * واجهات لوحة التحكم. تُحمَّل مرتين:
 *  - /api/admin/*         للوحة الويب (جلسة + CSRF، حارس auth:admin)
 *  - /api/mobile/admin/*  لتطبيق الآيفون (توكن Bearer، Middleware mobile.auth)
 * أي مسار يُضاف هنا يظهر في الاثنين تلقائياً بنفس الصلاحيات (admin.role).
 */

// الطلبات والصفحة الرئيسية
Route::get('overview', [AdminOverview::class, 'index']);
Route::get('devices', [AdminAuth::class, 'devices']);
Route::get('seo', [\App\Http\Controllers\Admin\SeoController::class, 'show']);
Route::put('seo', [\App\Http\Controllers\Admin\SeoController::class, 'update'])->middleware('admin.role:owner,manager');
Route::put('seo/merchant', [\App\Http\Controllers\Admin\SeoController::class, 'updateMerchant'])->middleware('admin.role:owner,manager');
Route::put('account', [AdminAuth::class, 'updateAccount'])->middleware('throttle:10,1');
Route::get('security', [AdminAuth::class, 'security'])->middleware('admin.role:owner');
Route::put('security', [AdminAuth::class, 'updateSecurity'])->middleware(['admin.role:owner', 'throttle:10,1']);
Route::put('security/otp', [AdminAuth::class, 'updateOtp'])->middleware(['admin.role:owner', 'throttle:10,1,otp']);
// قفل اللوحة عند عدم الاستخدام: الإعداد للمالك، ورمز PIN لكل مدير لنفسه
Route::get('security/lock', [AdminAuth::class, 'lockInfo']);
Route::put('security/lock', [AdminAuth::class, 'updateLock'])->middleware(['admin.role:owner', 'throttle:10,1,idle-lock']);
Route::put('security/pin', [AdminAuth::class, 'updatePin'])->middleware('throttle:10,1,admin-pin');
Route::delete('devices', [AdminAuth::class, 'forgetDevice']);
Route::delete('devices/{id}', [AdminAuth::class, 'forgetDevice'])->whereNumber('id');
Route::get('orders', [AdminOrders::class, 'index']);
Route::get('orders/products', [AdminOrders::class, 'products']);
Route::get('orders/{id}', [AdminOrders::class, 'show'])->whereNumber('id');
Route::get('orders/{id}/customer-info', [AdminOrders::class, 'customerInfo'])->whereNumber('id');
Route::get('orders/{id}/invoice.pdf', [AdminOrders::class, 'invoicePdf'])->whereNumber('id')->middleware('throttle:30,1,invoice');
Route::post('orders/{id}/status', [AdminOrders::class, 'status'])->whereNumber('id')->middleware('throttle:60,1');
Route::put('orders/{id}/shipment', [AdminOrders::class, 'shipment'])->whereNumber('id')->middleware('throttle:60,1');
Route::put('orders/{id}/serials', [AdminOrders::class, 'serials'])->whereNumber('id')->middleware('throttle:60,1');
Route::post('orders/{id}/email', [AdminOrders::class, 'email'])->whereNumber('id')->middleware('throttle:20,1');
Route::post('orders/{id}/courier-out', [AdminOrders::class, 'courierOut'])->whereNumber('id')->middleware('throttle:20,1');
Route::middleware('admin.role:owner,manager')->group(function () {
    Route::post('orders', [AdminOrders::class, 'store']);
    Route::post('orders/{id}', [AdminOrders::class, 'update'])->whereNumber('id');
    Route::delete('orders/{id}', [AdminOrders::class, 'destroy'])->whereNumber('id');
    Route::put('orders/{id}/delivery-cost', [AdminOrders::class, 'deliveryCost'])->whereNumber('id');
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
    Route::put('backups/auto', [AdminBackups::class, 'saveAuto'])->middleware('throttle:20,1,bkauto');
    Route::put('backups/r2', [AdminBackups::class, 'saveR2'])->middleware('throttle:20,1,bkr2');
    Route::post('backups/auto/run', [AdminBackups::class, 'runAuto'])->middleware('throttle:4,10,bkrun');
    Route::get('backups/{name}/download', [AdminBackups::class, 'download'])->where('name', '[A-Za-z0-9._-]+\.zip');
    Route::delete('backups/{name}', [AdminBackups::class, 'destroy'])->where('name', '[A-Za-z0-9._-]+\.zip');
});
// الصفحات والفوتر والبنر الرئيسي
Route::get('pages', [AdminPages::class, 'index']);
Route::get('hero', [AdminPages::class, 'hero']);
Route::get('slider', [\App\Http\Controllers\Admin\SliderController::class, 'show']);
Route::get('slider/products', [\App\Http\Controllers\Admin\CouponController::class, 'products']);
Route::middleware('admin.role:owner,manager')->group(function () {
    Route::post('pages', [AdminPages::class, 'store']);
    Route::post('pages/reorder', [AdminPages::class, 'reorder']);
    Route::post('pages/{id}', [AdminPages::class, 'update'])->whereNumber('id');
    Route::patch('pages/{id}', [AdminPages::class, 'quick'])->whereNumber('id');
    Route::delete('pages/{id}', [AdminPages::class, 'destroy'])->whereNumber('id');
    Route::put('footer', [AdminPages::class, 'footer']);
    Route::put('hero', [AdminPages::class, 'saveHero']);
    Route::put('slider', [\App\Http\Controllers\Admin\SliderController::class, 'save']);
});
// صفحة Bio (/links)
Route::get('bio', [\App\Http\Controllers\Admin\BioController::class, 'show']);
Route::put('bio', [\App\Http\Controllers\Admin\BioController::class, 'update'])->middleware('admin.role:owner,manager');
Route::post('bio/preview', [\App\Http\Controllers\Admin\BioController::class, 'preview'])->middleware('throttle:120,1,bio');
// نافذة أول زيارة في المتجر (إعلانات popup)
Route::get('popup', [\App\Http\Controllers\Admin\PopupController::class, 'show']);
Route::put('popup', [\App\Http\Controllers\Admin\PopupController::class, 'update'])->middleware('admin.role:owner,manager');
Route::get('changelog', [\App\Http\Controllers\Admin\ChangelogController::class, 'index']);
// زر «حدّث المتجر» (المالك): مفتاح GitHub، فحص، تنزيل وتركيب، تحديث قاعدة البيانات، رجوع
Route::middleware('admin.role:owner')->prefix('updater')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\UpdaterController::class, 'show']);
    Route::put('token', [\App\Http\Controllers\Admin\UpdaterController::class, 'token'])->middleware('throttle:10,1,updtok');
    Route::get('check', [\App\Http\Controllers\Admin\UpdaterController::class, 'check'])->middleware('throttle:30,1,updchk');
    Route::post('install', [\App\Http\Controllers\Admin\UpdaterController::class, 'install'])->middleware('throttle:5,1,updins');
    Route::post('finish', [\App\Http\Controllers\Admin\UpdaterController::class, 'finish']);
    Route::post('rollback', [\App\Http\Controllers\Admin\UpdaterController::class, 'rollback']);
});
Route::get('payments', [AdminPayments::class, 'show']);
Route::put('payments', [AdminPayments::class, 'update'])->middleware('admin.role:owner,manager');
Route::get('settings', [AdminSettings::class, 'show']);
Route::put('settings', [AdminSettings::class, 'update'])->middleware('admin.role:owner,manager');
Route::get('appearance', [AdminSettings::class, 'appearance']);
Route::put('appearance', [AdminSettings::class, 'saveAppearance'])->middleware('admin.role:owner,manager');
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
Route::get('customers/{id}/info', [AdminCustomers::class, 'info'])->whereNumber('id');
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
Route::get('products/super-sources', [AdminProducts::class, 'superSources']);   // «المنتج الخارق»: منتجات فيها بلوكات للنسخ منها
Route::middleware('admin.role:owner,manager')->group(function () {
    Route::post('products', [AdminProducts::class, 'store']);
    Route::post('products/bulk', [AdminProducts::class, 'bulk']);
    Route::post('products/{id}', [AdminProducts::class, 'update'])->whereNumber('id');
    Route::patch('products/{id}/quick', [AdminProducts::class, 'quick'])->whereNumber('id');
    Route::patch('products/{id}/visible', [AdminProducts::class, 'toggle'])->whereNumber('id');
    Route::post('products/{id}/duplicate', [AdminProducts::class, 'duplicate'])->whereNumber('id');
    Route::delete('products/{id}', [AdminProducts::class, 'destroy'])->whereNumber('id');
});

// الكوبونات والعروض
Route::get('coupons', [\App\Http\Controllers\Admin\CouponController::class, 'index']);
Route::get('coupons/products', [\App\Http\Controllers\Admin\CouponController::class, 'products']);
Route::middleware('admin.role:owner,manager')->group(function () {
    Route::post('coupons', [\App\Http\Controllers\Admin\CouponController::class, 'store']);
    Route::put('coupons/settings', [\App\Http\Controllers\Admin\CouponController::class, 'settings']);
    Route::put('coupons/{id}', [\App\Http\Controllers\Admin\CouponController::class, 'update'])->whereNumber('id');
    Route::patch('coupons/{id}/active', [\App\Http\Controllers\Admin\CouponController::class, 'toggle'])->whereNumber('id');
    Route::delete('coupons/{id}', [\App\Http\Controllers\Admin\CouponController::class, 'destroy'])->whereNumber('id');
});

// أنواع الأجهزة («شنو جهازك؟» في صفحة القسم)
Route::get('fit-devices', [\App\Http\Controllers\Admin\FitDeviceController::class, 'index']);
Route::middleware('admin.role:owner,manager')->controller(\App\Http\Controllers\Admin\FitDeviceController::class)->group(function () {
    Route::post('fit-devices', 'store');
    Route::post('fit-devices/{id}', 'update')->whereNumber('id');
    Route::patch('fit-devices/{id}/active', 'toggle')->whereNumber('id');
    Route::post('fit-devices/{id}/move', 'move')->whereNumber('id');
    Route::delete('fit-devices/{id}', 'destroy')->whereNumber('id');
});

// العلامات التجارية
Route::get('brands', [AdminBrands::class, 'index']);
Route::middleware('admin.role:owner,manager')->group(function () {
    Route::post('brands', [AdminBrands::class, 'store']);
    Route::post('brands/bulk', [AdminBrands::class, 'bulk']);
    Route::put('brands/home', [AdminBrands::class, 'home']);
    Route::put('brands/home-style', [AdminBrands::class, 'setHomeStyle']);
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
    Route::post('media/drop-old', [AdminMedia::class, 'dropOld']);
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
    // التحكم بالتطبيق (تحديث إجباري/صيانة) + النافذة الإعلانية + الإحصاءات
    Route::get('app-manage', [\App\Http\Controllers\Admin\AppManageController::class, 'show']);
    Route::put('app-manage/control', [\App\Http\Controllers\Admin\AppManageController::class, 'control']);
    Route::put('app-manage/card-style', [\App\Http\Controllers\Admin\AppManageController::class, 'cardStyle']);
    Route::put('app-manage/font-style', [\App\Http\Controllers\Admin\AppManageController::class, 'fontStyle']);
    Route::put('app-manage/look', [\App\Http\Controllers\Admin\AppManageController::class, 'look']);
    Route::put('app-manage/popup', [\App\Http\Controllers\Admin\AppManageController::class, 'popup']);
    Route::put('app-manage/stories', [\App\Http\Controllers\Admin\AppManageController::class, 'stories']);
    Route::put('app-manage/week', [\App\Http\Controllers\Admin\AppManageController::class, 'week']);
    Route::get('app-manage/errors', [\App\Http\Controllers\Admin\AppManageController::class, 'errors']);
    Route::delete('app-manage/errors/{id?}', [\App\Http\Controllers\Admin\AppManageController::class, 'deleteError'])->whereNumber('id');
    Route::get('app-manage/stats', [\App\Http\Controllers\Admin\AppManageController::class, 'stats'])->middleware('throttle:30,1,appstats');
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
    // الحسابات المحذوفة (نسخة كاملة + الحظر)
    Route::get('deleted-customers', [\App\Http\Controllers\Admin\DeletedCustomerController::class, 'index']);
    Route::get('deleted-customers/{id}', [\App\Http\Controllers\Admin\DeletedCustomerController::class, 'show'])->whereNumber('id');
    Route::put('deleted-customers/{id}', [\App\Http\Controllers\Admin\DeletedCustomerController::class, 'update'])->whereNumber('id');
    Route::post('deleted-customers/{id}/block-ips', [\App\Http\Controllers\Admin\DeletedCustomerController::class, 'blockIps'])->whereNumber('id');
    Route::delete('deleted-customers/{id}', [\App\Http\Controllers\Admin\DeletedCustomerController::class, 'destroy'])->whereNumber('id')->middleware('admin.role:owner');
    Route::get('ip-blocks', [\App\Http\Controllers\Admin\ActivityController::class, 'blocks']);
    Route::post('ip-blocks', [\App\Http\Controllers\Admin\ActivityController::class, 'storeBlock']);
    Route::put('ip-blocks/{id}', [\App\Http\Controllers\Admin\ActivityController::class, 'updateBlock'])->whereNumber('id');
    Route::delete('ip-blocks/{id}', [\App\Http\Controllers\Admin\ActivityController::class, 'destroyBlock'])->whereNumber('id');
});

// تحديث قاعدة البيانات بعد رفع نسخة جديدة (المالك فقط)
Route::get('system/status', [AdminSystem::class, 'status']);
Route::post('system/migrate', [AdminSystem::class, 'migrate'])->middleware('admin.role:owner');

// أسئلة المنتجات (الرد والنشر والحذف)
Route::get('questions', [\App\Http\Controllers\Admin\QuestionController::class, 'index']);
Route::middleware('admin.role:owner,manager,staff')->group(function () {
    Route::put('questions/{id}', [\App\Http\Controllers\Admin\QuestionController::class, 'update'])->whereNumber('id');
    Route::delete('questions/{id}', [\App\Http\Controllers\Admin\QuestionController::class, 'destroy'])->whereNumber('id');
});

// طلبات الإرجاع والاستبدال + إعدادات الإلغاء والإرجاع
Route::get('returns', [\App\Http\Controllers\Admin\ReturnController::class, 'index']);
Route::put('returns/{id}', [\App\Http\Controllers\Admin\ReturnController::class, 'update'])->whereNumber('id');
Route::put('returns-settings', [\App\Http\Controllers\Admin\ReturnController::class, 'settings'])->middleware('admin.role:owner,manager');

// نقطة البيع والمخزون والمشتريات (SYSTEMPOS) — /api/admin/systempos/* و /api/mobile/admin/systempos/*
Route::prefix('systempos')->group(base_path('routes/systempos.php'));
