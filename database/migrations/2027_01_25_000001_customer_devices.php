<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** الجوالات الداخلة بحساب العميل في التطبيق (3 بحد أقصى): App\Services\CustomerDevices */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_devices')) {
            Schema::create('customer_devices', function (Blueprint $t) {
                $t->id();
                $t->char('key_hash', 64)->unique();                 // بصمة الكوكي، لا الكوكي نفسه
                $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
                $t->foreignId('app_device_id')->nullable()->constrained('app_devices')->nullOnDelete();   // رمز إشعاراته
                $t->string('platform', 10)->nullable();             // android | ios
                $t->timestamp('created_at')->useCurrent();
                $t->timestamp('last_seen_at')->nullable();
                $t->timestamp('signed_out_at')->nullable();         // خرج تلقائياً لأنه زائد
                $t->boolean('told')->default(false);                // التطبيق عرف سبب الخروج
                $t->index(['customer_id', 'last_seen_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_devices');
    }
};
