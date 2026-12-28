<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «ستوري المنتجات» في رئيسية التطبيق: لوحة التحكم ← /api/home stories */
class AppStoriesTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, int $stock = 4, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'منتج '.$slug, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => 23, 'compare_at_price' => 28, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function login(string $role = 'owner'): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => $role.'@x.com', 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]), 'admin');
    }

    public function test_owner_picks_ordered_products_and_app_gets_only_sellable_ones(): void
    {
        [$a, $out, $hid, $b] = [$this->product('a'), $this->product('out', 0), $this->product('hid', 4, false), $this->product('b')];
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->assertOk()->json());

        $this->login();
        $s = $this->putJson('/api/admin/app-manage/stories', ['enabled' => true, 'product_ids' => [$b, $out, $hid, $a], 'seconds' => 8])->assertOk()->json('stories');
        $this->assertSame([$b, $out, $hid, $a], array_column($s['products'], 'id'));
        $this->assertSame([null, 'stock', 'hidden', null], array_column($s['products'], 'off'));
        $this->assertTrue($s['live']);
        $this->assertSame($s, $this->getJson('/api/admin/app-manage')->json('stories'));

        $home = $this->getJson('/api/home')->assertOk()->json('stories');
        $this->assertSame(8, $home['seconds']);
        $this->assertSame(['b', 'a'], array_column($home['products'], 'slug'));
        $this->assertEquals(23, $home['products'][0]['price']);
        $this->assertEquals(28, $home['products'][0]['old']);
        // للتطبيق فقط: لا تثقل صفحة المتجر
        $this->assertStringNotContainsString('"stories"', $this->get('/')->assertOk()->getContent());

        // توفّر مرة ثانية ← يرجع في مكانه
        DB::table('product_variants')->where('product_id', $out)->update(['stock_qty' => 1]);
        $this->assertSame(['b', 'out', 'a'], array_column($this->getJson('/api/home')->json('stories.products'), 'slug'));

        // إيقاف: تختفي والقائمة تبقى محفوظة
        $this->putJson('/api/admin/app-manage/stories', ['enabled' => false, 'product_ids' => [$b, $a], 'seconds' => 8])->assertOk();
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->json());
        $this->assertCount(2, $this->getJson('/api/admin/app-manage')->json('stories.products'));
    }

    public function test_all_sold_out_sends_nothing(): void
    {
        $id = $this->product('x', 0);
        $this->login();
        $this->putJson('/api/admin/app-manage/stories', ['enabled' => true, 'product_ids' => [$id], 'seconds' => 6])->assertOk()->assertJsonPath('stories.live', false);
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->json());
    }

    public function test_validation_and_access(): void
    {
        $id = $this->product('x');
        $ok = ['enabled' => true, 'product_ids' => [$id], 'seconds' => 6];
        $this->putJson('/api/admin/app-manage/stories', $ok)->assertUnauthorized();
        $this->login();
        foreach ([['product_ids' => []], ['product_ids' => [999999]], ['product_ids' => [$id, $id]], ['seconds' => 2], ['seconds' => 16], ['product_ids' => range(1, 21)]] as $bad) {
            $this->putJson('/api/admin/app-manage/stories', $bad + $ok)->assertStatus(422);
        }
        $this->assertArrayNotHasKey('stories', $this->getJson('/api/home')->json());
    }
}
