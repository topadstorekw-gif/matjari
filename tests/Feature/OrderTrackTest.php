<?php

namespace Tests\Feature;

use App\Http\Controllers\OrderController;
use App\Mail\StoreEmail;
use App\Models\Admin;
use App\Models\Customer;
use App\Services\Settings;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** تتبع الطلب (/track) وانتهاء رابط الطلب بعد 24 ساعة */
class OrderTrackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
    }

    private function order(array $over = []): object
    {
        $id = DB::table('orders')->insertGetId($over + [
            'order_number' => (string) random_int(100000, 999999), 'status' => 'processing', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'discount' => 0, 'shipping_fee' => 2, 'total' => 12,
            'customer_name' => 'سالم علي', 'customer_email' => 'Buyer@X.com', 'customer_phone' => '+96551234567', 'shipping_country' => 'KW',
            'shipping_address' => json_encode(['country_name' => 'الكويت'], JSON_UNESCAPED_UNICODE),
            'created_at' => now()->subDays(3), 'updated_at' => now(),
        ]);
        DB::table('order_items')->insert(['order_id' => $id, 'name_ar' => 'سماعة', 'sku' => 'S1', 'unit_price' => 5, 'qty' => 2, 'line_total' => 10]);

        return DB::table('orders')->find($id);
    }

    private function link(object $o): array
    {
        $k = OrderController::key($o);

        return ["/api/orders/view?n={$o->order_number}&k={$k}", "/api/orders/invoice.pdf?n={$o->order_number}&k={$k}"];
    }

    public function test_link_works_for_24_hours_then_needs_login_or_tracking(): void
    {
        $fresh = $this->order(['created_at' => now()->subHours(2)]);
        $this->getJson($this->link($fresh)[0])->assertOk();

        $old = $this->order();
        [$view, $pdf] = $this->link($old);
        $this->getJson($view)->assertStatus(403)->assertJsonPath('error.code', 'order_link_expired');
        $this->get($pdf)->assertRedirect(app(OrderController::class)->viewUrl($old));
        $this->getJson(str_replace('&k=', '&k=x', $view))->assertNotFound();   // المفتاح الخاطئ يبقى 404

        // الدخول بالجوال (بدون مفتاح الدولة) يفتح الرابط لهذا المتصفح
        $this->postJson('/api/track-order/lookup', ['order' => '#'.$old->order_number, 'contact' => '5123 4567'])
            ->assertOk()->assertJsonPath('orders.0.number', $old->order_number)->assertJsonPath('orders.0.items', 2);
        $this->getJson($view)->assertOk();
        $this->assertStringStartsWith('%PDF', $this->get($pdf)->assertOk()->getContent());
    }

    public function test_lookup_by_email_and_wrong_data(): void
    {
        $o = $this->order();
        $this->postJson('/api/track-order/lookup', ['order' => $o->order_number, 'contact' => 'buyer@x.com'])->assertOk();
        $this->postJson('/api/track-order/lookup', ['order' => $o->order_number, 'contact' => 'other@x.com'])->assertNotFound();
        $this->postJson('/api/track-order/lookup', ['order' => $o->order_number, 'contact' => '99999999'])->assertNotFound();
        $this->postJson('/api/track-order/lookup', ['order' => '000001', 'contact' => '51234567'])->assertNotFound();
        $this->postJson('/api/track-order/lookup', ['order' => $o->order_number, 'contact' => '123'])->assertStatus(422);
    }

    public function test_owner_and_admin_can_open_old_link(): void
    {
        $c = Customer::forceCreate(['full_name' => 'سالم', 'email' => 's@x.com', 'phone_country' => 'KW', 'phone' => '51234567', 'password' => bcrypt('x12345678'), 'status' => 'active', 'email_verified_at' => now()]);
        $o = $this->order(['customer_id' => $c->id]);
        $other = $this->order();
        $this->actingAs($c, 'customer');
        $this->getJson($this->link($o)[0])->assertOk();
        $this->getJson($this->link($other)[0])->assertStatus(403);

        $admin = Admin::create(['name' => 'A', 'email' => 'a@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->getJson($this->link($other)[0])->assertOk();
    }

    public function test_email_code_lists_all_orders(): void
    {
        app(Settings::class)->set('mail', ['host' => 'smtp.test', 'from_address' => 'store@test.com']);
        Mail::fake();
        $c = Customer::forceCreate(['full_name' => 'سالم', 'email' => 'acc@x.com', 'phone_country' => 'KW', 'phone' => '51234567', 'password' => bcrypt('x12345678'), 'status' => 'active', 'email_verified_at' => now()]);
        $a = $this->order();
        $b = $this->order(['customer_email' => 'old@x.com', 'customer_id' => $c->id]);
        $this->order(['customer_email' => 'someone@else.com', 'customer_phone' => '+96599998888']);

        // بريد لا طلبات له: نفس الرد ولا رسالة
        $this->postJson('/api/track-order/send', ['contact' => 'nobody@x.com'])->assertOk()->assertJsonPath('channel', 'email');
        Mail::assertNothingSent();

        $this->postJson('/api/track-order/send', ['contact' => 'BUYER@x.com'])->assertOk();
        $code = null;
        Mail::assertSent(StoreEmail::class, function ($m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('buyer@x.com');
        });
        $this->postJson('/api/track-order/send', ['contact' => 'buyer@x.com'])->assertStatus(429);   // مرة كل 60 ثانية

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson('/api/track-order/verify', ['contact' => 'buyer@x.com', 'code' => $wrong])->assertStatus(422);
        $r = $this->postJson('/api/track-order/verify', ['contact' => 'buyer@x.com', 'code' => $code])->assertOk();
        $this->assertSame([$a->order_number], array_column($r->json('orders'), 'number'));
        $this->getJson($this->link($a)[0])->assertOk();
        $this->getJson($this->link($b)[0])->assertStatus(403);
        // الرمز لمرة واحدة
        $this->postJson('/api/track-order/verify', ['contact' => 'buyer@x.com', 'code' => $code])->assertStatus(422);

        // بريد الحساب يجمع طلبات الحساب
        $this->travel(2)->minutes();
        $this->postJson('/api/track-order/send', ['contact' => 'acc@x.com'])->assertOk();
        Mail::assertSent(StoreEmail::class, function ($m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('acc@x.com');
        });
        $r = $this->postJson('/api/track-order/verify', ['contact' => 'acc@x.com', 'code' => $code])->assertOk();
        $this->assertSame([$b->order_number], array_column($r->json('orders'), 'number'));
    }

    public function test_whatsapp_code_goes_to_order_phone_and_locks_after_5_tries(): void
    {
        app(Settings::class)->set('notifications', [
            'whatsapp_enabled' => true, 'provider' => 'evolution', 'evo_url' => 'http://127.0.0.1:8080',
            'evo_key' => Crypt::encryptString('k-1'), 'evo_instance' => 'topad',
        ]);
        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            if (str_contains($req->url(), '/chat/whatsappNumbers/')) {
                return Http::response([['exists' => true, 'jid' => '96551234567@s.whatsapp.net']]);
            }
            $sent[] = $req->data();

            return Http::response(['key' => ['id' => 'x']], 201);
        });
        $o = $this->order();
        $this->postJson('/api/track-order/send', ['contact' => '0096551234567'])->assertOk()->assertJsonPath('channel', 'whatsapp');
        $this->assertCount(1, $sent);
        $this->assertSame('96551234567', $sent[0]['number']);
        preg_match('/\*(\d{6})\*/', $sent[0]['text'], $m);
        $this->assertNotEmpty($m);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/track-order/verify', ['contact' => '51234567', 'code' => $m[1] === '000000' ? '111111' : '000000'])->assertStatus(422);
        }
        // بعد 5 محاولات خاطئة يُلغى الرمز حتى الصحيح
        $this->postJson('/api/track-order/verify', ['contact' => '51234567', 'code' => $m[1]])->assertStatus(422);
        $this->getJson($this->link($o)[0])->assertStatus(403);
    }

    public function test_track_page_and_footer_link(): void
    {
        $this->get('/track')->assertOk()->assertSee('tkOrderForm', false)->assertSee('js/track.js', false);
        $cols = Site::data()['footer']['columns'] ?? [];
        $links = collect($cols)->pluck('links')->flatten(1);
        $this->assertTrue($links->contains(fn ($l) => ($l['url'] ?? '') === '/track'));
    }
}
