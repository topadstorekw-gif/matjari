<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** مرفقات فاتورة الشراء (صورة/PDF فاتورة المورد): pos_purchases.attachments json [{file, name}] — الملفات في storage/app/purchase-files */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pos_purchases') && ! Schema::hasColumn('pos_purchases', 'attachments')) {
            Schema::table('pos_purchases', fn (Blueprint $t) => $t->text('attachments')->nullable()->after('notes'));
        }
    }

    public function down(): void
    {
        Schema::hasColumn('pos_purchases', 'attachments') && Schema::table('pos_purchases', fn (Blueprint $t) => $t->dropColumn('attachments'));
    }
};
