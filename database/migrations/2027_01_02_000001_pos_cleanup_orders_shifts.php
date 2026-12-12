<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تنظيف نقطة البيع بطلب المالك: حذف الاستلام والتوصيل، التوصيل، المناديب، عروض الأسعار، الحجوزات، تغيير الأسعار بالجملة،
 * ملصقات الرف، الوردية والدرج، الحسابات والفلوس (الصفحة)، تقرير نهاية اليوم (Z).
 * - الطلبات المفتوحة (حجز/استلام لاحقاً/توصيل/طلب خاص) تُلغى وترجع قطعها للمخزون، وعروض الأسعار تُحذف
 * - الطلبات المسلّمة تبقى فواتير بيع عادية
 * - تُحذف الجداول والأعمدة الخاصة بها
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('pos_sales', 'pickup_status')) {
            // عروض الأسعار
            $quotes = DB::table('pos_sales')->where('kind', 'quote')->pluck('id');
            DB::table('pos_sale_items')->whereIn('sale_id', $quotes)->delete();
            DB::table('pos_sales')->whereIn('id', $quotes)->delete();

            // الطلبات المفتوحة: القطع المحجوزة ترجع للمخزون
            foreach (DB::table('pos_sales')->where('status', 'open')->get(['id', 'kind', 'number']) as $s) {
                if (in_array($s->kind, ['reserve', 'later', 'delivery'], true)) {
                    foreach (DB::table('pos_sale_items')->where('sale_id', $s->id)->whereNotNull('variant_id')->where('is_service', false)->get() as $i) {
                        DB::table('product_variants')->where('id', $i->variant_id)->increment('stock_qty', (int) $i->qty);
                        DB::table('pos_stock_movements')->insert([
                            'variant_id' => $i->variant_id, 'product_id' => $i->product_id, 'type' => 'unreserve', 'qty_change' => (int) $i->qty,
                            'qty_after' => (int) DB::table('product_variants')->where('id', $i->variant_id)->value('stock_qty'),
                            'ref_type' => 'sale', 'ref_id' => $s->id, 'note' => 'إلغاء الحجز '.$s->number.' (حُذف من النظام)', 'created_at' => now(),
                        ]);
                    }
                }
                DB::table('pos_sales')->where('id', $s->id)->update(['status' => 'void', 'void_reason' => 'حُذف نظام الحجز والتوصيل', 'voided_at' => now(), 'updated_at' => now()]);
            }
            DB::table('pos_sales')->where('kind', '!=', 'sale')->update(['kind' => 'sale']);
        }
        if (Schema::hasColumn('pos_sale_payments', 'method')) {
            DB::table('pos_sale_payments')->where('method', 'courier')->update(['method' => 'cash']);
        }

        // التوصيل والمناديب
        if (Schema::hasColumn('pos_sale_payments', 'settlement_id')) {
            Schema::table('pos_sale_payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('settlement_id'));
        }
        Schema::dropIfExists('pos_courier_settlements');
        if (Schema::hasColumn('pos_sales', 'courier_id')) {
            Schema::table('pos_sales', fn (Blueprint $t) => $t->dropConstrainedForeignId('courier_id'));
        }
        Schema::dropIfExists('pos_couriers');
        $cols = array_values(array_filter(['due_date', 'pickup_status', 'delivery', 'delivery_fee', 'ready_at', 'delivered_at', 'out_at', 'proof'],
            fn ($c) => Schema::hasColumn('pos_sales', $c)));
        if ($cols) {
            Schema::table('pos_sales', fn (Blueprint $t) => $t->dropColumn($cols));
        }
        if (Schema::hasColumn('orders', 'pickup_ready_at')) {
            Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('pickup_ready_at'));
        }
        // الحجوزات وتغيير الأسعار بالجملة
        if (Schema::hasColumn('product_variants', 'reserved_qty')) {
            Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('reserved_qty'));
        }
        Schema::dropIfExists('pos_price_batches');

        // الورديات
        foreach (['pos_sale_payments', 'pos_sales'] as $tbl) {
            if (Schema::hasColumn($tbl, 'shift_id')) {
                Schema::table($tbl, fn (Blueprint $t) => $t->dropConstrainedForeignId('shift_id'));
            }
        }
        Schema::dropIfExists('pos_shifts');
    }

    public function down(): void
    {
        // لا رجوع: هذه الأقسام حُذفت من النظام
    }
};
