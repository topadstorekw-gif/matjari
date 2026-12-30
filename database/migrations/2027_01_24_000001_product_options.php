<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** خيارات المنتج (لون، رام، سعة…) — App\Services\ProductOptions. لا تغيّر أي منتج موجود */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'options')) {
            Schema::table('products', fn (Blueprint $t) => $t->json('options')->nullable());
        }
        if (! Schema::hasColumn('product_images', 'option_value')) {
            Schema::table('product_images', fn (Blueprint $t) => $t->string('option_value', 12)->nullable());
        }
        if (! Schema::hasColumn('product_variants', 'option_key')) {
            Schema::table('product_variants', fn (Blueprint $t) => $t->string('option_key', 60)->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('option_key'));
        Schema::table('product_images', fn (Blueprint $t) => $t->dropColumn('option_value'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('options'));
    }
};
