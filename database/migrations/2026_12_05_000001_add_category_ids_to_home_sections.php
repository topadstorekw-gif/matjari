<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** قسم الصفحة الرئيسية يعرض منتجات أكثر من قسم (مثلاً: «شواحن» يجمع سماعات + بلاكات شحن + وايرات) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_sections', function (Blueprint $t) {
            $t->json('category_ids')->nullable()->after('category_id');
        });
        DB::table('home_sections')->whereNotNull('category_id')->orderBy('id')->each(function ($s) {
            DB::table('home_sections')->where('id', $s->id)->update(['category_ids' => json_encode([(int) $s->category_id])]);
        });
    }

    public function down(): void
    {
        Schema::table('home_sections', function (Blueprint $t) {
            $t->dropColumn('category_ids');
        });
    }
};
