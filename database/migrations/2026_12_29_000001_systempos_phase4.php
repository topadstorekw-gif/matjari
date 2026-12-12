<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نقطة البيع (SYSTEMPOS) — المرحلة 4: الحجوزات والعربون والطلبات الخاصة وعرض السعر والاستلام من المحل والأسعار
 * - pos_sales: due_date (موعد الاستلام/صلاحية العرض)، pickup_status، delivery (عنوان البيع مع توصيل)، delivery_fee، ready_at، delivered_at
 * - product_variants.reserved_qty: المحجوز للعملاء (198)
 * - orders.pickup_ready_at: طلب أونلاين «استلام من المحل» جاهز (137)
 * - pos_price_batches: تغيير الأسعار بالجملة مع التراجع (67)
 * - pos_couriers + pos_sales.courier_id: المناديب للبيع مع توصيل (200، 138)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_couriers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('phone', 30)->nullable();
            $t->decimal('fee', 12, 3)->default(0);                 // رسوم التوصيل الافتراضية
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::table('pos_sales', function (Blueprint $t) {
            $t->foreignId('courier_id')->nullable()->after('kind')->constrained('pos_couriers')->nullOnDelete();
            $t->date('due_date')->nullable()->after('kind');
            $t->string('pickup_status', 12)->nullable()->after('due_date');     // waiting | ready | delivered
            $t->json('delivery')->nullable()->after('pickup_status');           // {address, area, phone, slot, notes}
            $t->decimal('delivery_fee', 12, 3)->default(0)->after('delivery');
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->index(['status', 'kind']);
        });
        Schema::table('product_variants', function (Blueprint $t) {
            if (! Schema::hasColumn('product_variants', 'reserved_qty')) {
                $t->unsignedInteger('reserved_qty')->default(0)->after('stock_qty');
            }
        });
        Schema::table('orders', function (Blueprint $t) {
            if (! Schema::hasColumn('orders', 'pickup_ready_at')) {
                $t->timestamp('pickup_ready_at')->nullable();
            }
        });
        Schema::create('pos_price_batches', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->string('field', 12)->default('price');            // price | pos_price
            $t->json('rule');                                      // {mode, value, round, scope...}
            $t->json('changes');                                   // [{variant_id, old, new}]
            $t->unsignedInteger('count')->default(0);
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('undone_at')->nullable();
            $t->foreignId('undone_by')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_price_batches');
        if (Schema::hasColumn('orders', 'pickup_ready_at')) {
            Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('pickup_ready_at'));
        }
        if (Schema::hasColumn('product_variants', 'reserved_qty')) {
            Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('reserved_qty'));
        }
        if (Schema::hasColumn('pos_sales', 'courier_id')) {
            Schema::table('pos_sales', fn (Blueprint $t) => $t->dropConstrainedForeignId('courier_id'));
        }
        if (Schema::hasColumn('pos_sales', 'due_date')) {
            Schema::table('pos_sales', function (Blueprint $t) {
                $t->dropIndex(['status', 'kind']);
                $t->dropColumn(['due_date', 'pickup_status', 'delivery', 'delivery_fee', 'ready_at', 'delivered_at']);
            });
        }
        Schema::dropIfExists('pos_couriers');
    }
};
