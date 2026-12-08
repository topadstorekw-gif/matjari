<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تطبيق إدارة المتجر على الآيفون (ControlAppAdmin):
 * كل جلسة دخول من التطبيق لها توكن (يُحفظ مشفّراً sha256 فقط)، ورمز APNs للإشعارات الفورية،
 * وتفضيلات الإشعارات لكل جهاز (طلب جديد، حالة الطلب، تعديل الطلب، المخزون، تقييم جديد).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_app_sessions')) {
            return;
        }
        Schema::create('admin_app_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_id')->constrained()->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->string('device_id', 100)->nullable()->index();
            $t->string('device_name', 120)->nullable();
            $t->string('platform', 10)->default('ios');
            $t->string('app_version', 20)->nullable();
            $t->string('apns_token', 200)->nullable()->index();
            $t->string('apns_env', 12)->default('production');   // production | sandbox
            $t->json('push_prefs')->nullable();
            $t->string('last_ip', 45)->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_app_sessions');
    }
};
