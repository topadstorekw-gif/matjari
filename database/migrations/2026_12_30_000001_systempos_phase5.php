<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نقطة البيع — المرحلة 5: مخزون ومشتريات متقدمة
 * - pos_purchases: حالة «ordered» = أمر شراء أُرسل للمورد وشحنة قادمة (6، 9)، expected_at موعد الوصول، share_key رابط PDF للمورد
 * - pos_purchase_items: expiry_date تاريخ الانتهاء (22)، serials الأرقام التسلسلية المستلمة (20)
 * - products: warranty_months الضمان (21)، track_serial يطلب Serial/IMEI عند البيع (20)
 * - product_variants: option1 (المقاس) و option2 (اللون) لشبكة المقاسات والألوان (30) — المتجر يعرض الخيار الأساسي فقط
 * - pos_serials: كل رقم تسلسلي وحالته (في المخزون/مباع/مرتجع) وضمانه
 * - pos_sale_items: serials + warranty_until
 * - pos_stock_counts: category_id + blind = جرد مفاجئ لقسم بدون إظهار الكمية للعادّ (168)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE pos_purchases MODIFY status ENUM('draft','ordered','received','cancelled') NOT NULL DEFAULT 'draft'");
        }
        Schema::table('pos_purchases', function (Blueprint $t) {
            $t->date('expected_at')->nullable()->after('due_date');
            $t->timestamp('ordered_at')->nullable()->after('expected_at');
            $t->char('share_key', 24)->nullable()->unique()->after('ordered_at');
        });
        Schema::table('pos_purchase_items', function (Blueprint $t) {
            $t->date('expiry_date')->nullable()->after('line_total');
            $t->json('serials')->nullable()->after('expiry_date');
            $t->index('expiry_date');
        });
        Schema::table('products', function (Blueprint $t) {
            $t->unsignedSmallInteger('warranty_months')->nullable()->after('is_service');
            $t->boolean('track_serial')->default(false)->after('warranty_months');
        });
        Schema::table('product_variants', function (Blueprint $t) {
            $t->string('option1', 40)->nullable()->after('name_ar');   // المقاس
            $t->string('option2', 40)->nullable()->after('option1');   // اللون
        });
        Schema::table('pos_sale_items', function (Blueprint $t) {
            $t->json('serials')->nullable()->after('note');
            $t->date('warranty_until')->nullable()->after('serials');
        });
        Schema::table('pos_stock_counts', function (Blueprint $t) {
            $t->foreignId('category_id')->nullable()->after('title')->constrained('categories')->nullOnDelete();
            $t->boolean('blind')->default(false)->after('category_id');
        });
        Schema::create('pos_serials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('serial', 80);
            $t->string('status', 12)->default('in_stock');          // in_stock | sold | returned
            $t->foreignId('purchase_id')->nullable()->constrained('pos_purchases')->nullOnDelete();
            $t->foreignId('sale_id')->nullable()->constrained('pos_sales')->nullOnDelete();
            $t->timestamp('sold_at')->nullable();
            $t->date('warranty_until')->nullable();
            $t->timestamps();
            $t->unique(['product_id', 'serial']);
            $t->index('serial');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_serials');
        if (Schema::hasColumn('pos_stock_counts', 'blind')) {
            Schema::table('pos_stock_counts', function (Blueprint $t) {
                $t->dropConstrainedForeignId('category_id');
                $t->dropColumn('blind');
            });
        }
        if (Schema::hasColumn('pos_sale_items', 'serials')) {
            Schema::table('pos_sale_items', fn (Blueprint $t) => $t->dropColumn(['serials', 'warranty_until']));
        }
        if (Schema::hasColumn('product_variants', 'option1')) {
            Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn(['option1', 'option2']));
        }
        if (Schema::hasColumn('products', 'warranty_months')) {
            Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['warranty_months', 'track_serial']));
        }
        if (Schema::hasColumn('pos_purchase_items', 'expiry_date')) {
            Schema::table('pos_purchase_items', function (Blueprint $t) {
                $t->dropIndex(['expiry_date']);
                $t->dropColumn(['expiry_date', 'serials']);
            });
        }
        if (Schema::hasColumn('pos_purchases', 'expected_at')) {
            Schema::table('pos_purchases', function (Blueprint $t) {
                $t->dropUnique(['share_key']);
                $t->dropColumn(['expected_at', 'ordered_at', 'share_key']);
            });
        }
        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE pos_purchases SET status = 'draft' WHERE status = 'ordered'");
            DB::statement("ALTER TABLE pos_purchases MODIFY status ENUM('draft','received','cancelled') NOT NULL DEFAULT 'draft'");
        }
    }
};
