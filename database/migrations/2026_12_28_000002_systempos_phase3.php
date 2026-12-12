<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نقطة البيع (SYSTEMPOS) — المرحلة 3: شاشة البيع (الكاشير)
 * - pos_customers: عملاء المحل (بالجوال) مربوطين بحسابات المتجر (87، 190) + رصيد الآجل (60)
 * - pos_users + pos_sessions: الكاشيرية بالرمز PIN، التبديل، الخروج التلقائي (129، 130، 167، 204)
 * - pos_shifts: الورديات وإغلاق اليوم (54، 208)
 * - pos_sales / pos_sale_items / pos_sale_payments: الفواتير برقم تسلسلي لا يُحذف (164، 165)، التعليق (37)، الدفع المقسّم (52)
 * - pos_activity: سجل العمليات (131)
 */
return new class extends Migration
{
    public function up(): void
    {
        // سعر المحل إذا كان مختلفاً عن سعر الموقع (66) — فارغ = نفس سعر الموقع
        Schema::table('product_variants', function (Blueprint $t) {
            if (! Schema::hasColumn('product_variants', 'pos_price')) {
                $t->decimal('pos_price', 12, 3)->nullable()->after('price');
            }
        });
        Schema::create('pos_customers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150)->nullable();
            $t->string('phone', 20)->unique();                       // دولي بدون +: 96551234567
            $t->string('email', 150)->nullable();
            $t->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();  // حساب المتجر إن وُجد
            $t->string('notes', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('pos_users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('pin_hash');
            $t->enum('role', ['cashier', 'supervisor', 'manager'])->default('cashier');
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->unsignedTinyInteger('failed')->default(0);
            $t->timestamp('locked_until')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->timestamps();
        });

        Schema::create('pos_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pos_user_id')->constrained('pos_users')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();   // حساب الجهاز
            $t->string('device', 120)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('pos_shifts', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->nullable()->unique();          // SH-000001
            $t->foreignId('pos_user_id')->nullable()->constrained('pos_users')->nullOnDelete();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->string('register', 60)->default('main');             // نقطة البيع/الجهاز
            $t->enum('status', ['open', 'closed'])->default('open');
            $t->decimal('opening_cash', 14, 3)->default(0);
            $t->decimal('expected_cash', 14, 3)->nullable();
            $t->decimal('counted_cash', 14, 3)->nullable();
            $t->decimal('difference', 14, 3)->nullable();
            $t->json('totals')->nullable();                          // ملخص عند الإغلاق
            $t->string('note', 500)->nullable();
            $t->timestamp('opened_at')->useCurrent();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('admins')->nullOnDelete();
            $t->index(['status', 'register']);
        });

        Schema::create('pos_sales', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->nullable()->unique();          // INV-000001 تسلسلي عند الإتمام
            $t->unsignedInteger('seq')->nullable()->unique();         // تسلسل بدون فجوات (165)
            $t->string('client_ref', 40)->nullable()->unique();       // منع التكرار عند إعادة الإرسال (188)
            $t->enum('status', ['held', 'open', 'completed', 'void'])->default('held');
            $t->string('kind', 12)->default('sale');                 // sale | quote | reserve | special | later | delivery
            $t->foreignId('customer_id')->nullable()->constrained('pos_customers')->nullOnDelete();
            $t->string('customer_name', 150)->nullable();
            $t->string('customer_phone', 20)->nullable();
            $t->foreignId('pos_user_id')->nullable()->constrained('pos_users')->nullOnDelete();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->foreignId('shift_id')->nullable()->constrained('pos_shifts')->nullOnDelete();
            $t->string('register', 60)->default('main');
            $t->decimal('subtotal', 14, 3)->default(0);
            $t->decimal('discount', 14, 3)->default(0);
            $t->string('discount_reason', 200)->nullable();
            $t->decimal('rounding', 14, 3)->default(0);
            $t->decimal('total', 14, 3)->default(0);
            $t->decimal('paid', 14, 3)->default(0);
            $t->decimal('change_given', 14, 3)->default(0);
            $t->decimal('cost_total', 14, 3)->default(0);
            $t->decimal('refunded', 14, 3)->default(0);
            $t->string('note', 500)->nullable();
            $t->string('label', 60)->nullable();                     // اسم الفاتورة المعلّقة
            $t->char('lang', 2)->default('ar');
            $t->char('receipt_key', 24)->nullable()->unique();       // رابط الإيصال (QR)
            $t->json('meta')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->string('void_reason', 300)->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('voided_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'completed_at']);
            $t->index(['customer_id', 'completed_at']);
            $t->index(['shift_id']);
        });

        Schema::create('pos_sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained('pos_sales')->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('name', 250);
            $t->string('variant_name', 120)->nullable();
            $t->string('sku', 100)->nullable();
            $t->unsignedInteger('qty');
            $t->decimal('list_price', 14, 3);        // السعر الأصلي
            $t->decimal('unit_price', 14, 3);        // سعر البيع الفعلي
            $t->decimal('unit_cost', 14, 3)->nullable();
            $t->decimal('discount', 14, 3)->default(0);
            $t->decimal('line_total', 14, 3);
            $t->unsignedInteger('returned_qty')->default(0);
            $t->boolean('is_service')->default(false);
            $t->string('note', 200)->nullable();
            $t->index('variant_id');
        });

        Schema::create('pos_sale_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained('pos_sales')->cascadeOnDelete();
            $t->string('method', 12);                // cash | knet | card | credit | balance | bank | link
            $t->decimal('amount', 14, 3);            // − للمرتجع
            $t->decimal('tendered', 14, 3)->nullable();
            $t->decimal('fee', 14, 3)->default(0);   // عمولة كي نت/البطاقة (161)
            $t->foreignId('account_id')->nullable()->constrained('pos_accounts')->nullOnDelete();
            $t->foreignId('shift_id')->nullable()->constrained('pos_shifts')->nullOnDelete();
            $t->foreignId('pos_user_id')->nullable()->constrained('pos_users')->nullOnDelete();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->string('ref', 60)->nullable();
            $t->string('kind', 12)->default('payment'); // payment | debt | deposit | refund
            $t->timestamp('created_at')->useCurrent();
            $t->index(['sale_id']);
            $t->index(['shift_id', 'method']);
        });

        Schema::create('pos_activity', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pos_user_id')->nullable()->constrained('pos_users')->nullOnDelete();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->string('action', 40);
            $t->string('ref_type', 20)->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->json('details')->nullable();
            $t->boolean('alert')->default(false);    // عملية حساسة (تنبيه المالك)
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['action', 'created_at']);
            $t->index(['ref_type', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('pos_price'));
        foreach (['pos_activity', 'pos_sale_payments', 'pos_sale_items', 'pos_sales', 'pos_shifts', 'pos_sessions', 'pos_users', 'pos_customers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
