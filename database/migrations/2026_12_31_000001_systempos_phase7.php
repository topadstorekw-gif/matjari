<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نقطة البيع — المرحلة 7: التوصيل والصيانة
 * - pos_sales.out_at (خرج مع المندوب 141) + proof (إثبات التسليم 142)
 * - pos_sale_payments.settlement_id + الطريقة courier (كاش مع المندوب حتى التسوية 139) + pos_courier_settlements
 * - pos_repairs + pos_repair_logs: أجهزة الصيانة وحالاتها + واتساب (99)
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
        Schema::create('pos_repairs', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->nullable()->unique();
            $t->foreignId('customer_id')->nullable()->constrained('pos_customers')->nullOnDelete();
            $t->string('customer_name', 150)->nullable();
            $t->string('customer_phone', 20)->nullable();
            $t->string('device', 150);
            $t->string('serial', 80)->nullable();
            $t->string('problem', 1000);
            $t->string('accessories', 300)->nullable();
            $t->string('passcode', 60)->nullable();
            $t->string('status', 16)->default('received')->index();
            $t->decimal('estimate', 12, 3)->nullable();
            $t->decimal('price', 12, 3)->default(0);
            $t->decimal('parts_cost', 12, 3)->default(0);
            $t->decimal('paid', 12, 3)->default(0);
            $t->string('technician', 120)->nullable();
            $t->date('due_date')->nullable();
            $t->string('note', 1000)->nullable();
            $t->char('track_key', 24)->unique();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamps();
        });
        Schema::create('pos_repair_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('repair_id')->constrained('pos_repairs')->cascadeOnDelete();
            $t->string('status', 16)->nullable();
            $t->string('note', 500)->nullable();
            $t->decimal('amount', 12, 3)->nullable();
            $t->string('method', 12)->nullable();
            $t->boolean('notified')->default(false);
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_repair_logs');
        Schema::dropIfExists('pos_repairs');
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
