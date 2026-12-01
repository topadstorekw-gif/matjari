<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * البحث في منتجات المتجر (البحث المباشر في الهيدر وصفحة نتائج البحث)
 * يوحّد الحروف العربية (أ إ آ ← ا، ة ← ه، ى ← ي) ويبسّط الكلمات (سماعات ← سماع)
 * ويبحث في اسم المنتج والاسم الإنجليزي وSKU والعلامة التجارية والأقسام
 */
class StoreSearchController extends Controller
{
    public const CACHE_KEY = 'search.index';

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
                ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
                ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->where('p.is_visible', true)
                ->orderByDesc('p.created_at')
                ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', 'v.sku', 'v.price', 'v.compare_at_price', 'v.stock_qty',
                    'b.name as brand', 'b.name_ar as brand_ar', 'c.name_ar as category', 'p.category_id']);
            $cats = DB::table('category_product as cp')->join('categories as c', 'c.id', '=', 'cp.category_id')
                ->get(['cp.product_id', 'c.name_ar'])->groupBy('product_id');
            $images = DB::table('product_images')->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url', 'alt_ar'])->groupBy('product_id');

            return $rows->map(function ($r) use ($cats, $images) {
                $img = ($images[$r->id] ?? collect())->first();
                $catNames = ($cats[$r->id] ?? collect())->pluck('name_ar')->push($r->category)->filter()->unique()->implode(' ');

                return [
                    'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                    'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                    'stock' => (int) $r->stock_qty, 'image' => $img->url ?? null, 'alt' => $img->alt_ar ?? $r->name_ar,
                    'category' => $r->category, 'category_id' => $r->category_id, 'brand' => $r->brand,
                    'name_key' => self::norm($r->name_ar.' '.$r->name_en),
                    'key' => self::norm(implode(' ', array_filter([$r->name_ar, $r->name_en, $r->sku, $r->brand, $r->brand_ar, $catNames]))),
                ];
            })->all();
        });
    }

    /** GET /api/search?q=نص&limit=8 */
    public function search(Request $request): JsonResponse
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $limit = max(1, min(200, $request->integer('limit', 8)));
        $nq = self::norm($q);
        if ($nq === '') {
            return response()->json(['query' => $q, 'total' => 0, 'products' => []]);
        }
        $words = array_values(array_filter(array_map([self::class, 'stem'], explode(' ', $nq)), fn ($w) => $w !== ''));
        $score = function ($p) use ($words) {
            $s = 0;
            foreach ($words as $w) {
                if (str_contains($p['key'], $w)) {
                    $s += str_contains($p['name_key'], $w) ? 2 : 1;   // التطابق في الاسم أهم
                }
            }

            return $s;
        };
        $hits = fn ($p) => count(array_filter($words, fn ($w) => str_contains($p['key'], $w)));

        $all = self::index();
        // أولاً: المنتجات التي فيها كل الكلمات، وإذا لا يوجد: التي فيها بعض الكلمات
        $found = array_values(array_filter($all, fn ($p) => $hits($p) === count($words)));
        if (! $found && count($words) > 1) {
            $found = array_values(array_filter($all, fn ($p) => $hits($p) > 0));
        }
        usort($found, fn ($a, $b) => [$score($b), $b['stock'] > 0, -mb_strpos($a['name_key'].' '.$words[0], $words[0])]
            <=> [$score($a), $a['stock'] > 0, -mb_strpos($b['name_key'].' '.$words[0], $words[0])]);

        $strip = fn ($p) => array_diff_key($p, ['key' => 1, 'name_key' => 1]);

        return response()->json([
            'query' => $q,
            'total' => count($found),
            'products' => array_map($strip, array_slice($found, 0, $limit)),
        ])->header('Cache-Control', 'public, max-age=30');
    }
}
