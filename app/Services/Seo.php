<?php

namespace App\Services;

/**
 * SEO للمتجر (كل الصفحات عدا لوحة التحكم):
 * - وسوم مشتركة تُضاف لكل صفحة: أيقونة المتجر، تحقق جوجل وبينج، Google Analytics / Tag Manager،
 *   Open Graph و Twitter الافتراضية (اسم المتجر، صورة المشاركة)، وrobots
 * - وسوم كل صفحة (العنوان، الوصف، الرابط الأساسي canonical، البيانات المنظمة) يضيفها متحكم الصفحة
 */
class Seo
{
    /** إعداد من لوحة التحكم (أو القيم الافتراضية إذا لم تُجهّز قاعدة البيانات بعد) */
    public static function get(string $key): array
    {
        try {
            return app(Settings::class)->get($key);
        } catch (\Throwable) {
            return Settings::DEFAULTS[$key] ?? [];
        }
    }

    public static function settings(): array
    {
        return self::get('seo');
    }

    public static function storeName(): string
    {
        return (string) (self::get('store')['name_ar'] ?? '') ?: 'متجري';
    }

    /** وصف المتجر الافتراضي في جوجل */
    public static function siteDescription(): string
    {
        $d = trim((string) (self::settings()['home_description'] ?? ''));

        return $d !== '' ? $d : self::storeName().' — تسوّق أونلاين بأفضل الأسعار مع توصيل سريع والدفع عند الاستلام.';
    }

    /** رابط كامل لصورة (من مسار نسبي أو كامل) */
    public static function abs(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return preg_match('#^https?://#', $path) ? $path : url('/'.ltrim($path, '/'));
    }

    /** صورة المشاركة الافتراضية: من إعدادات SEO، وإلا شعار المتجر */
    public static function defaultImage(): ?string
    {
        return self::abs((self::settings()['og_image'] ?? '') ?: (self::get('store')['logo'] ?? null));
    }

    public static function json(mixed $x): string
    {
        return json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** يقرأ قالب صفحة من resources/pages */
    public static function template(string $name): string
    {
        return (string) file_get_contents(resource_path("pages/{$name}.html"));
    }

    /** يحذف <title> الأصلي ويضع وسوم الصفحة أول <head>، والبيانات قبل سكربتات الصفحة */
    public static function inject(string $html, string $head, string $data = ''): string
    {
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = preg_replace_callback('#<meta charset="UTF-8">#', fn () => "<meta charset=\"UTF-8\">\n".$head, $html, 1);

        return $data === '' ? $html : preg_replace_callback('#<script src="js/#', fn () => $data."\n<script src=\"js/", $html, 1);
    }

    /** وسوم صفحة عادية: عنوان، وصف، canonical، Open Graph، و robots */
    public static function head(string $title, ?string $desc = null, ?string $canonical = null, bool $index = true, array $extra = []): string
    {
        $desc ??= self::siteDescription();

        return implode("\n", array_filter(array_merge([
            '<base href="/">',
            '<title>'.e($title).'</title>',
            '<meta name="description" content="'.e($desc).'">',
            $index ? null : '<meta name="robots" content="noindex, follow">',
            $canonical ? '<link rel="canonical" href="'.e($canonical).'">' : null,
            '<meta property="og:title" content="'.e($title).'">',
            '<meta property="og:description" content="'.e($desc).'">',
            $canonical ? '<meta property="og:url" content="'.e($canonical).'">' : null,
        ], $extra)));
    }

    /** يضيف الوسوم المشتركة قبل </head> (ولا يكرر وسماً موجوداً في الصفحة) */
    /** الوضع الليلي: ملف الألوان الداكنة يُطبَّق فقط إذا كان جهاز العميل على الوضع الداكن (DarkCss) */
    public static function darkTags(string $html): array
    {
        if (! (self::get('appearance')['dark_mode'] ?? true)) {
            return [];
        }
        $out = [];
        foreach (['css/style.css' => 'css/dark.css', 'css/links.css' => 'css/links-dark.css'] as $src => $dark) {
            if (str_contains($html, $src) && is_file($f = public_path($dark))) {
                $out[] = '<link rel="stylesheet" href="/'.$dark.'?v='.filemtime($f).'" media="screen and (prefers-color-scheme: dark)">';
            }
        }

        return $out ? ['<meta name="color-scheme" content="light dark">', ...$out] : [];
    }

    /** إيقاف «السعر السابق» من لوحة التحكم (appearance.old_price=false): يُخفى المشطوب في البطاقات وصفحة المنتج والسلة والبحث وبوكس العروض */
    public static function oldPriceTag(string $html): ?string
    {
        if ((self::get('appearance')['old_price'] ?? true) || ! str_contains($html, 'css/style.css')) {
            return null;
        }

        return '<style id="noOldPrice">.pc-old,.pd-old,.ci-price s,.dl-prices s,.sr-side s,.pw-pr s{display:none!important}</style>';
    }

    /** لون خلفية الفوتر للشكل 7 (orange «قائمة بأسهم») من footer.color: النص والخطوط تتغير تلقائياً حسب اللون، والفاتح يصير داكناً في الوضع الليلي */
    public static function footerColorTag(string $html): ?string
    {
        if (Site::footerStyle() !== 'orange' || ! str_contains($html, '<footer class="site-footer')) {
            return null;
        }
        $hex = strtolower((string) (self::get('footer')['color'] ?? ''));
        if (! preg_match('/^#[0-9a-f]{6}$/', $hex)) {
            $hex = '#f2f3f5';
        }
        $vars = function (string $hex): string {
            [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [1, 3, 5]);
            $lin = fn ($c) => ($c /= 255) <= .03928 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4;
            $L = .2126 * $lin($r) + .7152 * $lin($g) + .0722 * $lin($b);
            $darkText = ($L + .05) / .05 >= 1.05 / ($L + .05);   // أوضح تباين: نص داكن أو أبيض
            $mix = fn (int $to, float $p) => sprintf('#%02x%02x%02x', ...array_map(fn ($c) => (int) round($c + ($to - $c) * $p), [$r, $g, $b]));

            return '--fo-bg:'.$hex.';--fo-bottom:'.($darkText ? $mix(0, .06) : $mix(255, .08)).';'
                .($darkText
                    ? '--fo-fg:#0f1111;--fo-link:#33373d;--fo-line:rgba(0,0,0,.12);--fo-card:'.($L > .85 ? 'rgba(0,0,0,.045)' : 'rgba(255,255,255,.55)')
                    : '--fo-fg:#ffffff;--fo-link:rgba(255,255,255,.86);--fo-line:rgba(255,255,255,.18);--fo-card:rgba(255,255,255,.09)');
        };
        $css = '.fs-orange{'.$vars($hex).'}';
        [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [1, 3, 5]);
        if ((self::get('appearance')['dark_mode'] ?? true) && (0.299 * $r + 0.587 * $g + 0.114 * $b) > 170) {
            $css .= '@media (prefers-color-scheme: dark){.fs-orange{'.$vars('#161b21').'}}';
        }

        return '<style id="ftColor">'.$css.'</style>';
    }

    /**
     * خط المتجر (Site::FONTS): [الملف في public/fonts، الوزن، حروفه (null = كلها)، يُحمَّل مبكراً].
     * كلها داخل الموقع برخصة OFL (بدون Google Fonts)، والمتصفح يحمّل الخط المختار فقط.
     */
    private const FONT_FILES = [
        'cairo' => [['cairo', '300 900', null, true]],
        'plex' => [['ibmplex-arabic-regular', '400', null, true], ['ibmplex-arabic-bold', '700', null, true]],
        'almarai' => [
            ['almarai-arabic-regular', '400', self::ARABIC, true], ['almarai-latin-regular', '400', self::LATIN, false],
            ['almarai-arabic-bold', '700', self::ARABIC, true], ['almarai-latin-bold', '700', self::LATIN, false],
        ],
    ];

    private const ARABIC = 'U+060C,U+0615,U+061B,U+061F,U+0621-063A,U+0640-0658,U+0660-0671,U+0674,U+0679,U+067E,U+0686,U+0688,U+0691,U+0698,U+06A1,U+06A4,U+06A9,U+06AF,U+06BA,U+06BE,U+06C0-06C3,U+06CC,U+06D2-06D4,U+06F0-06F9,U+FB51-FEFC';

    private const LATIN = 'U+0020-007E,U+00A0-00FF,U+2013-2014,U+2018-201A,U+201C-201E,U+2022,U+2026,U+2039-203A,U+2044,U+20AC,U+2122,U+2212';

    /** خط المتجر من لوحة التحكم (appearance.font) لكل صفحات المتجر و/links وصفحة 404 — اللوحة والفواتير والبريد لا تتأثر */
    public static function fontTags(string $html): array
    {
        $files = self::FONT_FILES[Site::font()] ?? null;
        if (! $files || ! (str_contains($html, 'css/style.css') || str_contains($html, 'css/links.css') || str_contains($html, 'class="nf-body"'))) {
            return [];
        }
        $pre = $css = '';
        foreach ($files as [$file, $weight, $range, $early]) {
            $pre .= $early ? '<link rel="preload" href="/fonts/'.$file.'.woff2" as="font" type="font/woff2" crossorigin>' : '';
            $css .= '@font-face{font-family:StoreFont;src:url(/fonts/'.$file.'.woff2) format("woff2");font-weight:'.$weight.';font-display:swap'.($range ? ';unicode-range:'.$range : '').'}';
        }

        // الحقول لا ترث خط الصفحة تلقائياً، و.sp-* = المنتج الخارق (له خطه إذا بقي المتجر على خط الجهاز)
        // ارتفاع السطر: هذه الخطوط أطول من خط الجهاز، وبدونه تكبر الأزرار (Cairo) وتنقص نقاط «ي» في اسم المتجر على الجوال
        return [$pre, '<style id="storeFont">'.$css.'body,body.bl,.nf-body,input,select,textarea,.sp-wrap,.sp-bar,.sp-dot{font-family:StoreFont,system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif}body{line-height:1.4}.site-header .logo-text{line-height:1.6;margin-block:-.3em}</style>'];
    }

    /** «عصري»: js/product-modern.js بعد product-questions.js — بنفس ?v= اللي يضيفه build.sh (مرة واحدة) */
    public static function modernScript(string $html): string
    {
        if (str_contains($html, 'js/product-modern.js')) {
            return $html;
        }

        return preg_replace_callback('#<script src="js/product-questions\.js(\?v=[^"]*)?"></script>#',
            fn ($m) => $m[0]."\n".'<script src="js/product-modern.js'.($m[1] ?? '').'"></script>', $html, 1);
    }

    public static function finish(string $html): string
    {
        if (! str_contains($html, '</head>') || str_contains($html, 'data-seo-common')) {
            return $html;
        }
        $seo = self::settings();
        $store = self::get('store');
        $has = fn (string $needle) => str_contains($html, $needle);
        $icon = self::abs(($store['logo_small'] ?? '') ?: ($store['logo'] ?? ''));
        $img = self::defaultImage();
        $code = fn ($v) => preg_match('/content=["\']([^"\']+)["\']/', (string) $v, $m) ? $m[1] : trim((string) $v);
        $ga = preg_match('/^G-[A-Z0-9]{4,20}$/', strtoupper(trim((string) ($seo['ga4_id'] ?? '')))) ? strtoupper(trim($seo['ga4_id'])) : null;
        $gtm = preg_match('/^GTM-[A-Z0-9]{4,12}$/', strtoupper(trim((string) ($seo['gtm_id'] ?? '')))) ? strtoupper(trim($seo['gtm_id'])) : null;
        $tags = array_filter([
            '<meta name="generator" content="matjari" data-seo-common>',
            ...self::darkTags($html),
            self::oldPriceTag($html),
            self::footerColorTag($html),
            ...self::fontTags($html),
            $has('name="robots"') ? null : '<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1">',
            $has('name="theme-color"') ? null : '<meta name="theme-color" content="#131921">',
            $icon && ! $has('rel="icon"') ? '<link rel="icon" href="'.e($icon).'">' : null,
            $icon && ! $has('apple-touch-icon') ? '<link rel="apple-touch-icon" href="'.e($icon).'">' : null,
            $has('og:site_name') ? null : '<meta property="og:site_name" content="'.e(self::storeName()).'">',
            $has('og:locale') ? null : '<meta property="og:locale" content="ar_KW">',
            $has('og:type') ? null : '<meta property="og:type" content="website">',
            $img && ! $has('og:image') ? '<meta property="og:image" content="'.e($img).'">' : null,
            $has('twitter:card') ? null : '<meta name="twitter:card" content="summary_large_image">',
            trim((string) ($seo['keywords'] ?? '')) !== '' && ! $has('name="keywords"') ? '<meta name="keywords" content="'.e($seo['keywords']).'">' : null,
            $code($seo['google_verification'] ?? '') !== '' ? '<meta name="google-site-verification" content="'.e($code($seo['google_verification'])).'">' : null,
            $code($seo['bing_verification'] ?? '') !== '' ? '<meta name="msvalidate.01" content="'.e($code($seo['bing_verification'])).'">' : null,
            '<link rel="sitemap" type="application/xml" href="/sitemap.xml">',
            $ga ? '<script async src="https://www.googletagmanager.com/gtag/js?id='.$ga.'"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","'.$ga.'");</script>' : null,
            $gtm ? "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{$gtm}');</script>" : null,
        ]);

        // شكل الفوتر من لوحة التحكم: الكلاس من الخادم حتى لا يظهر الشكل الأصلي لحظة قبل التحميل
        $fs = Site::footerStyle();
        if ($fs !== 'classic') {
            $html = str_replace('<footer class="site-footer"', '<footer class="site-footer fs-'.$fs.'"', $html);
        }

        // تصميم صفحة المنتج من لوحة التحكم ← واجهة المتجر (من الخادم بدون وميض)
        $ps = Site::productStyle();
        if ($ps !== 'classic') {
            $html = str_replace('<main class="cart-page product-page">', '<main class="cart-page product-page pp-'.$ps.'">', $html);
            // «عصري»: ترتيب العناصر والإضافات في js/product-modern.js (بعد سكربتات الصفحة)
            if ($ps === 'modern' && str_contains($html, 'pp-modern')) {
                $html = self::modernScript($html);
            }
        }

        // اسم المتجر وشعاره من الخادم — حتى لا تظهر كلمة «متجري» لحظة قبل تحميل js/main.js (أول زيارة)
        $html = self::brand($html);

        // الأشكال حسب جهاز الزائر (كمبيوتر/تابلت/جوال) — data-dv على <html> + سكربت صغير يصحّح الآيباد (نص متصفحه مثل الماك)
        $html = self::deviceTag($html);

        // تقليب صور المنتج داخل البطاقة: نفس مفتاح التطبيق (لوحة التحكم ← التطبيق: تحكم وإحصاءات) — products.js يقرأ data-cg
        if (app(Settings::class)->appControl()['card_gallery']) {
            $html = preg_replace('#<html\b([^>]*)>#', '<html$1 data-cg>', $html, 1);
        }

        // علامتا «جديد» و«الأكثر مبيعاً» على صور المنتجات: products.js (Catalog.marks) يقرأ data-nw و data-bs
        foreach (['nw' => Catalog::newest(), 'bs' => Catalog::best()] as $k => $ids) {
            if ($ids) {
                $html = preg_replace('#<html\b([^>]*)>#', '<html$1 data-'.$k.'="'.implode(',', $ids).'">', $html, 1);
            }
        }

        // شكل الهيدر والشريط السفلي من لوحة التحكم ← واجهة المتجر ← إعدادات أخرى
        $hd = Site::headerStyle();
        if ($hd !== 'classic') {
            $html = preg_replace('#<header class="site-header"#', '<header class="site-header hd-'.$hd.'"', $html, 1);
        }
        $dr = Site::drawerStyle();
        if ($dr !== 'classic') {
            $html = preg_replace('#<aside class="drawer"#', '<aside class="drawer dr-'.$dr.'"', $html, 1);
        }
        $nb = Site::nbarStyle();
        if ($nb !== 'classic') {
            $html = preg_replace('#<nav class="nbar"#', '<nav class="nbar nb-'.$nb.'"', $html, 1);
        }

        // نافذة الدخول، صفحة السلة، إتمام الطلب، السلة الجانبية (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى)
        $au = Site::authStyle();
        if ($au !== 'classic') {
            $html = preg_replace('#<div class="auth-overlay"#', '<div class="auth-overlay au-'.$au.'"', $html, 1);
        }
        $ct = Site::cartStyle();
        if ($ct !== 'classic') {
            $html = preg_replace('#<main class="cart-page">#', '<main class="cart-page ct-'.$ct.'">', $html, 1);
        }
        $ck = Site::checkoutStyle();
        if ($ck !== 'classic') {
            $html = preg_replace('#<main class="cart-page checkout-page">#', '<main class="cart-page checkout-page ck-'.$ck.'">', $html, 1);
        }
        $mc = Site::minicartStyle();
        if ($mc !== 'classic') {
            $html = preg_replace('#<body>#', '<body class="mc-'.$mc.'">', $html, 1);
        }

        // زر واتساب العائم أسفل يسار كل صفحات المتجر (اللي فيها الشريط السفلي)
        $html = self::waFloat($html);
        $html = self::nbarHide($html);
        $html = StorePopup::inject($html);   // نافذة أول زيارة (لوحة التحكم ← إعلانات popup)

        // شريط الشحن فوق الهيدر (لوحة التحكم ← واجهة المتجر ← تشغيل/إيقاف)
        $html = ShipBar::inject($html);

        return preg_replace_callback('#</head>#', fn () => implode("\n", $tags)."\n</head>", $html, 1);
    }

    /** زر واتساب العائم: أيقونة + فقاعة «هلا 👋» (× يخفيها لنفس الجلسة)، الحجم من Site::waSize، والمكان فوق الشريط السفلي من js/wa-float.js */
    private static function waFloat(string $html): string
    {
        $url = Site::whatsappUrl();
        if ($url === null || ! Site::waFloatOn() || ! str_contains($html, 'class="nbar') || ! str_contains($html, '</body>') || str_contains($html, 'id="waFloat"')) {
            return $html;
        }
        $ic = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.6a9.3 9.3 0 0 0-8 14.1L2.7 21.3l4.7-1.2A9.3 9.3 0 1 0 12 2.6z"/>'
            .'<path class="wf-f" d="M8.6 7.3c.2-.4.4-.4.7-.4h.5c.2 0 .4 0 .6.4l.8 1.9c.1.2 0 .5-.1.7l-.6.7c-.1.2-.1.4 0 .6a7 7 0 0 0 3.1 2.8c.2.1.4.1.6-.1l.7-.8c.2-.2.4-.2.6-.1l1.9.9c.3.1.4.3.4.5 0 .5-.1 1.1-.5 1.5-.5.5-1.4.9-2.2.8-3.6-.6-6.3-3.3-6.9-6.8-.1-.9.2-1.7.4-2.6z"/></svg>';
        $u = e($url);
        $box = '<div class="wf" id="waFloat" style="--wf-s:'.(Site::waSize() / 100).'">'
            .'<a class="wf-i" href="'.$u.'" target="_blank" rel="noopener" aria-label="تواصل معنا على واتساب">'.$ic.'</a>'
            .'<div class="wf-b"><a href="'.$u.'" target="_blank" rel="noopener"><b>هلا 👋</b>كيف نقدر نساعدك؟</a><button type="button" class="wf-x" aria-label="إخفاء الرسالة">×</button></div></div>'
            .'<script>try{sessionStorage.getItem("wf-x")&&document.getElementById("waFloat").classList.add("wf-nob")}catch(e){}</script>'
            // آخر سطر في الفوتر (الشروط والأحكام/الحقوق) لا يبقى تحت الزر: مسافة إضافية أسفل .footer-bottom بقدر ما يغطيه الزر فقط
            // (d = نزول الزر المؤقت إذا الشريط السفلي مخفي: نحسب على مكانه الأصلي)
            .'<script>(function(){var w=document.getElementById("waFloat"),f=document.querySelector(".site-footer .footer-bottom");if(!w||!f)return;'
            .'var t=0,cur=0,fit=function(){t=0;var r=null,d=parseFloat((getComputedStyle(w).translate||"").split(" ")[1])||0;'
            .'[].forEach.call(w.children,function(c){var b=c.getBoundingClientRect();if(!b.width||!b.height)return;r=r?{l:Math.min(r.l,b.left),r:Math.max(r.r,b.right),t:Math.min(r.t,b.top)}:{l:b.left,r:b.right,t:b.top};});'
            .'var need=r?innerHeight-r.t+d+10:0,H=document.documentElement.scrollHeight-cur,y=scrollY,add=0;if(r)'
            .'[].forEach.call(f.querySelectorAll("a,button,img,svg,p,li,span,b,small"),function(e){var b=e.getBoundingClientRect();if(!b.width||!b.height||b.left>=r.r||b.right<=r.l)return;var o=H-(b.bottom+y);if(o<need)add=Math.max(add,need-o);});'
            .'if(add!==cur){var base=parseFloat(getComputedStyle(f).paddingBottom)-cur;cur=add;f.style.paddingBottom=add?(base+add)+"px":"";}},'
            .'q=function(){if(!t)t=requestAnimationFrame(fit);};addEventListener("load",q);addEventListener("resize",q);f.addEventListener("load",q,true);'
            .'new MutationObserver(q).observe(w,{attributes:true,attributeFilter:["style","class"]});new MutationObserver(q).observe(f,{childList:true,subtree:true,characterData:true});window.ResizeObserver&&new ResizeObserver(q).observe(f);'
            .'document.fonts&&document.fonts.ready.then(q);})();</script>'
            .'<script src="/js/wa-float.js?v='.(@filemtime(public_path('js/wa-float.js')) ?: 1).'" defer></script>';   // ?v= حتى لا يبقى الملف القديم في كاش المتصفح بعد التحديث

        return preg_replace_callback('#</body>#', fn () => $box."\n</body>", $html, 1);
    }

    /** إخفاء الشريط السفلي عند النزول (appearance.nbar_hide). السلة وإتمام الطلب: يبقى ثابتاً لأن زر الدفع (.cart-sticky) فوقه */
    private static function nbarHide(string $html): string
    {
        if (! Site::nbarHide() || ! str_contains($html, '<nav class="nbar') || str_contains($html, 'class="cart-sticky"')) {
            return $html;
        }
        $tag = '<script src="/js/nbar-hide.js?v='.(@filemtime(public_path('js/nbar-hide.js')) ?: 1).'" defer></script>';

        return preg_replace_callback('#</body>#', fn () => $tag."\n</body>", $html, 1);
    }

    /** يكتب اسم المتجر الحقيقي مكان «متجري» في الصفحة والعنوان، ويضيف الشعار للهيدر (مثل header() في js/main.js) */
    private static function brand(string $html): string
    {
        $st = Site::data()['store'] ?? [];
        $name = trim((string) ($st['name'] ?? '')) ?: 'متجري';
        if ($name !== 'متجري') {
            $html = str_replace('<span class="logo-text">متجري</span>', '<span class="logo-text">'.e($name).'</span>', $html);
            $html = preg_replace_callback('#<title>(.*?)</title>#s', fn ($m) => '<title>'.str_replace('متجري', e($name), $m[1]).'</title>', $html, 1);
        }
        $logo = (string) ($st['logo'] ?? '');
        if ($logo !== '') {
            $src = preg_match('#^(https?:)?//#i', $logo) ? $logo : '/'.ltrim($logo, '/');
            $html = preg_replace_callback(
                '#(<header\b[^>]*>.*?<a href="/" class="logo)([^"]*)("[^>]*>)(\s*)(<span class="logo-text">)#s',
                fn ($m) => $m[1].$m[2].' has-logo'.$m[3].$m[4].'<img class="logo-img" src="'.e($src).'" alt="">'.$m[5],
                $html, 1
            );
        }

        return $html;
    }

    /**
     * جهاز الزائر للأشكال حسب الجهاز (Site::device): <html data-dv="d|t|m"> و data-dvx إذا شكل الكمبيوتر غير شكل التابلت.
     * الآيباد يرسل نص متصفح مثل الماك: السكربت (أول <head>) يكتشفه باللمس ويحفظ كوكي mj_dv=t، ويعيد تحميل الصفحة مرة واحدة
     * فقط إذا الشكل يختلف — الزيارات التالية تأتي من الخادم صحيحة بدون وميض.
     */
    private static function deviceTag(string $html): string
    {
        $dv = Site::device();
        $diff = false;
        foreach (Site::deviceKeys() as $k) {
            $m = Site::deviceStyles($k);
            $diff = $diff || $m['d'] !== $m['t'];
        }
        // عرض الصفحة بعرض الشاشة لهذا الجهاز (كل الصفحات عدا الرئيسية: أقسامها لها Box/Full خاص فيها)
        $pw = ! str_contains($html, '<main class="home') && Site::styleFor('page_width', $dv) === 'full' ? ' data-pw="full"' : '';
        $html = preg_replace('#<html\b#', '<html data-dv="'.$dv.'"'.($diff ? ' data-dvx' : '').$pw, $html, 1);
        $js = "<script>(function(){var h=document.documentElement,u=navigator.userAgent;if(/iPhone|iPod|Android|iPad|Tablet|Silk|Kindle|PlayBook|Windows Phone|IEMobile|Opera Mini/i.test(u))return;"
            ."var c=/Macintosh/.test(u)&&navigator.maxTouchPoints>0?'t':'d';if(new RegExp('(^|; )".Site::DEVICE_COOKIE."='+c+'(;|$)').test(document.cookie))return;"
            ."document.cookie='".Site::DEVICE_COOKIE."='+c+';path=/;max-age=31536000;SameSite=Lax';"
            ."if(h.getAttribute('data-dv')!==c&&h.hasAttribute('data-dvx')){try{if(sessionStorage.getItem('mj-dvr')!==c){sessionStorage.setItem('mj-dvr',c);location.reload()}}catch(e){}}})();</script>";

        return preg_match('#<meta charset="[^"]*">#i', $html)
            ? preg_replace_callback('#<meta charset="[^"]*">#i', fn ($m) => $m[0].$js, $html, 1)
            : preg_replace_callback('#<head>#', fn ($m) => $m[0].$js, $html, 1);
    }
}
