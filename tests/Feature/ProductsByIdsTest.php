<?php

namespace Tests\Feature;

use App\Http\Controllers\StoreSearchController;
use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** للتطبيق: GET /api/products?ids= (المفضلة) وتاريخ الإضافة created في نتائج البحث */
class ProductsByIdsTest extends TestCase
{
    use RefreshDatabase;

    private const CREATED = '2026-12-01 10:20:30';

    private int $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cat = DB::table('categories')->insertGetId(['name_ar' => 'سماعات', 'slug' => 'headsets', 'is_active' => true]);
    }

    private function product(string $slug, array $over = []): int
    {
        $id = DB::table('products')->insertGetId($over + ['name_ar' => "سماعة $slug", 'slug' => $slug, 'category_id' => $this->cat, 'is_visible' => true, 'created_at' => self::CREATED]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "SKU-$slug", 'price' => 10, 'compare_at_price' => 12.5, 'cost' => 7.77, 'stock_qty' => 3]);

        return $id;
    }

    private function ids(string $ids): array
    {
        return array_column($this->getJson('/api/products?ids='.$ids)->assertOk()->json('products'), 'id');
    }

    public function test_visible_products_in_requested_order(): void
    {
        [$a, $b, $c] = [$this->product('a'), $this->product('b'), $this->product('c')];
        $hidden = $this->product('h', ['is_visible' => false]);

        $this->assertSame([$c, $a, $b], $this->ids("$c,$a,$hidden,$b,$a,99999999"));
        $this->assertSame([$b, $a], $this->ids("%20$b%20,x,-$c,1.5,0,,0$b,$a"));
        $this->getJson("/api/products?ids=$hidden")->assertOk()->assertExactJson(['products' => []]);
    }

    public function test_empty_or_garbage_gives_empty_list(): void
    {
        $this->product('a');
        foreach (['', '?ids=', '?ids=abc,-1,0', '?ids[]=1', '?ids='.str_repeat('9', 40), '?ids='.str_repeat('9', 18), '?ids=1%20or%201=1'] as $q) {
            $this->getJson('/api/products'.$q)->assertOk()->assertExactJson(['products' => []]);
        }
    }

    public function test_max_100_unique_ids(): void
    {
        $a = $this->product('a');
        $b = $this->product('b');
        $fill = implode(',', range(900001, 900099));
        // المكرر لا يُحسب من المئة، وما بعد المئة يُتجاهل
        $this->assertSame([$a], $this->ids("$a,$a,$a,$fill,$b"));
        $this->assertSame([$a, $b], $this->ids("$a,$a,".implode(',', range(900001, 900098)).",$b"));
    }

    public function test_same_values_as_category_listing(): void
    {
        $brand = DB::table('brands')->insertGetId(['name' => 'Sony', 'name_ar' => 'سوني', 'slug' => 'sony', 'is_active' => true]);
        $id = $this->product('a', ['brand_id' => $brand, 'name_en' => 'Headset']);
        DB::table('product_images')->insert([['product_id' => $id, 'url' => 'uploads/1.webp', 'sort_order' => 0], ['product_id' => $id, 'url' => 'uploads/2.webp', 'sort_order' => 1]]);

        $r = $this->getJson("/api/products?ids=$id")->assertOk();
        $p = $r->json('products.0');
        $list = $this->getJson('/api/categories/headsets')->assertOk()->json('products.0');
        unset($list['subs'], $list['devices']);   // تخص تصفية صفحة القسم فقط
        $this->assertEquals($list + ['category_id' => $this->cat, 'category' => 'سماعات'], $p);
        $this->assertSame(self::CREATED, $p['created']);
        $this->assertSame('سوني', $p['brand']);
        foreach (['cost', '7.77', 'SKU-a'] as $s) {
            $this->assertStringNotContainsString($s, $r->getContent());
        }
        // صفحة المنتج بالرابط لا تتأثر
        $this->getJson('/api/products/a')->assertOk();
    }

    public function test_options_product_uses_the_same_picked_variant(): void
    {
        Inventory::resetReady();
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $groups = [['name' => 'اللون', 'type' => 'c', 'vals' => [['id' => 'v1', 't' => 'أسود', 'c' => '#000000'], ['id' => 'v2', 't' => 'برتقالي', 'c' => '#ff8800']]]];
        $id = $this->postJson('/api/admin/products', ['name_ar' => 'مسكة', 'price' => 5, 'cost' => 2, 'stock_qty' => 0, 'category_id' => $this->cat,
            'option_set' => ['groups' => $groups, 'rows' => [['key' => 'v1', 'qty' => 0], ['key' => 'v2', 'qty' => 4, 'price' => 6]]]])->assertSuccessful()->json('product.id');

        // v1 نفد ← المتوفر v2 يمثّل المنتج
        $p = $this->getJson("/api/products?ids=$id")->assertOk()->assertJsonCount(1, 'products')->json('products.0');
        $this->assertTrue($p['options']);
        $this->assertEquals([6, 4], [$p['price'], $p['stock']]);
    }

    public function test_search_results_have_created_and_ignore_old_cached_index(): void
    {
        $id = $this->product('a');
        // فهرس محفوظ قبل التحديث بدون created
        Cache::put('search.index', [['id' => $id, 'name' => 'قديم', 't_name' => ['سماعه'], 't_meta' => [], 't_cat' => [], 'sku' => '', 'stock' => 1]], 600);
        $this->getJson('/api/search?q='.rawurlencode('سماعة'))->assertOk()
            ->assertJsonPath('products.0.id', $id)->assertJsonPath('products.0.created', self::CREATED)->assertJsonMissingPath('products.0.sku');
        $this->assertSame(self::CREATED, $this->getJson('/api/categories/headsets')->json('products.0.created'));
        $this->assertSame(self::CREATED, Cache::get(StoreSearchController::CACHE_KEY)[0]['created']);
    }
}
