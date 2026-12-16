<?php

/*
 * نقطة البيع (SYSTEMPOS) — الواجهات. هذا الملف يُحمَّل من routes/admin.php تحت البادئة systempos، فيعمل على:
 *  - /api/admin/systempos/*         نقطة البيع داخل لوحة التحكم (/dashboard#pos، جلسة المدير + CSRF)
 *  - /api/mobile/admin/systempos/*  تطبيق إدارة المتجر على الآيفون (توكن Bearer)
 * نفس الصلاحيات (admin.role) ونفس قاعدة البيانات والمخزون.
 * التوثيق الكامل: docs/POS_API.md
 */

use App\Http\Controllers\Systempos\CashierController as Cashiers;
use App\Http\Controllers\Systempos\CustomerController as Customers;
use App\Http\Controllers\Systempos\ExpenseController as Expenses;
use App\Http\Controllers\Systempos\MoneyController as Money;
use App\Http\Controllers\Systempos\MovementController as Movements;
use App\Http\Controllers\Systempos\OverviewController as Overview;
use App\Http\Controllers\Systempos\ProductController as Products;
use App\Http\Controllers\Systempos\PurchaseController as Purchases;
use App\Http\Controllers\Systempos\ReportController as Reports;
use App\Http\Controllers\Systempos\SaleController as Sales;
use App\Http\Controllers\Systempos\SearchController as Search;
use App\Http\Controllers\Systempos\SettingsController as PosSettings;
use App\Http\Controllers\Systempos\StockController as Stock;
use App\Http\Controllers\Systempos\SupplierController as Suppliers;
use App\Http\Controllers\Systempos\UsedController as Used;
use Illuminate\Support\Facades\Route;

Route::middleware(\App\Http\Middleware\PosCashier::class)->group(function () {
Route::get('boot', [Overview::class, 'boot']);

// الكاشير بالرمز PIN (130، 204)
Route::post('pin/login', [Cashiers::class, 'login'])->middleware('throttle:12,1,pospin');
Route::post('pin/logout', [Cashiers::class, 'logout']);
Route::get('pin/status', [Cashiers::class, 'status']);
Route::post('pin/reset', [Cashiers::class, 'reset'])->middleware('throttle:5,10,pospin-reset');   // المالك نسي الرمز

// باقي الواجهات تحتاج جداول نقطة البيع («تحديث الآن» بعد رفع النسخة)
Route::middleware(\App\Http\Middleware\SystemposReady::class)->group(function () {

    // المنتجات (الكل يرى؛ الإضافة والتعديل للمالك والمدير؛ التكلفة تظهر للمالك والمدير فقط)
    Route::get('products', [Products::class, 'index']);
    Route::get('products/lookup', [Products::class, 'lookup'])->middleware('throttle:240,1,poslookup');
    Route::get('products/{id}', [Products::class, 'show'])->whereNumber('id');
    Route::get('products/{id}/history', [Products::class, 'history'])->whereNumber('id');
    // الأجهزة المستعملة (#pos/used) — مخفية من المتجر، تُباع من شاشة البيع
    Route::get('used', [Used::class, 'index']);
    Route::middleware('admin.role:owner,manager')->group(function () {
        Route::post('used', [Used::class, 'store']);
        Route::post('used/{id}', [Used::class, 'update'])->whereNumber('id');
        Route::delete('used/{id}', [Used::class, 'destroy'])->whereNumber('id');
    });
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
        Route::post('purchases/{id}/purge', [Purchases::class, 'purge'])->whereNumber('id')->middleware('admin.role:owner');
        Route::post('purchases/bulk-delete', [Purchases::class, 'bulkDestroy'])->middleware('admin.role:owner');
        // مرفقات فاتورة الشراء (صورة/PDF فاتورة المورد)
        Route::post('purchases/files', [\App\Http\Controllers\Systempos\PurchaseFileController::class, 'upload'])->middleware('throttle:60,1,posfiles');
        Route::get('purchases/files/{file}', [\App\Http\Controllers\Systempos\PurchaseFileController::class, 'show'])->where('file', '[a-f0-9]{32}\.[a-z]{3,4}');
        Route::post('purchases/{id}/files', [\App\Http\Controllers\Systempos\PurchaseFileController::class, 'attach'])->whereNumber('id');
        // المرحلة 5: أمر الشراء للمورد، شبكة المقاسات
        Route::post('purchases/{id}/order', [Purchases::class, 'order'])->whereNumber('id');
        Route::get('purchases/{id}/pdf', [Purchases::class, 'pdf'])->whereNumber('id');
        Route::post('products/{id}/grid', [Stock::class, 'saveGrid'])->whereNumber('id');
        Route::post('products/{id}/grid/cells', [Stock::class, 'saveCells'])->whereNumber('id');
    });

    // المرحلة 5: الأرقام التسلسلية والضمان، عرض الشبكة (للجميع)
    Route::get('serials', [Stock::class, 'serials']);
    Route::delete('serials/{id}', [Stock::class, 'destroySerial'])->whereNumber('id')->middleware('admin.role:owner');
    Route::get('products/{id}/grid', [Stock::class, 'grid'])->whereNumber('id');

    // الجرد: الكل يعدّ، والاعتماد للمالك والمدير
    // ===== المرحلة 3: شاشة البيع =====
    Route::get('sell/boot', [Sales::class, 'boot']);
    Route::get('sell/products', [Sales::class, 'products'])->middleware('throttle:300,1,possearch');
    Route::get('sell/lookup', [Sales::class, 'lookup'])->middleware('throttle:300,1,poslookup');
    Route::post('sales/preview', [Sales::class, 'preview']);
    Route::post('sales', [Sales::class, 'store'])->middleware('throttle:120,1,possale');
    Route::post('sales/hold', [Sales::class, 'hold']);
    Route::get('sales/held', [Sales::class, 'held']);
    Route::delete('sales/held/{id}', [Sales::class, 'dropHeld'])->whereNumber('id');
    Route::get('sales', [Sales::class, 'index']);
    Route::get('sales/{id}', [Sales::class, 'show'])->whereNumber('id');
    Route::get('sales/{id}/pdf', [Sales::class, 'pdf'])->whereNumber('id');
    Route::post('sales/{id}/void', [Sales::class, 'void'])->whereNumber('id');
    Route::delete('sales/{id}', [Sales::class, 'destroy'])->whereNumber('id')->middleware('admin.role:owner');
    Route::post('sales/bulk-delete', [Sales::class, 'bulkDestroy'])->middleware('admin.role:owner');
    Route::post('sales/{id}/pay', [Sales::class, 'pay'])->whereNumber('id');
    Route::post('sales/{id}/return', [Sales::class, 'returnItems'])->whereNumber('id');
    Route::post('sales/{id}/whatsapp', [Sales::class, 'whatsapp'])->whereNumber('id')->middleware('throttle:30,1,poswa');
    Route::post('sales/{id}/thanks', [Sales::class, 'thanks'])->whereNumber('id')->middleware('throttle:30,1,poswa');

    // المرحلة 8: البحث الشامل (178) والبحث بالصورة (44)
    Route::get('search', [Search::class, 'search'])->middleware('throttle:120,1,possearch2');
    Route::post('search/image', [Search::class, 'image'])->middleware('throttle:20,1,posimg');

    // العملاء (87، 190، 60)
    Route::get('customers/lookup', [Customers::class, 'lookup']);
    Route::get('customers', [Customers::class, 'index']);
    Route::post('customers', [Customers::class, 'save']);
    Route::get('customers/{id}', [Customers::class, 'show'])->whereNumber('id');
    Route::delete('customers/{id}', [Customers::class, 'destroy'])->whereNumber('id')->middleware('admin.role:owner');
    Route::post('customers/bulk-delete', [Customers::class, 'bulkDestroy'])->middleware('admin.role:owner');
    Route::get('customers/{id}/statement', [Customers::class, 'statement'])->whereNumber('id');
    Route::post('customers/{id}/pay', [Customers::class, 'pay'])->whereNumber('id');
    Route::post('customers/{id}/remind', [Customers::class, 'remind'])->whereNumber('id')->middleware('throttle:20,1,poswa');
    Route::post('customers/{id}/thanks', [Customers::class, 'thanks'])->whereNumber('id')->middleware('throttle:20,1,poswa');

    // ===== المصاريف و«تقارير الشركة» والإعدادات (المالك والمدير) =====
    Route::middleware('admin.role:owner,manager')->group(function () {
        Route::get('accounts', [Money::class, 'index']);

        Route::get('expenses', [Expenses::class, 'index']);
        Route::post('expenses', [Expenses::class, 'store']);
        Route::post('expenses/{id}', [Expenses::class, 'update'])->whereNumber('id');
        Route::post('expenses/{id}/pay', [Expenses::class, 'pay'])->whereNumber('id');
        Route::delete('expenses/{id}', [Expenses::class, 'destroy'])->whereNumber('id');
        Route::get('expense-categories', [Expenses::class, 'categories']);
        Route::post('expense-categories', [Expenses::class, 'saveCategory']);

        Route::get('reports/profit', [Reports::class, 'profit']);
        Route::get('reports/today', [Reports::class, 'todayReport']);
        Route::get('reports/breakdown', [Reports::class, 'breakdown']);
        Route::get('reports/invoices', [Reports::class, 'invoices']);
        Route::get('reports/product-sales', [Reports::class, 'productSales']);
        Route::get('reports/control', [Reports::class, 'control']);
        Route::get('reports/capital', [Reports::class, 'capital']);
        Route::get('reports/capital-products', [Reports::class, 'capitalProducts']);
        Route::get('reports/stocktake.pdf', [Reports::class, 'stocktake'])->middleware('throttle:20,1,stocktake');
        Route::get('reports/expenses-export', [Reports::class, 'expensesExport']);

        Route::get('settings', [PosSettings::class, 'show']);
        Route::put('settings', [PosSettings::class, 'update']);
        Route::get('cashiers', [Cashiers::class, 'index']);
        Route::post('cashiers', [Cashiers::class, 'save']);
        Route::get('activity', [Cashiers::class, 'activity']);
    });
});
});
