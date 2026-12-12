<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نقطة البيع (SYSTEMPOS) — المرحلة 1: المخزون والتكلفة والمشتريات
 * - products.in_dashboard: يظهر المنتج في لوحة تحكم المتجر أو في نقطة البيع فقط (ميزة 211)
 *   (الظهور في المتجر = products.is_visible الموجود أصلاً، ميزة 210)
 * - products.is_service: خدمة بدون مخزون (ميزة 28)
 * - product_variants.barcode (ميزة 18)، و product_variants.cost = متوسط التكلفة (ميزة 13)
 * - الموردين، فواتير الشراء وبنودها، دفعات الموردين، حركة المخزون، الجرد، سجل تغيّر السعر والتكلفة
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            if (! Schema::hasColumn('products', 'in_dashboard')) {
                $t->boolean('in_dashboard')->default(true)->after('is_visible');
            }
            if (! Schema::hasColumn('products', 'is_service')) {
                $t->boolean('is_service')->default(false)->after('in_dashboard');
            }
        });
        Schema::table('product_variants', function (Blueprint $t) {
            if (! Schema::hasColumn('product_variants', 'barcode')) {
                $t->string('barcode', 64)->nullable()->after('sku');
                $t->index('barcode');
            }
        });

        Schema::create('pos_suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('contact_name', 120)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email', 150)->nullable();
            $t->string('address', 300)->nullable();
            $t->string('notes', 1000)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('pos_purchases', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->nullable()->unique();          // PO-000001
            $t->foreignId('supplier_id')->nullable()->constrained('pos_suppliers')->nullOnDelete();
            $t->string('supplier_ref', 60)->nullable();              // رقم فاتورة المورد
            $t->date('purchase_date');
            $t->date('due_date')->nullable();                        // موعد سداد المورد
            $t->enum('status', ['draft', 'received', 'cancelled'])->default('draft');
            $t->decimal('subtotal', 14, 3)->default(0);
            $t->json('extras')->nullable();                          // [{label:"شحن", amount:5}, {label:"جمارك", amount:2}]
            $t->decimal('extras_total', 14, 3)->default(0);
            $t->decimal('discount', 14, 3)->default(0);
            $t->decimal('total', 14, 3)->default(0);
            $t->string('notes', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
            $t->index(['supplier_id', 'status']);
            $t->index('purchase_date');
        });

        Schema::create('pos_purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('pos_purchases')->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('name', 250);
            $t->unsignedInteger('qty');
            $t->decimal('unit_cost', 14, 3);                         // سعر الشراء من المورد
            $t->decimal('landed_cost', 14, 3)->default(0);           // التكلفة بعد توزيع الشحن والجمارك والخصم
            $t->decimal('line_total', 14, 3);
        });

        Schema::create('pos_supplier_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained('pos_suppliers')->cascadeOnDelete();
            $t->foreignId('purchase_id')->nullable()->constrained('pos_purchases')->nullOnDelete();
            $t->decimal('amount', 14, 3);
            $t->enum('method', ['cash', 'knet', 'bank', 'other'])->default('cash');
            $t->date('paid_on');
            $t->string('note', 300)->nullable();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['supplier_id', 'paid_on']);
        });

        Schema::create('pos_stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('type', 20);           // purchase, purchase_cancel, online_order, order_change, count, opening, manual, dashboard, app
            $t->integer('qty_change');
            $t->integer('qty_after');
            $t->decimal('unit_cost', 14, 3)->nullable();
            $t->string('ref_type', 20)->nullable();   // purchase, count, order
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->string('note', 300)->nullable();
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['variant_id', 'created_at']);
            $t->index(['type', 'created_at']);
            $t->index(['ref_type', 'ref_id']);
        });

        Schema::create('pos_stock_counts', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->nullable()->unique();    // CNT-000001
            $t->enum('kind', ['opening', 'full', 'partial'])->default('full');
            $t->enum('status', ['open', 'applied', 'cancelled'])->default('open');
            $t->string('title', 150)->nullable();
            $t->string('backup_name', 120)->nullable();        // النسخة الاحتياطية قبل اعتماد الجرد
            $t->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('applied_at')->nullable();
            $t->timestamps();
        });

        Schema::create('pos_stock_count_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('count_id')->constrained('pos_stock_counts')->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->integer('expected')->default(0);        // الكمية في النظام لحظة الاعتماد
            $t->unsignedInteger('counted')->default(0);
            $t->decimal('unit_cost', 14, 3)->nullable();  // للجرد الافتتاحي: التكلفة
            $t->timestamps();
            $t->unique(['count_id', 'variant_id']);
        });

        Schema::create('pos_price_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('field', 12);                    // price, compare, cost
            $t->decimal('old_value', 14, 3)->nullable();
            $t->decimal('new_value', 14, 3)->nullable();
            $t->string('source', 20);                   // systempos, dashboard, purchase, count
            $t->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['variant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['pos_price_log', 'pos_stock_count_items', 'pos_stock_counts', 'pos_stock_movements', 'pos_supplier_payments', 'pos_purchase_items', 'pos_purchases', 'pos_suppliers'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('product_variants', function (Blueprint $t) {
            $t->dropIndex(['barcode']);
            $t->dropColumn('barcode');
        });
        Schema::table('products', function (Blueprint $t) {
            $t->dropColumn(['in_dashboard', 'is_service']);
        });
    }
};
