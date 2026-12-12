<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقطة البيع — المرحلة 5: أوامر الشراء والشحنات القادمة، الأرقام التسلسلية والضمان، الانتهاء، اقتراح الطلب، الشبكة، الجرد المفاجئ */
class SystemposStockTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    private function product(array $over = []): array
    {
        return $this->postJson('/api/admin/products', $over + ['name_ar' => 'جوال', 'price' => 100, 'stock_qty' => 0])->assertCreated()->json('product');
    }

    public function test_purchase_order_receive_with_serials_expiry_and_waiting(): void
    {
        $p = $this->product(['track_serial' => true, 'warranty_months' => 12]);
        $sup = $this->postJson(self::API.'/suppliers', ['name' => 'مورد', 'phone' => '96566600000'])->json('supplier.id') ?? DB::table('pos_suppliers')->value('id');
        $po = $this->postJson(self::API.'/purchases', ['supplier_id' => $sup, 'items' => [['product_id' => $p['id'], 'qty' => 2, 'unit_cost' => 60]]])->assertCreated()->json('purchase');
        $po = $this->postJson(self::API.'/purchases/'.$po['id'].'/order', ['expected_at' => now()->addDays(3)->toDateString()])->assertOk()
            ->assertJsonPath('purchase.status', 'ordered')->json('purchase');
        $this->assertNotNull($po['share_url']);
        $this->getJson(self::API.'/incoming')->assertNotFound();
        $this->getJson('/api/admin/products/'.$p['id'])->assertOk()->assertJsonPath('product.incoming_qty', 2);
        // PDF للمورد: من اللوحة ومن الرابط العام
        $this->get(self::API.'/purchases/'.$po['id'].'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(parse_url($po['share_url'], PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/po/'.str_repeat('a', 24))->assertNotFound();

        $vid = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');

        $line = $po['items'][0]['id'];
        $this->postJson(self::API.'/purchases/'.$po['id'].'/receive', ['lines' => [['id' => $line, 'serials' => ['A1', 'A2', 'A3']]]])->assertStatus(422);
        $r = $this->postJson(self::API.'/purchases/'.$po['id'].'/receive', ['lines' => [['id' => $line, 'serials' => ['IMEI-1', 'IMEI-2'], 'expiry_date' => now()->addDays(20)->toDateString()]]])
            ->assertOk()->assertJsonPath('purchase.status', 'received')->assertJsonPath('waiting', []);
        $this->assertSame(['IMEI-1', 'IMEI-2'], $r->json('purchase.items.0.serials'));
        $this->assertSame(2, DB::table('pos_serials')->where('status', 'in_stock')->count());
        $this->getJson(self::API.'/expiry?days=30')->assertNotFound();   // صفحة تاريخ الانتهاء حُذفت بطلب المالك

        // البيع يحتاج رقماً تسلسلياً لكل قطعة، والضمان يبدأ من البيع
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]]])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['items.0.serials']]]);
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1, 'serials' => ['IMEI-1']]], 'payments' => [['method' => 'cash', 'amount' => 100]]])
            ->assertCreated()->json('sale');
        $this->assertSame(['IMEI-1'], $sale['items'][0]['serials']);
        $this->assertSame(now('Asia/Kuwait')->addMonths(12)->toDateString(), $sale['items'][0]['warranty_until']);
        // الفاتورة والإيصال: IMEI + مدة الكفالة + تاريخ البدء والانتهاء
        $this->assertSame(12, $sale['items'][0]['warranty_months']);
        $this->assertSame(now('Asia/Kuwait')->toDateString(), $sale['items'][0]['warranty_start']);
        $this->get(parse_url($sale['receipt_url'], PHP_URL_PATH))->assertOk()->assertSee('IMEI-1')->assertSee('الكفالة')->assertSee('12 شهر')
            ->assertSee(now('Asia/Kuwait')->toDateString())->assertSee(now('Asia/Kuwait')->addMonths(12)->toDateString());
        $this->getJson(self::API.'/serials?q=IMEI-1')->assertOk()->assertJsonPath('serials.0.status', 'sold')->assertJsonPath('serials.0.in_warranty', true)
            ->assertJsonPath('serials.0.sale_number', $sale['number']);
        $this->getJson(self::API.'/sell/lookup?code=IMEI-2')->assertOk()->assertJsonPath('product.serial.status', 'in_stock');
        // يقبل أي رقم (طلب المالك): الرقم نفسه في بيعة ثانية ينتقل لها، والإلغاء يرجعه للمخزون (مستلم من شراء)
        $sale2 = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1, 'serials' => ['IMEI-1']]], 'payments' => [['method' => 'cash', 'amount' => 100]]])
            ->assertCreated()->json('sale');
        $this->assertSame($sale2['id'], (int) DB::table('pos_serials')->where('serial', 'IMEI-1')->value('sale_id'));
        $this->postJson(self::API.'/sales/'.$sale2['id'].'/void', ['reason' => 'خطأ في البيع'])->assertOk();
        $this->assertSame('in_stock', DB::table('pos_serials')->where('serial', 'IMEI-1')->value('status'));
    }

    public function test_serials_released_on_return_and_delete_and_any_serial_accepted(): void
    {
        $p = $this->product(['name_ar' => 'جوال', 'price' => 100, 'cost' => 70, 'stock_qty' => 10, 'track_serial' => true]);
        $vid = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
        DB::table('products')->where('id', $p['id'])->update(['track_serial' => true]);
        $sell = fn (array $sn) => $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => count($sn), 'serials' => $sn]],
            'payments' => [['method' => 'cash', 'amount' => 100 * count($sn)]]])->assertCreated()->json('sale');
        // مرتجع ← الرقم ينحذف من القاعدة ويُقبل مرة ثانية
        $s1 = $sell(['354000000000001']);
        $this->postJson(self::API.'/sales/'.$s1['id'].'/return', ['items' => [['item_id' => $s1['items'][0]['id'], 'qty' => 1]], 'method' => 'cash'])->assertOk();
        $this->assertSame(0, DB::table('pos_serials')->where('serial', '354000000000001')->count());
        $this->getJson(self::API.'/sell/lookup?code=354000000000001')->assertOk()->assertJsonPath('product', null);
        // حذف الفاتورة نهائياً ← الرقم ينحذف
        $s2 = $sell(['354000000000001']);
        $this->deleteJson(self::API.'/sales/'.$s2['id'])->assertOk();
        $this->assertSame(0, DB::table('pos_serials')->where('serial', '354000000000001')->count());
        // الإلغاء ← الرقم ينحذف، وأي رقم مكتوب يُقبل حتى لو مسجل على فاتورة ثانية
        $s3 = $sell(['354000000000001']);
        $s4 = $sell(['354000000000001']);
        $this->assertSame($s4['id'], (int) DB::table('pos_serials')->where('serial', '354000000000001')->value('sale_id'));
        $this->postJson(self::API.'/sales/'.$s3['id'].'/void', ['reason' => 'تجربة'])->assertOk();
        $this->assertSame(1, DB::table('pos_serials')->where('serial', '354000000000001')->count());
        $this->postJson(self::API.'/sales/'.$s4['id'].'/void', ['reason' => 'تجربة'])->assertOk();
        $this->assertSame(0, DB::table('pos_serials')->where('serial', '354000000000001')->count());

        // أرقام معلّقة قديمة (فاتورة محذوفة/بدون فاتورة) تنحذف تلقائياً عند فتح الصفحة
        $s5 = $sell(['354000000000009']);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('pos_sales')->where('id', $s5['id'])->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        DB::table('pos_serials')->insert(['product_id' => $p['id'], 'variant_id' => $vid, 'serial' => 'ORPHAN-1', 'status' => 'sold', 'sale_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson(self::API.'/serials')->assertOk();
        $this->assertSame(0, DB::table('pos_serials')->whereIn('serial', ['354000000000009', 'ORPHAN-1'])->count());
        // حذف يدوي (المالك)
        $s6 = $sell(['354000000000010']);
        $id = (int) DB::table('pos_serials')->where('serial', '354000000000010')->value('id');
        $this->deleteJson(self::API.'/serials/'.$id)->assertOk();
        $this->assertSame(0, DB::table('pos_serials')->where('id', $id)->count());
        $this->assertNotNull($s6['id']);
    }

    public function test_reorder_removed(): void
    {
        $this->getJson(self::API.'/reorder')->assertNotFound();
    }

    public function test_size_color_grid(): void
    {
        $cat = DB::table('categories')->insertGetId(['slug' => 'tshirts', 'name_ar' => 'تيشيرتات', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $p = $this->product(['name_ar' => 'تيشيرت', 'price' => 5, 'stock_qty' => 3, 'category_ids' => [$cat], 'category_id' => $cat]);
        $g = $this->postJson(self::API.'/products/'.$p['id'].'/grid', ['sizes' => ['M', 'L'], 'colors' => ['أحمر', 'أسود']])->assertOk()->json('grid');
        $this->assertCount(4, $g['variants']);
        $this->assertSame('M / أحمر', $g['variants'][0]['name']);
        $this->assertTrue($g['variants'][0]['is_main']);
        $l = collect($g['variants'])->firstWhere('name', 'L / أسود');
        $g = $this->postJson(self::API.'/products/'.$p['id'].'/grid/cells', ['cells' => [['id' => $l['id'], 'stock' => 7, 'barcode' => 'TSHIRT-L-BLK']]])->assertOk()->json('grid');
        $this->assertSame(10, $g['total']);
        // المتجر يعرض الخيار الأساسي فقط
        $this->getJson('/api/admin/products/'.$p['id'])->assertOk()->assertJsonPath('product.stock_qty', 3)->assertJsonPath('product.options', 3);
        // البيع بباركود الخيار
        $this->getJson(self::API.'/sell/lookup?code=TSHIRT-L-BLK')->assertOk()->assertJsonPath('product.variant', 'L / أسود');
    }

    public function test_low_stock_limit_setting_is_public(): void
    {
        $base = $this->getJson('/api/admin/settings')->assertOk()->json();
        $this->putJson('/api/admin/settings', ['store' => $base['store'], 'customer_accounts' => $base['customer_accounts'],
            'features' => ['low_stock' => true, 'low_stock_max' => 2]])->assertOk();
        $this->getJson('/api/settings/public')->assertOk()->assertJsonPath('low_stock_max', 2);
    }
}
