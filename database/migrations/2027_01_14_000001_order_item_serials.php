<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IMEI / السيريال والضمان في طلبات المتجر:
 * - order_items.serials: أرقام IMEI / السيريال التي يكتبها المدير لكل منتج في الطلب (JSON)
 * - order_items.warranty_months: مدة ضمان المنتج وقت الطلب (من products.warranty_months)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $t) {
            if (! Schema::hasColumn('order_items', 'serials')) {
                $t->text('serials')->nullable();
            }
            if (! Schema::hasColumn('order_items', 'warranty_months')) {
                $t->unsignedSmallInteger('warranty_months')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['serials', 'warranty_months'] as $c) {
            if (Schema::hasColumn('order_items', $c)) {
                Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
