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

    /** عمود الحجز المسبق في الاستعلام، أو 0 إن لم يُنشأ العمود بعد */
    public static function preorderCol(string $alias = 'p')
    {
        return self::hasPreorder() ? "{$alias}.preorder" : DB::raw('0 as preorder');
    }

    private static ?bool $rate = null;

    public static function hasRating(): bool
    {
        return self::$rate ??= \App\Support\Has::column('products', 'rating_count');
    }

    /** أعمدة متوسط التقييم وعدده (لنجوم بطاقة المنتج في التطبيق) */
    public static function ratingCols(string $alias = 'p'): array
    {
        return self::hasRating()
            ? ["{$alias}.rating_avg", "{$alias}.rating_count"]
            : [DB::raw('0 as rating_avg'), DB::raw('0 as rating_count')];
    }

    /** التقييم في بطاقة المنتج: null إن لم يُقيَّم أو التقييمات متوقفة */
    public static function rating(object $r): ?array
    {
        $n = (int) ($r->rating_count ?? 0);
        if ($n < 1 || ! Reviews::enabled()) {
            return null;
        }

        return ['average' => (float) $r->rating_avg, 'count' => $n];
    }
}
