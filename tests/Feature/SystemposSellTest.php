<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقطة البيع — المرحلة 2 (الفلوس والأرباح) والمرحلة 3 (شاشة البيع) */
class SystemposSellTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A '.$role, 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    /** منتج بسعر 10 وتكلفة 4 وكمية 10 */
    private function variant(array $over = []): int
    {
        $p = $this->postJson(self::API.'/products', $over + ['name_ar' => 'سماعة بلوتوث', 'price' => 10, 'cost' => 4, 'stock_qty' => 10, 'barcode' => '2001234567890'])->assertCreated()->json('product');

        return (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
    }

    public function test_cash_sale_updates_stock_ledger_profit_and_receipt(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $this->getJson(self::API.'/sell/lookup?code=2001234567890')->assertOk()->assertJsonPath('product.variant_id', $v)->assertJsonPath('product.price', 10);
        // بحث ذكي بدون همزة
        $this->getJson(self::API.'/sell/products?q=سماعه')->assertOk()->assertJsonPath('total', 1);

        $r = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 25]], 'client_ref' => 'abc-1'])
            ->assertCreated();
        $sale = $r->json('sale');
        $this->assertSame('INV-000001', $sale['number']);
        $this->assertEquals(20, $sale['total']);
        $this->assertEquals(5, $sale['change']);
        $this->assertEquals(8, $sale['cost']);
        $this->assertEquals(10 - 2, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->assertSame('pos_sale', DB::table('pos_stock_movements')->orderByDesc('id')->value('type'));
        // نفس الطلب مرة أخرى (انقطاع إنترنت) لا يتكرر
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20]], 'client_ref' => 'abc-1'])
            ->assertCreated()->assertJsonPath('sale.number', 'INV-000001');
        $this->assertSame(1, DB::table('pos_sales')->count());

        // الدرج +20
        $cash = collect($this->getJson(self::API.'/accounts')->assertOk()->json('accounts'))->firstWhere('kind', 'cash');
        $this->assertEquals(20, $cash['balance']);
        // الأرباح
        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $p->assertJsonPath('pos.count', 1);
        $this->assertEquals(20, $p->json('revenue'));
        $this->assertEquals(12, $p->json('gross_profit'));
        // الإيصال العام
        $key = DB::table('pos_sales')->value('receipt_key');
        $this->get('/r/'.$key)->assertOk()->assertSee('INV-000001')->assertSee('20.000');
        $this->get('/r/'.$key.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // تقرير اليوم + التصدير
        $this->getJson(self::API.'/reports/today')->assertOk();
        $this->get(self::API.'/reports/profit?format=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get(self::API.'/reports/day?format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_discount_needs_reason_below_cost_blocked_and_rounding(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'discount' => 1, 'payments' => [['method' => 'cash', 'amount' => 9]]])
            ->assertStatus(422)->assertJsonPath('error.fields.discount_reason.0', 'اكتب سبب الخصم.');
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1, 'price' => 3]], 'discount_reason' => 'x', 'payments' => [['method' => 'cash', 'amount' => 3]]])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['below_cost']]]);
        // المدير يتجاوز
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1, 'price' => 3]], 'discount_reason' => 'تالف', 'override' => true, 'payments' => [['method' => 'knet', 'amount' => 3]]])
            ->assertCreated();
        $this->assertTrue((bool) DB::table('pos_activity')->where('action', 'alert.below_cost')->exists());
        // التقريب لأقرب 0.050
        $this->putJson(self::API.'/settings', ['rounding' => ['step' => '0.050', 'mode' => 'nearest']])->assertOk();
        $s = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1, 'price' => 9.987]], 'discount_reason' => 'عرض', 'payments' => [['method' => 'cash', 'amount' => 10]]])
            ->assertCreated()->json('sale');
        $this->assertEquals(10.0, $s['total']);
        $this->assertEquals(0.013, $s['rounding']);
    }

    public function test_credit_sale_statement_debt_payment_and_void(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 3]], 'payments' => [['method' => 'credit', 'amount' => 0]]])
            ->assertStatus(422);
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 3]], 'customer' => ['phone' => '55123456', 'name' => 'أحمد'],
            'payments' => [['method' => 'cash', 'amount' => 10], ['method' => 'credit']]])->assertCreated()->json('sale');
        $this->assertEquals(20, $sale['due']);
        $cid = $sale['customer']['id'];
        $this->getJson(self::API.'/customers/lookup?phone=55123456')->assertOk()->assertJsonPath('customer.due', 20)->assertJsonPath('customer.name', 'أحمد');
        $this->getJson(self::API."/customers/{$cid}/statement")->assertOk()->assertJsonPath('balance', 20);
        $this->postJson(self::API."/customers/{$cid}/pay", ['method' => 'knet', 'amount' => 15])->assertOk();
        $this->getJson(self::API."/sales/{$sale['id']}")->assertJsonPath('sale.due', 5);
        $this->getJson(self::API.'/reports/capital')->assertOk()->assertJsonPath('assets.receivables', 5);

        // الإلغاء يرجع البضاعة والمبالغ ولا يحذف الفاتورة
        $this->postJson(self::API."/sales/{$sale['id']}/void", ['reason' => 'خطأ في الفاتورة'])->assertOk()->assertJsonPath('sale.status', 'void');
        $this->assertEquals(10, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->assertEquals(0, (float) DB::table('pos_ledger')->sum('amount'));
        $this->assertSame(1, DB::table('pos_sales')->where('status', 'void')->count());
        $this->getJson(self::API.'/reports/profit')->assertJsonPath('pos.count', 0);
    }

    public function test_hold_resume_and_stock_check(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant(['stock_qty' => 1]);
        $h = $this->postJson(self::API.'/sales/hold', ['items' => [['variant_id' => $v, 'qty' => 1]], 'label' => 'زبون 1'])->assertCreated()->json('id');
        $this->getJson(self::API.'/sales/held')->assertOk()->assertJsonPath('held.0.label', 'زبون 1');
        $this->assertEquals(1, DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20]]])->assertStatus(422);
        $this->postJson(self::API.'/sales', ['held_id' => $h, 'items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'card', 'amount' => 10]]])
            ->assertCreated()->assertJsonPath('sale.id', $h);
        $this->assertSame(0, DB::table('pos_sales')->where('status', 'held')->count());
    }

    public function test_pin_cashier_role_and_shift_close(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $this->postJson(self::API.'/cashiers', ['name' => 'سارة', 'pin' => '1234', 'role' => 'cashier'])->assertOk();
        $this->postJson(self::API.'/cashiers', ['name' => 'خالد', 'pin' => '1234', 'role' => 'cashier'])->assertStatus(422);
        $this->putJson(self::API.'/settings', ['pin' => ['required' => true]])->assertOk();
        $this->getJson(self::API.'/sell/boot')->assertStatus(423)->assertJsonPath('error.code', 'pin_required');
        $this->postJson(self::API.'/pin/login', ['pin' => '9999'])->assertStatus(422);
        $tok = $this->postJson(self::API.'/pin/login', ['pin' => '1234'])->assertOk()->json('token');
        $h = ['X-POS-User' => $tok];
        $this->getJson(self::API.'/sell/boot', $h)->assertOk()->assertJsonPath('sees_cost', false);
        $this->getJson(self::API.'/reports/profit', $h)->assertStatus(403);
        $this->postJson(self::API.'/shifts/open', ['opening_cash' => 50], $h)->assertCreated();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10]]], $h)->assertCreated()
            ->assertJsonPath('sale.cashier', 'سارة');
        // الكاشير لا يلغي
        $sid = DB::table('pos_sales')->value('id');
        $this->postJson(self::API."/sales/{$sid}/void", ['reason' => 'تجربة'], $h)->assertStatus(403);
        $this->postJson(self::API.'/shifts/drawer', ['type' => 'cash_out', 'amount' => 5, 'note' => 'شراء ماء'], $h)->assertOk();
        $cur = $this->getJson(self::API.'/shifts/current', $h)->assertOk()->json('shift');
        $this->assertEquals(55, $cur['expected']);   // 50 + 10 − 5
        $this->postJson(self::API."/shifts/{$cur['id']}/close", ['counted_cash' => 54], $h)->assertOk()->assertJsonPath('difference', -1);
        $this->assertTrue((bool) DB::table('pos_activity')->where('action', 'alert.drawer')->exists());
    }

    public function test_expenses_accounts_owner_money_and_net_profit(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $accs = collect($this->getJson(self::API.'/accounts')->json('accounts'));
        $cash = $accs->firstWhere('kind', 'cash')['id'];
        $bank = $accs->firstWhere('kind', 'bank')['id'];
        $this->postJson(self::API.'/money', ['type' => 'owner_deposit', 'amount' => 1000, 'account_id' => $bank])->assertCreated();
        $this->postJson(self::API.'/money', ['type' => 'transfer', 'amount' => 100, 'account_id' => $bank, 'to_account_id' => $cash])->assertCreated();
        $cat = DB::table('pos_expense_categories')->value('id');
        $this->postJson(self::API.'/expenses', ['title' => 'إيجار', 'amount' => 300, 'category_id' => $cat, 'account_id' => $bank])->assertCreated();
        $due = $this->postJson(self::API.'/expenses', ['title' => 'كهرباء', 'amount' => 40, 'status' => 'due', 'due_date' => now()->subDay()->toDateString(), 'repeat' => 'monthly'])
            ->assertCreated()->json('id');
        $this->getJson(self::API.'/expenses')->assertOk()->assertJsonPath('due.overdue', 40);
        $this->postJson(self::API."/expenses/{$due}/pay", ['account_id' => $cash])->assertOk()->assertJsonStructure(['next_id']);
        $this->assertSame(1, DB::table('pos_expenses')->where('status', 'due')->count());   // المستحق القادم
        $b = collect($this->getJson(self::API.'/accounts')->json('accounts'))->keyBy('id');
        $this->assertEquals(600, $b[$bank]['balance']);
        $this->assertEquals(60, $b[$cash]['balance']);
        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $this->assertEquals(-340, $p->json('net_profit'));
        $cap = $this->getJson(self::API.'/reports/capital')->assertOk();
        $cap->assertJsonPath('equity.owner_deposits', 1000);
        $this->getJson(self::API.'/reports/cashflow')->assertOk()->assertJsonPath('net', 660);
        $this->getJson(self::API.'/expense-categories')->assertOk();
    }

    public function test_online_order_cost_and_delivery_in_profit(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $pid = DB::table('product_variants')->where('id', $v)->value('product_id');
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $o = DB::table('orders')->insertGetId(['status' => 'new', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD', 'exchange_rate' => 1,
            'subtotal' => 20, 'discount' => 0, 'shipping_fee' => 2, 'total' => 22, 'customer_name' => 'x', 'customer_email' => 'x@x.com', 'customer_phone' => '+96555555555',
            'shipping_country' => 'KW', 'shipping_address' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_items')->insert(['order_id' => $o, 'product_id' => $pid, 'variant_id' => $v, 'name_ar' => 'x', 'sku' => 'x', 'unit_price' => 10, 'qty' => 2, 'line_total' => 20]);
        Inventory::snapshotOrderCost($o);
        $this->assertEquals(4, DB::table('order_items')->value('unit_cost'));
        $this->putJson(self::API.'/settings', ['delivery_cost' => 1.5])->assertOk();
        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $p->assertJsonPath('online.count', 1);
        $this->assertEquals(12, $p->json('gross_profit'));
        $this->assertEquals(12 + 2 - 1.5, $p->json('net_profit'));
        $this->postJson(self::API."/orders/{$o}/delivery-cost", ['delivery_cost' => 3])->assertOk();
        $this->assertEquals(11, $this->getJson(self::API.'/reports/profit')->json('net_profit'));
        $this->getJson(self::API.'/reports/breakdown?by=category')->assertOk()->assertJsonPath('rows.0.profit', 12);
        $this->getJson(self::API.'/reports/invoices')->assertOk()->assertJsonPath('total', 1);
    }
}
