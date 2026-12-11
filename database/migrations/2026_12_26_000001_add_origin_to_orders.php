<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// مصدر الطلب وتفاصيل العميل: القناة (جوجل/تيك توك/واتساب…)، عنوان IP، والجهاز والمتصفح (client_meta)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            if (! Schema::hasColumn('orders', 'channel')) {
                $t->string('channel', 20)->nullable()->index();
                $t->string('client_ip', 45)->nullable()->index();
                $t->json('client_meta')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['channel']);
            $t->dropIndex(['client_ip']);
            $t->dropColumn(['channel', 'client_ip', 'client_meta']);
        });
    }
};
