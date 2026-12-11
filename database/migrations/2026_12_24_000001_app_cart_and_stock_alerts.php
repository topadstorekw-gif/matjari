<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تطبيق الجوال:
 * - ملخص السلة لكل جهاز (لتذكير «نسيت شي في سلتك؟» بعد عدة ساعات)
 * - «أعلمني عند التوفر» بإشعار على الجوال
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_devices') && ! Schema::hasColumn('app_devices', 'cart_count')) {
            Schema::table('app_devices', function (Blueprint $t) {
                $t->unsignedSmallInteger('cart_count')->default(0);
                $t->decimal('cart_total', 12, 3)->nullable();
                $t->string('cart_names', 300)->nullable();
                $t->timestamp('cart_updated_at')->nullable()->index();
                $t->timestamp('cart_reminded_at')->nullable();
            });
        }
        if (! Schema::hasTable('app_stock_alerts')) {
            Schema::create('app_stock_alerts', function (Blueprint $t) {
                $t->id();
                $t->foreignId('device_id')->constrained('app_devices')->cascadeOnDelete();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['device_id', 'product_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_stock_alerts');
        if (Schema::hasColumn('app_devices', 'cart_count')) {
            Schema::table('app_devices', function (Blueprint $t) {
                $t->dropIndex(['cart_updated_at']);
                $t->dropColumn(['cart_count', 'cart_total', 'cart_names', 'cart_updated_at', 'cart_reminded_at']);
            });
        }
    }
};
