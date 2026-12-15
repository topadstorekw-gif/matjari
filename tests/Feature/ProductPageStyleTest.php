<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تصميم صفحة المنتج من لوحة التحكم ← واجهة المتجر: appearance.product_style، والخادم يضيف pp-<style> على main.product-page */
class ProductPageStyleTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_page_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $id = DB::table('products')->insertGetId(['slug' => 'pp-1', 'name_ar' => 'منتج', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'PP1', 'price' => 5, 'stock_qty' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertCount(6, Site::PRODUCT_STYLES);
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.product_style', 'classic');
        $this->assertStringContainsString('<main class="cart-page product-page">', $this->get('/p/pp-1')->getContent());

        $this->putJson('/api/admin/appearance', ['product_style' => 'bad'])->assertStatus(422)->assertJsonPath('error.fields.product_style.0', 'تصميم صفحة المنتج غير معروف.');
        $this->putJson('/api/admin/appearance', ['product_style' => 'dark'])->assertOk()
            ->assertJsonPath('appearance.product_style', 'dark')->assertJsonPath('appearance.dark_mode', true)->assertJsonPath('message', 'تم حفظ تصميم صفحة المنتج.');
        $this->assertStringContainsString('<main class="cart-page product-page pp-dark">', $this->get('/p/pp-1')->getContent());
        // الصفحات الأخرى لا تتأثر
        $this->assertStringNotContainsString('pp-dark', $this->get('/cart')->getContent());

        // تغيير مفتاح آخر يبقي التصميم
        $this->putJson('/api/admin/appearance', ['old_price' => false])->assertOk()->assertJsonPath('appearance.product_style', 'dark');
        $this->putJson('/api/admin/appearance', ['product_style' => 'classic'])->assertOk();
        $this->assertStringContainsString('<main class="cart-page product-page">', $this->get('/p/pp-1')->getContent());
    }
}
