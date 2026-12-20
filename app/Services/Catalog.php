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

    /** نفس صور gallery() بالنسخة الصغيرة لكل صورة (أو الأصلية إن لم توجد) — لتقليب الصور داخل البطاقة */
    public static function galleryThumbs($images, int $max = 5): array
    {
        return array_map(fn ($u) => self::thumb($u) ?? $u, self::gallery($images, $max));
    }

    /** النسخة الصغيرة (400px) من صورة مرفوعة: x.webp ← x-thumb.webp إن كانت موجودة، وإلا null (تُستخدم الأصلية) */
    public static function thumb(?string $url): ?string
    {
        static $memo = [];
        if (! $url || ! str_starts_with(ltrim($url, '/'), 'uploads/') || str_contains($url, '-thumb.')) {
            return null;
        }
        if (array_key_exists($url, $memo)) {
            return $memo[$url];
        }
        $t = preg_replace('/(\.[a-z0-9]+)$/i', '-thumb$1', $url);

        return $memo[$url] = ($t !== $url && is_file(public_path(ltrim($t, '/')))) ? $t : null;
    }

    /** عمود الحجز المسبق في الاستعلام، أو 0 إن لم يُنشأ العمود بعد */
    public static function preorderCol(string $alias = 'p')
    {
        return self::hasPreorder() ? "{$alias}.preorder" : DB::raw('0 as preorder');
    }
}
