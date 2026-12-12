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

    public function test_repair_flow_with_whatsapp_payments_and_profit(): void
    {
        $r = $this->postJson(self::API.'/repairs', ['customer' => ['phone' => '55598765', 'name' => 'فهد'], 'device' => 'iPhone 13', 'problem' => 'الشاشة مكسورة',
            'estimate' => 35, 'deposit' => ['method' => 'cash', 'amount' => 10]])->assertCreated();
        $id = $r->json('repair.id');
        $r->assertJsonPath('repair.number', 'RP-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT))->assertJsonPath('repair.paid', 10)->assertJsonPath('repair.left', 25);
        $this->assertStringContainsString('wa.me/96555598765', $r->json('wa_link'));
        $this->getJson(self::API.'/repairs?q=فهد')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('counts.received', 1);

        $this->putJson(self::API."/repairs/{$id}", ['parts_cost' => 12, 'technician' => 'علي'])->assertOk()->assertJsonPath('repair.parts_cost', 12);
        $x = $this->postJson(self::API."/repairs/{$id}/status", ['status' => 'ready', 'price' => 40])->assertOk()->assertJsonPath('repair.status', 'ready');
        $this->assertStringContainsString(rawurlencode('30.000'), $x->json('wa_link'));
        $this->postJson(self::API."/repairs/{$id}/status", ['status' => 'delivered', 'payment' => ['method' => 'knet', 'amount' => 30]])->assertOk()
            ->assertJsonPath('repair.left', 0)->assertJsonPath('repair.status', 'delivered');
        $this->postJson(self::API."/repairs/{$id}/status", ['status' => 'ready'])->assertStatus(422);
        $this->assertEquals(40, (float) DB::table('pos_ledger')->where('type', 'repair')->sum('amount'));
        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $p->assertJsonPath('repairs.count', 1);
        $this->assertEquals(28, $p->json('repairs.profit'));
        $this->assertEquals(40, $p->json('revenue'));
        $this->assertCount(5, $this->getJson(self::API."/repairs/{$id}")->json('repair.logs'));
    }
}
