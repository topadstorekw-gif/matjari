<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** IMEI / السيريال في فاتورة الشراء، والبحث عنه في المشتريات والمبيعات (يظهر الرقم المطابق في كل فاتورة) */
class SystemposImeiSearchTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    public function test_purchase_imei_saved_received_searched_and_linked_to_sale(): void
    {
        $p = $this->postJson('/api/admin/products', ['name_ar' => 'آيفون 16', 'price' => 300, 'stock_qty' => 0])->assertCreated()->json('product');
        $sup = $this->postJson(self::API.'/suppliers', ['name' => 'مورد الجوالات', 'phone' => '96566600000'])->json('supplier.id') ?? DB::table('pos_suppliers')->value('id');
        $vid = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');

        // أكثر من الكمية = خطأ
        $this->postJson(self::API.'/purchases', ['supplier_id' => $sup, 'items' => [['product_id' => $p['id'], 'qty' => 1, 'unit_cost' => 200, 'serials' => ['111', '222']]]])
            ->assertStatus(422)->assertJsonFragment(['items.0.serials' => ['عدد أرقام IMEI / السيريال أكبر من الكمية.']]);

        // حفظ واستلام مباشر: الأرقام تدخل المخزون مرتبطة بالفاتورة
        $po = $this->postJson(self::API.'/purchases', ['supplier_id' => $sup, 'supplier_ref' => 'INV-77', 'receive' => true,
            'items' => [['product_id' => $p['id'], 'qty' => 2, 'unit_cost' => 200, 'serials' => [' 356000111 ', '356000222', '356000111', '']]]])
            ->assertCreated()->assertJsonPath('purchase.status', 'received')->json('purchase');
        $this->assertSame(['356000111', '356000222'], $po['items'][0]['serials']);
        $this->assertSame(2, DB::table('pos_serials')->where('purchase_id', $po['id'])->where('status', 'in_stock')->count());

        // نفس الرقم في فاتورة ثانية وهو في المخزون = مرفوض
        $this->postJson(self::API.'/purchases', ['receive' => true, 'items' => [['product_id' => $p['id'], 'qty' => 1, 'unit_cost' => 200, 'serials' => ['356000222']]]])
            ->assertStatus(422);
        // فاتورة ثانية بدون IMEI (للتأكد أن البحث يفرّق)
        $this->postJson(self::API.'/purchases', ['items' => [['product_id' => $p['id'], 'qty' => 1, 'unit_cost' => 210]]])->assertCreated();

        // البحث في المشتريات: IMEI، رقم فاتورة المورد، اسم المورد، اسم المنتج
        $r = $this->getJson(self::API.'/purchases?q=000222')->assertOk();
        $this->assertSame([$po['id']], array_column($r->json('purchases'), 'id'));
        $this->assertSame([['serial' => '356000222', 'name' => 'آيفون 16']], $r->json('purchases.0.hits'));
        $this->assertCount(1, $this->getJson(self::API.'/purchases?q=INV-77')->json('purchases'));
        $this->assertSame([$po['id']], array_column($this->getJson(self::API.'/purchases?q=مورد الجوالات')->json('purchases'), 'id'));
        $this->assertCount(2, $this->getJson(self::API.'/purchases?q=آيفون')->json('purchases'));
        $this->assertSame('آيفون 16', $this->getJson(self::API.'/purchases?q=آيفون')->json('purchases.0.hits.0.name'));
        $this->assertSame([], $this->getJson(self::API.'/purchases?q=999999')->json('purchases'));

        // البيع بالـ IMEI ← يظهر في الفاتورة وفي البحث في المبيعات، وفاتورة الشراء تقول «مباع ← رقم فاتورة البيع»
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1, 'serials' => ['356000111']]], 'payments' => [['method' => 'cash', 'amount' => 300]]])
            ->assertCreated()->json('sale');
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 300]]])->assertCreated();

        $s = $this->getJson(self::API.'/sales?q=356000111')->assertOk();
        $this->assertSame([$sale['id']], array_column($s->json('sales'), 'id'));
        $this->assertSame([['serial' => '356000111', 'name' => 'آيفون 16']], $s->json('sales.0.hits'));
        $this->assertSame([], $this->getJson(self::API.'/sales?q=356000222')->json('sales'));   // لم يُبع بعد

        $full = $this->getJson(self::API.'/purchases/'.$po['id'])->assertOk()->json('purchase.items.0.serial_sales');
        $this->assertSame(['356000111' => ['id' => $sale['id'], 'number' => $sale['number']]], $full);
    }

    public function test_used_device_imei_found_in_sales_search(): void
    {
        $d = $this->postJson(self::API.'/used', ['name' => 'آيفون 13 مستعمل', 'cost' => 100, 'price' => 150, 'qty' => 1, 'ram' => '4', 'serials' => '359999000111'])
            ->assertSuccessful()->json('device');
        $vid = (int) DB::table('product_variants')->where('product_id', $d['id'])->value('id');
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1, 'serials' => ['359999000111']]], 'payments' => [['method' => 'cash', 'amount' => 150]]])
            ->assertCreated()->json('sale');

        $s = $this->getJson(self::API.'/sales?q=359999000111')->assertOk();
        $this->assertSame([$sale['id']], array_column($s->json('sales'), 'id'));
        $this->assertSame('359999000111', $s->json('sales.0.hits.0.serial'));
    }

    public function test_used_device_search_after_sale_and_warranty_on_invoice(): void
    {
        $d = $this->postJson(self::API.'/used', ['name' => 'سامسونج مستعمل', 'cost' => 50, 'price' => 80, 'qty' => 1, 'serials' => '351111222333', 'warranty_months' => 3])
            ->assertSuccessful()->json('device');
        $this->assertSame(3, $d['warranty_months']);
        $vid = (int) DB::table('product_variants')->where('product_id', $d['id'])->value('id');
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1, 'serials' => ['351111222333']]], 'payments' => [['method' => 'cash', 'amount' => 80]]])
            ->assertCreated()->json('sale');
        $this->assertSame(['351111222333'], $sale['items'][0]['serials']);
        $this->assertSame(3, $sale['items'][0]['warranty_months']);
        $this->assertNotNull($sale['items'][0]['warranty_start']);
        $this->assertNotNull($sale['items'][0]['warranty_until']);

        // المباع يظهر في البحث حتى مع تبويب «المتوفر» ومعه فاتورة البيع
        $u = $this->getJson(self::API.'/used?status=in&q=222333')->assertOk();
        $this->assertSame([$d['id']], array_column($u->json('devices'), 'id'));
        $this->assertSame(['351111222333'], $u->json('devices.0.match'));
        $this->assertSame($sale['number'], $u->json('devices.0.sold_in.351111222333.number'));
        $this->assertSame([], $this->getJson(self::API.'/used?status=in')->assertOk()->json('devices'));

        // الإيصال 80mm و A4 فيهما IMEI والضمان وبدايته ونهايته
        $key = DB::table('pos_sales')->where('id', $sale['id'])->value('receipt_key');
        foreach (['', '?paper=a4'] as $paper) {
            $this->get('/r/'.$key.$paper)->assertOk()->assertSee('351111222333')->assertSee($sale['items'][0]['warranty_until'])->assertSee($sale['items'][0]['warranty_start']);
        }

        // الضمان مفعّل بدون مدة ← خطأ
        $this->postJson(self::API.'/used', ['name' => 'جهاز', 'cost' => 1, 'price' => 2, 'qty' => 1, 'warranty' => true, 'warranty_months' => ''])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['warranty_months']]]);
        // الضمان مطفي ← IMEI يظهر في الفاتورة بدون الضمان
        $o = $this->postJson(self::API.'/used', ['name' => 'جهاز بدون ضمان', 'cost' => 10, 'price' => 20, 'qty' => 1, 'serials' => '352222333444', 'warranty' => false, 'warranty_months' => 6])
            ->assertSuccessful()->json('device');
        $this->assertNull($o['warranty_months']);
        $vid = (int) DB::table('product_variants')->where('product_id', $o['id'])->value('id');
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1, 'serials' => ['352222333444']]], 'payments' => [['method' => 'cash', 'amount' => 20]]])
            ->assertCreated()->json('sale');
        $this->assertNull($sale['items'][0]['warranty_until']);
        $key = DB::table('pos_sales')->where('id', $sale['id'])->value('receipt_key');
        foreach (['', '?paper=a4'] as $paper) {
            $this->get('/r/'.$key.$paper)->assertOk()->assertSee('352222333444')->assertDontSee('الكفالة');
        }
    }
}
