<?php

use App\Services\ImageUploader;
use App\Support\Has;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * صور مكتبة الوسائط بخلفية شفافة (PNG بألوان محدودة) طلعت نسختها الصغيرة (‎-thumb) بخلفية سوداء في بطاقات المنتجات وشريط الصور.
 * يعيد بناء النسخة الصغيرة من الصورة الكبيرة فقط لما تكون الكبيرة شفافة والصغيرة لا (الصور نفسها والبيانات لا تتغير).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Has::table('media') || ! function_exists('imagecreatefromstring')) {
            return;
        }
        @set_time_limit(900);
        $u = app(ImageUploader::class);
        DB::table('media')->whereNotNull('thumb_path')->select('id', 'path', 'thumb_path')->orderBy('id')
            ->chunkById(100, function ($rows) use ($u) {
                foreach ($rows as $r) {
                    try {
                        $u->repairThumb($r->path, $r->thumb_path);
                    } catch (\Throwable $e) {
                        // صورة تالفة أو مفقودة: تبقى كما هي
                    }
                }
            });
    }

    public function down(): void
    {
    }
};
