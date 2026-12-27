<?php

namespace Tests\Feature;

use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * أول رسم لصفحات القوائم بدون قفزة (CLS): صفحة القسم والعروض من الخادم (StoreCategoryController::prerender)،
 * بطاقات التحميل في قوالب البحث والعلامات، الصور المصغّرة image_thumb، إيقاف حركة هياكل نافذة الأقسام، ومسافة زر واتساب أسفل الفوتر
 */
class ListingFirstPaintTest extends TestCase
{
    use RefreshDatabase;

    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function product(string $slug, int $cat, float $price, ?float $old = null, ?int $brand = null): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => $slug, 'category_id' => $cat, 'brand_id' => $brand, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => $price, 'compare_at_price' => $old, 'stock_qty' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function skel(string $html): int
    {
        return substr_count($html, '<article class="pc pc-skel"');
    }

    public function test_category_page_is_prerendered_from_server(): void
    {
        // صورة القسم ونسختها الصغيرة
        $dir = public_path('uploads/media/test-cls');
        @mkdir($dir, 0777, true);
        foreach (['cat.webp', 'cat-thumb.webp'] as $f) {
            file_put_contents($this->files[] = "$dir/$f", 'x');
        }
        $root = DB::table('categories')->insertGetId(['slug' => 'phones', 'name_ar' => 'هواتف', 'image_url' => 'uploads/media/test-cls/cat.webp', 'is_active' => true]);
        $sub = DB::table('categories')->insertGetId(['slug' => 'gaming', 'name_ar' => 'هواتف الألعاب', 'parent_id' => $root, 'image_url' => 'uploads/media/test-cls/cat.webp', 'is_active' => true]);
        $brand = DB::table('brands')->insertGetId(['slug' => 'acme', 'name' => 'ACME', 'name_ar' => 'أكمي', 'is_active' => true]);
        for ($i = 1; $i <= 30; $i++) {
            $this->product("p$i", $i % 2 ? $sub : $root, 10 + $i, null, $i <= 3 ? $brand : null);
        }

        // الحقل الإضافي في الـ API (للتطبيق: لا شيء حُذف)
        $this->getJson('/api/categories/phones')->assertOk()
            ->assertJsonPath('category.image', 'uploads/media/test-cls/cat.webp')
            ->assertJsonPath('category.image_thumb', 'uploads/media/test-cls/cat-thumb.webp')
            ->assertJsonPath('children.0.image_thumb', 'uploads/media/test-cls/cat-thumb.webp')
            ->assertJsonPath('children.0.count', 15);

        $html = $this->get('/c/phones')->assertOk()->getContent();
        $this->assertSame(24, $this->skel($html));   // أول 24 بطاقة فقط مثل js/category-page.js
        $this->assertStringContainsString('<h1 id="cgTitle">هواتف</h1>', $html);
        $this->assertStringContainsString('<p class="sp-count" id="cgCount">30 منتجاً</p>', $html);
        $this->assertStringContainsString('<span aria-current="page">هواتف</span></nav>', $html);
        $this->assertStringContainsString('<span class="cg-img" id="cgImg"><img src="uploads/media/test-cls/cat-thumb.webp" alt="هواتف"></span>', $html);
        $this->assertMatchesRegularExpression('#<nav class="cg-subs" id="cgSubs" aria-label="[^"]+"><a href="/c/gaming" class="cg-sub">.*?cat-thumb\.webp.*?<small>15 منتجاً</small></a></nav>#s', $html);
        $this->assertStringContainsString('<div id="cgSubFilter"><label class="spf-check"><input type="checkbox" value="'.$sub.'"> هواتف الألعاب <span class="spf-n">(15)</span></label></div>', $html);
        $this->assertStringContainsString('<div id="cgBrands"><label class="spf-check"><input type="checkbox" value="'.$brand.'"> أكمي <span class="spf-n">(3)</span></label></div>', $html);
        $this->assertStringContainsString('<button type="button" class="cg-more" id="cgMore">عرض المزيد (6)</button>', $html);
        $this->assertStringContainsString('<div class="cbox sp-empty" id="cgEmpty" hidden>', $html);
        $this->assertStringContainsString('<div class="sp-tools">', $html);
        $this->assertStringContainsString('<legend id="cgSubLegend">القسم الفرعي</legend>', $html);
        $this->assertStringNotContainsString('CG_SKEL', $html);
        $this->assertStringNotContainsString('<option value="discount" selected>', $html);

        // قسم فاضي: صندوق «لا توجد منتجات» من الخادم بدون بطاقات تحميل
        DB::table('categories')->insert(['slug' => 'empty', 'name_ar' => 'فاضي', 'is_active' => true]);
        $html = $this->get('/c/empty')->assertOk()->getContent();
        $this->assertSame(0, $this->skel($html));
        $this->assertStringContainsString('id="cgGrid" hidden>', $html);
        $this->assertStringContainsString('<div class="cbox sp-empty" id="cgEmpty">', $html);
        $this->assertStringContainsString('<div class="sp-tools" hidden>', $html);
        $this->assertStringContainsString('id="spFilters" aria-label="تصفية المنتجات" hidden>', $html);
        $this->assertStringContainsString('<p class="sp-count" id="cgCount">لا توجد منتجات</p>', $html);
        $this->assertStringContainsString('id="cgSubs" aria-label="الأقسام الفرعية" hidden>', $html);
        $this->assertStringContainsString('<span class="cg-img" id="cgImg" hidden></span>', $html);

        // قسم غير موجود: القالب كما هو (js/category-page.js يعرض «غير موجود»)
        $this->assertSame(8, $this->skel($this->get('/c/nope')->assertNotFound()->getContent()));
    }

    public function test_deals_page_is_prerendered_from_server(): void
    {
        $cat = DB::table('categories')->insertGetId(['slug' => 'acc', 'name_ar' => 'إكسسوارات', 'is_active' => true]);
        $this->product('a', $cat, 5, 10);
        $this->product('b', $cat, 9, 10);
        $this->product('c', $cat, 9, null);

        $html = $this->get('/deals')->assertOk()->getContent();
        $this->assertSame(2, $this->skel($html));
        $this->assertStringContainsString('<div class="sp-head cbox cg-head cg-deals">', $html);
        $this->assertStringContainsString('<p class="sp-count" id="cgCount">منتجان</p>', $html);
        $this->assertStringContainsString('<p class="cg-desc" id="cgDesc">كل المنتجات المخفّضة في مكان واحد — خصومات حتى 50%.</p>', $html);
        $this->assertMatchesRegularExpression('#<span class="cg-img" id="cgImg"><svg #', $html);
        $this->assertStringContainsString('<option value="discount" selected>', $html);
        $this->assertStringContainsString('<legend id="cgSubLegend">القسم</legend>', $html);
        $this->assertStringContainsString('id="cgSubs" aria-label="الأقسام الفرعية" hidden>', $html);   // العروض بدون شريط أقسام
        $this->assertStringContainsString('<script>window.__CATEGORY__=', $html);

        // بدون عروض
        DB::table('product_variants')->update(['compare_at_price' => null]);
        $html = $this->get('/deals')->assertOk()->getContent();
        $this->assertSame(0, $this->skel($html));
        $this->assertStringContainsString('<h2 id="cgEmptyTitle">لا توجد عروض حالياً</h2>', $html);
        $this->assertStringContainsString('<div class="cbox sp-empty" id="cgEmpty">', $html);
        $this->assertStringContainsString('<p class="cg-desc" id="cgDesc" hidden></p>', $html);
    }

    public function test_templates_css_and_whatsapp_padding(): void
    {
        // البحث والعلامات: بطاقات التحميل من القالب
        $this->assertSame(8, $this->skel($this->get('/search?q=x')->assertOk()->getContent()));
        $brands = $this->get('/brands')->assertOk()->getContent();
        $this->assertSame(4, substr_count($brands, '<span class="bp-card skel-box"'));
        $this->assertStringContainsString('<span class="bp-total" id="bpTotal">جارٍ التحميل…</span>', $brands);

        $css = file_get_contents(public_path('css/style.css'));
        $this->assertStringContainsString('body:not(.drawer-open) .drawer .skel-box::before { animation: none; }', $css);
        // اللمعة طبقة تتحرك بـ transform، والرئيسية تعرض المربعات نصف ثانية إلا عند الرجوع
        $this->assertStringContainsString('@keyframes skel { from { transform: translateX(100%); } to { transform: translateX(-100%); } }', $css);
        $this->assertStringContainsString("const hold = inline && !back && !root.hasAttribute('data-quick') ? 500 : 0;", file_get_contents(public_path('js/home.js')));
        $this->assertStringContainsString('body:has(#cgGrid > .pc-skel, #spGrid > .pc-skel) .site-footer', $css);
        $this->assertStringContainsString('html:not(.site-fail) .site-footer:has(#ftMid:empty)', $css);

        $js = file_get_contents(public_path('js/brands-page.js'));
        $this->assertStringContainsString('b.logo_thumb || b.logo', $js);
        $this->assertStringContainsString('loading="lazy"', $js);

        // زر واتساب: سكربت المسافة أسفل الفوتر مرة واحدة مع الزر فقط
        $s = app(Settings::class);
        $s->set('footer', ['whatsapp' => '96551234567'] + $s->get('footer'));
        foreach (['/', '/cart', '/deals', '/search'] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertSame(1, substr_count($html, '.site-footer .footer-bottom'), $url);
        }
        $s->set('store', ['phone' => ''] + $s->get('store'));
        $s->set('footer', ['whatsapp' => ''] + $s->get('footer'));
        $this->assertStringNotContainsString('.site-footer .footer-bottom', $this->get('/')->getContent());
    }
}
