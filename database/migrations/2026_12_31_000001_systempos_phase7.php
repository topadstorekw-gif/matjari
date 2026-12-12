<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نقطة البيع — المرحلة 7: التوصيل
 * - pos_sales.out_at (خرج مع المندوب 141) + proof (إثبات التسليم 142)
 * - pos_sale_payments.settlement_id + الطريقة courier (كاش مع المندوب حتى التسوية 139) + pos_courier_settlements
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_sales', function (Blueprint $t) {
            $t->timestamp('out_at')->nullable();
            $t->json('proof')->nullable();
        });
        Schema::create('pos_courier_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('courier_id')->constrained('pos_couriers')->cascadeOnDelete();
            $t->decimal('expected', 12, 3)->default(0);
            $t->decimal('amount', 12, 3)->default(0);          // المستلم فعلاً
            $t->unsignedInteger('count')->default(0);
            $t->foreignId('account_id')->nullable()->constrained('pos_accounts')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::table('pos_sale_payments', function (Blueprint $t) {
            $t->foreignId('settlement_id')->nullable()->constrained('pos_courier_settlements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_sale_payments', 'settlement_id')) {
            Schema::table('pos_sale_payments', function (Blueprint $t) {
                $t->dropConstrainedForeignId('settlement_id');
            });
        }
        Schema::dropIfExists('pos_courier_settlements');
        foreach (['out_at', 'proof'] as $c) {
            if (Schema::hasColumn('pos_sales', $c)) {
                Schema::table('pos_sales', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
