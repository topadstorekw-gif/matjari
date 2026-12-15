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
        $st = app(Settings::class)->get('footer')['style'] ?? 'classic';

        return in_array($st, self::FOOTER_STYLES, true) ? $st : 'classic';
    }

    /** تصميم صفحة المنتج (لوحة التحكم ← واجهة المتجر): classic = الأصلي، والكلاس pp-<style> على main.product-page من الخادم */
    public const PRODUCT_STYLES = ['classic', 'clean', 'wide', 'card', 'dark', 'center'];

    public static function productStyle(): string
    {
        $st = app(Settings::class)->get('appearance')['product_style'] ?? 'classic';

        return in_array($st, self::PRODUCT_STYLES, true) ? $st : 'classic';
    }

    /** شكل الهيدر (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى): classic = الأصلي، والكلاس hd-<style> على header.site-header من الخادم */
    public const HEADER_STYLES = ['classic', 'light', 'mirror', 'center', 'search', 'float', 'orange'];

    public static function headerStyle(): string
    {
        $st = app(Settings::class)->get('appearance')['header_style'] ?? 'classic';

        return in_array($st, self::HEADER_STYLES, true) ? $st : 'classic';
    }

    /** شكل الشريط السفلي في الجوال: classic = الأصلي، والكلاس nb-<style> على nav.nbar من الخادم */
    public const NBAR_STYLES = ['classic', 'float', 'cart', 'bubble', 'icons', 'tiles', 'center'];

    public static function nbarStyle(): string
    {
        $st = app(Settings::class)->get('appearance')['nbar_style'] ?? 'classic';

        return in_array($st, self::NBAR_STYLES, true) ? $st : 'classic';
    }

    /** شكل نافذة الأقسام: classic = الأصلي، والكلاس dr-<style> على aside.drawer من الخادم */
    public const DRAWER_STYLES = ['classic', 'list', 'circles', 'sheet', 'full', 'tiles', 'chips'];

    public static function drawerStyle(): string
    {
        $st = app(Settings::class)->get('appearance')['drawer_style'] ?? 'classic';

        return in_array($st, self::DRAWER_STYLES, true) ? $st : 'classic';
    }

    /** شكل نافذة الدخول/فتح الحساب: الكلاس au-<style> على div.auth-overlay من الخادم */
    public const AUTH_STYLES = ['classic', 'sheet', 'split', 'full', 'line', 'banner', 'top'];

    /** شكل صفحة السلة: الكلاس ct-<style> على main.cart-page (صفحة السلة فقط) */
    public const CART_STYLES = ['classic', 'cards', 'grid', 'compact', 'stack', 'receipt', 'band'];

    /** شكل صفحة إتمام الطلب: الكلاس ck-<style> على main.checkout-page */
    public const CHECKOUT_STYLES = ['classic', 'steps', 'single', 'cards', 'split', 'grid', 'line'];

    /** شكل السلة الجانبية: الكلاس mc-<style> على body (النافذة تُنشأ من cart.js) */
    public const MINICART_STYLES = ['classic', 'right', 'sheet', 'modal', 'full', 'float', 'tiles'];

    /** الأشكال الأربعة أعلاه من appearance بمفتاحها: auth_style cart_style checkout_style minicart_style */
    public static function styleOf(string $key, array $list): string
    {
        $st = app(Settings::class)->get('appearance')[$key] ?? 'classic';

        return in_array($st, $list, true) ? $st : 'classic';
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
                    $columns[] = ['title' => $title ?: '—', 'links' => $links];
                }
            }
            if (! empty($f['show_quick'])) {
                $columns[] = ['title' => $f['quick_title'] ?: 'تسوّق', 'links' => [
                    ['label' => 'العروض', 'url' => '/deals'],
                    ['label' => 'كل العلامات التجارية', 'url' => '/brands'],
                    ['label' => 'حسابي', 'url' => '/account'],
                    ['label' => 'طلباتي', 'url' => '/account#orders'],
                    ['label' => 'سلة المشتريات', 'url' => '/cart'],
                ]];
            }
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
                ],
            ];
        });
    }
}
