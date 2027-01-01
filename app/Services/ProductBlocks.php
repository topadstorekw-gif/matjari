<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * صفوف المنتجات من قاعدة البيانات (صفحة المنتج، السلة، الصفحة الرئيسية):
 * الأكثر مبيعاً من الطلبات الحقيقية، يشترون أيضاً (منتجات طُلبت مع نفس المنتج)، من نفس القسم،
 * من نفس العلامة، وصل حديثاً، المخفّضة، واختيار يدوي. كلها منتجات ظاهرة فقط.
 */
class ProductBlocks
{
    public const TYPES = [
        'also_bought' => 'يشترون أيضاً',
        'best_sellers' => 'الأكثر مبيعاً',
        'same_category' => 'من نفس القسم',
        'same_brand' => 'من نفس العلامة التجارية',
        'new_arrivals' => 'وصل حديثاً',
        'on_sale' => 'عروض وتخفيضات',
        'manual' => 'منتجات أختارها بنفسي',
    ];

    public const DEFAULT_BLOCKS = [
        ['id' => 'also', 'type' => 'also_bought', 'title' => 'يشترون أيضاً', 'layout' => 'scroll', 'limit' => 10, 'enabled' => true, 'product_ids' => []],
        ['id' => 'best', 'type' => 'best_sellers', 'title' => 'الأكثر مبيعاً', 'layout' => 'scroll', 'limit' => 10, 'enabled' => true, 'product_ids' => []],
        ['id' => 'same', 'type' => 'same_category', 'title' => 'من نفس القسم', 'layout' => 'scroll', 'limit' => 10, 'enabled' => true, 'product_ids' => []],
    ];

    /** بطاقات المنتجات بنفس ترتيب المعرّفات (الظاهرة فقط) */
    public static function cards(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (! $ids) {
            return [];
        }
        $rows = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->whereIn('p.id', $ids)->where('p.is_visible', true)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', \App\Services\Catalog::preorderCol(), \App\Services\ProductOptions::col(), 'v.price', 'v.compare_at_price', 'v.stock_qty'])->keyBy('id');
        $images = DB::table('product_images')->whereIn('product_id', $rows->keys())->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $out = [];
        foreach ($ids as $id) {
            if ($r = $rows[$id] ?? null) {
                $img = ($images[$id] ?? collect())->first();
                $out[] = [
                    'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                    'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                    'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'options' => (bool) $r->has_options, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                    'images' => \App\Services\Catalog::gallery($images[$id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$id] ?? null),
                ];
            }
        }

        return ProductOptions::withColors($out);
    }

    /** معرّفات المنتجات الظاهرة (المتوفرة أولاً ثم الأحدث) */
    private static function visible(): \Illuminate\Database\Query\Builder
    {
        return DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->where('p.is_visible', true)
            ->orderByRaw('v.stock_qty = 0')->orderByDesc('p.created_at')->orderByDesc('p.id');
    }

    /** عدد المنتجات المحفوظة في ترتيب الأكثر مبيعاً (يكفي لأي استبعاد؛ وإلا نرجع للاستعلام المباشر) */
    public const RANK_SIZE = 300;

    public const RANK_CACHE = 'product-blocks.best-rank';

    /** ذاكرة الطلب الحالي (تُمسح بعد كل طلب في AppServiceProvider) */
    private static array $memo = [];

    public static function flushMemo(): void
    {
        self::$memo = [];
    }

    /** الأكثر مبيعاً: مجموع الكميات في الطلبات غير الملغاة (آخر 180 يوم)، ثم الأحدث لإكمال العدد */
    public static function bestSellers(int $limit, array $exclude = []): array
    {
        $key = $limit.':'.implode(',', $exclude);
        if (isset(self::$memo['best'][$key])) {
            return self::$memo['best'][$key];
        }
        // الترتيب (معرّفات فقط) محفوظ 5 دقائق، والظهور والاستبعاد يُفحصان مباشرة
        $rank = self::rank();
        $skip = array_flip(array_map('intval', $exclude));
        $rest = array_values(array_filter($rank, fn ($id) => ! isset($skip[$id])));
        $visible = $rest ? array_flip(array_map('intval', DB::table('products')->whereIn('id', $rest)->where('is_visible', true)->pluck('id')->all())) : [];
        $ids = array_slice(array_values(array_filter($rest, fn ($id) => isset($visible[$id]))), 0, $limit);
        if (count($ids) < $limit && count($rank) >= self::RANK_SIZE) {
            // الترتيب المحفوظ لا يكفي بعد الاستبعاد: الاستعلام الكامل
            $ids = self::rankQuery()->where('p.is_visible', true)->whereNotIn('i.product_id', $exclude ?: [0])->limit($limit)->pluck('i.product_id')->all();
        }

        return self::$memo['best'][$key] = self::fill($ids, $limit, $exclude);
    }

    /** @return int[] أكثر المنتجات بيعاً فعلاً (بدون إكمال العدد بالأحدث): لعلامة «الأكثر مبيعاً» */
    public static function topSold(int $limit): array
    {
        if (! $ids = self::rank()) {
            return [];
        }
        $visible = array_flip(array_map('intval', DB::table('products')->whereIn('id', $ids)->where('is_visible', true)->pluck('id')->all()));

        return array_slice(array_values(array_filter($ids, fn ($id) => isset($visible[$id]))), 0, $limit);
    }

    /** الترتيب (معرّفات فقط) محفوظ 5 دقائق */
    private static function rank(): array
    {
        return self::$memo['rank'] ??= Cache::remember(self::RANK_CACHE, 300, fn () => self::rankQuery()->limit(self::RANK_SIZE)->pluck('i.product_id')->map(fn ($id) => (int) $id)->all());
    }

    /** ترتيب المنتجات حسب الكميات المباعة (آخر 180 يوم، بدون الطلبات الملغاة) */
    private static function rankQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->join('products as p', 'p.id', '=', 'i.product_id')
            ->whereNotIn('o.status', OrderStock::INACTIVE)->where('o.created_at', '>=', now()->subDays(180))
            ->groupBy('i.product_id')->orderByDesc(DB::raw('SUM(i.qty)'))->orderBy('i.product_id');
    }

    /** الكمية المباعة لكل منتج بنفس حساب «الأكثر مبيعاً» [product_id, qty] (لترتيب أقسام الرئيسية) */
    public static function soldQuery(): \Illuminate\Database\Query\Builder
    {
        return self::rankQuery()->reorder()->select('i.product_id', DB::raw('SUM(i.qty) as qty'));
    }

    /** يشترون أيضاً: منتجات طُلبت مع هذا المنتج في نفس الطلبات، ثم من نفس القسم، ثم الأكثر مبيعاً */
    public static function alsoBought(int $productId, int $limit): array
    {
        $orders = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->where('i.product_id', $productId)->whereNotIn('o.status', OrderStock::INACTIVE)
            ->orderByDesc('o.id')->limit(500)->pluck('i.order_id');
        $ids = $orders->isEmpty() ? [] : DB::table('order_items as i')->join('products as p', 'p.id', '=', 'i.product_id')
            ->whereIn('i.order_id', $orders)->where('i.product_id', '!=', $productId)->where('p.is_visible', true)
            ->groupBy('i.product_id')->orderByDesc(DB::raw('COUNT(DISTINCT i.order_id)'))->limit($limit)->pluck('i.product_id')->all();
        if (count($ids) < $limit) {
            $ids = array_merge($ids, self::sameCategory($productId, $limit, array_merge($ids, [$productId]), false));
        }
        if (count($ids) < $limit) {
            $ids = array_merge($ids, self::bestSellers($limit, array_merge($ids, [$productId])));
        }

        return array_slice(array_values(array_unique($ids)), 0, $limit);
    }

    /** من نفس القسم (الأقسام المرتبطة بالمنتج) */
    public static function sameCategory(int $productId, int $limit, array $exclude = [], bool $fill = true): array
    {
        $cats = DB::table('category_product')->where('product_id', $productId)->pluck('category_id')
            ->push(DB::table('products')->where('id', $productId)->value('category_id'))->filter()->unique()->values();
        $exclude = array_merge($exclude, [$productId]);
        $ids = $cats->isEmpty() ? [] : self::visible()->whereNotIn('p.id', $exclude)
            ->where(fn ($w) => $w->whereIn('p.category_id', $cats)->orWhereExists(fn ($e) => $e->from('category_product')->whereColumn('product_id', 'p.id')->whereIn('category_id', $cats)))
            ->limit($limit)->pluck('p.id')->all();

        return $fill ? self::fill($ids, $limit, $exclude) : $ids;
    }

    public static function sameBrand(int $productId, int $limit): array
    {
        $brand = DB::table('products')->where('id', $productId)->value('brand_id');

        return $brand ? self::visible()->where('p.brand_id', $brand)->where('p.id', '!=', $productId)->limit($limit)->pluck('p.id')->all() : [];
    }

    public static function newArrivals(int $limit, array $exclude = []): array
    {
        return DB::table('products')->where('is_visible', true)->whereNotIn('id', $exclude ?: [0])->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->pluck('id')->all();
    }

    public static function onSale(int $limit, array $exclude = []): array
    {
        return self::visible()->whereNotIn('p.id', $exclude ?: [0])->whereNotNull('v.compare_at_price')->whereColumn('v.compare_at_price', '>', 'v.price')
            ->limit($limit)->pluck('p.id')->all();
    }

    /** يكمل العدد بأحدث المنتجات المتوفرة */
    private static function fill(array $ids, int $limit, array $exclude): array
    {
        if (count($ids) >= $limit) {
            return array_slice($ids, 0, $limit);
        }
        $more = self::visible()->whereNotIn('p.id', array_merge($ids, $exclude) ?: [0])->limit($limit - count($ids))->pluck('p.id')->all();

        return array_merge($ids, $more);
    }

    /** إعدادات صفوف صفحة المنتج (من لوحة التحكم) */
    public static function config(): array
    {
        $saved = app(Settings::class)->get('product_page');

        return isset($saved['blocks']) && is_array($saved['blocks']) ? $saved['blocks'] : self::DEFAULT_BLOCKS;
    }

    /** صفوف صفحة منتج معيّن جاهزة للعرض */
    public static function forProduct(int $productId): array
    {
        $out = [];
        foreach (self::config() as $b) {
            if (empty($b['enabled'])) {
                continue;
            }
            $limit = max(2, min(24, (int) ($b['limit'] ?? 10)));
            $ids = match ($b['type']) {
                'also_bought' => self::alsoBought($productId, $limit),
                'best_sellers' => self::bestSellers($limit, [$productId]),
                'same_category' => self::sameCategory($productId, $limit, [], false),
                'same_brand' => self::sameBrand($productId, $limit),
                'new_arrivals' => self::newArrivals($limit, [$productId]),
                'on_sale' => self::onSale($limit, [$productId]),
                'manual' => array_values(array_diff(array_map('intval', $b['product_ids'] ?? []), [$productId])),
                default => [],
            };
            $cards = self::cards(array_slice($ids, 0, $limit));
            if ($cards) {
                $out[] = ['id' => $b['id'], 'type' => $b['type'], 'title' => $b['title'] ?: (self::TYPES[$b['type']] ?? ''), 'layout' => $b['layout'] ?? 'scroll',
                    'style' => in_array($b['style'] ?? null, \App\Http\Controllers\Admin\HomeSectionController::PRODUCT_STYLES, true) ? $b['style'] : 'classic', 'products' => $cards]
                    + (($b['width'] ?? null) === 'full' ? ['width' => 'full'] : []);   // عرض الشاشة كامل في الجوال والتابلت (box لا يُرسل)
            }
        }

        return $out;
    }
}
