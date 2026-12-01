<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * واجهة المتجر: ترتيب أقسام الصفحة الرئيسية وإظهارها وإخفاؤها
 * type: hero (البنر) | categories (بطاقات الأقسام) | products (قسم منتجات) | brands (العلامات التجارية)
 * أقسام المنتجات: source = category | latest | sale | featured، و layout = carousel (متحرك) | grid (ثابت)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_sections', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20);
            $t->string('title', 120)->nullable();
            $t->string('source', 20)->nullable();
            $t->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('layout', 10)->default('carousel');
            $t->unsignedTinyInteger('item_limit')->default(12);
            $t->boolean('show_link')->default(true);
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });

        $now = now();
        foreach ([
            ['type' => 'hero', 'title' => 'البنر الرئيسي'],
            ['type' => 'categories', 'title' => 'بطاقات الأقسام'],
            ['type' => 'products', 'title' => 'وصل حديثاً', 'source' => 'latest', 'layout' => 'carousel'],
            ['type' => 'products', 'title' => 'عروض وخصومات', 'source' => 'sale', 'layout' => 'grid', 'item_limit' => 8],
            ['type' => 'products', 'title' => 'منتجات مميزة', 'source' => 'featured', 'layout' => 'carousel'],
            ['type' => 'brands', 'title' => 'تسوق حسب العلامة التجارية'],
        ] as $i => $row) {
            DB::table('home_sections')->insert($row + ['sort_order' => $i, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('home_sections');
    }
};
