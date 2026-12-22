<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\External;
use App\Services\Systempos\Inventory;
use App\Services\Systempos\StocktakePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * «منتج خارجي»: متاح للبيع فقط. سماعة المتجر 10 (تكلفتها 6) + منتج خارجي 5 ← العميل يدفع 15،
 * والمبيعات في التقارير 10 والربح 4، ولا يدخل رأس المال أو الجرد أو حركة المخزون.
 */
class ExternalProductTest extends TestCase
{
    use RefreshDatabase;

    private const POS = '/api/admin/systempos';

    private int $own;

    private int $ownV;

    private int $ext;

    private int $extV;

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'KW', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^\\d+$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->own = $this->save(['name_ar' => 'سماعة', 'price' => 10, 'cost' => 6, 'stock_qty' => 20]);
        $this->ext = $this->save(['name_ar' => 'منتج خارجي', 'price' => 5, 'is_external' => true, 'external_on' => true]);
        $this->ownV = $this->vid($this->own);
        $this->extV = $this->vid($this->ext);
    }

    private function save(array $d, ?int $id = null): int
    {
        return $this->postJson('/api/admin/products'.($id ? "/$id" : ''), $d)->assertSuccessful()->json('product.id');
    }

    private function vid(int $pid): int
    {
        return (int) DB::table('product_variants')->where('product_id', $pid)->min('id');
    }

    private function stock(int $pid): int
    {
        return (int) DB::table('product_variants')->where('product_id', $pid)->orderBy('id')->value('stock_qty');
    }

    private function sell(array $items, float $pay, array $over = []): array
    {
        return $this->postJson(self::POS.'/sales', $over + ['items' => array_map(fn ($i) => ['variant_id' => $i[0], 'qty' => $i[1]], $items),
            'payments' => [['method' => 'cash', 'amount' => $pay]]])->assertCreated()->json('sale');
    }

    private function order(array $items, float $total)
    {
        return $this->postJson('/api/orders', [
            'token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => array_map(fn ($i) => ['id' => 'db-'.$i[0], 'qty' => $i[1], 'price' => $i[2]], $items),
            'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => $total,
            'name' => 'سالم علي', 'phone' => '+96551234567', 'email' => 'buyer@x.com', 'governorate' => 'العاصمة', 'area' => 'الشامية', 'block' => '1', 'street' => '2', 'house' => '3',
        ]);
    }

    private function profit(): array
    {
        return $this->getJson(self::POS.'/reports/profit')->assertOk()->json();
    }

    /** مجموع كل التقارير يطابق صفحة الأرباح (حسب المنتج، حسب الفاتورة، حسب اليوم) */
    private function assertReportsAgree(float $sales, float $profit): void
    {
        $p = $this->profit();
        $this->assertEqualsWithDelta($sales, $p['revenue'], 0.002, 'sales');
        $gross = $p['gross_profit'] + $p['delivery']['net'];
        $this->assertEqualsWithDelta($profit, $gross, 0.002, 'profit');
        $this->assertEqualsWithDelta($sales, array_sum(array_column($p['days'], 'revenue')), 0.003, 'days');
        $this->assertEqualsWithDelta($profit, array_sum(array_column($p['days'], 'profit')), 0.003, 'days profit');
        $inv = $this->getJson(self::POS.'/reports/invoices')->assertOk()->json('invoices');
        $this->assertEqualsWithDelta($sales, array_sum(array_column($inv, 'revenue')), 0.003, 'invoices');
        $this->assertEqualsWithDelta($profit, array_sum(array_column($inv, 'profit')), 0.003, 'invoices profit');
        $rows = $this->getJson(self::POS.'/reports/breakdown?by=product')->assertOk()->json('rows');
        $this->assertNotContains($this->ext, array_column($rows, 'id'));
        $this->assertEqualsWithDelta($sales, array_sum(array_column($rows, 'revenue')), 0.003, 'products');
        $this->assertEqualsWithDelta($profit, array_sum(array_column($rows, 'profit')), 0.003, 'products profit');
        $ov = $this->getJson('/api/admin/overview')->assertOk()->json();
        $this->assertNotContains('منتج خارجي', array_column($ov['top'], 'name'));
        $this->assertNotContains($this->ext, array_column($ov['low_stock'], 'id'));
    }

    public function test_owner_example_pos_sale(): void
    {
        $s = $this->sell([[$this->ownV, 1], [$this->extV, 1]], 15);
        $this->assertEquals(15, $s['total']);
        $this->assertCount(2, $s['items']);
        $this->assertEquals(4, $s['profit']);
        $this->assertEquals(6, $s['cost']);
        $this->assertReportsAgree(10, 4);
        $ov = $this->getJson('/api/admin/overview')->json();
        $this->assertEquals([10, 1, 10], [$ov['sales'], $ov['orders'], $ov['avg']]);
        $this->assertEquals(15, $ov['latest'][0]['total']);   // الفاتورة بسعرها الكامل
        // الكمية ثابتة ولا حركة مخزون له
        $this->assertSame([19, External::STOCK], [$this->stock($this->own), $this->stock($this->ext)]);
        $this->assertSame(0, DB::table('pos_stock_movements')->where('product_id', $this->ext)->count());
        $l = $this->getJson(self::POS.'/sales')->assertOk()->json();
        $this->assertEquals([15, 4], [$l['sales'][0]['total'], $l['sales'][0]['profit']]);
        $this->assertEquals([10, 4], [$l['summary']['total'], $l['summary']['profit']]);
        $this->getJson(self::POS.'/reports/today')->assertOk()->assertJsonPath('today.revenue', 10);
        $c = $this->getJson(self::POS.'/reports/control')->assertOk()->json('cashiers.0');
        $this->assertEquals([10, 4, 1], [$c['total'], $c['profit'], $c['count']]);
    }

    public function test_not_in_capital_stocktake_or_low_stock(): void
    {
        // حتى لو عليه تكلفة قديمة محفوظة
        DB::table('product_variants')->where('id', $this->extV)->update(['cost' => 3]);
        $c = $this->getJson(self::POS.'/reports/capital')->assertOk()->json();
        $this->assertEquals([120, 20, 1], [$c['equity']['capital'], $c['inventory']['units'], $c['inventory']['items']]);
        $d = $this->getJson(self::POS.'/reports/capital-products')->assertOk()->json();
        $this->assertSame([$this->own], array_column($d['items'], 'id'));
        $this->assertSame(['سماعة'], array_map(fn ($r) => $r->name, StocktakePdf::rows()));
        $l = $this->getJson('/api/admin/products')->assertOk()->json();
        $this->assertEquals([120, 20], [$l['capital']['value'], $l['capital']['units']]);
        $row = collect($l['products'])->firstWhere('id', $this->ext);
        $this->assertTrue($row['is_external']);
        // متوقف: ليس «نافداً» في التنبيهات
        $this->patchJson("/api/admin/products/{$this->ext}/quick", ['price' => 5, 'stock_qty' => 0])->assertOk();
        $this->assertSame([], $this->getJson('/api/admin/overview')->json('low_stock'));
        $this->assertSame([], $this->getJson('/api/admin/products?stock=out')->json('products'));
    }

    public function test_store_order_with_delivery(): void
    {
        $this->order([[$this->own, 1, 10], [$this->ext, 3, 5]], 27)->assertCreated();   // 25 + توصيل 2
        $o = DB::table('orders')->first();
        $this->assertEquals(27, $o->total);
        $this->assertSame([19, External::STOCK], [$this->stock($this->own), $this->stock($this->ext)]);
        $this->assertNull(DB::table('order_items')->where('product_id', $this->ext)->value('unit_cost'));
        // المبيعات 10 + توصيل 2، والربح 4 + (2 − 3)
        $this->assertReportsAgree(12, 3);
        $this->assertEquals(12, $this->getJson('/api/admin/overview')->json('sales'));
        // إلغاء الطلب يرجع كمية المتجر فقط
        $this->postJson("/api/admin/orders/{$o->id}/status", ['status' => 'cancelled', 'notify' => false])->assertOk();
        $this->assertSame([20, External::STOCK], [$this->stock($this->own), $this->stock($this->ext)]);
        $this->assertSame(0, DB::table('pos_stock_movements')->where('product_id', $this->ext)->count());
        $this->assertReportsAgree(0, 0);
    }

    public function test_external_only_order_and_sale(): void
    {
        $this->sell([[$this->extV, 200]], 1000);
        $p = $this->profit();
        $this->assertEquals([0, 0, 0], [$p['revenue'], $p['net_profit'], $p['orders']]);
        $this->assertSame([], $this->getJson(self::POS.'/reports/invoices')->json('invoices'));
        $this->assertEquals([0, 0], array_values(array_intersect_key($this->getJson('/api/admin/overview')->json(), ['sales' => 1, 'orders' => 1])));
        // طلب كله خارجي: لا يدخل منه شيء، حتى التوصيل وأجرة المندوب
        $this->order([[$this->ext, 1, 5]], 7)->assertCreated();
        $p = $this->profit();
        $this->assertEquals([0, 0, 0, 0, 0], [$p['revenue'], $p['net_profit'], $p['orders'], $p['delivery']['net'], $p['delivery']['count']]);
        $this->assertSame([], $this->getJson(self::POS.'/reports/invoices')->json('invoices'));
        $this->assertEquals(0, $this->getJson('/api/admin/overview')->json('sales'));
        $o = $this->getJson('/api/admin/orders/'.DB::table('orders')->value('id'))->assertOk()->json('order');
        $this->assertEquals(7, $o['total']);
        $this->assertNull($o['delivery_cost']);
    }

    /** شراء «خدمة» ثم إلغاء الفاتورة وحذفها نهائياً: الكمية ترجع كما كانت */
    public function test_purging_a_cancelled_service_purchase_restores_quantity(): void
    {
        $id = $this->save(['name_ar' => 'صيانة', 'price' => 5, 'cost' => 1, 'stock_qty' => 35, 'is_service' => true]);
        $v = $this->vid($id);
        $sup = $this->postJson(self::POS.'/suppliers', ['name' => 'مورد'])->assertSuccessful()->json('supplier.id');
        $buy = $this->postJson(self::POS.'/purchases', ['supplier_id' => $sup, 'receive' => true,
            'items' => [['product_id' => $id, 'variant_id' => $v, 'qty' => 14, 'unit_cost' => 1]]])->assertCreated()->json('purchase.id');
        $before = (int) DB::table('product_variants')->where('id', $v)->value('stock_qty');
        $this->postJson(self::POS."/purchases/{$buy}/cancel")->assertOk();
        $this->postJson(self::POS."/purchases/{$buy}/purge")->assertOk();
        $this->assertSame([35, 35], [$before, (int) DB::table('product_variants')->where('id', $v)->value('stock_qty')]);
    }

    public function test_coupon_stats_ignore_external_goods(): void
    {
        $c = DB::table('coupons')->insertGetId(['code' => 'X1', 'type' => 'fixed', 'value' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->order([[$this->ext, 1, 5]], 7)->assertCreated();
        $this->order([[$this->own, 1, 10], [$this->ext, 1, 5]], 17)->assertCreated();
        DB::table('orders')->update(['coupon_id' => $c, 'discount' => 1.5, 'total' => DB::raw('total - 1.5')]);
        // المختلط فقط: خصم 1 من 1.5، ومبيعات 9 + توصيل 2
        $s = $this->getJson('/api/admin/coupons')->assertOk()->json('coupons.0.stats');
        $this->assertEquals([1, 1, 11], [$s['orders'], $s['discount'], $s['sales']]);
    }

    /** المنتج الخارجي لا يحمل شيئاً من التوصيل: مرتجعه بسعره فقط، والتوصيل كله على بضاعة المتجر */
    public function test_returned_external_carries_no_delivery(): void
    {
        DB::table('product_variants')->where('id', $this->ownV)->update(['cost' => 7]);
        $sale = fn (array $over = [], float $pay = 17) => $this->sell([[$this->ownV, 1], [$this->extV, 1]], $pay,
            $over + ['cod' => true, 'customer' => ['phone' => '51234567', 'name' => 'سالم'], 'delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3]]);
        $ret = function (array $s, bool $ext) {
            $i = collect($s['items'])->firstWhere('is_external', $ext);
            $before = (float) DB::table('pos_sales')->where('id', $s['id'])->value('refunded');
            $this->postJson(self::POS."/sales/{$s['id']}/return", ['method' => 'cash', 'items' => [['item_id' => $i['id'], 'qty' => 1]]])->assertOk();

            return round((float) DB::table('pos_sales')->where('id', $s['id'])->value('refunded') - $before, 3);
        };
        $net = fn () => [($p = $this->profit())['revenue'], round($p['gross_profit'] + $p['delivery']['net'], 3)];
        // مثال صاحب المتجر: يرجع 5 فقط، والمبيعات تبقى 12 والصافي 2
        $s = $sale();
        $this->assertEquals(5, $ret($s, true));
        $this->assertReportsAgree(12, 2);
        $this->assertEquals([12, 0, 2], [($c = $this->getJson(self::POS.'/reports/control')->json('cashiers.0'))['total'], $c['refunded'], $c['profit']]);
        // مع خصم 1.5 على الفاتورة (10%): الخارجي 4.5، والمتجر 9 + 2 − 7 − 3 = 1
        $d = $sale(['discount' => 1.5, 'discount_reason' => 'عميل', 'override' => true], 15.5);
        $this->assertEquals(4.5, $ret($d, true));
        $this->assertReportsAgree(23, 3);
        $this->assertEquals(11, $ret($d, false));
        // ثم رجّع بضاعة المتجر: الباقي كامل، مثل فاتورة بدون منتج خارجي (تبقى أجرة المندوب)
        $this->assertEquals(12, $ret($s, false));
        $this->assertEquals([0, -6], $net());
        // العكس: بضاعة المتجر أولاً، والخارجي باقٍ عند العميل
        $s = $sale();
        $this->assertEquals(12, $ret($s, false));
        $this->assertEquals([0, -9], $net());
        $this->assertEquals(5, $ret($s, true));
        $this->assertEquals([0, -9], $net());
        // هدية من المتجر (0) مع خارجي: الخارجي 5 فقط، والتوصيل يرجع مع الهدية
        foreach ([[true, 5, false, 2], [false, 2, true, 5]] as [$a, $x, $b2, $y]) {
            $was = $net();
            $g = $this->postJson(self::POS.'/sales', ['cod' => true, 'customer' => ['phone' => '51234567', 'name' => 'سالم'], 'delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3],
                'override' => true, 'discount_reason' => 'هدية', 'payments' => [['method' => 'cash', 'amount' => 7]],
                'items' => [['variant_id' => $this->ownV, 'qty' => 1, 'price' => 0], ['variant_id' => $this->extV, 'qty' => 1]]])->assertCreated()->json('sale');
            $this->assertEquals([$was[0] + 2, $was[1] - 8], $net());
            $this->assertEquals($x, $ret($g, $a));
            $this->assertEquals($a ? [$was[0] + 2, $was[1] - 8] : [$was[0], $was[1] - 3], $net());
            $this->assertEquals($y, $ret($g, $b2));
            $this->assertEquals([$was[0], $was[1] - 3], $net());
        }
        // فاتورة بدون منتج خارجي: مثل ما كانت (التوصيل بالنسبة على كل الأصناف)
        $b = $this->vid($this->save(['name_ar' => 'كفر', 'price' => 5, 'cost' => 1, 'stock_qty' => 9]));
        $s = $this->sell([[$this->ownV, 1], [$b, 1]], 17, ['cod' => true, 'customer' => ['phone' => '51234567', 'name' => 'سالم'], 'delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3]]);
        $this->postJson(self::POS."/sales/{$s['id']}/return", ['method' => 'cash', 'items' => [['item_id' => $s['items'][1]['id'], 'qty' => 1]]])->assertOk();
        $this->assertEquals(5.667, (float) DB::table('pos_sales')->where('id', $s['id'])->value('refunded'));
    }

    /** مثال صاحب المتجر: منتج 10 (تكلفته 7) + خارجي 5 + توصيل 2، والمندوب 3 ← العميل 17، المبيعات 12، الصافي 2 */
    public function test_owner_example_mixed_with_delivery(): void
    {
        DB::table('product_variants')->where('id', $this->ownV)->update(['cost' => 7]);
        $this->order([[$this->own, 1, 10], [$this->ext, 1, 5]], 17)->assertCreated();
        $this->assertReportsAgree(12, 2);
        $this->assertEquals(2, $this->profit()['net_profit']);
        $del = ['cod' => true, 'customer' => ['phone' => '51234567', 'name' => 'سالم'], 'delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3]];
        $s = $this->sell([[$this->ownV, 1], [$this->extV, 1]], 17, $del);
        $this->assertEquals([17, 2, 3], [$s['total'], $s['profit'], $s['delivery_cost']]);
        $this->assertReportsAgree(24, 4);
        // هدية من المتجر (0) مع منتج خارجي: التوصيل يبقى محسوباً، وسطره مستقل عن المنتجات المحذوفة
        $this->postJson(self::POS.'/sales', $del + ['override' => true, 'discount_reason' => 'هدية', 'payments' => [['method' => 'cash', 'amount' => 7]],
            'items' => [['variant_id' => $this->ownV, 'qty' => 1, 'price' => 0], ['variant_id' => $this->extV, 'qty' => 1]]])->assertCreated();
        $this->assertReportsAgree(26, -4);   // 4 + 2 − 3 − 7
        $this->deleteJson("/api/admin/products/{$this->own}")->assertOk();
        $rows = collect($this->getJson(self::POS.'/reports/breakdown?by=product')->json('rows'))->pluck('revenue', 'name');
        $this->assertEquals(['سماعة' => 24, 'توصيل' => 2], $rows->all());
    }

    public function test_discount_is_shared_and_returns_only_touch_own_goods(): void
    {
        // 10×2 + 5×2 = 30، خصم 3 (10%) ← 27: حصة المتجر 18 والخارجي 9
        $s = $this->sell([[$this->ownV, 2], [$this->extV, 2]], 27, ['discount' => 3, 'discount_reason' => 'عميل']);
        $this->assertReportsAgree(18, 6);
        $this->assertEquals(2, $this->profit()['pos']['discount']);
        $item = collect($s['items'])->firstWhere('variant_id', $this->extV);
        $this->assertTrue($item['is_external']);
        // مرتجع المنتج الخارجي (حتى «تالف»): لا يغيّر التقارير ولا المخزون
        $this->postJson(self::POS."/sales/{$s['id']}/return", ['method' => 'cash', 'items' => [['item_id' => $item['id'], 'qty' => 1, 'damaged' => true]]])->assertOk();
        $this->assertEquals(4.5, DB::table('pos_sales')->value('refunded'));
        $this->assertReportsAgree(18, 6);
        $this->assertSame([18, External::STOCK], [$this->stock($this->own), $this->stock($this->ext)]);
        $this->assertEquals(0, $this->getJson(self::POS.'/reports/control')->json('cashiers.0.refunded'));
        // مرتجع قطعة من المتجر
        $own = collect($s['items'])->firstWhere('variant_id', $this->ownV);
        $this->postJson(self::POS."/sales/{$s['id']}/return", ['method' => 'cash', 'items' => [['item_id' => $own['id'], 'qty' => 1]]])->assertOk();
        $this->assertReportsAgree(9, 3);
        $this->assertSame([19, External::STOCK], [$this->stock($this->own), $this->stock($this->ext)]);
        // إلغاء الفاتورة
        $this->postJson(self::POS."/sales/{$s['id']}/void", ['reason' => 'خطأ بالفاتورة'])->assertOk();
        $this->assertSame([20, External::STOCK], [$this->stock($this->own), $this->stock($this->ext)]);
        $this->assertReportsAgree(0, 0);
    }

    public function test_pos_delivery_with_external_and_full_return(): void
    {
        $s = $this->sell([[$this->ownV, 1], [$this->extV, 1]], 17, ['cod' => true, 'customer' => ['phone' => '51234567', 'name' => 'سالم'], 'delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3]]);
        $this->assertEquals(17, $s['total']);
        $this->assertEquals(3, $s['profit']);
        $this->assertReportsAgree(12, 3);
        $this->postJson(self::POS."/sales/{$s['id']}/return", ['method' => 'cash', 'items' => array_map(fn ($i) => ['item_id' => $i['id'], 'qty' => 1], $s['items'])])->assertOk();
        $this->assertEqualsWithDelta(0, $this->profit()['revenue'], 0.002);
    }

    public function test_credit_due_stays_full(): void
    {
        $this->sell([[$this->ownV, 1], [$this->extV, 1]], 0, ['payments' => [['method' => 'credit']], 'unpaid' => true, 'customer' => ['phone' => '51234567', 'name' => 'سالم']]);
        $this->assertEquals(15, $this->getJson(self::POS.'/customers?due=1')->assertOk()->json('customers.0.due'));
        $this->assertEquals(15, $this->getJson(self::POS.'/reports/capital')->json('assets.receivables'));
        $this->assertEquals(15, $this->getJson(self::POS.'/sales')->json('summary.due'));
        $this->assertReportsAgree(10, 4);
    }

    public function test_converting_keeps_old_sales_and_moves_real_stock_out(): void
    {
        $old = $this->sell([[$this->ownV, 2]], 20);
        $this->order([[$this->own, 1, 10]], 12)->assertCreated();
        $before = $this->profit();
        // إلى خارجي: 17 قطعة تخرج من المخزون بحركة، والمبيعات القديمة كما هي
        $this->save(['name_ar' => 'سماعة', 'price' => 10, 'is_external' => true, 'external_on' => true, 'stock_qty' => 17, 'stock_seen' => 17], $this->own);
        $this->assertSame(External::STOCK, $this->stock($this->own));
        $m = DB::table('pos_stock_movements')->where('product_id', $this->own)->orderByDesc('id')->first();
        $this->assertEquals([-17, 0], [$m->qty_change, $m->qty_after]);
        $this->assertEquals(0, $this->getJson(self::POS.'/reports/capital')->json('equity.capital'));
        $this->assertEquals($before, $this->profit());
        // بيع جديد لا يدخل
        $this->sell([[$this->ownV, 1]], 10);
        $this->assertEquals($before, $this->profit());
        // إلغاء الفاتورة القديمة بعد التحويل: تخرج من المبيعات ولا تلمس كمية المنتج الخارجي
        $n = DB::table('pos_stock_movements')->count();
        $this->postJson(self::POS."/sales/{$old['id']}/void", ['reason' => 'خطأ بالفاتورة'])->assertOk();
        $this->assertSame(External::STOCK, $this->stock($this->own));
        $this->assertSame($n, DB::table('pos_stock_movements')->count());
        // إلغاء الطلب القديم كذلك
        $this->postJson('/api/admin/orders/'.DB::table('orders')->value('id').'/status', ['status' => 'cancelled', 'notify' => false])->assertOk();
        $this->assertSame(External::STOCK, $this->stock($this->own));
        // رجع عادياً بكمية 8 وتكلفته القديمة محفوظة
        $this->save(['name_ar' => 'سماعة', 'price' => 10, 'is_external' => false, 'stock_qty' => 8, 'stock_seen' => External::STOCK], $this->own);
        $this->assertSame(8, $this->stock($this->own));
        $this->assertEquals(8, DB::table('pos_stock_movements')->where('product_id', $this->own)->orderByDesc('id')->value('qty_change'));
        $this->assertEquals(48, $this->getJson(self::POS.'/reports/capital')->json('equity.capital'));
        // حذف البيعة التي كانت خارجية لا يزيد المخزون
        $this->deleteJson(self::POS.'/sales/'.DB::table('pos_sales')->max('id'))->assertOk();
        $this->assertSame(8, $this->stock($this->own));
    }

    public function test_unavailable_stays_visible_but_cannot_be_sold(): void
    {
        $this->save(['name_ar' => 'منتج خارجي', 'price' => 5, 'is_external' => true, 'external_on' => false, 'preorder' => true], $this->ext);
        $this->assertSame(0, $this->stock($this->ext));
        $slug = DB::table('products')->where('id', $this->ext)->value('slug');
        $this->getJson('/api/products/'.rawurlencode($slug))->assertOk()->assertJsonPath('product.stock', 0);
        $this->order([[$this->ext, 1, 5]], 7)->assertStatus(409);
        $this->postJson(self::POS.'/sales', ['items' => [['variant_id' => $this->extV, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 5]]])->assertStatus(422);
        $this->postJson('/api/admin/orders', $this->adminOrder())->assertStatus(422);
        // تشغيله من تطبيق الإدارة (زيادة كمية) يعني متوفر، وتعديله من التطبيق بدون الحقل الجديد يبقيه خارجياً
        $this->patchJson("/api/admin/products/{$this->ext}/quick", ['price' => 5, 'stock_qty' => 3])->assertOk();
        $this->assertSame(External::STOCK, $this->stock($this->ext));
        $this->save(['name_ar' => 'منتج خارجي', 'price' => 6, 'stock_qty' => External::STOCK], $this->ext);
        $this->assertTrue(External::is($this->ext));
        $id = $this->postJson('/api/admin/orders', $this->adminOrder())->assertSuccessful()->json('order.id');
        $this->assertEquals(1, DB::table('order_items')->where('order_id', $id)->value('is_external'));
        $this->assertSame(External::STOCK, $this->stock($this->ext));
        $this->assertSame(0, DB::table('pos_stock_movements')->where('product_id', $this->ext)->count());
    }

    private function adminOrder(): array
    {
        return ['name' => 'سالم', 'phone' => '+96551234567', 'country' => 'KW', 'area' => 'الشامية', 'block' => '1', 'shipping_fee' => 0, 'payment_status' => 'paid', 'status' => 'new', 'notify' => false,
            'items' => [['product_id' => $this->ext, 'variant_id' => $this->extV, 'name' => 'منتج خارجي', 'price' => 5, 'qty' => 2]]];
    }

    public function test_switch_applies_to_every_size(): void
    {
        $this->postJson(self::POS."/products/{$this->ext}/grid", ['sizes' => ['S', 'M'], 'colors' => []])->assertOk()
            ->assertJsonPath('grid.total', 0)->assertJsonPath('grid.product.is_external', true);
        $all = fn () => DB::table('product_variants')->where('product_id', $this->ext)->pluck('stock_qty')->map(fn ($x) => (int) $x)->unique()->values()->all();
        $this->assertSame([External::STOCK], $all());
        $this->patchJson("/api/admin/products/{$this->ext}/quick", ['price' => 5, 'stock_qty' => 0])->assertOk();
        $this->assertSame([0], $all());
        $this->postJson(self::POS."/products/{$this->ext}/stock", ['mode' => 'set', 'qty' => 5, 'note' => 'x'])->assertOk();
        $this->assertSame([External::STOCK], $all());
        $this->assertSame(0, DB::table('pos_stock_movements')->where('product_id', $this->ext)->count());
    }

    public function test_deleted_external_product_stays_external_on_order_edit(): void
    {
        $this->order([[$this->own, 1, 10], [$this->ext, 1, 5]], 17)->assertCreated();
        $id = DB::table('orders')->value('id');
        $this->assertEquals(12, $this->getJson('/api/admin/overview')->json('sales'));
        $this->deleteJson("/api/admin/products/{$this->ext}")->assertOk();
        $items = $this->getJson("/api/admin/orders/$id")->assertOk()->json('order.edit_items');
        $body = ['items' => array_map(fn ($i) => array_intersect_key($i, ['product_id' => 1, 'variant_id' => 1, 'name' => 1, 'price' => 1, 'qty' => 1]), $items), 'shipping_fee' => 2] + $this->adminOrder();
        $this->postJson("/api/admin/orders/$id", $body)->assertOk();
        $this->assertEquals(17, DB::table('orders')->value('total'));
        $this->assertEquals(12, $this->getJson('/api/admin/overview')->json('sales'));
        // تغيير اسم السطر لا يغيّر حالته (يُعرف برقمه)
        $items = $this->getJson("/api/admin/orders/$id")->json('order.edit_items');
        $body['items'] = array_map(fn ($i) => array_intersect_key($i, ['id' => 1, 'product_id' => 1, 'variant_id' => 1, 'price' => 1, 'qty' => 1]) + ['name' => $i['variant_id'] ? $i['name'] : 'اسم آخر'], $items);
        $this->postJson("/api/admin/orders/$id", $body)->assertOk();
        $this->assertEquals(12, $this->getJson('/api/admin/overview')->json('sales'));
        $body['items'] = array_map(fn ($i) => array_diff_key($i, ['id' => 1]), $body['items']);
        // منتج يدوي جديد يبقى من مبيعات المتجر
        $body['items'][] = ['product_id' => null, 'variant_id' => null, 'name' => 'خدمة تغليف', 'price' => 1, 'qty' => 1];
        $this->postJson("/api/admin/orders/$id", $body)->assertOk();
        $this->assertEquals(13, $this->getJson('/api/admin/overview')->json('sales'));
    }

    /** إلغاء أو مرتجع والمنتج خارجي ثم رجوعه عادياً بكمية جديدة: حذف الفاتورة لا يزيد الكمية مرة ثانية */
    public function test_delete_after_conversion_does_not_touch_new_stock(): void
    {
        $void = $this->sell([[$this->ownV, 2]], 20);
        $ret = $this->sell([[$this->ownV, 2]], 20);
        $normal = $this->sell([[$this->ownV, 1]], 10);
        $dmg = $this->sell([[$this->ownV, 1]], 10);
        $this->postJson(self::POS."/sales/{$dmg['id']}/return", ['method' => 'cash', 'items' => [['item_id' => $dmg['items'][0]['id'], 'qty' => 1, 'damaged' => true]]])->assertOk();
        $buy = $this->postJson(self::POS.'/purchases', ['receive' => true, 'items' => [['product_id' => $this->own, 'qty' => 5, 'unit_cost' => 6]]])->assertSuccessful()->json('purchase.id');
        $draft = $this->postJson(self::POS.'/purchases', ['items' => [['product_id' => $this->own, 'qty' => 5, 'unit_cost' => 6]]])->assertSuccessful()->json('purchase.id');
        if (DB::table('pos_purchases')->where('id', $buy)->value('status') !== 'received') {
            $this->postJson(self::POS."/purchases/$buy/receive")->assertOk();
        }
        $this->assertSame(19, $this->stock($this->own));
        $this->save(['name_ar' => 'سماعة', 'price' => 10, 'is_external' => true, 'external_on' => true], $this->own);
        $this->postJson(self::POS."/purchases/$draft/receive")->assertStatus(422);
        $this->postJson(self::POS."/sales/{$void['id']}/void", ['reason' => 'خطأ بالفاتورة'])->assertOk();
        $this->postJson(self::POS."/sales/{$ret['id']}/return", ['method' => 'cash', 'items' => [['item_id' => $ret['items'][0]['id'], 'qty' => 1]]])->assertOk();
        $this->postJson(self::POS."/purchases/$buy/cancel")->assertOk();
        $this->save(['name_ar' => 'سماعة', 'price' => 10, 'is_external' => false, 'stock_qty' => 20], $this->own);
        $this->deleteJson(self::POS."/sales/{$void['id']}")->assertOk();
        $this->assertSame(20, $this->stock($this->own));
        $this->deleteJson(self::POS."/sales/{$ret['id']}")->assertOk();
        $this->assertSame(21, $this->stock($this->own));   // القطعة التي لم ترجع فقط
        $this->deleteJson(self::POS."/sales/{$normal['id']}")->assertOk();
        $this->deleteJson(self::POS."/sales/{$dmg['id']}")->assertOk();
        $this->assertSame(23, $this->stock($this->own));   // مثل السابق: الفاتورة كأنها لم تكن
        $this->postJson(self::POS."/purchases/$buy/purge")->assertOk();
        $this->assertSame(23, $this->stock($this->own));
    }

    public function test_external_only_with_delivery_is_nowhere_and_hidden_discount_is_listed(): void
    {
        $del = ['cod' => true, 'customer' => ['phone' => '51234567', 'name' => 'سالم'], 'delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3]];
        $s = $this->sell([[$this->extV, 1]], 7, $del);
        $this->assertEquals([7, 0, null], [$s['total'], $s['profit'], $s['delivery_cost']]);
        $this->order([[$this->ext, 1, 5]], 7)->assertCreated();
        // والدفع بالكي نت: عمولته لا تُخصم أيضاً
        $this->sell([[$this->extV, 1]], 5, ['payments' => [['method' => 'knet', 'amount' => 5]]]);
        $credit = $this->sell([[$this->extV, 1]], 0, ['payments' => [['method' => 'credit']], 'customer' => ['phone' => '51234567', 'name' => 'سالم']]);
        $this->assertReportsAgree(0, 0);
        $this->assertEquals([0, 0], [$this->profit()['net_profit'], $this->profit()['fees']]);
        $this->assertSame([], $this->getJson(self::POS.'/reports/control')->assertOk()->json('cashiers'));
        $l = $this->getJson(self::POS.'/sales')->json();
        $row = collect($l['sales'])->firstWhere('id', $s['id']);
        $this->assertEquals([7, 0, 0, 0], [$row['total'], $row['net'], $row['counted'], $row['profit']]);
        $this->assertEquals([0, 0, 0], [$l['summary']['total'], $l['summary']['profit'], $l['summary']['delivery_cost']]);
        // الآجل يبقى ديناً على العميل (5)
        $day = (new \App\Services\Systempos\Reports)->day(now('Asia/Kuwait')->toDateString());
        $this->assertEquals([0, 0], [$day['sales']['total'], $day['sales']['count']]);
        $this->assertGreaterThanOrEqual(5, $day['sales']['credit']);
        // مرتجعه وإلغاؤه لا يظهران
        $this->postJson(self::POS."/sales/{$s['id']}/return", ['method' => 'cash', 'items' => [['item_id' => $s['items'][0]['id'], 'qty' => 1]]])->assertOk();
        $this->assertReportsAgree(0, 0);
        $this->postJson(self::POS."/sales/{$credit['id']}/void", ['reason' => 'خطأ بالفاتورة'])->assertOk();
        $this->assertReportsAgree(0, 0);
        $this->assertSame([], $this->getJson(self::POS.'/reports/control')->json('voids'));
        // سماعة 10 بيعت بـ8 ومعها خارجي بأكثر من سعره: الخصم على بضاعة المتجر يظهر في تقرير الرقابة
        $this->postJson(self::POS.'/sales', ['discount_reason' => 'عميل', 'payments' => [['method' => 'cash', 'amount' => 16]],
            'items' => [['variant_id' => $this->ownV, 'qty' => 1, 'price' => 8], ['variant_id' => $this->extV, 'qty' => 1, 'price' => 8]]])->assertCreated();
        $d = $this->getJson(self::POS.'/reports/control')->json('discounts');
        $this->assertCount(1, $d);
        $this->assertEquals([8, 10, 2], [$d[0]['total'], $d[0]['list_total'], $d[0]['off']]);
    }

    public function test_not_in_purchases_and_works_before_migration(): void
    {
        $this->postJson(self::POS.'/purchases', ['items' => [['product_id' => $this->ext, 'qty' => 5, 'unit_cost' => 2]]])->assertStatus(422);
        // قبل «تحديث الآن»: كل شيء يعمل بدون الأعمدة الجديدة
        (require database_path('migrations/2027_01_20_000001_external_products.php'))->down();
        \App\Support\Has::flush();
        $this->assertFalse(External::enabled());
        $id = $this->save(['name_ar' => 'عادي', 'price' => 10, 'cost' => 6, 'stock_qty' => 3, 'is_external' => true]);
        $this->assertSame(3, $this->stock($id));
        $this->sell([[$this->vid($id), 1]], 10);
        $this->order([[$id, 1, 10]], 12)->assertCreated();
        $this->assertEquals(22, $this->profit()['revenue']);
        foreach (['overview', 'products', 'coupons', 'systempos/sales', 'systempos/reports/today', 'systempos/reports/control', 'systempos/reports/invoices', 'systempos/reports/breakdown', 'systempos/reports/capital', 'systempos/reports/capital-products', 'systempos/products?filter=low'] as $u) {
            $this->getJson('/api/admin/'.$u)->assertOk();
        }
        (require database_path('migrations/2027_01_20_000001_external_products.php'))->up();
        \App\Support\Has::flush();
        $this->assertTrue(External::enabled());
    }
}
