<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreProductController;
use App\Models\Admin;
use App\Services\SpecDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تصميم صفحة المنتج «عصري» (modern) + «تصميم المواصفات» للمنتج (products.spec_design، App\Services\SpecDesign) */
class ProductModernStyleTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): Admin
    {
        return Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
    }

    private function base(array $over = []): array
    {
        return $over + ['name_ar' => 'شاحن 80 واط', 'price' => 49, 'stock_qty' => 5, 'is_visible' => true, 'specs' => [['k' => 'القدرة', 'v' => '80W']]];
    }

    public function test_clean_spec_design(): void
    {
        $this->assertNull(SpecDesign::clean(null));
        $this->assertNull(SpecDesign::clean(['title' => '  ', 'chips' => [['icon' => 'bolt', 'title' => '', 'text' => '']], 'side' => ['title' => '']]));

        $d = SpecDesign::clean([
            'title' => " 80W \n", 'subtitle' => str_repeat('س', 80), 'image' => 'javascript:alert(1)',
            'chips' => [['icon' => 'nope', 'title' => 'A'], ['icon' => 'chip', 'title' => 'B'], ['icon' => 'usb', 'title' => 'C'], ['icon' => 'bolt', 'title' => 'D']],
            'cards' => [['icon' => 'shield', 'title' => 'حماية', 'text' => 'نص'], ['title' => ''], ['title' => 'ثالثة']],
            'side' => ['image' => '/uploads/media/chip.png', 'title' => 'تقنية GaN', 'text' => 'أداء أعلى'],
        ]);
        $this->assertSame('80W', $d['title']);
        $this->assertSame(60, mb_strlen($d['subtitle']));
        $this->assertNull($d['image']);                       // رابط غير آمن
        $this->assertCount(3, $d['chips']);                    // حتى 3
        $this->assertSame('check', $d['chips'][0]['icon']);   // أيقونة غير معروفة
        $this->assertSame(['حماية'], array_column($d['cards'], 'title'));   // حتى 2 والفارغ يُحذف
        $this->assertSame('/uploads/media/chip.png', $d['side']['image']);
        // صورة البطاقة وحدها محتوى (لا تُحذف)
        $this->assertSame('/uploads/media/hero.png', SpecDesign::clean(['image' => '/uploads/media/hero.png'])['image']);
    }

    public function test_script_injection_keeps_build_version(): void
    {
        // build.sh يضيف ?v= لروابط js في resources/pages — السكربت يُضاف بنفس الرقم ومرة واحدة
        $html = "<body>\n<script src=\"js/product-questions.js?v=202612201200\"></script>\n</body>";
        $out = \App\Services\Seo::modernScript($html);
        $this->assertStringContainsString("<script src=\"js/product-questions.js?v=202612201200\"></script>\n<script src=\"js/product-modern.js?v=202612201200\"></script>", $out);
        $this->assertSame($out, \App\Services\Seo::modernScript($out));
        $this->assertStringContainsString('<script src="js/product-modern.js"></script>', \App\Services\Seo::modernScript('<script src="js/product-questions.js"></script>'));
    }

    public function test_save_show_store_and_page(): void
    {
        $this->actingAs($this->owner(), 'admin');
        $sd = ['title' => '80W', 'subtitle' => 'GaN Charger', 'chips' => [['icon' => 'bolt', 'title' => '80W', 'text' => 'قوة الشحن']], 'cards' => [], 'side' => ['image' => null, 'title' => '', 'text' => '']];
        $id = $this->postJson('/api/admin/products', $this->base(['spec_design' => $sd]))->assertCreated()->json('product.id');
        $slug = DB::table('products')->where('id', $id)->value('slug');

        $this->assertSame('80W', $this->getJson("/api/admin/products/$id")->assertOk()->json('product.spec_design.title'));
        $this->assertSame('GaN Charger', StoreProductController::data($slug)['spec_design']['subtitle']);

        // الحفظ بدون الحقل لا يلمسه، والفارغ يمسحه
        $this->postJson("/api/admin/products/$id", $this->base())->assertOk();
        $this->assertSame('80W', $this->getJson("/api/admin/products/$id")->json('product.spec_design.title'));
        $this->assertSame('80W', $this->postJson("/api/admin/products/$id/duplicate")->assertCreated()->json('product.spec_design.title'));
        $this->postJson("/api/admin/products/$id", $this->base(['spec_design' => ['title' => '']]))->assertOk();
        $this->assertNull($this->getJson("/api/admin/products/$id")->json('product.spec_design'));
        $this->postJson("/api/admin/products/$id", $this->base(['spec_design' => 'x']))->assertStatus(422);

        // الشكل من لوحة التحكم ← واجهة المتجر ← تصميم صفحة المنتج
        $this->assertStringNotContainsString('js/product-modern.js', $this->get("/p/$slug")->getContent());
        $this->putJson('/api/admin/appearance', ['product_style' => 'modern'])->assertOk()->assertJsonPath('appearance.product_style', 'modern');
        $html = $this->get("/p/$slug")->assertOk()->getContent();
        $this->assertStringContainsString('<main class="cart-page product-page pp-modern">', $html);
        $this->assertSame(1, substr_count($html, '<script src="js/product-modern.js"></script>'));
        // السكربت بعد سكربتات الصفحة الأصلية
        $this->assertGreaterThan(strpos($html, 'js/product-page.js'), strpos($html, 'js/product-modern.js'));
        $this->assertStringNotContainsString('pp-modern', $this->get('/cart')->getContent());
        $this->assertStringNotContainsString('product-modern.js', $this->get('/cart')->getContent());
    }
}
