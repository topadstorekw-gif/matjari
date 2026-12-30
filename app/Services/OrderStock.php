<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Exceptions\StockException;

/**
 * مخزون الطلبات: حجز الكمية عند الطلب وإرجاعها عند الإلغاء أو الحذف أو تعديل المنتجات
 * الطلب الملغي أو المسترجع لا يحجز مخزوناً
 */
class OrderStock
{
    public const INACTIVE = ['cancelled', 'refunded'];

    /** رقم الطلب الجاري تعديله (لسجل حركة المخزون في نقطة البيع)، اختياري */
    public static ?int $orderId = null;

    public static function holds(string $status): bool
    {
        return ! in_array($status, self::INACTIVE, true);
    }

    /** كميات طلب محفوظ (بدون منتجات الحجز المسبق التي لم تُخصم من المخزون) */
    public static function ofOrder(int $orderId): array
    {
        $cols = \App\Support\Has::column('order_items', 'preorder') ? ['variant_id', 'qty', 'preorder'] : ['variant_id', 'qty'];
        External::enabled() && $cols[] = 'is_external';

        return self::qtyByVariant(DB::table('order_items')->where('order_id', $orderId)->get($cols));
    }

    /** الكمية لكل نسخة منتج في قائمة منتجات الطلب: [variant_id => qty] — منتجات الحجز المسبق والمنتجات الخارجية لا تحجز مخزوناً */
    public static function qtyByVariant(iterable $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $i = (array) $i;
            if (! empty($i['variant_id']) && empty($i['preorder']) && empty($i['is_external'])) {
                $out[(int) $i['variant_id']] = ($out[(int) $i['variant_id']] ?? 0) + (int) $i['qty'];
            }
        }

        return $out;
    }

    /**
     * يطبّق الفرق بين كميتين: الموجب يُخصم من المخزون، والسالب يُرجع إليه
     * يرمي استثناء بأسماء المنتجات التي لا يكفي مخزونها (يجب أن يُستدعى داخل معاملة)
     *
     * @param  array<int,int>  $before  [variant_id => qty]
     * @param  array<int,int>  $after  [variant_id => qty]
     */
    public static function apply(array $before, array $after): void
    {
        // خيارات المنتج أُوقفت بعد هذا الطلب: كميته على صف المنتج الأساسي
        $home = fn (array $q) => collect($q)->reduce(function ($o, $n, $id) {
            $id = ProductOptions::home((int) $id);
            $o[$id] = ($o[$id] ?? 0) + $n;

            return $o;
        }, []);
        [$before, $after] = [$home($before), $home($after)];
        $ids = array_unique(array_merge(array_keys($before), array_keys($after)));
        if (! $ids) {
            return;
        }
        $variants = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereIn('v.id', $ids)->lockForUpdate()->get(['v.id', 'v.product_id', 'v.stock_qty', 'v.low_stock_threshold', 'p.name_ar', External::col(), ...(ProductOptions::enabled() ? ['v.option_key', 'v.name_ar as variant'] : [])])->keyBy('id');
        $variants->each(fn ($v) => ($v->option_key ?? null) !== null && $v->name_ar .= ' — '.$v->variant);
        $short = [];
        $restocked = [];
        $low = [];
        foreach ($ids as $id) {
            if (! empty($variants[$id]->is_external)) {
                continue;   // صار منتجاً خارجياً بعد هذا الطلب: لا مخزون له
            }
            $delta = ($after[$id] ?? 0) - ($before[$id] ?? 0);
            if ($delta > 0) {
                $v = $variants[$id] ?? null;
                if (! $v || $v->stock_qty < $delta) {
                    $short[] = ($v->name_ar ?? 'منتج').' (المتوفر '.($v->stock_qty ?? 0).')';

                    continue;
                }
                DB::table('product_variants')->where('id', $id)->decrement('stock_qty', $delta);
                \App\Services\Systempos\Inventory::log((int) $id, -$delta, 'order_change', 'order', self::$orderId);
                // تنبيه المخزون: نزلت الكمية إلى حد التنبيه أو نفدت (مرة واحدة عند عبور الحد)
                $left = $v->stock_qty - $delta;
                if ($left <= (int) $v->low_stock_threshold && $v->stock_qty > (int) $v->low_stock_threshold || ($left === 0 && $v->stock_qty > 0)) {
                    $low[($v->option_key ?? null) !== null ? 'v'.$id : $v->product_id] = ['pid' => $v->product_id, 'name' => $v->name_ar, 'left' => $left];
                }
            } elseif ($delta < 0 && isset($variants[$id])) {
                DB::table('product_variants')->where('id', $id)->increment('stock_qty', -$delta);
                \App\Services\Systempos\Inventory::log((int) $id, -$delta, 'order_change', 'order', self::$orderId);
                $restocked[] = $variants[$id]->product_id;
            }
        }
        if ($short) {
            throw new StockException('المخزون لا يكفي: '.implode('، ', $short));
        }
        foreach ($low as $l) {
            Apns::later('low_stock', $l['left'] === 0 ? '⛔ نفد المخزون' : '⚠️ مخزون منخفض',
                $l['name'].' — '.($l['left'] === 0 ? 'نفدت الكمية.' : "باقي {$l['left']} فقط."), ['product_id' => $l['pid'], 'stock' => $l['left']], null, ['owner', 'manager']);
        }
        // رجوع كمية لمنتج كان نافداً (إلغاء طلب أو حذفه): إشعار «أعلمني عند التوفر»
        if ($restocked) {
            StockAlerts::later($restocked);
        }
    }
}
