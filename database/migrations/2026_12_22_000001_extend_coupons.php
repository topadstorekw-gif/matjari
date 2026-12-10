<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الكوبونات والعروض من لوحة التحكم:
 * - اسم يظهر للعميل، وعرض تلقائي (بدون كود) يُطبَّق متى تحققت شروطه
 * - على منتجات أو أقسام أو علامات معينة، مع استثناء منتجات أو المنتجات المخفّضة
 * - دول معينة، للعملاء المسجلين فقط أو للطلب الأول فقط، وحد أدنى لعدد القطع، وشحن مجاني مع الخصم
 * - كوبونات التجربة القديمة (SALE10 / WELCOME5 / FREESHIP) تُوقف إن لم تُستخدم
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $t) {
            if (! Schema::hasColumn('coupons', 'title')) {
                $t->string('title', 120)->nullable()->after('code');
                $t->string('note', 300)->nullable()->after('title');                 // ملاحظة داخلية للإدارة
                $t->boolean('is_auto')->default(false)->after('type');              // عرض تلقائي بدون كود
                $t->boolean('free_shipping')->default(false)->after('max_discount'); // شحن مجاني مع الخصم
                $t->string('applies_to', 12)->default('all')->after('free_shipping'); // all | products | categories | brands
                $t->json('target_ids')->nullable()->after('applies_to');
                $t->json('exclude_ids')->nullable()->after('target_ids');           // منتجات مستثناة
                $t->boolean('exclude_sale')->default(false)->after('exclude_ids');   // لا يشمل المنتجات المخفّضة
                $t->json('countries')->nullable()->after('exclude_sale');            // null = كل الدول
                $t->string('customer_scope', 12)->default('all')->after('countries'); // all | registered | new
                $t->unsignedInteger('min_items')->default(0)->after('min_order');
            }
        });

        // كوبونات التجربة: تتوقف إن لم يستخدمها أحد (يستطيع المدير تفعيلها أو حذفها)
        DB::table('coupons')->whereIn('code', ['SALE10', 'WELCOME5', 'FREESHIP'])->where('used_count', 0)
            ->update(['is_active' => false, 'per_customer_limit' => 0]);
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $t) {
            $t->dropColumn(['title', 'note', 'is_auto', 'free_shipping', 'applies_to', 'target_ids', 'exclude_ids', 'exclude_sale', 'countries', 'customer_scope', 'min_items']);
        });
    }
};
