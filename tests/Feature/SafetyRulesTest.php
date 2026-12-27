<?php

namespace Tests\Feature;

use App\Http\Controllers\OrderController;
use App\Http\Middleware\PosDeviceLock;
use App\Http\Middleware\PosRemember;
use App\Mail\OrderEmail;
use App\Mail\StoreEmail;
use App\Models\Admin;
use App\Models\Customer;
use App\Services\CodeQuota;
use App\Services\OrderNotifier;
use App\Services\Settings;
use App\Services\SiteUrl;
use App\Services\Systempos\PinGuard;
use App\Services\Systempos\PosConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** قواعد الحماية: تتبع الطلب، عنوان المتجر في الرسائل، إعدادات البريد وواتساب، رموز الكاشير، حساب العميل وحدود الطلبات */
class SafetyRulesTest extends TestCase
{
    use RefreshDatabase;

    private const POS = '/api/admin/systempos';

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        app(Settings::class)->set('mail', ['host' => 'smtp.test', 'from_address' => 'shop@x.com']);
        Mail::fake();
    }

    private function admin(string $role = 'owner', string $login = 'boss'): Admin
    {
        return Admin::create(['name' => $role, 'email' => $login.'@x.com', 'username' => $login, 'password' => 'Pass-1234', 'role' => $role, 'is_active' => true]);
    }

    private function customer(array $over = []): Customer
    {
        return Customer::forceCreate($over + ['full_name' => 'سالم أحمد', 'email' => 'c@x.com', 'phone_country' => 'KW', 'phone' => '50000001',
            'password' => 'Pass-1234', 'email_verified_at' => now(), 'phone_verified_at' => now(), 'status' => 'active']);
    }

    private function order(array $over = []): object
    {
        $id = DB::table('orders')->insertGetId($over + [
            'order_number' => (string) random_int(100000, 999999), 'status' => 'new', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'discount' => 0, 'shipping_fee' => 2, 'total' => 12, 'customer_name' => 'سالم علي', 'customer_email' => 'buyer@x.com',
            'customer_phone' => '+96551234567', 'shipping_country' => 'KW', 'shipping_address' => json_encode(['country_name' => 'الكويت'], JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('orders')->find($id);
    }

    private function whatsapp(): void
    {
        app(Settings::class)->set('notifications', ['whatsapp_enabled' => true, 'provider' => 'evolution', 'evo_url' => 'http://127.0.0.1:8080', 'evo_key' => Crypt::encryptString('k'), 'evo_instance' => 'topad']);
        Http::fake(function ($req) {
            if (isset($req->data()['text'])) {
                $this->sent[] = $req->data();
            }

            return Http::response(['key' => ['id' => '1']], 201);
        });
    }

    private function code(): string
    {
        preg_match('/\*(\d{6})\*/', end($this->sent)['text'], $m);

        return $m[1];
    }

    private function ip(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    private function lastLink(string $to): string
    {
        $url = '';
        Mail::assertSent(StoreEmail::class, function (StoreEmail $m) use (&$url, $to) {
            if ($m->hasTo($to)) {
                $url = (string) $m->buttonUrl;
            }

            return $m->hasTo($to);
        });

        return $url;
    }

    /** متصفح جديد: بدون جلسة */
    private function endSession(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();
        $this->defaultCookies = [];
    }

    // ===== 1) تتبع الطلب =====

    public function test_track_page_needs_the_real_order_number(): void
    {
        $o = $this->order();
        $old = 'M-'.($o->id + 1000);
        $a = $this->postJson('/api/track-order/lookup', ['order' => $old, 'contact' => '51234567'])->assertStatus(422)->json();
        $b = $this->postJson('/api/track-order/lookup', ['order' => 'm99999', 'contact' => '51234567'])->assertStatus(422)->json();
        $this->assertSame($a, $b);   // نفس الرد سواء وُجد الطلب أو لا
        $this->postJson('/api/track-order/lookup', ['order' => '#'.$o->order_number, 'contact' => '51234567'])->assertOk();

        // رابط قديم مرسل للعميل (فيه المفتاح) يبقى يعمل
        $this->getJson("/api/orders/view?n={$old}&k=".OrderController::key($o))->assertOk();
    }

    /** رابط قديم برقم M-… بعد 24 ساعة: صفحة الطلب تطلب الجوال بنفس الرقم القديم، ويفتح */
    public function test_old_private_link_still_opens_after_the_identity_check(): void
    {
        $o = $this->order(['created_at' => now()->subDays(20)]);
        $other = $this->order(['created_at' => now()->subDays(20)]);
        $old = 'M-'.($o->id + 1000);
        $link = "/api/orders/view?n={$old}&k=".OrderController::key($o);
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('s', 40));   // نفس المتصفح
        $this->postJson('/api/track-order/lookup', ['order' => $old, 'contact' => '51234567'])->assertStatus(422);
        $this->getJson("/api/orders/view?n={$old}&k=wrong")->assertNotFound();
        $this->postJson('/api/track-order/lookup', ['order' => $old, 'contact' => '51234567'])->assertStatus(422);   // مفتاح خاطئ لا يفتح شيئاً
        $this->getJson($link)->assertForbidden()->assertJsonPath('error.code', 'order_link_expired');
        $this->withCookie(config('session.cookie'), str_repeat('z', 40))->postJson('/api/track-order/lookup', ['order' => $old, 'contact' => '51234567'])->assertStatus(422);   // متصفح آخر
        $this->withCookie(config('session.cookie'), str_repeat('s', 40));
        $this->postJson('/api/track-order/lookup', ['order' => $old, 'contact' => '60000009'])->assertNotFound();
        $this->postJson('/api/track-order/lookup', ['order' => 'M-'.($other->id + 1000), 'contact' => '51234567'])->assertStatus(422);
        $this->postJson('/api/track-order/lookup', ['order' => $old, 'contact' => '51234567'])->assertOk();
        $this->getJson($link)->assertOk();
    }

    public function test_track_page_limits_tries_per_contact_from_any_network(): void
    {
        $o = $this->order();
        for ($i = 0; $i < 20; $i++) {
            $this->ip('10.0.'.$i.'.1')->postJson('/api/track-order/lookup', ['order' => (string) (100 + $i), 'contact' => $i % 2 ? '51234567' : '+96551234567'])->assertNotFound();
        }
        $this->ip('10.9.9.9')->postJson('/api/track-order/lookup', ['order' => $o->order_number, 'contact' => '51234567'])->assertStatus(429);
        // عميل آخر، ونفس العميل بالرمز: عادي
        $x = $this->order(['customer_phone' => '+96560000009']);
        $this->ip('10.9.9.9')->postJson('/api/track-order/lookup', ['order' => $x->order_number, 'contact' => '60000009'])->assertOk();
        $this->ip('10.9.9.9')->postJson('/api/track-order/send', ['contact' => 'buyer@x.com'])->assertOk();
        $this->travel(25)->hours();
        $this->ip('10.9.9.9')->postJson('/api/track-order/lookup', ['order' => $o->order_number, 'contact' => '51234567'])->assertOk();
    }

    // ===== 2) عنوان المتجر داخل الرسائل =====

    public function test_messages_always_use_the_store_address(): void
    {
        $owner = $this->admin();
        $this->actingAs($owner, 'admin')->getJson('https://www.shop-x.com/api/admin/auth/me')->assertOk();
        $this->assertSame('https://www.shop-x.com', app(Settings::class)->get('site_url')['root']);
        $this->endSession();

        // طلب وصل بعنوان آخر: الرابط على عنوان المتجر، ويفتح ويعمل
        $this->postJson('http://other-y.com/api/admin/auth/forgot', ['email' => 'boss@x.com', 'gate' => 'admin'])->assertOk();
        $url = $this->lastLink('boss@x.com');
        $this->assertStringStartsWith('https://www.shop-x.com/admin/reset/', $url);
        $this->get($url)->assertRedirect('https://www.shop-x.com/admin?reset=1');

        $this->customer();
        $this->postJson('http://other-y.com/api/account/forgot', ['email' => 'c@x.com'])->assertOk();
        $url = $this->lastLink('c@x.com');
        $this->assertStringStartsWith('https://www.shop-x.com/account/reset/', $url);
        $this->assertStringStartsWith('http://other-y.com', url('/'));   // صفحات الموقع نفسها بدون تغيير
        $this->get($url)->assertRedirect('https://www.shop-x.com/account?reset=1');
    }

    public function test_store_address_is_learned_only_from_the_owner_on_a_real_domain(): void
    {
        $root = fn () => app(Settings::class)->get('site_url')['root'] ?? null;
        $this->actingAs($this->admin('manager', 'm'), 'admin')->getJson('https://other-y.com/api/admin/auth/me')->assertOk();
        $this->assertNull($root());
        $owner = $this->admin();
        $this->actingAs($owner, 'admin')->getJson('http://10.1.2.3/api/admin/auth/me')->assertOk();
        $this->actingAs($owner, 'admin')->getJson('http://localhost/api/admin/auth/me')->assertOk();
        $this->assertNull($root());

        // قبل أن يُعرف: العنوان الحالي كما كان
        $this->endSession();
        $this->postJson('https://shop-x.com/api/admin/auth/forgot', ['email' => 'boss@x.com', 'gate' => 'admin'])->assertOk();
        $this->assertStringStartsWith('https://shop-x.com/admin/reset/', $this->lastLink('boss@x.com'));

        // بـ www أو بدونها: نفس عنوان الطلب
        $this->actingAs($owner, 'admin')->getJson('https://shop-x.com/api/admin/auth/me')->assertOk();
        $this->assertSame('https://shop-x.com', $root());
        $this->endSession();
        $this->customer();
        $this->postJson('https://www.shop-x.com/api/account/forgot', ['email' => 'c@x.com'])->assertOk();
        $this->assertStringStartsWith('https://www.shop-x.com/account/reset/', $this->lastLink('c@x.com'));

        // انتقل المتجر لدومين جديد: أول دخول للمالك يحدّثه
        $this->actingAs($owner, 'admin')->getJson('https://new-z.com/api/admin/auth/me')->assertOk();
        $this->assertSame('https://new-z.com', $root());
    }

    /** نقل المتجر لدومين آخر (استعادة نسخة): المالك نسي كلمة مروره قبل أول دخول على الدومين الجديد */
    public function test_moved_store_uses_its_new_address_before_the_owner_logs_in(): void
    {
        config(['app.url' => 'https://old-shop.com']);
        $this->actingAs($this->admin(), 'admin')->getJson('https://old-shop.com/api/admin/auth/me')->assertOk();
        $this->endSession();
        config(['app.url' => 'https://new-shop.com']);
        $this->postJson('https://new-shop.com/api/admin/auth/forgot', ['email' => 'boss@x.com', 'gate' => 'admin'])->assertOk();
        $url = $this->lastLink('boss@x.com');
        $this->assertStringStartsWith('https://new-shop.com/admin/reset/', $url);
        $this->get($url)->assertRedirect('https://new-shop.com/admin?reset=1');
        $this->get('http://other-y.com/robots.txt');
        $this->assertSame('https://new-shop.com', SiteUrl::root());
    }

    public function test_order_messages_use_the_store_address(): void
    {
        app(Settings::class)->set('site_url', ['root' => 'https://shop-x.com']);
        $this->whatsapp();
        $o = $this->order();
        $this->get('http://other-y.com/robots.txt');   // آخر طلب جاء بعنوان آخر
        $this->assertSame('https://shop-x.com', SiteUrl::root());
        app(OrderNotifier::class)->send($o->id, 'placed');
        Mail::assertSent(OrderEmail::class, fn (OrderEmail $m) => str_starts_with($m->viewUrl, 'https://shop-x.com/order?n='));
        $this->assertStringContainsString('https://shop-x.com/order?n=', implode("\n", array_column($this->sent, 'text')));
        $this->assertStringNotContainsString('other-y.com', implode("\n", array_column($this->sent, 'text')));
        // داخل الرسالة نفسها: الشعار ورابط المتجر أيضاً
        Mail::assertSent(OrderEmail::class, function (OrderEmail $m) {
            $html = $m->render();

            return str_contains($html, 'https://shop-x.com') && ! str_contains($html, 'other-y.com');
        });
        $this->customer();
        $this->postJson('http://other-y.com/api/account/forgot', ['email' => 'c@x.com'])->assertOk();
        Mail::assertSent(StoreEmail::class, fn (StoreEmail $m) => ! str_contains($m->render(), 'other-y.com'));
    }

    public function test_return_and_receipt_messages_use_the_store_address(): void
    {
        app(Settings::class)->set('site_url', ['root' => 'https://shop-x.com']);
        $this->whatsapp();
        $this->actingAs($this->admin(), 'admin');
        $id = DB::table('pos_sales')->insertGetId(['number' => 'S-1', 'status' => 'completed', 'kind' => 'sale', 'subtotal' => 10, 'total' => 10, 'paid' => 10,
            'receipt_key' => str_repeat('a', 24), 'customer_phone' => '+96551234567', 'created_at' => now(), 'updated_at' => now()]);
        $u = 'http://other-y.com'.self::POS."/sales/{$id}";
        $this->postJson($u.'/whatsapp', ['pdf' => false])->assertOk();
        $this->postJson($u.'/thanks', ['amount' => 5, 'pdf' => true])->assertOk();
        $texts = implode("\n", array_column($this->sent, 'text'));
        $this->assertStringContainsString('https://shop-x.com/r/'.str_repeat('a', 24), $texts);
        $this->assertStringNotContainsString('other-y.com', $texts);
        // الشاشة نفسها تطبع من عنوانها الحالي
        $this->getJson($u)->assertOk()->assertJsonPath('sale.receipt_url', 'http://other-y.com/r/'.str_repeat('a', 24));

        $o = $this->order(['status' => 'completed']);
        $rid = DB::table('return_requests')->insertGetId(['order_id' => $o->id, 'type' => 'return', 'reason' => 'x', 'status' => 'pending', 'items' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        $this->putJson('http://other-y.com/api/admin/returns/'.$rid, ['status' => 'approved', 'notify' => true])->assertSuccessful();
        Mail::assertSent(StoreEmail::class, fn (StoreEmail $m) => str_starts_with((string) $m->buttonUrl, 'https://shop-x.com/order?n=') && ! str_contains($m->render(), 'other-y.com'));
    }

    public function test_cashier_device_does_not_set_the_store_address(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->getJson('https://shop-x.com/api/admin/auth/me')->assertOk();
        $this->cashiers();
        $this->pin('1234');
        $this->getJson('https://other-y.com/api/admin/auth/me')->assertOk()->assertJsonPath('pos_device', true);
        $this->assertSame('https://shop-x.com', app(Settings::class)->get('site_url')['root']);
    }

    // ===== 3) إعدادات البريد وواتساب =====

    private function settingsBody(array $mail): array
    {
        $all = $this->getJson('/api/admin/settings')->assertOk()->json();

        return ['store' => ['name_ar' => 'متجر جديد'], 'customer_accounts' => $all['customer_accounts'], 'mail' => $mail + $all['mail']];
    }

    public function test_mail_connection_needs_owner_and_password(): void
    {
        $m = $this->admin('manager', 'm');
        $o = $this->admin();
        $this->actingAs($m, 'admin');
        // المدير يحفظ باقي الإعدادات (واسم المرسل) عادي مع نفس بيانات البريد
        $this->putJson('/api/admin/settings', $this->settingsBody(['from_name' => 'توباد']))->assertOk();
        $this->assertSame('توباد', app(Settings::class)->get('mail')['from_name']);
        $this->assertSame('متجر جديد', app(Settings::class)->get('store')['name_ar']);
        foreach ([['host' => 'smtp.other.com'], ['password' => 'x'], ['from_address' => ''], ['port' => 25], ['username' => 'u'], ['encryption' => 'none'], ['host' => '']] as $chg) {
            $this->putJson('/api/admin/settings', ['current_password' => 'Pass-1234'] + $this->settingsBody($chg))->assertForbidden()->assertJsonPath('error.code', 'owner_only');
        }

        $this->actingAs($o, 'admin');
        $body = $this->settingsBody(['host' => 'smtp.other.com', 'password' => 'new-secret']);
        $body['store']['name_ar'] = 'اسم آخر';
        $this->putJson('/api/admin/settings', $body)->assertStatus(422)->assertJsonPath('error.code', 'password_required');
        $this->putJson('/api/admin/settings', $body + ['current_password' => 'nope'])->assertStatus(422)->assertJsonPath('error.code', 'password_wrong');
        $this->assertSame('smtp.test', app(Settings::class)->get('mail')['host']);
        $this->assertSame('متجر جديد', app(Settings::class)->get('store')['name_ar']);   // لا يُحفظ نصف الإعدادات
        $r = $this->putJson('/api/admin/settings', $body + ['current_password' => 'Pass-1234'])->assertOk();
        $this->assertStringNotContainsString('new-secret', $r->getContent());
        $this->assertSame('smtp.other.com', app(Settings::class)->get('mail')['host']);
        $this->assertStringNotContainsString('Pass-1234', (string) DB::table('audit_log')->pluck('details')->implode(' '));

        for ($i = 0; $i < 5; $i++) {
            $this->putJson('/api/admin/settings', $this->settingsBody(['host' => 'a.b']) + ['current_password' => 'nope'])->assertStatus(422);
        }
        $this->putJson('/api/admin/settings', $this->settingsBody(['host' => 'a.b']) + ['current_password' => 'Pass-1234'])->assertStatus(429);
        $this->putJson('/api/admin/settings', $this->settingsBody([]))->assertOk();   // بدون تغيير البريد
    }

    public function test_whatsapp_connection_needs_owner_and_password(): void
    {
        $this->whatsapp();
        $m = $this->admin('manager', 'm');
        $o = $this->admin();
        $cfg = fn () => $this->getJson('/api/admin/notifications')->json('notifications');
        $url = '/api/admin/notifications';
        $this->actingAs($m, 'admin');
        $this->putJson($url, array_merge($cfg(), ['merchant_push' => false, 'evo_url' => 'http://127.0.0.1:8080/']))->assertOk();   // باقي الإشعارات
        $this->assertFalse(app(Settings::class)->get('notifications')['merchant_push']);
        foreach ([['evo_url' => 'http://9.9.9.9'], ['evo_key' => 'z'], ['evo_instance' => 'zz'], ['provider' => 'ultramsg'], ['meta_token' => 't'], ['ultramsg_instance' => 'i1']] as $chg) {
            $this->putJson($url, array_merge($cfg(), $chg, ['current_password' => 'Pass-1234']))->assertForbidden()->assertJsonPath('error.code', 'owner_only');
        }
        $this->postJson($url.'/evolution/connect', ['current_password' => 'Pass-1234'])->assertForbidden();
        $this->postJson($url.'/evolution/logout', ['current_password' => 'Pass-1234'])->assertForbidden();

        $this->actingAs($o, 'admin');
        $this->putJson($url, array_merge($cfg(), ['evo_url' => 'http://9.9.9.9']))->assertStatus(422)->assertJsonPath('error.code', 'password_required');
        $this->postJson($url.'/evolution/connect')->assertStatus(422)->assertJsonPath('error.code', 'password_required');
        $this->postJson($url.'/evolution/logout', ['current_password' => 'nope'])->assertStatus(422)->assertJsonPath('error.code', 'password_wrong');
        $this->assertSame('http://127.0.0.1:8080', app(Settings::class)->get('notifications')['evo_url']);
        $this->putJson($url, array_merge($cfg(), ['evo_url' => 'http://9.9.9.9', 'current_password' => 'Pass-1234']))->assertOk();
        $this->assertSame('http://9.9.9.9', app(Settings::class)->get('notifications')['evo_url']);
        $this->assertArrayNotHasKey('current_password', app(Settings::class)->get('notifications'));
    }

    // ===== 4) رموز الكاشير =====

    private function cashiers(): void
    {
        $this->postJson(self::POS.'/cashiers', ['name' => 'سارة', 'pin' => '1234', 'role' => 'cashier'])->assertOk();
        $this->postJson(self::POS.'/cashiers', ['name' => 'خالد', 'pin' => '222222', 'role' => 'supervisor'])->assertOk();
        $this->postJson(self::POS.'/cashiers', ['name' => 'مدير', 'pin' => '333333', 'role' => 'manager'])->assertOk();
        PosConfig::set(['pin' => ['required' => true]]);
    }

    private function pin(string $pin): array
    {
        return ['X-POS-User' => $this->postJson(self::POS.'/pin/login', ['pin' => $pin])->assertOk()->json('token')];
    }

    public function test_supervisor_cannot_open_cashiers_or_save_settings(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->cashiers();
        $h = $this->pin('222222');
        $this->getJson(self::POS.'/cashiers', $h)->assertForbidden();
        $this->postJson(self::POS.'/cashiers', ['name' => 'أنا', 'pin' => '999999', 'role' => 'manager'], $h)->assertForbidden();
        $this->postJson(self::POS.'/%63ashiers', ['name' => 'أنا', 'pin' => '999999', 'role' => 'manager'], $h)->assertForbidden();
        $this->putJson(self::POS.'/settings', ['pin' => ['required' => false]], $h)->assertForbidden();
        $this->putJson(self::POS.'/setting%73', ['pin' => ['required' => false]], $h)->assertForbidden();
        $this->assertTrue(PosConfig::get()['pin']['required']);
        $this->assertSame(3, DB::table('pos_users')->count());
        $this->getJson(self::POS.'/sell/boot', $h)->assertOk();
        // المدير برمزه كما كان
        $h = $this->pin('333333');
        $this->getJson(self::POS.'/cashiers', $h)->assertOk();
        $this->putJson(self::POS.'/settings', ['returns' => ['days' => 10]], $h)->assertOk();
    }

    public function test_delete_stays_blocked_whatever_the_path_spelling(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->cashiers();
        $cid = DB::table('pos_customers')->insertGetId(['name' => 'عميل', 'phone' => '+96550000001', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['1234', '222222'] as $pin) {
            $h = $this->pin($pin);
            foreach (['bulk-delete', 'bulk-delet%65', '%62ulk-delete'] as $p) {
                $this->postJson(self::POS.'/customers/'.$p, ['ids' => [$cid]], $h)->assertForbidden()->assertJsonPath('error.code', 'pin_no_delete');
            }
            // جهاز الكاشير: مكتبة الصور عرض ورفع فقط
            $this->getJson('/api/admin/media')->assertOk();
            $this->postJson('/api/admin/media/bulk', ['action' => 'delete', 'ids' => [1]])->assertForbidden()->assertJsonPath('error.code', 'pos_device');
            $this->postJson('/api/admin/media/folders', ['name' => 'x'])->assertForbidden();
            $this->getJson('/api/admin/order%73')->assertForbidden();
        }
        $this->assertTrue(DB::table('pos_customers')->where('id', $cid)->exists());
    }

    public function test_strong_pins_are_six_digits_and_raising_a_role_needs_a_new_pin(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $save = fn (array $d) => $this->postJson(self::POS.'/cashiers', $d);
        $save(['name' => 'خالد', 'pin' => '5678', 'role' => 'supervisor'])->assertStatus(422)->assertJsonPath('error.fields.pin.0', 'رمز المشرف والمدير 6 أرقام.');
        $id = $save(['name' => 'سارة', 'pin' => '1234', 'role' => 'cashier'])->assertOk()->json('id');
        $save(['id' => $id, 'name' => 'سارة', 'role' => 'supervisor'])->assertStatus(422);
        $save(['id' => $id, 'name' => 'سارة', 'role' => 'supervisor', 'pin' => '123456'])->assertOk();
        $save(['id' => $id, 'name' => 'سارة ٢', 'role' => 'supervisor'])->assertOk();   // تعديل الاسم فقط
        $save(['id' => $id, 'name' => 'سارة', 'role' => 'manager'])->assertStatus(422);
        $save(['id' => $id, 'name' => 'سارة', 'role' => 'cashier'])->assertOk();
        // رمز مشرف قديم من 4 أرقام يبقى يعمل ويُعدَّل اسمه
        $old = DB::table('pos_users')->insertGetId(['name' => 'قديم', 'pin_hash' => Hash::make('4444'), 'role' => 'supervisor', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->pin('4444');
        $save(['id' => $old, 'name' => 'قديم ٢', 'role' => 'supervisor'])->assertOk();
    }

    public function test_many_wrong_pins_in_a_day_pause_strong_pins_only(): void
    {
        $owner = $this->admin();
        $staff = $this->admin('manager', 'shop');
        $this->actingAs($owner, 'admin');
        $this->cashiers();
        $this->actingAs($staff, 'admin');
        for ($i = 1; $i <= PinGuard::LIMIT; $i++) {
            $this->postJson(self::POS.'/pin/login', ['pin' => '9999'])->assertStatus(422);
            if ($i % 4 === 0) {
                $this->pin('1234');   // رمز صحيح لا يصفّر العدّاد اليومي
                $this->travel(16)->minutes();
            }
        }
        $this->travel(16)->minutes();
        foreach (['222222', '333333'] as $pin) {
            $this->postJson(self::POS.'/pin/login', ['pin' => $pin])->assertStatus(422)->assertJsonPath('error.fields.pin.0', 'رمز غير صحيح.');
        }
        $this->pin('1234');   // الكاشير يكمل البيع
        $this->assertSame(1, DB::table('pos_activity')->where('action', 'alert.pin')->count());

        // دخول المالك بكلمة مروره يرجّعها
        config(['app.admin_otp' => false]);
        $this->endSession();
        $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'Pass-1234', 'gate' => 'admin'])->assertOk()->assertJsonPath('twoFactor', false);
        $this->endSession();
        $this->actingAs($staff, 'admin');
        $this->pin('222222');
    }

    /** جهاز المحل: دخل بـ «تذكرني»، ثم كاشير برمزه، ثم انتهت الجلسة (إغلاق المتصفح أو اليوم التالي) */
    public function test_cashier_mode_survives_the_end_of_the_session(): void
    {
        config(['app.admin_otp' => false]);
        $this->withCredentials();   // طلبات JSON ترسل الكوكي مثل المتصفح
        $owner = $this->admin();
        $this->actingAs($owner, 'admin');
        $this->cashiers();
        $this->endSession();
        $remember = Auth::guard('admin')->getRecallerName();

        $r = $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'Pass-1234', 'gate' => 'admin', 'remember' => true])->assertOk();
        $value = $r->getCookie($remember)->getValue();
        $this->assertNotEmpty($value);
        Cookie::flushQueuedCookies();

        // دخول الكاشير ينقل «تذكرني» إلى كوكي وضع الكاشير
        $r = $this->withCookie($remember, $value)->postJson(self::POS.'/pin/login', ['pin' => '1234'])->assertOk()->assertJsonPath('pos_device', true);
        $r->assertCookieExpired($remember)->assertCookie(PosRemember::COOKIE, $value);
        $this->assertTrue($r->getCookie(PosRemember::COOKIE)->isHttpOnly());

        // انتهت الجلسة: الجهاز يرجع داخلاً لكن في وضع الكاشير
        $this->endSession();
        $this->withCookie(PosRemember::COOKIE, $value);
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('admin.username', 'boss')->assertJsonPath('pos_device', true);
        $this->getJson('/api/admin/orders')->assertForbidden()->assertJsonPath('error.code', 'pos_device');
        $this->getJson(self::POS.'/pin/status')->assertOk();

        // لا يوجد كاشير نشط مؤقتاً (تبديل موظف) عند انتهاء الجلسة: يبقى جهاز كاشير بعد إضافة الجديد
        DB::table('pos_users')->update(['is_active' => false]);
        $this->endSession();
        $this->withCookie(PosRemember::COOKIE, $value);
        $this->getJson('/api/admin/auth/me')->assertOk()->assertCookieMissing($remember);
        DB::table('pos_users')->update(['is_active' => true]);
        $this->getJson('/api/admin/orders')->assertForbidden()->assertJsonPath('error.code', 'pos_device');

        // رمز المدير يرجّع الجهاز و«تذكرني» كما كان
        $r = $this->postJson(self::POS.'/pin/login', ['pin' => '333333'])->assertOk()->assertJsonPath('pos_device', false);
        $r->assertCookie($remember, $value)->assertCookieExpired(PosRemember::COOKIE);
        $this->getJson('/api/admin/orders')->assertOk();

        // «تذكرني» العادي بدون كاشير: كما كان
        $this->endSession();
        $this->withCookie($remember, $value)->getJson('/api/admin/orders')->assertOk();
    }

    /** دخل الكاشير قبل تفعيل «PIN إلزامي» (أو قبل التحديث): «تذكرني» العادي ينتقل مع أول طلب */
    public function test_device_already_in_cashier_mode_moves_its_cookie(): void
    {
        config(['app.admin_otp' => false]);
        $this->withCredentials();
        $this->actingAs($this->admin(), 'admin');
        $this->cashiers();
        $this->endSession();
        $remember = Auth::guard('admin')->getRecallerName();
        $value = $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'Pass-1234', 'gate' => 'admin', 'remember' => true])->assertOk()->getCookie($remember)->getValue();
        Cookie::flushQueuedCookies();
        $this->withCookie($remember, $value);
        $this->withSession([PosDeviceLock::KEY => 'cashier']);
        $r = $this->getJson(self::POS.'/pin/status')->assertOk();
        $r->assertCookie(PosRemember::COOKIE, $value)->assertCookieExpired($remember);
        Cookie::flushQueuedCookies();
        // رمز المدير في نفس الوضع يرجّع الجهاز ولا ينقل الكوكي
        $r = $this->postJson(self::POS.'/pin/login', ['pin' => '333333'])->assertOk()->assertJsonPath('pos_device', false);
        $this->assertNull($r->getCookie(PosRemember::COOKIE, false));
        Cookie::flushQueuedCookies();

        // PIN غير إلزامي وقت الدخول: ينتقل أيضاً، وإذا انتهت الجلسة وهو غير إلزامي يرجع الجهاز طبيعياً
        PosConfig::set(['pin' => ['required' => false]]);
        $r = $this->postJson(self::POS.'/pin/login', ['pin' => '1234'])->assertOk()->assertJsonPath('pos_device', false);
        $r->assertCookie(PosRemember::COOKIE, $value);
        $this->getJson('/api/admin/orders')->assertOk();
        $this->endSession();
        $this->withCookie(PosRemember::COOKIE, $value)->getJson('/api/admin/orders')->assertOk()->assertCookie($remember, $value);
    }

    public function test_cashier_cookie_dies_with_password_change_logout_or_disabled_account(): void
    {
        $this->withCredentials();
        $owner = $this->admin();
        $this->actingAs($owner, 'admin');
        $this->cashiers();
        $owner->setRememberToken('tok-1');
        $owner->save();
        $value = fn () => $owner->id.'|'.$owner->fresh()->remember_token.'|'.Auth::guard('admin')->hashPasswordForCookie($owner->fresh()->password);
        $good = $value();
        $try = function (string $v) {
            $this->endSession();

            return $this->withCookie(PosRemember::COOKIE, $v)->getJson('/api/admin/auth/me');
        };
        $try($good)->assertOk()->assertJsonPath('pos_device', true);
        foreach (['x', $owner->id.'|tok-2|zzz', $owner->id.'|tok-1|zzz'] as $bad) {
            $try($bad)->assertUnauthorized()->assertCookieExpired(PosRemember::COOKIE);
        }
        $owner->forceFill(['is_active' => false])->save();
        $try($good)->assertUnauthorized();
        $owner->forceFill(['is_active' => true, 'password' => 'Other-789'])->save();
        $try($good)->assertUnauthorized();

        // الخروج يلغيه
        $good = $value();
        $try($good)->assertOk();
        $this->postJson('/api/admin/auth/logout')->assertOk()->assertCookieExpired(PosRemember::COOKIE);
        $try($good)->assertUnauthorized();

        // «PIN إلزامي» توقف: الجهاز يرجع طبيعي
        PosConfig::set(['pin' => ['required' => false]]);
        $owner->refresh();
        $good = $value();
        $r = $try($good)->assertOk()->assertJsonPath('pos_device', false);
        $r->assertCookie(Auth::guard('admin')->getRecallerName(), $good)->assertCookieExpired(PosRemember::COOKIE);
        $this->getJson('/api/admin/orders')->assertOk();
        $this->assertFalse(session()->has(PosDeviceLock::KEY));
    }

    // ===== 5) حساب العميل =====

    private function register(string $phone = '50000001', string $email = 'n@x.com')
    {
        return $this->postJson('/api/account/register', ['full_name' => 'نورة سالم', 'email' => $email, 'phone_country' => 'KW', 'phone' => $phone,
            'password' => 'Pass-1234', 'password_confirmation' => 'Pass-1234', 'terms' => true]);
    }

    private function wa(string $phone = '50000001')
    {
        $this->postJson('/api/account/login-whatsapp', ['phone' => $phone, 'phone_country' => 'KW'])->assertOk();

        return $this->postJson('/api/account/login-whatsapp/verify', ['phone' => $phone, 'phone_country' => 'KW', 'code' => $this->code()]);
    }

    private function phoneOk(string $email = 'n@x.com'): bool
    {
        return DB::table('customers')->where('email', $email)->value('phone_verified_at') !== null;
    }

    public function test_new_phone_needs_the_password_once_before_whatsapp_login(): void
    {
        $this->whatsapp();
        app(Settings::class)->set('customer_accounts', ['email_verification' => false]);
        $this->register()->assertCreated();
        $this->assertFalse($this->phoneOk());
        $this->postJson('/api/account/logout');

        $this->wa()->assertForbidden()->assertJsonPath('error.code', 'password_once');
        $this->assertGuest('customer');
        // كلمة مرور خاطئة لا تكفي، والصحيحة تؤكد الرقم
        $this->postJson('/api/account/login', ['email' => 'n@x.com', 'password' => 'bad'])->assertStatus(422);
        $this->assertFalse($this->phoneOk());
        $this->postJson('/api/account/login', ['email' => 'n@x.com', 'password' => 'Pass-1234'])->assertOk();
        $this->assertTrue($this->phoneOk());
        $this->postJson('/api/account/logout');
        $this->travel(2)->minutes();
        $this->wa()->assertOk()->assertJsonPath('customer.email', 'n@x.com');

        // تغيير الرقم من «معلومات الحساب» يحتاج تأكيداً من جديد، وتغيير الاسم وحده لا
        $this->putJson('/api/account/profile', ['full_name' => 'نورة', 'phone' => '50000001', 'phone_country' => 'KW'])->assertOk();
        $this->assertTrue($this->phoneOk());
        $this->putJson('/api/account/profile', ['full_name' => 'نورة', 'phone' => '60000002', 'phone_country' => 'KW'])->assertOk()->assertJsonPath('customer.phone', '60000002');
        $this->assertFalse($this->phoneOk());
        $this->postJson('/api/account/logout');
        $this->wa('60000002')->assertForbidden();
        // دخول بحساب ثانٍ لا يؤكد رقم غيره
        $this->customer(['email' => 'z@x.com', 'phone' => '60000003', 'phone_verified_at' => null]);
        $this->postJson('/api/account/login', ['email' => 'z@x.com', 'password' => 'Pass-1234'])->assertOk();
        $this->assertFalse($this->phoneOk('z@x.com'));
        $this->assertFalse($this->phoneOk());
    }

    public function test_registering_after_a_whatsapp_code_confirms_the_phone(): void
    {
        $this->whatsapp();
        app(Settings::class)->set('customer_accounts', ['email_verification' => false]);
        $this->wa()->assertOk()->assertJsonPath('register', true);
        $this->register('50000001')->assertCreated();
        $this->assertTrue($this->phoneOk());
        $this->postJson('/api/account/logout');
        $this->register('60000005', 'q@x.com')->assertCreated();   // رقم آخر في نفس الجلسة
        $this->assertFalse($this->phoneOk('q@x.com'));
    }

    public function test_reset_by_phone_goes_to_email_until_the_phone_is_confirmed(): void
    {
        $this->whatsapp();
        $c = $this->customer(['phone_verified_at' => null]);
        $a = $this->postJson('/api/account/forgot-phone', ['phone' => '50000001', 'phone_country' => 'KW'])->assertOk()->json();
        $b = $this->postJson('/api/account/forgot-phone', ['phone' => '59999999', 'phone_country' => 'KW'])->assertOk()->json();
        $this->assertSame($a, $b);
        $this->assertSame([], $this->sent);
        $this->get($this->lastLink('c@x.com'))->assertRedirect('/account?reset=1');
        $c->forceFill(['phone_verified_at' => now()])->save();
        $this->travel(2)->minutes();
        $this->postJson('/api/account/forgot-phone', ['phone' => '50000001', 'phone_country' => 'KW'])->assertOk();
        $this->assertCount(1, $this->sent);
        Mail::assertSentCount(1);
    }

    public function test_phone_changed_from_dashboard_needs_confirmation(): void
    {
        $this->whatsapp();
        $c = $this->customer();
        $this->actingAs($this->admin('manager', 'm'), 'admin');
        $body = ['full_name' => 'سالم', 'email' => 'c@x.com', 'phone_country' => 'KW', 'phone' => '50000001'];
        $this->postJson("/api/admin/customers/{$c->id}", $body)->assertOk();
        $this->assertTrue($this->phoneOk('c@x.com'));
        $this->postJson("/api/admin/customers/{$c->id}", ['phone' => '60000007'] + $body)->assertOk();
        $this->assertFalse($this->phoneOk('c@x.com'));
        $this->wa('60000007')->assertForbidden()->assertJsonPath('error.code', 'password_once');
        $this->assertGuest('customer');
    }

    public function test_store_can_send_reset_link_after_the_daily_limit(): void
    {
        $c = $this->customer();
        for ($i = 0; $i < CodeQuota::EMAIL_DAILY; $i++) {
            CodeQuota::email('c@x.com');
        }
        $this->postJson('/api/account/forgot', ['email' => 'c@x.com'])->assertStatus(429);
        $this->actingAs($this->admin('manager', 'm'), 'admin');
        $send = fn () => $this->postJson("/api/admin/customers/{$c->id}/action", ['action' => 'reset'])->assertOk()->json('message');
        $this->assertStringContainsString('تم إرسال رابط', $send());
        Mail::assertSentCount(1);
        $this->assertStringContainsString('انتظر دقيقة', $send());
        Mail::assertSentCount(1);
    }

    public function test_reset_by_phone_without_mail_settings_does_not_promise_an_email(): void
    {
        $this->whatsapp();
        app(Settings::class)->set('mail', ['host' => '', 'from_address' => '']);
        $this->customer(['phone_verified_at' => null]);
        $a = $this->postJson('/api/account/forgot-phone', ['phone' => '50000001', 'phone_country' => 'KW'])->assertOk()->json('message');
        $b = $this->postJson('/api/account/forgot-phone', ['phone' => '59999999', 'phone_country' => 'KW'])->assertOk()->json('message');
        $this->assertSame($a, $b);
        $this->assertStringNotContainsString('بريدك', $a);
        $this->assertStringContainsString('تواصل مع المتجر', $a);
    }

    public function test_password_inside_the_account_shares_the_limit(): void
    {
        $c = $this->customer();
        $this->actingAs($c, 'customer');
        for ($i = 0; $i < 15; $i++) {
            $this->putJson('/api/account/password', ['current_password' => 'bad', 'password' => 'New-5678', 'password_confirmation' => 'New-5678'])->assertStatus(422);
            $this->deleteJson('/api/account', ['password' => 'bad', 'confirm' => 'حذف'])->assertStatus(422);
        }
        $r = $this->putJson('/api/account/password', ['current_password' => 'Pass-1234', 'password' => 'New-5678', 'password_confirmation' => 'New-5678'])->assertStatus(422);
        $this->assertStringContainsString('محاولات كثيرة', $r->json('error.fields.current_password.0'));
        $this->deleteJson('/api/account', ['password' => 'Pass-1234', 'confirm' => 'حذف'])->assertStatus(422);
        $this->assertTrue(Hash::check('Pass-1234', $c->fresh()->password));
        $this->travel(61)->minutes();
        $this->putJson('/api/account/password', ['current_password' => 'Pass-1234', 'password' => 'New-5678', 'password_confirmation' => 'New-5678'])->assertOk();
    }

    public function test_codes_that_failed_to_send_are_not_counted(): void
    {
        $this->whatsapp();
        $ok = false;
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function () use (&$ok) {
            return $ok ? Http::response(['key' => ['id' => '1']], 201) : Http::response([], 500);
        });
        for ($i = 0; $i < CodeQuota::WHATSAPP_DAILY + 2; $i++) {
            $this->ip('10.0.'.$i.'.1')->postJson('/api/account/login-whatsapp', ['phone' => '50000001', 'phone_country' => 'KW'])->assertStatus(502);
            $this->travel(61)->seconds();
        }
        $ok = true;
        $this->ip('10.8.8.8')->postJson('/api/account/login-whatsapp', ['phone' => '50000001', 'phone_country' => 'KW'])->assertOk();
    }

    public function test_existing_customers_keep_whatsapp_login(): void
    {
        $this->customer(['phone_verified_at' => null]);
        (require database_path('migrations/2027_01_22_000001_existing_phones_verified.php'))->up();
        $this->assertTrue($this->phoneOk('c@x.com'));
        $this->whatsapp();
        $this->wa()->assertOk()->assertJsonPath('customer.email', 'c@x.com');
    }

    public function test_password_tries_are_limited_per_account_from_any_network(): void
    {
        $c = $this->customer();
        $bad = fn (int $i, array $who) => $this->ip('10.0.'.$i.'.1')->postJson('/api/account/login', $who + ['password' => 'bad-'.$i]);
        for ($i = 0; $i < 30; $i++) {
            $bad($i, $i % 2 ? ['email' => 'c@x.com'] : ['phone' => '50000001', 'phone_country' => 'KW'])->assertStatus(422);
            $bad($i + 100, ['email' => 'nobody@x.com'])->assertStatus(422);
        }
        $msg = fn ($r) => preg_replace('/\d+/', '#', $r->assertStatus(429)->json('error.message'));
        $known = $msg($this->ip('10.8.8.8')->postJson('/api/account/login', ['email' => 'c@x.com', 'password' => 'Pass-1234']));
        $this->assertSame($known, $msg($this->ip('10.8.8.9')->postJson('/api/account/login', ['email' => 'nobody@x.com', 'password' => 'Pass-1234'])));

        // الاستعادة تفتح الحساب مباشرة
        $this->ip('10.8.8.8')->postJson('/api/account/forgot', ['email' => 'c@x.com'])->assertOk();
        $this->get($this->lastLink('c@x.com'))->assertRedirect('/account?reset=1');
        $this->postJson('/api/account/reset', ['password' => 'New-5678', 'password_confirmation' => 'New-5678'])->assertOk();
        $this->ip('10.8.8.7')->postJson('/api/account/login', ['email' => 'c@x.com', 'password' => 'New-5678'])->assertOk();
        $this->assertAuthenticatedAs($c->fresh(), 'customer');
    }

    public function test_codes_have_a_daily_limit_per_number_and_email(): void
    {
        $this->whatsapp();
        for ($i = 0; $i < CodeQuota::WHATSAPP_DAILY; $i++) {
            $this->ip('10.0.'.$i.'.1')->postJson('/api/account/login-whatsapp', ['phone' => '50000001', 'phone_country' => 'KW'])->assertOk();
            $this->travel(61)->seconds();
        }
        $this->ip('10.8.8.8')->postJson('/api/account/login-whatsapp', ['phone' => '50000001', 'phone_country' => 'KW'])->assertStatus(429);
        $this->ip('10.8.8.8')->postJson('/api/account/forgot-phone', ['phone' => '50000001', 'phone_country' => 'KW'])->assertStatus(429);
        $this->ip('10.8.8.8')->postJson('/api/track-order/send', ['contact' => '+96550000001'])->assertStatus(429);
        $this->ip('10.8.8.8')->postJson('/api/account/login-whatsapp', ['phone' => '60000001', 'phone_country' => 'KW'])->assertOk();
        $this->assertCount(CodeQuota::WHATSAPP_DAILY + 1, $this->sent);

        for ($i = 0; $i < CodeQuota::EMAIL_DAILY; $i++) {
            $this->ip('10.1.'.$i.'.1')->postJson('/api/account/forgot', ['email' => $i % 2 ? 'NObody@x.com' : 'nobody@x.com'])->assertOk();
            $this->travel(61)->seconds();
        }
        $this->ip('10.8.8.8')->postJson('/api/account/forgot', ['email' => 'nobody@x.com'])->assertStatus(429);
        $this->travel(24)->hours();
        $this->ip('10.8.8.8')->postJson('/api/account/forgot', ['email' => 'nobody@x.com'])->assertOk();
    }

    public function test_store_wide_cap_for_whatsapp_codes(): void
    {
        $this->whatsapp();
        for ($i = 0; $i < CodeQuota::WHATSAPP_HOURLY; $i++) {
            CodeQuota::whatsappSent();
        }
        $this->postJson('/api/account/login-whatsapp', ['phone' => '50000001', 'phone_country' => 'KW'])->assertStatus(429);
        $this->assertSame([], $this->sent);
        $this->travel(61)->minutes();
        $this->postJson('/api/account/login-whatsapp', ['phone' => '50000001', 'phone_country' => 'KW'])->assertOk();
    }

    public function test_customer_open_orders_limit(): void
    {
        $c = $this->customer();
        $pid = DB::table('products')->insertGetId(['slug' => 'p-1', 'name_ar' => 'منتج', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $pid, 'sku' => 'S1', 'price' => 10, 'stock_qty' => 50, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $buy = function () use ($pid) {
            Cache::flush();   // حد الطلبات في الدقيقة ليس موضوع الاختبار

            return $this->postJson('/api/orders', ['token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => [['id' => "db-{$pid}", 'qty' => 1, 'price' => 10]],
                'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => 12, 'name' => 'سالم علي', 'phone' => '+96550000001', 'email' => 'c@x.com',
                'governorate' => 'العاصمة', 'area' => 'الشامية', 'block' => '1', 'street' => '2', 'house' => '3']);
        };
        $this->actingAs($c, 'customer');
        for ($i = 0; $i < 5; $i++) {
            $buy()->assertCreated();
        }
        $buy()->assertStatus(429)->assertJsonPath('error.code', 'too_many_orders');
        $this->assertSame(5, DB::table('orders')->count());
        $this->assertSame(45, (int) DB::table('product_variants')->value('stock_qty'));
        // تأكد واحد منها ← يقدر يطلب
        DB::table('orders')->orderBy('id')->limit(1)->update(['status' => 'processing']);
        $buy()->assertCreated();
    }
}
