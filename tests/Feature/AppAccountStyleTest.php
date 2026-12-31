<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** شكل صفحة «حسابي» في التطبيق (app_control.account_style): من لوحة التحكم إلى settings/public */
class AppAccountStyleTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_changes_account_page_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $public = fn () => $this->getJson('/api/settings/public')->assertOk()->json('app.account_style');

        $this->assertSame(0, $public());                                       // قبل أي اختيار: الشكل الحالي
        foreach (Settings::ACCOUNT_STYLES as $style) {
            $this->putJson('/api/admin/app-manage/look', ['account_style' => $style])->assertOk()
                ->assertJsonPath('control.account_style', $style)->assertJsonPath('message', 'تم تغيير شكل صفحة «حسابي» في التطبيق.');
            $this->assertSame($style, $public());
            $this->assertFileExists(public_path("images/aacc/$style.webp"));  // صورته في لوحة التحكم
        }
        // رقم غير معتمد: لا يتغير شيء
        foreach ([7, 12, -1, 'x'] as $bad) {
            $this->putJson('/api/admin/app-manage/look', ['account_style' => $bad])->assertStatus(422);
        }
        $this->assertSame(6, $public());

        // تغيير شكل آخر لا يمس صفحة حسابي، والعكس
        $this->putJson('/api/admin/app-manage/look', ['nav_style' => 2])->assertOk();
        $this->assertSame(6, $public());
        $this->putJson('/api/admin/app-manage/look', ['account_style' => 0])->assertOk()->assertJsonPath('control.nav_style', 2);

        // قيمة قديمة أو تالفة في القاعدة = الحالي
        app(Settings::class)->set('app_control', ['account_style' => 9]);
        $this->assertSame(0, $public());
    }

    /** طلبات الحساب: الدفع ومراحل الطلب ومنتجاته (تعرضها أشكال «حسابي»)، وللعميل نفسه فقط */
    public function test_account_orders_have_payment_history_and_lines(): void
    {
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $mk = fn (string $mail) => \App\Models\Customer::create(['full_name' => 'م', 'email' => $mail, 'password' => bcrypt('x12345678'), 'phone' => str_pad((string) crc32($mail), 8, '5'), 'phone_country' => 'KW']);
        $me = $mk('a@x.com');
        $other = $mk('b@x.com');
        $order = function ($c, string $n) {
            $id = DB::table('orders')->insertGetId([
                'order_number' => $n, 'customer_id' => $c->id, 'customer_name' => 'م', 'customer_email' => 'a@x.com', 'customer_phone' => '50000000', 'shipping_country' => 'KW',
                'shipping_address' => '{}', 'status' => 'shipped', 'payment_method' => 'knet', 'payment_status' => 'paid',
                'subtotal' => 10, 'discount' => 0, 'shipping_fee' => 1, 'total' => 11, 'currency_code' => 'KWD', 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (['كيبل', 'شاحن'] as $x) {
                DB::table('order_items')->insert(['order_id' => $id, 'name_ar' => $x, 'variant_ar' => 'أسود', 'sku' => 'S', 'unit_price' => 5, 'qty' => 1, 'line_total' => 5]);
            }
            foreach (['new', 'processing', 'shipped'] as $k => $st) {
                DB::table('order_status_history')->insert(['order_id' => $id, 'to_status' => $st, 'created_at' => now()->addMinutes($k)]);
            }
        };
        $order($me, 'A-1');
        $order($other, 'B-1');

        $r = $this->actingAs($me, 'customer')->getJson('/api/account/orders')->assertOk()->json('orders');
        $this->assertCount(1, $r);
        $this->assertSame(['knet', 'كي نت', 'paid', 'مدفوع'], [$r[0]['payment_method'], $r[0]['payment_label'], $r[0]['payment_status'], $r[0]['payment_status_ar']]);
        $this->assertSame(['new', 'processing', 'shipped'], array_column($r[0]['history'], 'status'));
        $this->assertSame('تم الشحن', $r[0]['history'][2]['status_ar']);
        $this->assertStringContainsString('+00:00', $r[0]['history'][0]['at']); // بمنطقته الزمنية
        $this->assertSame(['كيبل', 'شاحن'], array_column($r[0]['lines'], 'name'));
        $this->assertEquals(['variant' => 'أسود', 'qty' => 1, 'price' => 5, 'total' => 5], array_intersect_key($r[0]['lines'][0], array_flip(['variant', 'qty', 'price', 'total'])));
        $this->assertSame(2, $r[0]['count']);
        $this->assertFalse($r[0]['pickup']);
        DB::table('orders')->where('customer_id', $me->id)->update(['shipping_address' => '{"pickup":true}']);
        $this->assertTrue($this->getJson('/api/account/orders')->json('orders.0.pickup'));
    }

    /** العنوان الافتراضي يصل true/false (كان 1/0 فلا يعرفه التطبيق) */
    public function test_default_address_is_boolean(): void
    {
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $me = \App\Models\Customer::create(['full_name' => 'م', 'email' => 'a@x.com', 'password' => bcrypt('x12345678'), 'phone' => '50000000', 'phone_country' => 'KW']);
        foreach ([1, 0] as $d) {
            DB::table('customer_addresses')->insert(['customer_id' => $me->id, 'country_code' => 'KW', 'city' => 'حولي', 'area' => 'السالمية', 'street' => '1', 'building' => '2', 'is_default' => $d, 'recipient' => 'م', 'phone' => '50000000', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->assertSame([true, false], array_column($this->actingAs($me, 'customer')->getJson('/api/account/addresses')->assertOk()->json('addresses'), 'is_default'));
    }
}
