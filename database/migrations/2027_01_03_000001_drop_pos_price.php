<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** سعر البيع في المحل = نفس سعر المتجر: حذف عمود سعر المحل المنفصل (product_variants.pos_price) */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('product_variants', 'pos_price')) {
            Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('pos_price'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('product_variants', 'pos_price')) {
            Schema::table('product_variants', fn (Blueprint $t) => $t->decimal('pos_price', 12, 3)->nullable()->after('price'));
        }
    }
};
