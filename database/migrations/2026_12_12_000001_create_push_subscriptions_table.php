<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أجهزة المدراء المفعّل عليها إشعارات الطلبات الجديدة (إشعارات المتصفح على الجوال والكمبيوتر) */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('push_subscriptions')) {
            return;
        }
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_id')->constrained()->cascadeOnDelete();
            $t->string('endpoint', 600);
            $t->string('endpoint_hash', 64)->unique();
            $t->string('p256dh', 200);
            $t->string('auth', 100);
            $t->string('device', 120)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('last_used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
