<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEO للأقسام والعلامات التجارية: عنوان ووصف جوجل، ونص تعريفي للقسم يظهر أسفل صفحته.
 * وقوالب صفحات المتجر صارت داخل التطبيق (resources/pages) لتُرسل مع وسوم SEO من الخادم،
 * فنحذف النسخ القديمة من المجلد العام (رفع النسخة الجديدة لا يحذفها).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $t) {
            if (! Schema::hasColumn('categories', 'description')) {
                $t->text('description')->nullable()->after('name_en');
            }
            if (! Schema::hasColumn('categories', 'meta_title')) {
                $t->string('meta_title', 70)->nullable();
                $t->string('meta_description', 170)->nullable();
            }
        });
        Schema::table('brands', function (Blueprint $t) {
            if (! Schema::hasColumn('brands', 'meta_title')) {
                $t->string('meta_title', 70)->nullable();
                $t->string('meta_description', 170)->nullable();
            }
        });

        foreach (['index', 'account', 'brands', 'cart', 'checkout', 'order', 'search', 'product', 'category', 'page'] as $f) {
            $file = public_path("{$f}.html");
            if (is_file($file) && is_file(resource_path("pages/{$f}.html"))) {
                @unlink($file);
            }
        }
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn(['description', 'meta_title', 'meta_description']));
        Schema::table('brands', fn (Blueprint $t) => $t->dropColumn(['meta_title', 'meta_description']));
    }
};
