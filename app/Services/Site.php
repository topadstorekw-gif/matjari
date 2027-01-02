<?php

namespace App\Services;

use App\Support\Has;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * بيانات المتجر العامة لكل الصفحات: الاسم والشعار في الهيدر، والفوتر كامل (الصفحات، الروابط، التواصل الاجتماعي، طرق الدفع)
 * تُحفظ مؤقتاً، وتُحدَّث عند تعديل الصفحات أو الفوتر أو الإعدادات
 */
class Site
{
    public const CACHE_KEY = 'site.public';

    /** أشكال الفوتر (لوحة التحكم ← الصفحات والفوتر)؛ classic = الأصلي */
    public const FOOTER_STYLES = ['classic', 'light', 'black', 'split', 'card', 'gradient', 'wave', 'orange', 'minimal', 'boxed', 'center'];

    public static function footerStyle(): string
    {
        return self::styleFor('footer_style');   // حسب جهاز الزائر: footer.style + footer.per_device
    }

    /** تصميم صفحة المنتج (لوحة التحكم ← واجهة المتجر): classic = الأصلي، والكلاس pp-<style> على main.product-page من الخادم */
    public const PRODUCT_STYLES = ['classic', 'clean', 'wide', 'card', 'dark', 'center', 'modern'];

    public static function productStyle(): string
    {
        return self::styleFor('product_style');   // حسب جهاز الزائر (DEVICE_STYLES)
    }

    /** شكل الهيدر (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى): classic = الأصلي، والكلاس hd-<style> على header.site-header من الخادم */
    public const HEADER_STYLES = ['classic', 'light', 'mirror', 'center', 'search', 'float', 'orange'];

    public static function headerStyle(): string
    {
        return self::styleFor('header_style');
    }

    /** شكل الشريط السفلي في الجوال: classic = الأصلي، والكلاس nb-<style> على nav.nbar من الخادم */
    public const NBAR_STYLES = ['classic', 'float', 'cart', 'bubble', 'icons', 'tiles', 'center'];

    /** حجم زر واتساب العائم (نسبة مئوية) — لوحة التحكم ← واجهة المتجر ← إعدادات أخرى */
    public static function waSize(): int
    {
        return max(60, min(160, (int) (app(Settings::class)->get('appearance')['wa_size'] ?? 100)));
    }

    /** زر واتساب العائم مفعّل؟ (روابط واتساب في الفوتر والصفحات لا تتأثر) */
    public static function waFloatOn(): bool
    {
        return (bool) (app(Settings::class)->get('appearance')['wa_float'] ?? true);
    }

    /** الشريط السفلي يختفي عند النزول ويرجع عند الصعود؟ */
    public static function nbarHide(): bool
    {
        return (bool) (app(Settings::class)->get('appearance')['nbar_hide'] ?? false);
    }

    /** خط المتجر (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى ← الخطوط): default = خط جهاز العميل، والملفات في Seo::FONT_FILES */
    public const FONTS = ['default', 'cairo', 'plex', 'almarai'];

    public static function font(): string
    {
        $f = app(Settings::class)->get('appearance')['font'] ?? 'default';

        return in_array($f, self::FONTS, true) ? $f : 'default';
    }

    /** رابط واتساب المتجر: رقم واتساب الفوتر أو جوال المتجر */
    public static function whatsappUrl(): ?string
    {
        $s = app(Settings::class);

        return self::socialUrl('whatsapp', (string) (($s->get('footer')['whatsapp'] ?? '') ?: ($s->get('store')['phone'] ?? '')));
    }

    public static function nbarStyle(): string
    {
        $st = app(Settings::class)->get('appearance')['nbar_style'] ?? 'classic';

        return in_array($st, self::NBAR_STYLES, true) ? $st : 'classic';
    }

    /** شكل نافذة الأقسام: classic = الأصلي، والكلاس dr-<style> على aside.drawer من الخادم */
    public const DRAWER_STYLES = ['classic', 'list', 'circles', 'sheet', 'full', 'tiles', 'chips'];

    public static function drawerStyle(): string
    {
        return self::styleFor('drawer_style');
    }

    /** شكل نافذة الدخول/فتح الحساب: الكلاس au-<style> على div.auth-overlay من الخادم */
    public const AUTH_STYLES = ['classic', 'sheet', 'split', 'full', 'line', 'banner', 'top'];

    /** شكل صفحة السلة: الكلاس ct-<style> على main.cart-page (صفحة السلة فقط) */
    public const CART_STYLES = ['classic', 'cards', 'grid', 'compact', 'stack', 'receipt', 'band'];

    /** شكل صفحة إتمام الطلب: الكلاس ck-<style> على main.checkout-page */
    public const CHECKOUT_STYLES = ['classic', 'steps', 'single', 'cards', 'split', 'grid', 'line'];

    /** شكل السلة الجانبية: الكلاس mc-<style> على body (النافذة تُنشأ من cart.js) */
    public const MINICART_STYLES = ['classic', 'right', 'sheet', 'modal', 'full', 'float', 'tiles'];

    /** عرض صفحات المتجر عدا الرئيسية (لوحة التحكم ← واجهة المتجر ← عرض المتجر): classic = Box، و full = <html data-pw="full"> من Seo::deviceTag */
    public const PAGE_WIDTHS = ['classic', 'full'];

    /** الأشكال الأربعة أعلاه من appearance بمفتاحها: auth_style cart_style checkout_style minicart_style (حسب جهاز الزائر) */
    public static function styleOf(string $key, array $list): string
    {
        return isset(self::DEVICE_STYLES[$key]) ? self::styleFor($key) : 'classic';
    }

    /**
     * أشكال تختلف حسب الجهاز (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى ← «يظهر على»): d كمبيوتر، t تابلت، m جوال.
     * appearance.<key> = شكل الكمبيوتر (والافتراضي لكل الأجهزة)، و appearance.per_device.<key> = {d, t, m}.
     */
    public const DEVICE_STYLES = ['product_style' => self::PRODUCT_STYLES, 'header_style' => self::HEADER_STYLES, 'drawer_style' => self::DRAWER_STYLES, 'auth_style' => self::AUTH_STYLES,
        'minicart_style' => self::MINICART_STYLES, 'cart_style' => self::CART_STYLES, 'checkout_style' => self::CHECKOUT_STYLES, 'page_width' => self::PAGE_WIDTHS];

    public const DEVICES = ['d', 't', 'm'];

    /** كوكي يضعه المتصفح لما نص المتصفح لا يكفي (آيباد يقول إنه «ماك») — Seo::deviceScript */
    public const DEVICE_COOKIE = 'mj_dv';

    /** شكل الفوتر محفوظ في إعداد footer (style + per_device) وليس appearance */
    public const FOOTER_DEVICE_KEY = 'footer_style';

    /** كل المفاتيح اللي تختلف حسب الجهاز (للسكربت data-dvx) */
    public static function deviceKeys(): array
    {
        return [...array_keys(self::DEVICE_STYLES), self::FOOTER_DEVICE_KEY];
    }

    /** [الإعداد، الحقل، القائمة] */
    private static function source(string $key): array
    {
        return $key === self::FOOTER_DEVICE_KEY ? ['footer', 'style', self::FOOTER_STYLES] : ['appearance', $key, self::DEVICE_STYLES[$key]];
    }

    /** الشكل المحفوظ (الديسكتوب والافتراضي لكل الأجهزة) */
    public static function baseStyle(string $key, ?array $list = null): string
    {
        [$group, $field, $all] = self::source($key);
        $list ??= $all;
        $st = app(Settings::class)->get($group)[$field] ?? 'classic';

        return in_array($st, $list, true) ? $st : 'classic';
    }

    /** نوع جهاز الزائر من نص المتصفح (نفس الفحص في Seo::deviceScript): m جوال، t تابلت، d كمبيوتر */
    public static function device(?\Illuminate\Http\Request $request = null): string
    {
        $request ??= request();
        $ua = (string) $request->userAgent();
        if (preg_match('/iPhone|iPod|Android.+Mobile|Windows Phone|IEMobile|Opera Mini/i', $ua)) {
            return 'm';
        }
        if (preg_match('/iPad|Android|Tablet|Silk|Kindle|PlayBook/i', $ua)) {
            return 't';
        }

        return $request->cookie(self::DEVICE_COOKIE) === 't' ? 't' : 'd';
    }

    /** شكل كل جهاز لمفتاح: ['d' => …, 't' => …, 'm' => …] */
    public static function deviceStyles(string $key): array
    {
        [$group, , $list] = self::source($key);
        $base = self::baseStyle($key, $list);
        $per = app(Settings::class)->get($group)['per_device'] ?? [];
        $saved = $group === 'footer' ? $per : ($per[$key] ?? []);
        $out = [];
        foreach (self::DEVICES as $dv) {
            $v = is_array($saved) ? ($saved[$dv] ?? $base) : $base;
            $out[$dv] = in_array($v, $list, true) ? $v : $base;
        }

        return $out;
    }

    public static function styleFor(string $key, ?string $device = null): string
    {
        return self::deviceStyles($key)[$device ?? self::device()];
    }

    public static function authStyle(): string
    {
        return self::styleOf('auth_style', self::AUTH_STYLES);
    }

    public static function cartStyle(): string
    {
        return self::styleOf('cart_style', self::CART_STYLES);
    }

    public static function checkoutStyle(): string
    {
        return self::styleOf('checkout_style', self::CHECKOUT_STYLES);
    }

    public static function minicartStyle(): string
    {
        return self::styleOf('minicart_style', self::MINICART_STYLES);
    }

    /** أيقونات روابط الفوتر وعناوين أعمدته (لوحة التحكم ← الصفحات والفوتر): الاسم => [الوصف، رسم SVG ‏24×24 بخط] */
    public const FOOTER_ICONS = [
        'info' => ['معلومات', '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>'],
        'help' => ['مساعدة', '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17v.5"/>'],
        'store' => ['المتجر', '<path d="M4 9.5 5.5 4h13L20 9.5M4 9.5h16M4 9.5a2.7 2.7 0 0 0 5.3 0 2.7 2.7 0 0 0 5.4 0 2.7 2.7 0 0 0 5.3 0M5 11v9h14v-9M10 20v-5h4v5"/>'],
        'truck' => ['توصيل', '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>'],
        'package' => ['طلب / شحنة', '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8M7.5 5.5l9 5"/>'],
        'search' => ['تتبع / بحث', '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>'],
        'return' => ['استرجاع', '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>'],
        'refresh' => ['استبدال', '<path d="M20 11a8 8 0 0 0-14.3-4.9L4 8M4 4v4h4M4 13a8 8 0 0 0 14.3 4.9L20 16M20 20v-4h-4"/>'],
        'shield' => ['ضمان / أمان', '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.3 7.5 9.5 4.3-1.2 7.5-4.9 7.5-9.5V6z"/><path d="m9 12 2 2 4-4"/>'],
        'lock' => ['الخصوصية', '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>'],
        'file' => ['الشروط / صفحة', '<path d="M14 3H6.5A1.5 1.5 0 0 0 5 4.5v15A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M14 3v5h5M8.5 13h7M8.5 17h5"/>'],
        'phone' => ['اتصال', '<path d="M5 4h3.5l1.7 4.3-2.2 1.4a11 11 0 0 0 6.3 6.3l1.4-2.2L20 15.5V19a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>'],
        'chat' => ['تواصل', '<path d="M4 5h16v11H9l-5 4z"/><path d="M8.5 10.5h.01M12 10.5h.01M15.5 10.5h.01"/>'],
        'mail' => ['بريد', '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6 8.5-6"/>'],
        'pin' => ['الموقع', '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'],
        'clock' => ['أوقات العمل', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
        'tag' => ['عروض', '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>'],
        'percent' => ['تخفيضات', '<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>'],
        'gift' => ['هدية', '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v8h14v-8M12 8v12M12 8c-1.5-3-5-3-5-.5S10 8 12 8zm0 0c1.5-3 5-3 5-.5S14 8 12 8z"/>'],
        'star' => ['مميز', '<path d="m12 3 2.8 5.6 6.2.9-4.5 4.4 1 6.1-5.5-2.9L6.5 20l1-6.1L3 9.5l6.2-.9z"/>'],
        'award' => ['علامات تجارية', '<circle cx="12" cy="9" r="6"/><path d="m8.5 14 -1.5 7 5-3 5 3-1.5-7"/>'],
        'heart' => ['المفضلة', '<path d="M12 20s-8-4.8-8-10.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 8 2.5C20 15.2 12 20 12 20z"/>'],
        'user' => ['حسابي', '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/>'],
        'list' => ['طلباتي', '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>'],
        'cart' => ['السلة', '<path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2"/><circle cx="10" cy="20.5" r="1.3"/><circle cx="17" cy="20.5" r="1.3"/>'],
        'bag' => ['تسوّق', '<path d="M5 8h14l-1 13H6z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>'],
        'grid' => ['الأقسام', '<rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/>'],
        'card' => ['الدفع', '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/>'],
        'cash' => ['الدفع عند الاستلام', '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 10v4M18 10v4"/>'],
        'home' => ['الرئيسية', '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v10h13V10"/>'],
        'globe' => ['عن الشركة', '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.5 3.8 5.5 3.8 9s-1.3 6.5-3.8 9c-2.5-2.5-3.8-5.5-3.8-9S9.5 5.5 12 3z"/>'],
        'users' => ['من نحن', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6.5 6.5-6.5s6.5 2.9 6.5 6.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 13.8c2.1.8 3.5 2.9 3.5 5.2"/>'],
    ];

    /** رسم أيقونة الفوتر أو null */
    public static function footerIcon(?string $name): ?string
    {
        return $name !== null && isset(self::FOOTER_ICONS[$name]) ? self::FOOTER_ICONS[$name][1] : null;
    }

    public const SOCIAL = [
        'instagram' => ['إنستغرام', 'https://instagram.com/'],
        'snapchat' => ['سناب شات', 'https://snapchat.com/add/'],
        'tiktok' => ['تيك توك', 'https://tiktok.com/@'],
        'x' => ['إكس', 'https://x.com/'],
        'youtube' => ['يوتيوب', 'https://youtube.com/@'],
        'facebook' => ['فيسبوك', 'https://facebook.com/'],
        'whatsapp' => ['واتساب', 'https://wa.me/'],
    ];

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** رابط حساب تواصل اجتماعي: يقبل اسم المستخدم أو الرابط كامل */
    public static function socialUrl(string $type, string $v): ?string
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        if ($type === 'whatsapp') {
            $n = ltrim(preg_replace('/\D/', '', $v), '0');

            return strlen($n) >= 8 ? 'https://wa.me/'.$n : null;
        }
        if (preg_match('#^https?://#i', $v)) {
            return $v;
        }

        return self::SOCIAL[$type][1].ltrim($v, '@/');
    }

    /** «حمّل تطبيق المتجر» في الفوتر: رابط الفوتر وإلا رابط صفحة Bio؛ null إذا مطفي أو لا يوجد رابط */
    public static function footerApps(array $f, Settings $s): ?array
    {
        if (empty($f['show_apps'] ?? true)) {
            return null;
        }
        $bio = $s->get('bio');
        $url = function (string $k) use ($f, $bio) {
            foreach ([$f[$k] ?? '', $bio[$k] ?? ''] as $v) {
                $v = trim((string) $v);
                if ($v !== '' && preg_match('#^https://[^\s<>"]+$#i', $v)) {
                    return $v;
                }
            }

            return null;
        };
        $ios = $url('ios_url');
        $android = $url('android_url');

        return $ios || $android ? ['title' => 'حمّل تطبيق المتجر', 'ios' => $ios, 'android' => $android] : null;
    }

    public static function data(): array
    {
        return Cache::remember(self::CACHE_KEY, 300, function () {
            $s = app(Settings::class);
            $store = $s->get('store');
            $f = $s->get('footer');
            // روابط محفوظة قديماً بـ .html تتحول للرابط المختصر (/cart.html ← /cart)
            array_walk_recursive($f, function (&$v, $k) {
                if ($k === 'url' && is_string($v)) {
                    $v = preg_replace('#^/?(account|brands|cart|checkout|order|search)\.html#', '/$1', $v);
                    $v = preg_replace('#^/?index\.html#', '/', $v);
                }
            });
            $pages = Has::table('pages')
                ? DB::table('pages')->where('is_active', true)->where('footer_column', '>', 0)->orderBy('sort_order')->orderBy('id')->get(['slug', 'title', 'footer_column'])
                : collect();
            $link = fn ($p) => ['label' => $p->title, 'url' => '/page/'.rawurlencode($p->slug)];
            $columns = [];
            foreach ([1 => $f['col1_title'], 2 => $f['col2_title']] as $col => $title) {
                $links = $pages->where('footer_column', $col)->map($link)->values()->all();
                if ($col === 2 && ! empty($f['show_track'])) {
                    array_unshift($links, ['label' => 'تتبع طلبك', 'url' => '/track']);
                }
                if ($links) {
                    $columns[] = ['key' => 'col'.$col, 'title' => $title ?: '—', 'links' => $links];
                }
            }
            if (! empty($f['show_quick'])) {
                $columns[] = ['key' => 'quick', 'title' => $f['quick_title'] ?: 'تسوّق', 'links' => [
                    ['label' => 'العروض', 'url' => '/deals'],
                    ['label' => 'كل العلامات التجارية', 'url' => '/brands'],
                    ['label' => 'حسابي', 'url' => '/account'],
                    ['label' => 'طلباتي', 'url' => '/account#orders'],
                    ['label' => 'سلة المشتريات', 'url' => '/cart'],
                ]];
            }
            // أيقونة لكل عنوان عمود (col1 col2 quick) ولكل رابط (بالرابط نفسه) — footer.icons
            $icons = is_array($f['icons'] ?? null) ? $f['icons'] : [];
            foreach ($columns as &$c) {
                $c['icon'] = self::footerIcon($icons[$c['key']] ?? null);
                foreach ($c['links'] as &$l) {
                    $l['icon'] = self::footerIcon($icons[$l['url']] ?? null);
                }
                unset($l);
            }
            unset($c);
            $social = [];
            foreach (array_keys(self::SOCIAL) as $type) {
                if ($u = self::socialUrl($type, (string) ($f[$type] ?? ''))) {
                    $social[] = ['type' => $type, 'label' => self::SOCIAL[$type][0], 'url' => $u];
                }
            }

            return [
                'store' => [
                    'name' => $store['name_ar'] ?: 'متجري', 'name_en' => $store['name_en'] ?? '',
                    'logo' => $store['logo_small'] ?: ($store['logo'] ?: null),
                    'phone' => $store['phone'] ?? '', 'email' => $store['email'] ?? '',
                ],
                'footer' => [
                    'columns' => $columns,
                    'legal' => $pages->where('footer_column', 3)->map($link)->values()->all(),
                    'social' => $social,
                    'payments' => ! empty($f['show_payments']) ? array_column($s->paymentMethods(), 'code') : [],
                    'about' => $f['about'] ?? '',
                    'copyright' => $f['copyright'] ?: '',
                    'apps' => self::footerApps($f, $s),
                ],
            ];
        });
    }
}
