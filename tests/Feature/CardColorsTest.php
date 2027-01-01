<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\ProductOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** دوائر ألوان المنتج تحت صورته في البطاقة: ProductOptions::withColors */
class CardColorsTest extends TestCase
{
    use RefreshDatabase;

    private int $cat;

    private function product(string $slug, array $groups, array $variants, array $images = [], bool $preorder = false): int
    {
        $this->cat ??= DB::table('categories')->insertGetId(['name_ar' => 'قسم', 'slug' => 'qsm', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('products')->insertGetId(['name_ar' => 'منتج '.$slug, 'slug' => $slug, 'is_visible' => true, 'category_id' => $this->cat, 'preorder' => $preorder,
            'options' => $groups ? json_encode(['base' => 'منتج '.$slug, 'groups' => $groups], JSON_UNESCAPED_UNICODE) : null, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($variants as $i => [$key, $price, $stock]) {
            DB::table('product_variants')->insert(['product_id' => $id, 'name_ar' => 'خيار '.$i, 'sku' => $slug.'-'.$i, 'price' => $price, 'compare_at_price' => $price + 2, 'stock_qty' => $stock,
                'is_active' => true, 'option_key' => $key, 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($images as $i => [$url, $v]) {
            DB::table('product_images')->insert(['product_id' => $id, 'url' => $url, 'option_value' => $v, 'sort_order' => $i]);
        }

        return $id;
    }

    private const COLORS = ['name' => 'اللون', 'type' => 'c', 'vals' => [['id' => 'v1', 't' => 'أسود', 'c' => '#111111'], ['id' => 'v2', 't' => 'أحمر', 'c' => '#d32f2f'], ['id' => 'v3', 't' => 'أزرق', 'c' => '#1976d2']]];

    private const SIZES = ['name' => 'السعة', 'type' => 't', 'vals' => [['id' => 's1', 't' => '128'], ['id' => 's2', 't' => '256']]];

    private function card(string $url, int $id): array
    {
        $r = $this->getJson($url)->assertOk()->json();
        $this->assertNotEmpty($r['products'], $url);

        return collect($r['products'])->firstWhere('id', $id);
    }

    public function test_colors_on_cards(): void
    {
        $id = $this->product('grip', [self::COLORS, self::SIZES],
            [['v1-s1', 10, 5], ['v1-s2', 12, 5], ['v2-s1', 11, 0], ['v2-s2', 13, 4], ['v3-s1', 9, 0], ['v3-s2', 9, 0]],
            [['uploads/a.webp', 'v1'], ['uploads/a2.webp', 'v1'], ['uploads/b.webp', 'v2'], ['uploads/any.webp', null]]);
        $plain = $this->product('plain', [], [[null, 5, 3]], [['uploads/p.webp', null]]);
        $size = $this->product('size', [self::SIZES], [['s1', 5, 3], ['s2', 6, 3]]);

        foreach (["/api/products?ids={$id},{$plain},{$size}", '/api/search?q=منتج', '/api/categories/qsm', '/api/deals'] as $url) {
            $c = $this->card($url, $id);
            $this->assertSame(['v1', 'v2'], array_column($c['colors'], 'id'), $url);   // الأزرق نافد
            $this->assertSame('v1', $c['color']);
            $this->assertSame(['أسود', '#111111', 'uploads/a.webp', ['uploads/a.webp', 'uploads/a2.webp', 'uploads/any.webp']],
                [$c['colors'][0]['name'], $c['colors'][0]['hex'], $c['colors'][0]['image'], $c['colors'][0]['images']]);
            $this->assertEquals([13, 15, 4, 'uploads/b.webp'], [$c['colors'][1]['price'], $c['colors'][1]['old'], $c['colors'][1]['stock'], $c['colors'][1]['image']]);   // المتوفر قبل الأرخص
            $this->assertArrayNotHasKey('colors', $this->card($url, $plain));
            $this->assertArrayNotHasKey('colors', $this->card($url, $size));
        }

        // ?v= تفتح صفحة المنتج على نفس اللون وسعره، والرابط الأساسي بدونها، والرقم الغريب يُتجاهل
        $v = $this->card("/api/products?ids={$id}", $id)['colors'][1]['v'];
        $html = $this->get('/p/grip?v='.$v)->assertOk()->getContent();
        $this->assertStringContainsString('"selected":'.$v, $html);
        $this->assertStringContainsString('rel="canonical" href="'.url('/p/grip').'"', $html);
        $this->assertStringNotContainsString('"selected":'.$v, $this->get('/p/grip?v=999999')->assertOk()->getContent());
        $this->get('/p/grip?v[]=1')->assertOk();
        $this->get('/p/plain?v='.$v)->assertOk();
    }

    public function test_all_out_one_color_and_preorder(): void
    {
        $out = $this->product('out', [self::COLORS], [['v1', 10, 0], ['v2', 10, 0]]);
        $one = $this->product('one', [self::COLORS], [['v1', 10, 3], ['v2', 10, 0]]);
        $pre = $this->product('pre', [self::COLORS], [['v1', 10, 3], ['v2', 10, 0]], [], true);
        $url = "/api/products?ids={$out},{$one},{$pre}";
        $this->assertCount(2, $this->card($url, $out)['colors']);
        $this->assertNull($this->card($url, $out)['colors'][0]['image']);
        $this->assertArrayNotHasKey('colors', $this->card($url, $one));
        $this->assertCount(2, $this->card($url, $pre)['colors']);
    }

    public function test_switch_hides_them_everywhere(): void
    {
        $id = $this->product('grip', [self::COLORS], [['v1', 10, 5], ['v2', 10, 5]]);
        $this->assertArrayHasKey('colors', $this->card("/api/products?ids={$id}", $id));
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.card_colors', true);
        DB::table('home_sections')->insert(['type' => 'products', 'title' => 'أحدث', 'source' => 'new', 'layout' => 'grid', 'item_limit' => 8, 'is_active' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $home = fn () => str_contains($this->getJson('/api/home')->assertOk()->getContent(), '"colors"');
        $this->assertTrue($home());
        $this->putJson('/api/admin/appearance', ['card_colors' => false])->assertOk()->assertJsonPath('appearance.card_colors', false)->assertJsonPath('message', 'تم إيقاف ألوان المنتج على البطاقات في المتجر والتطبيق.');
        $this->assertArrayNotHasKey('colors', $this->card("/api/products?ids={$id}", $id));
        $this->assertFalse($home());   // الرئيسية المحفوظة تتحدث مباشرة
        $this->putJson('/api/admin/appearance', ['dark_mode' => true])->assertOk()->assertJsonPath('appearance.card_colors', false);
        $this->putJson('/api/admin/appearance', ['card_colors' => true])->assertOk();
        $this->assertTrue($home());
        $this->assertSame([], ProductOptions::withColors([]));
    }
}
