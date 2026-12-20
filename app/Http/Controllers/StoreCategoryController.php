<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * صفحة القسم للعملاء: /c/{slug}
 * القسم وأقسامه الفرعية ومنتجاته (مع منتجات الأقسام الفرعية)، وتُرسل مع وسوم SEO من الخادم
 */
class StoreCategoryController extends Controller
{
    public function __construct(private Settings $settings) {}

    public static function data(string $slug): ?array
    {
        $cat = DB::table('categories as c')->leftJoin('media as m', 'm.id', '=', 'c.media_id')
            ->where('c.slug', $slug)->where('c.is_active', true)->first(['c.*', 'm.alt']);
        if (! $cat) {
            return null;
        }
        $all = DB::table('categories as c')->leftJoin('media as m', 'm.id', '=', 'c.media_id')
            ->where('c.is_active', true)->orderBy('c.sort_order')->orderBy('c.id')
            ->get(['c.id', 'c.parent_id', 'c.slug', 'c.name_ar', 'c.image_url', 'm.alt'])->keyBy('id');
        $kids = $all->groupBy(fn ($c) => $c->parent_id ?? 0);

        // كل قسم داخل هذا القسم ← القسم الفرعي المباشر الذي يتبعه (للتصفية حسب القسم الفرعي)
        $branch = [$cat->id => null];
        $walk = function ($pid, $top) use (&$walk, &$branch, $kids) {
            foreach ($kids[$pid] ?? [] as $c) {
                $branch[$c->id] = $top ?? $c->id;
                $walk($c->id, $top ?? $c->id);
            }
        };
        $walk($cat->id, null);
        $ids = array_keys($branch);

        $trail = [];
        for ($p = $cat->parent_id ? ($all[$cat->parent_id] ?? null) : null; $p; $p = $p->parent_id ? ($all[$p->parent_id] ?? null) : null) {
            array_unshift($trail, ['name' => $p->name_ar, 'slug' => $p->slug]);
        }

        $rows = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->where('p.is_visible', true)
            ->where(fn ($w) => $w->whereIn('p.category_id', $ids)
                ->orWhereExists(fn ($e) => $e->from('category_product')->whereColumn('product_id', 'p.id')->whereIn('category_id', $ids)))
            ->orderByRaw('v.stock_qty = 0')->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->limit(1000)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', \App\Services\Catalog::preorderCol(), 'p.category_id', 'p.created_at', 'v.price', 'v.compare_at_price', 'v.stock_qty', 'b.id as brand_id', 'b.name as brand', 'b.name_ar as brand_ar']);
        $pids = $rows->pluck('id');
        $images = DB::table('product_images')->whereIn('product_id', $pids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $pivot = DB::table('category_product')->whereIn('product_id', $pids)->get()->groupBy('product_id');

        $products = $rows->map(function ($r) use ($images, $pivot, $branch) {
            $img = ($images[$r->id] ?? collect())->first();
            $cats = ($pivot[$r->id] ?? collect())->pluck('category_id')->push($r->category_id)->filter()->unique();
            $subs = $cats->map(fn ($c) => $branch[$c] ?? null)->filter()->unique()->values()->all();

            return [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'images' => \App\Services\Catalog::gallery($images[$r->id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$r->id] ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                'brand_id' => $r->brand_id, 'brand' => $r->brand_ar ?: $r->brand, 'subs' => $subs,
                'created' => $r->created_at,
            ];
        })->all();

        $children = collect($kids[$cat->id] ?? [])->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name_ar, 'slug' => $c->slug, 'image' => $c->image_url, 'alt' => $c->alt ?: $c->name_ar,
            'count' => count(array_filter($products, fn ($p) => in_array($c->id, $p['subs'], true))),
        ])->values()->all();

        return [
            'category' => ['id' => $cat->id, 'name' => $cat->name_ar, 'name_en' => $cat->name_en, 'slug' => $cat->slug, 'image' => $cat->image_url, 'alt' => $cat->alt ?: $cat->name_ar,
                'about' => $cat->description ?? null, 'meta_title' => $cat->meta_title ?? null, 'meta_description' => $cat->meta_description ?? null],
            'trail' => $trail,
            'children' => $children,
            'products' => $products,
        ];
    }

    /** GET /api/categories/{slug} */
    public function json(string $slug): JsonResponse
    {
        $d = self::data($slug);

        return $d ? response()->json($d) : response()->json(['error' => ['message' => 'القسم غير موجود.']], 404);
    }

    /** GET /c/{slug} */
    public function page(string $slug): Response
    {
        $html = (string) file_get_contents(resource_path('pages/category.html'));
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $d = self::data($slug);
        $json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        if (! $d) {
            return response($this->inject($html, '<base href="/"><meta name="robots" content="noindex"><title>القسم غير موجود | '.e($store).'</title>', '<script>window.__CATEGORY__=null;</script>'), 404)
                ->header('Content-Type', 'text/html; charset=UTF-8');
        }
        $c = $d['category'];
        $url = url('/c/'.rawurlencode($c['slug']));
        $n = count($d['products']);
        $about = trim((string) ($c['about'] ?? ''));
        $desc = trim((string) ($c['meta_description'] ?? '')) ?: ($about !== '' ? Str::limit(preg_replace('/\s+/u', ' ', $about), 160, '…') : null) ?: Str::limit("تسوّق {$c['name']} من {$store}".($n ? ' — '.Admin\CategoryController::count($n, 'منتج واحد', 'منتجان', 'منتجات', 'منتجاً') : '').'. '
            .($d['children'] ? 'يشمل: '.implode('، ', array_column(array_slice($d['children'], 0, 6), 'name')).'. ' : '')
            .'توصيل سريع والدفع عند الاستلام.', 160, '…');
        $crumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => url('/')]];
        foreach ($d['trail'] as $i => $t) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $t['name'], 'item' => url('/c/'.rawurlencode($t['slug']))];
        }
        $crumbs[] = ['@type' => 'ListItem', 'position' => count($crumbs) + 1, 'name' => $c['name'], 'item' => $url];
        $list = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $c['name'], 'numberOfItems' => $n,
            'itemListElement' => array_map(fn ($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => url('/p/'.rawurlencode($p['slug'])), 'name' => $p['name']],
                array_slice($d['products'], 0, 30), array_keys(array_slice($d['products'], 0, 30)))];
        $image = $c['image'] ? url('/'.ltrim($c['image'], '/')) : null;

        $head = implode("\n", array_filter([
            '<base href="/">',
            '<title>'.e((trim((string) ($c['meta_title'] ?? '')) ?: $c['name']).' | '.$store).'</title>',
            '<meta name="description" content="'.e($desc).'">',
            '<link rel="canonical" href="'.e($url).'">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="'.e($store).'">',
            '<meta property="og:title" content="'.e($c['name']).'">',
            '<meta property="og:description" content="'.e($desc).'">',
            '<meta property="og:url" content="'.e($url).'">',
            '<meta property="og:locale" content="ar_KW">',
            $image ? '<meta property="og:image" content="'.e($image).'">' : null,
            '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $crumbs]).'</script>',
            '<script type="application/ld+json">'.$json($list).'</script>',
        ]));

        // نص تعريفي بالقسم أسفل الصفحة (يكتبه التاجر من لوحة التحكم ← الأقسام) — مهم لجوجل
        if ($about !== '') {
            $paras = implode('', array_map(fn ($p) => '<p>'.nl2br(e(trim($p))).'</p>', array_filter(preg_split('/\n\s*\n/', $about), 'trim')));
            $html = str_replace('<!--CATEGORY_ABOUT-->', '<section class="cbox cg-about" aria-labelledby="cgAboutT"><h2 id="cgAboutT">عن '.e($c['name']).'</h2>'.$paras.'</section>', $html);
        }

        return response($this->inject($html, $head, '<script>window.__CATEGORY__='.$json($d).';</script>'))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    private function inject(string $html, string $head, string $data): string
    {
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = preg_replace_callback('#<meta charset="UTF-8">#', fn () => "<meta charset=\"UTF-8\">\n".$head, $html, 1);

        return preg_replace_callback('#<script src="js/#', fn () => $data."\n<script src=\"js/", $html, 1);
    }
}
