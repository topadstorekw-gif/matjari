<?php

namespace Tests\Feature;

use App\Http\Controllers\OrderController;
use App\Models\Admin;
use App\Services\InvoicePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** شحن الطلب: طريقة الشحن (مندوب أو شركة) + رقم التتبع ورابطه في اللوحة وصفحة الطلب والتتبع والفاتورة والبريد */
class ShipmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
    }

    private function order(): object
    {
        $id = DB::table('orders')->insertGetId([
            'order_number' => (string) random_int(100000, 999999), 'status' => 'processing', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'discount' => 0, 'shipping_fee' => 2, 'total' => 12,
            'customer_name' => 'سالم علي', 'customer_email' => '', 'customer_phone' => '+96551234567', 'shipping_country' => 'KW',
            'shipping_address' => json_encode(['country_name' => 'الكويت'], JSON_UNESCAPED_UNICODE),
            'created_at' => now()->subHour(), 'updated_at' => now(),
        ]);
        DB::table('order_items')->insert(['order_id' => $id, 'name_ar' => 'سماعة', 'sku' => 'S1', 'unit_price' => 5, 'qty' => 2, 'line_total' => 10]);

        return DB::table('orders')->find($id);
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_ship_with_carrier_and_tracking(): void
    {
        $o = $this->order();
        $this->actingAs($this->admin(), 'admin');
        $base = "/api/admin/orders/{$o->id}";
        $this->getJson($base)->assertOk()->assertJsonPath('order.shipment', null)->assertJsonPath('order.carriers.1.code', 'dhl');

        // أخطاء
        $this->postJson("$base/status", ['status' => 'shipped', 'shipment' => ['carrier' => 'ups']])->assertStatus(422)->assertJsonPath('error.fields', fn ($f) => isset($f['shipment.carrier']));
        $this->postJson("$base/status", ['status' => 'shipped', 'shipment' => ['carrier' => 'dhl']])->assertStatus(422)->assertJsonPath('error.fields', fn ($f) => isset($f['shipment.number']));
        $this->postJson("$base/status", ['status' => 'shipped', 'shipment' => ['carrier' => 'dhl', 'number' => '<script>']])->assertStatus(422);
        $this->postJson("$base/status", ['status' => 'shipped', 'shipment' => ['carrier' => 'dhl', 'number' => '123', 'url' => 'javascript:alert(1)']])->assertStatus(422);
        $this->postJson("$base/status", ['status' => 'shipped', 'shipment' => ['carrier' => 'other', 'number' => '9']])->assertStatus(422)->assertJsonPath('error.fields', fn ($f) => isset($f['shipment.name']));
        $this->assertSame('processing', DB::table('orders')->where('id', $o->id)->value('status'));

        // الشحن مع DHL: رابط التتبع يُنشأ تلقائياً
        $r = $this->postJson("$base/status", ['status' => 'shipped', 'shipment' => ['carrier' => 'dhl', 'number' => 'JD0146 0001']])->assertOk();
        $r->assertJsonPath('order.status', 'shipped')->assertJsonPath('order.shipment.carrier_name', 'DHL')
            ->assertJsonPath('order.shipment.tracking_url', 'https://www.dhl.com/global-en/home/tracking/tracking-express.html?submit=1&tracking-id=JD0146%200001');
        $this->assertNotNull(DB::table('orders')->where('id', $o->id)->value('shipped_at'));

        // تعديل لاحق: شركة أخرى برابط يدوي
        $this->putJson("$base/shipment", ['shipment' => ['carrier' => 'other', 'name' => 'شركة النقل السريع', 'number' => 'AB-12', 'url' => 'https://track.example.com/AB-12']])
            ->assertOk()->assertJsonPath('order.shipment.carrier_name', 'شركة النقل السريع')->assertJsonPath('order.shipment.tracking_url', 'https://track.example.com/AB-12');
        // المندوب: بدون رقم
        $this->putJson("$base/shipment", ['shipment' => ['carrier' => 'courier']])->assertOk()->assertJsonPath('order.shipment.is_courier', true)->assertJsonPath('order.shipment.tracking_url', null);
        // أرامكس
        $this->putJson("$base/shipment", ['shipment' => ['carrier' => 'aramex', 'number' => '4471234567']])->assertOk();

        // العميل: صفحة الطلب (صفحة «تم الطلب بنجاح») والتتبع والفاتورة
        $o = DB::table('orders')->find($o->id);
        $k = OrderController::key($o);
        $this->getJson("/api/orders/view?n={$o->order_number}&k={$k}")->assertOk()
            ->assertJsonPath('order.shipment.carrier_name', 'أرامكس')->assertJsonPath('order.shipment.tracking_number', '4471234567')
            ->assertJsonPath('order.shipment.tracking_url', 'https://www.aramex.com/track/results?mode=0&ShipmentNumber=4471234567');
        auth('admin')->logout();
        $this->postJson('/api/track-order/lookup', ['order' => $o->order_number, 'contact' => '51234567'])->assertOk()
            ->assertJsonPath('orders.0.shipment.tracking_number', '4471234567');
        $html = InvoicePdf::html(app(OrderController::class)->present($o));
        $this->assertStringContainsString('4471234567', $html);
        $this->assertStringContainsString('أرامكس', $html);

        // البريد: رقم ورابط التتبع
        $mail = (new \App\Mail\OrderEmail(app(OrderController::class)->present($o), 'status', 'https://x/order'))->render();
        $this->assertStringContainsString('تتبع الشحنة', $mail);
        $this->assertStringContainsString('ShipmentNumber=4471234567', $mail);

        // حذف معلومات الشحن
        $this->actingAs(Admin::first(), 'admin');
        $this->putJson("$base/shipment", ['shipment' => null])->assertOk()->assertJsonPath('order.shipment', null);
    }

    public function test_staff_permissions_follow_status_route(): void
    {
        $o = $this->order();
        $this->putJson("/api/admin/orders/{$o->id}/shipment", ['shipment' => ['carrier' => 'courier']])->assertUnauthorized();
    }
}
