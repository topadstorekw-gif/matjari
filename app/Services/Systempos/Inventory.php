<?php

namespace App\Services\Systempos;

use Illuminate\Support\Facades\DB;

/**
 * نقطة البيع (SYSTEMPOS): المخزون الموحّد للمحل والموقع والتطبيق
 * - كل تغيير في الكمية يُسجَّل في pos_stock_movements (حركة المخزون، ميزة 14)
 * - product_variants.cost = متوسط التكلفة المرجّح (ميزة 13)
 * - تغيّر السعر/التكلفة يُسجَّل في pos_price_log (ميزة 163)
 * الكمية الحقيقية دائماً في product_variants.stock_qty (نفس عمود المتجر)، والحركات سجل لها.
 */
class Inventory
{
    public const TYPES = [
        'purchase' => 'فاتورة شراء',
        'purchase_cancel' => 'إلغاء فاتورة شراء',
        'online_order' => 'طلب أونلاين',
        'preorder' => 'حجز مسبق (طلب أونلاين)',
        'order_change' => 'تعديل/إلغاء طلب',
        'count' => 'جرد',
        'opening' => 'جرد افتتاحي',
        'manual' => 'تعديل يدوي',
        'deleted' => 'حذف منتج',
        'dashboard' => 'تعديل من لوحة التحكم',
        'app' => 'تعديل من تطبيق الإدارة',
        'new' => 'منتج جديد',
        'pos_sale' => 'بيع في المحل',
        'pos_void' => 'إلغاء فاتورة محل',
        'pos_return' => 'مرتجع محل',
        'damaged' => 'تالف (مرتجع)',
        'reserve' => 'حجز لعميل',
        'unreserve' => 'إلغاء حجز',
        'serial' => 'سيريال',
    ];

    private static ?bool $ready = null;

    private static ?bool $complete = null;

    /** آخر جدول أُضيف في آخر مرحلة: إذا وُجد فكل migrations نقطة البيع شُغّلت */
    public const LATEST = 'pos_serials';

    /** هل جداول نقطة البيع موجودة؟ (قبل «تحديث الآن» على السيرفر لا تكون موجودة) */
    public static function ready(): bool
    {
        return self::$ready ??= \App\Support\Has::table('pos_stock_movements');
    }

    public static function resetReady(): void
    {
        self::$ready = null;
        self::$complete = null;
    }

    /** هل شُغّلت كل migrations نقطة البيع (كل المراحل)؟ */
    public static function complete(): bool
    {
        return self::$complete ??= self::ready() && \App\Support\Has::table(self::LATEST);
    }

    /** يسجّل حركة تمت فعلاً على المخزون (الكمية بعد الحركة تُقرأ من القاعدة) */
    public static function log(int $variantId, int $change, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null, ?float $unitCost = null, ?int $adminId = null): void
    {
        if (\App\Services\External::variant($variantId)) {
            return;   // منتج خارجي: لا حركة مخزون له
        }
        if ($change > 0 && $type !== 'preorder') {
            \App\Services\Preorders::later($variantId);   // كمية دخلت ← تُخصم للطلبات المحجوزة مسبقاً
        }
        if ($change === 0 || ! self::ready()) {
            return;
        }
        $v = DB::table('product_variants')->where('id', $variantId)->first(['product_id', 'stock_qty', 'cost']);
        if (! $v) {
            return;
        }
        DB::table('pos_stock_movements')->insert([
            'product_id' => $v->product_id, 'variant_id' => $variantId, 'type' => $type,
            'qty_change' => $change, 'qty_after' => (int) $v->stock_qty,
            'unit_cost' => $unitCost ?? ($v->cost !== null ? (float) $v->cost : null),
            'ref_type' => $refType, 'ref_id' => $refId, 'note' => $note ? mb_substr($note, 0, 300) : null,
            'admin_id' => $adminId ?? self::adminId(), 'created_at' => now(),
        ]);
    }

    /** يسجّل عدة تغييرات [variant_id => change] */
    public static function logMany(array $changes, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null): void
    {
        foreach ($changes as $vid => $c) {
            self::log((int) $vid, (int) $c, $type, $refType, $refId, $note);
        }
    }

    /**
     * يضيف كمية بتكلفة (شراء/جرد افتتاحي) ويحدّث متوسط التكلفة المرجّح:
     * التكلفة الجديدة = (الكمية الحالية × التكلفة الحالية + الكمية الواردة × تكلفتها) ÷ المجموع
     * يجب أن يُستدعى داخل معاملة.
     */
    public static function receive(int $variantId, int $qty, float $unitCost, string $type, ?string $refType, ?int $refId, ?string $note = null): void
    {
        $v = DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->first(['id', 'product_id', 'stock_qty', 'cost']);
        if (! $v || $qty <= 0 || \App\Services\External::is((int) $v->product_id)) {
            return;
        }
        $old = max(0, (int) $v->stock_qty);
        $oldCost = $v->cost !== null ? (float) $v->cost : null;
        $newCost = ($old > 0 && $oldCost !== null) ? (($old * $oldCost) + ($qty * $unitCost)) / ($old + $qty) : $unitCost;
        $newCost = round($newCost, 3);
        DB::table('product_variants')->where('id', $variantId)->update([
            'stock_qty' => min($old + $qty, 1000000), 'cost' => $newCost, 'updated_at' => now(),
        ]);
        self::priceChanged((int) $v->product_id, $variantId, 'cost', $oldCost, $newCost, match ($type) { 'opening' => 'count', 'new' => 'systempos', default => 'purchase' });
        self::log($variantId, $qty, $type, $refType, $refId, $note, $unitCost);
        \App\Services\StockAlerts::later([(int) $v->product_id]);
    }

    /**
     * يضبط الكمية على رقم محدد (جرد/تعديل يدوي) ويسجّل الفرق. يجب أن يُستدعى داخل معاملة.
     * يرجع الفرق (موجب = زيادة).
     */
    public static function setQty(int $variantId, int $qty, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null): int
    {
        $v = DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->first(['product_id', 'stock_qty']);
        if (! $v) {
            return 0;
        }
        $qty = max(0, min($qty, 1000000));
        if (\App\Services\External::is((int) $v->product_id)) {
            $qty = \App\Services\External::qty($qty);   // متوفر / متوقف فقط
        }
        $diff = $qty - (int) $v->stock_qty;
        if ($diff !== 0) {
            DB::table('product_variants')->where('id', $variantId)->update(['stock_qty' => $qty, 'updated_at' => now()]);
            self::log($variantId, $diff, $type, $refType, $refId, $note);
            if ($diff > 0) {
                \App\Services\StockAlerts::later([(int) $v->product_id]);
            }
        }

        return $diff;
    }

    /** سجل تغيّر السعر والتكلفة (ميزة 163) */
    public static function priceChanged(int $productId, int $variantId, string $field, ?float $old, ?float $new, string $source): void
    {
        if (! self::ready()) {
            return;
        }
        $o = $old === null ? null : round($old, 3);
        $n = $new === null ? null : round($new, 3);
        if ($o === $n) {
            return;
        }
        DB::table('pos_price_log')->insert([
            'product_id' => $productId, 'variant_id' => $variantId, 'field' => $field,
            'old_value' => $o, 'new_value' => $n, 'source' => $source, 'admin_id' => self::adminId(), 'created_at' => now(),
        ]);
    }

    /** يقارن صف المتغير قبل/بعد ويسجّل تغيّر السعر والتكلفة والكمية (للتعديلات من لوحة التحكم) */
    public static function compareVariant(?object $before, int $variantId, string $source, string $moveType): void
    {
        if (! self::ready()) {
            return;
        }
        $after = DB::table('product_variants')->find($variantId);
        if (! $after) {
            return;
        }
        $pid = (int) $after->product_id;
        if (! $before) {
            if ((int) $after->stock_qty > 0) {
                self::log($variantId, (int) $after->stock_qty, 'new');
            }

            return;
        }
        $f = fn ($x) => $x === null ? null : (float) $x;
        self::priceChanged($pid, $variantId, 'price', $f($before->price), $f($after->price), $source);
        self::priceChanged($pid, $variantId, 'compare', $f($before->compare_at_price), $f($after->compare_at_price), $source);
        self::priceChanged($pid, $variantId, 'cost', $f($before->cost), $f($after->cost), $source);
        $diff = (int) $after->stock_qty - (int) $before->stock_qty;
        if ($diff !== 0) {
            self::log($variantId, $diff, $moveType);
        }
    }

    /** تكلفة القطعة وقت الطلب الأونلاين (159): تُحفظ من متوسط التكلفة الحالي حتى لا تتغير أرباحه لاحقاً */
    public static function snapshotOrderCost(int $orderId): void
    {
        if (! self::ready() || ! \App\Support\Has::column('order_items', 'unit_cost')) {
            return;
        }
        DB::statement('UPDATE order_items i JOIN product_variants v ON v.id = i.variant_id SET i.unit_cost = v.cost WHERE i.order_id = ? AND i.unit_cost IS NULL AND '.\App\Services\External::ownLine('i'), [$orderId]);
    }

    /** قيمة المخزون (ميزة 17): الكمية × متوسط التكلفة، بدون الخدمات والمنتجات الخارجية */
    public static function value(): array
    {
        $q = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.stock_qty', '>', 0);
        if (\App\Support\Has::column('products', 'is_service')) {
            $q->where('p.is_service', false);
        }
        \App\Services\External::own($q, 'p');
        $row = (clone $q)->selectRaw('COALESCE(SUM(v.stock_qty * COALESCE(v.cost,0)),0) as cost_value, COALESCE(SUM(v.stock_qty * v.price),0) as retail_value, COALESCE(SUM(v.stock_qty),0) as units, COUNT(*) as items')->first();
        $noCost = (clone $q)->whereNull('v.cost')->count();

        return [
            'cost_value' => round((float) $row->cost_value, 3),
            'retail_value' => round((float) $row->retail_value, 3),
            'expected_profit' => round((float) $row->retail_value - (float) $row->cost_value, 3),
            'units' => (int) $row->units,
            'items' => (int) $row->items,
            'missing_cost' => $noCost,
        ];
    }

    /** رقم تسلسلي مثل PO-000001 */
    public static function number(string $table, string $prefix, int $id): string
    {
        return $prefix.'-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    public static function adminId(): ?int
    {
        try {
            return auth('admin')->id();
        } catch (\Throwable) {
            return null;
        }
    }
}
