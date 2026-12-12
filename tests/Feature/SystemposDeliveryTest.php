<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقطة البيع — المرحلة 7: التوصيل (المندوب، في الطريق، إثبات التسليم، تسوية الكاش، المنطقة والموعد) والصيانة */
class SystemposDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        $this->actingAs(Admin::create(['name' => 'المالك', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    private function variant(): int
    {
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'ماوس', 'price' => 10, 'cost' => 4, 'stock_qty' => 10])->assertCreated()->json('product');

        return (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
    }

    public function test_courier_out_proof_cash_and_settlement(): void
    {
        $v = $this->variant();
        $c = $this->postJson(self::API.'/couriers', ['name' => 'سالم', 'phone' => '66612345', 'fee' => 1])->assertOk()->json('id');
        $mk = fn ($area, $date) => $this->postJson(self::API.'/sales', ['kind' => 'delivery', 'items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55512345', 'name' => 'منى'],
            'courier_id' => $c, 'due_date' => $date, 'delivery' => ['address' => 'ق1 ش2', 'area' => $area, 'slot' => 'مساءً 4–8']])->assertCreated()->json('sale');
        $today = now('Asia/Kuwait')->toDateString();
        $a = $mk('مشرف', $today);
        $b = $mk('السالمية', $today);
        $mk('حولي', now('Asia/Kuwait')->addDays(3)->toDateString());

        // لوحة التوصيل: اليوم فقط، مرتبة بالمنطقة
        $d = $this->getJson(self::API.'/deliveries?date='.$today)->assertOk();
        $this->assertSame(['السالمية', 'مشرف'], array_column($d->json('orders'), 'area'));
        $this->assertCount(3, $this->getJson(self::API.'/deliveries')->json('orders'));

        // خرج مع المندوب
        $r = $this->postJson(self::API."/sales/{$a['id']}/out", ['notify' => true])->assertOk();
        $this->assertStringContainsString('wa.me/96555512345', $r->json('wa_link'));
        $this->assertStringContainsString('wa.me/96566612345', $r->json('courier_link'));
        $this->assertSame('out', collect($this->getJson(self::API."/couriers/{$c}")->json('orders'))->firstWhere('id', $a['id'])['status']);

        // إثبات التسليم + الكاش مع المندوب
        $this->post(self::API."/sales/{$a['id']}/proof", ['name' => 'منى', 'signature' => UploadedFile::fake()->image('s.png', 300, 100)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('proof.name', 'منى');
        $cash0 = (float) DB::table('pos_ledger')->sum('amount');
        $this->postJson(self::API."/sales/{$a['id']}/deliver", ['payments' => [['method' => 'cash', 'amount' => 11]], 'courier_cash' => true])->assertOk()
            ->assertJsonPath('sale.status', 'completed')->assertJsonPath('sale.proof.name', 'منى')->assertJsonPath('sale.payments.0.method', 'courier');
        $this->assertEquals($cash0, (float) DB::table('pos_ledger')->sum('amount'), 'الكاش لا يدخل الدرج قبل التسوية');
        $this->postJson(self::API."/sales/{$b['id']}/deliver", ['payments' => [['method' => 'cash', 'amount' => 11]], 'courier_cash' => true])->assertOk();
        $this->getJson(self::API."/couriers/{$c}")->assertJsonPath('cash.total', 22)->assertJsonPath('cash.count', 2);
        $this->getJson(self::API.'/couriers')->assertJsonPath('couriers.0.cash', 22);

        // التسوية بعجز 2 د.ك
        $this->postJson(self::API."/couriers/{$c}/settle", ['amount' => 20])->assertOk()->assertJsonPath('diff', -2);
        $this->assertEquals($cash0 + 20, (float) DB::table('pos_ledger')->sum('amount'));
        $this->assertTrue(DB::table('pos_activity')->where('action', 'alert.courier_short')->exists());
        $this->getJson(self::API."/couriers/{$c}")->assertJsonPath('cash.total', 0)->assertJsonPath('settlements.0.diff', -2);
        $this->postJson(self::API."/couriers/{$c}/settle", ['amount' => 0])->assertStatus(422);
    }

    public function test_shop_customers_are_separate_from_store_accounts(): void
    {
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $acc = DB::table('customers')->insertGetId(['full_name' => 'حساب المتجر', 'email' => 'shop@x.com', 'phone_country' => 'KW', 'phone' => '55598765',
            'password' => bcrypt('x'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('orders')->insert(['status' => 'new', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD', 'exchange_rate' => 1,
            'subtotal' => 5, 'discount' => 0, 'shipping_fee' => 0, 'total' => 5, 'customer_id' => $acc, 'customer_name' => 'x', 'customer_email' => 'shop@x.com',
            'customer_phone' => '+96555598765', 'shipping_country' => 'KW', 'shipping_address' => '{}', 'created_at' => now(), 'updated_at' => now()]);

        // الرقم موجود في المتجر فقط: نقطة البيع لا تعرض أي شيء منه
        $this->getJson(self::API.'/customers/lookup?phone=55598765')->assertOk()->assertExactJson(['customer' => null]);

        $this->postJson(self::API.'/customers', ['phone' => '55598765', 'name' => 'فهد'])->assertOk();
        $c = DB::table('pos_customers')->where('phone', '96555598765')->first();
        $this->assertNull($c->customer_id);
        $this->assertNull($c->email);
        $prof = $this->getJson(self::API.'/customers/lookup?phone=55598765')->assertOk()->json('customer');
        $this->assertSame('فهد', $prof['name']);
        $this->assertArrayNotHasKey('account', $prof);
        $this->assertArrayNotHasKey('online', $prof);
        $this->assertEquals(0, $prof['total_spent']);
        $this->assertArrayNotHasKey('linked', $this->getJson(self::API.'/customers')->json('customers.0'));

        // حساب المتجر لم يتغير
        $this->assertSame(1, DB::table('customers')->count());
        $this->assertSame('حساب المتجر', DB::table('customers')->where('id', $acc)->value('full_name'));
        $this->getJson(self::API.'/repairs')->assertNotFound();
    }
}
