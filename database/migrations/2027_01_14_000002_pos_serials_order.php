<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IMEI / السيريال المباع في طلب أونلاين: pos_serials.order_id (رقم «مباع» مرتبط بطلب المتجر بدل فاتورة المحل)
 * — انظر App\Services\OrderSerials
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pos_serials') && ! Schema::hasColumn('pos_serials', 'order_id')) {
            Schema::table('pos_serials', function (Blueprint $t) {
                $t->unsignedBigInteger('order_id')->nullable()->after('sale_id');
                $t->index('order_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pos_serials') && Schema::hasColumn('pos_serials', 'order_id')) {
            Schema::table('pos_serials', function (Blueprint $t) {
                $t->dropIndex(['order_id']);
                $t->dropColumn('order_id');
            });
        }
    }
};
