<?php

namespace App\Http\Controllers;

use App\Services\Seo;
use App\Services\Settings;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * الصفحة الرئيسية وصفحات المتجر العامة مع وسوم SEO من الخادم:
 * الرئيسية (عنوان ووصف المتجر + بيانات Organization و WebSite مع مربع البحث في جوجل)،
 * العلامات التجارية، وصفحات خاصة لا تُفهرس (السلة، إتمام الطلب، حسابي، الطلب، نتائج البحث)
 */
class StoreHomeController extends Controller
{
    /** صفحات لا تظهر في جوجل */
    private const PRIVATE = [
        'account' => 'حسابي', 'cart' => 'سلة المشتريات', 'checkout' => 'إتمام الطلب',
        'order' => 'تفاصيل الطلب', 'search' => 'نتائج البحث', 'track' => 'تتبع طلبك',
    ];

    public function __construct(private Settings $settings) {}

    /** GET / */
    public function home(): Response
    {
        $seo = Seo::settings();
        $name = Seo::storeName();
        $store = Seo::get('store');
        $title = trim((string) $seo['home_title']) ?: $name.' | تسوّق أونلاين في الكويت';
        $desc = Seo::siteDescription();
        $url = rtrim(url('/'), '/').'/';
        $logo = Seo::abs($store['logo'] ?? null);
        $social = array_values(array_filter(array_map(fn ($k, $base) => ($v = trim((string) ($store[$k] ?? ''))) === '' ? null : (preg_match('#^https?://#', $v) ? $v : $base.ltrim($v, '@/')), ['instagram', 'snapchat', 'tiktok', 'x', 'youtube', 'facebook'],
            ['https://instagram.com/', 'https://snapchat.com/add/', 'https://tiktok.com/@', 'https://x.com/', 'https://youtube.com/@', 'https://facebook.com/'])));
        $org = array_filter([
            '@context' => 'https://schema.org', '@type' => 'OnlineStore', '@id' => $url.'#store',
            'name' => $name, 'alternateName' => $store['name_en'] ?? null, 'url' => $url, 'logo' => $logo, 'image' => $logo,
            'description' => $desc, 'email' => $store['email'] ?: null, 'telephone' => $store['phone'] ?: null,
            'sameAs' => $social ?: null, 'currenciesAccepted' => 'KWD', 'paymentAccepted' => 'Cash',
            'address' => ['@type' => 'PostalAddress', 'addressCountry' => 'KW'],
            'contactPoint' => $store['phone'] ? ['@type' => 'ContactPoint', 'telephone' => $store['phone'], 'contactType' => 'customer service', 'areaServed' => 'KW', 'availableLanguage' => ['Arabic', 'English']] : null,
        ]);
        $site = [
            '@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => $url.'#website', 'name' => $name, 'url' => $url, 'inLanguage' => 'ar',
            'publisher' => ['@id' => $url.'#store'],
            // مربع البحث في نتائج جوجل
            'potentialAction' => ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => url('/search').'?q={search_term_string}'], 'query-input' => 'required name=search_term_string'],
        ];
        // سلايدر الصفحة الرئيسية: يُرسم من الخادم وأول صورة تبدأ التحميل مع الصفحة
        $slider = app(\App\Services\HomeSlider::class);
        $slides = $slider->slides();
        $head = Seo::head($title, $desc, $url, true, array_filter([
            '<script type="application/ld+json">'.Seo::json($org).'</script>',
            '<script type="application/ld+json">'.Seo::json($site).'</script>',
        ]));
        // بيانات /api/home مرة واحدة للطلب: الأجزاء من الخادم + نسخة داخل الصفحة لـ home.js (بدون طلب ثانٍ)
        $api = self::apiData();
        $tpl = $this->homeBlocks(Seo::template('index'), $api['sections'] ?? null, $api['product_week']['at'] ?? null);
        $tpl = $this->inlineHome($tpl, $api);
        // إيقاف مربعات التحميل (واجهة المتجر ← إعدادات أخرى): home.js يعرض المنتجات مباشرة
        if (! (app(Settings::class)->get('appearance')['home_loading'] ?? true)) {
            $tpl = str_replace('id="productRows"', 'id="productRows" data-quick', $tpl);
        }
        // «منتج الأسبوع» تحت السلايدر (نفس اختيار لوحة التحكم ← التطبيق)
        $week = $api['product_week'] ? \App\Services\ProductWeek::html($api['product_week']) : '';
        // مكانه من «واجهة المتجر»: بعد ما قبله من أجزاء الخادم (home.js يضعه في مكانه النهائي بين الأقسام)
        [$week, $tpl] = $week === '' ? ['', $tpl] : $this->placeWeek($tpl, $week, $api);
        // ستوري المنتجات أول الصفحة فوق السلايدر (لوحة التحكم ← التطبيق: تحكم وإحصاءات، مفتاح «إظهار الستوري في المتجر»)
        $stories = \App\Services\AppStories::html();
        if ($slides || $week || $stories) {
            $tpl = str_replace('<main class="home">', '<main class="home">'."\n  ".$stories.($slides ? $slider->html($slides) : '').$week, $tpl);
        }
        if ($slides) {
            // بعد وسم viewport حتى يختار الجوال صورته هو (قبله يُحسب عرض الصفحة 980px فيحمّل صورة التابلت)
            $tpl = preg_replace('#(<meta name="viewport"[^>]*>)#', '$1'."\n".str_replace(['\\', '$'], ['\\\\', '\\$'], $slider->preloads($slides)), $tpl, 1);
        }

        return $this->html(Seo::inject($tpl, $head));
    }

    /**
     * أجزاء الرئيسية من الخادم حسب «واجهة المتجر»: الجزء الموقّف لا يظهر أبداً (كان هيكل التحميل الرمادي يظهر لحظة ثم يختفي بعد js/home.js).
     * البنر الرئيسي يُرسم بمحتواه مباشرة، وبطاقات الأقسام/العلامات/صفوف المنتجات تُحذف إذا لا يوجد لها قسم مفعّل.
     */
    private function homeBlocks(string $tpl, ?array $sections, ?int $weekAt = null): string
    {
        if (! is_array($sections)) {
            return $tpl;   // قبل تحديث قاعدة البيانات: التصميم كما هو
        }
        $types = array_column($sections, 'type');
        $h = $this->settings->get('hero');
        $heroOn = self::heroOn($types, $h);
        $replace = function (string $re, string $with) use (&$tpl) {
            $tpl = preg_replace_callback($re, fn () => $with, $tpl, 1);
        };
        if (! $heroOn) {
            $replace('#\s*<!-- البنر الرئيسي -->\s*<section class="hero hero-loading".*?</section>#su', '');
        } else {
            $img = trim((string) ($h['image'] ?? ''));
            $img = $img === '' || preg_match('#^(https?:)?/#', $img) ? $img : '/'.$img;   // المتغيّر يُقرأ داخل css/style.css: الرابط بدون / يصير /css/uploads/… (404)
            $btn = trim((string) ($h['button_text'] ?? ''));
            $link = trim((string) ($h['button_link'] ?? ''));
            $btnHtml = $btn === '' ? '' : ($link !== ''
                ? '<a class="hero-btn" href="'.e($link).'">'.e($btn).'</a>'
                : '<button type="button" class="hero-btn" data-open-drawer>'.e($btn).'</button>');
            $text = trim((string) ($h['text'] ?? ''));
            $replace('#<section class="hero hero-loading".*?</section>#su',
                '<section class="hero'.($img !== '' ? ' has-img' : '').'" aria-labelledby="heroTitle"'.($img !== '' ? ' style="--hero-img: url(&quot;'.e(str_replace(['"', '\\'], '', $img)).'&quot;)"' : '').'>'
                .'<div class="hero-in"><h1 id="heroTitle">'.nl2br(e(trim((string) ($h['title'] ?? ''))), false).'</h1>'.($text !== '' ? '<p>'.e($text).'</p>' : '').$btnHtml.'</div></section>');
        }
        $ci = array_search('categories', $types, true);
        if ($ci === false) {
            $replace('#\s*<!-- بطاقات الأقسام تحت البنر -->\s*<div class="acr-wrap">.*?</section>\s*</div>#su', '');
        } elseif (! $heroOn || ($types[$ci - 1] ?? null) !== 'hero' || $weekAt === $ci) {
            // بدون بنر فوقها: البطاقات لا تصعد فوق ما قبلها (كانت تغطي «منتج الأسبوع» لحظة التحميل) — نفس acr-solo في home.js
            $tpl = preg_replace('#<div class="acr-wrap">#u', '<div class="acr-wrap acr-solo">', $tpl, 1);
        }
        if ($ci !== false && \App\Http\Controllers\Admin\HomeSectionController::isStrip($sections[$ci]['style'] ?? '')) {
            // شريط الأقسام: مربعات التحميل بنفس مقاس الشريط وأسمائه (مخفية) حتى لا تتحرك الصفحة لما يرسمه home.js
            $s = $sections[$ci];
            $names = array_column(array_merge(...array_column($s['cards'] ?? [], 'items')), 'name');
            $lay = $s['style'] === 'strip-box' ? \App\Http\Controllers\Admin\HomeSectionController::boxLay(count($names), $s['rows'], $s['view'] === 'grid') : null;
            $replace('#<section class="acr" (aria-label="[^"]*")>.*?</section>#su', '<section class="acr cst cst-'.e($s['style']).($s['view'] === 'grid' ? ' cst-grid' : '').($s['box'] !== 'classic' ? ' cst-bx-'.($s['box'] === 'wide' ? 'round cst-bx-wide' : $s['box']) : '').'" aria-hidden="true">'
                .($lay && ($s['head'] !== '' || $s['view'] === 'grid') ? '<div class="cst-h">' : '')
                .($s['head'] !== '' ? '<h2><span class="skel-box">'.e($s['head']).'</span></h2>' : '')
                .($lay && ($s['head'] !== '' || $s['view'] === 'grid') ? '<span class="cst-all"><span class="skel-box">عرض الكل</span></span></div>' : '')
                .'<div class="cst-r"'.($lay ? ' style="'.$lay['style'].'"' : '').'>'.implode('', array_map(fn ($n, $i) => '<span class="cst-i'.($lay ? $lay['hide']($i) : '').'"><span class="cst-im skel-box"></span><b><span class="skel-box">'.e($n).'</span></b></span>', $names, array_keys($names))).'</div>'
                .($lay && $lay['dots'] !== '' ? '<div class="cst-d'.$lay['dots'].'"></div>' : '').'</section>');
        }
        if (! in_array('brands', $types, true)) {
            $replace('#\s*<!-- تسوق حسب العلامة التجارية -->\s*<div class="rows-wrap">.*?</section>\s*</div>#su', '');
        } elseif (($bs = \App\Http\Controllers\Admin\BrandController::homeStyle()) !== 'classic') {
            // شكل قسم العلامات من الخادم (main.js يرسم البطاقات حسب الكلاس)
            $tpl = str_replace('<section class="prow brands"', '<section class="prow brands brs brs-'.$bs.'"', $tpl);
        }
        // قسم عرضه Full (واجهة المتجر): يصل بعرضه من أول لحظة، ونفس الكلاس يضعه home.js
        $full = fn (array $of) => (collect($sections)->first(fn ($s) => in_array($s['type'], $of, true))['width'] ?? null) === 'full';
        if ($full(['categories'])) {
            $tpl = preg_replace('#<div class="acr-wrap#u', '$0 w-full', $tpl, 1);
        }
        if ($full(['brands'])) {
            $tpl = str_replace('<section class="prow brands', '<section class="prow w-full brands', $tpl);
        }
        if ($full(['products', 'deals', 'bundle', 'tabs'])) {
            $tpl = str_replace('id="productRows"', 'id="productRows" data-full', $tpl);
        }
        if (! array_intersect(['products', 'deals', 'bundle', 'tabs'], $types)) {
            $tpl = str_replace('<div class="rows-wrap" id="productRows"></div>', '<div class="rows-wrap" id="productRows" data-empty></div>', $tpl);
        }
        // عنوان رئيسي واحد للصفحة (لقوقل): بدون البنر لا يوجد h1 ← اسم المتجر مخفي عن العين ويقرؤه قوقل وقارئ الشاشة
        if (! str_contains($tpl, '<h1')) {
            $tpl = preg_replace_callback('#<main class="home">#u', fn () => '<main class="home"><h1 class="home-h1">'.e(Seo::storeName()).'</h1>', $tpl, 1);
        }

        return $tpl;
    }

    /** GET /api/home — نفس الرد لتطبيق الجوال و home.js (الأقسام بالترتيب ومنتجاتها + البنر + السلايدر + منتج الأسبوع) */
    public static function apiData(): array
    {
        $home = \App\Http\Controllers\Admin\HomeSectionController::publicData();
        $week = \App\Services\ProductWeek::publicData();

        return ['sections' => $home['sections'], 'hero' => app(Settings::class)->get('hero'), 'slider' => app(\App\Services\HomeSlider::class)->publicData(),
            // at = كم قسماً قبله في sections (0 = أول الصفحة تحت السلايدر)
            'product_week' => $week ? $week + ['at' => (int) ($home['week_at'] ?? 0)] : null];
    }

    /**
     * «منتج الأسبوع» داخل صفحة الخادم: [ما يبقى أول الصفحة، القالب].
     * أول الصفحة إذا لا يوجد قسم ظاهر قبله، وإلا بعد البنر أو بطاقات الأقسام، وإلا آخر الصفحة (تحت الشاشة الأولى فلا تقفز).
     */
    private function placeWeek(string $tpl, string $week, array $api): array
    {
        $before = array_column(array_slice($api['sections'] ?? [], 0, $api['product_week']['at']), 'type');
        if (! self::heroOn($before, $api['hero'] ?? null)) {
            $before = array_values(array_diff($before, ['hero']));
        }
        if (! $before) {
            return [$week, $tpl];
        }
        $week = str_replace('<section class="pw', '<section class="pw pw-mid', $week);
        $re = match (true) {
            (bool) array_diff($before, ['hero', 'categories']) => '#</main>#',
            in_array('categories', $before, true) => '#<div class="acr-wrap.*?</section>\s*</div>#su',
            default => '#<section class="hero[ "].*?</section>#su',
        };

        return ['', preg_replace_callback($re, fn ($m) => $m[0] === '</main>' ? $week."\n</main>" : $m[0]."\n  ".$week, $tpl, 1)];
    }

    /** البنر يظهر: قسمه مفعّل + غير موقّف + فيه عنوان أو نص */
    private static function heroOn(array $types, $h): bool
    {
        return in_array('hero', $types, true) && is_array($h) && ($h['enabled'] ?? true) !== false && (trim((string) ($h['title'] ?? '')) !== '' || trim((string) ($h['text'] ?? '')) !== '');
    }

    /**
     * window.__HOME__ = نفس رد /api/home داخل الصفحة قبل سكربتات آخر الصفحة (home.js يستخدمه بدل طلب ثانٍ).
     * البنر الموقّف يُرسل {enabled: false} فقط (نصوصه لا تظهر في الصفحة؛ home.js يتعامل معه بنفس الطريقة).
     */
    private function inlineHome(string $tpl, array $api): string
    {
        if (is_array($api['sections'] ?? null) && ! self::heroOn(array_column($api['sections'], 'type'), $api['hero'] ?? null)) {
            $api['hero'] = ['enabled' => false];
        }
        $json = json_encode($api, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return $tpl;   // home.js يجلب /api/home كالسابق
        }
        $tag = '<script>window.__HOME__='.$json.';</script>';
        $out = preg_replace_callback('#<script src="[^"]*js/api\.js[^"]*"></script>#', fn ($m) => $tag."\n".$m[0], $tpl, 1, $n);
        if (! $n) {
            $out = preg_replace_callback('#</body>#', fn ($m) => $tag."\n".$m[0], $tpl, 1);
        }

        return $out ?? $tpl;
    }

    /** GET /brands */
    public function brands(): Response
    {
        $name = Seo::storeName();
        $brands = DB::table('brands')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['slug', 'name', 'name_ar']);
        $list = $brands->pluck('name')->take(8)->implode('، ');
        $desc = "تسوّق من أشهر العلامات التجارية الأصلية في {$name}".($list ? ": {$list}" : '').'. توصيل سريع والدفع عند الاستلام.';
        $url = url('/brands');
        $head = Seo::head("العلامات التجارية | {$name}", Str::limit($desc, 160, '…'), $url, true, [
            '<script type="application/ld+json">'.Seo::json(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'العلامات التجارية', 'item' => $url],
            ]]).'</script>',
            $brands->count() ? '<script type="application/ld+json">'.Seo::json(['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'العلامات التجارية',
                'itemListElement' => $brands->filter(fn ($b) => $b->slug)->values()->map(fn ($b, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $b->name, 'url' => url('/b/'.rawurlencode($b->slug))])->all()]).'</script>' : null,
        ]);

        return $this->html(Seo::inject(Seo::template('brands'), $head));
    }

    /** GET /account /cart /checkout /order /search */
    public function private(string $page): Response
    {
        $title = self::PRIVATE[$page].' | '.Seo::storeName();
        $q = $page === 'search' ? trim((string) request('q')) : '';
        if ($q !== '') {
            $title = mb_substr($q, 0, 60).' | نتائج البحث | '.Seo::storeName();
        }

        $tpl = Seo::template($page);
        // خانة كود الخصم المتوقفة لا تظهر أبداً (ولا لحظة قبل تحميل الجافاسكربت)
        if ($page === 'cart' && ! \App\Services\Coupons::codesEnabled()) {
            $tpl = str_replace('<form class="coupon" id="couponForm" novalidate>', '<form class="coupon" id="couponForm" novalidate hidden>', $tpl);
        }

        // تنبيه خارج أوقات عمل التوصيل أعلى السلة والدفع (الإعدادات ← الشحن)
        if (in_array($page, ['cart', 'checkout'], true) && ($banner = app(\App\Services\DeliveryHours::class)->banner($page)) !== '') {
            $tpl = preg_replace('~(<nav class="crumbs"[^>]*>.*?</nav>)~s', '$1'."\n    ".str_replace(['\\', '$'], ['\\\\', '\\$'], $banner), $tpl, 1);
        }

        return $this->html(Seo::inject($tpl, Seo::head($title, null, null, false)))->header('Cache-Control', 'no-cache');
    }

    private function html(string $html): Response
    {
        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
