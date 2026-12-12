<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقطة البيع — المرحلة 4: الحجز والعربون والاستلام والتوصيل مع مندوب وعرض السعر والأسعار بالجملة */
class SystemposOrdersTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    private function variant(): int
    {
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'ساعة', 'price' => 10, 'cost' => 4, 'stock_qty' => 5])->assertCreated()->json('product');

        return (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
    }

    public function test_pickup_later_with_partial_payment_then_deliver(): void
    {
        $v = $this->variant();
        $s = $this->postJson(self::API.'/sales', ['kind' => 'later', 'items' => [['variant_id' => $v, 'qty' => 2]], 'customer' => ['phone' => '55512345', 'name' => 'سالم'],
            'payments' => [['method' => 'knet', 'amount' => 5]]])->assertCreated()->json('sale');
        $this->assertSame('open', $s['status']);
        $this->assertEquals(15, $s['left']);
        $this->assertEquals(3, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->assertEquals(2, DB::table('product_variants')->where('id', $v)->value('reserved_qty'));
        $this->getJson(self::API.'/pickups')->assertOk()->assertJsonPath('counts.waiting', 1);
        $this->postJson(self::API.'/sales/'.$s['id'].'/ready', ['notify' => false])->assertOk()->assertJsonPath('sale.pickup_status', 'ready');
        $this->postJson(self::API.'/sales/'.$s['id'].'/deposit', ['payments' => [['method' => 'cash', 'amount' => 5]]])->assertOk()->assertJsonPath('sale.left', 10);
        $this->postJson(self::API.'/sales/'.$s['id'].'/deliver', ['payments' => [['method' => 'cash', 'amount' => 10]]])->assertOk()
            ->assertJsonPath('sale.status', 'completed')->assertJsonPath('sale.pickup_status', 'delivered');
        $this->assertEquals(0, DB::table('product_variants')->where('id', $v)->value('reserved_qty'));
        $this->assertEquals(3, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
    }

    public function test_delivery_with_courier_fee_and_void_returns_stock(): void
    {
        $v = $this->variant();
        $c = $this->postJson(self::API.'/couriers', ['name' => 'أحمد', 'phone' => '66612345', 'fee' => 2])->assertOk()->json('id');
        $this->postJson(self::API.'/sales', ['kind' => 'delivery', 'items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55512345'], 'courier_id' => $c])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['delivery.address']]]);
        $s = $this->postJson(self::API.'/sales', ['kind' => 'delivery', 'items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55512345'],
            'courier_id' => $c, 'delivery' => ['address' => 'السالمية ق1']])->assertCreated()->json('sale');
        $this->assertEquals(12, $s['total']);
        $this->assertSame('أحمد', $s['courier']['name']);
        $this->getJson(self::API.'/couriers')->assertOk()->assertJsonPath('couriers.0.open', 1)->assertJsonPath('couriers.0.to_collect', 12);
        $this->postJson(self::API.'/sales/'.$s['id'].'/void', ['reason' => 'ألغى العميل'])->assertOk();
        $this->assertEquals(5, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->assertEquals(0, DB::table('product_variants')->where('id', $v)->value('reserved_qty'));
    }

    public function test_quote_converts_to_sale_and_special_order_custom_line(): void
    {
        $v = $this->variant();
        $q = $this->postJson(self::API.'/sales', ['kind' => 'quote', 'items' => [['variant_id' => $v, 'qty' => 1], ['name' => 'تركيب', 'price' => 3, 'qty' => 1]]])
            ->assertCreated()->json('sale');
        $this->assertStringStartsWith('QT-', $q['number']);
        $this->assertEquals(5, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10]], 'quote_id' => $q['id']])
            ->assertCreated()->json('sale');
        $this->assertSame($q['number'], $sale['converted_from']['number']);
        $this->getJson(self::API.'/quotes')->assertOk()->assertJsonPath('quotes.0.converted.id', $sale['id']);

        $sp = $this->postJson(self::API.'/sales', ['kind' => 'special', 'items' => [['name' => 'ساعة نادرة', 'price' => 50, 'qty' => 1]], 'customer' => ['phone' => '55500000'],
            'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated()->json('sale');
        $this->assertEquals(30, $sp['left']);
    }

    public function test_bulk_price_change_and_undo(): void
    {
        $v = $this->variant();
        $this->postJson(self::API.'/prices/preview', ['field' => 'price', 'mode' => 'pct', 'value' => 10, 'scope' => ['all' => true]])->assertOk();
        $this->postJson(self::API.'/prices/apply', ['field' => 'price', 'mode' => 'pct', 'value' => 10, 'scope' => ['all' => true], 'title' => 'زيادة'])->assertOk();
        $this->assertEquals(11, DB::table('product_variants')->where('id', $v)->value('price'));
        $b = $this->getJson(self::API.'/prices/batches')->assertOk()->json('batches.0.id');
        $this->postJson(self::API.'/prices/batches/'.$b.'/undo')->assertOk();
        $this->assertEquals(10, DB::table('product_variants')->where('id', $v)->value('price'));
    }
}
