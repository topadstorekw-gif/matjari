<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «قيّم طلبك» في تطبيق الجوال: وقت إرسال إشعار طلب التقييم بعد اكتمال الطلب (مرة واحدة لكل طلب)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'review_push_at')) {
            Schema::table('orders', fn (Blueprint $t) => $t->timestamp('review_push_at')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'review_push_at')) {
            Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('review_push_at'));
        }
    }
};
