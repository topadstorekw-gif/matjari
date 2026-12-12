<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** عنوان التوصيل لعملاء المحل + نسخة منه على الفاتورة */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pos_customers', 'address')) {
            Schema::table('pos_customers', fn (Blueprint $t) => $t->string('address', 500)->nullable()->after('email'));
        }
        if (! Schema::hasColumn('pos_sales', 'customer_address')) {
            Schema::table('pos_sales', fn (Blueprint $t) => $t->string('customer_address', 500)->nullable()->after('customer_phone'));
        }
    }

    public function down(): void
    {
        Schema::hasColumn('pos_sales', 'customer_address') && Schema::table('pos_sales', fn (Blueprint $t) => $t->dropColumn('customer_address'));
        Schema::hasColumn('pos_customers', 'address') && Schema::table('pos_customers', fn (Blueprint $t) => $t->dropColumn('address'));
    }
};
