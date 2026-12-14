<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «المنتج الخارق»: بلوكات عرض فخمة في صفحة المنتج (صور + عناوين + أوصاف بأشكال جاهزة)
 * JSON واحد على المنتج: {enabled, animate, sticky, blocks: [...]} — انظر App\Services\SuperProduct
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'super_content')) {
            Schema::table('products', fn (Blueprint $t) => $t->longText('super_content')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'super_content')) {
            Schema::table('products', fn (Blueprint $t) => $t->dropColumn('super_content'));
        }
    }
};
