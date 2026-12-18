<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** أعمدة مشتركة لقوائم المنتجات (تعمل قبل «تحديث الآن» أيضاً) */
class Catalog
{
    private static ?bool $pre = null;

    public static function hasPreorder(): bool
    {
        return self::$pre ??= \App\Support\Has::column('products', 'preorder');
    }

    /** صور المنتج الإضافية لبطاقات التطبيق (تقليب الصور داخل البطاقة، 0.11.58): حتى 5 روابط بالترتيب، أو [] إذا صورة واحدة فقط */
    public static function gallery($images, int $max = 5): array
    {
        $urls = collect($images ?? [])->pluck('url')->filter()->unique()->take($max)->values()->all();

        return count($urls) > 1 ? $urls : [];
    }

    /** عمود الحجز المسبق في الاستعلام، أو 0 إن لم يُنشأ العمود بعد */
    public static function preorderCol(string $alias = 'p')
    {
        return self::hasPreorder() ? "{$alias}.preorder" : DB::raw('0 as preorder');
    }
}
