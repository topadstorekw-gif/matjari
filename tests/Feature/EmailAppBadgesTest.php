<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerAuthController;
use App\Http\Controllers\OrderController;
use App\Mail\BackInStockEmail;
use App\Mail\OrderEmail;
use App\Mail\StoreEmail;
use App\Models\Admin;
use App\Models\Customer;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** «حمّل تطبيق المتجر» في آخر كل بريد يصل للعميل بنفس روابط الفوتر، ولا يظهر في رسائل المدير */
class EmailAppBadgesTest extends TestCase
{
    use RefreshDatabase;

    private const IOS = 'https://apps.apple.com/kw/app/id1234567890';

    private const PLAY = 'https://play.google.com/store/apps/details?id=com.example.shop&hl=ar';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
    }

    private function links(string $ios, string $android, bool $show = true): void
    {
        $s = app(Settings::class);
        $s->set('footer', ['ios_url' => $ios, 'android_url' => $android, 'show_apps' => $show] + $s->get('footer'));
    }

    private function mails(): array
    {
        $id = DB::table('orders')->insertGetId([
            'order_number' => (string) random_int(100000, 999999), 'status' => 'new', 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'discount' => 0, 'shipping_fee' => 2, 'total' => 12, 'customer_name' => 'سالم', 'customer_email' => '', 'customer_phone' => '+96551234567',
            'shipping_country' => 'KW', 'shipping_address' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $o = app(OrderController::class)->present(DB::table('orders')->find($id));
        $m = ['stock' => new BackInStockEmail(['name' => 'سماعة', 'url' => 'https://x/p', 'image' => null, 'price' => 5, 'old' => null], 'متجري', 'https://x'),
            'action' => new StoreEmail('ع', 'ع', ['س'], app: true)];
        foreach (['placed', 'status', 'updated'] as $k) {
            $m[$k] = new OrderEmail($o, $k, 'https://x/order');
        }

        return [$m, ['admin' => new StoreEmail('ع', 'ع', ['س']), 'admin_new' => new OrderEmail($o, 'admin_new', 'https://x/dashboard')]];
    }

    private function text($mail): string
    {
        $c = $mail->content();

        return view($c->text, $mail->buildViewData() + $c->with)->render();
    }

    public function test_badges_follow_footer_links_in_customer_emails_only(): void
    {
        [$customer, $admin] = $this->mails();
        foreach ([[self::IOS, self::PLAY], [self::IOS, ''], ['', self::PLAY], ['', '']] as [$ios, $play]) {
            $this->links($ios, $play);
            foreach ($customer as $k => $m) {
                $html = $m->render();
                $this->assertSame($ios ? 1 : 0, substr_count($html, '/images/ml/appstore.png'), "$k ios");
                $this->assertSame($play ? 1 : 0, substr_count($html, '/images/ml/googleplay.png'), "$k play");
                $this->assertSame($ios || $play ? 1 : 0, substr_count($html, 'حمّل تطبيق'), $k);
                $text = $this->text($m);
                $this->assertSame((bool) $ios, str_contains($text, 'App Store: '.self::IOS), "$k text");
                $this->assertSame((bool) $play, str_contains($text, 'Google Play: '.self::PLAY), "$k text");
                $this->assertSame($ios || $play, str_contains($text, 'حمّل تطبيق'), "$k text");
            }
            foreach ($admin as $k => $m) {
                $this->assertStringNotContainsString('حمّل تطبيق', $m->render(), $k);
                $this->assertStringNotContainsString('حمّل تطبيق', $this->text($m), $k);
            }
        }
        $this->assertStringContainsString('href="'.self::IOS.'"', tap($customer['status'], fn () => $this->links(self::IOS, ''))->render());
        $this->links(self::IOS, self::PLAY, false);   // مطفي من الفوتر
        $this->assertStringNotContainsString('حمّل تطبيق', $customer['placed']->render());
        $this->assertFileExists(public_path('images/ml/appstore.png'));
        $this->assertFileExists(public_path('images/ml/googleplay.png'));
    }

    public function test_account_emails_carry_it_and_admin_code_does_not(): void
    {
        Mail::fake();
        config(['app.admin_otp' => true]);
        app(Settings::class)->set('mail', ['host' => 'smtp.example.com', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from_address' => 'a@example.com', 'from_name' => '']);
        $c = Customer::create(['full_name' => 'سارة', 'email' => 'c@example.com', 'phone' => '51234567', 'phone_country' => 'KW', 'password' => bcrypt('x12345678'), 'is_active' => true]);
        app(CustomerAuthController::class)->sendResetLink($c);
        app(CustomerAuthController::class)->sendVerification($c);
        $this->assertCount(2, Mail::sent(StoreEmail::class, fn ($m) => $m->app));

        Admin::create(['name' => 'A', 'email' => 'owner@example.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->postJson('/api/admin/auth/login', ['login' => 'owner@example.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertOk();
        $this->assertCount(1, Mail::sent(StoreEmail::class, fn ($m) => $m->hasTo('owner@example.com') && ! $m->app));
    }
}
