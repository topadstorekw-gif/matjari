<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - حذف قسم الصيانة نهائياً (جداول pos_repairs و pos_repair_logs وحركاتها المالية)
 * - فصل عملاء المحل والآجل (pos_customers) عن حسابات المتجر (customers): إلغاء أي ربط قديم
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('pos_repair_logs');
        Schema::dropIfExists('pos_repairs');
        if (Schema::hasTable('pos_ledger')) {
            DB::table('pos_ledger')->where('type', 'repair')->delete();
        }
        if (Schema::hasColumn('pos_customers', 'customer_id')) {
            DB::table('pos_customers')->whereNotNull('customer_id')->update(['customer_id' => null]);
        }
    }

    public function down(): void
    {
        // لا رجوع: الصيانة حُذفت من النظام
    }
};
