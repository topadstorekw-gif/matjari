<?php

namespace App\Services;

use App\Http\Controllers\StoreCategoryController;

/**
 * بطاقة العلامة تحت اسم المنتج في صفحة المنتج بالمتجر، وشكلها app_control.brand_style_web (مستقل عن شكل التطبيق brand_style)
 * بنفس تصميم التطبيق (lib/widgets/brand_card.dart) — أي تغيير في الشكل يكون في الاثنين:
 * 0 شعار العلامة الأصلي في الصفحة، 1 صور من منتجاتها، 2 نظيف مع زر، 3 لون العلامة، 4 شريط منتجات.
 * الرسم من الخادم فقط (لا يعيده الجافاسكربت)، والتنسيق .bdc في style.css لكل تصاميم صفحة المنتج.
 */
class BrandCard
{
    /**
     * @param  array  $b  العلامة من StoreProductController::data مع brandCard() (بدون count = علامة مخفية: صفحتها لا تفتح)
     * @return array{html: string, pics: array}|null  pics = صور المنتجات بترتيب data-pic
     */
    public static function html(int $style, array $b): ?array
    {
        if ($style < 1 || $style > 4 || ! isset($b['count']) || empty($b['slug'])) {
            return null;
        }
        $name = (string) (($b['name_ar'] ?? '') ?: $b['name']);
        $count = StoreCategoryController::word((int) $b['count']);
        $href = '/b/'.rawurlencode((string) $b['slug']);
        $logo = '<span class="bdc-l">'.(! empty($b['logo']) ? '<img src="'.e(Catalog::thumb($b['logo']) ?: $b['logo']).'" alt="">'
            : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5 4.5 5.3v5.9c0 4.8 3.2 8.9 7.5 10.3 4.3-1.4 7.5-5.5 7.5-10.3V5.3L12 2.5Z"/><path d="m8.6 12 2.4 2.4 4.4-4.6"/></svg>').'</span>';
        $text = fn (string $sub) => '<span class="bdc-t"><b>'.e($name).'</b><small>'.$sub.'</small></span>';
        $arrow = '<svg class="bdc-a" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>';
        $products = array_values(array_filter($b['products'] ?? [], fn ($p) => ! empty($p['image'])));
        $pics = array_map(fn ($p) => ($p['thumb'] ?? null) ?: $p['image'], $products);
        // السطر الأخير في كل الأشكال (اعتمده المالك 30 ديسمبر)
        $say = 'تصفح جميع منتجات هذه العلامة التجارية';
        $go = '<span class="bdc-go"><span>'.$say.'</span>'.$arrow.'</span>';
        $a = fn (string $cls, string $in, string $attr = '') => '<a class="bdc '.$cls.'" href="'.e($href).'"'.$attr.'>'.$in.'</a><!--/bdc-->';

        if ($style === 1) {
            $pics = array_slice($pics, 0, 3);
            $k = count($pics);
            $tiles = '';
            foreach ($pics as $i => $_) {
                $tiles .= '<span class="bdc-p" data-pic="'.$i.'"></span>';
            }
            // المكان للاسم أولاً: صور أقل في البطاقة الضيقة (‎@container في style.css) والعدد الباقي يتبعها
            for ($n = $k; $n > 0; $n--) {
                $tiles .= $b['count'] > $n ? '<span class="bdc-n bdc-n'.$n.($n === $k ? ' bdc-max' : '').'"><bdi dir="ltr">+'.($b['count'] - $n).'</bdi></span>' : '';
            }

            return ['html' => $a('bdc-1', '<span class="bdc-in">'.$logo.$text($count).($k ? '<span class="bdc-ps" aria-hidden="true">'.$tiles.'</span>' : '').'</span>'.$go), 'pics' => $pics];
        }
        if ($style === 2) {
            return ['html' => $a('bdc-2', '<span class="bdc-in">'.$logo.$text($count).'<span class="bdc-btn">تسوّق العلامة</span></span>'.$go), 'pics' => []];
        }
        if ($style === 3) {
            [$bg, $fg, $ln] = self::colors((string) ($b['color'] ?? ''));

            return ['html' => $a('bdc-3', '<span class="bdc-in">'.$logo.$text($count).'</span><span class="bdc-go"><span>'.$say.'</span><span class="bdc-c">'.$arrow.'</span></span>', ' style="--bdc-bg:'.$bg.';--bdc-fg:'.$fg.';--bdc-ln:'.$ln.';--bdc-ar:'.($fg === '#ffffff' ? '#0f1111' : '#ffffff').'"'), 'pics' => []];
        }

        $items = '';
        foreach ($products as $i => $p) {
            $items .= '<a class="bdc-i" href="/p/'.e(rawurlencode((string) $p['slug'])).'"><span class="bdc-im" data-pic="'.$i.'"></span><span class="bdc-pn">'.e($p['name']).'</span>'
                .'<b class="bdc-pr'.($p['old'] !== null && $p['old'] > $p['price'] ? ' sale' : '').'">'.number_format((float) $p['price'], 3, '.', '').' د.ك</b></a>';
        }

        return ['html' => '<div class="bdc bdc-4"><a class="bdc-h" href="'.e($href).'">'.$logo.$text($count).'</a>'
            .($items !== '' ? '<div class="bdc-row">'.$items.'</div>' : '').'<a class="bdc-go" href="'.e($href).'"><span>'.$say.'</span>'.$arrow.'</a></div><!--/bdc-->', 'pics' => $pics];
    }

    /** لون العلامة، ولون الكلام الواضح فوقه: أبيض أو أسود (نفس BrandCard.colors في التطبيق)، وحد خفيف 18% بينهما */
    public static function colors(string $hex): array
    {
        $h = ltrim($hex, '#');
        $h = preg_match('/^[0-9a-f]{6}$/i', $h) ? strtolower($h) : '232f3e';
        [$r, $g, $b] = array_map(function ($c) {
            $c = hexdec($c) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split($h, 2));

        $fg = 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05) >= 4.5 ? 'ffffff' : '0f1111';
        $ln = implode('', array_map(fn ($x, $y) => sprintf('%02x', (int) round(hexdec($x) * 0.82 + hexdec($y) * 0.18)), str_split($h, 2), str_split($fg, 2)));

        return ['#'.$h, '#'.$fg, '#'.$ln];
    }
}
