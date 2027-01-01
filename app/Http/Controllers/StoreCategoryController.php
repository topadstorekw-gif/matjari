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
    /** عدد البطاقات في أول عرض — نفس PAGE في js/category-page.js */
    public const PAGE = 24;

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
            $subs = $cats->map(fn ($c) => $branch[$c] ?? null)->filter()->unique()->values()->all();

            return [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'options' => (bool) $r->has_options, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'images' => \App\Services\Catalog::gallery($images[$r->id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$r->id] ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                'brand_id' => $r->brand_id, 'brand' => $r->brand_ar ?: $r->brand, 'subs' => $subs,
                'created' => $r->created_at,
            ];
        })->all();
        $products = \App\Services\ProductOptions::withColors($products);

        $children = collect($kids[$cat->id] ?? [])->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name_ar, 'slug' => $c->slug, 'image' => $c->image_url, 'image_thumb' => \App\Services\Catalog::thumb($c->image_url) ?? $c->image_url, 'alt' => $c->alt ?: $c->name_ar,
            'count' => count(array_filter($products, fn ($p) => in_array($c->id, $p['subs'], true))),
        ])->values()->all();

        return \App\Services\FitDevices::attach([
            'category' => ['id' => $cat->id, 'name' => $cat->name_ar, 'name_en' => $cat->name_en, 'slug' => $cat->slug, 'image' => $cat->image_url, 'image_thumb' => \App\Services\Catalog::thumb($cat->image_url) ?? $cat->image_url, 'alt' => $cat->alt ?: $cat->name_ar,
                'about' => $cat->description ?? null, 'meta_title' => $cat->meta_title ?? null, 'meta_description' => $cat->meta_description ?? null],
            'trail' => $trail,
            'children' => $children,
            'products' => $products,
        ]);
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

        return response($this->inject(self::prerender($html, $d), $head, '<script>window.__CATEGORY__='.$json($d).';</script>'))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** صيغة عدد المنتجات بالعربي — نفس word() في js/category-page.js */
    public static function word(int $n): string
    {
        return $n === 0 ? 'لا توجد منتجات' : Admin\CategoryController::count($n, 'منتج واحد', 'منتجان', 'منتجات', 'منتجاً');
    }

    /**
     * أول رسم لصفحة القسم/العروض/العلامة من الخادم بنفس ما يرسمه js/category-page.js (head + render بدون فلاتر):
     * المسار والعنوان والصورة والعدد والأقسام الفرعية والفلاتر، وبطاقات تحميل بعدد المنتجات الظاهرة، أو صندوق «لا توجد منتجات»
     * — حتى لا يتغيّر ارتفاع الصفحة (ولا يقفز الفوتر) عند تشغيل السكربت. الجافاسكربت يعيد رسم نفس المحتوى.
     */
    public static function prerender(string $html, array $d): string
    {
        $c = $d['category'];
        $kind = $d['kind'] ?? 'category';
        $brand = $kind === 'brand';
        $deals = $kind === 'deals';
        $flat = $brand || $deals || $kind === 'all';
        $products = $d['products'] ?? [];
        $children = $d['children'] ?? [];
        $total = count($products);
        // محتوى العنصر صاحب id (العناصر المقصودة بلا عناصر متداخلة من نفس النوع)
        $inner = fn (string $h, string $id, string $content) => preg_replace_callback('#(<([a-z0-9]+)\b[^>]*\bid="'.$id.'"[^>]*>)(.*?)(</\2>)#s', fn ($m) => $m[1].$content.$m[4], $h, 1);
        // إظهار/إخفاء أول وسم يطابق $open
        $hide = fn (string $h, string $open, bool $hidden) => preg_replace_callback('#<[a-z0-9]+\b[^>]*'.$open.'[^>]*>#', function ($m) use ($hidden) {
            $t = preg_replace('#\s+hidden(?=[\s>])#', '', $m[0]);

            return $hidden ? substr($t, 0, -1).' hidden>' : $t;
        }, $h, 1);

        $crumbs = '<a href="/">الرئيسية</a>'.implode('', array_map(fn ($t) => '<span aria-hidden="true">‹</span><a href="'.e(! empty($t['url']) ? $t['url'] : '/c/'.rawurlencode($t['slug'])).'">'.e($t['name']).'</a>', $d['trail'] ?? []))
            .'<span aria-hidden="true">‹</span><span aria-current="page">'.e($c['name']).'</span>';
        $html = $inner($html, 'cgCrumbs', $crumbs);
        $html = $inner($html, 'cgTitle', e($brand && ! empty($c['name_en']) && $c['name_en'] !== $c['name'] ? $c['name'].' '.$c['name_en'] : $c['name']));
        $desc = $flat ? (string) ($c['description'] ?? '') : '';
        $html = $hide($inner($html, 'cgDesc', e($desc)), 'id="cgDesc"', $desc === '');
        if ($brand || $deals) {
            $html = preg_replace_callback('#<div class="sp-head cbox cg-head">#', fn () => '<div class="sp-head cbox cg-head'.($brand ? ' cg-brand' : '').($deals ? ' cg-deals' : '').'">', $html, 1);
        }
        $img = $deals ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.5"/><path d="m9 15 6-6M9.5 9.5h.01M14.5 14.5h.01"/></svg>'
            : (! empty($c['image']) ? '<img src="'.e(($c['image_thumb'] ?? null) ?: $c['image']).'" alt="'.e($c['alt'] ?? '').'">' : '');
        if ($img !== '') {
            $html = $hide($inner($html, 'cgImg', $img), 'id="cgImg"', false);
        }
        // «شنو جهازك؟»
        $html = $hide($inner($html, 'cgDevList', empty($d['devices']) ? '' : \App\Services\FitDevices::tiles($d['devices'])), 'id="cgDev"', empty($d['devices']));
        // أقسام العلامة (تصفية بنفس الصفحة)
        $html = $hide($inner($html, 'cgBs', $brand && $children ? StoreBrandController::tiles($children, $total) : ''), 'id="cgBs"', ! $brand || ! $children);
        // الأقسام الفرعية بصورها
        $html = $hide($inner($html, 'cgSubs', implode('', array_map(fn ($s) => '<a href="/c/'.rawurlencode((string) $s['slug']).'" class="cg-sub"><span class="cg-sub-img">'
            .(! empty($s['image']) ? '<img src="'.e(($s['image_thumb'] ?? null) ?: $s['image']).'" alt="'.e($s['alt'] ?? '').'" loading="lazy">' : '<b>'.e(mb_substr(trim((string) $s['name']), 0, 1)).'</b>')
            .'</span><span class="cg-sub-name">'.e($s['name']).'</span><small>'.self::word((int) $s['count']).'</small></a>', $children))), 'id="cgSubs"', $flat || ! $children);
        // الفلاتر
        $html = $inner($html, 'cgSubLegend', $flat || $kind === 'collection' ? 'القسم' : 'القسم الفرعي');
        $withCount = array_values(array_filter($children, fn ($s) => $s['count']));
        $html = $hide($html, 'id="cgSubGroup"', ! $withCount);
        $html = $inner($html, 'cgSubFilter', implode('', array_map(fn ($s) => '<label class="spf-check"><input type="checkbox" value="'.e($s['id']).'"> '.e($s['name']).' <span class="spf-n">('.$s['count'].')</span></label>', $withCount)));
        $brands = [];
        foreach ($products as $p) {
            if (! empty($p['brand_id'])) {
                $brands[$p['brand_id']] ??= ['name' => $p['brand'] ?? '', 'n' => 0];
                $brands[$p['brand_id']]['n']++;
            }
        }
        ksort($brands);   // نفس ترتيب Object.entries للأرقام
        $html = $hide($html, 'id="cgBrandGroup"', $brand || ! $brands);
        $html = $inner($html, 'cgBrands', implode('', array_map(fn ($id, $b) => '<label class="spf-check"><input type="checkbox" value="'.e($id).'"> '.e($b['name']).' <span class="spf-n">('.$b['n'].')</span></label>', array_keys($brands), $brands)));
        if ($deals) {
            $html = preg_replace_callback('#<option value="discount">#', fn () => '<option value="discount" selected>', $html, 1);
        }
        // العدد والشبكة
        $html = $inner($html, 'cgCount', self::word($total));
        $html = $hide($html, 'id="spClear"', true);
        $skel = str_repeat('<article class="pc pc-skel" aria-hidden="true"><span class="pc-img"></span><div class="pc-body"><i></i><i></i><i class="s"></i></div></article>', min($total, self::PAGE));
        $html = preg_replace_callback('#<!--CG_SKEL-->.*?<!--/CG_SKEL-->#s', fn () => $skel, $html, 1);
        $html = $hide($html, 'id="cgGrid"', ! $total);
        if ($total > self::PAGE) {
            $html = $hide($inner($html, 'cgMore', 'عرض المزيد ('.($total - self::PAGE).')'), 'id="cgMore"', false);
        }
        $html = $hide($html, 'class="sp-filters cbox" id="spFilters"', ! $total);
        $html = $hide($html, 'class="sp-tools"', ! $total);
        if (! $total) {
            $html = $hide($html, 'id="cgEmpty"', false);
            if ($deals || $brand) {
                $html = $inner($html, 'cgEmptyTitle', $deals ? 'لا توجد عروض حالياً' : e('لا توجد منتجات '.$c['name'].' حالياً'));
                $html = $inner($html, 'cgEmptyText', $deals ? 'العروض الجديدة تظهر هنا تلقائياً أول ما يتوفر خصم على أي منتج. تابعنا!' : 'تصفّح علامات تجارية أخرى، أو عُد لاحقاً.');
                if ($brand) {
                    $html = preg_replace_callback('#(<div class="sp-suggest">).*?(</div>)#s', fn ($m) => $m[1].'<a href="/">الصفحة الرئيسية</a><a href="/brands">كل العلامات التجارية</a>'.$m[2], $html, 1);
                }
            }
        }

        return $html;
    }

    private function inject(string $html, string $head, string $data): string
    {
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = preg_replace_callback('#<meta charset="UTF-8">#', fn () => "<meta charset=\"UTF-8\">\n".$head, $html, 1);

        return preg_replace_callback('#<script src="js/#', fn () => $data."\n<script src=\"js/", $html, 1);
    }
}
