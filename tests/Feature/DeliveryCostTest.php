<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * أجرة التوصيل على المتجر (المندوب / شركة الشحن): العميل يدفع 40 + توصيل 2 = 42، المندوب يأخذ 3 →
 * المبيعات 42، وصافي التوصيل −1 ينخصم من الأرباح. الأجرة تُحفظ على الطلب وقت إنشائه.
 */
class DeliveryCostTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        foreach ([['KW', 'الكويت', '965', 8], ['SA', 'السعودية', '966', 9]] as [$c, $n, $d, $l]) {
            DB::table('countries')->insertOrIgnore(['code' => $c, 'name_ar' => $n, 'name_en' => $c, 'dial_code' => $d, 'phone_length' => $l, 'phone_pattern' => '^\\d+$', 'currency_code' => 'KWD']);
        }
        DB::table('coupons')->delete();
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A '.$role, 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    /** منتج بسعر 20 وتكلفة 15 */
    private function product(): array
    {
        $id = DB::table('products')->insertGetId(['slug' => 'p1', 'name_ar' => 'سماعة', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        $v = DB::table('product_variants')->insertGetId(['product_id' => $id, 'sku' => 'S1', 'price' => 20, 'cost' => 15, 'stock_qty' => 50, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $v];
    }

    private function order(int $pid, array $over = []): string
    {
        $body = $over + [
            'token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => [['id' => "db-{$pid}", 'qty' => 2, 'price' => 20]],
            'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => 42,
            'name' => 'سالم علي', 'phone' => '+96551234567', 'email' => 'buyer@x.com', 'governorate' => 'العاصمة', 'area' => 'الشامية',
            'block' => '1', 'street' => '2', 'house' => '3',
        ];

        return $this->postJson('/api/orders', $body)->assertCreated()->json('order.number');
    }

    public function test_store_order_keeps_courier_cost_and_profit_deducts_it(): void
    {
        [$pid] = $this->product();
        // الإعداد الافتراضي: أجرة المندوب 3 — العميل يدفع 40 + 2
        $n1 = $this->order($pid);
        $o1 = DB::table('orders')->where('order_number', $n1)->first();
        $this->assertEquals(42, $o1->total);
        $this->assertEquals(3, $o1->delivery_cost);

        $this->actingAs($this->admin(), 'admin');
        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $this->assertEquals(42, $p->json('revenue'));             // المبيعات = ما دفعه العميل
        $this->assertEquals(10, $p->json('gross_profit'));        // ربح المنتجات 40 − 30
        $this->assertEquals(-1, $p->json('delivery.net'));        // 2 − 3
        $this->assertEquals(9, $p->json('net_profit'));
        $this->getJson(self::API.'/reports/invoices')->assertOk()->assertJsonPath('invoices.0.profit', 9);
        $this->getJson(self::API.'/reports/breakdown?by=category')->assertOk()->assertJsonPath('rows.0.profit', 9);   // ربح المنتج بعد حصته من التوصيل
        $this->getJson(self::API.'/reports/breakdown?by=product')->assertOk()->assertJsonPath('rows.0.profit', 9)->assertJsonPath('rows.0.revenue', 42);
        $this->getJson(self::API.'/reports/product-sales?product_id='.$pid)->assertOk()->assertJsonPath('totals.profit', 9)->assertJsonPath('sales.0.cost', 33);

        // تغيير الإعداد يؤثر على الطلبات الجديدة فقط
        $sh = app(Settings::class)->get('shipping');
        $sh['kw']['courier_cost'] = 2.5;
        $sh['countries']['SA'] = ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1, 'eta' => '', 'free_over' => null, 'min_order' => null, 'carrier_cost' => 3.75];
        $all = $this->getJson('/api/admin/settings')->assertOk()->json();
        $this->putJson('/api/admin/settings', ['shipping' => $sh, 'store' => $all['store'] ?? $all['settings']['store'], 'customer_accounts' => $all['customer_accounts'] ?? $all['settings']['customer_accounts']])->assertOk();
        $this->assertEquals(2.5, app(Settings::class)->get('shipping')['kw']['courier_cost']);
        $this->assertEquals(3.75, app(Settings::class)->get('shipping')['countries']['SA']['carrier_cost']);
        $this->assertEquals(3, DB::table('orders')->where('id', $o1->id)->value('delivery_cost'));

        // أجرة شركة الشحن للسعودية
        $this->assertEquals(3.75, \App\Services\DeliveryCost::forOrder('SA'));
        $this->assertEquals(0, \App\Services\DeliveryCost::forOrder('KW', true));   // استلام من المحل
        $this->assertNull(\App\Services\DeliveryCost::forOrder('AE'));            // غير مضبوطة

        // صفحة الطلب: المالك يرى الأجرة ويعدّلها لهذا الطلب فقط؛ الموظف لا يرى
        $this->getJson('/api/admin/orders/'.$o1->id)->assertOk()->assertJsonPath('order.delivery_cost.value', 3)
            ->assertJsonPath('order.delivery_cost.default', 2.5);
        $this->putJson('/api/admin/orders/'.$o1->id.'/delivery-cost', ['delivery_cost' => 1.5])->assertOk()->assertJsonPath('delivery_cost.net', 0.5);
        $this->assertEquals(10.5, $this->getJson(self::API.'/reports/profit')->json('net_profit'));
        $this->putJson('/api/admin/orders/'.$o1->id.'/delivery-cost', ['delivery_cost' => -1])->assertStatus(422);
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/orders/'.$o1->id)->assertOk()->assertJsonPath('order.delivery_cost', null);
        $this->putJson('/api/admin/orders/'.$o1->id.'/delivery-cost', ['delivery_cost' => 0])->assertForbidden();

        // العميل لا يرى الأجرة أبداً
        $this->assertStringNotContainsString('courier_cost', json_encode($this->getJson('/api/settings/public')->json()));
    }

    public function test_pos_cash_on_delivery_with_fee_and_courier(): void
    {
        [, $v] = $this->product();
        $this->actingAs($this->admin(), 'admin');
        $this->getJson(self::API.'/sell/boot')->assertOk()->assertJsonPath('settings.delivery.fee', 2)->assertJsonPath('settings.delivery.cost', 3);

        $body = ['items' => [['variant_id' => $v, 'qty' => 2]], 'customer' => ['phone' => '96551234567', 'name' => 'سالم'], 'cod' => true];
        // عند الاستلام + مدفوع: يدفع 42 (40 + توصيل 2)، المندوب يأخذ 3
        $s = $this->postJson(self::API.'/sales', $body + ['delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3], 'payments' => [['method' => 'cash', 'amount' => 42]]])
            ->assertCreated()->json('sale');
        $this->assertEquals(42, $s['total']);
        $this->assertEquals(2, $s['delivery_fee']);
        $this->assertEquals(3, $s['delivery_cost']);
        $this->assertEquals(9, $s['profit']);   // 42 − 30 − 3
        // غير مدفوع: المستحق يشمل التوصيل، والأجرة الفارغة من الإعدادات
        $u = $this->postJson(self::API.'/sales', $body + ['delivery' => ['enabled' => true, 'fee' => 2], 'unpaid' => true, 'payments' => [['method' => 'cod']]])
            ->assertCreated()->json('sale');
        $this->assertEquals(42, $u['due']);
        $this->assertEquals(3, $u['delivery_cost']);
        // بدون «عند الاستلام» لا يُضاف توصيل حتى لو أُرسل
        $c = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'delivery' => ['enabled' => true, 'fee' => 2, 'cost' => 3],
            'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated()->json('sale');
        $this->assertEquals(20, $c['total']);
        $this->assertNull($c['delivery_cost']);
        $this->postJson(self::API.'/sales', $body + ['delivery' => ['enabled' => true, 'fee' => -2], 'payments' => [['method' => 'cash', 'amount' => 40]]])->assertStatus(422);

        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $this->assertEquals(42 + 42 + 20, $p->json('revenue'));
        $this->assertEquals(10 + 10 + 5, $p->json('gross_profit'));
        $this->assertEquals(-2, $p->json('delivery.net'));
        $this->assertEquals(23, $p->json('net_profit'));
        $this->assertEquals(2, $p->json('delivery.count'));
        $list = $this->getJson(self::API.'/sales')->assertOk();
        $this->assertEquals(23, $list->json('summary.profit'));
        $this->getJson(self::API.'/reports/breakdown?by=category')->assertOk()->assertJsonPath('rows.0.profit', 23);   // = الربح الإجمالي بعد التوصيل

        // رئيسية لوحة التحكم: مبيعات المتجر + نقطة البيع
        $ov = $this->getJson('/api/admin/overview?days=7')->assertOk();
        $this->assertEquals(104, $ov->json('sales'));
        $this->assertEquals(104, $ov->json('split.pos'));
        $this->assertSame(3, $ov->json('orders'));
        $this->assertSame('pos', $ov->json('latest.0.src'));

        // الإيصال يُظهر التوصيل للعميل ولا يُظهر أجرة المندوب
        $key = DB::table('pos_sales')->where('id', $s['id'])->value('receipt_key');
        $html = $this->get('/r/'.$key)->assertOk()->assertSee('توصيل')->assertSee('42.000')->getContent();
        $this->assertStringNotContainsString('المندوب', $html);
        $this->get('/r/'.$key.'?paper=a4')->assertOk()->assertSee('التوصيل');
    }
}
