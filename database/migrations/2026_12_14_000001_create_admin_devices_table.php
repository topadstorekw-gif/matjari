<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الأجهزة الموثوقة لدخول لوحة التحكم:
 * أول دخول من جهاز جديد يحتاج رمز تحقق يصل على بريد المدير، وبعدها يُحفظ الجهاز ولا يُطلب الرمز عليه.
 * نحفظ hash الرمز المميز للجهاز فقط (والرمز نفسه في كوكي مشفّرة على الجهاز).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_devices')) {
            return;
        }
        Schema::create('admin_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->string('name', 120)->nullable();     // مثال: آيفون · Safari
            $t->string('ip', 45)->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_devices');
    }
};
