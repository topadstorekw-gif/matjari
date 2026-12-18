<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * «منتج الأسبوع» في رئيسية تطبيق الجوال: منتج يختاره المالك من اللوحة ← بطاقة كبيرة بعدّاد حتى نهاية العرض.
 * Settings app_week {enabled, product_id, title, note, ends_at (UTC)}. السعر = سعر المنتج الحالي (والسعر قبل الخصم إن وُجد).
 * /api/home ← product_week (null إذا موقف، أو انتهى الوقت، أو كل المنتجات مخفية/محذوفة).
 * أكثر من منتج: product_ids بالترتيب ← products[] (الظاهرة فقط)، و product = أولها للنسخ القديمة من التطبيق (حتى 0.11.53).
 */
class ProductWeek
{
    public static function cfg(): array
    {
        return app(Settings::class)->get('app_week');
    }

    public const MAX = 10;

    /** المنتجات المختارة بالترتيب (product_ids، أو product_id القديم) */
    public static function ids(array $c): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($c['product_ids'] ?? [])))));
        if (! $ids && ! empty($c['product_id'])) {
            $ids = [(int) $c['product_id']];
        }

        return array_slice($ids, 0, self::MAX);
    }

    /** المنتجات الظاهرة فقط بنفس الترتيب */
    public static function products(array $ids): array
    {
        return array_values(array_filter(array_map(fn ($id) => self::product($id), $ids)));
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
        $ids = self::ids($c);
        if (empty($c['enabled']) || ! $ids) {
            return null;
        }
        $ends = ! empty($c['ends_at']) ? CarbonImmutable::parse($c['ends_at']) : null;
        if ($ends && $ends->isPast()) {
            return null;
        }
        $list = self::products($ids);

        return $list ? [
            'title' => (string) ($c['title'] ?: 'منتج الأسبوع'),
            'note' => (string) ($c['note'] ?? ''),
            'ends_at' => $ends?->toIso8601String(),
            'product' => $list[0],
            'products' => $list,
        ] : null;
    }

    /** للوحة: الإعداد + المنتج المختار + هل يظهر الآن */
    public static function admin(): array
    {
        $c = self::cfg();

        // كل المختارة بالترتيب؛ المخفي في المتجر يظهر بعلامة hidden (لا يظهر في التطبيق)
        $list = [];
        foreach (self::ids($c) as $id) {
            if ($p = self::product($id)) {
                $list[] = $p;
            } elseif ($row = DB::table('products')->where('id', $id)->first(['id', 'name_ar'])) {
                $list[] = ['id' => $row->id, 'name' => $row->name_ar, 'price' => null, 'old' => null, 'image' => null, 'hidden' => true];
            }
        }

        return ['product_ids' => array_column($list, 'id')] + $c + [
            'product' => $list[0] ?? null,
            'products' => $list,
            'live' => self::publicData() !== null,
        ];
    }
}
