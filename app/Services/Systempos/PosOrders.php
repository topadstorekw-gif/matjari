<?php

namespace App\Services\Systempos;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * فواتير نقطة البيع داخل قائمة «الطلبات» في لوحة التحكم (مع طلبات المتجر)
 * الحالة تُحوَّل لحالات الطلبات: مفتوحة ← قيد التجهيز، مكتملة ← مكتمل، ملغاة ← ملغي، مُرجعة بالكامل ← مسترجع
 * عروض الأسعار والفواتير المعلّقة لا تظهر هنا (لها صفحاتها في نقطة البيع)
 */
class PosOrders
{
    public const STATUS_SQL = "CASE WHEN s.status = 'open' THEN 'processing' WHEN s.status = 'void' THEN 'cancelled'
        WHEN s.refunded > 0 AND s.refunded >= s.total THEN 'refunded' ELSE 'completed' END";

    public static function query(string $q = '', string $status = ''): Builder
    {
        $digits = preg_replace('/\D/', '', $q);
        $like = '%'.addcslashes($q, '%_\\').'%';

        return DB::table('pos_sales as s')
            ->whereIn('s.status', ['open', 'completed', 'void'])->where('s.kind', '!=', 'quote')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('s.number', 'like', $like)->orWhere('s.customer_name', 'like', $like)
                ->when(strlen($digits) >= 3, fn ($y) => $y->orWhere('s.customer_phone', 'like', "%$digits%"))))
            ->when($status !== '', fn ($w) => $w->whereRaw(self::STATUS_SQL.' = ?', [$status]));
    }

    /** عدد الفواتير لكل حالة (لتبويبات الطلبات) */
    public static function counts(): array
    {
        return self::query()->selectRaw(self::STATUS_SQL.' as st, COUNT(*) as n')->groupBy('st')->pluck('n', 'st')->map(fn ($n) => (int) $n)->all();
    }

    /** صفوف بنفس شكل قائمة الطلبات، مفهرسة برقم الفاتورة */
    public static function rows(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $sales = DB::table('pos_sales as s')->whereIn('s.id', $ids)
            ->get(['s.*', DB::raw(self::STATUS_SQL.' as st')]);
        $items = DB::table('pos_sale_items')->whereIn('sale_id', $ids)->orderBy('id')->get(['sale_id', 'product_id', 'name', 'qty'])->groupBy('sale_id');
        $images = DB::table('product_images')->whereIn('product_id', $items->flatten()->pluck('product_id')->filter()->unique())
            ->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url'])->groupBy('product_id');
        $labels = \App\Http\Controllers\CustomerAccountController::STATUS;
        $out = [];
        foreach ($sales as $s) {
            $its = $items[$s->id] ?? collect();
            $first = $its->first();
            $left = round(max(0, (float) $s->total - (float) $s->paid), 3);
            $out[$s->id] = [
                'id' => (int) $s->id, 'number' => $s->number, 'kind' => 'pos',
                'pos_kind' => $s->kind, 'pos_kind_label' => $s->kind === 'sale' ? null : (Sales::KINDS[$s->kind] ?? $s->kind),
                'customer' => $s->customer_name ?: 'عميل المحل', 'phone' => $s->customer_phone, 'email' => null, 'customer_id' => null,
                'country' => null, 'status' => $s->st, 'status_ar' => $labels[$s->st] ?? $s->st,
                'payment_method' => null, 'payment_status' => $left > 0 && $s->status !== 'void' ? 'partial' : 'paid', 'left' => $left,
                'total' => (float) $s->total, 'created_at' => $s->completed_at ?? $s->created_at,
                'count' => (int) $its->sum('qty'), 'first' => $first->name ?? '', 'more' => max(0, $its->count() - 1),
                'image' => $first && $first->product_id ? optional(($images[$first->product_id] ?? collect())->first())->url : null,
                'source' => 'pos', 'channel' => 'pos', 'channel_label' => 'نقطة البيع',
            ];
        }

        return $out;
    }
}
