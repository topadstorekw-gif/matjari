<?php

namespace Tests\Feature;

use App\Http\Controllers\OrderController;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeliveryFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $status, string $number = '600001'): object
    {
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $id = DB::table('orders')->insertGetId([
            'order_number' => $number, 'status' => $status, 'payment_status' => 'paid', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 5, 'total' => 5, 'customer_name' => 'سالم', 'customer_email' => 'f@x.com', 'customer_phone' => '+96551234560', 'shipping_country' => 'KW',
            'shipping_address' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('orders')->find($id);
    }

    private function rate(object $o, array $data)
    {
        return $this->postJson('/api/orders/delivery-feedback', ['n' => $o->order_number, 'k' => OrderController::key($o)] + $data);
    }

    public function test_customer_rates_delivery_once_after_completion(): void
    {
        $open = $this->order('shipped', '600002');
        $this->rate($open, ['rating' => 3])->assertStatus(422)->assertJsonPath('error.code', 'cannot_rate');

        $o = $this->order('completed');
        $this->getJson('/api/orders/view?n='.$o->order_number.'&k='.OrderController::key($o))->assertOk()
            ->assertJsonPath('order.delivery_feedback.can', true)->assertJsonPath('order.delivery_feedback.rating', null);
        $this->rate($o, ['rating' => 5])->assertStatus(422);
        $this->postJson('/api/orders/delivery-feedback', ['n' => $o->order_number, 'k' => 'wrong', 'rating' => 3])->assertNotFound();

        $this->rate($o, ['rating' => 1, 'note' => ' المندوب تأخر <b>ساعتين</b> '])->assertOk()
            ->assertJsonPath('order.delivery_feedback.rating', 1)->assertJsonPath('order.delivery_feedback.can', false)
            ->assertJsonPath('order.delivery_feedback.note', 'المندوب تأخر ساعتين');
        $this->rate($o, ['rating' => 3])->assertStatus(422);   // مرة واحدة
        $this->assertSame(1, (int) DB::table('orders')->where('id', $o->id)->value('delivery_rating'));

        // اللوحة: صفحة الطلب + ملخص آخر 30 يوماً
        $a = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($a, 'admin')->getJson('/api/admin/orders/'.$o->id)->assertOk()->assertJsonPath('order.delivery_feedback.label', 'سيئة');
        $this->actingAs($a, 'admin')->getJson('/api/admin/orders')->assertOk()
            ->assertJsonPath('delivery_feedback.total', 1)->assertJsonPath('delivery_feedback.1', 1)->assertJsonPath('delivery_feedback.3', 0);
    }
}
