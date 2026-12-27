<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Backup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** إصلاحات الفحص الأمني: الطلبات الوهمية، خروج الجلسات بعد تغيير كلمة المرور، IP الحقيقي خلف Cloudflare، رمز الكاشير، النسخة الاحتياطية، رابط التأكيد */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
    }

    private function product(string $name = 'منتج'): int
    {
        $id = DB::table('products')->insertGetId(['slug' => 'p-'.uniqid(), 'name_ar' => $name, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'S'.uniqid(), 'price' => 10, 'stock_qty' => 50, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function order(int $pid, string $phone): array
    {
        return ['token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => [['id' => "db-{$pid}", 'qty' => 1, 'price' => 10]],
            'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => 12,
            'name' => 'سالم علي', 'phone' => $phone, 'email' => 'buyer@x.com', 'governorate' => 'العاصمة', 'area' => 'الشامية',
            'block' => '1', 'street' => '2', 'house' => '3'];
    }

    private function customer(): int
    {
        return DB::table('customers')->insertGetId(['full_name' => 'عميل', 'email' => 'c@x.com', 'phone_country' => 'KW', 'phone' => '55512345',
            'password' => bcrypt('pass1234'), 'status' => 'active', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_guest_cannot_place_more_than_three_open_orders_per_phone(): void
    {
        $p = $this->product();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/orders', $this->order($p, '+96551112222'))->assertCreated();
        }
        $this->postJson('/api/orders', $this->order($p, '+96551112222'))->assertStatus(429)->assertJsonPath('error.code', 'too_many_orders');
        // رقم ثاني يطلب عادي، وبعد تأكيد طلب يرجع يقدر
        $this->postJson('/api/orders', $this->order($p, '+96551113333'))->assertCreated();
        DB::table('orders')->where('customer_phone', '+96551112222')->limit(1)->update(['status' => 'processing']);
        $this->postJson('/api/orders', $this->order($p, '+96551112222'))->assertCreated();
    }

    public function test_password_change_logs_out_other_sessions(): void
    {
        $id = $this->customer();
        $this->postJson('/api/account/login', ['email' => 'c@x.com', 'password' => 'pass1234'])->assertOk();
        $this->getJson('/api/account/me')->assertJsonPath('customer.id', $id);
        // تغيير كلمة المرور من جهاز آخر ← هذه الجلسة تخرج
        DB::table('customers')->where('id', $id)->update(['password' => bcrypt('newpass99')]);
        $this->app['auth']->forgetGuards();   // طلب جديد (كل طلب حقيقي يقرأ المستخدم من جديد)
        $this->getJson('/api/account/me')->assertJsonPath('customer', null);

        // الجهاز الذي يغيّر كلمة المرور يبقى داخلاً
        $this->postJson('/api/account/login', ['email' => 'c@x.com', 'password' => 'newpass99'])->assertOk();
        $this->putJson('/api/account/password', ['current_password' => 'newpass99', 'password' => 'other777x', 'password_confirmation' => 'other777x'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/account/me')->assertJsonPath('customer.id', $id);

        // المدير الموقوف يخرج فوراً
        $admin = Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $this->postJson('/api/admin/auth/login', ['login' => 's@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertOk();
        $this->getJson('/api/admin/auth/me')->assertOk();
        $admin->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/auth/me')->assertUnauthorized();
    }

    public function test_login_limit_uses_real_ip_behind_cloudflare(): void
    {
        Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $cf = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])->withHeaders(['CF-Connecting-IP' => $ip]);
        for ($i = 0; $i < 5; $i++) {
            $cf('1.2.3.4')->postJson('/api/admin/auth/login', ['login' => 'o@x.com', 'password' => 'bad', 'gate' => 'admin']);
        }
        $cf('1.2.3.4')->postJson('/api/admin/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertStatus(429);
        // زائر ثاني من نفس سيرفر Cloudflare غير متأثر
        $cf('5.6.7.8')->postJson('/api/admin/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertOk();
        // الرأس من خارج Cloudflare يُتجاهل (لا تزوير)
        $this->withServerVariables(['REMOTE_ADDR' => '9.9.9.9'])->withHeaders(['CF-Connecting-IP' => '1.2.3.4'])
            ->postJson('/api/admin/auth/login', ['login' => 'x@x.com', 'password' => 'bad', 'gate' => 'admin'])->assertStatus(401);
    }

    public function test_pos_pin_locks_after_five_wrong(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $api = '/api/admin/systempos';
        $this->postJson($api.'/cashiers', ['name' => 'سارة', 'pin' => '123456', 'role' => 'supervisor'])->assertOk();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($api.'/pin/login', ['pin' => '9999'])->assertStatus(422)->assertJsonPath('error.fields.pin.0', 'رمز غير صحيح.');
        }
        $this->postJson($api.'/pin/login', ['pin' => '123456'])->assertStatus(422)->assertJsonPath('error.fields.pin.0', 'محاولات خاطئة كثيرة. حاول بعد 15 دقيقة.');
    }

    public function test_backup_key_and_env_injection_blocked(): void
    {
        $this->assertTrue(Backup::validKey('base64:'.base64_encode(random_bytes(32))));
        $this->assertFalse(Backup::validKey("base64:abc\nAPP_DEBUG=true"));
        $this->assertFalse(Backup::validKey('$1 hack'));
    }

    public function test_verify_link_verifies_without_logging_in(): void
    {
        $id = $this->customer();
        $url = URL::temporarySignedRoute('customer.verify', now()->addHours(48), ['id' => $id, 'h' => sha1('c@x.com')]);
        DB::table('customers')->where('id', $id)->update(['email_verified_at' => null]);
        // تفعيل فقط بدون دخول تلقائي (طلب المالك): رسالة النجاح والعميل يسجّل دخوله بنفسه
        $this->get($url)->assertRedirect('/account?verified=1');
        $this->assertNotNull(DB::table('customers')->where('id', $id)->value('email_verified_at'));
        $this->getJson('/api/account/me')->assertJsonPath('customer', null);
        $this->get($url)->assertRedirect('/account?verified=1');
        $this->getJson('/api/account/me')->assertJsonPath('customer', null);
    }

    public function test_dollar_signs_in_text_are_not_mangled_in_page_head(): void
    {
        $p = $this->product('شاحن $0 سريع \\1');
        $slug = DB::table('products')->where('id', $p)->value('slug');
        $html = $this->get('/p/'.$slug)->assertOk()->getContent();
        $this->assertStringContainsString('شاحن $0 سريع', $html);
        $this->assertStringNotContainsString('شاحن <meta charset', $html);
    }
}
