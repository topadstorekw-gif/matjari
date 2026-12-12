<?php

/*
 * نقطة البيع (SYSTEMPOS) — الواجهات. هذا الملف يُحمَّل من routes/admin.php تحت البادئة systempos، فيعمل على:
 *  - /api/admin/systempos/*         نقطة البيع داخل لوحة التحكم (/dashboard#pos، جلسة المدير + CSRF)
 *  - /api/mobile/admin/systempos/*  تطبيق إدارة المتجر على الآيفون (توكن Bearer)
 * نفس الصلاحيات (admin.role) ونفس قاعدة البيانات والمخزون.
 * التوثيق الكامل: docs/POS_API.md
 */

use App\Http\Controllers\Systempos\CashierController as Cashiers;
use App\Http\Controllers\Systempos\CountController as Counts;
use App\Http\Controllers\Systempos\CustomerController as Customers;
use App\Http\Controllers\Systempos\DeliveryController as Delivery;
use App\Http\Controllers\Systempos\ExpenseController as Expenses;
use App\Http\Controllers\Systempos\MoneyController as Money;
use App\Http\Controllers\Systempos\MovementController as Movements;
use App\Http\Controllers\Systempos\OrderKindsController as Kinds;
use App\Http\Controllers\Systempos\OverviewController as Overview;
use App\Http\Controllers\Systempos\PriceController as Prices;
use App\Http\Controllers\Systempos\ProductController as Products;
use App\Http\Controllers\Systempos\PurchaseController as Purchases;
use App\Http\Controllers\Systempos\RepairController as Repairs;
use App\Http\Controllers\Systempos\ReportController as Reports;
use App\Http\Controllers\Systempos\SaleController as Sales;
use App\Http\Controllers\Systempos\SearchController as Search;
use App\Http\Controllers\Systempos\SettingsController as PosSettings;
use App\Http\Controllers\Systempos\ShiftController as Shifts;
use App\Http\Controllers\Systempos\StockController as Stock;
use App\Http\Controllers\Systempos\SupplierController as Suppliers;
use Illuminate\Support\Facades\Route;

Route::middleware(\App\Http\Middleware\PosCashier::class)->group(function () {
Route::get('boot', [Overview::class, 'boot']);

// الكاشير بالرمز PIN (130، 204)
Route::post('pin/login', [Cashiers::class, 'login'])->middleware('throttle:12,1,pospin');
Route::post('pin/logout', [Cashiers::class, 'logout']);
Route::get('pin/status', [Cashiers::class, 'status']);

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
        // المرحلة 5: أمر الشراء للمورد، الشحنات القادمة، اقتراح الطلب، شبكة المقاسات
        Route::post('purchases/{id}/order', [Purchases::class, 'order'])->whereNumber('id');
        Route::get('purchases/{id}/pdf', [Purchases::class, 'pdf'])->whereNumber('id');
        Route::get('incoming', [Purchases::class, 'incoming']);
        Route::get('reorder', [Stock::class, 'reorder']);
        Route::post('products/{id}/grid', [Stock::class, 'saveGrid'])->whereNumber('id');
        Route::post('products/{id}/grid/cells', [Stock::class, 'saveCells'])->whereNumber('id');
    });

    // المرحلة 5: الأرقام التسلسلية والضمان، تاريخ الانتهاء، عرض الشبكة (للجميع)
    Route::get('serials', [Stock::class, 'serials']);
    Route::get('expiry', [Stock::class, 'expiry']);
    Route::get('products/{id}/grid', [Stock::class, 'grid'])->whereNumber('id');

    // الجرد: الكل يعدّ، والاعتماد للمالك والمدير
    Route::get('counts', [Counts::class, 'index']);
    Route::post('counts', [Counts::class, 'store']);
    Route::get('counts/{id}', [Counts::class, 'show'])->whereNumber('id');
    Route::post('counts/{id}/items', [Counts::class, 'item'])->whereNumber('id')->middleware('throttle:600,1,poscount');
    Route::delete('counts/{id}/items/{variant}', [Counts::class, 'removeItem'])->whereNumber(['id', 'variant']);
    Route::post('counts/{id}/cancel', [Counts::class, 'cancel'])->whereNumber('id');
    Route::post('counts/{id}/apply', [Counts::class, 'apply'])->whereNumber('id')->middleware(['admin.role:owner,manager', 'throttle:10,1,posapply']);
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
    Route::post('sales/{id}/pay', [Sales::class, 'pay'])->whereNumber('id');
    Route::post('sales/{id}/return', [Sales::class, 'returnItems'])->whereNumber('id');
    Route::post('sales/{id}/whatsapp', [Sales::class, 'whatsapp'])->whereNumber('id')->middleware('throttle:30,1,poswa');

    // المرحلة 4: الحجز والعربون والاستلام من المحل والتوصيل وعروض الأسعار
    Route::get('pickups', [Kinds::class, 'index']);
    Route::get('quotes', [Kinds::class, 'quotes']);
    Route::post('sales/{id}/deposit', [Kinds::class, 'deposit'])->whereNumber('id');
    Route::post('sales/{id}/ready', [Kinds::class, 'ready'])->whereNumber('id')->middleware('throttle:30,1,poswa');
    Route::post('sales/{id}/deliver', [Kinds::class, 'deliver'])->whereNumber('id');
    Route::post('pickups/online/{id}/ready', [Kinds::class, 'onlineReady'])->whereNumber('id')->middleware('throttle:30,1,poswa');
    Route::post('pickups/online/{id}/picked', [Kinds::class, 'onlinePicked'])->whereNumber('id');
    Route::get('couriers', [Kinds::class, 'couriers']);
    Route::middleware('admin.role:owner,manager')->group(function () {
        Route::post('couriers', [Kinds::class, 'saveCourier']);
        Route::post('prices/preview', [Prices::class, 'preview']);
        Route::post('prices/apply', [Prices::class, 'apply'])->middleware('throttle:20,1,posprice');
        Route::get('prices/batches', [Prices::class, 'batches']);
        Route::post('prices/batches/{id}/undo', [Prices::class, 'undo'])->whereNumber('id');
        Route::post('labels/shelf', [Prices::class, 'shelf']);
    });

    // المرحلة 8: البحث الشامل (178) والبحث بالصورة (44)
    Route::get('search', [Search::class, 'search'])->middleware('throttle:120,1,possearch2');
    Route::post('search/image', [Search::class, 'image'])->middleware('throttle:20,1,posimg');

    // المرحلة 7: التوصيل (138–142، 157) والصيانة (99)
    Route::get('deliveries', [Delivery::class, 'index']);
    Route::get('couriers/{id}', [Delivery::class, 'show'])->whereNumber('id');
    Route::post('sales/{id}/out', [Delivery::class, 'out'])->whereNumber('id')->middleware('throttle:30,1,poswa');
    Route::post('sales/{id}/proof', [Delivery::class, 'proof'])->whereNumber('id')->middleware('throttle:30,1,posproof');
    Route::post('couriers/{id}/settle', [Delivery::class, 'settle'])->whereNumber('id')->middleware('admin.role:owner,manager');
    Route::get('repairs', [Repairs::class, 'index']);
    Route::post('repairs', [Repairs::class, 'store']);
    Route::get('repairs/{id}', [Repairs::class, 'show'])->whereNumber('id');
    Route::put('repairs/{id}', [Repairs::class, 'update'])->whereNumber('id');
    Route::post('repairs/{id}/status', [Repairs::class, 'status'])->whereNumber('id')->middleware('throttle:60,1,poswa');
    Route::post('repairs/{id}/pay', [Repairs::class, 'pay'])->whereNumber('id');

    // العملاء (87، 190، 60)
    Route::get('customers/lookup', [Customers::class, 'lookup']);
    Route::get('customers', [Customers::class, 'index']);
    Route::post('customers', [Customers::class, 'save']);
    Route::get('customers/{id}', [Customers::class, 'show'])->whereNumber('id');
    Route::get('customers/{id}/statement', [Customers::class, 'statement'])->whereNumber('id');
    Route::post('customers/{id}/pay', [Customers::class, 'pay'])->whereNumber('id');
    Route::post('customers/{id}/remind', [Customers::class, 'remind'])->whereNumber('id')->middleware('throttle:20,1,poswa');

    // الورديات (54، 208)
    Route::get('shifts/current', [Shifts::class, 'current']);
    Route::post('shifts/open', [Shifts::class, 'open']);
    Route::post('shifts/drawer', [Shifts::class, 'drawer']);
    Route::post('shifts/close-day', [Shifts::class, 'closeDay']);
    Route::post('shifts/{id}/close', [Shifts::class, 'close'])->whereNumber('id');
    Route::get('shifts', [Shifts::class, 'index']);
    Route::get('shifts/{id}', [Shifts::class, 'show'])->whereNumber('id');

    // ===== المرحلة 2: الفلوس والأرباح (المالك والمدير) =====
    Route::middleware('admin.role:owner,manager')->group(function () {
        Route::get('accounts', [Money::class, 'index']);
        Route::post('accounts', [Money::class, 'store']);
        Route::post('accounts/{id}', [Money::class, 'update'])->whereNumber('id');
        Route::get('ledger', [Money::class, 'ledger']);
        Route::post('money', [Money::class, 'move']);
        Route::delete('ledger/{id}', [Money::class, 'destroy'])->whereNumber('id')->middleware('admin.role:owner');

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
        Route::get('reports/day', [Reports::class, 'day']);
        Route::get('reports/control', [Reports::class, 'control']);
        Route::get('reports/cashflow', [Reports::class, 'cashflow']);
        Route::get('reports/capital', [Reports::class, 'capital']);
        Route::get('reports/ledger-export', [Reports::class, 'ledgerExport']);
        Route::get('reports/expenses-export', [Reports::class, 'expensesExport']);
        Route::post('reports/daily/send', [Reports::class, 'sendDaily'])->middleware('throttle:10,1,posdaily');
        Route::post('orders/{id}/delivery-cost', [Reports::class, 'deliveryCost'])->whereNumber('id');

        Route::get('settings', [PosSettings::class, 'show']);
        Route::put('settings', [PosSettings::class, 'update']);
        Route::get('cashiers', [Cashiers::class, 'index']);
        Route::post('cashiers', [Cashiers::class, 'save']);
        Route::get('activity', [Cashiers::class, 'activity']);
    });
});
});
