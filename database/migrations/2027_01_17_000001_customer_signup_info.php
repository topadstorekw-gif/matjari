<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** من أين سجّل العميل حسابه (الموقع / تطبيق أندرويد / تطبيق آيفون) + IP والمتصفح والدولة وقت التسجيل */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            if (! Schema::hasColumn('customers', 'signup_source')) {
                $t->string('signup_source', 10)->nullable()->after('status');   // web | android | ios
                $t->string('signup_ip', 45)->nullable()->after('signup_source');
                $t->json('signup_meta')->nullable()->after('signup_ip');        // {ua, device, ip_country, lang}
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            if (Schema::hasColumn('customers', 'signup_source')) {
                $t->dropColumn(['signup_source', 'signup_ip', 'signup_meta']);
            }
        });
    }
};
