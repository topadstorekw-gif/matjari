<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** صفوف أسفل صفحة المنتج: شكل بطاقات المنتجات لكل صف (blocks[].style) ويصل للمتجر في /api/products/{id}/blocks */
class ProductPageStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_block_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $ids = [];
        foreach (['p1', 'p2', 'p3'] as $s) {
            $ids[] = $id = DB::table('products')->insertGetId(['slug' => $s, 'name_ar' => 'منتج '.$s, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $s, 'price' => 5, 'stock_qty' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $blocks = fn () => collect($this->getJson("/api/products/{$ids[0]}/blocks")->json('blocks'));

        // الافتراضي: كلاسيكي
        $this->assertSame('classic', $blocks()->first()['style']);

        $row = ['id' => 'newx', 'type' => 'new_arrivals', 'title' => 'جديد', 'layout' => 'scroll', 'limit' => 6, 'enabled' => true];
        $this->putJson('/api/admin/product-page', ['blocks' => [$row + ['style' => 'neon']]])->assertStatus(422)
            ->assertJsonPath('error.fields', fn ($f) => str_contains(json_encode($f, JSON_UNESCAPED_UNICODE), 'شكل بطاقات المنتجات غير معروف.'));
        $this->putJson('/api/admin/product-page', ['blocks' => [$row + ['style' => 'polaroid']]])->assertOk()->assertJsonPath('blocks.0.style', 'polaroid');
        $this->assertSame('polaroid', $blocks()->firstWhere('id', 'newx')['style']);

        // الحفظ بدون style (تطبيق قديم) يبقي الشكل السابق
        $this->putJson('/api/admin/product-page', ['blocks' => [$row]])->assertOk()->assertJsonPath('blocks.0.style', 'polaroid');
        // صف جديد بدون style = كلاسيكي
        $this->putJson('/api/admin/product-page', ['blocks' => [$row, ['id' => null, 'type' => 'on_sale'] + $row]])->assertOk()->assertJsonPath('blocks.1.style', 'classic');
    }
}
