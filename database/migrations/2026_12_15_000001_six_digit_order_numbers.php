<?php

use App\Services\OrderNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * أرقام الطلبات صارت 6 أرقام بدون أحرف أو شرطات (482915 بدل M-1001)
 * نحوّل الطلبات القديمة لأرقام جديدة. روابط الفواتير القديمة (n=M-1001) تظل تعمل.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')->where(fn ($q) => $q->whereNull('order_number')->orWhere('order_number', 'like', 'M-%'))
            ->orderBy('id')->pluck('id')
            ->each(fn ($id) => OrderNumber::assign((int) $id));

        if (DB::getSchemaBuilder()->hasTable('pages')) {
            DB::table('pages')->where('content', 'like', '%M-1001%')->update([
                'content' => DB::raw("REPLACE(content, '(مثل M-1001)', '(مثل 482915)')"),
            ]);
        }
    }

    public function down(): void {}
};
