<?php

use App\Http\Controllers\Mobile\AppController;
use App\Http\Controllers\Mobile\AuthController;
use Illuminate\Support\Facades\Route;

/*
 * واجهات تطبيق إدارة المتجر على الآيفون (ControlAppAdmin) — كلها تحت /api/mobile
 * الدخول يرجع توكن Bearer. كل واجهات لوحة الويب متاحة أيضاً على /api/mobile/admin/* بنفس الصلاحيات.
 */

Route::get('info', [AuthController::class, 'info'])->middleware('throttle:60,1,mobinfo');

// الرفع التلقائي: GitHub Actions يستدعيها بعد رفع الملفات بـ FTP (برأس X-Deploy-Token) لتشغيل «تحديث الآن»
Route::post('deploy/finish', [\App\Http\Controllers\DeployController::class, 'finish'])->middleware('throttle:10,1,deploy');

Route::prefix('auth')->middleware('throttle:admin-auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('verify', [AuthController::class, 'verify']);
    Route::post('resend', [AuthController::class, 'resend']);
});

Route::middleware(['mobile.auth', 'throttle:240,1,mobile'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('sessions', [AuthController::class, 'sessions']);
    Route::delete('sessions/{id}', [AuthController::class, 'revoke'])->whereNumber('id');

    Route::get('dashboard', [AppController::class, 'dashboard']);
    Route::get('sync', [AppController::class, 'sync']);
    Route::post('device', [AppController::class, 'device'])->middleware('throttle:30,1,mobdev');
    Route::post('push/test', [AppController::class, 'testPush'])->middleware('throttle:10,1,mobpush');

    Route::middleware('admin.role:owner')->group(function () {
        Route::get('apns', [AppController::class, 'apnsShow']);
        Route::put('apns', [AppController::class, 'apnsUpdate'])->middleware('throttle:10,1,mobapns');
    });
    Route::middleware('admin.role:owner,manager')->group(function () {
        Route::post('products/{id}/stock', [AppController::class, 'stock'])->whereNumber('id');
        Route::put('store-status', [AppController::class, 'storeStatus']);
    });

    // كل واجهات لوحة التحكم (نفس ملف لوحة الويب)
    Route::prefix('admin')->group(base_path('routes/admin.php'));
});

Route::any('{any}', fn () => response()->json(['error' => ['message' => 'المسار غير موجود.']], 404))->where('any', '.*');
