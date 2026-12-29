<?php

namespace Tests\Feature;

use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * صفحة المنتج تُرسم من الخادم بنفس محتوى product-page.js (بدون قفز «أضف للسلة» عند التحميل)،
 * وترتيب «عصري» من الخادم، وملفات «المنتج الخارق» فقط للمنتج الخارق.
 */
class ProductPageSsrTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, array $p = [], array $v = [], array $imgs = ['uploads/a.webp', 'uploads/b.webp']): int
    {
        $id = DB::table('products')->insertGetId($p + ['slug' => $slug, 'name_ar' => 'شاحن "برو" & كيبل', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert($v + ['product_id' => $id, 'sku' => 'AB-'.$slug, 'price' => 12.5, 'compare_at_price' => 15.75, 'stock_qty' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($imgs as $i => $u) {
            DB::table('product_images')->insert(['product_id' => $id, 'url' => $u, 'alt_ar' => null, 'sort_order' => $i]);
        }

        return $id;
    }

    private function rich(): void
    {
        $b = DB::table('brands')->insertGetId(['name' => 'Ugreen', 'name_ar' => 'يوجرين', 'slug' => 'ssr-brand', 'logo_url' => '/uploads/logo.png', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $c1 = DB::table('categories')->insertGetId(['name_ar' => 'إكسسوارات', 'slug' => 'ssr-acc', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $c2 = DB::table('categories')->insertGetId(['name_ar' => 'شواحن', 'slug' => 'شواحن', 'parent_id' => $c1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->product('rich', ['brand_id' => $b, 'category_id' => $c2, 'warranty_months' => 24, 'short_description' => 'شحن <سريع>',
            'highlights' => json_encode(['قوة 65 واط', 'منفذ & آخر'], JSON_UNESCAPED_UNICODE), 'rating_avg' => 4.3, 'rating_count' => 12]);
    }

    public function test_product_content_is_in_the_html(): void
    {
        app(Settings::class)->set('features', ['low_stock' => true, 'low_stock_max' => 5]);
        $this->rich();
        $html = $this->get('/p/rich')->assertOk()->getContent();

        // نفس markup اللي يكتبه product-page.js (المسار، الاسم، العلامة، الرمز، السعر والخصم، التوفر، الضمان، الوصف، المزايا)
        $this->assertStringContainsString('<nav class="crumbs" aria-label="مسار الصفحة" id="pdCrumbs"><a href="/">الرئيسية</a><span aria-hidden="true">‹</span><a href="/c/ssr-acc">إكسسوارات</a><span aria-hidden="true">‹</span><a href="/c/%D8%B4%D9%88%D8%A7%D8%AD%D9%86">شواحن</a><span aria-hidden="true">‹</span><b class="crumb-cur">شاحن &quot;برو&quot; &amp; كيبل</b></nav>', $html);
        $this->assertStringContainsString('<h1 class="pd-title" id="pdTitle">شاحن &quot;برو&quot; &amp; كيبل</h1>', $html);
        $this->assertStringContainsString('<a class="pd-brand" id="pdBrand" href="/b/ssr-brand"><img src="/uploads/logo.png" alt="" loading="lazy">Ugreen</a>', $html);
        $this->assertStringContainsString('<span id="pdSku" dir="ltr">AB-rich</span>', $html);
        $this->assertStringContainsString('id="pdSkuCopy" aria-label="نسخ رمز المنتج" title="نسخ"><svg', $html);
        $this->assertStringContainsString('<b class="pd-price" id="pdPrice">12.500 د.ك</b>', $html);
        $this->assertStringContainsString('<s class="pd-old" id="pdOld">15.750 د.ك</s>', $html);
        $this->assertStringContainsString('<em class="pd-off" id="pdOff">خصم <bdi dir="ltr">21%</bdi></em>', $html);
        $this->assertStringContainsString('<p class="pd-stock low" id="pdStock" data-st="● متبقي 3 قطع فقط" data-k="low"><i>● </i>متبقي 3 قطع<u> فقط</u></p>', $html);
        $this->assertStringContainsString('<b>ضمان سنتين</b>', $html);
        $this->assertStringNotContainsString('id="pdWarranty" hidden', $html);
        $this->assertStringContainsString('<p class="pd-short" id="pdShort">شحن &lt;سريع&gt;</p>', $html);
        $this->assertStringContainsString('<ul class="pd-features" id="pdHighlights"><li>قوة 65 واط</li><li>منفذ &amp; آخر</li></ul>', $html);
        // التقييم بجانب الاسم (product-reviews.js)
        $this->assertStringContainsString('<a class="pd-rate" id="pdRate" href="#reviews"><span class="rv-stars"><span class="rv-stars-in" style="--p:86%" role="img" aria-label="٤٫٣ من 5 نجوم"></span></span><b>٤٫٣</b><span class="pd-rate-n">(١٢ تقييم)</span></a>', $html);
        // الصور: المصغّرات والعدّاد والأسهم، والصورة الرئيسية بنصها البديل
        $this->assertStringContainsString('<button type="button" role="tab" class="pd-thumb on" aria-selected="true" aria-label="الصورة 1" data-i="0"><img src="uploads/a.webp" alt="" loading="lazy"></button><button type="button" role="tab" class="pd-thumb" aria-selected="false" aria-label="الصورة 2" data-i="1"><img src="uploads/b.webp" alt="" loading="lazy"></button>', $html);
        $this->assertStringContainsString('<span class="pd-count" id="pdCount">1 / 2</span>', $html);
        $this->assertStringContainsString('id="pdPrev" aria-label', $html);
        $this->assertMatchesRegularExpression('#<img id="pdImg" src="[^"]*/uploads/a\.webp" alt="شاحن &quot;برو&quot; &amp; كيبل" fetchpriority="high">#', $html);
        $this->assertStringContainsString('<button type="button" id="pdMinus" disabled aria-label', $html);
        $this->assertStringContainsString('<button type="button" id="pdPlus" aria-label', $html);

        // «آخر قطعة» موقوف من الإعدادات
        app(Settings::class)->set('features', ['low_stock' => false]);
        $this->assertStringContainsString('<p class="pd-stock in" id="pdStock" data-st="● متوفر في المخزون" data-k="in"><i>● </i>متوفر<u> في المخزون</u></p>', $this->get('/p/rich')->getContent());

        // واجهة التطبيق لم تتغير
        $this->assertSame(['id', 'slug', 'name', 'name_en', 'short_description', 'description', 'highlights', 'specs', 'super', 'spec_design', 'meta_title', 'meta_description', 'price', 'old', 'sku', 'stock', 'preorder', 'preorder_note', 'warranty_months', 'weight_grams', 'brand', 'images', 'categories', 'rating', 'updated_at'],
            array_keys($this->getJson('/api/products/rich')->assertOk()->json('product')));
    }

    public function test_google_gets_the_product_own_image_as_primary(): void
    {
        $page = function (string $slug): ?array {
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#su', $this->get('/p/'.$slug)->assertOk()->getContent(), $m);

            return collect($m[1])->map(fn ($j) => json_decode($j, true, 512, JSON_THROW_ON_ERROR))->firstWhere('@type', 'WebPage');
        };
        $this->product('primary');
        $this->product('no-image', [], [], []);

        $w = $page('primary');
        $this->assertSame(url('/p/primary'), $w['url']);
        $this->assertSame(['@type' => 'ImageObject', 'url' => url('/uploads/a.webp'), 'contentUrl' => url('/uploads/a.webp')], $w['primaryImageOfPage']);
        $this->assertNull($page('no-image'));
    }

    public function test_other_products_images_stay_out_of_the_page_google_reads(): void
    {
        $this->product('mine');
        $this->product('other', [], [], ['uploads/other-product.webp']);

        // HTML من الخادم: صور المنتج نفسه فقط
        $html = $this->get('/p/mine')->assertOk()->getContent();
        $this->assertStringContainsString('uploads/a.webp', $html);
        $this->assertStringNotContainsString('other-product.webp', $html);

        // صفوف «الأكثر مبيعاً» و«يشترون أيضاً» بالجافاسكربت: صورها محجوزة إلى أن يتحرك العميل (بعد رسم الصفوف والأسهم مباشرة)
        $js = (string) file_get_contents(public_path('js/product-page.js'));
        $this->assertMatchesRegularExpression('#Catalog\.arrows\(rows\);\s*holdImgs\(\);#', $js);
        // حركة ماوس مسافتها صفر (يرسلها المتصفح بدون شاشة من نفسه) لا تُحسب حركة عميل
        $this->assertStringContainsString('if (e.movementX === 0 && e.movementY === 0) return;', $js);
    }

    public function test_single_image_out_of_stock_and_preorder(): void
    {
        app(Settings::class)->set('features', ['back_in_stock' => true]);
        $this->product('one', ['name_ar' => 'منتج'], ['sku' => '', 'stock_qty' => 0, 'compare_at_price' => null], ['uploads/a.webp']);
        $html = $this->get('/p/one')->assertOk()->getContent();
        $this->assertStringContainsString('<span class="pd-count" id="pdCount" hidden>1 / 1</span>', $html);
        $this->assertStringContainsString('id="pdPrev" hidden aria-label', $html);
        $this->assertStringContainsString('id="pdNext" hidden aria-label', $html);
        $this->assertStringContainsString('<span id="pdSku" dir="ltr">—</span>', $html);
        $this->assertStringContainsString('id="pdSkuCopy" aria-label="نسخ رمز المنتج" title="نسخ" hidden>', $html);
        $this->assertStringContainsString('<a class="pd-brand" id="pdBrand" href="#" hidden></a>', $html);
        $this->assertStringContainsString('<p class="pd-stock out" id="pdStock" data-st="● غير متوفر حالياً" data-k="out"><i>● </i>غير متوفر<u> حالياً</u></p>', $html);
        $this->assertStringContainsString('<s class="pd-old" id="pdOld" hidden></s>', $html);
        $this->assertStringContainsString('<p class="pd-short" id="pdShort" hidden></p>', $html);
        // «أعلمني عند التوفر» ظاهر من البداية (مفعّل)، ومخفي إذا أوقفه التاجر
        $this->assertStringContainsString('<form class="pd-notify" id="pdNotify" novalidate>', $html);
        app(Settings::class)->set('features', ['back_in_stock' => false]);
        $this->assertStringContainsString('<form class="pd-notify" id="pdNotify" hidden novalidate>', $this->get('/p/one')->getContent());

        // الحجز المسبق بدون صور: الصورة البديلة، والملاحظة في نص التوفر
        $this->product('pre', ['name_ar' => 'حجز', 'preorder' => true, 'preorder_note' => 'خلال أسبوع'], ['stock_qty' => 0], []);
        $pre = $this->get('/p/pre')->assertOk()->getContent();
        $this->assertStringContainsString('<p class="pd-stock low" id="pdStock" data-st="● متاح للحجز المسبق — خلال أسبوع" data-k="pre"><i>● </i>متاح للحجز المسبق — خلال أسبوع</p>', $pre);
        $this->assertStringContainsString('<img id="pdImg" src="data:image/svg+xml,%3Csvg', $pre);
        $this->assertStringContainsString('<button type="button" id="pdPlus" aria-label', $pre);   // الحجز: حتى 5 قطع
    }

    public function test_modern_layout_comes_from_the_server(): void
    {
        $this->rich();
        DB::table('products')->where('slug', 'rich')->update(['specs' => json_encode([['k' => 'القدرة', 'v' => '65W']], JSON_UNESCAPED_UNICODE)]);
        app(Settings::class)->set('appearance', ['product_style' => 'modern']);
        $html = $this->get('/p/rich')->assertOk()->getContent();
        $this->assertStringContainsString('<main class="cart-page product-page pp-modern">', $html);
        $this->assertSame(1, substr_count($html, '<script src="js/product-modern.js"></script>'));
        $this->assertMatchesRegularExpression('#<div class="ppm-hd"><div class="ppm-ht"><h1 class="pd-title" id="pdTitle">[^<]*</h1><p class="pd-short" id="pdShort">[^<]*</p></div></div>.*?<div class="pd-meta"><p class="pd-stock low" id="pdStock".*?</p><p class="pd-sku">.*?</p></div>\s*<div class="ppm-buy">#su', $html);
        $this->assertStringContainsString('<b class="pd-price" id="pdPrice"><b>12.500</b> <small>د.ك</small></b>', $html);
        $this->assertMatchesRegularExpression('#<div class="ppm-buy"><div class="pd-price-row">.*?</div><div class="pd-qty"#su', $html);
        $this->assertMatchesRegularExpression('#<div class="ppm-btns"><button type="button" class="pd-now" id="pdNow">.*?</button><button type="button" class="pd-add" id="pdAdd">#su', $html);
        $this->assertMatchesRegularExpression('#<div class="ppm-more"><a class="pd-brand" id="pdBrand".*?<p class="pd-warranty" id="pdWarranty">.*?<ul class="pd-features" id="pdHighlights">#su', $html);
        $this->assertStringContainsString('<span class="pd-label" hidden>الكمية</span>', $html);
        $this->assertStringContainsString('<div class="ppm-th"><button type="button" class="ppm-arw" aria-label="الصورة السابقة">', $html);
        $this->assertStringContainsString('<button type="button" id="pdMinus" disabled aria-label="تقليل الكمية"><svg class="ppm-i"', $html);
        $this->assertStringContainsString('<div class="pd-tabs ppm-n3" role="tablist">', $html);
        $this->assertStringContainsString('data-tab="reviews"><svg class="ppm-i ppm-fill ppm-st"', $html);
        $this->assertStringContainsString('<div class="pd-panel" data-panel="specs">', $html);   // يفتح على المواصفات
        // كل عنصر مرة واحدة فقط
        foreach (['id="pdTitle"', 'id="pdStock"', 'id="pdAdd"', 'id="pdNow"', 'id="pdBrand"', 'id="pdSku"', 'id="pdThumbs"', 'class="pd-price-row"', 'class="ppm-feat"'] as $n) {
            $this->assertSame(1, substr_count($html, $n), $n);
        }
        // الأشكال الأخرى بدون ترتيب «عصري»
        app(Settings::class)->set('appearance', ['product_style' => 'clean']);
        $this->assertStringNotContainsString('ppm-hd', $this->get('/p/rich')->getContent());
    }

    public function test_super_product_files_only_for_super_products(): void
    {
        $this->product('plain');
        $html = $this->get('/p/plain')->assertOk()->getContent();
        $this->assertStringNotContainsString('css/super-product.css', $html);
        $this->assertStringNotContainsString('<script src="js/super-product.js', $html);
        $this->assertStringContainsString('<script src="js/product-page.js', $html);
        $this->assertStringNotContainsString('css/super-product.css', $this->get('/p/nope-xyz')->assertNotFound()->getContent());

        $this->product('sup', ['super_content' => json_encode(['enabled' => true, 'blocks' => [['type' => 'hero', 'theme' => 'dark', 'title' => 'قوة', 'text' => 'نص']]], JSON_UNESCAPED_UNICODE)]);
        $html = $this->get('/p/sup')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="stylesheet" href="css/super-product.css">', $html);
        $this->assertStringContainsString('<script src="js/super-product.js"></script>', $html);
        $this->assertLessThan(strpos($html, 'js/product-page.js'), strpos($html, 'js/super-product.js'));

        // بعد build.sh (?v=) يُحذفان أيضاً
        $m = new \ReflectionMethod(\App\Http\Controllers\StoreProductController::class, 'noSuper');
        $out = $m->invoke(null, "<link rel=\"stylesheet\" href=\"css/style.css?v=5\">\n  <link rel=\"stylesheet\" href=\"css/super-product.css?v=5\">\n<script src=\"js/super-product.js?v=5\"></script>\n<script src=\"js/spec-table.js?v=5\"></script>");
        $this->assertSame("<link rel=\"stylesheet\" href=\"css/style.css?v=5\">\n<script src=\"js/spec-table.js?v=5\"></script>", $out);
    }
}
