<?php

use App\Services\Systempos\Sales;
use Illuminate\Database\Migrations\Migration;

/**
 * تنظيف إجباري للأرقام التسلسلية والضمان المعلّقة: فاتورتها محذوفة/ملغاة/مرتجعة.
 * المسجّل عند البيع يُحذف، والمستلم من فاتورة شراء يرجع «في المخزون».
 */
return new class extends Migration
{
    public function up(): void
    {
        Sales::pruneSerials();
    }

    public function down(): void
    {
        // لا رجوع: بيانات مُنظّفة
    }
};
