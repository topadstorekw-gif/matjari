<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقطة البيع (SYSTEMPOS) — المرحلة 1: المنتجات، المشتريات والتكلفة، الموردين، الجرد، حركة المخزون */
class SystemposTest extends TestCase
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

    private function product(array $over = []): array
    {
        return $this->postJson(self::API.'/products', $over + ['name_ar' => 'شاحن سريع', 'price' => 10, 'cost' => 4, 'stock_qty' => 5, 'is_visible' => false, 'in_dashboard' => false])
            ->assertCreated()->json('product');
    }

    public function test_movements_table_party_ref_type_groups_and_deleted_product(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product(['name_ar' => 'سماعة للحذف']);
        $vid = DB::table('product_variants')->where('product_id', $p['id'])->value('id');
        $sup = $this->postJson(self::API.'/suppliers', ['name' => 'مورد التجربة'])->json('supplier.id');
        $this->postJson(self::API.'/purchases', ['supplier_id' => $sup, 'receive' => true, 'items' => [['variant_id' => $vid, 'qty' => 2, 'unit_cost' => 4]]]);
        $m = collect($this->getJson(self::API.'/movements?type=purchase,purchase_cancel')->assertOk()->json('movements'));
        if ($m->isNotEmpty()) {
            $this->assertSame('مورد التجربة', $m[0]['party']);
            $this->assertNotNull($m[0]['ref']);
        }
        $this->deleteJson('/api/admin/products/'.$p['id'])->assertOk();
        $d = collect($this->getJson(self::API.'/movements?type=deleted')->assertOk()->json('movements'));
        $this->assertCount(1, $d);
        $this->assertSame('سماعة للحذف', $d[0]['product']);
        $this->assertSame(0, $d[0]['after']);
        $this->assertLessThan(0, $d[0]['change']);
        // الحركات القديمة تحتفظ باسم المنتج بعد حذفه
        $all = collect($this->getJson(self::API.'/movements')->json('movements'));
        $this->assertTrue($all->every(fn ($x) => $x['product'] === 'سماعة للحذف'));
    }

    public function test_used_devices_hidden_from_store_counted_in_stock_and_sellable_by_serial(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->postJson(self::API.'/used', ['name' => 'iPhone 12', 'cost' => 100, 'price' => 150, 'qty' => 1])->assertStatus(201);
        $this->postJson(self::API.'/used', ['name' => '', 'cost' => '', 'price' => 1, 'qty' => 0])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['name', 'cost', 'qty']]]);
        $r = $this->postJson(self::API.'/used', ['name' => 'Galaxy S21', 'cost' => 60, 'price' => 90, 'qty' => 2, 'ram' => '8GB', 'serials' => "SN111\nSN222"])->assertStatus(201);
        $d = $r->json('device');
        $this->assertSame(2, $d['stock']);
        $p = DB::table('products')->find($d['id']);
        $this->assertFalse((bool) $p->is_visible);
        $this->assertFalse((bool) $p->in_dashboard);
        $this->assertSame(60.0, (float) DB::table('product_variants')->where('id', $d['variant_id'])->value('cost'));
        // شاشة البيع: البحث بالسيريال + الرام + السيريالات المتاحة
        $sp = collect($this->getJson(self::API.'/sell/products?q=SN222')->assertOk()->json('products'));
        $this->assertSame('8GB', $sp[0]['used']['ram']);
        $this->assertSame(['SN111', 'SN222'], $sp[0]['used']['serials']);
        $this->assertSame('SN222', $this->getJson(self::API.'/sell/lookup?code=SN222')->json('product.serial.serial'));
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $d['variant_id'], 'qty' => 1, 'serials' => ['SN111']]], 'payments' => [['method' => 'cash', 'amount' => 90]]])->assertSuccessful();
        $list = collect($this->getJson(self::API.'/used')->assertOk()->json('devices'))->keyBy('name');
        $this->assertSame(1, $list['Galaxy S21']['stock']);
        $this->assertSame(['SN222'], $list['Galaxy S21']['available']);
        $this->assertSame(['SN111'], $list['Galaxy S21']['sold']);
        $this->assertSame(2, $this->getJson(self::API.'/used')->json('summary.count'));
        // صورة الجهاز: إضافة ثم حذف
        $mid = DB::table('media')->insertGetId(['path' => 'uploads/media/x.webp', 'original_name' => 'x.webp', 'mime' => 'image/webp', 'size' => 1, 'created_at' => now()]);
        $this->postJson(self::API.'/used/'.$d['id'], ['name' => 'Galaxy S21', 'cost' => 60, 'price' => 90, 'qty' => 1, 'serials' => "SN111\nSN222", 'media_id' => $mid])
            ->assertOk()->assertJsonPath('device.image', '/uploads/media/x.webp');
        $this->postJson(self::API.'/used/'.$d['id'], ['name' => 'Galaxy S21', 'cost' => 60, 'price' => 90, 'qty' => 1, 'serials' => "SN111\nSN222"])->assertJsonPath('device.image', '/uploads/media/x.webp');
        $this->postJson(self::API.'/used/'.$d['id'], ['name' => 'Galaxy S21', 'cost' => 60, 'price' => 90, 'qty' => 1, 'serials' => "SN111\nSN222", 'remove_image' => true])->assertJsonPath('device.image', null);
        // تعديل الكمية والسعر، ثم الحذف
        $this->postJson(self::API.'/used/'.$d['id'], ['name' => 'Galaxy S21', 'cost' => 60, 'price' => 95, 'qty' => 0, 'serials' => "SN111\nSN222"])->assertOk()->assertJsonPath('device.stock', 0);
        $this->assertSame(1, collect($this->getJson(self::API.'/used?status=sold')->json('devices'))->count());
        $this->deleteJson(self::API.'/used/'.$d['id'])->assertOk();
        $this->assertNull(DB::table('products')->find($d['id']));
        $this->actingAs($this->admin('staff'), 'admin');
        $this->postJson(self::API.'/used', ['name' => 'x', 'cost' => 1, 'price' => 2, 'qty' => 1])->assertForbidden();
    }

    public function test_old_page_redirects_to_dashboard_and_api_needs_admin(): void
    {
        $this->get('/systempos')->assertRedirect('/dashboard#pos/sell');
        $this->getJson(self::API.'/boot')->assertUnauthorized();
        $this->actingAs($this->admin(), 'admin');
        $this->getJson(self::API.'/boot')->assertOk()->assertJsonPath('ready', true)->assertJsonPath('can.see_cost', true);
    }

    public function test_pos_only_product_hidden_from_store_and_dashboard_but_counted(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product();
        $this->assertFalse($p['is_visible']);
        $this->assertFalse($p['in_dashboard']);
        $this->assertSame(5, $p['stock']);
        $this->assertEquals(4.0, $p['cost']);

        // لا يظهر في المتجر
        $this->get('/p/'.$p['slug'])->assertNotFound();
        // لا يظهر في قائمة منتجات لوحة التحكم
        $this->assertSame(0, $this->getJson('/api/admin/products')->assertOk()->json('total'));
        // ويظهر بفلتر «مخفي من اللوحة» أو بالبحث بالباركود
        $this->getJson('/api/admin/products?filter=hidden_dash')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('pos', true);
        // لكنه في نقطة البيع وفي قيمة المخزون
        $this->getJson(self::API.'/products?filter=pos_only')->assertOk()->assertJsonPath('total', 1);
        $this->getJson(self::API.'/inventory/value')->assertOk()->assertJsonPath('value.cost_value', 20)->assertJsonPath('value.retail_value', 50);
        // حركة «منتج جديد» مسجلة
        $this->getJson(self::API.'/movements')->assertOk()->assertJsonPath('movements.0.type', 'new')->assertJsonPath('movements.0.change', 5);

        // تشغيل الظهور في المتجر ولوحة التحكم
        $this->postJson(self::API."/products/{$p['id']}/flags", ['is_visible' => true, 'in_dashboard' => true])->assertOk();
        $this->get('/p/'.$p['slug'])->assertOk();
        $this->assertSame(1, $this->getJson('/api/admin/products')->json('total'));
    }

    public function test_barcode_lookup_and_unique(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $code = $this->getJson(self::API.'/barcode/new')->assertOk()->json('barcode');
        $this->assertMatchesRegularExpression('/^200\d{10}$/', $code);
        $p = $this->product(['barcode' => $code]);
        $this->getJson(self::API.'/products/lookup?code='.$code)->assertOk()->assertJsonPath('product.id', $p['id']);
        $this->postJson(self::API.'/products', ['name_ar' => 'آخر', 'price' => 1, 'barcode' => $code])->assertStatus(422)->assertJsonPath('error.fields.barcode.0', 'هذا الباركود مستخدم لمنتج آخر.');
        $this->postJson(self::API.'/labels', ['items' => [['id' => $p['id'], 'qty' => 3]]])->assertOk()->assertJsonPath('labels.0.barcode', $code);
    }

    public function test_purchase_landed_cost_average_cost_and_supplier_balance(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product();   // 5 قطع بتكلفة 4
        $s = $this->postJson(self::API.'/suppliers', ['name' => 'مورد الكويت', 'phone' => '+965 5555 1234'])->assertCreated()->json('supplier');

        // فاتورة: 10 قطع × 6 = 60 + شحن 8 + جمارك 2 − خصم 0 ← التكلفة الفعلية 7 للقطعة
        $pu = $this->postJson(self::API.'/purchases', [
            'supplier_id' => $s['id'], 'supplier_ref' => 'INV-77', 'due_date' => now()->addDays(10)->toDateString(),
            'extras' => [['label' => 'شحن', 'amount' => 8], ['label' => 'جمارك', 'amount' => 2]],
            'items' => [['product_id' => $p['id'], 'qty' => 10, 'unit_cost' => 6, 'price' => 12]],
        ])->assertCreated()->json('purchase');
        $this->assertSame('draft', $pu['status']);
        $this->assertEquals(70.0, $pu['total']);
        $this->assertSame(5, DB::table('product_variants')->where('id', $p['variant_id'])->value('stock_qty'));   // المسودة لا تغيّر المخزون

        $r = $this->postJson(self::API."/purchases/{$pu['id']}/receive", ['pay_amount' => 30, 'pay_method' => 'knet'])->assertOk()->json('purchase');
        $this->assertSame('received', $r['status']);
        $this->assertEquals(7.0, $r['items'][0]['landed_cost']);
        $v = DB::table('product_variants')->find($p['variant_id']);
        $this->assertSame(15, (int) $v->stock_qty);
        // متوسط التكلفة = (5×4 + 10×7) ÷ 15 = 6
        $this->assertEquals(6.0, (float) $v->cost);
        $this->assertEquals(12.0, (float) $v->price);   // سعر البيع تحدّث من الفاتورة

        // رصيد المورد = 70 − 30
        $sup = $this->getJson(self::API."/suppliers/{$s['id']}")->assertOk();
        $sup->assertJsonPath('supplier.balance', 40)->assertJsonPath('open_purchases.0.remaining', 40);
        $this->postJson(self::API."/suppliers/{$s['id']}/payments", ['amount' => 40, 'method' => 'cash'])->assertCreated()->assertJsonPath('balance.balance', 0);
        $this->getJson(self::API.'/suppliers/dues')->assertOk()->assertJsonPath('total', 0);

        // سجل التكلفة والسعر
        $h = $this->getJson(self::API."/products/{$p['id']}/history")->assertOk();
        $this->assertTrue(collect($h->json('prices'))->contains(fn ($l) => $l['field'] === 'cost' && $l['new'] == 6));
        $this->assertTrue(collect($h->json('movements'))->contains(fn ($m) => $m['type'] === 'purchase' && $m['ref'] === $pu['number']));

        // الإلغاء ممنوع مع وجود دفعات
        $this->postJson(self::API."/purchases/{$pu['id']}/cancel")->assertStatus(422);
    }

    public function test_cancel_received_purchase_restores_stock_and_cost(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product();
        $pu = $this->postJson(self::API.'/purchases', ['receive' => true, 'items' => [['product_id' => $p['id'], 'qty' => 5, 'unit_cost' => 8]]])->assertCreated()->json('purchase');
        $this->assertEquals(6.0, (float) DB::table('product_variants')->where('id', $p['variant_id'])->value('cost'));
        $this->postJson(self::API."/purchases/{$pu['id']}/cancel")->assertOk()->assertJsonPath('purchase.status', 'cancelled');
        $v = DB::table('product_variants')->find($p['variant_id']);
        $this->assertSame(5, (int) $v->stock_qty);
        $this->assertEquals(4.0, (float) $v->cost);
    }

    public function test_cancel_or_purge_after_sale_keeps_average_cost(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product();   // 5 قطع بتكلفة 4
        $vid = $p['variant_id'];
        $sell = function (int $q) use ($vid) {
            DB::table('product_variants')->where('id', $vid)->decrement('stock_qty', $q);
            Inventory::log($vid, -$q, 'pos_sale');
        };
        // شراء 5 بـ 8 ← 10 قطع بمتوسط 6، بيع 2، إلغاء الفاتورة ← 3 قطع بنفس المتوسط 6 (لا 3.333)
        $pu = $this->postJson(self::API.'/purchases', ['receive' => true, 'items' => [['product_id' => $p['id'], 'qty' => 5, 'unit_cost' => 8]]])->assertCreated()->json('purchase');
        $sell(2);
        $this->postJson(self::API."/purchases/{$pu['id']}/cancel")->assertOk();
        $v = DB::table('product_variants')->find($vid);
        $this->assertSame(3, (int) $v->stock_qty);
        $this->assertEquals(6.0, (float) $v->cost);
        // الحذف النهائي بعد بيع: نفس القاعدة
        $pu = $this->postJson(self::API.'/purchases', ['receive' => true, 'items' => [['product_id' => $p['id'], 'qty' => 3, 'unit_cost' => 10]]])->assertCreated()->json('purchase');
        $this->assertEquals(8.0, (float) DB::table('product_variants')->where('id', $vid)->value('cost'));   // (3×6 + 3×10) ÷ 6
        $sell(1);
        $this->postJson(self::API."/purchases/{$pu['id']}/purge")->assertOk();
        $v = DB::table('product_variants')->find($vid);
        $this->assertSame(2, (int) $v->stock_qty);
        $this->assertEquals(8.0, (float) $v->cost);
    }

    public function test_purge_same_product_on_two_lines_uses_both_costs(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product();   // 5 قطع بتكلفة 4
        $pu = $this->postJson(self::API.'/purchases', ['receive' => true, 'items' => [
            ['product_id' => $p['id'], 'qty' => 2, 'unit_cost' => 8], ['product_id' => $p['id'], 'qty' => 2, 'unit_cost' => 10],
        ]])->assertCreated()->json('purchase');
        $this->assertSame(9, (int) DB::table('product_variants')->where('id', $p['variant_id'])->value('stock_qty'));
        // لم يُبع شيء ← ترجع التكلفة القديمة 4 بالضبط (كان يحسب السطرين بسعر واحد فيطلع 3.2)
        $this->postJson(self::API."/purchases/{$pu['id']}/purge")->assertOk();
        $v = DB::table('product_variants')->find($p['variant_id']);
        $this->assertSame(5, (int) $v->stock_qty);
        $this->assertEquals(4.0, (float) $v->cost);
    }

    public function test_purchase_attachments_upload_view_remove_and_purge(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product();
        $pu = $this->postJson(self::API.'/purchases', ['items' => [['product_id' => $p['id'], 'qty' => 1, 'unit_cost' => 4]]])->assertCreated()->json('purchase');
        $this->assertSame([], $pu['attachments']);
        $this->post(self::API.'/purchases/files', ['file' => \Illuminate\Http\UploadedFile::fake()->create('x.exe', 10)], ['Accept' => 'application/json'])->assertStatus(422);
        $a = $this->post(self::API.'/purchases/files', ['file' => \Illuminate\Http\UploadedFile::fake()->create('فاتورة.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated()->json('file');
        $b = $this->post(self::API.'/purchases/files', ['file' => \Illuminate\Http\UploadedFile::fake()->create('صورة.jpg', 20, 'image/jpeg')], ['Accept' => 'application/json'])->assertCreated()->json('file');
        $this->assertSame('pdf', $a['type']);
        $this->assertSame('image', $b['type']);
        $this->postJson(self::API."/purchases/{$pu['id']}/files", ['attachments' => [$a, $b]])->assertOk()->assertJsonCount(2, 'attachments');
        $this->getJson(self::API."/purchases/{$pu['id']}")->assertJsonPath('purchase.attachments.0.name', 'فاتورة.pdf');
        $this->get(self::API.'/purchases/files/'.$a['file'])->assertOk();
        $this->get(self::API.'/purchases/files/../../.env')->assertNotFound();
        // حذف مرفق من القائمة يحذف ملفه
        $this->postJson(self::API."/purchases/{$pu['id']}/files", ['attachments' => [$b]])->assertOk()->assertJsonCount(1, 'attachments');
        $this->assertFileDoesNotExist(storage_path('app/purchase-files/'.$a['file']));
        $this->assertFileExists(storage_path('app/purchase-files/'.$b['file']));
        // حذف الفاتورة يحذف ملفاتها
        $this->deleteJson(self::API."/purchases/{$pu['id']}")->assertOk();
        $this->assertFileDoesNotExist(storage_path('app/purchase-files/'.$b['file']));
    }

    public function test_purge_purchase_even_with_payments_owner_only(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product();   // 5 قطع بتكلفة 4
        $s = $this->postJson(self::API.'/suppliers', ['name' => 'مورد'])->assertCreated()->json('supplier');
        $pu = $this->postJson(self::API.'/purchases', ['supplier_id' => $s['id'], 'items' => [['product_id' => $p['id'], 'qty' => 5, 'unit_cost' => 8]]])->assertCreated()->json('purchase');
        $this->postJson(self::API."/purchases/{$pu['id']}/receive", ['pay_amount' => 10, 'pay_method' => 'cash'])->assertOk();
        $this->assertSame(10, (int) DB::table('product_variants')->where('id', $p['variant_id'])->value('stock_qty'));
        $this->assertSame(1, DB::table('pos_supplier_payments')->where('purchase_id', $pu['id'])->count());
        $this->actingAs($this->admin('manager'), 'admin');
        $this->postJson(self::API."/purchases/{$pu['id']}/purge")->assertForbidden();
        $this->actingAs(\App\Models\Admin::where('role', 'owner')->first(), 'admin');
        $this->postJson(self::API."/purchases/{$pu['id']}/purge")->assertOk();
        $v = DB::table('product_variants')->find($p['variant_id']);
        $this->assertSame(5, (int) $v->stock_qty);
        $this->assertEquals(4.0, (float) $v->cost);
        $this->assertSame(0, DB::table('pos_purchases')->count());
        $this->assertSame(0, DB::table('pos_supplier_payments')->count());
        $this->assertSame(0, DB::table('pos_ledger')->where('ref_type', 'supplier_payment')->count());
        $this->assertSame(0, DB::table('pos_stock_movements')->where('ref_type', 'purchase')->count());
        $this->getJson(self::API."/suppliers/{$s['id']}")->assertJsonPath('supplier.balance', 0);
        // جماعي: مسودة + مستلمة
        $a = $this->postJson(self::API.'/purchases', ['items' => [['product_id' => $p['id'], 'qty' => 1, 'unit_cost' => 4]]])->assertCreated()->json('purchase.id');
        $b = $this->postJson(self::API.'/purchases', ['receive' => true, 'items' => [['product_id' => $p['id'], 'qty' => 2, 'unit_cost' => 4]]])->assertCreated()->json('purchase.id');
        $this->postJson(self::API.'/purchases/bulk-delete', ['ids' => [$a]])->assertOk()->assertJsonPath('deleted', 1);
        $this->postJson(self::API.'/purchases/bulk-delete', ['all' => true, 'status' => 'received'])->assertOk()->assertJsonPath('deleted', 1);
        $this->assertSame(0, DB::table('pos_purchases')->count());
        $this->assertSame(5, (int) DB::table('product_variants')->where('id', $p['variant_id'])->value('stock_qty'));
    }

    public function test_products_filter_has_cost_with_summary(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->product(['in_dashboard' => true]);   // 5 × تكلفة 4، سعر 10
        $this->product(['name_ar' => 'بدون تكلفة', 'cost' => null, 'in_dashboard' => true]);
        $r = $this->getJson('/api/admin/products?filter=has_cost')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('products.0.cost', 4);
        $this->assertEquals(['units' => 5, 'cost_value' => 20, 'retail_value' => 50], $r->json('cost_summary'));
        $this->getJson('/api/admin/products?filter=no_cost')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('cost_summary', null);
        // رأس مال كل المنتجات المطابقة (كل الصفحات، وليس الصفحة الحالية فقط)
        $this->assertEquals(['value' => 20, 'units' => 10, 'missing_cost' => 1, 'hidden_value' => 0], $this->getJson('/api/admin/products?page=2')->assertOk()->json('capital'));
        $this->assertEquals(['value' => 0, 'units' => 5, 'missing_cost' => 1, 'hidden_value' => 0], $this->getJson('/api/admin/products?filter=no_cost')->json('capital'));
        // الموظف لا يرى ملخص التكلفة
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/products?filter=has_cost')->assertOk()->assertJsonPath('cost_summary', null)->assertJsonPath('capital', null);
    }

    public function test_stock_counts_removed(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->getJson(self::API.'/counts')->assertNotFound();
        $this->postJson(self::API.'/counts', ['kind' => 'partial'])->assertNotFound();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('pos_stock_counts'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('pos_stock_count_items'));
    }

    public function test_staff_cannot_see_cost_or_manage(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $p = $this->product();
        auth('admin')->logout();
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson(self::API.'/boot')->assertJsonPath('can.see_cost', false);
        $row = $this->getJson(self::API.'/products')->assertOk()->json('products.0');
        $this->assertArrayNotHasKey('cost', $row);
        $this->getJson(self::API."/products/{$p['id']}")->assertOk()->assertJsonMissingPath('product.cost');
        $this->postJson(self::API.'/products', ['name_ar' => 'x', 'price' => 1])->assertForbidden();
        $this->getJson(self::API.'/suppliers')->assertForbidden();
        $this->getJson(self::API.'/inventory/value')->assertForbidden();
    }

    public function test_service_has_no_stock_and_dashboard_edits_are_logged(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $s = $this->postJson(self::API.'/products', ['name_ar' => 'تركيب حماية شاشة', 'price' => 2, 'is_service' => true, 'stock_qty' => 9])->assertCreated()->json('product');
        $this->assertTrue($s['is_service']);
        $this->assertSame(0, $s['stock']);
        $this->getJson(self::API.'/products?filter=service')->assertJsonPath('total', 1);

        // تعديل الكمية يدوياً يحتاج سبباً
        $p = $this->product(['in_dashboard' => true]);
        $this->postJson(self::API."/products/{$p['id']}/stock", ['mode' => 'add', 'qty' => 2])->assertStatus(422);
        $this->postJson(self::API."/products/{$p['id']}/stock", ['mode' => 'add', 'qty' => 2, 'note' => 'وجدنا كرتون'])->assertOk()->assertJsonPath('product.stock', 7);
        $this->postJson(self::API."/products/{$p['id']}/stock", ['mode' => 'subtract', 'qty' => 50, 'note' => 'x'])->assertStatus(422);

        // تعديل السعر والكمية من لوحة التحكم القديمة يُسجَّل
        $full = $this->getJson("/api/admin/products/{$p['id']}")->assertOk()->json('product');
        $this->postJson("/api/admin/products/{$p['id']}", array_merge($full, ['price' => 15, 'stock_qty' => 10, 'sale_price' => null]))->assertOk();
        $types = collect($this->getJson(self::API."/products/{$p['id']}/history")->json('movements'))->pluck('type')->all();
        $this->assertContains('dashboard', $types);
        $this->assertContains('manual', $types);
        $this->assertTrue(collect($this->getJson(self::API."/products/{$p['id']}/history")->json('prices'))->contains(fn ($l) => $l['field'] === 'price' && $l['new'] == 15));
    }

    public function test_capital_by_product_includes_used_devices(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->product(['in_dashboard' => true]);   // الكمية 5 × التكلفة 4 = 20
        $this->postJson(self::API.'/used', ['name' => 'iPhone X', 'cost' => 50, 'price' => 70, 'qty' => 3, 'ram' => '3GB'])->assertStatus(201);
        $d = $this->getJson(self::API.'/reports/capital-products')->assertOk();
        $this->assertSame(170.0, (float) $d->json('total'));
        $this->assertSame(150.0, (float) $d->json('used_total'));
        $this->assertSame(8, $d->json('units'));
        $first = $d->json('items.0');
        $this->assertSame('iPhone X', $first['name']);
        $this->assertTrue($first['used']);
        $this->assertSame(3, $first['qty']);
        // صفحة منتجات اللوحة بدون فلاتر = نفس مجموع التقارير (كل الخيارات + الأجهزة المستعملة)
        $v = (array) DB::table('product_variants')->where('product_id', $first = DB::table('products')->where('is_used', false)->value('id'))->first();
        unset($v['id']);
        DB::table('product_variants')->insert(array_merge($v, ['sku' => 'VAR-2', 'barcode' => null, 'stock_qty' => 2, 'cost' => 5]));
        $this->assertSame(180.0, (float) $this->getJson(self::API.'/reports/capital-products')->json('total'));
        $cap = $this->getJson('/api/admin/products')->assertOk()->json('capital');
        $this->assertEquals([180, 10, 150], [$cap['value'], $cap['units'], $cap['hidden_value']]);
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson(self::API.'/reports/capital-products')->assertForbidden();
    }

    public function test_inventory_home_page_removed(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->getJson(self::API.'/overview')->assertNotFound();
    }

    public function test_iphone_app_uses_same_api_with_token(): void
    {
        Admin::create(['name' => 'M', 'email' => 'm@x.com', 'password' => bcrypt('x12345678'), 'role' => 'manager', 'is_active' => true, 'two_factor' => false]);
        $r = $this->postJson('/api/mobile/auth/login', ['login' => 'm@x.com', 'password' => 'x12345678', 'device_id' => 'dev-1', 'device_name' => 'iPhone', 'app_version' => '1.0.0'])->assertOk();
        $this->app['auth']->forgetGuards();
        $h = ['Authorization' => 'Bearer '.$r->json('token')];
        $this->withHeaders($h)->getJson('/api/mobile/admin/systempos/boot')->assertOk()->assertJsonPath('admin.role', 'manager')->assertJsonPath('can.see_cost', true);
        $p = $this->withHeaders($h)->postJson('/api/mobile/admin/systempos/products', ['name_ar' => 'من الآيفون', 'price' => 3, 'stock_qty' => 2, 'cost' => 1])->assertCreated()->json('product');
        $this->withHeaders($h)->getJson('/api/mobile/admin/systempos/products/lookup?code='.$p['sku'])->assertOk()->assertJsonPath('product.id', $p['id']);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson('/api/mobile/admin/systempos/boot')->assertUnauthorized();
    }

    public function test_dashboard_product_editor_saves_pos_fields(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $base = ['name_ar' => 'كيبل', 'price' => 5, 'stock_qty' => 3];
        $p = $this->postJson('/api/admin/products', $base + ['barcode' => '6281234567890', 'cost' => 2, 'pos_price' => 4.5, 'is_service' => false, 'in_dashboard' => true])
            ->assertCreated()->assertJsonPath('product.barcode', '6281234567890')->assertJsonPath('product.cost', 2)->json('product');
        $this->assertArrayNotHasKey('pos_price', $p);   // سعر المحل = سعر المتجر (حُذف سعر المحل المنفصل)
        // البحث بالباركود
        $this->getJson('/api/admin/products?q=6281234567890')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('products.0.barcode', '6281234567890');
        // باركود مكرر يُرفض
        $this->postJson('/api/admin/products', $base + ['name_ar' => 'آخر', 'barcode' => '6281234567890'])->assertStatus(422);
        // حفظ بدون حقول نقطة البيع (تطبيق الإدارة) لا يمسحها
        $this->postJson('/api/admin/products/'.$p['id'], $base + ['price' => 6])->assertOk()
            ->assertJsonPath('product.barcode', '6281234567890')->assertJsonPath('product.cost', 2);
        // النسخة لا تأخذ نفس الباركود
        $this->postJson('/api/admin/products/'.$p['id'].'/duplicate')->assertCreated()->assertJsonPath('product.barcode', null);
        // الموظف لا يرى التكلفة
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/products/'.$p['id'])->assertOk()->assertJsonPath('product.cost', null)->assertJsonPath('product.sees_cost', false);
    }
}
