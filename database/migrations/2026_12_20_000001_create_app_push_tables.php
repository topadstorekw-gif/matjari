<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * إشعارات تطبيق الجوال (أندرويد وآيفون عبر Firebase):
 * - app_devices: أجهزة التطبيق المسجّلة (رمز FCM لكل جهاز، ومرتبط بالعميل إن كان مسجّلاً دخوله)
 * - app_notifications: الإشعارات المرسلة أو المجدولة من لوحة التحكم مع نتائج الإرسال
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_devices')) {
            Schema::create('app_devices', function (Blueprint $t) {
                $t->id();
                $t->string('token', 255)->unique();
                $t->string('platform', 10);                 // android | ios
                $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
                $t->string('app_version', 20)->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('last_seen_at')->nullable()->index();
                $t->index('platform');
            });
        }
        if (! Schema::hasTable('app_notifications')) {
            Schema::create('app_notifications', function (Blueprint $t) {
                $t->id();
                $t->string('title', 120);
                $t->string('body', 500);
                $t->string('image', 500)->nullable();
                $t->string('link', 500)->nullable();          // رابط من المتجر: /p/.. /c/.. /b/.. /deals
                $t->string('target', 10)->default('all');     // all | android | ios
                $t->string('status', 12)->default('sent');    // scheduled | sending | sent | failed | cancelled
                $t->timestamp('scheduled_at')->nullable()->index();
                $t->timestamp('sent_at')->nullable();
                $t->unsignedInteger('total')->default(0);
                $t->unsignedInteger('success')->default(0);
                $t->unsignedInteger('failed')->default(0);
                $t->string('error', 300)->nullable();
                $t->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('app_devices');
    }
};
