<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «كيف كانت تجربة التوصيل؟» بعد اكتمال الطلب (تطبيق الجوال): 3 ممتازة، 2 عادية، 1 سيئة + ملاحظة اختيارية
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            if (! Schema::hasColumn('orders', 'delivery_rating')) {
                $t->unsignedTinyInteger('delivery_rating')->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_note')) {
                $t->string('delivery_note', 300)->nullable();
            }
            if (! Schema::hasColumn('orders', 'delivery_rated_at')) {
                $t->timestamp('delivery_rated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['delivery_rating', 'delivery_note', 'delivery_rated_at'] as $c) {
            if (Schema::hasColumn('orders', $c)) {
                Schema::table('orders', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
