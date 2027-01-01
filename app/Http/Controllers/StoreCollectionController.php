<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\HomeSectionController;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «عرض المزيد» في بطاقة الأقسام بالصفحة الرئيسية: /h/{section}/{card}
 * كل منتجات الأقسام الموجودة داخل البطاقة (مع أقسامها الفرعية) في صفحة واحدة،
 * بقالب صفحة القسم (category.html): صور الأقسام بالأعلى، والتصفية حسب القسم والعلامة والسعر.
 */
class StoreCollectionController extends Controller
{
    public function __construct(private Settings $settings) {}

    public static function data(int $sectionId, int $cardIndex): ?array
    {
        $s = DB::table('home_sections')->where('id', $sectionId)->where('type', 'categories')->where('is_active', true)->first();
        $card = $s ? (HomeSectionController::cards($s)[$cardIndex] ?? null) : null;
        if (! $card) {
            return null;
        }
        $all = DB::table('categories')->where('is_active', true)->get(['id', 'parent_id'])->keyBy('id');
        $kids = $all->groupBy(fn ($c) => $c->parent_id ?? 0);

        // كل قسم (ومعه أقسامه الفرعية) ← قسم البطاقة الذي يتبعه
        $branch = [];
        $walk = function ($pid, $top) use (&$walk, &$branch, $kids) {
            foreach ($kids[$pid] ?? [] as $c) {
                $branch[$c->id] ??= $top;
                $walk($c->id, $top);
            }
        };
        foreach ($card['items'] as $it) {
            $branch[$it['id']] = $it['id'];
            $walk($it['id'], $it['id']);
        }
        $ids = array_keys($branch);

        $rows = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->where('p.is_visible', true)
            ->where(fn ($w) => $w->whereIn('p.category_id', $ids)
                ->orWhereExists(fn ($e) => $e->from('category_product')->whereColumn('product_id', 'p.id')->whereIn('category_id', $ids)))
            ->orderByRaw('v.stock_qty = 0')->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->limit(1000)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', \App\Services\Catalog::preorderCol(), \App\Services\ProductOptions::col(), 'p.category_id', 'p.created_at', 'v.price', 'v.compare_at_price', 'v.stock_qty', 'b.id as brand_id', 'b.name as brand', 'b.name_ar as brand_ar']);
        $pids = $rows->pluck('id');
        $images = DB::table('product_images')->whereIn('product_id', $pids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
        $pivot = DB::table('category_product')->whereIn('product_id', $pids)->get()->groupBy('product_id');

        $products = $rows->map(function ($r) use ($images, $pivot, $branch) {
            $img = ($images[$r->id] ?? collect())->first();
            $cats = ($pivot[$r->id] ?? collect())->pluck('category_id')->push($r->category_id)->filter()->unique();

            return [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'options' => (bool) $r->has_options, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'images' => \App\Services\Catalog::gallery($images[$r->id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$r->id] ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                'brand_id' => $r->brand_id, 'brand' => $r->brand_ar ?: $r->brand,
                'subs' => $cats->map(fn ($c) => $branch[$c] ?? null)->filter()->unique()->values()->all(),
                'created' => $r->created_at,
            ];
        })->all();
        $products = \App\Services\ProductOptions::withColors($products);

        $children = array_map(fn ($it) => [
            'id' => $it['id'], 'name' => $it['name'], 'slug' => ltrim(rawurldecode(substr($it['link'], 3)), '/'), 'image' => $it['image'], 'alt' => $it['alt'],
            'count' => count(array_filter($products, fn ($p) => in_array($it['id'], $p['subs'], true))),
        ], $card['items']);

        return \App\Services\FitDevices::attach([
            'kind' => 'collection',
            'category' => ['id' => 0, 'name' => $card['title'], 'name_en' => null, 'slug' => '', 'image' => null, 'alt' => '',
                'description' => implode('، ', array_column($card['items'], 'name'))],
            'trail' => [],
            'children' => $children,
            'products' => $products,
        ]);
    }

    /** GET /api/collections/{section}/{card} (تطبيق الجوال) */
    public function json(int $section, int $card): JsonResponse
    {
        $d = self::data($section, $card);

        return $d ? response()->json($d) : response()->json(['error' => ['message' => 'الصفحة غير موجودة.']], 404);
    }

    /** GET /h/{section}/{card} */
    public function page(int $section, int $card): Response
    {
        $html = (string) file_get_contents(resource_path('pages/category.html'));
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $d = self::data($section, $card);
        $json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        if (! $d) {
            $head = '<base href="/"><meta name="robots" content="noindex"><title>الصفحة غير موجودة | '.e($store).'</title>';
            $data = '<script>window.__CATEGORY__=null;</script>';
            $status = 404;
        } else {
            $name = $d['category']['name'];
            $n = count($d['products']);
            $desc = Str::limit("تسوّق {$name} من {$store}: ".$d['category']['description'].($n ? ' — '.Admin\CategoryController::count($n, 'منتج واحد', 'منتجان', 'منتجات', 'منتجاً') : '').'. توصيل سريع والدفع عند الاستلام.', 160, '…');
            $head = implode("\n", [
                '<base href="/">',
                '<title>'.e("{$name} | {$store}").'</title>',
                '<meta name="description" content="'.e($desc).'">',
                '<meta name="robots" content="noindex, follow">',   // صفحة تجميعية: الأقسام نفسها هي المفهرسة
                '<meta property="og:title" content="'.e($name).'">',
                '<meta property="og:description" content="'.e($desc).'">',
            ]);
            $data = '<script>window.__CATEGORY__='.$json($d).';</script>';
            $status = 200;
        }
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = preg_replace_callback('#<meta charset="UTF-8">#', fn () => "<meta charset=\"UTF-8\">\n".$head, $html, 1);
        $html = preg_replace_callback('#<script src="js/#', fn () => $data."\n<script src=\"js/", $html, 1);

        return response($html, $status)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
