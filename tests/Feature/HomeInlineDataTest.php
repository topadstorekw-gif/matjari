<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\HomeSectionController;
use App\Services\ProductWeek;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** بيانات /api/home داخل الرئيسية (window.__HOME__) بدل طلب ثانٍ، ومنتج الأسبوع بدون N+1، والصور الصغيرة لبطاقات الأقسام */
class HomeInlineDataTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, string $name, float $price, bool $visible = true, ?string $img = null): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => $name, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => $price, 'stock_qty' => 4, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        if ($img) {
            DB::table('product_images')->insert(['product_id' => $id, 'url' => $img, 'sort_order' => 0]);
        }

        return $id;
    }

    private function settings(string $key, array $v): void
    {
        app(Settings::class)->set($key, $v);
        Settings::flushMemo();
        Cache::forget(HomeSectionController::CACHE_KEY);
    }

    private function inline(string $html): array
    {
        $this->assertSame(1, preg_match('#<script>window\.__HOME__=(.*?);</script>#s', $html, $m));

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_home_page_inlines_the_same_payload_as_api_home(): void
    {
        $this->product('tag', 'سماعة </script><b>"x" & \'y\' $1', 9.5);
        $a = $this->product('pw-a', 'منتج أ', 12);
        $this->settings('hero', ['enabled' => true, 'title' => 'عروض الشتاء', 'text' => 'خصومات']);
        $this->settings('app_week', ['enabled' => true, 'product_ids' => [$a], 'title' => 'منتج الأسبوع', 'note' => '', 'ends_at' => now()->addDay()->toIso8601String()]);

        $api = $this->getJson('/api/home')->assertOk()->json();
        $this->assertSame(['sections', 'hero', 'slider', 'product_week'], array_keys($api));

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertEquals($api, $this->inline($html));
        // قبل سكربتات آخر الصفحة، والنص لا يكسر الوسم
        $this->assertLessThan(strpos($html, 'js/api.js'), strpos($html, 'window.__HOME__'));
        $this->assertStringNotContainsString('</script><b>', $html);
    }

    public function test_disabled_hero_is_sent_as_off_only(): void
    {
        $this->settings('hero', ['enabled' => false, 'title' => 'بنر موقوف', 'text' => 'نص']);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(['enabled' => false], $this->inline($html)['hero']);
        $this->assertStringNotContainsString('بنر موقوف', $html);
        // تطبيق الجوال: الرد كما هو
        $this->getJson('/api/home')->assertJsonPath('hero.title', 'بنر موقوف');
    }

    public function test_product_week_batches_queries_and_keeps_order(): void
    {
        $ids = [];
        foreach (range(1, 5) as $i) {
            $ids[] = $this->product("w$i", "منتج $i", 10 + $i, $i !== 3, "uploads/w$i.webp");
        }
        $order = [$ids[4], $ids[2], $ids[0], $ids[1], $ids[3]];

        ProductWeek::products([$ids[0]]);   // فحص عمود الحجز المسبق (مرة واحدة) خارج العدّ
        DB::flushQueryLog();
        DB::enableQueryLog();
        $list = ProductWeek::products($order);
        $this->assertCount(2, DB::getQueryLog());   // المنتجات + الصور مرة واحدة لكل المنتجات
        DB::disableQueryLog();

        $this->assertSame([$ids[4], $ids[0], $ids[1], $ids[3]], array_column($list, 'id'));   // المخفي لا يظهر والترتيب نفسه
        $this->assertSame('uploads/w5.webp', $list[0]['image']);
        $this->assertSame(15.0, $list[0]['price']);
        $this->assertSame('منتج 5', ProductWeek::product($ids[4])['name']);
        $this->assertNull(ProductWeek::product($ids[2]));

        // الرئيسية تحسب منتج الأسبوع مرة واحدة (البطاقة من الخادم + البيانات داخل الصفحة)
        $this->settings('app_week', ['enabled' => true, 'product_ids' => $order, 'title' => 'منتج الأسبوع', 'note' => '', 'ends_at' => now()->addDay()->toIso8601String()]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $html = $this->get('/')->assertOk()->getContent();
        $week = array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], '`p`.`id` in'));
        DB::disableQueryLog();
        $this->assertCount(1, $week);
        $this->assertSame(4, substr_count($html, 'class="pw-item"'));
        $this->assertSame([$ids[4], $ids[0], $ids[1], $ids[3]], array_column($this->inline($html)['product_week']['products'], 'id'));

        // اللوحة: المخفي بعلامة hidden في مكانه
        $admin = ProductWeek::admin();
        $this->assertSame($order, array_column($admin['products'], 'id'));
        $this->assertTrue($admin['products'][1]['hidden']);
    }

    public function test_category_cards_send_thumb_when_it_exists(): void
    {
        $name = 'uploads/hidt-'.uniqid();
        $thumb = public_path($name.'-thumb.webp');
        @mkdir(dirname($thumb), 0775, true);
        file_put_contents($thumb, 'x');
        try {
            $a = DB::table('categories')->insertGetId(['slug' => 'ca', 'name_ar' => 'قسم أ', 'image_url' => $name.'.webp', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $b = DB::table('categories')->insertGetId(['slug' => 'cb', 'name_ar' => 'قسم ب', 'image_url' => 'images/cat-1.webp', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('home_sections')->where('type', 'categories')->update(['config' => json_encode(['cards' => [['title' => 'بطاقة', 'category_ids' => [$a, $b]]]])]);
            Cache::forget(HomeSectionController::CACHE_KEY);

            $items = collect($this->getJson('/api/home')->json('sections'))->firstWhere('type', 'categories')['cards'][0]['items'];
            $this->assertSame($name.'.webp', $items[0]['image']);
            $this->assertSame($name.'-thumb.webp', $items[0]['thumb']);
            $this->assertNull($items[1]['thumb']);   // صورة خارج uploads: الأصلية فقط
        } finally {
            @unlink($thumb);
        }
    }
}
