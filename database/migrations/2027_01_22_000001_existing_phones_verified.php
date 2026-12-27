<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** العملاء الحاليون: جوالهم يُعتبر مؤكداً، فالدخول والاستعادة بواتساب يبقيان لهم كما هما (العمود موجود من البداية ولم يكن مستخدماً) */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('customers', 'phone_verified_at')) {
            DB::table('customers')->whereNull('phone_verified_at')->update(['phone_verified_at' => now()]);
        }
    }

    public function down(): void
    {
        // لا شيء: القيمة لا تؤثر على النسخ الأقدم
    }
};
