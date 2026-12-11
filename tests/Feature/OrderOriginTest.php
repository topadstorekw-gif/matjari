<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\TrafficSource;
use App\Services\UserAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مصدر الطلب: الموقع/أندرويد/آيفون، القناة (جوجل، تيك توك، واتساب…)، IP والجهاز والمتصفح — للمالك والمدير */
class OrderOriginTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE_IG = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 312.0.0.32.112';
    private const ANDROID = 'Mozilla/5.0 (Linux; Android 14; SM-S918B Build/UP1A.231005.007) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36';
    private const WIN = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
    }

    private function product(): int
    {
        $id = DB::table('products')->insertGetId(['slug' => 'p1', 'name_ar' => 'سماعة', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'S1', 'price' => 10, 'stock_qty' => 50, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function body(int $pid): array
    {
        return [
            'token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => [['id' => "db-{$pid}", 'qty' => 1, 'price' => 10]],
            'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => 12,
            'name' => 'سالم علي', 'phone' => '+96551234567', 'email' => 'buyer@x.com', 'governorate' => 'العاصمة', 'area' => 'الشامية',
            'block' => '1', 'street' => '2', 'house' => '3',
        ];
    }

    private function admin(string $role): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    /** قيمة الكوكي بعد فك تشفير Laravel */
    private function plain($cookie): string
    {
        return \Illuminate\Cookie\CookieValuePrefix::remove(decrypt($cookie->getValue(), false));
    }

    public function test_user_agent_and_channels(): void
    {
        $p = UserAgent::parse(self::IPHONE_IG);
        $this->assertSame(['iOS', '17.2', 'instagram', 'mobile'], [$p['os'], $p['os_version'], $p['in_app'], $p['type']]);
        $this->assertSame('آيفون · iOS 17.2 · متصفح إنستغرام الداخلي', UserAgent::describe($p));
        $a = UserAgent::parse(self::ANDROID);
        $this->assertSame(['Android', '14', 'Chrome', '120', 'SM-S918B'], [$a['os'], $a['os_version'], $a['browser'], $a['browser_version'], $a['model']]);
        $this->assertSame('كمبيوتر · Windows 10/11 · Chrome 121', UserAgent::describe(UserAgent::parse(self::WIN)));

        foreach (['www.google.com.kw' => 'google', 'www.tiktok.com' => 'tiktok', 'l.instagram.com' => 'instagram', 'lm.facebook.com' => 'facebook',
            'wa.me' => 'whatsapp', 'web.whatsapp.com' => 'whatsapp', 't.co' => 'x', 'snapchat.com' => 'snapchat', 'example.org' => 'referral'] as $host => $ch) {
            $this->assertSame($ch, TrafficSource::channelOfHost($host), $host);
        }
    }

    public function test_web_order_keeps_source_ip_and_device(): void
    {
        $pid = $this->product();
        // دخل من إعلان تيك توك ثم تصفّح المتجر داخلياً ثم طلب
        $r = $this->withHeaders(['User-Agent' => self::ANDROID])->get('/?utm_source=tiktok&utm_medium=paid&utm_campaign=winter');
        $cookie = collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === TrafficSource::COOKIE);
        $this->assertNotNull($cookie, 'لم تُحفظ كوكي المصدر');
        $this->assertSame('tiktok', json_decode($this->plain($cookie), true)['ch']);
        $this->withCredentials()->withCookie(TrafficSource::COOKIE, $this->plain($cookie))
            ->withHeaders(['User-Agent' => self::ANDROID, 'Referer' => 'http://localhost/checkout', 'Accept-Language' => 'ar-KW,ar;q=0.9'])
            ->withServerVariables(['REMOTE_ADDR' => '93.184.216.34'])
            ->postJson('/api/orders', $this->body($pid))->assertCreated();
        $o = DB::table('orders')->latest('id')->first();
        $this->assertSame('tiktok', $o->channel);
        $this->assertSame('93.184.216.34', $o->client_ip);
        $this->assertSame('web', $o->source);

        // صفحة الطلب في اللوحة: المالك يرى كل التفاصيل
        $this->actingAs($this->admin('owner'), 'admin');
        $g = $this->getJson("/api/admin/orders/{$o->id}")->assertOk()->json('order.origin');
        $this->assertSame('الموقع', $g['platform_label']);
        $this->assertSame('تيك توك', $g['channel_label']);
        $this->assertSame('winter', $g['utm']['campaign']);
        $this->assertSame('93.184.216.34', $g['ip']);
        $this->assertStringContainsString('Android 14', $g['device']);
        $this->assertSame('ar-KW,ar;q=0.9', $g['lang']);
        // الفلتر والبحث بالـ IP
        $this->getJson('/api/admin/orders?channel=tiktok')->assertJsonCount(1, 'orders')->assertJsonPath('orders.0.channel_label', 'تيك توك')
            ->assertJsonPath('channels.0.code', 'tiktok');
        $this->getJson('/api/admin/orders?channel=google')->assertJsonCount(0, 'orders');
        $this->getJson('/api/admin/orders?q=93.184.216.34')->assertJsonCount(1, 'orders');

        // الموظف: المنصة والقناة فقط بدون IP والجهاز
        $this->actingAs($this->admin('staff'), 'admin');
        $s = $this->getJson("/api/admin/orders/{$o->id}")->assertOk()->json('order.origin');
        $this->assertSame('تيك توك', $s['channel_label']);
        $this->assertArrayNotHasKey('ip', $s);
        $this->assertArrayNotHasKey('ua', $s);
    }

    public function test_referrer_instagram_inapp_and_direct(): void
    {
        $pid = $this->product();
        // من بحث جوجل
        $r = $this->withHeaders(['Referer' => 'https://www.google.com/', 'User-Agent' => self::WIN])->get('/');
        $c = collect($r->headers->getCookies())->first(fn ($c) => $c->getName() === TrafficSource::COOKIE);
        $this->assertSame('google', json_decode($this->plain($c), true)['ch']);

        // متصفح إنستغرام الداخلي بدون Referer
        $this->flushHeaders()->withHeaders(['User-Agent' => self::IPHONE_IG])->postJson('/api/orders', $this->body($pid))->assertCreated();
        $this->assertSame('instagram', DB::table('orders')->latest('id')->value('channel'));

        // بدون أي معلومات = دخول مباشر
        $this->flushHeaders()->withHeaders(['User-Agent' => self::WIN])->postJson('/api/orders', $this->body($pid))->assertCreated();
        $this->assertSame('direct', DB::table('orders')->latest('id')->value('channel'));
    }

    public function test_app_order_platform(): void
    {
        $pid = $this->product();
        $this->withHeaders(['X-App-Platform' => 'ios', 'X-App-Version' => '0.11.0', 'X-Device-Model' => 'iPhone15,2', 'User-Agent' => 'Dart/3.5 (dart:io)'])
            ->postJson('/api/orders', $this->body($pid))->assertCreated();
        $o = DB::table('orders')->latest('id')->first();
        $this->assertSame(['ios', 'app'], [$o->source, $o->channel]);
        $this->actingAs($this->admin('owner'), 'admin');
        $this->getJson("/api/admin/orders/{$o->id}")->assertJsonPath('order.origin.platform_label', 'تطبيق آيفون')
            ->assertJsonPath('order.origin.app.version', '0.11.0')->assertJsonPath('order.origin.app.model', 'iPhone15,2');
        $this->getJson('/api/admin/orders?channel=ios')->assertJsonCount(1, 'orders');
        $this->getJson('/api/admin/orders?channel=android')->assertJsonCount(0, 'orders');
    }
}
