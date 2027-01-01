<?php

namespace App\Http\Controllers;

use App\Services\BrandCard;
use App\Services\ProductOptions;
use App\Services\ProductTrust;
use App\Services\Settings;
use App\Services\Site;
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
        $vs = DB::table('product_variants')->where('product_id', $p->id)->orderBy('id')->get();
        $brand = $p->brand_id ? DB::table('brands')->find($p->brand_id) : null;
        $images = DB::table('product_images')->where('product_id', $p->id)->orderBy('sort_order')->orderBy('id')->get(['url', 'alt_ar', ...(ProductOptions::enabled() ? ['option_value'] : [])]);
        $pics = $images->values()->map(fn ($i, $k) => ['url' => $i->url, 'thumb' => \App\Services\Catalog::thumb($i->url), 'alt' => \App\Services\Catalog::alt($i->alt_ar, $p->name_ar, $k + 1)]
            + (($i->option_value ?? null) !== null ? ['v' => $i->option_value] : []))->all();
        $opt = ProductOptions::forStore($p, $vs, $pics);   // خيارات المنتج، أو null لمنتج عادي
        $v = $opt ? $vs->firstWhere('id', $opt['selected']) : $vs->first();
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
            'images' => $pics,
            'categories' => $trail,
            'rating' => \App\Services\Reviews::enabled() ? ['average' => (float) ($p->rating_avg ?? 0), 'count' => (int) ($p->rating_count ?? 0)] : null,
            'updated_at' => $p->updated_at,
        ] + ($opt ? ['options' => $opt] : []);
    }

    /** بطاقة العلامة في صفحة المنتج بالتطبيق والمتجر: عدد منتجات العلامة ولونها، ومنتجات منها للشكلين 1 و4 (الشكل 0 لا يحتاج شيئاً) */
    private function brandCard(int $productId, int $style): array
    {
        if (! $style) {
            return [];
        }
        $brand = DB::table('brands')->where('is_active', true)
            ->where('id', DB::table('products')->where('id', $productId)->value('brand_id'))->first(['id', 'color']);
        if (! $brand) {
            return [];   // علامة مخفية: صفحتها لا تفتح
        }

        return [
            'color' => $brand->color,
            'count' => DB::table('products')->where('brand_id', $brand->id)->where('is_visible', true)->count(),
            'products' => match ($style) {
                1 => \App\Services\ProductBlocks::cards(\App\Services\ProductBlocks::sameBrand($productId, 3)),
                4 => \App\Services\ProductBlocks::cards(\App\Services\ProductBlocks::sameBrand($productId, 10)),
                default => [],
            },
        ];
    }

    /** GET /api/products/{slug} */
    public function json(string $slug): JsonResponse
    {
        $d = self::data($slug);
        if ($d && $d['brand']) {
            $d['brand'] += $this->brandCard($d['id'], (int) ($this->settings->appControl()['brand_style'] ?? 0));
        }

        return $d ? response()->json(['product' => $d]) : response()->json(['error' => ['message' => 'المنتج غير موجود.']], 404);
    }

    /** GET /p/{slug} */
    public function page(string $slug): Response
    {
        $html = (string) file_get_contents(resource_path('pages/product.html'));
        $d = self::data($slug);
        if (! $d) {
            $head = '<base href="/"><meta name="robots" content="noindex"><title>المنتج غير موجود | '.e($this->storeName()).'</title>';

            return response($this->inject(self::noSuper($html), $head, '<script>window.__PRODUCT__=null;</script>'), 404)->header('Content-Type', 'text/html; charset=UTF-8');
        }

        // بطاقة العلامة تحت اسم المنتج (شكل المتجر، مستقل عن التطبيق). صور منتجاتها في البيانات وليست في الصفحة: product-page.js يضعها بعد حركة العميل
        $card = $d['brand'] ? BrandCard::html($this->settings->storeBrandStyle(), $d['brand'] + $this->brandCard($d['id'], $this->settings->storeBrandStyle())) : null;
        if ($card && $card['pics']) {
            $d['brand']['pics'] = $card['pics'];
        }

        // صور الخيار المعروض أولاً (نفس gal() في product-page.js)، وكل الصور تبقى في بيانات الصفحة
        $all = $d['images'];
        if ($opt = $d['options'] ?? null) {
            // ?v= من دوائر الألوان على البطاقة: الصفحة تفتح على نفس اللون (الرابط الأساسي canonical بدونها)
            if ($v = collect($opt['variants'])->firstWhere('id', (int) \App\Support\Input::str(request()->query('v', '')))) {
                $d['options']['selected'] = $opt['selected'] = $v['id'];
                $d = array_intersect_key($v, ['price' => 1, 'old' => 1, 'stock' => 1, 'sku' => 1]) + $d;
            }
            $d['images'] = ProductOptions::gallery($all, collect($opt['variants'])->firstWhere('id', $opt['selected'])['key']);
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
            // الصورة المفضلة لنتيجة جوجل: حتى لا يختار صورة منتج من «الأكثر مبيعاً» أو «يشترون أيضاً»
            $images ? '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => $d['name'],
                'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $images[0], 'contentUrl' => $images[0]]]).'</script>' : null,
            // «المنتج الخارق»: الأسئلة الشائعة تظهر في جوجل
            ($faq = \App\Services\SuperProduct::faq($d['super'])) ? '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'FAQPage',
                'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]], $faq)]).'</script>' : null,
        ]));

        // صورة المنتج الرئيسية موجودة في HTML من الخادم (لا تنتظر الجافاسكربت) — جوجل يعتمدها صورةً للنتيجة
        if ($images) {
            $html = str_replace('<img id="pdImg" alt="">', '<img id="pdImg" src="'.e($images[0]).'" alt="'.e($d['name']).'" fetchpriority="high">', $html);
        }
        // علامتا «جديد» و«الأكثر مبيعاً» أعلى يمين صورة المنتج (بجانب pdMain وليس داخله: محتواه يتبدل مع تقليب الصور)
        if ($new = \App\Services\Catalog::marks((int) $d['id'], ' nw-p')) {
            $html = str_replace('<span class="pd-count" id="pdCount"></span>', $new.'<span class="pd-count" id="pdCount"></span>', $html);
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

        if ($opt) {
            $html = str_replace('<div class="pd-versions pvo" id="pdVersionsBox" hidden></div>', '<div class="pd-versions pvo" id="pdVersionsBox">'.ProductOptions::html($opt, $all, (bool) $d['preorder']).'</div>', $html);
        }
        // المحتوى مرسوم من الخادم بنفس ما يكتبه product-page.js (أول رسم = الشكل النهائي، بدون قفز «أضف للسلة»)
        $html = $this->prerender($html, $d, $card);
        $d['images'] = $all;
        if (! $d['super']) {
            $html = self::noSuper($html);
        }

        // الأسئلة: العدد واسم المتجر وشعاره لرد المتجر (js/product-questions.js)
        if (ProductQuestionController::enabled()) {
            $st = $this->settings->get('store');
            $d['questions'] = [
                'count' => DB::table('product_questions')->where('product_id', $d['id'])->where('status', 'published')->whereNotNull('answer')->count(),
                'name' => $this->storeName(), 'logo' => ($st['logo_small'] ?? '') ?: (($st['logo'] ?? '') ?: null),
            ];
        }

        return response($this->inject($html, $head, '<script>window.__PRODUCT__='.$json($d).';</script>'))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** ملفات «المنتج الخارق» فقط للمنتج اللي فيه محتوى خارق (super-product.css يوقف رسم الصفحة) */
    private static function noSuper(string $html): string
    {
        $html = preg_replace_callback('#\s*<link rel="stylesheet" href="css/super-product\.css(\?v=[^"]*)?">#', fn () => '', $html, 1);

        return preg_replace_callback('#\s*<script src="js/super-product\.js(\?v=[^"]*)?"></script>#', fn () => '', $html, 1);
    }

    /** نفس esc() في product-page.js (& < > " فقط) */
    private static function esc($s): string
    {
        return strtr((string) $s, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;']);
    }

    /** encodeURIComponent في الجافاسكربت */
    private static function uri(string $s): string
    {
        return strtr(rawurlencode($s), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }

    private static function kwd($n): string
    {
        return number_format((float) $n, 3, '.', '').' د.ك';
    }

    /** أرقام عربية مثل toLocaleString('ar-KW') */
    private static function arNum(string $s): string
    {
        return strtr($s, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩', '.' => '٫', ',' => '٬']);
    }

    /** مدة الضمان (نفس wrLabel في product-page.js) */
    private static function wrLabel(int $m): string
    {
        if ($m % 12 === 0) {
            $y = intdiv($m, 12);

            return $y === 1 ? 'سنة كاملة' : ($y === 2 ? 'سنتين' : ($y <= 10 ? "$y سنوات" : "$y سنة"));
        }

        return $m === 1 ? 'شهر واحد' : ($m === 2 ? 'شهرين' : ($m <= 10 ? "$m أشهر" : "$m شهر"));
    }

    /** أيقونات «عصري» (نفس P و svg() في product-modern.js) */
    private static function msvg(string $k, string $cls = ''): string
    {
        $p = [
            'head' => '<path d="M3 11h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5Zm0 0a9 9 0 1 1 18 0m0 0v5a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3Z"/><path d="M21 16v2a4 4 0 0 1-4 4h-5"/>',
            'truck' => '<path d="M-6.5 8.5h6M-5 12h4.5M-6.5 15.5h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" fill="none"/><path d="M20 8h-3V4H3c-1.1 0-2 .9-2 2v11h2c0 1.66 1.34 3 3 3s3-1.34 3-3h6c0 1.66 1.34 3 3 3s3-1.34 3-3h2v-5l-3-4zM6 18.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zm13.5-9l1.96 2.5H17V9.5h2.5zm-1.5 9c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z"/>',
            'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
            'file' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8M16 13H8M16 17H8"/>',
            'gear' => '<path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 0 0 .12-.61l-1.92-3.32a.488.488 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/>',
            'star' => '<path d="M12 1.8l3.1 6.4 7 1-5.1 4.9 1.2 7L12 17.8l-6.2 3.3 1.2-7L1.9 9.2l7-1z"/>',
            'chevR' => '<path d="M9 18l6-6-6-6"/>',
            'chevL' => '<path d="M15 18l-6-6 6-6"/>',
            'minus' => '<path d="M5 12h14"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
        ];

        return '<svg class="ppm-i'.($cls ? ' '.$cls : '').'" viewBox="'.($k === 'truck' ? '-7 0 31 24' : '0 0 24 24').'" aria-hidden="true">'.$p[$k].'</svg>';
    }

    /**
     * يرسم محتوى المنتج في HTML بنفس markup و نصوص product-page.js و product-reviews.js (وترتيب product-modern.js لشكل «عصري»)،
     * فالمتصفح يرسم الشكل النهائي من أول لحظة والجافاسكربت لا يغيّر شيئاً (يكتب فقط إذا اختلف).
     */
    private function prerender(string $html, array $d, ?array $card = null): string
    {
        $esc = fn ($s) => self::esc($s);
        $put = function (string $re, string $to) use (&$html) {
            $html = preg_replace_callback($re, fn () => $to, $html, 1);
        };
        $name = (string) $d['name'];

        // المسار
        $crumbs = implode('', array_map(fn ($c) => '<a href="/c/'.self::uri((string) $c['slug']).'">'.$esc($c['name']).'</a><span aria-hidden="true">‹</span>', $d['categories']));
        $put('#<nav class="crumbs" aria-label="مسار الصفحة" id="pdCrumbs">.*?</nav>#su',
            '<nav class="crumbs" aria-label="مسار الصفحة" id="pdCrumbs"><a href="/">الرئيسية</a><span aria-hidden="true">‹</span>'.$crumbs.'<b class="crumb-cur">'.$esc($name).'</b></nav>');

        // الاسم، العلامة التجارية، رمز المنتج
        $put('#<h1 class="pd-title" id="pdTitle"></h1>#u', '<h1 class="pd-title" id="pdTitle">'.$esc($name).'</h1>');
        $b = $d['brand'];
        $put('#<a class="pd-brand" id="pdBrand" href="\#"></a>#u', $b
            ? '<a class="pd-brand" id="pdBrand" href="'.$esc(! empty($b['slug']) ? '/b/'.self::uri((string) $b['slug']) : '/search?q='.self::uri((string) $b['name'])).'">'
                .(! empty($b['logo']) ? '<img src="'.$esc($b['logo']).'" alt="" loading="lazy">' : '').$esc($b['name']).'</a>'
            : '<a class="pd-brand" id="pdBrand" href="#" hidden></a>');
        if ($card) {
            $html = preg_replace_callback('#<h1 class="pd-title" id="pdTitle">.*?</h1>#su', fn ($m) => $m[0]."\n        ".$card['html'], $html, 1);
        }
        $sku = (string) ($d['sku'] ?? '') !== '' ? (string) $d['sku'] : '—';
        $put('#<span id="pdSku" dir="ltr"></span>#u', '<span id="pdSku" dir="ltr">'.$esc($sku).'</span>');
        if ($sku !== '—') {
            $html = preg_replace_callback('#(<button type="button" class="pd-sku-copy" id="pdSkuCopy"[^>]*?) hidden>#u', fn ($m) => $m[1].'>', $html, 1);
        }

        // التقييم بجانب الاسم (product-reviews.js headerRating)
        if ($d['rating']) {
            $avg = (float) $d['rating']['average'];
            $cnt = (int) $d['rating']['count'];
            $num = fn ($v) => self::arNum(number_format((float) $v, 1, '.', ''));
            $pct = fn ($v) => json_encode(max(0, min(5, $v)) / 5 * 100);
            $stars = fn ($v, $label) => '<span class="rv-stars-in" style="--p:'.preg_replace('/\.0$/', '', $pct($v)).'%"'.($label ? ' role="img" aria-label="'.$num($v).' من 5 نجوم"' : ' aria-hidden="true"').'></span>';
            $word = $cnt === 1 ? 'تقييم واحد' : ($cnt === 2 ? 'تقييمان' : ($cnt >= 3 && $cnt <= 10 ? "$cnt تقييمات" : self::arNum(number_format($cnt)).' تقييم'));
            $put('#<a class="pd-rate" id="pdRate" href="\#reviews" hidden></a>#u', '<a class="pd-rate" id="pdRate" href="#reviews">'.($cnt
                ? '<span class="rv-stars">'.$stars($avg, true).'</span><b>'.$num($avg).'</b><span class="pd-rate-n">('.$word.')</span>'
                : '<span class="rv-stars">'.$stars(0, false).'</span><span class="pd-rate-n">لا توجد تقييمات بعد</span>').'</a>');
        }

        // السعر والخصم
        $price = (float) $d['price'];
        $old = $d['old'];
        $off = $old ? (int) floor((1 - $price / $old) * 100 + 0.5) : 0;
        $put('#<b class="pd-price" id="pdPrice"></b>#u', '<b class="pd-price" id="pdPrice">'.self::kwd($price).'</b>');
        if ($off) {
            $put('#<s class="pd-old" id="pdOld" hidden></s>#u', '<s class="pd-old" id="pdOld">'.self::kwd($old).'</s>');
            $put('#<em class="pd-off" id="pdOff" hidden></em>#u', '<em class="pd-off" id="pdOff">خصم <bdi dir="ltr">'.$off.'%</bdi></em>');
        }

        // التوفر (drawStock في product-page.js، والحد من الإعدادات مثل main.js)
        $f = $this->settings->get('features');
        $stock = (int) $d['stock'];
        $pre = $stock === 0 && $d['preorder'];
        $low = $stock > 0 && $stock <= max(1, min(20, (int) ($f['low_stock_max'] ?? 5))) && (bool) ($f['low_stock'] ?? true);
        $st = '● '.($stock === 0 ? ($pre ? 'متاح للحجز المسبق'.(($d['preorder_note'] ?? '') !== '' && $d['preorder_note'] !== null ? ' — '.$d['preorder_note'] : '') : 'غير متوفر حالياً')
            : ($low ? ($stock === 1 ? 'آخر قطعة متبقية' : "متبقي $stock قطع فقط") : 'متوفر في المخزون'));
        $stc = $stock === 0 ? ($pre ? 'low' : 'out') : ($low ? 'low' : 'in');
        $put('#<p class="pd-stock" id="pdStock"></p>#u', '<p class="pd-stock '.$stc.'" id="pdStock" data-st="'.$esc($st).'" data-k="'.($pre ? 'pre' : $stc).'">'.self::stockHtml($st).'</p>');
        if (mb_strlen($sku) > 8) {   // رمز طويل: على الجوال تختصر شارة المخزون حتى يبقى الاثنان بسطر واحد
            $html = str_replace('<div class="pd-meta">', '<div class="pd-meta long">', $html);
        }

        // الضمان، الوصف القصير، المزايا
        if ($d['warranty_months']) {
            $put('#<p class="pd-warranty" id="pdWarranty" hidden></p>#u', '<p class="pd-warranty" id="pdWarranty"><span class="pd-w-ic"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5 4.5 5.3v5.9c0 4.8 3.2 8.9 7.5 10.3 4.3-1.4 7.5-5.5 7.5-10.3V5.3L12 2.5Z"/><path d="m8.6 12 2.4 2.4 4.4-4.6"/></svg></span>'
                ."\n      ".'<span class="pd-w-tx"><b>ضمان '.self::wrLabel((int) $d['warranty_months']).'</b><small>كفالة من المتجر تبدأ من يوم الشراء</small></span><span class="pd-w-ok">مضمون</span></p>');
        }
        $short = (string) ($d['short_description'] ?? '');
        $put('#<p class="pd-short" id="pdShort"></p>#u', '<p class="pd-short" id="pdShort"'.($short === '' ? ' hidden' : '').'>'.$esc($short).'</p>');
        $str = fn ($h) => is_bool($h) ? ($h ? 'true' : 'false') : (is_scalar($h) ? (string) $h : ($h === null ? 'null' : ''));
        $put('#<ul class="pd-features" id="pdHighlights"></ul>#u', '<ul class="pd-features" id="pdHighlights">'.implode('', array_map(fn ($h) => '<li>'.$esc($str($h)).'</li>', $d['highlights'])).'</ul>');
        if (! $d['specs']) {
            $put('#<button type="button" role="tab" aria-selected="false" data-tab="specs">#u', '<button type="button" role="tab" aria-selected="false" data-tab="specs" hidden>');
        }

        // الكمية (setQty(1) في product-page.js)
        $maxQty = $pre ? 5 : max(1, min($stock ?: 1, 10));
        $html = str_replace(['<button type="button" id="pdMinus" aria-label', '<button type="button" id="pdPlus" aria-label'],
            ['<button type="button" id="pdMinus" disabled aria-label', '<button type="button" id="pdPlus"'.($maxQty <= 1 ? ' disabled' : '').' aria-label'], $html);
        // «أعلمني عند التوفر» ظاهر من البداية إذا مفعّل (showNotify)
        if ($stock === 0 && ! $pre && ($f['back_in_stock'] ?? true)) {
            $html = str_replace('<form class="pd-notify" id="pdNotify" hidden novalidate>', '<form class="pd-notify" id="pdNotify" novalidate>', $html);
        }

        // الصور: المصغّرات (lazy: لا تزاحم ملف CSS قبل أول رسم)، العدّاد، الأسهم
        $noImg = 'data:image/svg+xml,'.self::uri('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="#f3f4f4"/><path d="M30 66l14-18 10 12 8-9 12 15z" fill="#d5d9d9"/><circle cx="62" cy="38" r="6" fill="#d5d9d9"/></svg>');
        $imgs = $d['images'] ? array_column($d['images'], 'url') : [$noImg];
        $tn = $d['images'] ? array_map(fn ($i) => $i['thumb'] ?: $i['url'], $d['images']) : $imgs;
        $single = count($imgs) < 2;
        if (! $d['images']) {
            $put('#<img id="pdImg" alt="">#u', '<img id="pdImg" src="'.$esc($noImg).'" alt="'.$esc($name).'">');
        } else {
            $alt = ($d['images'][0]['alt'] ?? '') ?: $name;
            $html = preg_replace_callback('#<img id="pdImg" src="([^"]*)" alt="[^"]*"#u', fn ($m) => '<img id="pdImg" src="'.$m[1].'" alt="'.$esc($alt).'"', $html, 1);
        }
        $thumbs = implode('', array_map(fn ($i) => '<button type="button" role="tab" class="pd-thumb'.($i ? '' : ' on').'" aria-selected="'.($i ? 'false' : 'true').'" aria-label="الصورة '.($i + 1).'" data-i="'.$i.'"><img src="'.$esc($tn[$i] ?: $imgs[$i]).'" alt="" loading="lazy"></button>', array_keys($imgs)));
        $put('#<div class="pd-thumbs" id="pdThumbs" role="tablist" aria-label="صور المنتج"></div>#u', '<div class="pd-thumbs" id="pdThumbs" role="tablist" aria-label="صور المنتج">'.$thumbs.'</div>');
        $put('#<span class="pd-count" id="pdCount"></span>#u', '<span class="pd-count" id="pdCount"'.($single ? ' hidden' : '').'>1 / '.count($imgs).'</span>');
        if ($single) {
            $html = str_replace(['id="pdPrev" aria-label', 'id="pdNext" aria-label'], ['id="pdPrev" hidden aria-label', 'id="pdNext" hidden aria-label'], $html);
        }

        // صف المزايا وبطاقة واتساب تحت أزرار الشراء، في كل التصاميم
        $trust = array_filter([
            ProductTrust::perks(in_array('cod', array_column($this->settings->paymentMethods(), 'code'), true)),
            ProductTrust::whatsapp($this->settings->whatsappNumber(), $name, url('/p/'.rawurlencode($d['slug']))),
        ]);
        $html = preg_replace_callback('#<p class="pd-msg" id="pdMsg"[^>]*>.*?</p>#su', fn ($m) => $m[0].implode('', array_map(fn ($t) => "\n        ".$t, $trust)), $html, 1);

        if (Site::productStyle() === 'modern') {
            $html = $this->modernLayout($html, $d, $single);
            // كلاس التصميم وسكربته هنا أيضاً (لا يعتمد ترتيب «عصري» على نجاح Seo::finish؛ الاثنان لا يتكرران)
            if (str_contains($html, 'ppm-hd')) {
                $html = \App\Services\Seo::modernScript(str_replace('<main class="cart-page product-page">', '<main class="cart-page product-page pp-modern">', $html));
            }
        }

        return $html;
    }

    /** نص شارة المخزون كما يكتبه stockHtml في product-page.js: ● (أيقونة بالـCSS) والنص، والتكملة <u> تختفي على الجوال مع الرمز الطويل */
    private static function stockHtml(string $st): string
    {
        return preg_replace(['#^● #u', '#( في المخزون| حالياً| فقط)$#u'], ['<i>● </i>', '<u>$1</u>'], self::esc($st));
    }

    /**
     * «عصري»: نفس ترتيب product-modern.js من الخادم (الاسم، المخزون + الرمز، السعر + الكمية، الزران، المزايا، العلامة/الضمان)
     * — product-modern.js يرى الترتيب جاهزاً فيضيف الأحداث فقط.
     */
    private function modernLayout(string $html, array $d, bool $single): string
    {
        $esc = fn ($s) => self::esc($s);
        // مربع الصورة بنسبة الصورة الأولى (ratio() في product-modern.js) حتى لا يتغير ارتفاعه بعد تحميلها
        $first = $d['images'][0]['url'] ?? '';
        if ($first !== '' && ! preg_match('#^(https?:)?//#i', $first) && is_file($file = public_path(ltrim($first, '/'))) && ($sz = @getimagesize($file)) && $sz[0] > 0 && $sz[1] > 0) {
            $r = $sz[0] / $sz[1];
            $ar = max(1, min(2.2, $r));
            $wide = $r >= 1.25 && abs($r - $ar) / $ar < 0.12;
            $html = str_replace('<div class="pd-main" id="pdMain">', '<div class="pd-main'.($wide ? ' ppm-wide' : '').'" id="pdMain" style="--ppm-ar:'.round($ar, 6).'">', $html);
        }
        // المصغّرات بين سهمين
        $html = preg_replace_callback('#<div class="pd-thumbs" id="pdThumbs".*?</div>#su', fn ($m) => '<div class="ppm-th'.($single ? ' ppm-one' : '').'">'
            .'<button type="button" class="ppm-arw" aria-label="الصورة السابقة">'.self::msvg('chevR').'</button>'.$m[0]
            .'<button type="button" class="ppm-arw" aria-label="الصورة التالية">'.self::msvg('chevL').'</button></div>', $html, 1);

        // السعر: الرقم و«د.ك» (priceFix) — نفس النص حتى لا يعيد product-page.js كتابته
        $html = preg_replace_callback('#<b class="pd-price" id="pdPrice">([\d.]+) (.*?)</b>#u', fn ($m) => '<b class="pd-price" id="pdPrice"><b>'.$m[1].'</b> <small>'.$m[2].'</small></b>', $html, 1);
        $html = str_replace(['<button type="button" id="pdMinus" disabled aria-label="تقليل الكمية">−</button>', '<button type="button" id="pdPlus" aria-label="زيادة الكمية">+</button>', '<button type="button" id="pdPlus" disabled aria-label="زيادة الكمية">+</button>'],
            ['<button type="button" id="pdMinus" disabled aria-label="تقليل الكمية">'.self::msvg('minus').'</button>', '<button type="button" id="pdPlus" aria-label="زيادة الكمية">'.self::msvg('plus').'</button>', '<button type="button" id="pdPlus" disabled aria-label="زيادة الكمية">'.self::msvg('plus').'</button>'], $html);

        if (! preg_match('#(<div class="pd-info">)(.*?)(</div>\s*</article>)#su', $html, $info)) {
            return $html;
        }
        $in = $info[2];
        $part = fn (string $re) => preg_match($re, $in, $m) ? $m[0] : '';
        $title = $part('#<h1 class="pd-title" id="pdTitle">.*?</h1>#su');
        $short = $part('#<p class="pd-short" id="pdShort"[^>]*>.*?</p>#su');
        $badge = $part('#<span class="pd-tag" id="pdBadge"[^>]*>.*?</span>#su');
        $brand = $part('#<a class="pd-brand" id="pdBrand"[^>]*>.*?</a>#su');
        $rate = $part('#<a class="pd-rate" id="pdRate"[^>]*>.*?</a>#su');
        $meta = $part('#<div class="pd-meta[^"]*">.*?</div>#su');
        $priceRow = $part('#<div class="pd-price-row">.*?</div>#su');
        $warranty = $part('#<p class="pd-warranty" id="pdWarranty"[^>]*>.*?</p>#su');
        $hl = $part('#<ul class="pd-features" id="pdHighlights">.*?</ul>#su');
        $ver = $part('#<div class="pd-versions pvo" id="pdVersionsBox"[^>]*>.*?</div><!--/pvo-->#su');
        $label = $part('#<span class="pd-label">الكمية</span>#u');
        $qty = $part('#<div class="pd-qty".*?</div>#su');
        $add = $part('#<button type="button" class="pd-add" id="pdAdd"[^>]*>.*?</button>#su');
        $now = $part('#<button type="button" class="pd-now" id="pdNow"[^>]*>.*?</button>#su');
        $notify = $part('#<form class="pd-notify" id="pdNotify".*?</form>#su');
        $msg = $part('#<p class="pd-msg" id="pdMsg"[^>]*>.*?</p>#su');
        $perks = $part('#<ul class="pd-pk" id="pdPerks">.*?</ul>#su');
        $wa = $part('#<a class="pd-wa" id="pdWa".*?</a>#su');
        if ($title === '' || $priceRow === '' || $qty === '' || $add === '' || $now === '' || $label === '' || $meta === '') {
            return $html;   // القالب تغيّر: product-modern.js يرتّب كالسابق
        }
        $feat = '<div class="ppm-feat"><div>'.self::msvg('head').'<span>دعم فني<br>ومساعدة</span></div><i></i>'
            .'<div>'.self::msvg('truck', 'ppm-truck').'<span>توصيل سريع<br>لكل الكويت</span></div><i></i>'
            .'<div>'.self::msvg('shield').'<span>دفع آمن<br>ومضمون</span></div></div>';
        $n = "\n        ";
        $card = $part('#<(a|div) class="bdc .*?<!--/bdc-->#su');
        $new = $n.'<div class="ppm-hd"><div class="ppm-ht">'.$title.$short.'</div></div>'.($card !== '' ? $n.$card : '')
            .$n.$ver
            .$n.$meta
            .$n.'<div class="ppm-buy">'.$priceRow.$qty.'</div>'
            .$n.'<div class="ppm-btns">'.$now.$add.'</div>'
            .$n.$badge.$n.$rate
            .$n.str_replace('<span class="pd-label">', '<span class="pd-label" hidden>', $label)
            .$n.'<div class="pd-buy-row"></div>'
            .($notify !== '' ? $n.$notify : '').$n.$msg
            .$n.$feat.($perks !== '' ? $n.$perks : '').($wa !== '' ? $n.$wa : '')
            .$n.'<div class="ppm-more">'.$brand.$warranty.$hl.'</div>'."\n      ";
        $html = str_replace($info[0], $info[1].$new.$info[3], $html);

        // التبويبات: أيقونات + «تقييمات العملاء» + المواصفات مفتوحة إذا لها تصميم/جدول
        $hasRev = (bool) $d['rating'] && str_contains($html, 'id="reviews"');
        $rv = '';
        if ($hasRev) {
            $s = $d['rating'];
            $rv = '<button type="button" role="tab" aria-selected="false" data-tab="reviews">'.self::msvg('star', 'ppm-fill ppm-st').'تقييمات العملاء'
                .($s['count'] ? ' <em>('.number_format((float) $s['average'], 1, '.', '').' '.self::msvg('star', 'ppm-fill ppm-st2').')</em>' : '').'</button>';
        }
        $specs = array_filter($d['specs'], fn ($s) => $s && (($s['k'] ?? '') || ($s['v'] ?? '')));
        $sp = $d['spec_design'] || $specs;
        $html = preg_replace_callback('#<section class="pd-card">(\s*)<div class="pd-tabs" role="tablist">(\s*)<button type="button" role="tab" class="on" aria-selected="true" data-tab="desc">(<svg.*?</svg>)الوصف</button>(\s*)<button type="button" role="tab" aria-selected="false" data-tab="specs"( hidden)?>(<svg.*?</svg>)المواصفات</button>#u',
            fn ($m) => '<section class="pd-card ppm-card">'.$m[1].'<div class="pd-tabs ppm-n'.($hasRev ? 3 : 2).'" role="tablist">'.$m[2]
                .'<button type="button" role="tab"'.($sp ? ' class="" aria-selected="false"' : ' class="on" aria-selected="true"').' data-tab="desc">'.$m[3].'الوصف</button>'.$m[4]
                .'<button type="button" role="tab"'.($sp ? ' class="on" aria-selected="true"' : ' aria-selected="false"').' data-tab="specs"'.($sp ? '' : $m[5]).'>'.$m[6].'المواصفات</button>'.$rv, $html, 1);
        if ($sp) {
            $html = str_replace(['<div class="pd-panel" data-panel="desc">', '<div class="pd-panel" data-panel="specs" hidden>'], ['<div class="pd-panel" data-panel="desc" hidden>', '<div class="pd-panel" data-panel="specs">'], $html);
        }

        return $html;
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

    /** أقصى عدد منتجات في طلب واحد لـ GET /api/products */
    public const MAX_IDS = 100;

    /** GET /api/products?ids=3,1,2 — منتجات مفضلة التطبيق: الظاهرة فقط وبنفس ترتيب الأرقام، بشكل منتجات صفحة القسم */
    public function byIds(\Illuminate\Http\Request $request): JsonResponse
    {
        $ids = array_filter(array_map('trim', explode(',', \App\Support\Input::str($request->query('ids', '')))), fn ($v) => preg_match('/^\d{1,18}$/D', $v));
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, self::MAX_IDS);
        $cards = \App\Services\ProductBlocks::cards($ids);
        $more = $cards ? DB::table('products as p')
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->whereIn('p.id', array_column($cards, 'id'))
            ->get(['p.id', 'p.brand_id', 'b.name as brand', 'b.name_ar as brand_ar', 'p.category_id', 'c.name_ar as category', 'p.created_at'])->keyBy('id') : [];

        return response()->json(['products' => array_map(fn ($p) => $p + [
            'brand_id' => $more[$p['id']]->brand_id ?? null, 'brand' => ($more[$p['id']]->brand_ar ?? null) ?: ($more[$p['id']]->brand ?? null),
            'category_id' => $more[$p['id']]->category_id ?? null, 'category' => $more[$p['id']]->category ?? null,
            'created' => $more[$p['id']]->created_at ?? null,
        ], $cards)]);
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
