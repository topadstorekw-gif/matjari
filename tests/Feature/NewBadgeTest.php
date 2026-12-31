<?php

namespace Tests\Feature;

use App\Services\Catalog;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** علامة «جديد»: آخر 15 منتجاً ظاهراً، في كل صفحات المتجر (data-nw) وصفحة المنتج وإعدادات التطبيق */
class NewBadgeTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $minutes, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['name_ar' => "منتج $minutes", 'slug' => "p-$minutes", 'is_visible' => $visible,
            'created_at' => now()->addMinutes($minutes), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "S$minutes", 'price' => 5, 'stock_qty' => 5]);

        return $id;
    }

    private function order(string $status, int $days): int
    {
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^\\d+$', 'currency_code' => 'KWD']);

        return DB::table('orders')->insertGetId(['order_number' => uniqid('N-'), 'status' => $status, 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 1, 'total' => 1, 'customer_name' => 'محمد العلي', 'customer_email' => 'name@example.com', 'customer_phone' => '50000000', 'shipping_country' => 'KW', 'shipping_address' => '{}',
            'created_at' => now()->subDays($days), 'updated_at' => now()]);
    }

    public function test_last_fifteen_visible_products_carry_the_badge(): void
    {
        DB::table('products')->update(['is_visible' => false]);
        $ids = array_map(fn ($m) => $this->product($m), range(1, 17));
        $hidden = $this->product(50, false);
        Catalog::flushMemo();
        $want = array_reverse(array_slice($ids, 2));   // الأحدث أولاً بدون أقدم اثنين والمخفي

        $this->assertSame($want, Catalog::newest());
        $this->assertNotContains($hidden, Catalog::newest());
        $this->assertSame($want, $this->getJson('/api/settings/public')->assertOk()->json('new_products'));
        foreach (['/', '/search', '/cart'] as $url) {
            $this->assertStringContainsString(' data-nw="'.implode(',', $want).'"', $this->get($url)->getContent(), $url);
        }

        // منتج أحدث يدخل القائمة ويخرج أقدمها
        $new = $this->product(60);
        Catalog::flushMemo();
        $this->assertSame([$new, ...array_slice($want, 0, 14)], Catalog::newest());
    }

    public function test_product_page_has_the_badge_on_its_photo_in_every_style(): void
    {
        DB::table('products')->update(['is_visible' => false]);
        array_map(fn ($m) => $this->product($m), range(1, 16));
        foreach (\App\Services\Site::PRODUCT_STYLES as $style) {
            $s = app(Settings::class);
            $s->set('appearance', ['product_style' => $style] + $s->get('appearance'));
            Settings::flushMemo();
            $this->assertMatchesRegularExpression('#id="pdMain".*?<span class="nw-s nw-p"><span class="nw-b">.*?جديد</i></span></span><span class="pd-count"#su', $this->get('/p/p-16')->assertOk()->getContent(), $style);
            $this->assertStringNotContainsString('nw-p', $this->get('/p/p-1')->assertOk()->getContent(), $style);
        }
    }

    public function test_top_ten_really_sold_products_carry_the_best_seller_badge(): void
    {
        DB::table('products')->update(['is_visible' => false]);
        $ids = array_map(fn ($m) => $this->product($m), range(1, 30));
        $flush = function () {
            \Illuminate\Support\Facades\Cache::flush();
            \App\Services\ProductBlocks::flushMemo();
            Catalog::flushMemo();
        };
        $flush();
        $this->assertSame([], Catalog::best());   // بدون مبيعات لا علامة (لا يكمّل بالأحدث)
        $this->assertStringNotContainsString('data-bs', $this->get('/')->getContent());

        $order = fn (string $status, int $days, array $qty) => collect($qty)->each(fn ($q, $id) => DB::table('order_items')->insert([
            'order_id' => $this->order($status, $days), 'product_id' => $id, 'name_ar' => 'x', 'sku' => 'x', 'unit_price' => 5, 'qty' => $q, 'line_total' => 5 * $q]));
        $order('completed', 5, array_combine(array_slice($ids, 0, 12), range(20, 9)));   // 12 منتجاً مباعاً
        $order('cancelled', 5, [$ids[20] => 99]);
        $order('completed', 200, [$ids[21] => 99]);
        DB::table('products')->where('id', $ids[0])->update(['is_visible' => false]);
        $flush();

        $want = array_slice($ids, 1, 10);
        $this->assertSame($want, Catalog::best());
        $this->assertSame($want, $this->getJson('/api/settings/public')->json('best_products'));
        $this->assertStringContainsString(' data-bs="'.implode(',', $want).'"', $this->get('/')->getContent());
        $this->assertMatchesRegularExpression('#<span class="nw-s nw-p"><span class="nw-b nw-h">.*?الأكثر مبيعاً#su', $this->get('/p/p-2')->getContent());

        // جديد ومن الأكثر مبيعاً: الاثنتان
        $order('completed', 1, [$ids[29] => 500]);
        $flush();
        $this->assertMatchesRegularExpression('#nw-p"><span class="nw-b">.*?جديد.*?<span class="nw-b nw-h">#su', $this->get('/p/p-30')->getContent());
    }

    public function test_owner_turns_the_badges_off_and_picks_how_many_products(): void
    {
        $this->actingAs(\App\Models\Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        DB::table('products')->update(['is_visible' => false]);
        $ids = array_map(fn ($m) => $this->product($m), range(1, 25));
        $order = $this->order('completed', 3);
        foreach ($ids as $i => $id) {
            DB::table('order_items')->insert(['order_id' => $order, 'product_id' => $id, 'name_ar' => 'x', 'sku' => 'x', 'unit_price' => 1, 'qty' => 50 - $i, 'line_total' => 50 - $i]);
        }
        \Illuminate\Support\Facades\Cache::flush();
        \App\Services\ProductBlocks::flushMemo();
        $new = array_reverse($ids);
        $check = function (array $n, array $b) {
            Catalog::flushMemo();
            $s = $this->getJson('/api/settings/public')->json();
            $this->assertSame([$n, $b], [$s['new_products'], $s['best_products']]);
            Catalog::flushMemo();
            $html = $this->get('/')->getContent();
            $n ? $this->assertStringContainsString(' data-nw="'.implode(',', $n).'"', $html) : $this->assertStringNotContainsString('data-nw=', $html);
            $b ? $this->assertStringContainsString(' data-bs="'.implode(',', $b).'"', $html) : $this->assertStringNotContainsString('data-bs=', $html);
        };
        $put = fn (array $d) => $this->putJson('/api/admin/appearance', $d);

        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.badge_new', true)->assertJsonPath('appearance.badge_new_count', 15)
            ->assertJsonPath('appearance.badge_best', true)->assertJsonPath('appearance.badge_best_count', 10);
        $check(array_slice($new, 0, 15), array_slice($ids, 0, 10));

        $put(['badge_new_count' => 10])->assertOk()->assertJsonPath('appearance.badge_new_count', 10)->assertJsonPath('appearance.badge_new', true);
        $put(['badge_best_count' => 20])->assertOk();
        $check(array_slice($new, 0, 10), array_slice($ids, 0, 20));

        $put(['badge_new' => false])->assertOk()->assertJsonPath('message', 'تم إيقاف علامة «جديد» في المتجر والتطبيق.')->assertJsonPath('appearance.badge_new_count', 10);
        $check([], array_slice($ids, 0, 20));
        $this->assertStringNotContainsString('جديد</i>', $this->get('/p/p-25')->getContent());
        $put(['badge_best' => false])->assertOk();
        $check([], []);

        // التشغيل يرجّع العدد المحفوظ، وتغيير إعداد ثانٍ لا يمسها
        $put(['badge_new' => true])->assertOk();
        $put(['old_price' => false])->assertOk()->assertJsonPath('appearance.badge_new_count', 10)->assertJsonPath('appearance.badge_best', false);
        $check(array_slice($new, 0, 10), []);
        foreach ([0, 51, 'x'] as $bad) {
            $put(['badge_new_count' => $bad])->assertStatus(422);
        }
    }
}
