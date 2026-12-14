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

    public function test_product_without_warranty(): void
    {
        DB::table('products')->insert(['slug' => 'cable', 'name_ar' => 'كيبل', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(StoreProductController::data('cable')['warranty_months']);
    }
}
