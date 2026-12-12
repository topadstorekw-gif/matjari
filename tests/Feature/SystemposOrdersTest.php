<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقطة البيع — فواتير المحل مع طلبات المتجر (أُزيل الحجز والتوصيل وعرض السعر) */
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

    public function test_pos_sales_listed_with_store_orders(): void
    {
        $v = $this->variant();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55512345', 'name' => 'سالم'],
            'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated();

        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $oid = DB::table('orders')->insertGetId([
            'order_number' => '123456', 'status' => 'processing', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'discount' => 0, 'shipping_fee' => 0, 'total' => 10, 'customer_name' => 'زبون المتجر', 'customer_email' => '', 'customer_phone' => '+96551234567',
            'shipping_country' => 'KW', 'shipping_address' => '{}', 'created_at' => now()->subDay(), 'updated_at' => now(),
        ]);
        DB::table('order_items')->insert(['order_id' => $oid, 'name_ar' => 'سماعة', 'sku' => 'S1', 'unit_price' => 5, 'qty' => 2, 'line_total' => 10]);

        $this->getJson('/api/admin/orders')->assertOk()->assertJsonPath('total', 1);
        $r = $this->getJson('/api/admin/orders?with_pos=1')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('counts.completed', 1)->assertJsonPath('counts.processing', 1)
            ->assertJsonPath('orders.1.id', $oid)->assertJsonPath('orders.1.first', 'سماعة');
        $this->assertSame('pos', $r->json('orders.0.kind'));
        $this->assertSame('completed', $r->json('orders.0.status'));
        $this->assertSame('ساعة', $r->json('orders.0.first'));
        $this->getJson('/api/admin/orders?with_pos=1&status=completed')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/admin/orders?with_pos=1&q=سالم')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('orders.0.customer', 'سالم');
        $this->getJson('/api/admin/orders?with_pos=1&channel=store')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/admin/orders?with_pos=1&channel=pos')->assertOk()->assertJsonPath('total', 1);
        // الأنواع المحذوفة تُرفض أو تُعامل كبيع عادي
        $this->getJson(self::API.'/pickups')->assertNotFound();
        $this->getJson(self::API.'/shifts')->assertNotFound();
        $this->getJson(self::API.'/couriers')->assertNotFound();
        $this->assertSame(0, DB::table('pos_sales')->where('kind', '!=', 'sale')->count());
    }
}
