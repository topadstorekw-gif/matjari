<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * صفحة المنتج للعملاء ومحركات البحث: /p/{slug}
 * تُرسل صفحة product.html مع وسوم SEO مكتوبة من الخادم (العنوان، الوصف، الرابط الأساسي،
 * Open Graph للمشاركة، وبيانات Schema.org للمنتج ومسار الصفحة)، لأن بعض محركات البحث ومنصات
 * المشاركة لا تشغّل JavaScript.
 */
class StoreProductController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** بيانات المنتج كما يحتاجها المتجر */
    public static function data(string $slug): ?array
    {
        $p = DB::table('products')->where('slug', $slug)->where('is_visible', true)->first();
        if (! $p) {
            return null;
        }
        $v = DB::table('product_variants')->where('product_id', $p->id)->orderBy('id')->first();
        $brand = $p->brand_id ? DB::table('brands')->find($p->brand_id) : null;
        $images = DB::table('product_images')->where('product_id', $p->id)->orderBy('sort_order')->orderBy('id')->get(['url', 'alt_ar']);
        // مسار الأقسام: الرئيسية ‹ القسم الأب ‹ القسم
        $trail = [];
        for ($c = $p->category_id ? DB::table('categories')->find($p->category_id) : null; $c; $c = $c->parent_id ? DB::table('categories')->find($c->parent_id) : null) {
            array_unshift($trail, ['name' => $c->name_ar, 'slug' => $c->slug]);
        }

        return [
            'id' => $p->id, 'slug' => $p->slug, 'name' => $p->name_ar, 'name_en' => $p->name_en,
            'short_description' => $p->short_description, 'description' => $p->description_ar,
            'highlights' => json_decode($p->highlights ?? '[]', true) ?: [],
            'specs' => json_decode($p->specs ?? '[]', true) ?: [],
            'super' => \App\Services\SuperProduct::enabled() ? \App\Services\SuperProduct::forStore($p->super_content ?? null) : null,
            'spec_design' => \App\Services\SpecDesign::enabled() ? \App\Services\SpecDesign::decode($p->spec_design ?? null) : null,
            'meta_title' => $p->meta_title, 'meta_description' => $p->meta_description,
            'price' => $v ? (float) $v->price : 0,
            'old' => $v && $v->compare_at_price !== null ? (float) $v->compare_at_price : null,
            'sku' => $v->sku ?? null, 'stock' => (int) ($v->stock_qty ?? 0),
            'preorder' => ! empty($p->preorder), 'preorder_note' => $p->preorder_note ?? null,
            'warranty_months' => (int) ($p->warranty_months ?? 0) ?: null,
            'weight_grams' => isset($v->weight_grams) ? (int) $v->weight_grams : null,
            'brand' => $brand ? ['name' => $brand->name, 'name_ar' => $brand->name_ar ?? $brand->name, 'logo' => $brand->logo_url, 'slug' => $brand->slug] : null,
            'images' => $images->values()->map(fn ($i, $k) => ['url' => $i->url, 'thumb' => \App\Services\Catalog::thumb($i->url), 'alt' => \App\Services\Catalog::alt($i->alt_ar, $p->name_ar, $k + 1)])->all(),
            'categories' => $trail,
            'rating' => \App\Services\Reviews::enabled() ? ['average' => (float) ($p->rating_avg ?? 0), 'count' => (int) ($p->rating_count ?? 0)] : null,
            'updated_at' => $p->updated_at,
        ];
    }

    /** GET /api/products/{slug} */
    public function json(string $slug): JsonResponse
    {
        $d = self::data($slug);

        return $d ? response()->json(['product' => $d]) : response()->json(['error' => ['message' => 'المنتج غير موجود.']], 404);
    }

    /** GET /p/{slug} */
    public function page(string $slug): Response
    {
        $html = (string) file_get_contents(resource_path('pages/product.html'));
        $d = self::data($slug);
        if (! $d) {
            $head = '<base href="/"><meta name="robots" content="noindex"><title>المنتج غير موجود | '.e($this->storeName()).'</title>';

            return response($this->inject($html, $head, '<script>window.__PRODUCT__=null;</script>'), 404)->header('Content-Type', 'text/html; charset=UTF-8');
        }

        $store = $this->storeName();
        $url = url('/p/'.rawurlencode($d['slug']));
        $title = ($d['meta_title'] ?: $d['name']).' | '.$store;
        $desc = $d['meta_description'] ?: Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($d['short_description'] ?: (string) $d['description']))), 160, '…');
        $images = array_map(fn ($i) => url('/'.ltrim($i['url'], '/')), $d['images']);
        $inStock = $d['stock'] > 0;

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $d['name'],
            'description' => $desc,
            'sku' => $d['sku'],
            'image' => $images,
            'url' => $url,
            'offers' => [
                '@type' => 'Offer',
                'url' => $url,
                'priceCurrency' => 'KWD',
                'price' => number_format($d['price'], 3, '.', ''),
                'availability' => $inStock ? 'https://schema.org/InStock' : ($d['preorder'] ? 'https://schema.org/PreOrder' : 'https://schema.org/OutOfStock'),
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@type' => 'Organization', 'name' => $store],
            ],
        ];
        // سعر قبل الخصم (يظهر مشطوباً في جوجل)
        if ($d['old'] !== null && $d['old'] > $d['price']) {
            $schema['offers']['priceSpecification'] = ['@type' => 'UnitPriceSpecification', 'priceType' => 'https://schema.org/StrikethroughPrice',
                'price' => number_format($d['old'], 3, '.', ''), 'priceCurrency' => 'KWD'];
        }
        // الشحن والاسترجاع («توصيل مجاني» و«استرجاع خلال 7 أيام» في نتائج جوجل)
        try {
            $schema['offers']['shippingDetails'] = \App\Services\Merchant::shippingDetails($d['price'], $d['weight_grams']);
            $schema['offers']['hasMerchantReturnPolicy'] = \App\Services\Merchant::returnPolicy();
        } catch (\Throwable $e) {
            report($e);
        }
        if ($d['brand']) {
            $schema['brand'] = ['@type' => 'Brand', 'name' => $d['brand']['name']];
        }
        // «category» لا يُرسل: Google Merchant يقبل فيه تصنيفات Google فقط ويعتبر أسماء الأقسام قيمة غير صالحة.
        // مسار القسم يصل لـ Google عبر BreadcrumbList بالأسفل.
        // التقييمات (Google: تقييمات حقيقية ظاهرة في الصفحة فقط، ومن عملاء اشتروا المنتج)
        if ($d['rating'] && $d['rating']['count'] > 0) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => number_format($d['rating']['average'], 1, '.', ''),
                'reviewCount' => $d['rating']['count'],
                'bestRating' => '5', 'worstRating' => '1',
            ];
            $schema['review'] = array_map(fn ($r) => array_filter([
                '@type' => 'Review',
                'author' => ['@type' => 'Person', 'name' => $r['author']],
                'datePublished' => substr($r['date'], 0, 10),
                'name' => $r['title'] ?: null,
                'reviewBody' => $r['body'],
                'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (string) $r['rating'], 'bestRating' => '5', 'worstRating' => '1'],
            ]), \App\Services\Reviews::list($d['id'], 'new', 1, 10)['reviews']);
        }
        $crumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => url('/')]];
        foreach ($d['categories'] as $i => $c) {
            $crumbs[] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $c['name'], 'item' => url('/c/'.rawurlencode($c['slug']))];
        }
        $crumbs[] = ['@type' => 'ListItem', 'position' => count($crumbs) + 1, 'name' => $d['name'], 'item' => $url];
        $json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);

        $head = implode("\n", array_filter([
            '<base href="/">',
            '<title>'.e($title).'</title>',
            '<meta name="description" content="'.e($desc).'">',
            '<link rel="canonical" href="'.e($url).'">',
            '<meta property="og:type" content="product">',
            '<meta property="og:site_name" content="'.e($store).'">',
            '<meta property="og:title" content="'.e($d['meta_title'] ?: $d['name']).'">',
            '<meta property="og:description" content="'.e($desc).'">',
            '<meta property="og:url" content="'.e($url).'">',
            '<meta property="og:locale" content="ar_KW">',
            $images ? '<meta property="og:image" content="'.e($images[0]).'">' : null,
            $images ? '<meta property="og:image:alt" content="'.e($d['name']).'">' : null,
            // الصورة الرئيسية تُحمَّل أولاً (وتساعد جوجل على اختيار صورة المنتج نفسه)
            $images ? '<link rel="preload" as="image" href="'.e($images[0]).'" fetchpriority="high">' : null,
            '<meta property="product:price:amount" content="'.number_format($d['price'], 3, '.', '').'">',
            '<meta property="product:price:currency" content="KWD">',
            '<meta name="twitter:card" content="summary_large_image">',
            '<script type="application/ld+json">'.$json($schema).'</script>',
            '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $crumbs]).'</script>',
            // «المنتج الخارق»: الأسئلة الشائعة تظهر في جوجل
            ($faq = \App\Services\SuperProduct::faq($d['super'])) ? '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'FAQPage',
                'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]], $faq)]).'</script>' : null,
        ]));

        // صورة المنتج الرئيسية موجودة في HTML من الخادم (لا تنتظر الجافاسكربت) — جوجل يعتمدها صورةً للنتيجة
        if ($images) {
            $html = str_replace('<img id="pdImg" alt="">', '<img id="pdImg" src="'.e($images[0]).'" alt="'.e($d['name']).'" fetchpriority="high">', $html);
        }
        // الحالة الفعلية فقط في HTML (لا تضارب عند جوجل): المنتج موجود ← بدون نص «المنتج غير موجود» المخفي،
        // ونموذج «أعلمني عند التوفر» فقط للمنتج النافد (غير الحجز المسبق) وأزراره معطّلة من الخادم — نفس شروط product-page.js
        $html = preg_replace_callback('#\s*<section class="cbox sp-empty" id="pdNotFound" hidden>.*?</section>#su', fn () => '', $html, 1);
        $pre = $d['stock'] === 0 && $d['preorder'];
        $out = $d['stock'] === 0 && ! $d['preorder'];
        if (! $out) {
            $html = preg_replace_callback('#\s*<form class="pd-notify" id="pdNotify" hidden novalidate>.*?</form>#su', fn () => '', $html, 1);
        }
        if ($out) {
            $html = preg_replace_callback('#<button type="button" class="pd-add" id="pdAdd">.*?</button>#su', fn () => '<button type="button" class="pd-add" id="pdAdd" disabled>غير متوفر</button>', $html, 1);
            $html = str_replace(['<button type="button" class="pd-now" id="pdNow">', '<button type="button" id="pdMinus"', '<button type="button" id="pdPlus"'],
                ['<button type="button" class="pd-now" id="pdNow" disabled>', '<button type="button" id="pdMinus" disabled', '<button type="button" id="pdPlus" disabled'], $html);
        } elseif ($pre) {
            $html = preg_replace_callback('#<button type="button" class="pd-add" id="pdAdd">.*?</button>#su', fn () => '<button type="button" class="pd-add" id="pdAdd">احجز الآن</button>', $html, 1);
            $html = preg_replace_callback('#<button type="button" class="pd-now" id="pdNow">.*?</button>#su', fn () => '<button type="button" class="pd-now" id="pdNow">احجز واطلب الآن</button>', $html, 1);
        }

        return response($this->inject($html, $head, '<script>window.__PRODUCT__='.$json($d).';</script>'))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** GET /api/products/{id}/blocks — صفوف أسفل صفحة المنتج (من لوحة التحكم ← واجهة المتجر ← صفحة المنتج) */
    public function blocks(int $id): JsonResponse
    {
        DB::table('products')->where('id', $id)->where('is_visible', true)->exists() || abort(404, 'المنتج غير موجود.');

        return response()->json(['blocks' => \App\Services\ProductBlocks::forProduct($id)]);
    }

    /** GET /api/recommend?exclude=1,2&limit=6 — «قد يعجبك أيضاً» في السلة: الأكثر مبيعاً بدون منتجات السلة */
    public function recommend(\Illuminate\Http\Request $request): JsonResponse
    {
        $exclude = array_slice(array_filter(array_map('intval', explode(',', \App\Support\Input::str($request->query('exclude', ''))))), 0, 200);
        $limit = max(1, min(24, $request->integer('limit', 6)));

        return response()->json(['products' => \App\Services\ProductBlocks::cards(\App\Services\ProductBlocks::bestSellers($limit, $exclude))]);
    }

    /** GET /sitemap.xml — خريطة الموقع لمحركات البحث */
    public function sitemap(): Response
    {
        $xml = Cache::remember('sitemap.xml', 3600, function () {
            $u = fn ($loc, $mod = null, $img = []) => '<url><loc>'.e($loc).'</loc>'.($mod ? '<lastmod>'.date('Y-m-d', strtotime($mod)).'</lastmod>' : '')
                .implode('', array_map(fn ($i) => '<image:image><image:loc>'.e($i).'</image:loc></image:image>', $img)).'</url>';
            $out = [$u(url('/')), $u(url('/deals')), $u(url('/brands'))];
            foreach (DB::table('categories')->where('is_active', true)->orderBy('sort_order')->get(['slug', 'updated_at']) as $c) {
                $out[] = $u(url('/c/'.rawurlencode($c->slug)), $c->updated_at);
            }
            if (\App\Support\Has::table('pages')) {
                foreach (DB::table('pages')->where('is_active', true)->get(['slug', 'updated_at']) as $pg) {
                    $out[] = $u(url('/page/'.rawurlencode($pg->slug)), $pg->updated_at);
                }
            }
            foreach (DB::table('brands')->where('is_active', true)->whereNotNull('slug')->orderBy('sort_order')->get(['slug', 'updated_at']) as $b) {
                $out[] = $u(url('/b/'.rawurlencode($b->slug)), $b->updated_at);
            }
            $images = DB::table('product_images')->orderBy('sort_order')->get(['product_id', 'url'])->groupBy('product_id');
            foreach (DB::table('products')->where('is_visible', true)->orderByDesc('updated_at')->get(['id', 'slug', 'updated_at']) as $p) {
                $out[] = $u(url('/p/'.rawurlencode($p->slug)), $p->updated_at, ($images[$p->id] ?? collect())->take(5)->map(fn ($i) => url('/'.$i->url))->all());
            }

            return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'
                .implode('', $out).'</urlset>';
        });

        return response($xml)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** GET /feeds/google.xml — ملف المنتجات لـ Google Merchant Center */
    public function googleFeed(): Response
    {
        abort_unless(! empty(\App\Services\Merchant::settings()['feed_enabled']), 404);

        return response(\App\Services\Merchant::feed())->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('X-Robots-Tag', 'noindex');
    }

    /** GET /robots.txt */
    public function robots(): Response
    {
        // /api/ مسموح: قوقل يحتاجه ليعرض منتجات الأقسام والبحث اللي تنرسم بالجافاسكربت
        return response("User-agent: *\nDisallow: /dashboard\nDisallow: /checkout\nDisallow: /account\nDisallow: /install.php\n\nSitemap: ".url('/sitemap.xml')."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function storeName(): string
    {
        return $this->settings->get('store')['name_ar'] ?? 'متجري';
    }

    /** يحذف <title> الأصلي ويضيف وسوم SEO أول <head>، وبيانات المنتج قبل سكربتات الصفحة */
    private function inject(string $html, string $head, string $data): string
    {
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = str_contains($html, '<meta charset="UTF-8">')
            ? preg_replace_callback('#<meta charset="UTF-8">#', fn () => "<meta charset=\"UTF-8\">\n".$head, $html, 1)
            : preg_replace_callback('#<head>#', fn () => "<head>\n".$head, $html, 1);

        return preg_replace_callback('#<script src="js/#', fn () => $data."\n<script src=\"js/", $html, 1);
    }
}
