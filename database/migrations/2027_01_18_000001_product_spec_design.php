<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تصميم صفحة المنتج «عصري» (modern): محتوى تبويب المواصفات (العنوان الكبير، المزايا الصغيرة، البطاقتان، الجانب)
 * JSON واحد على المنتج — انظر App\Services\SpecDesign
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'spec_design')) {
            Schema::table('products', fn (Blueprint $t) => $t->longText('spec_design')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'spec_design')) {
            Schema::table('products', fn (Blueprint $t) => $t->dropColumn('spec_design'));
        }
    }
};
