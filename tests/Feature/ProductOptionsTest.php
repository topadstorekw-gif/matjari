<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\ProductOptions;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** خيارات المنتج: اللون والرام… سعر وكمية وصور لكل خيار، من لوحة التحكم حتى الطلب */
class ProductOptionsTest extends TestCase
{
    use RefreshDatabase;

    private const POS = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'KW', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^\\d+$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    private function save(array $d, ?int $id = null): array
    {
        return $this->postJson('/api/admin/products'.($id ? "/$id" : ''), $d)->assertSuccessful()->json('product');
    }

    private const COLORS = [['name' => 'اللون', 'type' => 'c', 'vals' => [['id' => 'v1', 't' => 'أسود', 'c' => '#000000'], ['id' => 'v2', 't' => 'برتقالي', 'c' => '#ff8800'], ['id' => 'v3', 't' => 'أصفر', 'c' => '#ffee00']]]];

    private function grip(array $over = []): array
    {
        return $this->save($over + ['name_ar' => 'مسكة هاتف', 'price' => 5, 'cost' => 2, 'stock_qty' => 0, 'sku' => 'GRIP',
            'images' => [['url' => 'uploads/a.webp'], ['url' => 'uploads/k.webp', 'v' => 'v1'], ['url' => 'uploads/o.webp', 'v' => 'v2'], ['url' => 'uploads/o2.webp', 'v' => 'v2']],
            'option_set' => ['groups' => self::COLORS, 'rows' => [['key' => 'v1', 'qty' => 0], ['key' => 'v2', 'qty' => 4], ['key' => 'v3', 'qty' => 3, 'price' => 6, 'cost' => 3]]]]);
    }

    private function vid(int $pid, string $key): int
    {
        return (int) DB::table('product_variants')->where('product_id', $pid)->where('option_key', $key)->value('id');
    }

    private function qty(int $vid): int
    {
        return (int) DB::table('product_variants')->where('id', $vid)->value('stock_qty');
    }

    private function order(array $items, float $total)
    {
        return $this->postJson('/api/orders', [
            'token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => array_map(fn ($i) => ['id' => $i[0], 'qty' => $i[1], 'price' => $i[2]], $items),
            'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => $total,
            'name' => 'سالم علي', 'phone' => '+96551234567', 'email' => 'buyer@x.com', 'governorate' => 'العاصمة', 'area' => 'الشامية', 'block' => '1', 'street' => '2', 'house' => '3',
        ]);
    }

    public function test_admin_saves_prices_quantities_and_images_per_option(): void
    {
        $p = $this->grip();
        $this->assertSame(7, $p['stock_qty']);
        $this->assertEquals([5, null, 2], [$p['price'], $p['sale_price'], $p['cost']]);
        $this->assertSame('GRIP', $p['sku']);
        $rows = collect($p['option_set']['rows'])->keyBy('key');
        $this->assertSame([0, 4, 3], [$rows['v1']['qty'], $rows['v2']['qty'], $rows['v3']['qty']]);
        $this->assertNull($rows['v1']['price']);
        $this->assertNull($rows['v1']['cost']);
        $this->assertEquals([6, 3], [$rows['v3']['price'], $rows['v3']['cost']]);
        $this->assertSame([null, 'v1', 'v2', 'v2'], array_column($p['images'], 'v'));
        // السعر الأساسي الجديد يتبعه من ليس له سعر خاص، والكمية بدون تغيير لا تُلمس
        DB::table('product_variants')->where('id', $rows['v2']['id'])->update(['stock_qty' => 2]);
        $send = ['groups' => self::COLORS, 'rows' => array_map(fn ($r) => $r + ['seen' => $r['qty']], $p['option_set']['rows'])];
        $p2 = $this->save(['name_ar' => 'مسكة هاتف', 'price' => 8, 'sale_price' => 7, 'cost' => 2, 'stock_qty' => 7, 'stock_seen' => 7, 'images' => $p['images'], 'option_set' => $send], $p['id']);
        $r2 = collect($p2['option_set']['rows'])->keyBy('key');
        $this->assertSame([0, 2, 3], [$r2['v1']['qty'], $r2['v2']['qty'], $r2['v3']['qty']]);
        $this->assertEquals([7, 8], array_map('floatval', array_values((array) DB::table('product_variants')->where('id', $rows['v2']['id'])->first(['price', 'compare_at_price']))));
        $this->assertEquals(6, DB::table('product_variants')->where('id', $rows['v3']['id'])->value('price'));
        // كمية تغيّرت ببيع بعد فتح المحرر: لا يُحفظ شيء
        $send['rows'][1]['qty'] = 9;
        $this->postJson('/api/admin/products/'.$p['id'], ['name_ar' => 'مسكة هاتف', 'price' => 8, 'stock_qty' => 7, 'stock_seen' => 7, 'option_set' => $send])->assertStatus(409)->assertJsonPath('error.code', 'option_stock_changed')->assertJsonPath('error.key', 'v2')->assertJsonPath('error.stock', 2);
        $this->assertSame(2, $this->qty($rows['v2']['id']));
    }

    public function test_pos_sell_shows_one_card_per_product_with_its_options(): void
    {
        $plain = $this->save(['name_ar' => 'شاحن مسكة', 'price' => 3, 'stock_qty' => 2]);
        $p = $this->grip();
        // القائمة العادية كما كانت (المشتريات والملصقات والتطبيقات القديمة)
        $this->getJson(self::POS.'/sell/products?q=مسكة')->assertOk()->assertJsonPath('total', 4)->assertJsonMissingPath('products.0.options');

        $r = $this->getJson(self::POS.'/sell/products?group=1&q=مسكة')->assertOk()->assertJsonPath('total', 2)->assertJsonCount(2, 'products')->json('products');
        $rows = collect($r)->keyBy('product_id');
        $this->assertArrayNotHasKey('options', $rows[$plain['id']]);
        $this->assertNotNull($rows[$plain['id']]['variant_id']);
        $g = $rows[$p['id']];
        // بدون اختيار لا يُباع، والكمية مجموع الألوان، والسعر الأقل
        $this->assertNull($g['variant_id']);
        $this->assertSame(7, $g['stock']);
        $this->assertEquals([5, true], [$g['price'], $g['from']]);
        $this->assertArrayNotHasKey('cost', $g);
        $this->assertSame('uploads/a.webp', $g['image']);
        $this->assertSame(['أسود', 'برتقالي', 'أصفر'], array_column($g['options']['groups'][0]['vals'], 't'));
        $this->assertSame('uploads/k.webp', $g['options']['groups'][0]['vals'][0]['image']);
        $this->assertArrayNotHasKey('image', $g['options']['groups'][0]['vals'][2]);
        $v = collect($g['options']['variants'])->keyBy('key');
        $this->assertSame([0, 4, 3], [$v['v1']['stock'], $v['v2']['stock'], $v['v3']['stock']]);
        $this->assertEquals([6, 3, 'uploads/a.webp'], [$v['v3']['price'], $v['v3']['cost'], $v['v3']['image']]);
        $this->assertSame('uploads/o.webp', $v['v2']['image']);
        $this->assertSame($this->vid($p['id'], 'v2'), $v['v2']['variant_id']);
        $this->assertNull($g['options']['match']);
        // كتب اللون: الخيار معروف، والخيارات كلها تبقى في النافذة
        $one = $this->getJson(self::POS.'/sell/products?group=1&q=مسكة برتقالي')->assertOk()->assertJsonPath('total', 1)->json('products.0.options');
        $this->assertSame($v['v2']['variant_id'], $one['match']);
        $this->assertCount(3, $one['variants']);

        // البيع يخصم من اللون المختار فقط
        $this->postJson(self::POS.'/sales', ['items' => [['variant_id' => $v['v2']['variant_id'], 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 5]]])->assertCreated();
        $this->assertSame([0, 3, 3], [$this->qty($v['v1']['variant_id']), $this->qty($v['v2']['variant_id']), $this->qty($v['v3']['variant_id'])]);

        // لون واحد مفعّل = صف عادي يُضاف بضغطة
        DB::table('product_variants')->where('product_id', $p['id'])->where('option_key', '!=', 'v2')->update(['is_active' => false]);
        $this->getJson(self::POS.'/sell/products?group=1&q=مسكة برتقالي')->assertOk()->assertJsonPath('products.0.variant_id', $v['v2']['variant_id'])->assertJsonMissingPath('products.0.options');
    }

    public function test_pos_sell_groups_old_sizes_and_pages_by_product(): void
    {
        $ids = [];
        foreach (range(1, 14) as $i) {
            $ids[] = $this->save(['name_ar' => "منتج $i", 'price' => 4, 'stock_qty' => $i === 3 ? 0 : 2])['id'];
        }
        // مقاس من شبكة نقطة البيع القديمة: صف ثانٍ بلا option_key
        $row = (array) DB::table('product_variants')->where('product_id', $ids[0])->first();
        DB::table('product_variants')->insert(['id' => $row['id'] + 1000, 'name_ar' => 'XL', 'sku' => 'OLD-XL', 'barcode' => null, 'stock_qty' => 5] + $row);
        $a = $this->getJson(self::POS.'/sell/products?group=1&per=12')->assertOk()->assertJsonPath('total', 14)->assertJsonPath('pages', 2)->json('products');
        $b = $this->getJson(self::POS.'/sell/products?group=1&per=12&page=2')->assertOk()->json('products');
        $all = array_column(array_merge($a, $b), 'product_id');
        $this->assertEqualsCanonicalizing($ids, $all);
        $this->assertSame($ids[2], end($all), 'النافد آخر القائمة');
        $old = collect(array_merge($a, $b))->firstWhere('product_id', $ids[0]);
        $this->assertSame('الخيار', $old['options']['groups'][0]['name']);
        $this->assertSame([7, false], [$old['stock'], $old['from']]);
        $this->assertSame(array_column($old['options']['groups'][0]['vals'], 'id'), array_column($old['options']['variants'], 'key'));
        $this->getJson(self::POS.'/sell/products?group=1&q=لا-يوجد')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('products', []);
    }

    public function test_client_without_options_field_keeps_them(): void
    {
        $p = $this->grip();
        $p2 = $this->save(['name_ar' => 'مسكة', 'price' => 4, 'stock_qty' => 99, 'images' => array_map(fn ($i) => ['url' => $i['url'], 'media_id' => null], $p['images'])], $p['id']);
        $this->assertSame(7, $p2['stock_qty']);
        $rows = collect($p2['option_set']['rows'])->keyBy('key');
        $this->assertSame([0, 4, 3], [$rows['v1']['qty'], $rows['v2']['qty'], $rows['v3']['qty']]);
        $this->assertEquals(4, DB::table('product_variants')->where('id', $rows['v2']['id'])->value('price'));
        $this->assertEquals([6, 3], [$rows['v3']['price'], $rows['v3']['cost']]);
        $this->assertSame([null, 'v1', 'v2', 'v2'], array_column($p2['images'], 'v'));
    }

    public function test_removing_option_and_turning_off(): void
    {
        $p = $this->grip();
        $two = [['name' => 'اللون', 'type' => 'c', 'vals' => array_slice(self::COLORS[0]['vals'], 0, 2)]];
        $gone = $this->vid($p['id'], 'v3');
        $rows = array_map(fn ($r) => $r + ['seen' => $r['qty']], array_slice($p['option_set']['rows'], 0, 2));
        $p2 = $this->save(['name_ar' => 'مسكة', 'price' => 5, 'stock_qty' => 4, 'stock_seen' => 7, 'option_set' => ['groups' => $two, 'rows' => $rows]], $p['id']);
        $this->assertSame(4, $p2['stock_qty']);
        $this->assertSame([0, 0], [$this->qty($gone), (int) DB::table('product_variants')->where('id', $gone)->value('is_active')]);
        $this->assertSame(-3, (int) DB::table('pos_stock_movements')->where('variant_id', $gone)->orderByDesc('id')->value('qty_change'));
        // إيقاف: منتج عادي بالكمية المكتوبة
        $p3 = $this->save(['name_ar' => 'مسكة', 'price' => 5, 'stock_qty' => 6, 'stock_seen' => 4, 'option_set' => null], $p['id']);
        $this->assertNull($p3['option_set']);
        $this->assertSame(6, $p3['stock_qty']);
        $this->assertSame(1, DB::table('product_variants')->where('product_id', $p['id'])->where('is_active', true)->count());
        $this->assertSame(6, (int) DB::table('product_variants')->where('product_id', $p['id'])->sum('stock_qty'));
        $this->assertNull($this->getJson('/api/products/'.$p['slug'])->json('product.options'));
    }

    public function test_plain_product_gets_options_and_keeps_its_stock(): void
    {
        $p = $this->save(['name_ar' => 'كيبل', 'price' => 3, 'cost' => 1, 'stock_qty' => 10, 'sku' => 'CBL']);
        $main = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
        $p2 = $this->save(['name_ar' => 'كيبل', 'price' => 3, 'cost' => 1, 'stock_qty' => 10, 'stock_seen' => 10, 'sku' => 'CBL', 'option_set' => ['groups' => self::COLORS, 'rows' => [['key' => 'v1', 'qty' => 10, 'seen' => 10], ['key' => 'v2', 'qty' => 5]]]], $p['id']);
        $this->assertSame($main, $this->vid($p['id'], 'v1'));
        $this->assertSame([10, 15, 'CBL'], [$this->qty($main), $p2['stock_qty'], $p2['sku']]);
        $this->assertEquals(1, DB::table('product_variants')->where('id', $this->vid($p['id'], 'v2'))->value('cost'));
    }

    public function test_store_page_and_lists(): void
    {
        $p = $this->grip();
        $orange = $this->vid($p['id'], 'v2');
        $j = $this->getJson('/api/products/'.$p['slug'])->assertOk()->json('product') ?? $this->getJson('/api/products/'.$p['slug'])->json();
        $this->assertSame($orange, $j['options']['selected']);
        $this->assertEquals([5, 4], [$j['price'], $j['stock']]);
        $this->assertStringNotContainsString('cost', json_encode($j['options']));
        $html = $this->get('/p/'.$p['slug'])->assertOk()->getContent();
        $this->assertStringContainsString('id="pdVersionsBox"><div class="pvo-g"', $html);
        // بطاقة اللون: الإطار بلونه، والسعر داخلها لأنه يختلف (أصفر 6)، والتوفر تحتها
        $this->assertMatchesRegularExpression('#class="pvo-i pvo-x" style="--cl:\#[0-9a-f]{6};--cd:\#[0-9a-f]{6}" data-g="0" data-v="v1".*?<em><b>5\.000</b> د\.ك</em><small>غير متوفر</small>#u', $html);
        $this->assertMatchesRegularExpression('#data-v="v3".*?<em><b>6\.000</b> د\.ك</em><small>متوفر</small>#u', $html);
        $this->assertMatchesRegularExpression('#<img id="pdImg" src="[^"]*uploads/o\.webp"#', $html);
        $this->assertStringContainsString('primaryImageOfPage', $html);
        $r = collect($this->getJson('/api/search?q='.rawurlencode('مسكة'))->assertOk()->json('products'))->firstWhere('id', $p['id']);
        $this->assertTrue($r['options']);
        $this->assertSame(4, $r['stock']);
        // منتج عادي لا يتغير
        $n = $this->save(['name_ar' => 'شاحن', 'price' => 9, 'stock_qty' => 2]);
        $this->assertStringContainsString('id="pdVersionsBox" hidden></div>', $this->get('/p/'.$n['slug'])->getContent());
    }

    public function test_cards_price_and_colors(): void
    {
        $o = fn ($prices, $n) => ['groups' => [['name' => 'اللون', 'type' => 'c', 'vals' => array_map(fn ($i) => ['id' => "v$i", 't' => "لون $i", 'c' => ['#ffffff', '#111111', '#f58220', '#d3302f'][$i]], range(0, $n - 1))]],
            'variants' => array_map(fn ($i) => ['id' => $i + 1, 'key' => "v$i", 'price' => $prices[$i], 'stock' => $i === 1 ? 0 : 2], range(0, $n - 1)), 'selected' => 1];
        $html = \App\Services\ProductOptions::html($o([5.0, 5.0, 5.0], 3), []);
        $this->assertStringNotContainsString('<em>', $html); // نفس السعر: لا يتكرر داخل البطاقات
        $this->assertStringContainsString('class="pvo-l pvo-c"', $html);
        // الأبيض يغمق على الفاتح، والأسود يفتح على الداكن
        $this->assertStringContainsString('--cl:#9e9e9e;--cd:#ffffff', $html);
        $this->assertStringContainsString('--cl:#111111;--cd:#888888', $html);
        $this->assertSame([2, 1], [substr_count($html, '>متوفر<'), substr_count($html, '>غير متوفر<')]);
        $html = \App\Services\ProductOptions::html($o([5.0, 5.0, 6.5, 5.0], 4), [], true);
        $this->assertStringContainsString('class="pvo-l pvo-sc"', $html); // 4 ألوان: سطر ينسحب
        $this->assertSame([4, 1], [substr_count($html, '<em>'), substr_count($html, '>حجز مسبق<')]);
    }

    public function test_every_page_style_shows_options(): void
    {
        $p = $this->grip();
        foreach (\App\Services\Site::PRODUCT_STYLES as $k => $s) {
            $s = is_string($k) ? $k : $s;
            $this->putJson('/api/admin/appearance', ['product_style' => $s])->assertOk();
            $html = $this->get('/p/'.$p['slug'])->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'id="pdVersionsBox"'), $s);
            $this->assertSame(3, substr_count($html, 'role="radio"'), $s);
        }
    }

    public function test_order_takes_stock_of_chosen_option(): void
    {
        $p = $this->grip();
        [$o, $y] = [$this->vid($p['id'], 'v2'), $this->vid($p['id'], 'v3')];
        // التطبيق القديم بدون اختيار
        $this->order([["db-{$p['id']}", 1, 5]], 7)->assertStatus(409);
        $r = $this->order([["db-{$p['id']}-$o", 2, 5], ["db-{$p['id']}-$y", 1, 6]], 18);
        $r->assertCreated();
        $this->assertSame([2, 2], [$this->qty($o), $this->qty($y)]);
        $items = DB::table('order_items')->orderBy('id')->get();
        $this->assertSame(['برتقالي', 'أصفر'], $items->pluck('variant_ar')->all());
        $this->assertStringContainsString('uploads/o.webp', $items[0]->image_url);
        // أكثر من المتوفر، وخيار منتج آخر
        $this->order([["db-{$p['id']}-$o", 3, 5]], 17)->assertStatus(409);
        $n = $this->save(['name_ar' => 'شاحن', 'price' => 9, 'stock_qty' => 2]);
        $this->order([["db-{$n['id']}-$o", 1, 9]], 11)->assertStatus(409);
        // الإلغاء يرجّع لنفس الخيار
        $id = DB::table('orders')->latest('id')->value('id');
        $this->postJson("/api/admin/orders/$id/status", ['status' => 'cancelled'])->assertOk();
        $this->assertSame([4, 3], [$this->qty($o), $this->qty($y)]);
    }

    public function test_discount_counts_each_option_line(): void
    {
        $p = $this->grip();
        [$o, $y] = [$this->vid($p['id'], 'v2'), $this->vid($p['id'], 'v3')];
        DB::table('coupons')->insert(['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->postJson('/api/cart/discount', ['items' => [['id' => "db-{$p['id']}-$o", 'qty' => 1], ['id' => "db-{$p['id']}-$y", 'qty' => 1]], 'code' => 'TEN'])->assertOk()->json();
        $this->assertEqualsWithDelta(1.1, $r['discount'] ?? $r['coupon']['discount'] ?? 0, 0.001, json_encode($r, JSON_UNESCAPED_UNICODE));
    }

    public function test_external_options_stay_out_of_capital(): void
    {
        $p = $this->save(['name_ar' => 'خارجي', 'price' => 5, 'is_external' => true, 'external_on' => true,
            'option_set' => ['groups' => self::COLORS, 'rows' => [['key' => 'v1', 'qty' => 1], ['key' => 'v2', 'qty' => 0], ['key' => 'v3', 'qty' => 1, 'cost' => 3]]]]);
        [$k, $o] = [$this->vid($p['id'], 'v1'), $this->vid($p['id'], 'v2')];
        $this->assertSame([\App\Services\External::STOCK, 0], [$this->qty($k), $this->qty($o)]);
        $this->assertSame(0, DB::table('product_variants')->where('product_id', $p['id'])->whereNotNull('cost')->count());
        $this->order([["db-{$p['id']}-$k", 3, 5]], 17)->assertCreated();
        $this->order([["db-{$p['id']}-$o", 1, 5]], 7)->assertStatus(409);
        $this->assertSame(\App\Services\External::STOCK, $this->qty($k));
        $this->assertSame(0, DB::table('pos_stock_movements')->whereIn('variant_id', [$k, $o])->count());
        $r = $this->getJson(self::POS.'/reports/profit')->assertOk()->json();
        $this->assertEquals([0, 0], [$r['revenue'], $r['gross_profit']]);
        $this->assertEquals(0, $this->getJson('/api/admin/products')->json('capital.value'));
        // كل الخيارات توقف وترجع
        $rows = $p['option_set']['rows'];
        $off = $this->save(['name_ar' => 'خارجي', 'price' => 5, 'is_external' => true, 'external_on' => false, 'option_set' => ['groups' => self::COLORS, 'rows' => $rows]], $p['id']);
        $this->assertSame(0, $off['stock_qty']);
    }

    public function test_capital_and_admin_list_count_all_options(): void
    {
        $p = $this->grip();
        $r = $this->getJson('/api/admin/products')->assertOk()->json();
        $row = collect($r['products'])->firstWhere('id', $p['id']);
        $this->assertSame([7, true, 3, 1], [$row['stock'], $row['has_options'], $row['option_count'], $row['option_out']]);
        $this->assertEquals(17, $row['cost_value']);   // 4×2 + 3×3
        $this->assertEquals(17, $r['capital']['value']);
        $sku = DB::table('product_variants')->where('id', $this->vid($p['id'], 'v3'))->value('sku');
        $this->assertCount(1, $this->getJson('/api/admin/products?q='.$sku)->json('products'));
        $pick = $this->getJson('/api/admin/orders/products?q='.rawurlencode('مسكة'))->assertOk()->json('products');
        $this->assertSame(['أسود', 'برتقالي', 'أصفر'], array_column($pick, 'variant'));
    }

    public function test_screens_that_do_not_know_options_are_refused(): void
    {
        $p = $this->grip();
        $this->patchJson("/api/admin/products/{$p['id']}/quick", ['price' => 1, 'stock_qty' => 1])->assertStatus(422);
        $this->postJson(self::POS."/products/{$p['id']}/stock", ['mode' => 'set', 'qty' => 1, 'note' => 'x'])->assertStatus(422);
        $this->assertSame(7, ProductOptions::total($p['id']));
        $list = $this->getJson(self::POS.'/products?options=1&q='.rawurlencode('مسكة'))->assertOk()->json('products');
        $this->assertSame(['أسود', 'برتقالي', 'أصفر'], array_column($list, 'variant'));
        $this->assertCount(1, $this->getJson(self::POS.'/products?q='.rawurlencode('مسكة'))->json('products'));
    }

    public function test_duplicate_copies_options(): void
    {
        $p = $this->grip();
        $c = $this->postJson("/api/admin/products/{$p['id']}/duplicate")->assertSuccessful()->json('product');
        $this->assertNotSame($p['id'], $c['id']);
        $this->assertCount(3, $c['option_set']['rows']);
        $this->assertSame([null, 'v1', 'v2', 'v2'], array_column($c['images'], 'v'));
        $this->assertSame(7, ProductOptions::total($p['id']));
        $this->assertEmpty(array_intersect(array_column($c['option_set']['rows'], 'id'), array_column($p['option_set']['rows'], 'id')));
    }

    public function test_pos_grid_products_stay_as_they_were(): void
    {
        $p = $this->save(['name_ar' => 'كفر', 'price' => 3, 'stock_qty' => 5]);
        $this->postJson(self::POS."/products/{$p['id']}/grid", ['sizes' => [], 'colors' => ['أحمر', 'أزرق']])->assertSuccessful();
        $f = $this->getJson('/api/admin/products/'.$p['id'])->json('product');
        $this->assertNull($f['option_set']);
        $this->assertGreaterThanOrEqual(2, count($f['option_grid']));
        $this->order([["db-{$p['id']}", 1, 3]], 5)->assertCreated();
    }

    /** يحفظ المنتج بالألوان المذكورة فقط كما يفعل المحرر (الكمية الظاهرة = seen) */
    private function keep(array $p, array $keys, array $over = [])
    {
        $f = $this->getJson("/api/admin/products/{$p['id']}")->json('product');
        $rows = collect($f['option_set']['rows'])->whereIn('key', $keys)->map(fn ($r) => $r + ['seen' => $r['qty']])->values()->all();

        return $this->postJson("/api/admin/products/{$p['id']}", $over + ['name_ar' => 'مسكة هاتف', 'price' => 5, 'cost' => 2, 'sku' => $f['sku'], 'barcode' => $f['barcode'], 'stock_qty' => $f['stock_qty'], 'stock_seen' => $f['stock_qty'],
            'option_set' => ['groups' => [['name' => 'اللون', 'type' => 'c', 'vals' => array_values(array_filter(self::COLORS[0]['vals'], fn ($v) => in_array($v['id'], $keys, true)))]], 'rows' => $rows]]);
    }

    private function off(array $p, int $qty)
    {
        $f = $this->getJson("/api/admin/products/{$p['id']}")->json('product');

        return $this->postJson("/api/admin/products/{$p['id']}", ['name_ar' => $f['name_ar'], 'slug' => $f['slug'], 'price' => 5, 'cost' => 2, 'sku' => $f['sku'], 'barcode' => $f['barcode'], 'stock_qty' => $qty, 'stock_seen' => $f['stock_qty'], 'option_set' => null]);
    }

    public function test_first_option_can_be_removed_and_codes_stay_with_their_option(): void
    {
        $p = $this->grip(['barcode' => 'BC1']);
        $o = $this->vid($p['id'], 'v2');
        DB::table('product_variants')->where('id', $o)->update(['barcode' => 'BC2']);
        $this->keep($p, ['v2', 'v3'])->assertOk();
        $v = DB::table('product_variants')->find($o);
        $this->assertSame(['GRIP-2', 'BC2'], [$v->sku, $v->barcode]);
        $this->keep($p, ['v2', 'v3'])->assertOk();
        // رمز وباركود الخيار المحذوف يُكتبان من جديد على المنتج
        $this->keep($p, ['v2', 'v3'], ['sku' => 'GRIP', 'barcode' => 'BC1'])->assertOk();
        $v = DB::table('product_variants')->find($o);
        $this->assertSame(['GRIP', 'BC1'], [$v->sku, $v->barcode]);
        $this->off($p, 7)->assertOk();
        $f = $this->getJson("/api/admin/products/{$p['id']}")->json('product');
        $this->assertSame(['GRIP', 'BC1', 7], [$f['sku'], $f['barcode'], $f['stock_qty']]);
    }

    public function test_options_turned_on_again_keep_the_stock(): void
    {
        $p = $this->grip();
        $this->off($p, 8)->assertOk();
        $vals = self::COLORS[0]['vals'];
        $q = $this->save(['name_ar' => 'مسكة', 'price' => 5, 'cost' => 2, 'sku' => 'GRIP', 'stock_qty' => 8, 'stock_seen' => 8, 'option_set' => ['groups' => [['name' => 'اللون', 'type' => 'c', 'vals' => [$vals[1], $vals[0]]]],
            'rows' => [['id' => null, 'key' => 'v2', 'qty' => 8, 'seen' => 8], ['id' => null, 'key' => 'v1', 'qty' => 0]]]], $p['id']);
        $this->assertSame([8, 0], array_column($q['option_set']['rows'], 'qty'));
        $this->assertSame(8, (int) DB::table('product_variants')->where('product_id', $p['id'])->sum('stock_qty'));
    }

    public function test_grid_options_keep_their_cost(): void
    {
        $p = $this->save(['name_ar' => 'كفر', 'price' => 3, 'cost' => 1, 'stock_qty' => 5, 'sku' => 'K']);
        $this->postJson(self::POS."/products/{$p['id']}/grid", ['sizes' => [], 'colors' => ['أحمر', 'أزرق']])->assertSuccessful();
        DB::table('product_variants')->where('product_id', $p['id'])->where('option2', 'أزرق')->update(['cost' => 2.5, 'stock_qty' => 10]);
        $g = $this->getJson("/api/admin/products/{$p['id']}")->json('product.option_grid');
        $this->assertEquals([1, 2.5], array_column($g, 'cost'));
        $q = $this->save(['name_ar' => 'كفر', 'price' => 3, 'cost' => 1.5, 'sku' => 'K', 'stock_qty' => 5, 'stock_seen' => 5, 'option_set' => ['groups' => [['name' => 'اللون', 'type' => 'c', 'vals' => [['id' => 'v1', 't' => 'أحمر'], ['id' => 'v2', 't' => 'أزرق']]]],
            'rows' => array_map(fn ($r, $i) => ['id' => $r['id'], 'key' => 'v'.($i + 1), 'qty' => $r['qty'], 'seen' => $r['qty'], 'cost' => null], $g, [0, 1])]], $p['id']);
        $this->assertEquals([1.5, 2.5], DB::table('product_variants')->where('product_id', $p['id'])->orderBy('id')->pluck('cost')->map(fn ($c) => (float) $c)->all());
        $this->assertSame([5, 10], array_column($q['option_set']['rows'], 'qty'));
    }

    public function test_cancelled_order_of_stopped_option_returns_visible_stock(): void
    {
        $p = $this->grip();
        $o = $this->vid($p['id'], 'v2');
        $this->order([["db-{$p['id']}-$o", 2, 5]], 12)->assertCreated();
        $id = (int) DB::table('orders')->max('id');
        $this->off($p, 5)->assertOk();
        // تعديل العنوان بعد إيقاف الخيارات: اللون وصورته يبقيان
        $row = DB::table('order_items')->where('order_id', $id)->first();
        $this->assertSame('uploads/o.webp', $row->image_url);
        $this->postJson("/api/admin/orders/$id/status", ['status' => 'cancelled'])->assertOk();
        $this->assertSame(7, $this->getJson("/api/admin/products/{$p['id']}")->json('product.stock_qty'));
        $this->assertSame(0, $this->qty($o));
        $this->postJson("/api/admin/orders/$id/status", ['status' => 'new'])->assertOk();
        $this->assertSame(5, $this->getJson("/api/admin/products/{$p['id']}")->json('product.stock_qty'));
    }

    public function test_stock_back_to_removed_option_is_shown_and_not_wiped(): void
    {
        $p = $this->grip();
        $o = $this->vid($p['id'], 'v2');
        $this->order([["db-{$p['id']}-$o", 2, 5]], 12)->assertCreated();
        $this->keep($p, ['v1', 'v3'])->assertOk();
        $this->postJson('/api/admin/orders/'.DB::table('orders')->max('id').'/status', ['status' => 'cancelled'])->assertOk();
        $f = $this->getJson("/api/admin/products/{$p['id']}")->json('product');
        $this->assertSame([['name' => 'برتقالي', 'qty' => 2]], $f['option_left']);
        $rows = array_map(fn ($r) => $r + ['seen' => $r['qty']], $f['option_set']['rows']);
        $d = fn ($r) => ['name_ar' => 'مسكة', 'price' => 5, 'cost' => 2, 'sku' => $f['sku'], 'stock_qty' => 3, 'stock_seen' => 3, 'option_set' => ['groups' => self::COLORS, 'rows' => [...$rows, $r]]];
        $this->postJson("/api/admin/products/{$p['id']}", $d(['key' => 'v2', 'qty' => 0]))->assertStatus(409)->assertJsonPath('error.stock', 2);
        $this->save($d(['key' => 'v2', 'qty' => 2, 'seen' => 2]), $p['id']);
        $this->assertSame([2, true], [$this->qty($o), (bool) DB::table('product_variants')->where('id', $o)->value('is_active')]);
    }

    public function test_preorder_of_option_blocks_removal_and_is_served_after_turning_off(): void
    {
        $p = $this->grip(['preorder' => true]);
        $k = $this->vid($p['id'], 'v1');
        $this->order([["db-{$p['id']}-$k", 2, 5]], 12)->assertCreated();
        $this->keep($p, ['v2', 'v3'], ['preorder' => true])->assertStatus(422);
        $this->off($p, 7)->assertOk();
        $this->assertSame(5, $this->getJson("/api/admin/products/{$p['id']}")->json('product.stock_qty'));
        $this->assertSame(0, (int) DB::table('order_items')->max('preorder'));
    }

    public function test_draft_purchase_of_removed_option(): void
    {
        $p = $this->grip();
        $o = $this->vid($p['id'], 'v2');
        $s = DB::table('pos_suppliers')->insertGetId(['name' => 'S', 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->postJson(self::POS.'/purchases', ['supplier_id' => $s, 'items' => [['product_id' => $p['id'], 'variant_id' => $o, 'qty' => 5, 'unit_cost' => 2]]])->json('purchase.id');
        $this->keep($p, ['v1', 'v3'])->assertOk();
        $this->postJson(self::POS."/purchases/$id/receive", [])->assertStatus(422);
        $this->assertSame(0, $this->qty($o));
        $this->off($p, 3)->assertOk();
        $this->postJson(self::POS."/purchases/$id/receive", [])->assertOk();
        $this->assertSame(8, $this->getJson("/api/admin/products/{$p['id']}")->json('product.stock_qty'));
    }

    public function test_weight_labels_feed_and_alerts_follow_the_option(): void
    {
        $p = $this->grip(['weight_kg' => 0.2]);
        [$k, $o] = [$this->vid($p['id'], 'v1'), $this->vid($p['id'], 'v2')];
        $this->postJson(self::POS.'/labels', ['items' => [['id' => $p['id'], 'qty' => 1]]])->assertStatus(422);
        $this->assertSame('مسكة هاتف — برتقالي', $this->postJson(self::POS.'/labels', ['items' => [['id' => $p['id'], 'variant_id' => $o, 'qty' => 1]]])->json('labels.0.name'));
        $this->assertSame('uploads/o.webp', \App\Services\Merchant::collect()['items'][0]['images'][0]);
        $this->assertContains('مسكة هاتف — أسود', array_column($this->getJson('/api/admin/overview')->json('low_stock'), 'name'));
        $this->keep($p, ['v2', 'v3'], ['weight_kg' => 5])->assertOk();
        $q = $this->postJson('/api/shipping/quote', ['country' => 'SA', 'items' => [['id' => "db-{$p['id']}-$o", 'qty' => 1]], 'subtotal' => 5]);
        $this->assertEquals(5, $q->json('weight_kg') ?? $q->json('data.weight_kg'));
        // أقل سعر لا يتغير بنفاد خيار (تنبيه نزول السعر)
        $low = fn () => (float) DB::table('products as p')->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(ProductOptions::pick()))->where('p.id', $p['id'])->selectRaw(ProductOptions::lowest().' as x')->value('x');
        $was = $low();
        DB::table('product_variants')->where('id', $o)->update(['stock_qty' => 0]);
        $this->assertSame([5.0, 5.0], [$was, $low()]);
    }

    public function test_editing_old_order_keeps_colour_and_photo(): void
    {
        $p = $this->grip(['option_set' => ['groups' => self::COLORS, 'rows' => [['key' => 'v1', 'qty' => 3], ['key' => 'v2', 'qty' => 4], ['key' => 'v3', 'qty' => 3]]]]);
        [$k, $o] = [$this->vid($p['id'], 'v1'), $this->vid($p['id'], 'v2')];
        $this->order([["db-{$p['id']}-$k", 1, 5], ["db-{$p['id']}-$o", 1, 5]], 12)->assertCreated();
        $id = DB::table('orders')->max('id');
        $lines = fn () => DB::table('order_items')->where('order_id', $id)->orderBy('id')->get()->map(fn ($i) => [$i->variant_ar, $i->image_url])->all();
        $was = $lines();
        $this->off($p, 8)->assertOk();
        $this->postJson("/api/admin/orders/$id", ['items' => [['variant_id' => $k, 'name' => 'x', 'price' => 5, 'qty' => 1], ['variant_id' => $o, 'name' => 'x', 'price' => 5, 'qty' => 2]], 'name' => 'سالم علي', 'phone' => '+96551234567',
            'email' => 'buyer@x.com', 'country' => 'KW', 'governorate' => 'a', 'area' => 'b', 'block' => '1', 'street' => '2', 'building' => '3', 'shipping_fee' => 2, 'payment_status' => 'pending', 'status' => 'new'])->assertOk();
        $this->assertSame([['أسود', 'uploads/k.webp'], ['برتقالي', 'uploads/o.webp']], $was);
        $this->assertSame($was, $lines());
        $this->assertSame(7, $this->getJson("/api/admin/products/{$p['id']}")->json('product.stock_qty'));   // القطعة الزائدة من كمية المنتج
    }

    private function stocks(array $p): int
    {
        return (int) DB::table('product_variants')->where('product_id', $p['id'])->sum('stock_qty');
    }

    public function test_deleting_shop_sale_after_options_turned_off(): void
    {
        $ctx = ['admin_id' => DB::table('admins')->value('id'), 'user' => null, 'role' => 'owner'];
        foreach (['none', 'void', 'return', 'damaged'] as $how) {
            $p = $this->grip(['sku' => 'S-'.$how, 'name_ar' => 'مسكة '.$how]);
            $this->postJson(self::POS.'/sales', ['items' => [['variant_id' => $this->vid($p['id'], 'v2'), 'qty' => 2, 'price' => 5]], 'payments' => [['method' => 'cash', 'amount' => 10]]])->assertSuccessful();
            $s = (int) DB::table('pos_sales')->max('id');
            $this->off($p, 5)->assertOk();
            if ($how === 'void') {
                \App\Services\Systempos\Sales::void($s, 'x', $ctx);
            } elseif ($how !== 'none') {
                \App\Services\Systempos\Sales::returnItems($s, [['item_id' => DB::table('pos_sale_items')->where('sale_id', $s)->value('id'), 'qty' => 2, 'damaged' => $how === 'damaged']], 'cash', 'x', $ctx);
            }
            $this->assertSame(in_array($how, ['none', 'damaged'], true) ? 5 : 7, $this->stocks($p), $how);
            \App\Services\Systempos\Sales::destroy($s, $ctx);
            $this->assertSame(7, $this->stocks($p), $how);
        }
    }

    public function test_cancel_or_purge_purchase_after_options_turned_off(): void
    {
        foreach (['purge', 'cancel', 'cancel-purge'] as $how) {
            $p = $this->grip(['sku' => 'B-'.$how, 'name_ar' => 'مسكة '.$how]);
            $line = fn ($k, $q) => ['product_id' => $p['id'], 'variant_id' => $this->vid($p['id'], $k), 'qty' => $q, 'unit_cost' => 2];
            $id = $this->postJson(self::POS.'/purchases', ['purchase_date' => now()->toDateString(), 'receive' => 1, 'items' => [$line('v2', 10), $line('v3', 4)]])->assertSuccessful()->json('purchase.id');
            $this->off($p, 21)->assertOk();
            foreach (explode('-', $how) as $do) {
                $this->postJson(self::POS."/purchases/$id/$do")->assertOk();
                $this->assertSame(7, $this->stocks($p), $how);
            }
        }
    }

    public function test_stopped_options_cost_and_grid_after_off(): void
    {
        $p = $this->grip();
        $o = $this->vid($p['id'], 'v2');
        $this->order([["db-{$p['id']}-$o", 2, 5]], 12)->assertCreated();
        $id = DB::table('orders')->max('id');
        $this->off($p, 5)->assertOk();
        // مقاسات من نقطة البيع بعد إيقاف الخيارات: الكمية الراجعة على الصف الأساسي وليست على صف مخفي
        $this->postJson(self::POS."/products/{$p['id']}/grid", ['sizes' => ['S', 'L'], 'colors' => []])->assertSuccessful();
        $this->postJson("/api/admin/orders/$id/status", ['status' => 'cancelled'])->assertOk();
        $this->assertSame(0, (int) DB::table('product_variants')->where('product_id', $p['id'])->where('is_active', false)->sum('stock_qty'));
        $this->assertSame(7, $this->stocks($p));
        // تشغيل الخيارات من جديد بخانة تكلفة فارغة = تكلفة المنتج، وليست تكلفة الخيار القديمة
        $q = $this->grip(['sku' => 'C', 'name_ar' => 'ثاني']);
        $this->off($q, 7)->assertOk();
        $this->save(['name_ar' => 'ثاني', 'price' => 9, 'cost' => 8, 'sku' => 'C', 'stock_qty' => 7, 'stock_seen' => 7, 'option_set' => ['groups' => self::COLORS,
            'rows' => [['id' => null, 'key' => 'v1', 'qty' => 7, 'seen' => 7, 'cost' => null], ['id' => null, 'key' => 'v2', 'qty' => 5, 'cost' => null], ['id' => null, 'key' => 'v3', 'qty' => 5, 'cost' => null]]]], $q['id']);
        $this->assertEquals([8, 8, 8], DB::table('product_variants')->where('product_id', $q['id'])->pluck('cost')->map(fn ($c) => (float) $c)->all());
    }

    public function test_purchase_reversal_takes_only_what_moved_to_the_main_row(): void
    {
        $buy = fn (array $p, array $l) => $this->postJson(self::POS.'/purchases', ['purchase_date' => now()->toDateString(), 'receive' => 1,
            'items' => array_map(fn ($k) => ['product_id' => $p['id'], 'variant_id' => $this->vid($p['id'], $k), 'qty' => 5, 'unit_cost' => 2], $l)])->assertSuccessful()->json('purchase.id');
        // الكمية الباقية أقل من الفاتورة: رفض واضح مهما كان ترتيب السطور
        $p = $this->grip(['sku' => 'A1', 'name_ar' => 'واحد']);
        $id = $buy($p, ['v2', 'v1']);
        $this->off($p, 7)->assertOk();
        $this->postJson(self::POS."/purchases/$id/cancel")->assertStatus(422);
        // أُلغيت والخيارات متوقفة ثم رجعت الخيارات: الحذف النهائي لا يزيد شيئاً
        $p = $this->grip(['sku' => 'A2', 'name_ar' => 'اثنين']);
        $id = $buy($p, ['v2']);
        $this->off($p, 12)->assertOk();
        $this->postJson(self::POS."/purchases/$id/cancel")->assertOk();
        $this->save(['name_ar' => 'اثنين', 'price' => 5, 'cost' => 2, 'stock_qty' => 7, 'stock_seen' => 7, 'option_set' => ['groups' => self::COLORS, 'rows' => [['key' => 'v1', 'qty' => 7, 'seen' => 7], ['key' => 'v2', 'qty' => 0], ['key' => 'v3', 'qty' => 0]]]], $p['id']);
        $this->postJson(self::POS."/purchases/$id/purge")->assertOk();
        $this->assertSame(7, $this->stocks($p));
        // خيار حُذف وحده وطلعت كميته، ثم أُوقفت الخيارات: لا يُسحب من كمية غيره
        foreach (['cancel' => 422, 'purge' => 200] as $do => $status) {
            $p = $this->grip(['sku' => 'A3'.$do, 'name_ar' => 'ثلاثة '.$do]);
            $id = $buy($p, ['v2']);
            $this->keep($p, ['v1', 'v3'], ['name_ar' => 'ثلاثة '.$do])->assertOk();
            $this->off($p, 3)->assertOk();
            $this->postJson(self::POS."/purchases/$id/$do")->assertStatus($status);
            $this->assertSame(3, $this->stocks($p));
        }
    }
}
