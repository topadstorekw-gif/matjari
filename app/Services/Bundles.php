<?php

namespace App\Services;

use App\Support\Has;
use Illuminate\Support\Facades\DB;

/**
 * قسم «كمّل جهازك» في الرئيسية (home_sections.type=bundle، بدون migration): جهاز + كمالياته، ولكل كمالية سعر خاص أو خصم.
 * config {subtitle, main_id, require_main, items: [{id, mode none|price|amount|percent, value, active}]}
 * السعر الخاص يحسبه الخادم كخصم على السلة والطلب (Coupons::lines ← bundle)، فلا يحتاج أي تعديل في السلة ويعمل مع كل نسخ التطبيق:
 * - require_main=false: السعر الخاص يُطبَّق على كل قطعة من الكمالية ما دام القسم والكمالية مفعّلين.
 * - require_main=true: فقط إذا الجهاز في نفس السلة، وقطعة واحدة من كل كمالية لكل جهاز.
 */
class Bundles
{
    public const MODES = ['none' => 'السعر العادي', 'price' => 'سعر خاص', 'amount' => 'خصم مبلغ', 'percent' => 'خصم نسبة'];

    public const MAX_ITEMS = 12;

    public const TITLE = 'كمّل جهازك';

    public static function config(object $s): array
    {
        $c = json_decode($s->config ?? 'null', true);
        $c = is_array($c) ? $c : [];
        $main = (int) ($c['main_id'] ?? 0);
        $items = [];
        foreach ((array) ($c['items'] ?? []) as $i) {
            $id = (int) ($i['id'] ?? 0);
            if ($id && $id !== $main && ! isset($items[$id])) {
                $items[$id] = ['id' => $id, 'mode' => isset(self::MODES[$i['mode'] ?? '']) ? $i['mode'] : 'none', 'value' => (float) ($i['value'] ?? 0), 'active' => ($i['active'] ?? true) !== false];
            }
        }

        return ['subtitle' => (string) ($c['subtitle'] ?? ''), 'main_id' => $main, 'require_main' => ! empty($c['require_main']), 'items' => array_values($items)];
    }

    /** السعر الخاص للكمالية، أو null إذا بدون خصم (أو الخصم يجعلها مجانية أو أغلى: لا يُطبَّق) */
    public static function special(array $item, float $price): ?float
    {
        $v = (float) $item['value'];
        $p = match ($item['mode']) {
            'price' => $v,
            'amount' => $price - $v,
            'percent' => $price * (1 - $v / 100),
            default => $price,
        };
        $p = round($p, 3);

        return $v > 0 && $p > 0 && $p < round($price, 3) ? $p : null;
    }

    /** للمتجر والتطبيق: null إذا الجهاز مخفي أو لا توجد كماليات متوفرة */
    public static function publicData(object $s): ?array
    {
        $c = self::config($s);
        $on = array_values(array_filter($c['items'], fn ($i) => $i['active']));
        $cards = collect(ProductBlocks::cards(array_merge([$c['main_id']], array_column($on, 'id'))))->keyBy('id');
        $buyable = fn ($p) => $p['stock'] > 0 || $p['preorder'];
        $main = $cards[$c['main_id']] ?? null;
        if (! $main || ($c['require_main'] && ! $buyable($main))) {
            return null;
        }
        $items = [];
        foreach ($on as $i) {
            if (($p = $cards[$i['id']] ?? null) && $buyable($p)) {
                $items[] = $p + ['special' => self::special($i, $p['price'])];
            }
        }

        return $items ? ['type' => 'bundle', 'id' => $s->id, 'title' => $s->title ?: self::TITLE, 'subtitle' => $c['subtitle'],
            'require_main' => $c['require_main'], 'main' => $main, 'items' => $items] : null;
    }

    /** للوحة: الإعداد مع اسم وصورة وسعر كل منتج والسعر بعد الخصم */
    public static function admin(object $s): array
    {
        $c = self::config($s);
        $ids = array_filter(array_merge([$c['main_id']], array_column($c['items'], 'id')));
        $cards = collect(ProductBlocks::cards($ids))->keyBy('id');
        $rest = DB::table('products')->whereIn('id', array_diff($ids, $cards->keys()->all()) ?: [0])->pluck('name_ar', 'id');
        $row = fn (int $id) => ($p = $cards[$id] ?? null)
            ? ['id' => $id, 'name' => $p['name'], 'image' => $p['thumb'] ?: $p['image'], 'price' => $p['price'], 'stock' => $p['stock'], 'preorder' => $p['preorder'], 'hidden' => false]
            : (isset($rest[$id]) ? ['id' => $id, 'name' => $rest[$id], 'image' => null, 'price' => null, 'stock' => 0, 'preorder' => false, 'hidden' => true] : null);
        $items = [];
        foreach ($c['items'] as $i) {
            if ($r = $row($i['id'])) {   // المنتج المحذوف لا يظهر
                $items[] = $r + $i + ['special' => $r['price'] !== null ? self::special($i, $r['price']) : null];
            }
        }

        return ['subtitle' => $c['subtitle'], 'require_main' => $c['require_main'], 'main' => $c['main_id'] ? $row($c['main_id']) : null, 'items' => $items];
    }

    /**
     * خصم «كمّل جهازك» على سطور السلة (Coupons::lines)
     *
     * @return ?array{discount: float, title: string, units: array<int|string, int>} units = عدد القطع بالسعر الخاص لكل سطر (key)
     */
    public static function forLines(array $lines): ?array
    {
        if (! $lines || ! Has::table('home_sections')) {
            return null;
        }
        $by = [];   // نفس المنتج بأكثر من لون = أكثر من سطر
        foreach ($lines as $l) {
            $by[$l['product_id']][] = $l;
        }
        $best = [];
        foreach (DB::table('home_sections')->where('type', 'bundle')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get() as $s) {
            $c = self::config($s);
            if (! $c['main_id'] || ! DB::table('products')->where('id', $c['main_id'])->where('is_visible', true)->exists()) {
                continue;   // الجهاز مخفي = القسم لا يظهر للعميل فلا سعر خاص
            }
            $mains = array_sum(array_column($by[$c['main_id']] ?? [], 'qty'));
            foreach ($c['items'] as $i) {
                if (! $i['active'] || empty($by[$i['id']])) {
                    continue;
                }
                $left = $c['require_main'] ? $mains : PHP_INT_MAX;
                $units = [];
                $off = 0.0;
                $ls = array_map(fn ($l) => $l + ['save' => ($s2 = self::special($i, $l['price'])) === null ? 0 : $l['price'] - $s2], $by[$i['id']]);
                usort($ls, fn ($a, $b) => $b['save'] <=> $a['save']);   // قطعة لكل جهاز: الأوفر للعميل أولاً
                foreach ($ls as $l) {
                    if ($l['save'] > 0 && ($n = min($l['qty'], $left)) > 0) {
                        $units[$l['key'] ?? $l['product_id']] = $n;
                        $off += $l['save'] * $n;
                        $left -= $n;
                    }
                }
                $off = round($off, 3);
                // نفس الكمالية في أكثر من قسم: الأوفر للعميل فقط (لا يُجمع الخصمان)
                if ($off > 0 && $off > ($best[$i['id']]['off'] ?? 0)) {
                    $best[$i['id']] = ['off' => $off, 'units' => $units, 'title' => $s->title ?: self::TITLE];
                }
            }
        }

        return $best ? ['discount' => round(array_sum(array_column($best, 'off')), 3), 'title' => (string) reset($best)['title'],
            'units' => array_reduce($best, fn ($all, $b) => $all + $b['units'], [])] : null;
    }

    /** السطور بدون القطع التي أخذت السعر الخاص (الكوبون لا يُضاف فوقه على نفس القطعة) */
    public static function rest(array $lines, ?array $bundle): array
    {
        if (! $bundle) {
            return $lines;
        }
        $out = [];
        foreach ($lines as $l) {
            $q = $l['qty'] - ($bundle['units'][$l['key'] ?? $l['product_id']] ?? 0);
            if ($q > 0) {
                $out[] = ['qty' => $q, 'total' => round($l['price'] * $q, 3)] + $l;
            }
        }

        return $out;
    }

    /** بنفس شكل «العرض التلقائي» في رد cart/discount (تفهمه السلة وكل نسخ التطبيق) */
    public static function offer(array $bundle): array
    {
        return ['code' => null, 'auto' => true, 'title' => $bundle['title'], 'label' => 'خصم '.number_format($bundle['discount'], 3).' د.ك',
            'discount' => $bundle['discount'], 'free_shipping' => false];
    }
}
