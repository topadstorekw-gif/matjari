<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** أقسام المنتجات في الرئيسية: شكل بطاقات المنتجات من لوحة التحكم (config.style) ويصل للمتجر في /api/home */
class HomeProductStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $id = DB::table('products')->insertGetId(['slug' => 'p1', 'name_ar' => 'منتج', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'p1', 'price' => 5, 'stock_qty' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $base = ['source' => 'latest', 'title' => 'وصل حديثاً', 'layout' => 'carousel', 'item_limit' => 8];

        // قسم جديد بدون شكل = الكلاسيكي
        $sid = $this->postJson('/api/admin/home-sections', $base)->assertCreated()->assertJsonPath('section.style', 'classic')->json('section.id');
        $row = fn () => collect($this->getJson('/api/home')->json('sections'))->firstWhere('id', $sid);
        $this->assertSame('classic', $row()['style']);

        $this->postJson("/api/admin/home-sections/$sid", $base + ['style' => 'neon'])->assertStatus(422)
            ->assertJsonPath('error.fields.style.0', 'شكل بطاقات المنتجات غير معروف.');
        foreach (['pastel', 'line', 'overlay'] as $st) {
            $this->postJson("/api/admin/home-sections/$sid", $base + ['style' => $st])->assertOk()->assertJsonPath('section.style', $st);
            $this->assertSame($st, $row()['style']);
        }

        // التعديل بدون style يبقي الشكل السابق، وتغيير طريقة العرض من نموذج القسم لا يغيّره
        $this->postJson("/api/admin/home-sections/$sid", ['layout' => 'grid'] + $base)->assertOk()->assertJsonPath('section.style', 'overlay');
        $this->postJson('/api/admin/home-sections', $base + ['style' => 'navy'])->assertCreated()->assertJsonPath('section.style', 'navy');
    }
}
