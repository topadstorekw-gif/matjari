<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * إعدادات إضافية لأقسام الصفحة الرئيسية
 * بطاقات الأقسام: {"cards": [{"title": "تسوّق السماعات", "category_ids": [6, 7]}, ...]}
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_sections', function (Blueprint $t) {
            $t->json('config')->nullable()->after('show_link');
        });
    }

    public function down(): void
    {
        Schema::table('home_sections', function (Blueprint $t) {
            $t->dropColumn('config');
        });
    }
};
