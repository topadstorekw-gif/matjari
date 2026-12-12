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

    public function test_purchase_order_incoming_receive_with_serials_expiry_and_waiting(): void
    {
        $p = $this->product(['track_serial' => true, 'warranty_months' => 12]);
        $sup = $this->postJson(self::API.'/suppliers', ['name' => 'مورد', 'phone' => '96566600000'])->json('supplier.id') ?? DB::table('pos_suppliers')->value('id');
        $po = $this->postJson(self::API.'/purchases', ['supplier_id' => $sup, 'items' => [['product_id' => $p['id'], 'qty' => 2, 'unit_cost' => 60]]])->assertCreated()->json('purchase');
        $po = $this->postJson(self::API.'/purchases/'.$po['id'].'/order', ['expected_at' => now()->addDays(3)->toDateString()])->assertOk()
            ->assertJsonPath('purchase.status', 'ordered')->json('purchase');
        $this->assertNotNull($po['share_url']);
        $this->getJson(self::API.'/incoming')->assertOk()->assertJsonPath('incoming.0.id', $po['id'])->assertJsonPath('incoming.0.units', 2);
        $this->getJson('/api/admin/products/'.$p['id'])->assertOk()->assertJsonPath('product.incoming_qty', 2);
        // PDF للمورد: من اللوحة ومن الرابط العام
        $this->get(self::API.'/purchases/'.$po['id'].'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(parse_url($po['share_url'], PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/po/'.str_repeat('a', 24))->assertNotFound();

        // طلب خاص لعميل ينتظر البضاعة
        $vid = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
        $this->postJson(self::API.'/sales', ['kind' => 'special', 'items' => [['name' => 'جوال مثل الموجود', 'price' => 100, 'qty' => 1]], 'customer' => ['phone' => '55512345', 'name' => 'فهد'],
            'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated();
        DB::table('pos_sale_items')->whereNull('product_id')->update(['product_id' => $p['id']]);

        $line = $po['items'][0]['id'];
        $this->postJson(self::API.'/purchases/'.$po['id'].'/receive', ['lines' => [['id' => $line, 'serials' => ['A1', 'A2', 'A3']]]])->assertStatus(422);
        $r = $this->postJson(self::API.'/purchases/'.$po['id'].'/receive', ['lines' => [['id' => $line, 'serials' => ['IMEI-1', 'IMEI-2'], 'expiry_date' => now()->addDays(20)->toDateString()]]])
            ->assertOk()->assertJsonPath('purchase.status', 'received')->assertJsonPath('waiting.0.customer', 'فهد');
        $this->assertSame(['IMEI-1', 'IMEI-2'], $r->json('purchase.items.0.serials'));
        $this->assertSame(2, DB::table('pos_serials')->where('status', 'in_stock')->count());
        $this->getJson(self::API.'/expiry?days=30')->assertOk()->assertJsonPath('items.0.qty', 2);

        // البيع يحتاج رقماً تسلسلياً لكل قطعة، والضمان يبدأ من البيع
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]]])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['items.0.serials']]]);
        $sale = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1, 'serials' => ['IMEI-1']]], 'payments' => [['method' => 'cash', 'amount' => 100]]])
            ->assertCreated()->json('sale');
        $this->assertSame(['IMEI-1'], $sale['items'][0]['serials']);
        $this->assertSame(now('Asia/Kuwait')->addMonths(12)->toDateString(), $sale['items'][0]['warranty_until']);
        $this->getJson(self::API.'/serials?q=IMEI-1')->assertOk()->assertJsonPath('serials.0.status', 'sold')->assertJsonPath('serials.0.in_warranty', true)
            ->assertJsonPath('serials.0.sale_number', $sale['number']);
        $this->getJson(self::API.'/sell/lookup?code=IMEI-2')->assertOk()->assertJsonPath('product.serial.status', 'in_stock');
        // بيعه مرة ثانية ممنوع، والإلغاء يرجعه للمخزون
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 1, 'serials' => ['IMEI-1']]], 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertStatus(422);
        $this->postJson(self::API.'/sales/'.$sale['id'].'/void', ['reason' => 'خطأ في البيع'])->assertOk();
        $this->assertSame('in_stock', DB::table('pos_serials')->where('serial', 'IMEI-1')->value('status'));
    }

    public function test_reorder_suggestion_from_sales_speed(): void
    {
        $p = $this->product(['name_ar' => 'كيبل', 'price' => 2, 'stock_qty' => 20, 'low_stock_threshold' => 2]);
        $vid = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $vid, 'qty' => 15]], 'payments' => [['method' => 'cash', 'amount' => 30]]])->assertCreated();
        // 15 قطعة في 30 يوماً = 0.5 يومياً، لتغطية 30 يوماً نحتاج 15 والمتوفر 5 → اطلب 10
        $r = $this->getJson(self::API.'/reorder?days=30&cover=30')->assertOk();
        $row = collect($r->json('items'))->firstWhere('variant_id', $vid);
        $this->assertSame(10, $row['suggest']);
        $this->assertSame(10, $row['days_left']);
    }

    public function test_size_color_grid_and_blind_category_count(): void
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

        // جرد مفاجئ للقسم: كل الخيارات مضافة بصفر، والكمية في النظام مخفية حتى الاعتماد
        $c = $this->postJson(self::API.'/counts', ['kind' => 'partial', 'category_id' => $cat])->assertCreated()->json('count');
        $this->assertTrue($c['blind']);
        $this->assertSame(4, $c['items']);
        $this->assertNull($c['lines'][0]['system']);
        $c = $this->postJson(self::API.'/counts/'.$c['id'].'/items', ['code' => 'TSHIRT-L-BLK', 'counted' => 6])->assertOk()->assertJsonPath('item.system', null)->json('count');
        $c = $this->postJson(self::API.'/counts/'.$c['id'].'/apply', ['backup' => false])->assertOk()->json('count');
        $this->assertFalse($c['blind']);
        $this->assertSame(0, (int) DB::table('product_variants')->where('product_id', $p['id'])->sum('stock_qty') - 6);
    }

    public function test_low_stock_limit_setting_is_public(): void
    {
        $base = $this->getJson('/api/admin/settings')->assertOk()->json();
        $this->putJson('/api/admin/settings', ['store' => $base['store'], 'customer_accounts' => $base['customer_accounts'],
            'features' => ['low_stock' => true, 'low_stock_max' => 2]])->assertOk();
        $this->getJson('/api/settings/public')->assertOk()->assertJsonPath('low_stock_max', 2);
    }
}
