<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أعطال تطبيق الجوال: التطبيق يرسل الخطأ تلقائياً (POST /api/app/errors)، والمتكرر يُجمع في سطر واحد بعدّاد.
 * تظهر في لوحة التحكم ← التطبيق: تحكم وإحصاءات ← «أعطال التطبيق».
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_errors')) {
            return;
        }
        Schema::create('app_errors', function (Blueprint $t) {
            $t->id();
            $t->char('hash', 40)->unique();
            $t->string('platform', 10);
            $t->string('app_version', 20)->nullable();
            $t->string('model', 60)->nullable();
            $t->string('os', 30)->nullable();
            $t->string('message', 500);
            $t->text('stack')->nullable();
            $t->boolean('fatal')->default(false);
            $t->unsignedInteger('count')->default(1);
            $t->timestamp('first_at')->nullable();
            $t->timestamp('last_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_errors');
    }
};
