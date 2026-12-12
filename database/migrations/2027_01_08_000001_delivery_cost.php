<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أجرة التوصيل على المتجر (المندوب / شركة الشحن):
 * - orders.delivery_cost موجود من المرحلة 2 (يُضاف هنا إن لم يكن)
 * - pos_sales.delivery_fee (رسوم التوصيل على العميل، داخل total) و pos_sales.delivery_cost (أجرة المندوب، لا تظهر للعميل)
 * القيمة تُحفظ على الطلب وقت إنشائه، فتغيير الإعدادات يؤثر على الطلبات الجديدة فقط. NULL = غير محسوبة (الطلبات القديمة).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'delivery_cost')) {
            Schema::table('orders', fn (Blueprint $t) => $t->decimal('delivery_cost', 12, 3)->nullable()->after('shipping_fee'));
        }
        if (! Schema::hasColumn('pos_sales', 'delivery_fee')) {
            Schema::table('pos_sales', function (Blueprint $t) {
                $t->decimal('delivery_fee', 12, 3)->nullable()->after('rounding');
                $t->decimal('delivery_cost', 12, 3)->nullable()->after('delivery_fee');
            });
        }
    }

    public function down(): void
    {
        Schema::hasColumn('pos_sales', 'delivery_fee') && Schema::table('pos_sales', fn (Blueprint $t) => $t->dropColumn(['delivery_fee', 'delivery_cost']));
    }
};
