<?php

namespace App\Services;

use App\Support\Has;

/**
 * محتوى تبويب «المواصفات» في تصميم صفحة المنتج «عصري» (Site::PRODUCT_STYLES modern) — products.spec_design:
 * {title, subtitle, image, chips: [{icon, title, text}] (حتى 3), cards: [{icon, title, text}] (حتى 2), side: {image, title, text}}
 * كله اختياري: بدون محتوى يظهر جدول المواصفات بجانب صورة المنتج.
 */
class SpecDesign
{
    /** الأيقونات المتاحة (نفس الأسماء في public/js/product-modern.js و dashboard-products.js) */
    public const ICONS = ['bolt', 'chip', 'usb', 'shield', 'battery', 'truck', 'star', 'check', 'wifi', 'bluetooth', 'screen', 'sound', 'camera', 'clock', 'heart', 'box'];

    public static function enabled(): bool
    {
        return Has::column('products', 'spec_design');
    }

    public static function decode(?string $json): ?array
    {
        $d = json_decode((string) $json, true);

        return is_array($d) ? $d : null;
    }

    /** تنظيف المدخل: نصوص بطول محدود، أيقونات من القائمة، صور من المكتبة أو https فقط — null إذا لا يوجد محتوى */
    public static function clean(mixed $in): ?array
    {
        if (! is_array($in)) {
            return null;
        }
        $t = fn ($v, $n) => mb_substr(trim(preg_replace('/\s+/u', ' ', is_scalar($v) ? (string) $v : '')), 0, $n);
        $icon = fn ($v) => in_array($v, self::ICONS, true) ? $v : 'check';
        $items = function ($list, $max, $tn, $xn) use ($t, $icon) {
            $out = [];
            foreach (array_slice(is_array($list) ? array_values($list) : [], 0, $max) as $c) {
                $c = is_array($c) ? $c : [];
                $row = ['icon' => $icon($c['icon'] ?? null), 'title' => $t($c['title'] ?? '', $tn), 'text' => $t($c['text'] ?? '', $xn)];
                if ($row['title'] !== '' || $row['text'] !== '') {
                    $out[] = $row;
                }
            }

            return $out;
        };
        $side = is_array($in['side'] ?? null) ? $in['side'] : [];
        $d = [
            'title' => $t($in['title'] ?? '', 40),
            'subtitle' => $t($in['subtitle'] ?? '', 60),
            'image' => SuperProduct::url($in['image'] ?? null),
            'chips' => $items($in['chips'] ?? [], 3, 24, 30),
            'cards' => $items($in['cards'] ?? [], 2, 40, 120),
            'side' => ['image' => SuperProduct::url($side['image'] ?? null), 'title' => $t($side['title'] ?? '', 40), 'text' => $t($side['text'] ?? '', 140)],
        ];
        $empty = $d['title'] === '' && $d['subtitle'] === '' && ! $d['image'] && ! $d['chips'] && ! $d['cards']
            && ! $d['side']['image'] && $d['side']['title'] === '' && $d['side']['text'] === '';

        return $empty ? null : $d;
    }
}
