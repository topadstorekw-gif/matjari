<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Services\AppPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppPushTest extends TestCase
{
    use RefreshDatabase;

    private function sa(): string
    {
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($k, $pem);

        return json_encode(['type' => 'service_account', 'project_id' => 'topad-test', 'private_key_id' => 'abc',
            'private_key' => $pem, 'client_email' => 'push@topad-test.iam.gserviceaccount.com']);
    }

    private function gs(string $project = 'topad-test'): string
    {
        return json_encode(['project_info' => ['project_number' => '1234567890', 'project_id' => $project, 'storage_bucket' => "$project.appspot.com"],
            'client' => [['client_info' => ['mobilesdk_app_id' => '1:1234567890:android:abc', 'android_client_info' => ['package_name' => 'com.topadstore.app']],
                'api_key' => [['current_key' => 'AIzaTEST']]]]]);
    }

    private function plist(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd"><plist version="1.0"><dict>'
            .'<key>API_KEY</key><string>AIzaIOS</string><key>GCM_SENDER_ID</key><string>1234567890</string><key>BUNDLE_ID</key><string>com.topadstore.topad</string>'
            .'<key>PROJECT_ID</key><string>topad-test</string><key>STORAGE_BUCKET</key><string>topad-test.appspot.com</string><key>IS_ADS_ENABLED</key><false/>'
            .'<key>GOOGLE_APP_ID</key><string>1:1234567890:ios:def</string></dict></plist>';
    }

    private function admin(): Admin
    {
        return Admin::create(['name' => 'Owner', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
    }

    private function fakeFcm(array $dead = []): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => function ($req) use ($dead) {
                $t = $req->data()['message']['token'] ?? '';

                return in_array($t, $dead, true)
                    ? Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.',
                        'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']]]], 404)
                    : Http::response(['name' => 'projects/topad-test/messages/1']);
            },
        ]);
    }

    private function configure(): Admin
    {
        $a = $this->admin();
        $this->actingAs($a, 'admin')->putJson('/api/admin/app-push/settings', [
            'enabled' => true, 'order_status' => true,
            'service_account' => $this->sa(), 'google_services' => $this->gs(), 'ios_plist' => $this->plist(),
        ])->assertOk();

        return $a;
    }

    private function device(string $token, string $platform = 'android'): void
    {
        $this->postJson('/api/app/devices', ['token' => $token, 'platform' => $platform, 'app_version' => '0.8.0'])->assertOk();
    }

    public function test_config_is_empty_until_configured_then_exposes_client_keys_only(): void
    {
        $this->getJson('/api/app/config')->assertOk()->assertJsonPath('push.enabled', false)->assertJsonPath('push.android', null);
        $this->configure();
        $r = $this->getJson('/api/app/config')->assertOk()
            ->assertJsonPath('push.android.appId', '1:1234567890:android:abc')
            ->assertJsonPath('push.android.apiKey', 'AIzaTEST')
            ->assertJsonPath('push.ios.appId', '1:1234567890:ios:def')
            ->assertJsonPath('push.ios.iosBundleId', 'com.topadstore.topad');
        $this->assertStringNotContainsString('PRIVATE KEY', $r->getContent());
        $this->assertStringNotContainsString('PRIVATE KEY', $this->actingAs(Admin::first(), 'admin')->getJson('/api/admin/app-push')->getContent());
    }

    public function test_rejects_bad_files_and_mixed_projects(): void
    {
        $a = $this->admin();
        $this->actingAs($a, 'admin')->putJson('/api/admin/app-push/settings', ['enabled' => true, 'order_status' => true, 'service_account' => '{"a":1}'])
            ->assertStatus(422);
        $this->actingAs($a, 'admin')->putJson('/api/admin/app-push/settings', ['enabled' => true, 'order_status' => true,
            'service_account' => $this->sa(), 'google_services' => $this->gs('other-project')])->assertStatus(422);
        $wrongPkg = str_replace('com.topadstore.app', 'com.other.app', $this->gs());
        $this->actingAs($a, 'admin')->putJson('/api/admin/app-push/settings', ['enabled' => true, 'order_status' => true, 'google_services' => $wrongPkg])
            ->assertStatus(422)->assertJsonPath('error.fields.file.0', fn ($m) => str_contains($m, 'com.topadstore.app'));
    }

    public function test_send_now_counts_and_removes_uninstalled_devices(): void
    {
        $a = $this->configure();
        $this->device(str_repeat('a', 40));
        $this->device(str_repeat('b', 40), 'ios');
        $this->device(str_repeat('d', 40));
        $this->fakeFcm([str_repeat('d', 40)]);

        $r = $this->actingAs($a, 'admin')->postJson('/api/admin/app-push', [
            'title' => 'خصم 20%', 'body' => 'على كل السماعات اليوم فقط', 'target' => 'all',
            'link' => url('/p/headset-x?ref=push'), 'image' => '/uploads/banner.jpg',
        ])->assertCreated();
        $this->assertSame('sent', $r->json('notification.status'));
        $this->assertSame(2, $r->json('notification.success'));
        $this->assertSame(1, $r->json('notification.failed'));
        $this->assertSame('/p/headset-x?ref=push', $r->json('notification.link'));   // رابط المتجر يُحفظ كمسار
        $this->assertDatabaseMissing('app_devices', ['token' => str_repeat('d', 40)]);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'messages:send')
            && $req['message']['notification']['title'] === 'خصم 20%'
            && str_ends_with($req['message']['notification']['image'], '/uploads/banner.jpg')
            && $req['message']['data']['link'] === '/p/headset-x?ref=push');
    }

    public function test_target_platform_only(): void
    {
        $a = $this->configure();
        $this->device(str_repeat('a', 40));
        $this->device(str_repeat('b', 40), 'ios');
        $this->fakeFcm();
        $this->actingAs($a, 'admin')->postJson('/api/admin/app-push', ['title' => 'T', 'body' => 'B', 'target' => 'ios'])
            ->assertCreated()->assertJsonPath('notification.total', 1);
    }

    public function test_scheduled_is_sent_once_when_due(): void
    {
        $a = $this->configure();
        $this->device(str_repeat('a', 40));
        $this->fakeFcm();
        $at = now()->addMinutes(30);
        $id = $this->actingAs($a, 'admin')->postJson('/api/admin/app-push', [
            'title' => 'عرض الجمعة', 'body' => 'يبدأ الآن', 'target' => 'all', 'send_at' => $at->toIso8601String(),
        ])->assertCreated()->assertJsonPath('notification.status', 'scheduled')->json('notification.id');
        Http::assertNothingSent();

        $this->assertSame(0, app(AppPush::class)->runDue());
        $this->travelTo($at->copy()->addMinute());
        $this->assertSame(1, app(AppPush::class)->runDue());
        $this->assertSame(0, app(AppPush::class)->runDue());
        $this->assertDatabaseHas('app_notifications', ['id' => $id, 'status' => 'sent', 'success' => 1]);
        Http::assertSentCount(2);   // رمز الدخول + إشعار واحد
    }

    public function test_cancel_scheduled(): void
    {
        $a = $this->configure();
        $id = $this->actingAs($a, 'admin')->postJson('/api/admin/app-push', [
            'title' => 'T', 'body' => 'B', 'target' => 'all', 'send_at' => now()->addHour()->toIso8601String(),
        ])->json('notification.id');
        $this->actingAs($a, 'admin')->postJson("/api/admin/app-push/{$id}/cancel")->assertOk();
        $this->travel(2)->hours();
        $this->assertSame(0, app(AppPush::class)->runDue());
        $this->assertDatabaseHas('app_notifications', ['id' => $id, 'status' => 'cancelled']);
    }

    public function test_device_is_linked_to_logged_in_customer_and_test_send(): void
    {
        $a = $this->configure();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $c = Customer::forceCreate(['full_name' => 'سالم علي', 'email' => 's@x.com', 'phone_country' => 'KW', 'phone' => '51234567', 'password' => bcrypt('x12345678'), 'status' => 'active', 'email_verified_at' => now()]);
        $this->actingAs($c, 'customer');
        $this->device(str_repeat('c', 40));
        $this->assertDatabaseHas('app_devices', ['token' => str_repeat('c', 40), 'customer_id' => $c->id]);

        $this->fakeFcm();
        $this->actingAs($a, 'admin')->postJson('/api/admin/app-push/test', ['customer' => '51234567', 'title' => 'تجربة', 'body' => 'وصلك؟'])
            ->assertOk();
        $this->assertSame(1, app(AppPush::class)->toCustomer($c->id, 'طلبك', 'تم الشحن', '/account/orders/123456'));
    }

    public function test_staff_cannot_use_app_push(): void
    {
        $s = Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $this->actingAs($s, 'admin')->getJson('/api/admin/app-push')->assertForbidden();
    }

    public function test_abandoned_cart_reminder_once_in_daytime(): void
    {
        $this->configure();
        $t = str_repeat('k', 40);
        $this->device($t);
        $this->postJson('/api/app/cart', ['token' => $t, 'count' => 3, 'total' => 25.5, 'names' => ['سماعة', 'شاحن', 'كيبل']])->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('app_devices', ['token' => $t, 'cart_count' => 3, 'cart_names' => 'سماعة، شاحن…']);
        $this->fakeFcm();
        $push = app(AppPush::class);
        $noon = \Carbon\CarbonImmutable::parse('today 12:00', 'Asia/Kuwait');

        $this->assertSame(0, $push->runCartReminders(now()->toImmutable()->addHour()));        // قبل 3 ساعات
        $this->assertSame(0, $push->runCartReminders(\Carbon\CarbonImmutable::parse('tomorrow 23:30', 'Asia/Kuwait')));   // ليلاً
        DB::table('app_devices')->where('token', $t)->update(['cart_updated_at' => $noon->subHours(4)->utc()]);
        $this->assertSame(1, $push->runCartReminders($noon));
        $this->assertSame(0, $push->runCartReminders($noon->addHour()));                       // مرة واحدة لكل سلة
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm') && $r['message']['notification']['body'] === 'عندك 3 منتجات بانتظارك في السلة (سماعة، شاحن…). أكمل طلبك قبل ما تنفد الكمية!'
            && $r['message']['data']['link'] === '/cart');

        // سلة فارغة (طلب أو حذف) لا تُذكَّر
        $this->postJson('/api/app/cart', ['token' => $t, 'count' => 0])->assertOk();
        $this->assertDatabaseHas('app_devices', ['token' => $t, 'cart_count' => 0, 'cart_updated_at' => null]);
    }

    public function test_admin_cart_reminder_settings(): void
    {
        $a = $this->configure();
        $this->actingAs($a, 'admin')->getJson('/api/admin/app-push')->assertJsonPath('settings.cart_reminder', true)->assertJsonPath('settings.cart_hours', 3);
        $this->actingAs($a, 'admin')->putJson('/api/admin/app-push/settings', ['enabled' => true, 'order_status' => true, 'cart_hours' => 99])->assertStatus(422);
        $this->actingAs($a, 'admin')->putJson('/api/admin/app-push/settings', ['enabled' => true, 'order_status' => true, 'cart_reminder' => false, 'cart_hours' => 6, 'stock_push' => false])->assertOk();
        $this->actingAs($a, 'admin')->getJson('/api/admin/app-push')->assertJsonPath('settings.cart_reminder', false)->assertJsonPath('settings.cart_hours', 6)
            ->assertJsonPath('settings.stock_push', false)->assertJsonPath('settings.project_id', 'topad-test');
    }

    public function test_back_in_stock_push(): void
    {
        $this->configure();
        $t = str_repeat('s', 40);
        $id = DB::table('products')->insertGetId(['slug' => 'mouse', 'name_ar' => 'ماوس', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'M1', 'price' => 5, 'stock_qty' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson('/api/app/stock-alert', ['token' => $t, 'product_id' => $id])->assertStatus(422)->assertJsonPath('error.code', 'no_device');
        $this->device($t);
        $this->postJson('/api/app/stock-alert', ['token' => $t, 'product_id' => $id])->assertOk();
        $this->postJson('/api/app/stock-alert', ['token' => $t, 'product_id' => $id])->assertOk();   // مرة واحدة
        $this->assertSame(1, DB::table('app_stock_alerts')->count());

        $this->fakeFcm();
        $this->assertSame(0, app(AppPush::class)->stockAlerts([$id]));   // لا يزال نافداً
        DB::table('product_variants')->where('product_id', $id)->update(['stock_qty' => 4]);
        $this->assertSame(1, app(AppPush::class)->stockAlerts([$id]));
        $this->assertSame(0, DB::table('app_stock_alerts')->count());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm') && $r['message']['data']['link'] === '/p/mouse');
        $this->postJson('/api/app/stock-alert', ['token' => $t, 'product_id' => $id])->assertOk()->assertJsonPath('available', true);
    }

    public function test_price_drop_for_app_favorites(): void
    {
        $this->configure();
        $this->fakeFcm();
        $pid = DB::table('products')->insertGetId(['slug' => 'pd1', 'name_ar' => 'شاحن سريع', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $pid, 'sku' => 'PD1', 'price' => 10, 'stock_qty' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->device(str_repeat('f', 40));
        $this->postJson('/api/app/favorites', ['token' => str_repeat('f', 40), 'ids' => [$pid]])->assertOk();
        $push = app(AppPush::class);
        $noon = \Carbon\CarbonImmutable::parse('tomorrow 12:00', 'Asia/Kuwait');

        $this->assertSame(0, $push->runPriceDrops($noon));   // لم يتغير
        DB::table('product_variants')->where('product_id', $pid)->update(['price' => 12]);
        $this->assertSame(0, $push->runPriceDrops($noon));   // ارتفع: يُحفظ 12
        $this->assertEquals(12, (float) DB::table('app_favorites')->value('price_seen'));
        DB::table('product_variants')->where('product_id', $pid)->update(['price' => 9]);
        $this->assertSame(0, $push->runPriceDrops(\Carbon\CarbonImmutable::parse('tomorrow 23:00', 'Asia/Kuwait')));   // ليلاً
        $this->assertSame(1, $push->runPriceDrops($noon));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm.googleapis.com') && str_contains($r->data()['message']['notification']['title'] ?? '', '25%'));
        $this->assertSame(0, $push->runPriceDrops($noon));   // مرة واحدة
    }
}
