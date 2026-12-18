<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أرشيف الحسابات المحذوفة (حماية المتجر من التلاعب والشكاوي والاحتيال):
 * عند حذف العميل حسابه تُحفظ نسخة كاملة — البيانات، العناوين، الطلبات، طرق الدفع، عناوين IP، الأجهزة، التقييمات والأسئلة —
 * ويستطيع المدير حظر بياناته (الجوال/البريد) من فتح حساب جديد أو الطلب مرة ثانية
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deleted_customers')) {
            return;
        }
        Schema::create('deleted_customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->index();        // رقم الحساب الأصلي (الطلبات القديمة كانت مربوطة به)
            $t->string('full_name');
            $t->string('email')->index();
            $t->char('phone_country', 2)->nullable();
            $t->string('phone', 15)->nullable()->index();          // بدون رمز الدولة
            $t->string('phone_full', 20)->nullable()->index();     // +96551234567 مثل orders.customer_phone
            $t->timestamp('registered_at')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('status_before', 10)->nullable();           // active | blocked وقت الحذف
            $t->timestamp('deleted_at')->index();
            $t->string('deleted_ip', 45)->nullable();
            $t->string('deleted_device', 190)->nullable();
            $t->string('deleted_via', 10)->default('web');         // web | android | ios
            $t->string('reason', 300)->nullable();
            $t->unsignedInteger('orders_count')->default(0);
            $t->decimal('orders_total', 12, 3)->default(0);
            $t->unsignedInteger('open_orders')->default(0);         // طلبات لم تكتمل وقت الحذف
            $t->json('ips')->nullable();                            // [{ip, n, last}] — للبحث والمطابقة
            $t->json('data');                                       // النسخة الكاملة
            $t->boolean('blocked')->default(false);                 // يمنع فتح حساب أو الطلب بنفس الجوال/البريد
            $t->string('block_note', 300)->nullable();
            $t->timestamp('blocked_at')->nullable();
            $t->foreignId('blocked_by')->nullable()->constrained('admins')->nullOnDelete();
            $t->text('admin_notes')->nullable();
            $t->timestamps();
            $t->index(['blocked', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_customers');
    }
};
