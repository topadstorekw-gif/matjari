<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نقطة البيع (SYSTEMPOS) — المرحلة 2: الفلوس والأرباح
 * - pos_accounts: الحسابات (الدرج/كي نت/البنك…) وأرصدتها (104)
 * - pos_ledger: كل حركة فلوس داخلة أو خارجة من حساب (مبيعات، مصاريف، دفع موردين، سحوبات المالك، تحويل) (104، 105، 176)
 * - pos_expense_categories + pos_expenses: المصاريف مع صورة الفاتورة والمستحقة والمتكررة (102، 175، 106)
 * - order_items.unit_cost: تكلفة القطعة وقت الطلب الأونلاين (159)، orders.delivery_cost: تكلفة التوصيل الفعلية (160)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->enum('kind', ['cash', 'knet', 'card', 'bank', 'wallet', 'other'])->default('cash');
            $t->decimal('opening_balance', 14, 3)->default(0);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('pos_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('pos_accounts')->cascadeOnDelete();
            $t->date('entry_date');
            $t->decimal('amount', 14, 3);          // + داخل، − خارج
            // sale, sale_void, debt_payment, expense, supplier_payment, owner_withdraw, owner_deposit, transfer_in, transfer_out,
            // online_order, deposit, refund, courier, adjustment, cash_in, cash_out
            $t->string('type', 24);
            $t->string('ref_type', 20)->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->string('note', 300)->nullable();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['account_id', 'entry_date']);
            $t->index(['type', 'entry_date']);
            $t->index(['ref_type', 'ref_id']);
        });

        Schema::create('pos_expense_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->decimal('monthly_budget', 14, 3)->nullable();   // ميزانية شهرية (106)
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::create('pos_expenses', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->nullable()->unique();      // EXP-000001
            $t->foreignId('category_id')->nullable()->constrained('pos_expense_categories')->nullOnDelete();
            $t->string('title', 200);
            $t->decimal('amount', 14, 3);
            $t->date('spent_on');                                // تاريخ المصروف (يدخل الأرباح بهذا التاريخ)
            $t->enum('status', ['paid', 'due'])->default('paid');
            $t->date('due_date')->nullable();                    // للمستحق: موعد الدفع (175)
            $t->foreignId('account_id')->nullable()->constrained('pos_accounts')->nullOnDelete();
            $t->date('paid_on')->nullable();
            $t->enum('repeat', ['none', 'weekly', 'monthly', 'yearly'])->default('none');   // يتكرر: عند دفعه يُنشأ المستحق التالي
            $t->string('image', 300)->nullable();                // صورة الفاتورة
            $t->string('note', 1000)->nullable();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'due_date']);
            $t->index('spent_on');
        });

        Schema::table('pos_supplier_payments', function (Blueprint $t) {
            $t->foreignId('account_id')->nullable()->after('method')->constrained('pos_accounts')->nullOnDelete();
        });

        Schema::table('order_items', function (Blueprint $t) {
            if (! Schema::hasColumn('order_items', 'unit_cost')) {
                $t->decimal('unit_cost', 12, 3)->nullable()->after('unit_price');
            }
        });
        Schema::table('orders', function (Blueprint $t) {
            if (! Schema::hasColumn('orders', 'delivery_cost')) {
                $t->decimal('delivery_cost', 12, 3)->nullable()->after('shipping_fee');
            }
        });

        // تكلفة الطلبات السابقة = متوسط التكلفة الحالي (أفضل تقدير متاح)
        DB::statement('UPDATE order_items i JOIN product_variants v ON v.id = i.variant_id SET i.unit_cost = v.cost WHERE i.unit_cost IS NULL AND v.cost IS NOT NULL');

        $now = now();
        DB::table('pos_accounts')->insert([
            ['name' => 'الدرج (كاش)', 'kind' => 'cash', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'كي نت', 'kind' => 'knet', 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'البنك', 'kind' => 'bank', 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $i = 0;
        foreach (['إيجار', 'رواتب', 'كهرباء وماء', 'إنترنت واتصالات', 'إعلانات وتسويق', 'شحن وتوصيل', 'صيانة', 'مستلزمات المحل', 'رسوم واشتراكات', 'أخرى'] as $n) {
            DB::table('pos_expense_categories')->insert(['name' => $n, 'sort_order' => ++$i]);
        }
    }

    public function down(): void
    {
        Schema::table('pos_supplier_payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('account_id');
        });
        foreach (['pos_expenses', 'pos_expense_categories', 'pos_ledger', 'pos_accounts'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('unit_cost'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('delivery_cost'));
    }
};
