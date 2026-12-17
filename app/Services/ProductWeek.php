<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * «منتج الأسبوع» في رئيسية تطبيق الجوال: منتج يختاره المالك من اللوحة ← بطاقة كبيرة بعدّاد حتى نهاية العرض.
 * Settings app_week {enabled, product_id, title, note, ends_at (UTC)}. السعر = سعر المنتج الحالي (والسعر قبل الخصم إن وُجد).
 * /api/home ← product_week (null إذا موقف، أو انتهى الوقت، أو المنتج مخفي/محذوف).
 */
class ProductWeek
{
    public static function cfg(): array
    {
        return app(Settings::class)->get('app_week');
    }

    public static function product(int $id): ?array
    {
        $p = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->where('p.id', $id)->where('p.is_visible', true)
            ->first(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', Catalog::preorderCol(), 'v.price', 'v.compare_at_price', 'v.stock_qty']);
        if (! $p) {
            return null;
        }
        $img = DB::table('product_images')->where('product_id', $id)->orderBy('sort_order')->orderBy('id')->first(['url', 'alt_ar']);

        return [
            'id' => $p->id, 'slug' => $p->slug, 'name' => $p->name_ar, 'name_en' => $p->name_en,
            'price' => (float) $p->price, 'old' => $p->compare_at_price !== null && (float) $p->compare_at_price > (float) $p->price ? (float) $p->compare_at_price : null,
            'stock' => (int) $p->stock_qty, 'preorder' => (bool) $p->preorder, 'image' => $img->url ?? null, 'alt' => $img->alt_ar ?? $p->name_ar,
        ];
    }

    public static function publicData(): ?array
    {
        $c = self::cfg();
        if (empty($c['enabled']) || empty($c['product_id'])) {
            return null;
        }
        $ends = ! empty($c['ends_at']) ? CarbonImmutable::parse($c['ends_at']) : null;
        if ($ends && $ends->isPast()) {
            return null;
        }
        $p = self::product((int) $c['product_id']);

        return $p ? [
            'title' => (string) ($c['title'] ?: 'منتج الأسبوع'),
            'note' => (string) ($c['note'] ?? ''),
            'ends_at' => $ends?->toIso8601String(),
            'product' => $p,
        ] : null;
    }

    /** للوحة: الإعداد + المنتج المختار + هل يظهر الآن */
    public static function admin(): array
    {
        $c = self::cfg();

        return $c + [
            'product' => ! empty($c['product_id']) ? self::product((int) $c['product_id']) : null,
            'live' => self::publicData() !== null,
        ];
    }
}
