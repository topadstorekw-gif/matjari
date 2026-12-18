<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** سجل دخول العميل: كل تسجيل/دخول من الموقع أو تطبيق أندرويد أو آيفون مع IP والدولة والجهاز — صفحة «معلومات العميل» */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_logins')) {
            Schema::create('customer_logins', function (Blueprint $t) {
                $t->id();
                $t->foreignId('customer_id')->constrained()->cascadeOnDelete();   // الحساب المحذوف: السجل محفوظ في أرشيفه
                $t->string('event', 12);                  // register | login
                $t->string('via', 12)->nullable();        // password | whatsapp | email
                $t->string('source', 10);                 // web | android | ios
                $t->string('ip', 45)->nullable();
                $t->char('country', 2)->nullable();
                $t->string('device', 190)->nullable();
                $t->string('ua', 400)->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['customer_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_logins');
    }
};
