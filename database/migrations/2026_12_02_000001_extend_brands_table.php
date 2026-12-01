<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * العلامات التجارية: اسم عربي وإنجليزي، وصف قصير، لون، شعار من مكتبة الوسائط، وترتيب
 * ويضيف العلامات الأربع الموجودة في تصميم المتجر إذا لم تكن موجودة
 */
return new class extends Migration
{
    private const DEFAULTS = [
        // [slug, English, عربي, الوصف, اللون, الشعار]
        ['ugreen', 'UGREEN', 'يوجرين', 'أدابترات وموزّعات وملحقات توصيل بجودة عالية', '#3a8a3e', 'images/brand-ugreen.webp'],
        ['xiaomi', 'Xiaomi', 'شاومي', 'شواحن وإلكترونيات ذكية بأسعار مناسبة', '#ff6900', 'images/brand-xiaomi.webp'],
        ['red-magic', 'RedMagic', 'ريد ماجيك', 'هواتف الألعاب ومراوح التبريد للاعبين المحترفين', '#e8231a', 'images/brand-redmagic.webp'],
        ['baseus', 'Baseus', 'بيسوس', 'شواحن وكابلات وإكسسوارات عملية للجوال', '#f5d800', 'images/brand-baseus.webp'],
    ];

    public function up(): void
    {
        Schema::table('brands', function (Blueprint $t) {
            $t->string('name_ar')->nullable()->after('name');
            $t->string('description', 200)->nullable()->after('name_ar');
            $t->string('color', 7)->nullable()->after('description');
            $t->foreignId('media_id')->nullable()->after('logo_url')->constrained('media')->nullOnDelete();
            $t->integer('sort_order')->default(0)->after('media_id');
            $t->timestamps();
        });

        foreach (self::DEFAULTS as $i => [$slug, $en, $ar, $desc, $color, $logo]) {
            $row = ['name' => $en, 'name_ar' => $ar, 'description' => $desc, 'color' => $color, 'logo_url' => $logo, 'sort_order' => $i, 'updated_at' => now()];
            if (DB::table('brands')->where('slug', $slug)->exists()) {
                // لا نغيّر علامة عدّلها صاحب المتجر، نكمل الحقول الفارغة فقط
                $current = (array) DB::table('brands')->where('slug', $slug)->first();
                DB::table('brands')->where('slug', $slug)->update(array_filter($row, fn ($v, $k) => empty($current[$k]) || $k === 'updated_at', ARRAY_FILTER_USE_BOTH));
            } else {
                DB::table('brands')->insert($row + ['slug' => $slug, 'is_active' => true, 'created_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $t) {
            $t->dropConstrainedForeignId('media_id');
            $t->dropColumn(['name_ar', 'description', 'color', 'sort_order', 'created_at', 'updated_at']);
        });
    }
};
