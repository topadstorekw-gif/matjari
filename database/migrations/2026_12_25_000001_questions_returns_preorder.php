<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - product_questions: أسئلة وأجوبة المنتجات (تظهر للجميع بعد رد المتجر)
 * - return_requests: طلبات الإرجاع والاستبدال من العميل
 * - الحجز المسبق: products.preorder + preorder_note، و order_items.preorder
 * - orders.source (web | android | ios)، orders.app_device_id (لإحصاءات التطبيق)، orders.cancel_reason (إلغاء العميل)
 * - app_favorites: مفضلة التطبيق في الخادم (تنبيه نزول السعر وإحصاءات الأكثر إضافة)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_questions')) {
            Schema::create('product_questions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
                $t->string('name', 80);
                $t->string('question', 500);
                $t->text('answer')->nullable();
                $t->string('status', 12)->default('pending');   // pending | published | hidden
                $t->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
                $t->timestamp('answered_at')->nullable();
                $t->timestamps();
                $t->index(['product_id', 'status']);
                $t->index('status');
            });
        }
        if (! Schema::hasTable('return_requests')) {
            Schema::create('return_requests', function (Blueprint $t) {
                $t->id();
                $t->foreignId('order_id')->constrained()->cascadeOnDelete();
                $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
                $t->string('type', 10)->default('return');      // return | exchange
                $t->string('reason', 40);
                $t->string('note', 1000)->nullable();
                $t->json('items');                               // [{item_id, name, qty}]
                $t->json('images')->nullable();                  // روابط الصور المرفوعة
                $t->string('status', 12)->default('pending');   // pending | approved | rejected | received | completed
                $t->string('admin_note', 1000)->nullable();
                $t->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
                $t->timestamps();
                $t->index('status');
            });
        }
        if (! Schema::hasColumn('products', 'preorder')) {
            Schema::table('products', function (Blueprint $t) {
                $t->boolean('preorder')->default(false);
                $t->string('preorder_note', 150)->nullable();
            });
        }
        if (! Schema::hasColumn('order_items', 'preorder')) {
            Schema::table('order_items', function (Blueprint $t) {
                $t->boolean('preorder')->default(false);
            });
        }
        if (! Schema::hasColumn('orders', 'source')) {
            Schema::table('orders', function (Blueprint $t) {
                $t->string('source', 10)->nullable()->index();
                $t->unsignedBigInteger('app_device_id')->nullable()->index();
                $t->string('cancel_reason', 300)->nullable();
            });
        }
        if (Schema::hasTable('app_devices') && ! Schema::hasTable('app_favorites')) {
            Schema::create('app_favorites', function (Blueprint $t) {
                $t->id();
                $t->foreignId('device_id')->constrained('app_devices')->cascadeOnDelete();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->decimal('price_seen', 12, 3)->nullable();   // آخر سعر أُعلم به العميل (لتنبيه نزول السعر)
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['device_id', 'product_id']);
                $t->index('product_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_favorites');
        if (Schema::hasColumn('orders', 'source')) {
            Schema::table('orders', function (Blueprint $t) {
                $t->dropIndex(['source']);
                $t->dropIndex(['app_device_id']);
                $t->dropColumn(['source', 'app_device_id', 'cancel_reason']);
            });
        }
        if (Schema::hasColumn('order_items', 'preorder')) {
            Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('preorder'));
        }
        if (Schema::hasColumn('products', 'preorder')) {
            Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['preorder', 'preorder_note']));
        }
        Schema::dropIfExists('return_requests');
        Schema::dropIfExists('product_questions');
    }
};
