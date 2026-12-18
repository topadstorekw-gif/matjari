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
        $tpl = Seo::template('index');
        // «منتج الأسبوع» تحت السلايدر (نفس اختيار لوحة التحكم ← التطبيق)
        $week = \App\Services\ProductWeek::html();
        if ($slides || $week) {
            $tpl = str_replace('<main class="home">', '<main class="home">'."\n  ".($slides ? $slider->html($slides) : '').$week, $tpl);
        }
        if ($slides) {
            // بعد وسم viewport حتى يختار الجوال صورته هو (قبله يُحسب عرض الصفحة 980px فيحمّل صورة التابلت)
            $tpl = preg_replace('#(<meta name="viewport"[^>]*>)#', '$1'."\n".str_replace(['\\', '$'], ['\\\\', '\\$'], $slider->preloads($slides)), $tpl, 1);
        }

        return $this->html(Seo::inject($tpl, $head));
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
