<?php

namespace App\Services;

/**
 * شريط الشحن أعلى المتجر (تصميم المالك 20 ديسمبر): 3 بطاقات تتبدل كل 3 ثوانٍ فوق الهيدر في كل صفحات المتجر.
 * التشغيل/الإيقاف: appearance.ship_bar (لوحة التحكم ← واجهة المتجر، بطاقة #sbCard). يُرسم من الخادم (Seo::finish) بدون وميض،
 * والتبديل من js/ship-bar.js، والشكل .snb-* آخر css/style.css (الألوان في متغيرات --snb-* حتى لا يقلبها الوضع الليلي).
 */
class ShipBar
{
    public static function enabled(): bool
    {
        return (bool) (app(Settings::class)->get('appearance')['ship_bar'] ?? true);
    }

    /** يضيف الشريط قبل <header class="site-header"> مرة واحدة */
    public static function inject(string $html): string
    {
        if (! self::enabled() || ! str_contains($html, '<header class="site-header') || str_contains($html, 'id="shipBar"')) {
            return $html;
        }

        return preg_replace_callback('#<header class="site-header#', fn ($m) => self::html()."\n".$m[0], $html, 1);
    }

    public static function html(): string
    {
        $flag = [
            'kw' => '<svg viewBox="0 0 36 20"><rect width="36" height="20" fill="#fff"/><rect width="36" height="6.67" fill="#007a3d"/><rect y="13.33" width="36" height="6.67" fill="#ce1126"/><path d="M0 0L9 6.67V13.33L0 20Z" fill="#111"/></svg>',
            'sa' => '<svg viewBox="0 0 36 20"><rect width="36" height="20" fill="#006c35"/><rect x="9" y="6" width="18" height="3" rx="1" fill="#fff" opacity=".9"/><path d="M10 13.5H26" stroke="#fff" stroke-width="1.2"/><path d="M24.5 12.3L26.5 13.5L24.5 14.7" fill="none" stroke="#fff" stroke-width="1"/></svg>',
            'ae' => '<svg viewBox="0 0 36 20"><rect width="36" height="20" fill="#fff"/><rect width="36" height="6.67" fill="#00732f"/><rect y="13.33" width="36" height="6.67" fill="#111"/><rect width="10" height="20" fill="#ff0000"/></svg>',
            'qa' => '<svg viewBox="0 0 36 20"><rect width="36" height="20" fill="#8a1538"/><path d="M0 0H12L15 1.1L12 2.2L15 3.3L12 4.4L15 5.6L12 6.7L15 7.8L12 8.9L15 10L12 11.1L15 12.2L12 13.3L15 14.4L12 15.6L15 16.7L12 17.8L15 18.9L12 20H0Z" fill="#fff"/></svg>',
            'om' => '<svg viewBox="0 0 36 20"><rect width="36" height="20" fill="#fff"/><rect y="13.33" width="36" height="6.67" fill="#008000"/><rect width="10" height="20" fill="#db161b"/><rect y="6.67" width="36" height="6.66" fill="#db161b"/></svg>',
            'bh' => '<svg viewBox="0 0 36 20"><rect width="36" height="20" fill="#ce1126"/><path d="M0 0H10L14 2L10 4L14 6L10 8L14 10L10 12L14 14L10 16L14 18L10 20H0Z" fill="#fff"/></svg>',
        ];
        $truck = '<svg viewBox="0 0 110 60" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><g stroke="#fcc72c" stroke-width="4"><path d="M14 12H42"/><path d="M4 24H34"/><path d="M14 36H30"/></g><g stroke="#111" stroke-width="4.5"><path d="M24 12V8H70V46"/><path d="M70 20H88L102 34V46H96"/><path d="M70 34H102"/><path d="M44 46H58"/><path d="M30 46H22"/><circle cx="38" cy="47" r="7"/><circle cx="86" cy="47" r="7"/></g></svg>';
        $map = '<svg viewBox="0 0 110 94" fill="none" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M8,22L20,18L34,20L46,18L56,24L60,32L64,38L66,44L68,42L70,38L72,42L71,48L78,50L84,52L88,48L90,44L92,48L90,52L96,56L102,62L100,68L94,72L86,76L76,78L66,82L56,84L46,88L40,90L36,88L32,82L28,74L24,66L20,58L16,48L12,38L8,28Z" stroke="#fff" stroke-width="3.2"/><path d="M57 0c-5.5 0-9.5 4-9.5 9.5 0 7 9.5 15 9.5 15s9.5-8 9.5-15C66.5 4 62.5 0 57 0z" fill="#fcc72c"/><circle cx="57" cy="9.5" r="3.6" fill="#232324"/></svg>';
        $box = '<svg viewBox="0 0 110 80" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><g stroke="#111" stroke-width="4.5"><path d="M4 34H18"/><path d="M8 44H18"/><path d="M4 54H18"/><path d="M60 6L100 20V60L60 76L26 60V20Z"/><path d="M26 20L60 34L100 20"/><path d="M60 34V76"/><path d="M42 13L80 28V40"/></g></svg>';
        $shield = '<svg viewBox="0 0 70 80" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M35 5L62 15V38C62 56 50 68 35 75C20 68 8 56 8 38V15Z" stroke="#111" stroke-width="5"/><path d="M22 40L32 50L50 30" stroke="#fcc72c" stroke-width="6.5"/></svg>';
        $f = fn (string $k) => str_replace('<svg ', '<svg aria-hidden="true" ', $flag[$k]);

        $bars = [
            '<div class="snb snb-1 on"><div class="snb-side">'.$f('kw').'</div><div class="snb-main"><span class="snb-txt">التوصيل داخل الكويت خلال</span>'
                .'<span class="snb-pill"><bdi dir="ltr">2-3</bdi> ساعات</span></div><i class="snb-div"></i><div class="snb-ico">'.$truck.'</div></div>',
            '<div class="snb snb-2" aria-hidden="true"><div class="snb-side"><div class="snb-flags">'.$f('bh').$f('om').$f('kw').$f('qa').$f('ae').$f('sa').'</div>'
                .'<div class="snb-sub2">بسرعة وأمان</div></div><div class="snb-main"><span class="snb-txt">الشحن إلى دول الخليج خلال</span>'
                .'<span class="snb-pill">3 أيام عمل</span></div><i class="snb-div"></i><div class="snb-ico">'.$map.'</div></div>',
            '<div class="snb snb-3" aria-hidden="true"><div class="snb-side">'.$box.'</div><div class="snb-main"><span class="snb-t3">توصيل سريع وآمن لجميع الطلبات</span>'
                .'<span class="snb-s3">لداخل الكويت ودول الخليج</span></div><i class="snb-div"></i><div class="snb-ico">'.$shield.'</div></div>',
        ];

        return '<div class="snb-wrap" id="shipBar" role="region" aria-label="الشحن والتوصيل"><div class="snb-rot">'.implode('', $bars).'</div></div>'
            .'<script src="/js/ship-bar.js?v='.(@filemtime(public_path('js/ship-bar.js')) ?: 1).'" defer></script>';   // ?v= حتى لا يبقى الملف القديم في كاش المتصفح بعد التحديث
    }
}
