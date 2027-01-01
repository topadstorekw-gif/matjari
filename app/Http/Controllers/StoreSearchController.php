<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * البحث في منتجات المتجر (البحث المباشر في الهيدر وصفحة نتائج البحث)
 * يوحّد الحروف العربية (أ إ آ ← ا، ة ← ه، ى ← ي) ويبسّط الكلمات (سماعات ← سماع)
 * ويبحث في اسم المنتج والاسم الإنجليزي وSKU والعلامة التجارية، وفي اسم القسم فقط إذا لم يطابق أي منتج بالاسم
 */
class StoreSearchController extends Controller
{
    /** غيّر رقم النسخة عند إضافة حقل للفهرس، حتى لا يُستخدم الكاش القديم بعد التحديث (v2: created) */
    public const CACHE_KEY = 'search.index.v2';

    public static function norm(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);
        $s = str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    public static function stem(string $w): string
    {
        $len = fn ($x) => mb_strlen($x);
        if ($len($w) > 4 && str_starts_with($w, 'ال')) {
            $w = mb_substr($w, 2);
        }
        if ($len($w) > 4 && preg_match('/(ات|ون|ين)$/u', $w)) {
            $w = mb_substr($w, 0, -2);
        }
        if ($len($w) > 3 && str_ends_with($w, 'ه')) {
            $w = mb_substr($w, 0, -1);
        }

        return $w;
    }

    /** فهرس البحث (يُحدَّث عند تغيير المنتجات، أو كل 10 دقائق) */
    private static function index(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, function () {
            $rows = DB::table('products as p')
                ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
                ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->where('p.is_visible', true)
                ->orderByDesc('p.created_at')
                ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', \App\Services\Catalog::preorderCol(), \App\Services\ProductOptions::col(), 'v.sku', 'v.price', 'v.compare_at_price', 'v.stock_qty',
                    'b.name as brand', 'b.name_ar as brand_ar', 'c.name_ar as category', 'p.category_id', 'p.created_at']);
            $cats = DB::table('category_product as cp')->join('categories as c', 'c.id', '=', 'cp.category_id')
                ->get(['cp.product_id', 'c.name_ar'])->groupBy('product_id');
            $images = DB::table('product_images')->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url', 'alt_ar'])->groupBy('product_id');

            return $rows->map(function ($r) use ($cats, $images) {
                $img = ($images[$r->id] ?? collect())->first();
                $catNames = ($cats[$r->id] ?? collect())->pluck('name_ar')->push($r->category)->filter()->unique()->implode(' ');

                $words = fn ($text) => array_values(array_unique(array_filter(explode(' ', self::norm((string) $text)))));

                return [
                    'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                    'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                    'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'options' => (bool) $r->has_options, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'images' => \App\Services\Catalog::gallery($images[$r->id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$r->id] ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                    'category' => $r->category, 'category_id' => $r->category_id, 'brand' => $r->brand,
                    'created' => $r->created_at,
                    // كلمات كل جزء: الاسم (الأهم)، العلامة وSKU، ثم الأقسام
                    't_name' => $words($r->name_ar.' '.$r->name_en),
                    't_meta' => $words(implode(' ', array_filter([$r->brand, $r->brand_ar, $r->sku]))),
                    't_cat' => $words($catNames),
                    'sku' => self::norm((string) $r->sku),
                ];
            })->all();
        });
    }

    /** GET /api/search?q=نص&limit=8 */
    public function search(Request $request): JsonResponse
    {
        $q = mb_substr(trim(\App\Support\Input::str($request->query('q', ''))), 0, 100);
        $limit = max(1, min(200, $request->integer('limit', 8)));
        $nq = self::norm($q);
        if ($nq === '') {
            return response()->json(['query' => $q, 'total' => 0, 'products' => []]);
        }
        $words = array_values(array_unique(array_filter(explode(' ', $nq), fn ($w) => $w !== '')));

        // الكلمة تطابق إذا كانت بداية كلمة في المنتج (بعد التبسيط): «سماعة» تطابق «سماعات» و«السماعة»
        // ولا تطابق جزءاً من وسط كلمة أخرى
        $match = function (string $w, array $tokens): bool {
            $sw = self::stem($w);
            foreach ($tokens as $t) {
                if (str_starts_with($t, $w) || str_starts_with(self::stem($t), $sw) || (mb_strlen($sw) >= 3 && str_starts_with($t, 'ال'.$sw))) {
                    return true;
                }
            }

            return false;
        };
        $inMain = fn ($p, $w) => $match($w, $p['t_name']) || $match($w, $p['t_meta']) || (mb_strlen($w) >= 3 && str_contains($p['sku'], $w));
        $inName = fn ($p, $w) => $match($w, $p['t_name']);

        $all = self::index();
        // 1) كل الكلمات في اسم المنتج أو علامته أو SKU
        $found = array_values(array_filter($all, fn ($p) => count(array_filter($words, fn ($w) => $inMain($p, $w))) === count($words)));
        // 3) عبارة طويلة (3 كلمات أو أكثر) بدون نتائج: المنتجات التي فيها كل الكلمات إلا واحدة
        if (! $found && count($words) >= 3) {
            $found = array_values(array_filter($all, fn ($p) => count(array_filter($words, fn ($w) => $inMain($p, $w))) >= count($words) - 1));
        }
        $score = fn ($p) => array_sum(array_map(fn ($w) => $inName($p, $w) ? 2 : ($inMain($p, $w) ? 1 : 0), $words));
        usort($found, fn ($a, $b) => [$score($b), $b['stock'] > 0] <=> [$score($a), $a['stock'] > 0]);

        // الأقسام التي يطابق اسمها البحث: تظهر كروابط «تصفّح القسم» (لا تُخلط منتجاتها بالنتائج)
        $catRows = Cache::remember(self::CACHE_KEY.'.cats', 600, fn () => DB::table('categories')->where('is_active', true)->orderBy('sort_order')->get(['name_ar', 'slug'])
            ->map(fn ($c) => ['name' => $c->name_ar, 'slug' => $c->slug, 't' => array_values(array_filter(explode(' ', self::norm($c->name_ar))))])->all());
        $cats = array_values(array_map(fn ($c) => ['name' => $c['name'], 'slug' => $c['slug']],
            array_filter($catRows, fn ($c) => count(array_filter($words, fn ($w) => $match($w, $c['t']))) === count($words))));

        $strip = fn ($p) => array_diff_key($p, ['t_name' => 1, 't_meta' => 1, 't_cat' => 1, 'sku' => 1]);
        \App\Services\Activity::logSearch($q, count($found));

        return response()->json([
            'query' => $q,
            'total' => count($found),
            'categories' => array_slice($cats, 0, 6),
            'products' => \App\Services\ProductOptions::withColors(array_map($strip, array_slice($found, 0, $limit))),   // خارج الفهرس المحفوظ
        ])->header('Cache-Control', 'public, max-age=30');
    }
}
