<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * صفحة العلامة التجارية للعملاء: /b/{slug}
 * منتجات الشركة مع التصفية حسب القسم، وتستخدم نفس قالب صفحة القسم (category.html) مع وسوم SEO من الخادم
 */
class StoreBrandController extends Controller
{
    public function __construct(private Settings $settings) {}

    public static function data(string $slug): ?array
    {
        $b = DB::table('brands as b')->leftJoin('media as m', 'm.id', '=', 'b.media_id')
            ->where('b.slug', $slug)->where('b.is_active', true)->first(['b.*', 'm.alt']);
        if (! $b) {
            return null;
        }
        // كل قسم ← القسم الرئيسي الذي يتبعه (للتصفية حسب القسم)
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
            ->where('p.is_visible', true)->where('p.brand_id', $b->id)
            ->orderByRaw('v.stock_qty = 0')->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->limit(1000)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', \App\Services\Catalog::preorderCol(), \App\Services\ProductOptions::col(), 'p.category_id', 'p.created_at', 'v.price', 'v.compare_at_price', 'v.stock_qty']);
        $pids = $rows->pluck('id');
        $images = DB::table('product_images')->whereIn('product_id', $pids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $pivot = DB::table('category_product')->whereIn('product_id', $pids)->get()->groupBy('product_id');

        $products = $rows->map(function ($r) use ($images, $pivot, $root, $b) {
            $img = ($images[$r->id] ?? collect())->first();
            $subs = ($pivot[$r->id] ?? collect())->pluck('category_id')->push($r->category_id)->filter()
                ->map($root)->filter()->unique()->values()->all();

            return [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'options' => (bool) $r->has_options, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'images' => \App\Services\Catalog::gallery($images[$r->id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$r->id] ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                'brand_id' => $b->id, 'brand' => $b->name_ar ?: $b->name, 'subs' => $subs, 'created' => $r->created_at,
            ];
        })->all();
        $products = \App\Services\ProductOptions::withColors($products);

        // الأقسام الرئيسية التي فيها منتجات لهذه الشركة
        $children = collect($products)->pluck('subs')->flatten()->unique()
            ->sortBy(fn ($id) => array_search($id, $cats->keys()->all()))
            ->map(fn ($id) => ['id' => $id, 'name' => $cats[$id]->name_ar, 'slug' => $cats[$id]->slug, 'image' => $cats[$id]->image_url, 'image_thumb' => \App\Services\Catalog::thumb($cats[$id]->image_url), 'alt' => $cats[$id]->name_ar,
                'count' => count(array_filter($products, fn ($p) => in_array($id, $p['subs'], true)))])
            ->values()->all();

        return [
            'kind' => 'brand',
            'category' => ['id' => $b->id, 'name' => $b->name_ar ?: $b->name, 'name_en' => $b->name, 'slug' => $b->slug,
                'image' => $b->logo_url, 'alt' => $b->alt ?: $b->name, 'description' => $b->description,
                'meta_title' => $b->meta_title ?? null, 'meta_description' => $b->meta_description ?? null],
            'trail' => [['name' => 'العلامات التجارية', 'url' => '/brands']],
            'children' => $children,
            'products' => $products,
        ];
    }

    /** أقسام العلامة أعلى صفحتها: صورة القسم واسمه وعدد منتجاته (نفس brandCats في category-page.js، وفي التطبيق BrandCats) */
    public static function tiles(array $children, int $total): string
    {
        $tile = fn (int $id, string $im, string $name, int $n) => '<button type="button" class="cg-bc" data-sub="'.$id.'" aria-pressed="'.($id ? 'false' : 'true').'"><span class="cg-bc-im">'.$im.'</span><span class="cg-bc-t"><b>'.e($name).'</b><small>'.StoreCategoryController::word($n).'</small></span></button>';
        $grid = '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="6.5" height="6.5" rx="1.5"></rect><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"></rect><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"></rect><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"></rect></svg>';

        return $tile(0, $grid, 'الكل', $total)
            .implode('', array_map(fn ($c) => $tile((int) $c['id'], ! empty($c['image']) ? '<img src="'.e(($c['image_thumb'] ?? null) ?: $c['image']).'" alt="">' : '<i>'.e(mb_substr(trim((string) $c['name']), 0, 1)).'</i>', (string) $c['name'], (int) $c['count']), $children));
    }

    /** GET /api/brands/{slug} */
    public function json(string $slug): JsonResponse
    {
        $d = self::data($slug);

        return $d ? response()->json($d) : response()->json(['error' => ['message' => 'العلامة التجارية غير موجودة.']], 404);
    }

    /** GET /b/{slug} */
    public function page(string $slug): Response
    {
        $html = (string) file_get_contents(resource_path('pages/category.html'));
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $d = self::data($slug);
        $json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        if (! $d) {
            return response($this->inject($html, '<base href="/"><meta name="robots" content="noindex"><title>العلامة التجارية غير موجودة | '.e($store).'</title>', '<script>window.__CATEGORY__={"kind":"brand","missing":true};</script>'), 404)
                ->header('Content-Type', 'text/html; charset=UTF-8');
        }
        $c = $d['category'];
        $url = url('/b/'.rawurlencode($c['slug']));
        $n = count($d['products']);
        $title = $c['name'] === $c['name_en'] ? $c['name'] : "{$c['name']} {$c['name_en']}";
        $desc = Str::limit(trim((string) ($c['meta_description'] ?? '')) ?: trim(strip_tags((string) $c['description'])) ?: ("منتجات {$title} الأصلية من {$store}".($n ? ' — '.Admin\CategoryController::count($n, 'منتج واحد', 'منتجان', 'منتجات', 'منتجاً') : '').'. '
            .($d['children'] ? 'تشمل: '.implode('، ', array_column(array_slice($d['children'], 0, 6), 'name')).'. ' : '').'توصيل سريع والدفع عند الاستلام.'), 160, '…');
        $crumbs = [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'العلامات التجارية', 'item' => url('/brands')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $c['name'], 'item' => $url],
        ];
        $top = array_slice($d['products'], 0, 30);
        $list = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $title, 'numberOfItems' => $n,
            'itemListElement' => array_map(fn ($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => url('/p/'.rawurlencode($p['slug'])), 'name' => $p['name']], $top, array_keys($top))];
        $image = $c['image'] ? url('/'.ltrim($c['image'], '/')) : null;
        $brandLd = array_filter(['@context' => 'https://schema.org', '@type' => 'Brand', 'name' => $c['name_en'], 'alternateName' => $c['name'] !== $c['name_en'] ? $c['name'] : null, 'url' => $url, 'logo' => $image]);

        $head = implode("\n", array_filter([
            '<base href="/">',
            '<title>'.e((trim((string) ($c['meta_title'] ?? '')) ?: "منتجات {$title}")." | {$store}").'</title>',
            '<meta name="description" content="'.e($desc).'">',
            '<link rel="canonical" href="'.e($url).'">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="'.e($store).'">',
            '<meta property="og:title" content="'.e($title).'">',
            '<meta property="og:description" content="'.e($desc).'">',
            '<meta property="og:url" content="'.e($url).'">',
            '<meta property="og:locale" content="ar_KW">',
            $image ? '<meta property="og:image" content="'.e($image).'">' : null,
            '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $crumbs]).'</script>',
            '<script type="application/ld+json">'.$json($brandLd).'</script>',
            '<script type="application/ld+json">'.$json($list).'</script>',
        ]));

        // أول رسم من الخادم (بدون قفزة عند تشغيل category-page.js) مثل القسم والعروض
        return response($this->inject(StoreCategoryController::prerender($html, $d), $head, '<script>window.__CATEGORY__='.$json($d).';</script>'))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    private function inject(string $html, string $head, string $data): string
    {
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = preg_replace_callback('#<meta charset="UTF-8">#', fn () => "<meta charset=\"UTF-8\">\n".$head, $html, 1);

        return preg_replace_callback('#<script src="js/#', fn () => $data."\n<script src=\"js/", $html, 1);
    }
}
