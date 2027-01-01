<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «كل المنتجات»: /products — كل منتجات المتجر الظاهرة، وفوقها البحث والقسم والعلامة والسعر والترتيب.
 * بقالب صفحة القسم (category.html) مع شريط فلاتر خاص (bar) يرسمه الخادم ويشغّله js/category-page.js.
 * يفتحها «عرض الكل» في «مربعات صغيرة» بالرئيسية.
 */
class StoreAllController extends Controller
{
    public function __construct(private Settings $settings) {}

    public static function data(): array
    {
        $cats = DB::table('categories')->where('is_active', true)->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'parent_id', 'slug', 'name_ar', 'image_url'])->keyBy('id');
        $kids = $cats->groupBy(fn ($c) => $c->parent_id ?? 0);
        // القسم وكل ما فوقه: منتج القسم الفرعي يظهر مع القسم الرئيسي أيضاً. القسم المخفي يخفي فروعه
        $up = [];
        $order = [];
        $walk = function ($pid, array $path) use (&$walk, &$up, &$order, $kids) {
            foreach ($kids[$pid] ?? [] as $c) {
                if (isset($up[$c->id])) {
                    continue;
                }
                $up[$c->id] = [...$path, $c->id];
                $order[] = [$c, count($path)];
                $walk($c->id, $up[$c->id]);
            }
        };
        $walk(0, []);

        $rows = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->where('p.is_visible', true)
            ->orderByRaw('v.stock_qty = 0')->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->limit(3000)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', \App\Services\Catalog::preorderCol(), \App\Services\ProductOptions::col(), 'p.category_id', 'p.created_at', 'v.price', 'v.compare_at_price', 'v.stock_qty', 'b.id as brand_id', 'b.name as brand', 'b.name_ar as brand_ar']);
        $pids = $rows->pluck('id');
        $images = DB::table('product_images')->whereIn('product_id', $pids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $pivot = DB::table('category_product')->whereIn('product_id', $pids)->get()->groupBy('product_id');

        $products = $rows->map(function ($r) use ($images, $pivot, $up) {
            $img = ($images[$r->id] ?? collect())->first();

            return [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'options' => (bool) $r->has_options, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'images' => \App\Services\Catalog::gallery($images[$r->id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$r->id] ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                'brand_id' => $r->brand_id, 'brand' => $r->brand_ar ?: $r->brand, 'brand_en' => $r->brand,
                'subs' => ($pivot[$r->id] ?? collect())->pluck('category_id')->push($r->category_id)->filter()->flatMap(fn ($c) => $up[$c] ?? [])->unique()->values()->all(),
                'created' => $r->created_at,
            ];
        })->all();
        $products = \App\Services\ProductOptions::withColors($products);

        $counts = array_count_values(array_merge([], ...array_column($products, 'subs')));
        $children = [];
        foreach ($order as [$c, $depth]) {
            if ($n = $counts[$c->id] ?? 0) {
                $children[] = ['id' => $c->id, 'parent_id' => $c->parent_id, 'depth' => $depth, 'name' => $c->name_ar, 'slug' => $c->slug, 'image' => $c->image_url, 'alt' => $c->name_ar, 'count' => $n];
            }
        }

        return [
            'kind' => 'all',
            'category' => ['id' => 0, 'name' => 'كل المنتجات', 'name_en' => 'All products', 'slug' => 'products', 'image' => null, 'alt' => '', 'description' => null],
            'trail' => [],
            'children' => $children,
            'products' => $products,
        ];
    }

    /** GET /api/catalog (تطبيق الجوال) */
    public function json(): JsonResponse
    {
        return response()->json(self::data());
    }

    /** شريط الفلاتر فوق المنتجات */
    private static function bar(array $d): string
    {
        $brands = [];
        foreach ($d['products'] as $p) {
            if ($p['brand_id']) {
                $brands[$p['brand_id']] = ['name' => $p['brand'], 'n' => ($brands[$p['brand_id']]['n'] ?? 0) + 1];
            }
        }
        uasort($brands, fn ($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));
        $opt = fn ($id, $name, $n, $depth = 0) => '<option value="'.$id.'">'.str_repeat('— ', $depth).e($name).' ('.$n.')</option>';
        $x = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';

        return '<div class="alp-bar cbox" id="alBar">'
            .'<label class="alp-q"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/></svg><input type="search" id="alQ" placeholder="ابحث في كل المنتجات" aria-label="ابحث في كل المنتجات" autocomplete="off" enterkeyhint="search" maxlength="80"><button type="button" id="alQx" aria-label="مسح البحث" hidden>'.$x.'</button></label>'
            .'<div class="alp-f">'
            .($d['children'] ? '<label class="alp-s"><b>القسم</b><select id="alCat" aria-label="القسم"><option value="">كل الأقسام</option>'.implode('', array_map(fn ($c) => $opt($c['id'], $c['name'], $c['count'], $c['depth']), $d['children'])).'</select></label>' : '')
            .($brands ? '<label class="alp-s"><b>العلامة</b><select id="alBrand" aria-label="العلامة التجارية"><option value="">كل العلامات</option>'.implode('', array_map(fn ($id, $b) => $opt($id, $b['name'], $b['n']), array_keys($brands), $brands)).'</select></label>' : '')
            .'<button type="button" class="alp-s" id="alPrice" aria-expanded="false" aria-controls="alPriceBox"><b id="alPriceT">السعر</b></button>'
            .'<label class="alp-s"><b>الأحدث</b><select id="alSort" aria-label="الترتيب"><option value="new">الأحدث</option><option value="price-asc">الأقل سعراً</option><option value="price-desc">الأعلى سعراً</option><option value="discount">الخصم الأكبر</option></select></label>'
            .'</div>'
            .'<div class="alp-p" id="alPriceBox" hidden><div class="alp-pi"><input type="number" id="alMin" min="0" step="0.5" placeholder="من" inputmode="decimal" aria-label="أقل سعر"><span>—</span><input type="number" id="alMax" min="0" step="0.5" placeholder="إلى" inputmode="decimal" aria-label="أعلى سعر"><em>د.ك</em></div>'
            .'<div class="alp-pc" id="alChips"><button type="button" data-min="" data-max="10">أقل من 10</button><button type="button" data-min="10" data-max="25">10 – 25</button><button type="button" data-min="25" data-max="100">25 – 100</button><button type="button" data-min="100" data-max="">أكثر من 100</button></div></div>'
            .'</div>';
    }

    /** GET /products */
    public function page(): Response
    {
        $html = (string) file_get_contents(resource_path('pages/category.html'));
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $d = self::data();
        $json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        $url = url('/products');
        $n = count($d['products']);
        $top = array_filter($d['children'], fn ($c) => ! $c['depth']);
        $desc = Str::limit("كل منتجات {$store}".($n ? ' — '.StoreCategoryController::word($n) : '').'. '.($top ? 'في: '.implode('، ', array_column(array_slice($top, 0, 6), 'name')).'. ' : '').'توصيل سريع والدفع عند الاستلام.', 160, '…');
        $head = implode("\n", [
            '<base href="/">',
            '<title>'.e("كل المنتجات | {$store}").'</title>',
            '<meta name="description" content="'.e($desc).'">',
            '<link rel="canonical" href="'.e($url).'">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="'.e($store).'">',
            '<meta property="og:title" content="'.e("كل المنتجات | {$store}").'">',
            '<meta property="og:description" content="'.e($desc).'">',
            '<meta property="og:url" content="'.e($url).'">',
            '<meta property="og:locale" content="ar_KW">',
            '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'كل المنتجات', 'item' => $url],
            ]]).'</script>',
        ]);
        $html = StoreCategoryController::prerender($html, $d);
        $html = str_replace('<main class="cart-page search-page category-page">', '<main class="cart-page search-page category-page alp">', $html);
        if ($n) {
            $html = preg_replace('#<div class="sp-tools"#', '<button type="button" class="link-btn alp-x" id="alClear" hidden>مسح الفلاتر</button>'."\n      ".'$0', $html, 1);
            $html = preg_replace_callback('#<div class="sp-layout">#', fn ($m) => self::bar($d)."\n    ".$m[0], $html, 1);
        }
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = preg_replace_callback('#<meta charset="UTF-8">#', fn () => "<meta charset=\"UTF-8\">\n".$head, $html, 1);
        $html = preg_replace_callback('#<script src="js/#', fn () => '<script>window.__CATEGORY__='.$json($d).";</script>\n<script src=\"js/", $html, 1);

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
