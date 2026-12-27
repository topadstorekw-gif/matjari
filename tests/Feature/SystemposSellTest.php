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
        // فاتورة A4 (HTML و PDF) + إرسال واتساب برقم دولي وحجم الورقة
        $this->get('/r/'.$key.'?paper=a4')->assertOk()->assertSee('فاتورة إلى')->assertSee('INV-000001');
        $this->get('/r/'.$key.'/pdf?paper=a4')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $sid = DB::table('pos_sales')->value('id');
        $this->get(self::API.'/sales/'.$sid.'/pdf?paper=a4')->assertOk();
        $w = $this->postJson(self::API.'/sales/'.$sid.'/whatsapp', ['phone' => '966512345678', 'paper' => 'a4'])->assertOk();
        $this->assertStringContainsString('wa.me/966512345678', (string) $w->json('wa_link'));
        $this->assertStringContainsString('paper%3Da4', (string) $w->json('wa_link'));
        // تقرير اليوم + التصدير
        $this->getJson(self::API.'/reports/today')->assertOk();
        $this->get(self::API.'/reports/profit?format=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->getJson(self::API.'/reports/day')->assertNotFound();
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

    /** رصيد كشف الحساب = دين العميل، حتى بعد مرتجع استلم فلوسه */
    public function test_statement_balance_matches_due_after_returns(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $sell = fn (int $qty, array $pays) => $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => $qty]],
            'customer' => ['phone' => '55123456', 'name' => 'أحمد'], 'payments' => $pays])->assertCreated()->json('sale');
        $ret = fn (array $s, int $q) => $this->postJson(self::API."/sales/{$s['id']}/return", ['method' => 'cash', 'items' => [['item_id' => $s['items'][0]['id'], 'qty' => $q]]])->assertOk();
        $check = function (float $due) use (&$cid) {
            $d = $this->getJson(self::API."/customers/{$cid}/statement")->assertOk()->json();
            $this->assertEquals([$due, $due], [$d['balance'], end($d['rows'])['balance']]);
            $this->assertEquals($due, $this->getJson(self::API."/customers/{$cid}")->json('customer.due'));

            return $d['rows'];
        };
        // دفع كاش ثم رجّع الكل واستلم فلوسه: الرصيد صفر
        $a = $sell(2, [['method' => 'cash', 'amount' => 20]]);
        $cid = $a['customer']['id'];
        $ret($a, 2);
        $rows = $check(0);
        $this->assertEquals([20, 0], [end($rows)['debit'], end($rows)['credit']]);
        $this->assertStringContainsString('إرجاع مبلغ', end($rows)['label']);
        // آجل 20 من 30: مرتجع قطعة ينزل من الدين بدون فلوس، ثم مرتجع قطعتين: 10 من الدين و10 كاش
        $b = $sell(3, [['method' => 'cash', 'amount' => 10], ['method' => 'credit']]);
        $check(20);
        $ret($b, 1);
        $check(10);
        $c = $sell(1, [['method' => 'credit']]);
        $check(20);
        $ret($b, 2);
        $check(10);
        $this->postJson(self::API."/customers/{$cid}/pay", ['method' => 'knet', 'amount' => 10])->assertOk();
        $check(0);
        $ret($c, 1);
        $check(0);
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

    public function test_pin_cashier_role(): void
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
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10]]], $h)->assertCreated()
            ->assertJsonPath('sale.cashier', 'سارة');
        // الكاشير لا يلغي
        $sid = DB::table('pos_sales')->value('id');
        $this->postJson(self::API."/sales/{$sid}/void", ['reason' => 'تجربة'], $h)->assertStatus(403);
        $this->getJson(self::API.'/shifts/current', $h)->assertNotFound();
    }

    public function test_pin_cashier_and_supervisor_cannot_delete(): void
    {
        $this->actingAs($this->admin(), 'admin');   // الجهاز داخل بحساب المالك
        $v = $this->variant();
        $this->postJson(self::API.'/cashiers', ['name' => 'سارة', 'pin' => '1234', 'role' => 'cashier'])->assertOk();
        $this->postJson(self::API.'/cashiers', ['name' => 'خالد', 'pin' => '567800', 'role' => 'supervisor'])->assertOk();
        $this->postJson(self::API.'/cashiers', ['name' => 'مدير', 'pin' => '432100', 'role' => 'manager'])->assertOk();
        $sale = fn () => $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated()->json('sale.id');
        $cust = $this->postJson(self::API.'/customers', ['name' => 'عميل', 'phone' => '+96550000001'])->assertSuccessful()->json('customer.id');
        foreach (['1234', '567800'] as $pin) {
            $h = ['X-POS-User' => $this->postJson(self::API.'/pin/login', ['pin' => $pin])->assertOk()->json('token')];
            $sid = $sale();
            $this->deleteJson(self::API."/sales/{$sid}", [], $h)->assertForbidden()->assertJsonPath('error.code', 'pin_no_delete');
            $this->postJson(self::API.'/sales/bulk-delete', ['all' => true], $h)->assertForbidden();
            $this->deleteJson(self::API."/customers/{$cust}", [], $h)->assertForbidden();
            $this->postJson(self::API.'/customers/bulk-delete', ['ids' => [$cust]], $h)->assertForbidden();
            $this->postJson(self::API.'/purchases/1/purge', [], $h)->assertForbidden();
            $this->assertTrue(DB::table('pos_sales')->where('id', $sid)->exists());
        }
        $this->assertTrue(DB::table('pos_customers')->where('id', $cust)->exists());
        // حذف الفاتورة المعلّقة يبقى متاحاً للكاشير
        $h = ['X-POS-User' => $this->postJson(self::API.'/pin/login', ['pin' => '1234'])->assertOk()->json('token')];
        $held = $this->postJson(self::API.'/sales/hold', ['items' => [['variant_id' => $v, 'qty' => 1]]], $h)->assertSuccessful()->json('id');
        $this->deleteJson(self::API."/sales/held/{$held}", [], $h)->assertSuccessful();
        // المدير برمزه والمالك بدون رمز يحذفان
        $hm = ['X-POS-User' => $this->postJson(self::API.'/pin/login', ['pin' => '432100'])->assertOk()->json('token')];
        $this->deleteJson(self::API.'/sales/'.$sale(), [], $hm)->assertOk();
        $this->deleteJson(self::API.'/sales/'.$sale())->assertOk();
        $this->deleteJson(self::API."/customers/{$cust}")->assertOk();
    }

    public function test_forgot_cashier_pin_owner_can_turn_off_required(): void
    {
        $owner = $this->admin();
        $manager = $this->admin('manager');
        $this->actingAs($owner, 'admin');
        // «PIN إلزامي» بدون أي كاشير = لا قفل
        $this->putJson(self::API.'/settings', ['pin' => ['required' => true]])->assertOk();
        $this->getJson(self::API.'/pin/status')->assertJsonPath('required', false)->assertJsonPath('has_cashiers', false);
        $this->getJson(self::API.'/sell/boot')->assertOk();

        $this->postJson(self::API.'/cashiers', ['name' => 'سارة', 'pin' => '1234', 'role' => 'cashier'])->assertOk();
        $this->getJson(self::API.'/pin/status')->assertJsonPath('required', true);
        $this->getJson(self::API.'/sell/boot')->assertStatus(423);

        // المدير لا يقدر، والمالك بكلمة مرور اللوحة يوقف الرمز الإلزامي
        $this->actingAs($manager, 'admin');
        $this->postJson(self::API.'/pin/reset', ['password' => 'x12345678'])->assertForbidden();
        $this->actingAs($owner, 'admin');
        $this->postJson(self::API.'/pin/reset', ['password' => 'wrong'])->assertStatus(422);
        $this->getJson(self::API.'/sell/boot')->assertStatus(423);
        $this->postJson(self::API.'/pin/reset', ['password' => 'x12345678'])->assertOk();
        $this->getJson(self::API.'/pin/status')->assertJsonPath('required', false);
        $this->getJson(self::API.'/sell/boot')->assertOk();
        // ثم يغيّر رمز الكاشير
        $cid = DB::table('pos_users')->value('id');
        $this->postJson(self::API.'/cashiers', ['id' => $cid, 'name' => 'سارة', 'pin' => '5678', 'role' => 'cashier'])->assertOk();
        $this->postJson(self::API.'/pin/login', ['pin' => '5678'])->assertOk();
    }

    public function test_expenses_and_net_profit(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $accs = collect($this->getJson(self::API.'/accounts')->json('accounts'));
        $cash = $accs->firstWhere('kind', 'cash')['id'];
        $bank = $accs->firstWhere('kind', 'bank')['id'];
        $this->postJson(self::API.'/money', ['type' => 'owner_deposit', 'amount' => 1000, 'account_id' => $bank])->assertNotFound();
        $cat = DB::table('pos_expense_categories')->value('id');
        $this->postJson(self::API.'/expenses', ['title' => 'إيجار', 'amount' => 300, 'category_id' => $cat, 'account_id' => $bank])->assertCreated();
        $due = $this->postJson(self::API.'/expenses', ['title' => 'كهرباء', 'amount' => 40, 'status' => 'due', 'due_date' => now()->subDay()->toDateString(), 'repeat' => 'monthly'])
            ->assertCreated()->json('id');
        $this->getJson(self::API.'/expenses')->assertOk()->assertJsonPath('due.overdue', 40);
        $this->postJson(self::API."/expenses/{$due}/pay", ['account_id' => $cash])->assertOk()->assertJsonStructure(['next_id']);
        $this->assertSame(1, DB::table('pos_expenses')->where('status', 'due')->count());   // المستحق القادم
        $b = collect($this->getJson(self::API.'/accounts')->json('accounts'))->keyBy('id');
        $this->assertEquals(-300, $b[$bank]['balance']);
        $this->assertEquals(-40, $b[$cash]['balance']);
        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $this->assertEquals(-340, $p->json('net_profit'));
        $cap = $this->getJson(self::API.'/reports/capital')->assertOk();
        $cap->assertJsonPath('liabilities.expenses_due', 40);
        $this->getJson(self::API.'/reports/cashflow')->assertNotFound();
        $this->getJson(self::API.'/expense-categories')->assertOk();
    }

    public function test_online_order_cost_in_profit_without_shipping(): void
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
        // رسوم الشحن (2) لا تدخل في الربح ولا تُخصم منه تكلفة توصيل
        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $p->assertJsonPath('online.count', 1);
        $this->assertEquals(12, $p->json('gross_profit'));
        $this->assertEquals(12, $p->json('net_profit'));
        $this->assertArrayNotHasKey('delivery_cost', $p->json());
        $this->postJson(self::API."/orders/{$o}/delivery-cost", ['delivery_cost' => 3])->assertNotFound();
        $this->getJson(self::API.'/reports/invoices')->assertOk()->assertJsonPath('invoices.0.profit', 12);
        $this->getJson(self::API.'/reports/breakdown?by=category')->assertOk()->assertJsonPath('rows.0.profit', 12);
        $this->getJson(self::API.'/reports/invoices')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_quick_edit_price_cost_qty_and_same_price_in_shop(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $pid = (int) DB::table('product_variants')->where('id', $v)->value('product_id');
        // القائمة فيها التكلفة للمالك
        $this->getJson('/api/admin/products')->assertOk()->assertJsonPath('sees_cost', true)->assertJsonPath('products.0.cost', 4);
        // التحرير السريع: السعر 12 بخصم 11، التكلفة 5، الكمية 7
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 12, 'sale_price' => 11, 'cost' => 5, 'stock_qty' => 7])->assertOk()
            ->assertJsonPath('product.price', 12)->assertJsonPath('product.sale_price', 11)->assertJsonPath('product.cost', 5)->assertJsonPath('product.stock_qty', 7);
        $this->assertSame('dashboard', DB::table('pos_stock_movements')->where('variant_id', $v)->orderByDesc('id')->value('type'));
        $this->assertTrue(DB::table('pos_price_log')->where('variant_id', $v)->where('field', 'cost')->where('new_value', 5)->exists());
        // سعر المحل = سعر المتجر
        $this->getJson(self::API.'/sell/lookup?code=2001234567890')->assertOk()->assertJsonPath('product.price', 11);
        // تحقق
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 10, 'sale_price' => 12, 'stock_qty' => 1])->assertStatus(422);
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 10, 'stock_qty' => -1])->assertStatus(422);
        // بدون خصم يُمسح سعر الخصم
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 10, 'sale_price' => '', 'cost' => 5, 'stock_qty' => 3])->assertOk()->assertJsonPath('product.sale_price', null);
        // SKU من التحرير السريع: يتغير، والفارغ يبقيه، والمكرر/الرموز الغريبة مرفوضة
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 10, 'stock_qty' => 3, 'sku' => 'QE-SKU_1'])->assertOk()->assertJsonPath('product.sku', 'QE-SKU_1');
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 10, 'stock_qty' => 3, 'sku' => ''])->assertOk()->assertJsonPath('product.sku', 'QE-SKU_1');
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 10, 'stock_qty' => 3, 'sku' => 'سكو 1'])->assertStatus(422);
        $other = DB::table('product_variants')->insertGetId(['product_id' => $pid, 'sku' => 'TAKEN-1', 'price' => 1, 'stock_qty' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 10, 'stock_qty' => 3, 'sku' => 'TAKEN-1'])->assertStatus(422);
        DB::table('product_variants')->where('id', $other)->delete();
        // الموظف لا يعدّل المنتجات
        $this->actingAs($this->admin('staff'), 'admin');
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 1, 'stock_qty' => 3])->assertForbidden();
        $this->assertEquals(10, (float) DB::table('product_variants')->where('id', $v)->value('price'));
    }

    public function test_sales_list_summary_items_and_methods(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'knet', 'amount' => 20]]])->assertCreated();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55123456', 'name' => 'أحمد'],
            'payments' => [['method' => 'cash', 'amount' => 4], ['method' => 'credit']]])->assertCreated();
        $r = $this->getJson(self::API.'/sales?from='.now('Asia/Kuwait')->toDateString().'&to='.now('Asia/Kuwait')->toDateString())->assertOk()
            ->assertJsonPath('summary.count', 2)->assertJsonPath('summary.total', 30)->assertJsonPath('summary.due', 6)->assertJsonPath('summary.average', 15)
            ->assertJsonPath('sales.0.items.0', 'سماعة بلوتوث')->assertJsonPath('sales.0.count', 1)->assertJsonPath('sales.1.methods', ['knet']);
        $this->assertContains('cash', $r->json('sales.0.methods'));
        $this->getJson(self::API.'/sales?from=2020-01-01&to=2020-01-02')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('summary.count', 0);
    }

    public function test_cod_sale_is_due_then_collected_and_pay_filters(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        // الدفع عند الاستلام يحتاج عميل
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'cod']]])->assertStatus(422);
        // يعمل حتى لو الآجل متوقف في الإعدادات
        \App\Services\Systempos\PosConfig::set(['sell' => ['credit' => false]]);
        $id = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'customer' => ['phone' => '55123456', 'name' => 'سارة'],
            'payments' => [['method' => 'cod']]])->assertCreated()->json('sale.id');
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated();
        $this->assertSame(0.0, (float) DB::table('pos_sales')->where('id', $id)->value('paid'));
        $this->getJson(self::API.'/sales/'.$id)->assertJsonPath('sale.due', 20);
        $this->getJson(self::API.'/sales?pay=due')->assertJsonPath('total', 1)->assertJsonPath('sales.0.cod', true)->assertJsonPath('summary.due', 20);
        $this->getJson(self::API.'/sales?pay=paid')->assertJsonPath('total', 1)->assertJsonPath('sales.0.cod', false);
        $this->getJson(self::API.'/sales?pay=cod')->assertJsonPath('total', 1);
        // التحصيل عند الاستلام ← مدفوعة
        $this->postJson(self::API.'/sales/'.$id.'/pay', ['amount' => 20, 'method' => 'cash'])->assertOk();
        $this->getJson(self::API.'/sales?pay=due')->assertJsonPath('total', 0);
        $this->getJson(self::API.'/sales?pay=paid')->assertJsonPath('total', 2);
        $this->getJson(self::API.'/sales?pay=cod')->assertJsonPath('total', 1);
    }

    public function test_profit_per_invoice_and_summary(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'knet', 'amount' => 10]]])->assertCreated();
        $this->getJson(self::API.'/sales')->assertOk()->assertJsonPath('sales.0.profit', 6)->assertJsonPath('sales.1.profit', 12)
            ->assertJsonPath('summary.profit', 18)->assertJsonPath('summary.cost', 12);
        // الموظف لا يرى التكلفة والربح
        $this->actingAs($this->admin('staff'), 'admin');
        $r = $this->getJson(self::API.'/sales')->assertOk();
        $this->assertArrayNotHasKey('profit', $r->json('sales.0'));
        $this->assertArrayNotHasKey('profit', $r->json('summary'));
    }

    public function test_hard_delete_sale_from_roots_owner_only(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $id = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 3]], 'customer' => ['phone' => '55123456'],
            'payments' => [['method' => 'cash', 'amount' => 10], ['method' => 'credit']]])->assertCreated()->json('sale.id');
        $item = DB::table('pos_sale_items')->where('sale_id', $id)->value('id');
        $this->postJson(self::API.'/sales/'.$id.'/return', ['items' => [['item_id' => $item, 'qty' => 1]], 'method' => 'cash'])->assertOk();
        $this->assertSame(8, (int) DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->assertGreaterThan(0, DB::table('pos_ledger')->where('ref_type', 'sale')->where('ref_id', $id)->count());
        // المدير والموظف لا يحذفان
        $this->actingAs($this->admin('manager'), 'admin');
        $this->deleteJson(self::API.'/sales/'.$id)->assertForbidden();
        $this->actingAs(Admin::where('role', 'owner')->first(), 'admin');
        $this->deleteJson(self::API.'/sales/'.$id)->assertOk();
        $this->assertSame(10, (int) DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->assertSame(0, DB::table('pos_sales')->where('id', $id)->count());
        $this->assertSame(0, DB::table('pos_sale_items')->where('sale_id', $id)->count());
        $this->assertSame(0, DB::table('pos_sale_payments')->where('sale_id', $id)->count());
        $this->assertSame(0, DB::table('pos_ledger')->where('ref_type', 'sale')->where('ref_id', $id)->count());
        $this->assertSame(0, DB::table('pos_stock_movements')->where('ref_type', 'sale')->where('ref_id', $id)->count());
        $this->getJson(self::API.'/sales')->assertJsonPath('total', 0);
        $this->getJson(self::API.'/sales/'.$id)->assertNotFound();
        // فاتورة ملغاة: المخزون رجع بالإلغاء ولا يتغير بالحذف
        $id2 = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated()->json('sale.id');
        $this->postJson(self::API.'/sales/'.$id2.'/void', ['reason' => 'خطأ في الإدخال'])->assertOk();
        $this->deleteJson(self::API.'/sales/'.$id2)->assertOk();
        $this->assertSame(10, (int) DB::table('product_variants')->where('id', $v)->value('stock_qty'));
    }

    public function test_bulk_delete_sales_and_customers_owner_only(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $ids = [];
        foreach ([['55111111', 1], ['55222222', 2], ['55333333', 3]] as [$ph, $q]) {
            $ids[] = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => $q]], 'customer' => ['phone' => $ph, 'name' => 'ع'.$q],
                'payments' => [['method' => 'cash', 'amount' => 10 * $q]]])->assertCreated()->json('sale.id');
        }
        $this->assertSame(4, (int) DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        // المدير لا يحذف جماعياً
        $this->actingAs($this->admin('manager'), 'admin');
        $this->postJson(self::API.'/sales/bulk-delete', ['ids' => $ids])->assertForbidden();
        $this->postJson(self::API.'/customers/bulk-delete', ['all' => true])->assertForbidden();
        $this->actingAs(Admin::where('role', 'owner')->first(), 'admin');
        // محدد
        $this->postJson(self::API.'/sales/bulk-delete', ['ids' => [$ids[0]]])->assertOk()->assertJsonPath('deleted', 1);
        $this->assertSame(5, (int) DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        // الكل حسب الفلتر (البحث برقم العميل يحذف فاتورته فقط)
        $this->postJson(self::API.'/sales/bulk-delete', ['all' => true, 'q' => '55222222'])->assertOk()->assertJsonPath('deleted', 1);
        $this->assertSame([$ids[2]], DB::table('pos_sales')->pluck('id')->all());
        $this->postJson(self::API.'/sales/bulk-delete', ['all' => true])->assertOk()->assertJsonPath('deleted', 1);
        $this->assertSame(10, (int) DB::table('product_variants')->where('id', $v)->value('stock_qty'));
        $this->postJson(self::API.'/sales/bulk-delete', ['ids' => []])->assertStatus(422);
        // العملاء: الفواتير تبقى بالاسم والرقم وتنفك عن العميل
        $sid = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55111111'],
            'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated()->json('sale.id');
        $r = $this->getJson(self::API.'/customers')->assertOk();
        $this->assertSame(3, $r->json('all_count'));
        $c1 = DB::table('pos_customers')->where('phone', '96555111111')->value('id');
        $this->postJson(self::API.'/customers/bulk-delete', ['ids' => [$c1]])->assertOk()->assertJsonPath('deleted', 1);
        $s = DB::table('pos_sales')->find($sid);
        $this->assertNull($s->customer_id);
        $this->assertSame('96555111111', $s->customer_phone);
        $this->postJson(self::API.'/customers/bulk-delete', ['all' => true, 'q' => '55222222'])->assertOk()->assertJsonPath('deleted', 1);
        $c3 = DB::table('pos_customers')->value('id');
        $this->deleteJson(self::API.'/customers/'.$c3)->assertOk();
        $this->assertSame(0, DB::table('pos_customers')->count());
    }

    public function test_thanks_message_after_collecting(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $id = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'customer' => ['phone' => '55123456', 'name' => 'سالم'],
            'payments' => [['method' => 'credit']], 'unpaid' => true])->assertCreated()->json('sale.id');
        $this->postJson(self::API.'/sales/'.$id.'/pay', ['method' => 'cash', 'amount' => 20])->assertOk()->assertJsonPath('sale.due', 0);
        // واتساب غير مربوط ← رابط جاهز فيه نص الشكر ورابط الفاتورة (مع الفاتورة) أو بدونه
        $r = $this->postJson(self::API.'/sales/'.$id.'/thanks', ['amount' => 20, 'pdf' => true, 'paper' => 'a4'])->assertOk()->assertJsonPath('sent', false);
        $txt = urldecode((string) $r->json('wa_link'));
        $this->assertStringContainsString('wa.me/96555123456', $txt);
        $this->assertStringContainsString('20.000', $txt);
        $this->assertStringContainsString('مدفوعة بالكامل', $txt);
        $this->assertStringContainsString('paper=a4', $txt);
        $txt2 = urldecode((string) $this->postJson(self::API.'/sales/'.$id.'/thanks', ['amount' => 20, 'pdf' => false])->assertOk()->json('wa_link'));
        $this->assertStringNotContainsString('/r/', $txt2);
        // تحصيل آجل العميل ← sale_ids + المتبقي، ورسالة الشكر للعميل
        $id2 = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 3]], 'customer' => ['phone' => '55123456'],
            'payments' => [['method' => 'credit']], 'unpaid' => true])->assertCreated()->json('sale.id');
        $cid = DB::table('pos_customers')->where('phone', '96555123456')->value('id');
        $p = $this->postJson(self::API.'/customers/'.$cid.'/pay', ['method' => 'knet', 'amount' => 10])->assertOk()->assertJsonPath('sale_ids', [$id2]);
        $this->assertEquals(20, $p->json('due_left'));
        $t = urldecode((string) $this->postJson(self::API.'/customers/'.$cid.'/thanks', ['amount' => 10, 'sale_ids' => [$id2], 'pdf' => true])->assertOk()->json('wa_link'));
        $this->assertStringContainsString('المتبقي عليك: 20.000', $t);
    }

    public function test_sell_screen_all_products_and_brand_filter(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $b = DB::table('brands')->insertGetId(['slug' => 'acme', 'name' => 'Acme', 'name_ar' => 'أكمي', 'is_active' => true]);
        DB::table('brands')->insert(['slug' => 'empty', 'name' => 'Empty', 'is_active' => true]);
        $v1 = $this->variant(['barcode' => '2001234567891']);
        $this->variant(['name_ar' => 'شاحن', 'barcode' => '2001234567892']);
        DB::table('products')->where('id', DB::table('product_variants')->where('id', $v1)->value('product_id'))->update(['brand_id' => $b]);
        $this->getJson(self::API.'/sell/boot')->assertOk()->assertJsonCount(1, 'brands')->assertJsonPath('brands.0.name', 'أكمي');
        $this->getJson(self::API.'/sell/products')->assertOk()->assertJsonPath('total', 2);
        $this->getJson(self::API.'/sell/products?brand='.$b)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('products.0.variant_id', $v1);
    }

    public function test_product_sales_report_and_unpaid_without_customer(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $pid = (int) DB::table('product_variants')->where('id', $v)->value('product_id');
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'unpaid' => true, 'payments' => [['method' => 'credit']]])->assertCreated();
        $d = $this->getJson(self::API.'/reports/product-sales?product_id='.$pid)->assertOk()->json();
        $this->assertSame(2, $d['totals']['count']);
        $this->assertSame(3, $d['totals']['qty']);
        $this->assertEquals(30, $d['totals']['revenue']);
        $this->assertEquals(18, $d['totals']['profit']);   // التكلفة 4 للقطعة
        $this->assertSame('pos', $d['sales'][0]['src']);
        $this->getJson(self::API.'/reports/product-sales')->assertStatus(422);
        // الأكثر ربحاً فيه صورة المنتج (أو null) والمعرّف
        $this->getJson(self::API.'/reports/breakdown?by=product')->assertOk()->assertJsonPath('rows.0.id', $pid)->assertJsonStructure(['rows' => [['image']]]);
        // المستحق بدون عميل يظهر في قائمة العملاء (فلتر المستحقات)
        $this->getJson(self::API.'/customers?due=1')->assertOk()->assertJsonPath('no_customer_due', 10);
    }

    public function test_customer_delivery_address_on_invoice(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        $c = $this->postJson(self::API.'/customers', ['phone' => '55667788', 'name' => 'أحمد', 'address' => 'السالمية، قطعة 5، شارع 10، منزل 3'])->assertOk()
            ->assertJsonPath('customer.address', 'السالمية، قطعة 5، شارع 10، منزل 3')->json('customer');
        $this->getJson(self::API.'/customers?q=5566')->assertOk()->assertJsonPath('customers.0.address', 'السالمية، قطعة 5، شارع 10، منزل 3');
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55667788'],
            'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated()->json('sale');
        $this->assertSame('السالمية، قطعة 5، شارع 10، منزل 3', $sale['customer']['address']);
        $this->get(parse_url($sale['receipt_url'], PHP_URL_PATH))->assertOk()->assertSee('عنوان التوصيل')->assertSee('السالمية، قطعة 5');
        // تغيير العنوان من البيع يحدّث العميل، والفاتورة القديمة تبقى بعنوانها
        $s2 = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55667788', 'address' => 'حولي'],
            'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated()->json('sale');
        $this->assertSame('حولي', $s2['customer']['address']);
        $this->assertSame('حولي', DB::table('pos_customers')->where('id', $c['id'])->value('address'));
        $this->getJson(self::API.'/sales/'.$sale['id'])->assertOk()->assertJsonPath('sale.customer.address', 'السالمية، قطعة 5، شارع 10، منزل 3');
    }

    public function test_unpaid_in_shop_and_paid_on_delivery(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $v = $this->variant();
        \App\Services\Systempos\PosConfig::set(['sell' => ['credit' => false]]);
        // «في المحل + غير مدفوع» = مستحق على العميل حتى لو الآجل مخفي
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'credit']]])->assertStatus(422);
        $a = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55123456'], 'unpaid' => true,
            'payments' => [['method' => 'credit']]])->assertCreated()->json('sale');
        $this->assertSame(10, (int) $a['due']);
        // «عند الاستلام + مدفوع» = مدفوعة وتظهر في فلتر عند الاستلام
        $b = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'cod' => true,
            'payments' => [['method' => 'knet', 'amount' => 10]]])->assertCreated()->json('sale');
        $this->assertSame(0, (int) $b['due']);
        $this->getJson(self::API.'/sales?pay=cod')->assertJsonPath('total', 1)->assertJsonPath('sales.0.id', $b['id'])->assertJsonPath('sales.0.cod', true);
        $this->getJson(self::API.'/sales?pay=due')->assertJsonPath('total', 1)->assertJsonPath('sales.0.id', $a['id']);
        $this->getJson(self::API.'/sales?pay=paid')->assertJsonPath('total', 1);
        // غير مدفوع بدون عميل: يُقبل (بدون نافذة العميل)
        foreach ([['unpaid' => true, 'payments' => [['method' => 'credit']]], ['unpaid' => true, 'cod' => true, 'payments' => [['method' => 'cod']]]] as $body) {
            $x = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]]] + $body)->assertCreated()->json('sale');
            $this->assertSame(10, (int) $x['due']);
        }
    }
}
