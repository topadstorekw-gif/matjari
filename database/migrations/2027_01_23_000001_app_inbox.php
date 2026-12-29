<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صفحة الإشعارات في التطبيق (الجرس):
 * - app_inbox: إشعارات تخص عميلاً (الطلبات والردود) أو جهازاً (السلة ونزول السعر ورجع متوفر)
 * - إشعارات اللوحة للجميع تُقرأ من app_notifications نفسها (inbox = أُرسلت بعد هذا التحديث)، والمقروء منها لكل جهاز في app_inbox_reads
 * لا يغيّر أي بيانات موجودة.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_inbox')) {
            Schema::create('app_inbox', function (Blueprint $t) {
                $t->id();
                $t->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
                $t->foreignId('device_id')->nullable()->constrained('app_devices')->cascadeOnDelete();
                $t->string('kind', 12);                  // order | return | review | question | cart | price | stock
                $t->string('title', 200);
                $t->string('body', 1000);
                $t->string('image', 500)->nullable();
                $t->string('link', 500)->nullable();
                $t->timestamp('read_at')->nullable();
                $t->timestamp('created_at')->useCurrent()->index();
            });
        }
        if (! Schema::hasTable('app_inbox_reads')) {
            Schema::create('app_inbox_reads', function (Blueprint $t) {
                $t->foreignId('device_id')->constrained('app_devices')->cascadeOnDelete();
                $t->foreignId('notification_id')->constrained('app_notifications')->cascadeOnDelete();
                $t->primary(['device_id', 'notification_id']);
            });
        }
        if (! Schema::hasColumn('app_notifications', 'inbox')) {
            Schema::table('app_notifications', fn (Blueprint $t) => $t->boolean('inbox')->default(false));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_inbox_reads');
        Schema::dropIfExists('app_inbox');
        if (Schema::hasColumn('app_notifications', 'inbox')) {
            Schema::table('app_notifications', fn (Blueprint $t) => $t->dropColumn('inbox'));
        }
    }
};
