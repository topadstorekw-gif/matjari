<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** «المندوب طالع لك»، تقييماتي وأسئلتي، الدخول بواتساب، والحسابات المحذوفة */
class AccountProtectionTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
    }

    private function owner(): Admin
    {
        return Admin::create(['name' => 'Owner', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
    }

    private function customer(string $phone = '50000001', string $email = 'c@x.com'): Customer
    {
        return Customer::forceCreate(['full_name' => 'سالم أحمد', 'email' => $email, 'phone_country' => 'KW', 'phone' => $phone,
            'password' => 'Pass-1234', 'email_verified_at' => now(), 'phone_verified_at' => now(), 'status' => 'active']);
    }

    private function order(array $over = []): int
    {
        return DB::table('orders')->insertGetId($over + [
            'order_number' => (string) random_int(100000, 999999), 'status' => 'shipped', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'total' => 10, 'customer_name' => 'سالم أحمد', 'customer_email' => 'c@x.com', 'customer_phone' => '+96550000001', 'shipping_country' => 'KW',
            'shipping_address' => '{}', 'client_ip' => '203.0.113.7', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function product(string $slug): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'منتج '.$slug, 'name_en' => 'P '.$slug, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_images')->insert(['product_id' => $id, 'url' => 'uploads/'.$slug.'.webp', 'sort_order' => 0]);

        return $id;
    }

    private function whatsapp(): void
    {
        app(Settings::class)->set('notifications', ['whatsapp_enabled' => true, 'provider' => 'evolution', 'evo_url' => 'http://127.0.0.1:8080',
            'evo_key' => Crypt::encryptString('k'), 'evo_instance' => 'topad']);
        Http::fake(function ($req) {
            $this->sent[] = $req->data();

            return Http::response(['key' => ['id' => '1']], 201);
        });
    }

    private function code(): string
    {
        $texts = array_values(array_filter($this->sent, fn ($d) => isset($d['text'])));
        preg_match('/\*(\d{6})\*/', end($texts)['text'], $m);

        return $m[1];
    }

    // ===== 190: المندوب طالع لك =====

    public function test_courier_out_push_reaches_the_customer_app(): void
    {
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($k, $pem);
        $fcm = [];
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => function ($req) use (&$fcm, &$down) {
                $fcm[] = $req->data();

                return $down ? Http::response(['error' => ['code' => 500, 'message' => 'x']], 500) : Http::response(['name' => 'projects/t/messages/1']);
            },
        ]);
        $a = $this->owner();
        $this->actingAs($a, 'admin')->putJson('/api/admin/app-push/settings', ['enabled' => true, 'order_status' => true,
            'service_account' => json_encode(['type' => 'service_account', 'project_id' => 't', 'private_key_id' => 'a', 'private_key' => $pem, 'client_email' => 'p@t.iam.gserviceaccount.com']),
        ])->assertOk();
        $c = $this->customer();
        DB::table('app_devices')->insert(['token' => 'tok-1', 'platform' => 'ios', 'customer_id' => $c->id, 'created_at' => now()]);
        $id = $this->order(['customer_id' => $c->id, 'order_number' => '555111']);

        $this->getJson("/api/admin/orders/$id")->assertOk()->assertJsonPath('order.courier_out.devices', 1)->assertJsonPath('order.courier_out.sent_at', null);
        $r = $this->postJson("/api/admin/orders/$id/courier-out"); $this->assertSame(200, $r->status(), $r->getContent()); $r->assertJsonPath('ok', true);
        $this->assertNotNull($r->json('order.courier_out.sent_at'));
        $this->assertSame('courier_out', $r->json('order.emails.0.kind'));
        $this->assertCount(1, $fcm);
        $this->assertStringContainsString('المندوب طالع لك', $fcm[0]['message']['notification']['title'] ?? json_encode($fcm[0], JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('555111', json_encode($fcm[0], JSON_UNESCAPED_UNICODE));
        // ضغطة ثانية مباشرة لا تكرر الإشعار
        $this->postJson("/api/admin/orders/$id/courier-out")->assertStatus(429);
        // يُسجّل مرة في صفحة الإشعارات، وإرسال فشل لا يبقى فيها (سيعاد)
        $this->assertSame('i'.DB::table('app_inbox')->where('customer_id', $c->id)->value('id'), $fcm[0]['message']['data']['inbox']);
        $down = true;
        $this->travel(3)->minutes();
        $this->postJson("/api/admin/orders/$id/courier-out")->assertJsonPath('ok', false);
        $this->assertSame(1, DB::table('app_inbox')->count());
        $dev = DB::table('app_devices')->insertGetId(['token' => 'tok-guest', 'platform' => 'ios', 'created_at' => now()]);
        $visitor = $this->order(['customer_phone' => '+96550000008', 'customer_email' => 'v@x.com', 'app_device_id' => $dev]);
        $this->postJson("/api/admin/orders/$visitor/courier-out")->assertJsonPath('ok', false);
        $this->assertSame(1, DB::table('app_inbox')->count());
        $down = false;
        $this->travel(3)->minutes();
        $this->postJson("/api/admin/orders/$visitor/courier-out")->assertJsonPath('ok', true);
        $this->assertSame(1, DB::table('app_inbox')->where('device_id', $dev)->count());
        // طلب زائر بدون تطبيق ← لا يمكن
        $guest = $this->order(['customer_phone' => '+96550000009', 'customer_email' => 'g@x.com']);
        $this->postJson("/api/admin/orders/$guest/courier-out")->assertStatus(422);
        // الطلب المكتمل ← لا يمكن
        DB::table('orders')->where('id', $id)->update(['status' => 'completed']);
        $this->postJson("/api/admin/orders/$id/courier-out")->assertStatus(422);
    }

    // ===== 191: تقييماتي وأسئلتي =====

    public function test_my_reviews_and_questions_show_status_and_store_reply(): void
    {
        $c = $this->customer();
        $other = $this->customer('50000002', 'o@x.com');
        $p1 = $this->product('a');
        $p2 = $this->product('b');
        $row = ['title' => null, 'author_name' => 'سالم', 'created_at' => now(), 'updated_at' => now()];
        DB::table('reviews')->insert($row + ['product_id' => $p1, 'customer_id' => $c->id, 'rating' => 5, 'body' => 'ممتاز', 'status' => 'approved', 'reply' => 'شكراً لك', 'replied_at' => now()]);
        DB::table('reviews')->insert($row + ['product_id' => $p2, 'customer_id' => $c->id, 'rating' => 2, 'body' => 'متوسط', 'status' => 'pending', 'reply' => 'مسودة']);
        DB::table('reviews')->insert($row + ['product_id' => $p1, 'customer_id' => $other->id, 'rating' => 1, 'body' => 'ليس لي', 'status' => 'approved']);
        DB::table('product_questions')->insert(['product_id' => $p1, 'customer_id' => $c->id, 'name' => 'سالم', 'question' => 'هل يدعم البلوتوث؟', 'answer' => 'نعم', 'status' => 'published', 'answered_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_questions')->insert(['product_id' => $p2, 'customer_id' => $c->id, 'name' => 'سالم', 'question' => 'متى يتوفر؟', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $this->getJson('/api/account/reviews')->assertStatus(401);
        $r = $this->actingAs($c, 'customer')->getJson('/api/account/reviews')->assertOk();
        $this->assertCount(2, $r->json('reviews'));
        $by = collect($r->json('reviews'))->keyBy('product.slug');
        $this->assertSame('شكراً لك', $by['a']['reply']);
        $this->assertSame('منشور', $by['a']['status_ar']);
        $this->assertNull($by['b']['reply'], 'رد غير منشور لا يظهر');
        $this->assertStringEndsWith('/uploads/a.webp', $by['a']['product']['image']);

        $q = collect($this->getJson('/api/account/questions')->assertOk()->json('questions'))->keyBy('product.slug');
        $this->assertCount(2, $q);
        $this->assertSame('نعم', $q['a']['answer']);
        $this->assertSame('بانتظار الإجابة', $q['b']['status_ar']);
    }

    // ===== 209: الدخول بواتساب =====

    public function test_whatsapp_login_logs_in_or_opens_registration(): void
    {
        $this->whatsapp();
        $this->customer();
        $this->getJson('/api/settings/public')->assertJsonPath('login_whatsapp', true);

        $this->postJson('/api/account/login-whatsapp', ['phone' => '050000001', 'phone_country' => 'KW'])->assertOk();
        $texts = array_values(array_filter($this->sent, fn ($d) => isset($d['text'])));
        $this->assertSame('96550000001', end($texts)['number']);
        $this->assertStringContainsString('رمز الدخول', end($texts)['text']);
        $this->postJson('/api/account/login-whatsapp/verify', ['phone' => '50000001', 'phone_country' => 'KW', 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/account/login-whatsapp/verify', ['phone' => '50000001', 'phone_country' => 'KW', 'code' => $this->code()])
            ->assertOk()->assertJsonPath('customer.email', 'c@x.com');
        $this->assertAuthenticated('customer');
        $this->postJson('/api/account/logout');

        // رقم غير مسجّل ← فتح حساب بالرقم
        $this->postJson('/api/account/login-whatsapp', ['phone' => '60000003', 'phone_country' => 'KW'])->assertOk();
        $this->postJson('/api/account/login-whatsapp/verify', ['phone' => '60000003', 'phone_country' => 'KW', 'code' => $this->code()])
            ->assertOk()->assertJsonPath('register', true)->assertJsonPath('phone', '60000003')->assertJsonPath('phone_country', 'KW');

        // طلب رمز ثانٍ لنفس الرقم مباشرة ← انتظر
        $this->postJson('/api/account/login-whatsapp', ['phone' => '60000003', 'phone_country' => 'KW'])->assertStatus(429);

        app(Settings::class)->set('customer_accounts', ['login_whatsapp' => false]);
        $this->getJson('/api/settings/public')->assertJsonPath('login_whatsapp', false);
        $this->postJson('/api/account/login-whatsapp', ['phone' => '50000001', 'phone_country' => 'KW'])->assertStatus(403);
    }

    // ===== الحسابات المحذوفة =====

    public function test_deleted_account_is_archived_with_orders_ips_and_can_be_blocked(): void
    {
        app(Settings::class)->set('customer_accounts', ['email_verification' => false]);
        $c = $this->customer();
        DB::table('customer_addresses')->insert(['customer_id' => $c->id, 'recipient' => 'سالم', 'phone' => '50000001', 'country_code' => 'KW', 'city' => 'حولي',
            'area' => 'السالمية', 'block' => '5', 'street' => '10', 'building' => '7', 'is_default' => true, 'created_at' => now(), 'updated_at' => now()]);
        $oid = $this->order(['customer_id' => $c->id, 'status' => 'completed', 'payment_method' => 'knet', 'subtotal' => 25, 'total' => 25]);
        $open = $this->order(['customer_id' => $c->id, 'status' => 'new']);
        DB::table('payments')->insert(['order_id' => $oid, 'provider' => 'myfatoorah', 'provider_ref' => 'MF-1', 'method' => 'knet', 'amount' => 25,
            'currency_code' => 'KWD', 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('app_devices')->insert(['token' => 'tok-del', 'platform' => 'android', 'app_version' => '0.11.52', 'customer_id' => $c->id, 'created_at' => now()]);

        $this->actingAs($c, 'customer')->withHeader('X-App-Platform', 'ios')
            ->deleteJson('/api/account', ['password' => 'Pass-1234', 'confirm' => 'حذف', 'reason' => 'ما أحتاجه'])->assertOk();
        $this->assertNull(Customer::find($c->id));
        $this->assertTrue(DB::table('orders')->where('id', $oid)->exists());   // الطلب باقٍ
        $d = DB::table('deleted_customers')->first();
        $this->assertSame('c@x.com', $d->email);
        $this->assertSame('+96550000001', $d->phone_full);
        $this->assertSame('ios', $d->deleted_via);
        $this->assertSame('ما أحتاجه', $d->reason);
        $this->assertSame(2, (int) $d->orders_count);
        $this->assertSame(1, (int) $d->open_orders);
        $this->assertContains('203.0.113.7', array_column(json_decode($d->ips, true), 'ip'));
        $data = json_decode($d->data, true);
        $this->assertArrayNotHasKey('password', $data['customer']);
        $this->assertSame('السالمية', $data['addresses'][0]['area']);
        $this->assertSame('MF-1', $data['payments'][0]['provider_ref']);
        $this->assertSame('0.11.52', $data['devices'][0]['app_version']);

        // لوحة التحكم
        $a = $this->owner();
        $this->actingAs($a, 'admin')->getJson('/api/admin/deleted-customers?q=203.0.113.7')->assertOk()->assertJsonPath('total', 1);
        $show = $this->getJson('/api/admin/deleted-customers/'.$d->id)->assertOk();
        $this->assertCount(2, $show->json('account.order_list'));
        $this->assertTrue($show->json('account.order_list.0.exists'));
        $this->assertSame('كي نت', collect($show->json('account.payment_methods'))->firstWhere('method', 'knet')['label']);
        // الطلب القديم يظهر عليه التنبيه
        $this->assertSame(['البريد', 'الجوال', 'عنوان IP'], $this->getJson("/api/admin/orders/$oid")->json('order.fraud.0.by'));

        // الحظر يمنع فتح حساب جديد بنفس الجوال
        $this->putJson('/api/admin/deleted-customers/'.$d->id, ['blocked' => true, 'block_note' => 'احتيال'])->assertOk()->assertJsonPath('account.blocked', true);
        $reg = ['full_name' => 'سالم', 'email' => 'new@x.com', 'phone_country' => 'KW', 'phone' => '50000001', 'password' => 'Pass-1234', 'password_confirmation' => 'Pass-1234', 'terms' => true];
        $this->postJson('/api/account/register', $reg)->assertStatus(403);

        // بعد إلغاء الحظر: يفتح حساباً، ويظهر التنبيه «مطابق لحساب محذوف» في صفحته
        $this->putJson('/api/admin/deleted-customers/'.$d->id, ['blocked' => false])->assertOk();
        $this->postJson('/api/account/register', $reg)->assertStatus(201);
        $new = Customer::where('email', 'new@x.com')->first();
        $this->actingAs($a, 'admin')->getJson('/api/admin/customers/'.$new->id)->assertOk()->assertJsonPath('fraud.0.id', $d->id)->assertJsonPath('fraud.0.by.0', 'الجوال');
        $this->getJson('/api/admin/deleted-customers/'.$d->id)->assertJsonPath('account.new_account.id', $new->id);

        // حظر IP من الأرشيف
        $this->postJson('/api/admin/deleted-customers/'.$d->id.'/block-ips', ['ips' => ['203.0.113.7', '9.9.9.9']])->assertOk();
        $this->assertTrue(DB::table('ip_blocks')->where('ip', '203.0.113.7')->exists());
        $this->assertFalse(DB::table('ip_blocks')->where('ip', '9.9.9.9')->exists(), 'فقط عناوين الحساب نفسه');
    }

    public function test_blocked_deleted_phone_cannot_order_and_staff_cannot_open_archive(): void
    {
        $c = $this->customer();
        $this->actingAs($c, 'customer')->deleteJson('/api/account', ['password' => 'Pass-1234', 'confirm' => 'حذف'])->assertOk();
        DB::table('deleted_customers')->update(['blocked' => true]);
        $this->assertNotNull(\App\Services\DeletedAccounts::blockedFor(null, null, null, '+96550000001'));
        $this->assertNotNull(\App\Services\DeletedAccounts::blockedFor(null, null, 'C@x.com'));
        $this->assertNull(\App\Services\DeletedAccounts::blockedFor('KW', '50000009', 'z@x.com'));

        $staff = Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $this->actingAs($staff, 'admin')->getJson('/api/admin/deleted-customers')->assertStatus(403);
    }
}
