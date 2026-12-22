<?php

namespace App\Services;

use App\Services\Systempos\Inventory;
use App\Support\Has;
use Illuminate\Support\Facades\DB;

/**
 * «منتج خارجي»: منتج ليس من بضاعة المتجر — متاح للبيع فقط (المتجر، التطبيق، نقطة البيع).
 * يظهر في الطلبات والفواتير بسعره كاملاً، ولا يدخل: رأس المال، المبيعات والأرباح، الجرد، حركة المخزون، تنبيهات الكمية.
 *
 * - الكمية: stock_qty ثابتة = STOCK (متوفر للبيع) أو 0 (متوقف)، ولا تُخصم ولا تُرجع ولا تُسجَّل. هكذا تعمل كل فحوص
 *   التوفر في المتجر والتطبيق ونقطة البيع كما هي.
 * - وقت البيع تُحفظ is_external على سطر الطلب/الفاتورة، والتقارير تعتمد على السطر لا على المنتج
 *   (تحويل منتج عادي إلى خارجي لا يمس مبيعاته القديمة، والعكس).
 * - التقارير تطرح حصة الأسطر الخارجية من إجمالي الفاتورة (بعد توزيع الخصم). رسوم التوصيل وأجرته تبقى كما هي، وكذلك الآجل.
 */
class External
{
    public const STOCK = 9999;

    /** قبل «تحديث الآن» (الـ migration) كل شيء يعمل كما كان */
    public static function enabled(): bool
    {
        return Has::column('products', 'is_external') && Has::column('order_items', 'is_external')
            && (! Has::table('pos_sale_items') || Has::column('pos_sale_items', 'is_external'));
    }

    /** هل المنتج خارجي الآن؟ */
    public static function is(?int $productId): bool
    {
        return $productId && self::enabled() && (bool) DB::table('products')->where('id', $productId)->value('is_external');
    }

    /** هل منتج هذا الخيار خارجي الآن؟ */
    public static function variant(?int $variantId): bool
    {
        return $variantId && self::enabled() && DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('v.id', $variantId)->where('p.is_external', true)->exists();
    }

    /** الكمية المحفوظة لمنتج خارجي: متوفر أو متوقف */
    public static function qty($wanted): int
    {
        return (int) $wanted > 0 ? self::STOCK : 0;
    }

    /** متوفر أو متوقف لكل خيارات المنتج الخارجي (المقاسات والألوان) معاً — لا يفعل شيئاً لمنتج عادي */
    public static function setAvailable(int $productId, $wanted): void
    {
        if (self::is($productId)) {
            DB::table('product_variants')->where('product_id', $productId)->update(['stock_qty' => self::qty($wanted), 'updated_at' => now()]);
        }
    }

    /** أسماء المنتجات الخارجية من قائمة — لرفضها في المشتريات */
    public static function names(array $productIds): array
    {
        return self::enabled() ? DB::table('products')->whereIn('id', $productIds)->where('is_external', true)->pluck('name_ar')->all() : [];
    }

    /** عمود المنتج لقوائم select (صفر قبل الـ migration) */
    public static function col(string $alias = 'p')
    {
        return self::enabled() ? "{$alias}.is_external" : DB::raw('0 as is_external');
    }

    /**
     * تحويل منتج محفوظ بين عادي وخارجي (داخل معاملة وقبل حفظ بقية بياناته).
     * إلى خارجي: كميته الحقيقية تخرج من المخزون بحركة مسجّلة. إلى عادي: يبدأ من صفر ثم تُكتب الكمية الجديدة.
     */
    public static function convert(int $productId, bool $to): void
    {
        if (! self::enabled() || self::is($productId) === $to) {
            return;
        }
        $variants = DB::table('product_variants')->where('product_id', $productId)->lockForUpdate()->get(['id', 'stock_qty']);
        DB::table('product_variants')->where('product_id', $productId)->update(['stock_qty' => 0]);
        if ($to) {
            foreach ($variants as $v) {
                Inventory::log((int) $v->id, -(int) $v->stock_qty, 'dashboard', null, null, 'تحويل إلى منتج خارجي');
            }
        }
        DB::table('products')->where('id', $productId)->update(['is_external' => $to]);
    }

    // ===== استعلامات التقارير =====

    /** بنود المتجر فقط (بدون الخارجية) — $alias لجدول order_items أو pos_sale_items أو products */
    public static function own($q, string $alias)
    {
        return self::enabled() ? $q->where("{$alias}.is_external", false) : $q;
    }

    /** product_variants بدون منتجات خارجية (لاستعلام لا يضم جدول products) */
    public static function ownVariants($q, string $column = 'product_id')
    {
        return self::enabled() ? $q->whereNotIn($column, DB::table('products')->where('is_external', true)->select('id')) : $q;
    }

    /** شرط SQL: السطر ليس خارجياً */
    public static function ownLine(string $alias = 'i'): string
    {
        return self::enabled() ? "{$alias}.is_external = 0" : '1 = 1';
    }

    /** يضم مجاميع الأسطر الخارجية لكل طلب متجر (xo) */
    public static function joinOrders($q, string $o = 'o')
    {
        if (! self::enabled()) {
            return $q;
        }
        $sub = DB::table('order_items as xi')->whereIn('xi.order_id', DB::table('order_items')->where('is_external', true)->select('order_id'))
            ->groupBy('xi.order_id')->selectRaw('xi.order_id, SUM(CASE WHEN xi.is_external = 1 THEN xi.line_total ELSE 0 END) as g, MIN(xi.is_external) as allx');

        return $q->leftJoinSub($sub, 'xo', 'xo.order_id', '=', "{$o}.id");
    }

    /** مجموع الأسطر الخارجية في الطلب قبل الخصم */
    public static function orderLines(): string
    {
        return self::enabled() ? 'COALESCE(xo.g, 0)' : '0';
    }

    /**
     * ما يُطرح من إجمالي الطلب: المنتجات الخارجية بعد حصتها من الخصم. التوصيل يبقى محسوباً مع بضاعة المتجر،
     * والطلب الذي كله منتجات خارجية يُطرح كاملاً مع توصيله (لا يدخل أي تقرير).
     */
    public static function orderAmount(string $o = 'o'): string
    {
        return self::enabled() ? "(CASE WHEN xo.allx = 1 THEN {$o}.total ELSE COALESCE(xo.g * ({$o}.subtotal - {$o}.discount) / NULLIF({$o}.subtotal, 0), 0) END)" : '0';
    }

    /** 1 إذا كان في الطلب بضاعة من المتجر، و0 إذا كان كله منتجات خارجية */
    public static function orderCounts(): string
    {
        return self::enabled() ? '(1 - COALESCE(xo.allx, 0))' : '1';
    }

    /** يضم مجاميع الأسطر الخارجية لكل فاتورة محل (xs) */
    public static function joinSales($q, string $s = 's')
    {
        if (! self::enabled()) {
            return $q;
        }
        $sub = DB::table('pos_sale_items as xi')->whereIn('xi.sale_id', DB::table('pos_sale_items')->where('is_external', true)->select('sale_id'))
            ->groupBy('xi.sale_id')->selectRaw('xi.sale_id, SUM(CASE WHEN xi.is_external = 1 THEN xi.line_total ELSE 0 END) as g,
                SUM(CASE WHEN xi.is_external = 1 AND xi.qty > 0 THEN xi.line_total * (xi.qty - xi.returned_qty) / xi.qty ELSE 0 END) as n,
                SUM(CASE WHEN xi.is_external = 1 THEN xi.list_price * xi.qty ELSE 0 END) as l, MIN(xi.is_external) as allx');

        return $q->leftJoinSub($sub, 'xs', 'xs.sale_id', '=', "{$s}.id");
    }

    /** مجموع الأسطر الخارجية في الفاتورة قبل خصم الفاتورة */
    public static function saleLines(): string
    {
        return self::enabled() ? 'COALESCE(xs.g, 0)' : '0';
    }

    /** الأسطر الخارجية بالسعر الأصلي (قبل أي خصم) */
    public static function saleList(): string
    {
        return self::enabled() ? 'COALESCE(xs.l, 0)' : '0';
    }

    /** حصة المنتجات الخارجية من إجمالي الفاتورة وقت البيع (بدون التوصيل)، والفاتورة التي كلها خارجية: كل المبلغ مع توصيلها */
    public static function saleGross(string $s = 's'): string
    {
        return self::saleShare($s, 'g');
    }

    /** حصة المنتجات الخارجية بعد المرتجع */
    public static function saleAmount(string $s = 's'): string
    {
        return self::saleShare($s, 'n');
    }

    public static function saleCounts(): string
    {
        return self::enabled() ? '(1 - COALESCE(xs.allx, 0))' : '1';
    }

    private static function saleShare(string $s, string $col): string
    {
        if (! self::enabled()) {
            return '0';
        }
        $fee = Has::column('pos_sales', 'delivery_fee') ? "COALESCE({$s}.delivery_fee, 0)" : '0';

        $all = $col === 'n' ? "{$s}.total - {$s}.refunded" : "{$s}.total";

        return "(CASE WHEN xs.allx = 1 THEN {$all} ELSE COALESCE(xs.{$col} * ({$s}.total - {$fee}) / NULLIF({$s}.subtotal, 0), 0) END)";
    }
}
