<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** حذف قسم «الجرد» بطلب المالك: جدولا pos_stock_count_items و pos_stock_counts (حركات المخزون السابقة من نوع «جرد» تبقى في السجل) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('pos_stock_count_items');
        Schema::dropIfExists('pos_stock_counts');
    }

    public function down(): void
    {
        // لا رجوع: القسم محذوف
    }
};
