<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * الطلبات الحقيقية:
 * - حالة جديدة «معلّق» (on_hold) للطلبات
 * - كوبونات المتجر التجريبية (SALE10 / WELCOME5 / FREESHIP) تُحفظ في قاعدة البيانات ليتحقق منها الخادم عند الطلب
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE orders MODIFY status ENUM('new','processing','on_hold','shipped','completed','cancelled','refunded') NOT NULL DEFAULT 'new'");
        }
        if (! DB::table('coupons')->exists()) {
            $now = now();
            DB::table('coupons')->insert([
                ['code' => 'SALE10', 'type' => 'percent', 'value' => 10, 'min_order' => 0, 'max_discount' => 20, 'per_customer_limit' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
                ['code' => 'WELCOME5', 'type' => 'fixed', 'value' => 5, 'min_order' => 20, 'max_discount' => null, 'per_customer_limit' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
                ['code' => 'FREESHIP', 'type' => 'free_shipping', 'value' => 0, 'min_order' => 0, 'max_discount' => null, 'per_customer_limit' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::table('orders')->where('status', 'on_hold')->update(['status' => 'new']);
            DB::statement("ALTER TABLE orders MODIFY status ENUM('new','processing','shipped','completed','cancelled','refunded') NOT NULL DEFAULT 'new'");
        }
    }
};
