<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * المنتجات في لوحة التحكم:
 * - وصف مختصر، نقاط مميزة، مواصفات (جدول)، وبيانات SEO (عنوان ووصف لمحركات البحث)
 * - المنتج يمكن أن يكون في أكثر من قسم (category_product)، والقسم الرئيسي في products.category_id
 * - صور المنتج مرتبطة بمكتبة الوسائط
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('short_description', 500)->nullable()->after('name_en');
            $t->json('highlights')->nullable()->after('description_en');   // ["بطارية 5000mAh", ...]
            $t->json('specs')->nullable()->after('highlights');            // [{"k":"اللون","v":"أسود"}, ...]
            $t->string('meta_title', 70)->nullable()->after('specs');
            $t->string('meta_description', 170)->nullable()->after('meta_title');
        });

        Schema::create('category_product', function (Blueprint $t) {
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->primary(['category_id', 'product_id']);
            $t->index('product_id');
        });

        Schema::table('product_images', function (Blueprint $t) {
            $t->foreignId('media_id')->nullable()->after('variant_id')->constrained('media')->nullOnDelete();
        });

        // المنتجات الحالية: قسمها الرئيسي يصبح أول قسم في القائمة
        DB::table('products')->whereNotNull('category_id')->orderBy('id')->each(function ($p) {
            DB::table('category_product')->insertOrIgnore(['category_id' => $p->category_id, 'product_id' => $p->id]);
        });
    }

    public function down(): void
    {
        Schema::table('product_images', function (Blueprint $t) {
            $t->dropConstrainedForeignId('media_id');
        });
        Schema::dropIfExists('category_product');
        Schema::table('products', function (Blueprint $t) {
            $t->dropColumn(['short_description', 'highlights', 'specs', 'meta_title', 'meta_description']);
        });
    }
};
