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

    public static function holds(string $status): bool
    {
        return ! in_array($status, self::INACTIVE, true);
    }

    /** الكمية لكل نسخة منتج في قائمة منتجات الطلب: [variant_id => qty] */
    public static function qtyByVariant(iterable $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $i = (array) $i;
            if (! empty($i['variant_id'])) {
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
        $ids = array_unique(array_merge(array_keys($before), array_keys($after)));
        if (! $ids) {
            return;
        }
        $variants = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereIn('v.id', $ids)->lockForUpdate()->get(['v.id', 'v.product_id', 'v.stock_qty', 'p.name_ar'])->keyBy('id');
        $short = [];
        $restocked = [];
        foreach ($ids as $id) {
            $delta = ($after[$id] ?? 0) - ($before[$id] ?? 0);
            if ($delta > 0) {
                $v = $variants[$id] ?? null;
                if (! $v || $v->stock_qty < $delta) {
                    $short[] = ($v->name_ar ?? 'منتج').' (المتوفر '.($v->stock_qty ?? 0).')';

                    continue;
                }
                DB::table('product_variants')->where('id', $id)->decrement('stock_qty', $delta);
            } elseif ($delta < 0 && isset($variants[$id])) {
                DB::table('product_variants')->where('id', $id)->increment('stock_qty', -$delta);
                $restocked[] = $variants[$id]->product_id;
            }
        }
        if ($short) {
            throw new StockException('المخزون لا يكفي: '.implode('، ', $short));
        }
        // رجوع كمية لمنتج كان نافداً (إلغاء طلب أو حذفه): إشعار «أعلمني عند التوفر»
        if ($restocked) {
            StockAlerts::later($restocked);
        }
    }
}
