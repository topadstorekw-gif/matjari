<?php

namespace App\Services;

use App\Support\Has;
use Illuminate\Support\Facades\DB;

/**
 * الحجز المسبق: عند دخول كمية لمنتج (شراء، تعديل الكمية، مرتجع، إلغاء طلب…) تُخصم تلقائياً للطلبات المحجوزة المفتوحة،
 * الأقدم أولاً. السطر الذي اكتمل يصير عادياً (preorder=false) فيُرجع مخزونه عند إلغاء الطلب مثل أي منتج.
 * الطلب الأقدم الذي لا تكفيه الكمية ينتظر (لا يُتخطى لطلب أحدث). الطلبات المشحونة/المكتملة لا تُلمس.
 */
class Preorders
{
    public const OPEN = ['new', 'processing', 'on_hold'];

    /** يُستدعى من Inventory::log عند زيادة الكمية — يعمل بعد حفظ المعاملة الحالية حتى تكتمل كل تغييراتها أولاً */
    public static function later(int $variantId): void
    {
        if (! Has::column('order_items', 'preorder')) {
            return;
        }
        DB::afterCommit(fn () => self::fill($variantId));
    }

    public static function fill(int $variantId): void
    {
        DB::transaction(function () use ($variantId) {
            $v = DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->first(['id', 'stock_qty', 'cost']);
            if (! $v || (int) $v->stock_qty <= 0) {
                return;
            }
            $lines = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
                ->where('i.variant_id', $variantId)->where('i.preorder', true)->whereIn('o.status', self::OPEN)
                ->orderBy('o.created_at')->orderBy('o.id')->orderBy('i.id')->lockForUpdate()
                ->get(['i.id', 'i.order_id', 'i.qty', 'o.order_number']);
            $left = (int) $v->stock_qty;
            foreach ($lines as $l) {
                if ((int) $l->qty > $left) {
                    break;
                }
                $left -= (int) $l->qty;
                DB::table('product_variants')->where('id', $variantId)->decrement('stock_qty', (int) $l->qty);
                DB::table('order_items')->where('id', $l->id)->update(['preorder' => false] + ($v->cost !== null && Has::column('order_items', 'unit_cost') ? ['unit_cost' => $v->cost] : []));
                \App\Services\Systempos\Inventory::log($variantId, -(int) $l->qty, 'preorder', 'order', (int) $l->order_id, 'حجز مسبق ← طلب #'.$l->order_number);
            }
        });
    }
}
