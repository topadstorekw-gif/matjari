<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تتبع نشاط العملاء وحظر عناوين IP:
 * - activity_visits: كل زيارة (من الدخول حتى الخروج/انتهاء الجلسة بعد 30 دقيقة بدون نشاط)
 * - activity_logs:   كل نشاط داخل الزيارة (صفحة، منتج، بحث، سلة، دخول، عنوان، طلب …)
 * - ip_blocks:       العناوين المحظورة (يمنعها Middleware من الوصول للمتجر)
 * الزائر غير المسجّل يُعرف بمعرّف عشوائي في كوكي (visitor_id) وليس ببيانات شخصية.
 * لا تُحفظ كلمات مرور أو رموز جلسات أو بيانات دفع.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('activity_visits')) {
            Schema::create('activity_visits', function (Blueprint $t) {
                $t->id();
                $t->char('visitor_id', 32);
                $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
                $t->string('ip', 45);
                $t->string('device', 40)->nullable();          // «آيفون · Safari» بدل نص المتصفح كاملاً
                $t->string('referrer', 120)->nullable();       // من أين جاء (اسم الموقع فقط)
                $t->string('landing', 190)->nullable();        // أول صفحة
                $t->unsignedInteger('hits')->default(0);
                $t->timestamp('started_at');
                $t->timestamp('last_seen_at');
                $t->timestamp('ended_at')->nullable();
                $t->index(['visitor_id', 'last_seen_at']);
                $t->index(['last_seen_at']);
                $t->index(['ip', 'last_seen_at']);
                $t->index(['customer_id', 'last_seen_at']);
                $t->index(['ended_at', 'last_seen_at']);
            });
        }
        if (! Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('visit_id')->nullable();
                $t->char('visitor_id', 32)->nullable();
                $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
                $t->string('ip', 45);
                $t->string('type', 32);
                $t->string('label', 190)->nullable();          // اسم المنتج/القسم، كلمة البحث …
                $t->string('path', 190)->nullable();           // الصفحة
                $t->string('ref_type', 20)->nullable();        // product | category | brand | order | address
                $t->unsignedBigInteger('ref_id')->nullable();
                $t->json('meta')->nullable();                  // تفاصيل صغيرة (الكمية، عدد النتائج …)
                $t->timestamp('created_at')->useCurrent();
                $t->index(['created_at']);
                $t->index(['type', 'created_at']);
                $t->index(['ip', 'created_at']);
                $t->index(['customer_id', 'created_at']);
                $t->index(['visitor_id', 'created_at']);
                $t->index(['ref_type', 'ref_id', 'created_at']);
            });
        }
        if (! Schema::hasTable('ip_blocks')) {
            Schema::create('ip_blocks', function (Blueprint $t) {
                $t->id();
                $t->string('ip', 50)->unique();                // عنوان أو نطاق CIDR مثل 1.2.3.0/24
                $t->string('reason', 190)->nullable();
                $t->text('notes')->nullable();
                $t->foreignId('blocked_by')->nullable()->constrained('admins')->nullOnDelete();
                $t->unsignedInteger('attempts')->default(0);   // محاولات الوصول بعد الحظر
                $t->timestamp('last_attempt_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('activity_visits');
        Schema::dropIfExists('ip_blocks');
    }
};
