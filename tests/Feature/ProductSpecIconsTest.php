<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreProductController;
use App\Models\Admin;
use App\Services\SpecIcons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** جدول المواصفات لكل تصاميم صفحة المنتج (js/spec-table.js) + أيقونة لكل مواصفة (products.specs[].icon، App\Services\SpecIcons) */
class ProductSpecIconsTest extends TestCase
{
    use RefreshDatabase;

    private function base(array $specs): array
    {
        return ['name_ar' => 'شاحن', 'price' => 10, 'stock_qty' => 3, 'is_visible' => true, 'specs' => $specs];
    }

    public function test_icon_keys_match_store_script(): void
    {
        preg_match_all("/^    (\\w+): \\['/m", file_get_contents(public_path('js/spec-table.js')), $m);
        $this->assertSame(SpecIcons::KEYS, $m[1]);
    }

    public function test_save_icons_and_keep_them_when_app_sends_none(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $id = $this->postJson('/api/admin/products', $this->base([
            ['k' => 'القدرة', 'v' => '80W', 'icon' => 'zap'], ['k' => 'اللون', 'v' => 'أسود', 'icon' => 'nope'], ['k' => 'الوزن', 'v' => 'خفيف', 'icon' => ''],
        ]))->assertCreated()->json('product.id');
        $specs = $this->getJson("/api/admin/products/$id")->assertOk()->json('product.specs');
        $this->assertSame(['k' => 'القدرة', 'v' => '80W', 'icon' => 'zap'], $specs[0]);
        $this->assertSame(['k' => 'اللون', 'v' => 'أسود'], $specs[1]);     // أيقونة غير معروفة = تلقائية
        $this->assertSame(['k' => 'الوزن', 'v' => 'خفيف'], $specs[2]);
        $slug = \DB::table('products')->where('id', $id)->value('slug');
        $this->assertSame('zap', StoreProductController::data($slug)['specs'][0]['icon']);

        // تطبيق الإدارة يرسل المواصفات بدون icon ← الأيقونة المحفوظة لنفس الاسم تبقى
        $this->postJson("/api/admin/products/$id", $this->base([['k' => 'القدرة', 'v' => '65W'], ['k' => 'جديد', 'v' => 'x']]))->assertOk();
        $specs = $this->getJson("/api/admin/products/$id")->json('product.specs');
        $this->assertSame(['k' => 'القدرة', 'v' => '65W', 'icon' => 'zap'], $specs[0]);
        $this->assertSame(['k' => 'جديد', 'v' => 'x'], $specs[1]);

        // اسمان متشابهان: كل صف يأخذ أيقونته (نفس الاسم والقيمة أولاً)
        $this->postJson("/api/admin/products/$id", $this->base([['k' => 'المنفذ', 'v' => 'USB-C', 'icon' => 'usb'], ['k' => 'المنفذ', 'v' => 'Lightning', 'icon' => 'cable']]))->assertOk();
        $this->postJson("/api/admin/products/$id", $this->base([['k' => 'المنفذ', 'v' => 'Lightning'], ['k' => 'المنفذ', 'v' => 'USB-C']]))->assertOk();
        $this->assertSame(['cable', 'usb'], array_column($this->getJson("/api/admin/products/$id")->json('product.specs'), 'icon'));

        // اللوحة ترسل icon فارغة = تلقائية (تُمسح)
        $this->postJson("/api/admin/products/$id", $this->base([['k' => 'القدرة', 'v' => '65W', 'icon' => '']]))->assertOk();
        $this->assertSame([['k' => 'القدرة', 'v' => '65W']], $this->getJson("/api/admin/products/$id")->json('product.specs'));
    }

    public function test_product_page_and_dashboard_load_spec_table(): void
    {
        $page = file_get_contents(resource_path('pages/product.html'));
        $this->assertLessThan(strpos($page, 'js/product-page.js'), strpos($page, 'js/spec-table.js'));
        $this->assertStringContainsString('<div class="pd-specs" id="pdSpecs"></div>', $page);
        $dash = file_get_contents(public_path('dashboard.html'));
        $this->assertLessThan(strpos($dash, 'js/dashboard-products.js'), strpos($dash, 'js/spec-table.js'));
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertStringContainsString('.pst > div {', $css);
        $this->assertStringNotContainsString('.pd-specs td', $css);
    }
}
