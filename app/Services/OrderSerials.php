<?php

namespace App\Services;

use App\Http\Controllers\OrderController;
use App\Services\Systempos\Sales;
use App\Support\Has;
use Illuminate\Support\Facades\DB;

/**
 * IMEI / السيريال في طلبات المتجر ↔ pos_serials:
 * الرقم المكتوب في طلب (غير ملغي/مسترجع) يصير «مباع» مربوطاً بالطلب (order_id) — فاتورة الشراء تعرض «مباع ← طلب #…».
 * الرقم الممسوح من الطلب، أو طلب ملغي/مسترجع/محذوف: يرجع «في المخزون» لو من فاتورة شراء، وإلا يُحذف (Sales::releaseSerials).
 */
class OrderSerials
{
    public static function ready(): bool
    {
        return Has::table('pos_serials') && Has::column('pos_serials', 'order_id') && Has::column('order_items', 'serials');
    }

    /** يطابق أرقام pos_serials مع أرقام الطلب وحالته */
    public static function sync(int $orderId): void
    {
        if (! self::ready()) {
            return;
        }
        $o = DB::table('orders')->find($orderId);
        $want = [];
        if ($o && ! in_array($o->status, ['cancelled', 'refunded'], true)) {
            $items = DB::table('order_items')->where('order_id', $orderId)->whereNotNull('product_id')->whereNotNull('serials')
                ->get(['product_id', 'variant_id', 'serials', 'warranty_months']);
            foreach ($items as $i) {
                $w = OrderController::itemWarranty($o, $i);
                foreach ($w['serials'] as $s) {
                    $want[$i->product_id.'|'.$s] = ['product_id' => (int) $i->product_id, 'variant_id' => $i->variant_id, 'serial' => $s, 'until' => $w['warranty_until']];
                }
            }
        }
        $drop = DB::table('pos_serials')->where('order_id', $orderId)->get(['id', 'product_id', 'serial'])
            ->reject(fn ($r) => isset($want[$r->product_id.'|'.$r->serial]))->pluck('id')->all();
        if ($drop) {
            Sales::releaseSerials(DB::table('pos_serials')->whereIn('id', $drop));
        }
        foreach ($want as $w) {
            // يقبل أي رقم (مثل البيع في المحل): المسجّل على فاتورة/طلب آخر ينتقل لهذا الطلب
            DB::table('pos_serials')->updateOrInsert(['product_id' => $w['product_id'], 'serial' => $w['serial']], [
                'variant_id' => $w['variant_id'], 'status' => 'sold', 'sale_id' => null, 'order_id' => $orderId,
                'sold_at' => $o->created_at, 'warranty_until' => $w['until'], 'updated_at' => now(),
                'created_at' => DB::raw('COALESCE(created_at, NOW())'),
            ]);
        }
    }

    /** قبل حذف الطلب: أرقامه ترجع للمخزون أو تُحذف */
    public static function release(int $orderId): void
    {
        if (self::ready()) {
            Sales::releaseSerials(DB::table('pos_serials')->where('order_id', $orderId));
        }
    }
}
