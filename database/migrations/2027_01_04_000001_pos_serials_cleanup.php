<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تنظيف الأرقام التسلسلية: ما رجع (مرتجع) أو بقي «مباع» على فاتورة ملغاة/محذوفة يُحذف من القاعدة
 * (أو يرجع «في المخزون» إن كان مستلماً من فاتورة شراء)، حتى يُقبل الرقم نفسه في بيعة جديدة.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pos_serials')) {
            return;
        }
        $stale = fn () => DB::table('pos_serials')->where(fn ($w) => $w->where('status', 'returned')
            ->orWhere(fn ($x) => $x->where('status', 'sold')->where(fn ($y) => $y->whereNull('sale_id')
                ->orWhereNotExists(fn ($z) => $z->from('pos_sales as s')->whereColumn('s.id', 'pos_serials.sale_id')->where('s.status', 'completed')))));
        $stale()->whereNull('purchase_id')->delete();
        $stale()->whereNotNull('purchase_id')->update(['status' => 'in_stock', 'sale_id' => null, 'sold_at' => null, 'warranty_until' => null, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // لا رجوع: بيانات مُنظّفة
    }
};
