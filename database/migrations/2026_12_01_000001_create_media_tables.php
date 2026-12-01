<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مكتبة الوسائط: مجلدات + صور مع بيانات SEO (النص البديل، العنوان، الوصف)
 * المجلدات للتنظيم فقط داخل قاعدة البيانات؛ نقل صورة بين المجلدات لا يغيّر رابطها
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_folders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('media_folders')->nullOnDelete();
            $t->string('name', 80);
            $t->timestamps();
            $t->index('parent_id');
        });

        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('folder_id')->nullable()->constrained('media_folders')->nullOnDelete();
            $t->string('path');                          // uploads/media/2026/12/gaming-headset-x7k2.webp
            $t->string('thumb_path')->nullable();        // نسخة صغيرة لعرض المكتبة بسرعة
            $t->string('original_name');
            $t->string('mime', 50);
            $t->unsignedInteger('size');                 // بالبايت
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->string('alt', 160)->nullable();          // النص البديل: أهم شيء لمحركات البحث وقارئات الشاشة
            $t->string('title', 160)->nullable();
            $t->text('description')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('admins')->nullOnDelete();
            $t->timestamps();
            $t->index(['folder_id', 'created_at']);
        });

        Schema::table('categories', function (Blueprint $t) {
            $t->foreignId('media_id')->nullable()->after('image_url')->constrained('media')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $t) {
            $t->dropConstrainedForeignId('media_id');
        });
        Schema::dropIfExists('media');
        Schema::dropIfExists('media_folders');
    }
};
