<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** بطاقة العلامة في صفحة المنتج بالتطبيق (app_control.brand_style) وما يحتاجه كل شكل من api/products/{slug} */
class AppBrandCardTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, ?int $brand, array $over = []): string
    {
        $id = $this->postJson('/api/admin/products', $over + ['name_ar' => $name, 'price' => 5, 'stock_qty' => 3, 'is_visible' => true, 'brand_id' => $brand])->assertCreated()->json('product.id');

        return DB::table('products')->where('id', $id)->value('slug');
    }

    public function test_look_option_and_product_payload(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $brand = DB::table('brands')->insertGetId(['name' => 'Zeta', 'name_ar' => 'زيتا', 'slug' => 'zeta-x', 'color' => '#d0040e', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $slug = $this->product('الأول', $brand);
        $this->product('نافد', $brand, ['stock_qty' => 0]);
        for ($i = 0; $i < 4; $i++) {
            $this->product("منتج $i", $brand);
        }
        $this->product('مخفي', $brand, ['is_visible' => false]);
        $this->product('بدون علامة', null);
        $get = fn (?string $s = null) => $this->getJson('/api/products/'.rawurlencode($s ?? $slug))->assertOk()->json('product.brand');

        // الشكل الحالي: نفس الرد السابق بالضبط
        $this->assertSame(0, $this->getJson('/api/settings/public')->json('app.brand_style'));
        $this->assertSame(['name', 'name_ar', 'logo', 'slug'], array_keys($get()));

        $this->putJson('/api/admin/app-manage/look', ['brand_style' => 5])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/look', ['brand_style' => -1])->assertStatus(422);
        foreach ([1 => 3, 2 => 0, 3 => 0, 4 => 5] as $style => $n) {
            $this->putJson('/api/admin/app-manage/look', ['brand_style' => $style])->assertOk()
                ->assertJsonPath('control.brand_style', $style)->assertJsonPath('message', 'تم تغيير شكل بطاقة العلامة في التطبيق والمتجر.');
            $this->assertSame($style, $this->getJson('/api/settings/public')->json('app.brand_style'));
            $b = $get();
            $this->assertSame(6, $b['count'], "style $style");            // الظاهرة فقط، ومنها هذا المنتج
            $this->assertSame('#d0040e', $b['color']);
            $this->assertCount($n, $b['products']);
            $names = array_column($b['products'], 'name');
            $this->assertNotContains('الأول', $names);                     // المنتج المفتوح لا يتكرر
            $this->assertNotContains('مخفي', $names);
            if ($style === 4) {
                $this->assertSame('نافد', end($names));                    // المتوفر أولاً
            }
        }

        // علامة مخفية من اللوحة: بدون عدد ولا منتجات
        DB::table('brands')->where('id', $brand)->update(['is_active' => false]);
        $this->assertArrayNotHasKey('count', $get());
        // منتج بدون علامة
        $none = DB::table('products')->where('name_ar', 'بدون علامة')->value('slug');
        $this->assertNull($get($none));
    }
}
