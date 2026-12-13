<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الأجهزة المستعملة في نقطة البيع: منتج عادي (مخزون/تكلفة/أرباح) مخفي من المتجر،
 * عليه علامة is_used + الرام + أرقام السيريال (سطر لكل جهاز).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            if (! Schema::hasColumn('products', 'is_used')) {
                $t->boolean('is_used')->default(false)->index();
            }
            if (! Schema::hasColumn('products', 'used_ram')) {
                $t->string('used_ram', 20)->nullable();
            }
            if (! Schema::hasColumn('products', 'used_serials')) {
                $t->text('used_serials')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['is_used', 'used_ram', 'used_serials']));
    }
};
