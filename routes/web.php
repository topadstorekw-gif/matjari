<?php

use App\Http\Controllers\Admin\AuthController as AdminAuth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * صفحات المتجر ملفات HTML ثابتة داخل public/ ويعرضها السيرفر مباشرة.
 * هنا فقط مسارات الـ API، وكلها داخل مجموعة web لتعمل الجلسات وحماية CSRF.
 */

// الصفحة الرئيسية (لو كان index.php قبل index.html في إعدادات السيرفر)
Route::get('/', fn () => response()->file(public_path('index.html')));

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

    // أي مسار API غير موجود
    Route::any('{any}', fn () => response()->json(['error' => ['message' => 'المسار غير موجود.']], 404))
        ->where('any', '.*');
});
