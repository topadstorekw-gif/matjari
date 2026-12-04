<?php

use Illuminate\Database\Migrations\Migration;

/**
 * صفحة دخول لوحة التحكم لم تعد ملفاً عاماً (public_html/admin.html)، صارت تُعرض من /admin أو الرابط السري فقط.
 * رفع النسخة الجديدة لا يحذف الملف القديم من السيرفر، فنحذفه هنا.
 */
return new class extends Migration
{
    public function up(): void
    {
        $file = public_path('admin.html');
        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function down(): void {}
};
