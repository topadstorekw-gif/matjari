<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// معلومات الشحن: شركة الشحن (أو المندوب) ورقم التتبع ورابطه
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            if (! Schema::hasColumn('orders', 'shipping_carrier')) {
                $t->string('shipping_carrier', 20)->nullable()->after('shipped_at');
                $t->string('shipping_carrier_name', 60)->nullable()->after('shipping_carrier');
                $t->string('tracking_number', 80)->nullable()->after('shipping_carrier_name');
                $t->string('tracking_url', 500)->nullable()->after('tracking_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropColumn(['shipping_carrier', 'shipping_carrier_name', 'tracking_number', 'tracking_url']);
        });
    }
};
