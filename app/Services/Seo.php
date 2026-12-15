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
        $html = preg_replace('#<meta charset="UTF-8">#', "<meta charset=\"UTF-8\">\n".$head, $html, 1);

        return $data === '' ? $html : preg_replace('#<script src="js/#', $data."\n<script src=\"js/", $html, 1);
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

        return '<style id="noOldPrice">.pc-old,.pd-old,.ci-price s,.dl-prices s,.sr-side s{display:none!important}</style>';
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

        return preg_replace('#</head>#', implode("\n", $tags)."\n</head>", $html, 1);
    }
}
