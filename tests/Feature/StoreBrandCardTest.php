<?php

namespace Tests\Feature;

use App\Services\BrandCard;
use App\Services\Settings;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** بطاقة العلامة في صفحة المنتج بالمتجر (نفس شكل التطبيق app_control.brand_style) وأقسام العلامة أعلى صفحتها /b/{slug} */
class StoreBrandCardTest extends TestCase
{
    use RefreshDatabase;

    private int $brand;

    private function product(string $slug, ?int $cat = null, array $v = []): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'اسم <'.$slug.'>', 'brand_id' => $this->brand, 'category_id' => $cat, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert($v + ['product_id' => $id, 'sku' => $slug, 'price' => 12.5, 'stock_qty' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_images')->insert(['product_id' => $id, 'url' => "uploads/pic-$slug.webp", 'sort_order' => 0]);

        return $id;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->brand = DB::table('brands')->insertGetId(['name' => 'Zeta', 'name_ar' => 'زيتا & "شركاه"', 'slug' => 'zeta-x', 'logo_url' => 'uploads/zeta.webp', 'color' => '#d0040e', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function look(int $brand, string $page = 'classic'): void
    {
        app(Settings::class)->set('app_control', ['brand_style' => 0, 'brand_style_web' => $brand]);
        app(Settings::class)->set('appearance', ['product_style' => $page]);
    }

    public function test_card_in_every_product_page_design(): void
    {
        $this->product('main');
        for ($i = 1; $i <= 5; $i++) {
            $this->product("o$i", null, ['compare_at_price' => $i === 1 ? 20 : null]);
        }
        foreach (Site::PRODUCT_STYLES as $page) {
            foreach ([0, 1, 2, 3, 4] as $style) {
                $this->look($style, $page);
                $html = $this->get('/p/main')->assertOk()->getContent();
                $at = "$page $style";
                $this->assertStringContainsString('id="pdBrand" href="/b/zeta-x"', $html, $at);
                if ($style === 0) {
                    $this->assertStringNotContainsString('class="bdc', $html, $at);
                    $this->assertStringNotContainsString('"pics"', $html, $at);

                    continue;
                }
                $this->assertSame(1, substr_count($html, 'class="bdc bdc-'.$style.'"'), $at);
                $info = strpos($html, '<div class="pd-info">');
                $card = strpos($html, 'class="bdc bdc-');
                $this->assertTrue($info < strpos($html, 'id="pdTitle"') && strpos($html, 'id="pdTitle"') < $card && $card < strpos($html, 'id="pdPrice"'), $at);
                $this->assertStringContainsString('<b>زيتا &amp; &quot;شركاه&quot;</b><small>6 منتجات</small>', $html, $at);
                $this->assertSame(1, substr_count($html, '<span>تصفح جميع منتجات هذه العلامة التجارية</span>'), $at);
                // جوجل: لا صورة لمنتج ثاني في الصفحة قبل حركة العميل (بياناتها فقط)
                $body = preg_replace('#<script>window\.__PRODUCT__.*?</script>#s', '', $html);
                $this->assertStringNotContainsString('pic-o', $body, $at);
                $this->assertSame([1 => 3, 2 => 0, 3 => 0, 4 => 5][$style], substr_count($html, 'data-pic="'), $at);
                $this->assertSame([1 => 3, 2 => 0, 3 => 0, 4 => 5][$style], preg_match_all('#uploads/pic-o\d\.webp#', $html), $at);
                $this->assertStringNotContainsString('<o1>', $body, $at);
            }
        }
        $this->look(4);
        $html = $this->get('/p/main')->getContent();
        $this->assertStringContainsString('<span class="bdc-pn">اسم &lt;o1&gt;</span><b class="bdc-pr sale">12.500 د.ك</b>', $html);
        $this->assertStringContainsString('href="/p/o2"', $html);
        $this->look(1);
        $this->assertStringContainsString('<span class="bdc-n bdc-n3 bdc-max"><bdi dir="ltr">+3</bdi></span>', $this->get('/p/main')->getContent());
        $this->look(3);
        $this->assertStringContainsString('--bdc-bg:#d0040e;--bdc-fg:#ffffff;--bdc-ln:#d83139;--bdc-ar:#0f1111', $this->get('/p/main')->getContent());
    }

    public function test_store_and_app_styles_are_separate(): void
    {
        $slug = 'main';
        $this->product($slug);
        $this->product('o1');
        $this->actingAs(\App\Models\Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $put = fn (array $d) => $this->putJson('/api/admin/app-manage/look', $d);
        $web = fn () => preg_match('#class="bdc bdc-(\d)"#', $this->get('/p/main')->getContent(), $m) ? (int) $m[1] : 0;
        $app = fn () => $this->getJson('/api/settings/public')->json('app.brand_style');

        app(Settings::class)->set('app_control', ['brand_style' => 4]);        // حفظ قديم: المتجر مثل التطبيق
        $this->assertSame([4, 4], [$app(), $web()]);
        $put(['brand_style' => 2])->assertOk();                                // تغيير التطبيق وحده لا يغيّر المتجر
        $this->assertSame([2, 4], [$app(), $web()]);
        $put(['brand_style_web' => 3])->assertOk()->assertJsonPath('message', 'تم تغيير شكل بطاقة العلامة في المتجر.');
        $this->assertSame([2, 3], [$app(), $web()]);
        $this->assertSame([], $this->getJson('/api/products/main')->json('product.brand.products'));
        $put(['brand_style' => 1])->assertOk();
        $this->assertSame([1, 3], [$app(), $web()]);
        $this->assertCount(1, $this->getJson('/api/products/main')->json('product.brand.products'));
        $put(['brand_style_web' => 0])->assertOk();
        $this->assertSame([1, 0], [$app(), $web()]);
        $put(['brand_style_web' => 5])->assertStatus(422);
        $put([])->assertStatus(422);
    }

    public function test_brand_without_products_logo_or_visibility(): void
    {
        $this->product('main');
        DB::table('brands')->update(['logo_url' => null, 'color' => null]);
        foreach ([1, 2, 3, 4] as $style) {
            $this->look($style);
            $html = $this->get('/p/main')->assertOk()->getContent();
            $this->assertStringContainsString('منتج واحد</small>', $html);
            $this->assertStringNotContainsString('bdc-row', $html);
            $this->assertStringNotContainsString('bdc-ps', $html);
        }
        // علامة مخفية: صفحتها لا تفتح، فيبقى شعارها الأصلي في الصفحة
        DB::table('brands')->update(['is_active' => false]);
        $this->assertStringNotContainsString('class="bdc', $this->get('/p/main')->assertOk()->getContent());
        // منتج بدون علامة
        DB::table('products')->update(['brand_id' => null]);
        $this->assertStringNotContainsString('class="bdc', $this->get('/p/main')->assertOk()->getContent());
    }

    public function test_text_colour_is_readable_and_colour_is_safe(): void
    {
        $this->assertSame(['#d0040e', '#ffffff', '#d83139'], BrandCard::colors('#D0040E'));
        $this->assertSame(['#ffd814', '#0f1111', '#d4b413'], BrandCard::colors('#ffd814'));
        $this->assertSame(['#ffffff', '#0f1111', '#d4d4d4'], BrandCard::colors('#ffffff'));
        $this->assertSame(['#232f3e', '#ffffff', '#4b5461'], BrandCard::colors(''));
        $this->assertSame(['#232f3e', '#ffffff', '#4b5461'], BrandCard::colors('red;"><script>'));
    }

    public function test_brand_page_categories(): void
    {
        $a = DB::table('categories')->insertGetId(['slug' => 'ca', 'name_ar' => 'شواحن <1>', 'image_url' => 'uploads/ca.webp', 'is_active' => true]);
        $b = DB::table('categories')->insertGetId(['slug' => 'cb', 'name_ar' => 'كابلات', 'is_active' => true]);
        $this->product('p1', $a);
        $this->product('p2', $a);
        $this->product('p3', $b);
        $this->assertArrayHasKey('image_thumb', $this->getJson('/api/brands/zeta-x')->assertOk()->json('children.0'));

        $html = $this->get('/b/zeta-x')->assertOk()->getContent();
        $this->assertStringContainsString('<div class="cg-bs" id="cgBs" role="group" aria-label="أقسام العلامة"><button', $html);
        $this->assertStringContainsString('data-sub="0" aria-pressed="true"', $html);
        $this->assertStringContainsString('<b>الكل</b><small>3 منتجات</small>', $html);
        $this->assertStringContainsString('data-sub="'.$a.'" aria-pressed="false"><span class="cg-bc-im"><img src="uploads/ca.webp" alt=""></span><span class="cg-bc-t"><b>شواحن &lt;1&gt;</b><small>منتجان</small>', $html);
        $this->assertStringContainsString('<i>ك</i></span><span class="cg-bc-t"><b>كابلات</b><small>منتج واحد</small>', $html);
        $this->assertMatchesRegularExpression('#id="cgSubs"[^>]* hidden>#', $html);

        // القسم والعلامة بدون منتجات: بدون الشريط
        $this->assertStringContainsString('aria-label="أقسام العلامة" hidden></div>', $this->get('/c/ca')->assertOk()->getContent());
        DB::table('products')->update(['is_visible' => false]);
        $this->assertStringContainsString('aria-label="أقسام العلامة" hidden></div>', $this->get('/b/zeta-x')->assertOk()->getContent());
        $this->get('/b/none')->assertNotFound();
    }
}
