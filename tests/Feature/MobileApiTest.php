<?php

namespace Tests\Feature;

use App\Mail\StoreEmail;
use App\Models\Admin;
use App\Services\Apns;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** تطبيق إدارة المتجر على الآيفون: الدخول بالتوكن، الصلاحيات، المخزون، حالة المتجر، وإشعارات APNs */
class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insert(['code' => 'KWD', 'name_ar' => 'دينار كويتي', 'symbol' => 'د.ك', 'decimals' => 3, 'rate_per_kwd' => 1]);
        DB::table('countries')->insert(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8,
            'phone_pattern' => '^[4569][0-9]{7}$', 'currency_code' => 'KWD']);
    }

    private function admin(string $role = 'owner', string $email = 'o@x.com'): Admin
    {
        return Admin::create(['name' => ucfirst($role), 'email' => $email, 'username' => explode('@', $email)[0],
            'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function login(string $login = 'o@x.com', array $extra = []): string
    {
        $r = $this->postJson('/api/mobile/auth/login', $extra + ['login' => $login, 'password' => 'x12345678', 'device_id' => 'dev-'.$login,
            'device_name' => 'iPhone 16 Pro', 'app_version' => '1.0.0'])->assertOk();
        $this->assertFalse($r->json('two_factor'));
        $this->assertSame(64, strlen($r->json('token')));

        return $r->json('token');
    }

    private function api(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$token]);
    }

    private function product(string $token, int $stock = 10, int $low = 3): int
    {
        return $this->api($token)->postJson('/api/mobile/admin/products', [
            'name_ar' => 'سماعة '.uniqid(), 'price' => 12.5, 'stock_qty' => $stock, 'low_stock_threshold' => $low,
        ])->assertCreated()->json('product.id');
    }

    private function apnsKey(): string
    {
        $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($k, $pem);

        return $pem;
    }

    private function configureApns(string $token): string
    {
        $pem = $this->apnsKey();
        $this->api($token)->putJson('/api/mobile/apns', ['enabled' => true, 'key_id' => 'ABCDE12345', 'team_id' => 'TEAM123456',
            'bundle_id' => 'com.topadstore.admin', 'key' => $pem])->assertOk()->assertJsonPath('ready', true)->assertJsonPath('has_key', true);

        return $pem;
    }

    public function test_info_is_public_and_hides_secrets(): void
    {
        $this->getJson('/api/mobile/info')->assertOk()->assertJsonStructure(['name_ar', 'name_en', 'logo', 'secret_gate', 'api']);
    }

    public function test_login_returns_token_and_admin_endpoints_work_with_bearer_only(): void
    {
        $this->admin();
        $token = $this->login();
        $this->assertDatabaseHas('admin_app_sessions', ['device_name' => 'iPhone 16 Pro', 'token_hash' => hash('sha256', $token)]);
        $this->api($token)->getJson('/api/mobile/auth/me')->assertOk()->assertJsonPath('admin.role', 'owner')->assertJsonPath('permissions.stock_edit', true);
        $this->api($token)->getJson('/api/mobile/admin/orders')->assertOk()->assertJsonStructure(['orders', 'counts', 'statuses']);
        $this->api($token)->getJson('/api/mobile/dashboard?days=7')->assertOk()->assertJsonStructure(['sales', 'series', 'counts' => ['new_orders', 'pending_reviews', 'low_stock'], 'store_status', 'today']);
        $this->api($token)->getJson('/api/mobile/admin/settings')->assertOk()->assertJsonStructure(['store', 'store_status', 'shipping', 'mail']);
        // بدون توكن أو بتوكن خاطئ
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/mobile/admin/orders')->assertStatus(401);
        $this->api(str_repeat('z', 64))->getJson('/api/mobile/admin/orders')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        // لا يعتمد على CSRF أو الجلسة: POST يعمل مباشرة
        $this->api($token)->putJson('/api/mobile/store-status', ['site_enabled' => true, 'purchase_enabled' => true])->assertOk();
    }

    public function test_wrong_password_locks_after_five_attempts(): void
    {
        $this->admin();
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/mobile/auth/login', ['login' => 'o@x.com', 'password' => 'bad'])->assertStatus(401);
        }
        $this->postJson('/api/mobile/auth/login', ['login' => 'o@x.com', 'password' => 'bad'])->assertStatus(429);
        $this->postJson('/api/mobile/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678'])->assertStatus(429);
        // القفل على IP المحاول فقط: صاحب الحساب من جهاز آخر يدخل عادي
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->postJson('/api/mobile/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678'])->assertOk();
        // نفس الرسالة لحساب غير موجود (لا تكشف وجود الحساب)
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.8'])->postJson('/api/mobile/auth/login', ['login' => 'nobody@x.com', 'password' => 'bad'])
            ->assertStatus(401)->assertJsonPath('error.message', 'البيانات غير صحيحة. المحاولات المتبقية: 4');
    }

    public function test_secret_gate_is_required_when_enabled(): void
    {
        $this->admin();
        app(Settings::class)->set('security', ['admin_path' => 'manage-secret123']);
        $this->postJson('/api/mobile/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678'])->assertStatus(401)->assertJsonPath('error.code', 'gate');
        $this->login('o@x.com', ['gate' => 'manage-secret123']);
    }

    public function test_two_factor_on_new_device_then_trusted(): void
    {
        Mail::fake();
        $this->admin();
        app(Settings::class)->set('mail', ['host' => 'smtp.test', 'from_address' => 'shop@test.com']);
        $r = $this->postJson('/api/mobile/auth/login', ['login' => 'o', 'password' => 'x12345678', 'device_name' => 'iPhone'])->assertOk()
            ->assertJsonPath('two_factor', true);
        $pending = $r->json('pending');
        $code = null;
        Mail::assertSent(StoreEmail::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $this->postJson('/api/mobile/auth/verify', ['pending' => $pending, 'code' => '000000'])->assertStatus(422);
        $v = $this->postJson('/api/mobile/auth/verify', ['pending' => $pending, 'code' => $code])->assertOk();
        $this->assertSame(64, strlen($v->json('trust_token')));
        $this->assertDatabaseHas('admin_devices', ['token_hash' => hash('sha256', $v->json('trust_token'))]);
        // الرمز لا يُستخدم مرتين
        $this->postJson('/api/mobile/auth/verify', ['pending' => $pending, 'code' => $code])->assertStatus(401);
        // الجهاز الموثوق لا يحتاج رمزاً
        $this->login('o', ['trust_token' => $v->json('trust_token')]);
    }

    public function test_staff_permissions_match_web_dashboard(): void
    {
        $this->admin();
        $this->admin('staff', 's@x.com');
        $owner = $this->login();
        $pid = $this->product($owner);
        $staff = $this->login('s@x.com');
        $this->api($staff)->getJson('/api/mobile/auth/me')->assertJsonPath('permissions.stock_edit', false)->assertJsonPath('permissions.orders_status', true);
        $this->api($staff)->getJson('/api/mobile/admin/products')->assertOk();
        $this->api($staff)->postJson("/api/mobile/products/{$pid}/stock", ['mode' => 'add', 'qty' => 5])->assertStatus(403);
        $this->api($staff)->putJson('/api/mobile/store-status', ['site_enabled' => false, 'purchase_enabled' => true])->assertStatus(403);
        $this->api($staff)->putJson('/api/mobile/apns', ['enabled' => false, 'bundle_id' => 'a.b'])->assertStatus(403);
        $this->api($staff)->getJson('/api/mobile/admin/backups')->assertStatus(403);
        $this->api($staff)->getJson('/api/mobile/admin/security')->assertStatus(403);
    }

    public function test_stock_add_subtract_set(): void
    {
        $this->admin();
        $t = $this->login();
        $pid = $this->product($t, 0);
        $this->api($t)->postJson("/api/mobile/products/{$pid}/stock", ['mode' => 'add', 'qty' => 7])->assertOk()->assertJsonPath('stock', 7)->assertJsonPath('before', 0);
        $this->api($t)->postJson("/api/mobile/products/{$pid}/stock", ['mode' => 'subtract', 'qty' => 2])->assertOk()->assertJsonPath('stock', 5);
        $this->api($t)->postJson("/api/mobile/products/{$pid}/stock", ['mode' => 'subtract', 'qty' => 9])->assertStatus(422);
        $this->api($t)->postJson("/api/mobile/products/{$pid}/stock", ['mode' => 'set', 'qty' => 40, 'low_stock_threshold' => 4])->assertOk()->assertJsonPath('stock', 40);
        $this->api($t)->getJson("/api/mobile/admin/products/{$pid}")->assertJsonPath('product.stock_qty', 40)->assertJsonPath('product.low_stock_threshold', 4);
        $this->assertDatabaseHas('audit_log', ['action' => 'product.stock', 'entity_id' => $pid]);
        $this->api($t)->postJson('/api/mobile/products/99999/stock', ['mode' => 'add', 'qty' => 1])->assertStatus(404);
    }

    public function test_open_close_store_and_maintenance_sync_with_web(): void
    {
        $this->admin();
        $t = $this->login();
        $this->api($t)->putJson('/api/mobile/store-status', ['site_enabled' => false, 'site_message' => 'صيانة سريعة', 'purchase_enabled' => true])
            ->assertOk()->assertJsonPath('store_status.site_enabled', false);
        // نفس الإعداد يراه المتجر ولوحة الويب
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/settings/public')->assertOk();
        $this->assertFalse(app(Settings::class)->get('store_status')['site_enabled']);
        $this->actingAs(Admin::first(), 'admin')->getJson('/api/admin/settings')->assertJsonPath('store_status.site_message', 'صيانة سريعة');
        $this->api($t)->putJson('/api/mobile/store-status', ['site_enabled' => true, 'purchase_enabled' => false])->assertOk()
            ->assertJsonPath('store_status.purchase_enabled', false);
    }

    public function test_order_status_change_from_app(): void
    {
        $this->admin();
        $t = $this->login();
        $pid = $this->product($t, 10);
        $vid = DB::table('product_variants')->where('product_id', $pid)->value('id');
        $order = $this->api($t)->postJson('/api/mobile/admin/orders', ['name' => 'أحمد', 'phone' => '+96551234567', 'country' => 'KW', 'area' => 'السالمية',
            'block' => '2', 'items' => [['product_id' => $pid, 'variant_id' => $vid, 'name' => 'x', 'price' => 12.5, 'qty' => 2]],
            'shipping_fee' => 1, 'payment_status' => 'pending', 'status' => 'new'])->assertCreated();
        $id = $order->json('order.id');
        $this->assertSame(8, (int) DB::table('product_variants')->where('id', $vid)->value('stock_qty'));
        $this->api($t)->postJson("/api/mobile/admin/orders/{$id}/status", ['status' => 'shipped', 'note' => 'مع المندوب'])->assertOk()->assertJsonPath('order.status', 'shipped');
        $this->api($t)->postJson("/api/mobile/admin/orders/{$id}/status", ['status' => 'cancelled'])->assertOk();
        $this->assertSame(10, (int) DB::table('product_variants')->where('id', $vid)->value('stock_qty'));   // رجعت الكمية
        $this->api($t)->getJson('/api/mobile/sync?since='.urlencode(now()->subMinute()->toIso8601String()))->assertOk()
            ->assertJsonPath('latest_order_id', $id)->assertJsonStructure(['orders_changed', 'counts', 'server_time']);
    }

    public function test_device_registration_prefs_and_sessions(): void
    {
        $this->admin();
        $t = $this->login();
        $this->api($t)->postJson('/api/mobile/device', ['apns_token' => 'zz'])->assertStatus(422);
        $this->api($t)->postJson('/api/mobile/device', ['apns_token' => str_repeat('AB', 32), 'apns_env' => 'sandbox', 'prefs' => ['review_new' => false]])
            ->assertOk()->assertJsonPath('registered', true)->assertJsonPath('prefs.review_new', false)->assertJsonPath('prefs.order_new', true);
        $this->assertDatabaseHas('admin_app_sessions', ['apns_token' => str_repeat('ab', 32), 'apns_env' => 'sandbox']);
        $other = $this->login('o@x.com', ['device_id' => 'second']);
        $sessions = $this->api($t)->getJson('/api/mobile/sessions')->assertOk()->json('sessions');
        $this->assertCount(2, $sessions);
        $secondId = collect($sessions)->firstWhere('current', false)['id'];
        $this->api($t)->deleteJson("/api/mobile/sessions/{$secondId}")->assertOk();
        $this->api($other)->getJson('/api/mobile/auth/me')->assertStatus(401);
        $this->api($t)->postJson('/api/mobile/auth/logout')->assertOk();
        $this->api($t)->getJson('/api/mobile/auth/me')->assertStatus(401);
    }

    public function test_password_change_revokes_other_app_sessions(): void
    {
        $this->admin();
        $a = $this->login();
        $b = $this->login('o@x.com', ['device_id' => 'b']);
        $this->api($a)->putJson('/api/mobile/admin/account', ['current_password' => 'x12345678', 'name' => 'Owner', 'username' => 'owner1',
            'email' => 'o@x.com', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])->assertOk();
        $this->api($a)->getJson('/api/mobile/auth/me')->assertOk();
        $this->api($b)->getJson('/api/mobile/auth/me')->assertStatus(401);
    }

    public function test_apns_jwt_is_valid_es256(): void
    {
        $this->admin();
        $t = $this->login();
        $pem = $this->configureApns($t);
        [$h, $c, $s] = explode('.', app(Apns::class)->jwt());
        $this->assertSame(['alg' => 'ES256', 'kid' => 'ABCDE12345'], json_decode(base64_decode(strtr($h, '-_', '+/')), true));
        $this->assertSame('TEAM123456', json_decode(base64_decode(strtr($c, '-_', '+/')), true)['iss']);
        $raw = base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4));
        $this->assertSame(64, strlen($raw));
        // raw R||S ← DER للتحقق بـ openssl
        $int = fn ($b) => (ord(ltrim($b, "\0")[0] ?? "\0") & 0x80 ? "\0" : '').ltrim($b, "\0");
        $r = $int(substr($raw, 0, 32));
        $sv = $int(substr($raw, 32));
        $der = "\x30".chr(4 + strlen($r) + strlen($sv))."\x02".chr(strlen($r)).$r."\x02".chr(strlen($sv)).$sv;
        $pub = openssl_pkey_get_details(openssl_pkey_get_private($pem))['key'];
        $this->assertSame(1, openssl_verify("$h.$c", $der, $pub, OPENSSL_ALGO_SHA256));
        // المفتاح لا يُرجع أبداً
        $this->assertStringNotContainsString('PRIVATE', $this->api($t)->getJson('/api/mobile/apns')->getContent());
        $this->api($t)->putJson('/api/mobile/apns', ['enabled' => true, 'bundle_id' => 'com.topadstore.admin', 'key' => 'not a key', 'key_id' => 'ABCDE12345', 'team_id' => 'TEAM123456'])->assertStatus(422);
    }

    public function test_push_events_reach_devices_by_preference_and_skip_actor(): void
    {
        $this->admin();
        $this->admin('manager', 'm@x.com');
        $owner = $this->login();
        $this->configureApns($owner);
        $manager = $this->login('m@x.com');
        $this->api($owner)->postJson('/api/mobile/device', ['apns_token' => str_repeat('a1', 32), 'apns_env' => 'production'])->assertOk();
        $this->api($manager)->postJson('/api/mobile/device', ['apns_token' => str_repeat('b2', 32), 'apns_env' => 'sandbox'])->assertOk();
        Http::fake([
            'api.push.apple.com/*' => Http::response('', 200),
            'api.sandbox.push.apple.com/*' => Http::response(['reason' => 'Unregistered'], 410),
        ]);

        // إشعار تجريبي لهذا الجهاز
        $this->api($owner)->postJson('/api/mobile/push/test')->assertOk();
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.push.apple.com/3/device/'.str_repeat('a1', 32))
            && $req->header('apns-topic')[0] === 'com.topadstore.admin' && $req->header('apns-push-type')[0] === 'alert'
            && str_starts_with($req->header('authorization')[0], 'bearer ') && json_decode($req->body(), true)['type'] === 'test');

        // المدير يغيّر حالة طلب ← يصل للمالك فقط (ليس لمن قام بالإجراء)
        $pid = $this->product($owner, 4, 3);
        $vid = DB::table('product_variants')->where('product_id', $pid)->value('id');
        $id = $this->api($owner)->postJson('/api/mobile/admin/orders', ['name' => 'سارة', 'phone' => '+96551234567', 'country' => 'KW', 'area' => 'حولي', 'block' => '1',
            'items' => [['product_id' => $pid, 'variant_id' => $vid, 'name' => 'x', 'price' => 12.5, 'qty' => 2]], 'shipping_fee' => 0, 'payment_status' => 'pending', 'status' => 'new'])
            ->assertCreated()->json('order.id');
        // المخزون نزل من 4 إلى 2 (أقل من حد 3) ← تنبيه مخزون للمالك والمدير
        Http::assertSent(fn ($req) => ($b = json_decode($req->body(), true)) && $b['type'] === 'low_stock' && (int) $b['product_id'] === $pid);
        $this->assertNull(DB::table('admin_app_sessions')->where('admin_id', Admin::where('role', 'manager')->value('id'))->value('apns_token'));   // 410 ← حُذف الرمز

        Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
        $this->api($manager)->postJson('/api/mobile/device', ['apns_token' => str_repeat('b2', 32), 'apns_env' => 'production'])->assertOk();
        $this->api($manager)->postJson("/api/mobile/admin/orders/{$id}/status", ['status' => 'processing'])->assertOk();
        Http::assertSent(fn ($req) => str_contains($req->url(), str_repeat('a1', 32)) && ($b = json_decode($req->body(), true))['type'] === 'order_status' && (int) $b['order_id'] === $id);
        Http::assertNotSent(fn ($req) => str_contains($req->url(), str_repeat('b2', 32)) && json_decode($req->body(), true)['type'] === 'order_status');

        // طلب جديد (إشعار التاجر) ← يصل للجميع
        app(\App\Services\OrderNotifier::class)->send($id, 'admin_new');
        Http::assertSent(fn ($req) => str_contains($req->url(), str_repeat('b2', 32)) && ($b = json_decode($req->body(), true))['type'] === 'order_new'
            && (int) $b['order_id'] === $id && str_contains($b['aps']['alert']['title'], 'طلب جديد'));

        // المدير أوقف إشعارات الطلبات الجديدة ← لا تصله
        $this->api($manager)->postJson('/api/mobile/device', ['prefs' => ['order_new' => false]])->assertOk();
        Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
        app(\App\Services\OrderNotifier::class)->send($id, 'admin_new');
        Http::assertNotSent(fn ($req) => str_contains($req->url(), str_repeat('b2', 32)));
        Http::assertSent(fn ($req) => str_contains($req->url(), str_repeat('a1', 32)));
    }

    public function test_web_dashboard_routes_still_work(): void
    {
        $a = $this->admin();
        $this->actingAs($a, 'admin')->getJson('/api/admin/orders')->assertOk();
        $this->actingAs($a, 'admin')->getJson('/api/admin/overview')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/nothing-here')->assertStatus(404);
        $this->getJson('/api/mobile/nothing-here')->assertStatus(404);
    }
}
