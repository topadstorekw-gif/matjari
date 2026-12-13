<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حركة المخزون: اسم المنتج يُحفظ على حركاته عند حذف المنتج (pos_stock_movements.product_name)
 * حتى يبقى ظاهراً في جدول الحركات بعد الحذف (product_id يصير NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pos_stock_movements') && ! Schema::hasColumn('pos_stock_movements', 'product_name')) {
            Schema::table('pos_stock_movements', fn (Blueprint $t) => $t->string('product_name', 255)->nullable()->after('product_id'));
        }
    }

    public function down(): void
    {
        Schema::hasColumn('pos_stock_movements', 'product_name') && Schema::table('pos_stock_movements', fn (Blueprint $t) => $t->dropColumn('product_name'));
    }
};
