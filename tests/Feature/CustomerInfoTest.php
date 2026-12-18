<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «معلومات العميل»: من أين سجّل + IP والدولة والمتصفح (صفحة الطلب، صفحة العميل، الحسابات المحذوفة) */
class CustomerInfoTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        app(Settings::class)->set('customer_accounts', ['email_verification' => false]);
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => $role, 'email' => $role.'@x.com', 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function register(array $headers, string $phone, string $email, array $server = []): Customer
    {
        $this->withHeaders($headers)->withServerVariables($server)->postJson('/api/account/register', ['full_name' => 'سالم', 'email' => $email, 'phone_country' => 'KW', 'phone' => $phone,
            'password' => 'Pass-1234', 'password_confirmation' => 'Pass-1234', 'terms' => true])->assertStatus(201);
        auth('customer')->logout();
        $this->flushHeaders();

        return Customer::where('email', $email)->firstOrFail();
    }

    private function order(array $over = []): int
    {
        return DB::table('orders')->insertGetId($over + [
            'order_number' => (string) random_int(100000, 999999), 'status' => 'new', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'total' => 10, 'customer_name' => 'زائر', 'customer_email' => 'g@x.com', 'customer_phone' => '+96550000009', 'shipping_country' => 'KW',
            'shipping_address' => '{}', 'client_ip' => '203.0.113.9', 'created_at' => now()->subDay(), 'updated_at' => now(),
        ]);
    }

    public function test_signup_source_ip_country_and_browser_are_saved_and_shown(): void
    {
        // الموقع من خلف Cloudflare: الدولة من CF-IPCountry
        $web = $this->register(['User-Agent' => self::CHROME, 'CF-Connecting-IP' => '198.51.100.20', 'CF-IPCountry' => 'KW'], '50000011', 'w@x.com', ['REMOTE_ADDR' => '173.245.48.5']);
        $this->assertSame('web', $web->signup_source);
        $this->assertSame('198.51.100.20', $web->signup_ip);
        // تطبيق الآيفون
        $ios = $this->register(['X-App-Platform' => 'ios', 'User-Agent' => 'Dart/3.5 (dart:io)'], '50000012', 'i@x.com');
        $this->assertSame('ios', $ios->signup_source);

        $this->actingAs($this->admin(), 'admin');
        $i = $this->getJson("/api/admin/customers/{$web->id}/info")->assertOk()->json('info');
        $this->assertSame('الموقع', $i['source_label']);
        $this->assertSame('198.51.100.20', $i['ip']);
        $this->assertSame('KW', $i['country']);
        $this->assertSame('الكويت', $i['country_name']);
        $this->assertStringContainsString('آيفون', $i['device']);
        $this->assertStringContainsString('Safari', $i['device']);
        $this->assertNull($i['approx']);
        $this->assertSame('تطبيق آيفون', $this->getJson("/api/admin/customers/{$ios->id}/info")->json('info.source_label'));

        // الموظف: من أين سجّل فقط
        $this->actingAs($this->admin('staff'), 'admin');
        $s = $this->getJson("/api/admin/customers/{$web->id}/info")->assertOk()->json('info');
        $this->assertSame('web', $s['source']);
        $this->assertArrayNotHasKey('ip', $s);
    }

    public function test_order_info_for_account_and_guest_and_old_account_is_approximate(): void
    {
        // حساب قديم (قبل الميزة): يُقدَّر من أول طلب
        $old = Customer::forceCreate(['full_name' => 'قديم', 'email' => 'o@x.com', 'phone_country' => 'KW', 'phone' => '50000013', 'password' => 'Pass-1234', 'status' => 'active']);
        $oid = $this->order(['customer_id' => $old->id, 'source' => 'android', 'client_ip' => '203.0.113.5']);
        $guest = $this->order();
        $this->actingAs($this->admin(), 'admin');

        $r = $this->getJson("/api/admin/orders/$oid/customer-info")->assertOk()->json('info');
        $this->assertSame($old->id, $r['account']['id']);
        $this->assertSame('android', $r['account']['source']);
        $this->assertSame('أول طلب', $r['account']['approx']);
        $this->assertSame('203.0.113.5', $r['account']['ip']);

        $g = $this->getJson("/api/admin/orders/$guest/customer-info")->assertOk()->json('info');
        $this->assertNull($g['account']);
        $this->assertSame('203.0.113.9', $g['order']['ip']);
    }

    public function test_deleted_account_keeps_signup_info(): void
    {
        $c = $this->register(['X-App-Platform' => 'android'], '50000014', 'd@x.com');
        $this->actingAs($c, 'customer')->deleteJson('/api/account', ['password' => 'Pass-1234', 'confirm' => 'حذف'])->assertOk();
        $d = DB::table('deleted_customers')->first();
        $this->actingAs($this->admin(), 'admin');
        $this->getJson('/api/admin/deleted-customers/'.$d->id)->assertOk()
            ->assertJsonPath('account.signup.source', 'android')->assertJsonPath('account.signup.source_label', 'تطبيق أندرويد');
    }

    public function test_login_log_records_each_login_and_platform_change(): void
    {
        // سجّل من تطبيق أندرويد ثم دخل من المتصفح
        $c = $this->register(['X-App-Platform' => 'android', 'User-Agent' => 'Dart/3.5 (dart:io)'], '50000015', 'l@x.com', ['REMOTE_ADDR' => '203.0.113.21']);
        $this->withHeaders(['User-Agent' => self::CHROME])->withServerVariables(['REMOTE_ADDR' => '203.0.113.22'])
            ->postJson('/api/account/login', ['email' => 'l@x.com', 'password' => 'Pass-1234'])->assertOk();
        auth('customer')->logout();
        $this->flushHeaders();
        $this->assertSame(2, DB::table('customer_logins')->where('customer_id', $c->id)->count());

        $this->actingAs($this->admin(), 'admin');
        $log = $this->getJson("/api/admin/customers/{$c->id}/info")->assertOk()->json('logins');
        $this->assertCount(2, $log);
        // الأحدث أولاً: دخول من الموقع بعد التسجيل من أندرويد
        $this->assertSame(['login', 'web', 'password', 'تطبيق أندرويد', true], [$log[0]['event'], $log[0]['source'], $log[0]['via'], $log[0]['changed_from'], $log[0]['new_ip']]);
        $this->assertSame('203.0.113.22', $log[0]['ip']);
        $this->assertStringContainsString('Safari', $log[0]['device']);
        $this->assertSame(['register', 'android', null], [$log[1]['event'], $log[1]['source'], $log[1]['changed_from']]);

        // صفحة الطلب فيها نفس السجل، والموظف يرى من أين ومتى فقط
        $oid = $this->order(['customer_id' => $c->id]);
        $this->assertCount(2, $this->getJson("/api/admin/orders/$oid/customer-info")->assertOk()->json('logins'));
        $this->actingAs($this->admin('staff'), 'admin');
        $s = $this->getJson("/api/admin/customers/{$c->id}/info")->json('logins');
        $this->assertSame('web', $s[0]['source']);
        $this->assertArrayNotHasKey('ip', $s[0]);

        // بعد حذف الحساب: السجل محفوظ في الأرشيف
        $this->actingAs($c->fresh(), 'customer')->deleteJson('/api/account', ['password' => 'Pass-1234', 'confirm' => 'حذف'])->assertOk();
        $this->assertSame(0, DB::table('customer_logins')->where('customer_id', $c->id)->count());
        $d = DB::table('deleted_customers')->first();
        $this->actingAs($this->admin('manager'), 'admin');
        $a = $this->getJson('/api/admin/deleted-customers/'.$d->id)->assertOk()->json('account.logins');
        $this->assertCount(2, $a);
        $this->assertSame('تطبيق أندرويد', $a[0]['changed_from']);
    }
}
