<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «كل المنتجات»: /products و /api/catalog */
class AllProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_and_api_list_all_visible_products_with_filters(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $cat = fn ($slug, $name, $p = null, $on = true) => DB::table('categories')->insertGetId(['slug' => $slug, 'name_ar' => $name, 'parent_id' => $p, 'is_active' => $on] + $now);
        $top = $cat('audio', 'صوتيات <b>');
        $sub = $cat('ear', 'سماعات أذن', $top);
        $cat('empty', 'قسم فاضي');
        $off = $cat('hidden', 'قسم مخفي', null, false);
        $brand = DB::table('brands')->insertGetId(['name' => 'RedMagic', 'name_ar' => 'ريد ماجيك', 'slug' => 'redmagic'] + $now);
        $product = function ($slug, $c, $b, $visible = true) use ($now) {
            $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'منتج '.$slug, 'name_en' => 'P '.$slug, 'category_id' => $c, 'brand_id' => $b, 'is_visible' => $visible] + $now);
            DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'S-'.$slug, 'price' => 5, 'stock_qty' => 3] + $now);

            return $id;
        };
        $product('a', $sub, $brand);
        $product('b', $off, null);
        $product('c', $top, null, false);

        $d = $this->getJson('/api/catalog')->assertOk()->json();
        $this->assertSame('all', $d['kind']);
        $this->assertEqualsCanonicalizing(['a', 'b'], array_column($d['products'], 'slug'));
        $a = collect($d['products'])->firstWhere('slug', 'a');
        $this->assertSame([$top, $sub], $a['subs']);   // الفرعي يظهر مع الرئيسي
        $this->assertSame(['ريد ماجيك', 'RedMagic'], [$a['brand'], $a['brand_en']]);
        $this->assertSame([], collect($d['products'])->firstWhere('slug', 'b')['subs']);
        $this->assertSame([[$top, 0, 1], [$sub, 1, 1]], array_map(fn ($c) => [$c['id'], $c['depth'], $c['count']], $d['children']));   // بدون الفاضي والمخفي

        $html = $this->get('/products')->assertOk()->assertSee('id="alBar"', false)->assertSee('كل المنتجات |', false)->assertSee('صوتيات &lt;b&gt; (1)', false)->assertSee('— سماعات أذن (1)', false)->assertSee('ريد ماجيك (1)', false)->getContent();
        $this->assertStringContainsString('"kind":"all"', $html);
        $this->assertStringContainsString('rel="canonical" href="'.url('/products').'"', $html);
        $this->assertStringNotContainsString('alBar', $this->get('/c/audio')->getContent());
    }

    public function test_empty_store_has_no_filters(): void
    {
        $this->get('/products')->assertOk()->assertDontSee('id="alBar"', false);
    }
}
