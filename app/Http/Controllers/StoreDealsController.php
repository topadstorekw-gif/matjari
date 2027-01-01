<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * صفحة العروض: /deals — كل المنتجات الظاهرة التي لها خصم (السعر قبل الخصم أعلى من السعر)
 * تلقائياً من قاعدة البيانات، وتستخدم قالب صفحة القسم (category.html) مع التصفية حسب القسم والعلامة
 */
class StoreDealsController extends Controller
{
    public function __construct(private Settings $settings) {}

    public static function data(): array
    {
        $cats = DB::table('categories')->where('is_active', true)->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'parent_id', 'slug', 'name_ar', 'image_url'])->keyBy('id');
        $root = function ($id) use ($cats) {
            for ($i = 0, $c = $cats[$id] ?? null; $c && $c->parent_id && isset($cats[$c->parent_id]) && $i < 20; $i++) {
                $c = $cats[$c->parent_id];
            }

            return $c->id ?? null;
        };
        $rows = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->where('p.is_visible', true)->whereNotNull('v.compare_at_price')->whereColumn('v.compare_at_price', '>', 'v.price')
            // المتوفر أولاً، ثم الخصم الأكبر
            ->orderByRaw('v.stock_qty = 0')->orderByRaw('(v.compare_at_price - v.price) / v.compare_at_price DESC')->orderByDesc('p.id')
            ->limit(1000)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', \App\Services\Catalog::preorderCol(), \App\Services\ProductOptions::col(), 'p.category_id', 'p.created_at', 'v.price', 'v.compare_at_price', 'v.stock_qty', 'b.id as brand_id', 'b.name as brand', 'b.name_ar as brand_ar']);
        $pids = $rows->pluck('id');
        $images = DB::table('product_images')->whereIn('product_id', $pids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $pivot = DB::table('category_product')->whereIn('product_id', $pids)->get()->groupBy('product_id');

        $products = $rows->map(function ($r) use ($images, $pivot, $root) {
            $img = ($images[$r->id] ?? collect())->first();

            return [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                'price' => (float) $r->price, 'old' => (float) $r->compare_at_price,
                'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'options' => (bool) $r->has_options, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'images' => \App\Services\Catalog::gallery($images[$r->id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$r->id] ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                'brand_id' => $r->brand_id, 'brand' => $r->brand_ar ?: $r->brand,
                'subs' => ($pivot[$r->id] ?? collect())->pluck('category_id')->push($r->category_id)->filter()->map($root)->filter()->unique()->values()->all(),
                'created' => $r->created_at,
            ];
        })->all();
        $products = \App\Services\ProductOptions::withColors($products);
        $order = $cats->keys()->all();
        $children = collect($products)->pluck('subs')->flatten()->unique()->sortBy(fn ($id) => array_search($id, $order))
            ->map(fn ($id) => ['id' => $id, 'name' => $cats[$id]->name_ar, 'slug' => $cats[$id]->slug, 'image' => $cats[$id]->image_url, 'alt' => $cats[$id]->name_ar,
                'count' => count(array_filter($products, fn ($p) => in_array($id, $p['subs'], true)))])
            ->values()->all();
        $best = $products ? max(array_map(fn ($p) => (int) round((1 - $p['price'] / $p['old']) * 100), $products)) : 0;

        return [
            'kind' => 'deals',
            'category' => ['id' => 0, 'name' => 'العروض والتخفيضات', 'name_en' => 'Deals', 'slug' => 'deals', 'image' => null, 'alt' => '',
                'description' => $products ? 'كل المنتجات المخفّضة في مكان واحد'.($best ? " — خصومات حتى {$best}%" : '').'.' : null],
            'trail' => [],
            'children' => $children,
            'products' => $products,
        ];
    }

    /** GET /api/deals */
    public function json(): JsonResponse
    {
        return response()->json(self::data());
    }

    /** GET /deals */
    public function page(): Response
    {
        $html = (string) file_get_contents(resource_path('pages/category.html'));
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $d = self::data();
        $json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        $url = url('/deals');
        $n = count($d['products']);
        $desc = Str::limit("عروض وتخفيضات {$store}".($n ? ' — '.Admin\CategoryController::count($n, 'منتج واحد مخفّض', 'منتجان مخفّضان', 'منتجات مخفّضة', 'منتجاً مخفّضاً') : '').'. '
            .($d['children'] ? 'في: '.implode('، ', array_column(array_slice($d['children'], 0, 6), 'name')).'. ' : '').'توصيل سريع والدفع عند الاستلام.', 160, '…');
        $top = array_slice($d['products'], 0, 30);
        $list = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'العروض والتخفيضات', 'numberOfItems' => $n,
            'itemListElement' => array_map(fn ($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => url('/p/'.rawurlencode($p['slug'])), 'name' => $p['name']], $top, array_keys($top))];
        $head = implode("\n", [
            '<base href="/">',
            '<title>'.e("العروض والتخفيضات | {$store}").'</title>',
            '<meta name="description" content="'.e($desc).'">',
            '<link rel="canonical" href="'.e($url).'">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="'.e($store).'">',
            '<meta property="og:title" content="'.e("العروض والتخفيضات | {$store}").'">',
            '<meta property="og:description" content="'.e($desc).'">',
            '<meta property="og:url" content="'.e($url).'">',
            '<meta property="og:locale" content="ar_KW">',
            '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'العروض', 'item' => $url],
            ]]).'</script>',
            '<script type="application/ld+json">'.$json($list).'</script>',
        ]);
        $html = StoreCategoryController::prerender($html, $d);   // أول رسم من الخادم (بدون قفزة عند تشغيل السكربت)
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = preg_replace_callback('#<meta charset="UTF-8">#', fn () => "<meta charset=\"UTF-8\">\n".$head, $html, 1);
        $html = preg_replace_callback('#<script src="js/#', fn () => '<script>window.__CATEGORY__='.$json($d).";</script>\n<script src=\"js/", $html, 1);

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
