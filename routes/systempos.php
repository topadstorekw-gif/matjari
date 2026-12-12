<?php

/*
 * نقطة البيع (SYSTEMPOS) — الواجهات. هذا الملف يُحمَّل من routes/admin.php تحت البادئة systempos، فيعمل على:
 *  - /api/admin/systempos/*         صفحة /systempos على الويب (جلسة المدير + CSRF)
 *  - /api/mobile/admin/systempos/*  تطبيق إدارة المتجر على الآيفون (توكن Bearer)
 * نفس الصلاحيات (admin.role) ونفس قاعدة البيانات والمخزون.
 * التوثيق الكامل: SYSTEMPOS/API.md
 */

use App\Http\Controllers\Systempos\CountController as Counts;
use App\Http\Controllers\Systempos\MovementController as Movements;
use App\Http\Controllers\Systempos\OverviewController as Overview;
use App\Http\Controllers\Systempos\ProductController as Products;
use App\Http\Controllers\Systempos\PurchaseController as Purchases;
use App\Http\Controllers\Systempos\SupplierController as Suppliers;
use Illuminate\Support\Facades\Route;

Route::get('boot', [Overview::class, 'boot']);

// باقي الواجهات تحتاج جداول نقطة البيع («تحديث الآن» بعد رفع النسخة)
Route::middleware(\App\Http\Middleware\SystemposReady::class)->group(function () {
    Route::get('overview', [Overview::class, 'index']);

    // المنتجات (الكل يرى؛ الإضافة والتعديل للمالك والمدير؛ التكلفة تظهر للمالك والمدير فقط)
    Route::get('products', [Products::class, 'index']);
    Route::get('products/lookup', [Products::class, 'lookup'])->middleware('throttle:240,1,poslookup');
    Route::get('products/{id}', [Products::class, 'show'])->whereNumber('id');
    Route::get('products/{id}/history', [Products::class, 'history'])->whereNumber('id');
    Route::middleware('admin.role:owner,manager')->group(function () {
        Route::post('products', [Products::class, 'store']);
        Route::post('products/{id}', [Products::class, 'update'])->whereNumber('id');
        Route::post('products/{id}/flags', [Products::class, 'flags'])->whereNumber('id');
        Route::post('products/{id}/stock', [Products::class, 'stock'])->whereNumber('id');
        Route::post('products/{id}/barcode', [Products::class, 'barcode'])->whereNumber('id');
        Route::get('barcode/new', [Products::class, 'newCode']);
        Route::post('labels', [Products::class, 'labels']);
    });

    // حركة المخزون وقيمته
    Route::get('movements', [Movements::class, 'index']);
    Route::get('inventory/value', [Movements::class, 'value'])->middleware('admin.role:owner,manager');

    // الموردين والمشتريات (المالك والمدير)
    Route::middleware('admin.role:owner,manager')->group(function () {
        Route::get('suppliers', [Suppliers::class, 'index']);
        Route::get('suppliers/dues', [Suppliers::class, 'dues']);
        Route::post('suppliers', [Suppliers::class, 'store']);
        Route::get('suppliers/{id}', [Suppliers::class, 'show'])->whereNumber('id');
        Route::post('suppliers/{id}', [Suppliers::class, 'update'])->whereNumber('id');
        Route::post('suppliers/{id}/payments', [Suppliers::class, 'pay'])->whereNumber('id');
        Route::delete('payments/{id}', [Suppliers::class, 'deletePayment'])->whereNumber('id')->middleware('admin.role:owner');

        Route::get('purchases', [Purchases::class, 'index']);
        Route::post('purchases', [Purchases::class, 'store']);
        Route::get('purchases/{id}', [Purchases::class, 'show'])->whereNumber('id');
        Route::post('purchases/{id}', [Purchases::class, 'update'])->whereNumber('id');
        Route::post('purchases/{id}/receive', [Purchases::class, 'receive'])->whereNumber('id');
        Route::post('purchases/{id}/cancel', [Purchases::class, 'cancel'])->whereNumber('id');
        Route::delete('purchases/{id}', [Purchases::class, 'destroy'])->whereNumber('id');
    });

    // الجرد: الكل يعدّ، والاعتماد للمالك والمدير
    Route::get('counts', [Counts::class, 'index']);
    Route::post('counts', [Counts::class, 'store']);
    Route::get('counts/{id}', [Counts::class, 'show'])->whereNumber('id');
    Route::post('counts/{id}/items', [Counts::class, 'item'])->whereNumber('id')->middleware('throttle:600,1,poscount');
    Route::delete('counts/{id}/items/{variant}', [Counts::class, 'removeItem'])->whereNumber(['id', 'variant']);
    Route::post('counts/{id}/cancel', [Counts::class, 'cancel'])->whereNumber('id');
    Route::post('counts/{id}/apply', [Counts::class, 'apply'])->whereNumber('id')->middleware(['admin.role:owner,manager', 'throttle:10,1,posapply']);
});
