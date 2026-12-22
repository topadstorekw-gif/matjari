<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «منتج خارجي»: يُباع في المتجر والتطبيق ونقطة البيع فقط، ولا يدخل رأس المال أو المبيعات أو الأرباح أو الجرد (App\Services\External).
 * products.is_external: المنتج خارجي الآن.
 * order_items / pos_sale_items.is_external: كان خارجياً وقت البيع — تحويل المنتج لاحقاً لا يغيّر الفواتير القديمة.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'is_external')) {
            Schema::table('products', fn (Blueprint $t) => $t->boolean('is_external')->default(false));
        }
        foreach (['order_items' => 'order_id', 'pos_sale_items' => 'sale_id'] as $table => $parent) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'is_external')) {
                Schema::table($table, function (Blueprint $t) use ($table, $parent) {
                    $t->boolean('is_external')->default(false);
                    $t->index(['is_external', $parent], $table.'_external_idx');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['order_items', 'pos_sale_items'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'is_external')) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    $t->dropIndex($table.'_external_idx');
                    $t->dropColumn('is_external');
                });
            }
        }
        if (Schema::hasColumn('products', 'is_external')) {
            Schema::table('products', fn (Blueprint $t) => $t->dropColumn('is_external'));
        }
    }
};
