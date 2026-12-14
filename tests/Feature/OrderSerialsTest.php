<?php

namespace Tests\Feature;

use App\Http\Controllers\OrderController;
use App\Http\Controllers\StoreProductController;
use App\Models\Admin;
use App\Services\InvoicePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** طلبات المتجر: IMEI / السيريال لكل منتج + الضمان (صفحة الطلب، الفاتورة PDF) + مدة الضمان في صفحة المنتج */
class OrderSerialsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
    }

    public function test_order_imei_and_warranty(): void
    {
        $pid = DB::table('products')->insertGetId(['slug' => 'phone1', 'name_ar' => 'جوال', 'is_visible' => true, 'warranty_months' => 12, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $pid, 'sku' => 'J1', 'price' => 10, 'stock_qty' => 50, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        // صفحة المنتج: مدة الضمان
        $this->assertSame(12, StoreProductController::data('phone1')['warranty_months']);

        $this->postJson('/api/orders', [
            'token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => [['id' => "db-{$pid}", 'qty' => 2, 'price' => 10]],
            'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => 22,
            'name' => 'سالم علي', 'phone' => '+96551234567', 'email' => 'buyer@x.com', 'governorate' => 'العاصمة', 'area' => 'الشامية',
            'block' => '1', 'street' => '2', 'house' => '3',
        ])->assertCreated();
        $o = DB::table('orders')->latest('id')->first();
        $item = DB::table('order_items')->where('order_id', $o->id)->first();
        $this->assertSame(12, (int) $item->warranty_months);   // مدة الضمان وقت الطلب

        // تغيير مدة ضمان المنتج لاحقاً لا يغيّر الطلب
        DB::table('products')->where('id', $pid)->update(['warranty_months' => 3]);

        $admin = Admin::create(['name' => 'A', 'email' => 'staff@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $base = "/api/admin/orders/{$o->id}";
        // أكثر من الكمية ← خطأ
        $this->putJson("$base/serials", ['items' => [['id' => $item->id, 'serials' => "111\n222\n333"]]])->assertStatus(422)
            ->assertJsonStructure(['error' => ['fields' => ['items.0.serials']]]);
        // منتج من طلب آخر ← خطأ
        $this->putJson("$base/serials", ['items' => [['id' => 999999, 'serials' => '1']]])->assertStatus(422);

        $r = $this->putJson("$base/serials", ['items' => [['id' => $item->id, 'serials' => " 356000111 \n356000222\n356000111"]]])->assertOk();
        $start = Carbon::parse($o->created_at)->setTimezone('Asia/Kuwait')->toDateString();
        $until = Carbon::parse($start)->addMonthsNoOverflow(12)->toDateString();
        $r->assertJsonPath('order.items.0.serials', ['356000111', '356000222'])->assertJsonPath('order.items.0.warranty_months', 12)
            ->assertJsonPath('order.items.0.warranty_start', $start)->assertJsonPath('order.items.0.warranty_until', $until);

        // تعديل الطلب من اللوحة يحافظ على IMEI والضمان
        $owner = Admin::create(['name' => 'O', 'email' => 'owner@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($owner, 'admin');
        $vid = (int) DB::table('product_variants')->where('product_id', $pid)->value('id');
        $this->postJson($base, ['name' => 'سالم علي', 'phone' => '+96551234567', 'country' => 'KW', 'area' => 'الشامية', 'block' => '1', 'street' => '2', 'building' => '3', 'shipping_fee' => 2, 'payment_status' => 'pending',
            'items' => [['product_id' => $pid, 'variant_id' => $vid, 'name' => 'جوال', 'price' => 10, 'qty' => 2]]])->assertOk();
        $it = DB::table('order_items')->where('order_id', $o->id)->first();
        $this->assertSame(['356000111', '356000222'], json_decode($it->serials, true));
        $this->assertSame(12, (int) $it->warranty_months);

        // العميل: صفحة الطلب والفاتورة PDF
        $o = DB::table('orders')->find($o->id);
        $k = OrderController::key($o);
        $this->getJson("/api/orders/view?n={$o->order_number}&k={$k}")->assertOk()
            ->assertJsonPath('order.items.0.serials', ['356000111', '356000222'])->assertJsonPath('order.items.0.warranty_until', $until);
        $html = InvoicePdf::html(app(OrderController::class)->present($o));
        $this->assertStringContainsString('356000222', $html);
        $this->assertStringContainsString($until, $html);

        // مسح الأرقام
        $this->putJson("$base/serials", ['items' => [['id' => $it->id, 'serials' => '']]])->assertOk()->assertJsonPath('order.items.0.serials', []);
    }

    public function test_online_order_imei_marks_purchase_serial_sold(): void
    {
        \App\Services\Systempos\Inventory::resetReady();
        $owner = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($owner, 'admin');
        $api = '/api/admin/systempos';
        $p = $this->postJson('/api/admin/products', ['name_ar' => 'آيفون 16', 'price' => 300, 'stock_qty' => 0])->assertCreated()->json('product');
        $vid = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
        $po = $this->postJson("$api/purchases", ['receive' => true, 'items' => [['product_id' => $p['id'], 'qty' => 2, 'unit_cost' => 200, 'serials' => ['357000111', '357000222']]]])
            ->assertCreated()->json('purchase');

        // طلب من اللوحة + IMEI ← «مباع ← طلب»
        $o = $this->postJson('/api/admin/orders', ['name' => 'سالم', 'phone' => '+96551234567', 'country' => 'KW', 'area' => 'الشامية', 'block' => '1', 'street' => '2', 'building' => '3',
            'shipping_fee' => 0, 'payment_status' => 'pending', 'status' => 'processing', 'items' => [['product_id' => $p['id'], 'variant_id' => $vid, 'name' => 'x', 'price' => 300, 'qty' => 1]]])
            ->assertCreated()->json('order');
        $item = $o['items'][0]['id'];
        $this->putJson("/api/admin/orders/{$o['id']}/serials", ['items' => [['id' => $item, 'serials' => '357000111']]])->assertOk();
        $sn = DB::table('pos_serials')->where('serial', '357000111')->first();
        $this->assertSame(['sold', $o['id'], null, $po['id']], [$sn->status, (int) $sn->order_id, $sn->sale_id, (int) $sn->purchase_id]);
        $this->getJson("$api/purchases/{$po['id']}")->assertOk()
            ->assertJsonPath('purchase.items.0.serial_sales.357000111', ['order' => true, 'id' => $o['id'], 'number' => $o['number']]);
        // صفحة الأرقام التسلسلية: الطلب + التنظيف الإجباري لا يرجّعه للمخزون
        $this->getJson("$api/serials?q=357000111")->assertOk()->assertJsonPath('serials.0.order_number', $o['number'])->assertJsonPath('serials.0.status', 'sold');

        // تغيير الرقم ← القديم يرجع للمخزون والجديد مباع
        $this->putJson("/api/admin/orders/{$o['id']}/serials", ['items' => [['id' => $item, 'serials' => '357000222']]])->assertOk();
        $this->assertSame('in_stock', DB::table('pos_serials')->where('serial', '357000111')->value('status'));
        $this->assertNull(DB::table('pos_serials')->where('serial', '357000111')->value('order_id'));
        $this->assertSame('sold', DB::table('pos_serials')->where('serial', '357000222')->value('status'));

        // إلغاء الطلب ← يرجع للمخزون، وإعادة تفعيله ← مباع مرة ثانية
        $this->postJson("/api/admin/orders/{$o['id']}/status", ['status' => 'cancelled'])->assertOk();
        $this->assertSame('in_stock', DB::table('pos_serials')->where('serial', '357000222')->value('status'));
        $this->postJson("/api/admin/orders/{$o['id']}/status", ['status' => 'processing'])->assertOk();
        $this->assertSame('sold', DB::table('pos_serials')->where('serial', '357000222')->value('status'));

        // رقم بدون فاتورة شراء يُسجَّل مباعاً، وحذف الطلب يحذفه ويرجّع رقم الشراء للمخزون
        $this->putJson("/api/admin/orders/{$o['id']}/serials", ['items' => [['id' => $item, 'serials' => '357000222']]])->assertOk();
        $o2 = $this->postJson('/api/admin/orders', ['name' => 'علي', 'phone' => '+96551234568', 'country' => 'KW', 'area' => 'الشامية', 'block' => '1', 'street' => '2', 'building' => '3',
            'shipping_fee' => 0, 'payment_status' => 'pending', 'status' => 'processing', 'items' => [['product_id' => $p['id'], 'variant_id' => $vid, 'name' => 'x', 'price' => 300, 'qty' => 1]]])
            ->assertCreated()->json('order');
        $this->putJson("/api/admin/orders/{$o2['id']}/serials", ['items' => [['id' => $o2['items'][0]['id'], 'serials' => '999888777']]])->assertOk();
        $this->assertSame('sold', DB::table('pos_serials')->where('serial', '999888777')->value('status'));
        $this->deleteJson("/api/admin/orders/{$o2['id']}")->assertOk();
        $this->assertFalse(DB::table('pos_serials')->where('serial', '999888777')->exists());
        $this->deleteJson("/api/admin/orders/{$o['id']}")->assertOk();
        $this->assertSame('in_stock', DB::table('pos_serials')->where('serial', '357000222')->value('status'));
    }

    public function test_product_without_warranty(): void
    {
        DB::table('products')->insert(['slug' => 'cable', 'name_ar' => 'كيبل', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(StoreProductController::data('cable')['warranty_months']);
    }
}
