<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تقييمات ومراجعات المنتجات:
 * - تقييم واحد فقط لكل عميل على كل منتج، ومربوط بطلب حقيقي مكتمل اشترى فيه العميل المنتج (شراء موثّق)
 * - لا يُنشر إلا بعد موافقة الإدارة، وتعديل العميل لتقييمه يعيده للمراجعة
 * - متوسط التقييم وعدده محفوظان في جدول المنتجات (يُحدَّثان مع كل موافقة أو حذف) لسرعة العرض
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reviews')) {
            Schema::create('reviews', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
                $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();   // طلب الشراء الموثّق
                $t->unsignedTinyInteger('rating');                 // 1 - 5
                $t->string('title', 100)->nullable();
                $t->text('body');
                $t->string('author_name', 60);                     // الاسم المعروض: «سارة ع.»
                $t->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $t->string('reject_reason', 200)->nullable();
                $t->text('reply')->nullable();                     // رد المتجر
                $t->timestamp('replied_at')->nullable();
                $t->foreignId('replied_by')->nullable()->constrained('admins')->nullOnDelete();
                $t->timestamp('approved_at')->nullable();
                $t->timestamp('edited_at')->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamps();
                $t->unique(['product_id', 'customer_id']);          // لا تقييمات مكررة
                $t->index(['product_id', 'status', 'created_at']);
                $t->index(['status', 'created_at']);
            });
        }
        Schema::table('products', function (Blueprint $t) {
            if (! Schema::hasColumn('products', 'rating_avg')) {
                $t->decimal('rating_avg', 2, 1)->default(0);
                $t->unsignedInteger('rating_count')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['rating_avg', 'rating_count']));
    }
};
