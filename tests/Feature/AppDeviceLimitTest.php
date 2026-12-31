<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** حساب العميل على 3 أجهزة في التطبيق، والخروج من جهاز لا يخرّج الباقي (App\Services\CustomerDevices) */
class AppDeviceLimitTest extends TestCase
{
    use RefreshDatabase;

    /** كوكيز كل جوال */
    private array $jars = [];

    private Customer $c;

    private bool $web = false;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        config(['session.driver' => 'database']);
        $this->c = Customer::forceCreate(['full_name' => 'محمد العلي', 'email' => 'name@example.com', 'phone_country' => 'KW', 'phone' => '51234567', 'password' => bcrypt('x12345678'), 'status' => 'active', 'email_verified_at' => now()]);
    }

    /** طلب من جوال له كوكيزه، مثل جوال حقيقي */
    private function via(string $phone, string $method, string $path, array $data = []): \Illuminate\Testing\TestResponse
    {
        Auth::forgetGuards();
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance(\Illuminate\Session\Middleware\StartSession::class);   // جلسة جوال لا تختلط بجلسة ثانٍ
        $this->app['cookie']->flushQueuedCookies();
        $this->defaultCookies = $this->unencryptedCookies = [];
        $r = $this->withCredentials()->withUnencryptedCookies($this->jars[$phone] ?? [])->json($method, "/api/$path", $data, $this->web ? [] : ['X-App-Platform' => 'ios']);
        foreach ($r->headers->getCookies() as $k) {
            if ($k->getExpiresTime() && $k->getExpiresTime() < time()) {
                unset($this->jars[$phone][$k->getName()]);
            } else {
                $this->jars[$phone][$k->getName()] = $k->getValue();
            }
        }

        return $r;
    }

    private function token(string $phone): string
    {
        return str_repeat($phone, 40);
    }

    private function login(string $phone, bool $open = true): void
    {
        $this->via($phone, 'POST', 'account/login', ['email' => 'name@example.com', 'password' => 'x12345678', 'remember' => true])->assertOk();
        if ($open) {
            $this->assertSame($this->c->id, $this->me($phone));   // أول طلب بعد الدخول
        }
    }

    private function register(string $phone, ?string $token = null, ?string $old = null): \Illuminate\Testing\TestResponse
    {
        return $this->via($phone, 'POST', 'app/devices', ['token' => $token ?? $this->token($phone), 'old' => $old, 'platform' => 'ios', 'app_version' => '1.0.31'])->assertOk();
    }

    private function me(string $phone): ?int
    {
        return $this->via($phone, 'GET', 'account/me')->json('customer.id');
    }

    private function linked(): array
    {
        return DB::table('app_devices')->where('customer_id', $this->c->id)->orderBy('id')->pluck('token')->map(fn ($t) => $t[0])->all();
    }

    /** الجلسة تنتهي بعد ساعات، ويبقى «تذكّرني» */
    private function sessionsExpire(): void
    {
        DB::table('sessions')->delete();
    }

    public function test_fourth_phone_signs_out_the_least_used_one_only(): void
    {
        foreach (['a', 'b', 'c'] as $p) {
            $this->login($p);
            $this->register($p)->assertJsonPath('customer', $this->c->id);
            $this->travel(10)->minutes();
        }
        $this->assertSame(['a', 'b', 'c'], $this->linked());
        $this->assertSame($this->c->id, $this->me('a'));   // استُخدم الآن، فالأقدم b
        $this->travel(10)->minutes();
        $this->login('d');
        $this->assertSame(['a', 'c'], $this->linked());   // إشعارات الحساب تقف عنه فوراً
        $this->register('d')->assertJsonPath('customer', $this->c->id);
        $this->assertSame(['a', 'c', 'd'], $this->linked());

        // b يخرج فعلياً عند أول طلب، والسبب يظهر مرة واحدة، ولا يرجع بـ «تذكّرني»
        $this->via('b', 'GET', 'account/orders')->assertStatus(401);
        $this->via('b', 'GET', 'account/me')->assertJsonPath('customer', null)->assertJsonPath('signed_out', true);
        $this->via('b', 'GET', 'account/me')->assertJsonPath('customer', null)->assertJsonMissingPath('signed_out');
        $this->register('b')->assertJsonPath('customer', null);
        $this->sessionsExpire();
        $this->assertNull($this->me('b'));
        foreach (['a', 'c', 'd'] as $p) {
            $this->assertSame($this->c->id, $this->me($p), $p);
        }

        // دخوله من جديد مسموح ويخرج الأقدم، وبعد انتهاء الجلسة يبقى داخلاً
        $this->travel(10)->minutes();
        $this->login('b');
        $this->register('b')->assertJsonPath('customer', $this->c->id);
        $this->assertCount(3, $this->linked());
        $this->assertContains('b', $this->linked());
        $this->sessionsExpire();
        $this->assertSame($this->c->id, $this->me('b'));
        $this->assertSame(3, DB::table('customer_devices')->whereNull('signed_out_at')->count());
    }

    public function test_signed_out_phone_with_a_copied_remember_cookie_stays_out(): void
    {
        foreach (['a', 'b', 'c', 'd'] as $p) {
            $this->login($p);
            $before ??= $this->jars['a'];
            $this->travel(10)->minutes();
        }
        $this->jars['a'] = $before;   // رد قديم رجّع الكوكيز: الفحص مع كل طلب
        $this->assertNull($this->me('a'));
        $this->jars['a'] = $before;
        $this->sessionsExpire();
        $this->assertNull($this->me('a'));
    }

    public function test_phones_logged_in_before_this_feature_are_counted_when_opened(): void
    {
        foreach (['a', 'b', 'c', 'd'] as $p) {
            $this->login($p, false);
            unset($this->jars[$p]['mj_app']);
        }
        DB::table('customer_devices')->delete();
        foreach (['a', 'b', 'c', 'd'] as $p) {
            $this->assertSame($this->c->id, $this->me($p));
            $this->assertSame($this->c->id, $this->me($p));   // لا يُحسب مرتين
            $this->travel(10)->minutes();
        }
        $this->assertSame(4, DB::table('customer_devices')->count());
        $this->assertNull($this->me('a'));
        foreach (['b', 'c', 'd'] as $p) {
            $this->assertSame($this->c->id, $this->me($p), $p);
        }
    }

    public function test_old_push_tokens_leave_the_account(): void
    {
        foreach (range(1, 9) as $i) {
            DB::table('app_devices')->insert(['token' => str_repeat((string) $i, 40), 'platform' => 'ios', 'customer_id' => $this->c->id, 'created_at' => now(), 'last_seen_at' => now()->subDays(10 - $i)]);
        }
        $this->login('x');
        $this->register('x');
        $this->assertSame(['8', '9', 'x'], $this->linked());
        $this->assertSame(10, DB::table('app_devices')->count());   // لا يُحذف شيء
    }

    public function test_lost_replies_do_not_count_the_same_phone_twice(): void
    {
        foreach (['a', 'b', 'c'] as $p) {
            $this->login($p);
            $this->travel(10)->minutes();
        }
        unset($this->jars['c']['mj_app']);
        DB::table('customer_devices')->orderByDesc('id')->limit(1)->delete();
        foreach ([1, 2, 3] as $i) {   // الرد ضاع: الكوكي لم يصل للجوال
            $this->me('c');
            unset($this->jars['c']['mj_app']);
        }
        $this->login('c', false);
        unset($this->jars['c']['mj_app']);
        $this->login('c');
        foreach (['a', 'b', 'c'] as $p) {
            $this->assertSame($this->c->id, $this->me($p), $p);
        }
    }

    public function test_phone_that_left_without_telling_frees_its_place(): void
    {
        foreach (['a', 'b', 'c'] as $p) {
            $this->login($p);
            $this->register($p);
            $this->travel(10)->minutes();
        }
        $this->jars['c'] = ['mj_app' => $this->jars['c']['mj_app']];   // خروج بدون إنترنت: بقي تعريف الجوال فقط
        $this->via('c', 'GET', 'account/me')->assertJsonPath('customer', null)->assertJsonMissingPath('signed_out');
        $this->assertSame(['a', 'b'], $this->linked());
        $this->login('d');
        foreach (['a', 'b', 'd'] as $p) {
            $this->assertSame($this->c->id, $this->me($p), $p);
        }
        $this->via('c', 'GET', 'account/me')->assertJsonMissingPath('signed_out');
    }

    public function test_login_again_in_the_same_session_after_a_new_password(): void
    {
        $this->login('a');
        $this->via('a', 'POST', 'account/logout')->assertOk();
        $this->c->forceFill(['password' => 'Yy12345678'])->save();
        $this->via('a', 'POST', 'account/login', ['email' => 'name@example.com', 'password' => 'Yy12345678', 'remember' => true])->assertOk();
        $this->assertSame($this->c->id, $this->me('a'));
        $this->register('a')->assertJsonPath('customer', $this->c->id);
    }

    public function test_website_is_not_counted(): void
    {
        $this->web = true;
        foreach (['p', 'q', 'r', 's', 't'] as $p) {
            $this->login($p);
        }
        foreach (['p', 'q', 'r', 's', 't'] as $p) {
            $this->assertSame($this->c->id, $this->me($p), $p);
        }
        $this->assertSame(0, DB::table('customer_devices')->count());
    }

    public function test_logout_on_one_phone_keeps_the_others(): void
    {
        foreach (['a', 'b'] as $p) {
            $this->login($p);
            $this->register($p);
        }
        $this->via('a', 'POST', 'account/logout')->assertOk();
        $this->assertSame(['b'], $this->linked());
        $this->assertNull($this->me('a'));
        $this->sessionsExpire();
        $this->assertNull($this->me('a'));
        $this->assertSame($this->c->id, $this->me('b'));
        $this->register('b')->assertJsonPath('customer', $this->c->id);
        $this->register('a')->assertJsonPath('customer', null);
        $this->assertSame(1, DB::table('customer_devices')->count());
    }

    public function test_new_token_of_the_same_phone_takes_one_place(): void
    {
        $this->login('a');
        $this->register('a');
        $this->register('a', $this->token('n'));   // سُجّل الجديد قبل نقل القديم
        $this->register('a', $this->token('n'), $this->token('a'));
        $this->assertSame(['n'], $this->linked());
    }

    public function test_another_customer_on_the_same_phone(): void
    {
        $o = Customer::forceCreate(['full_name' => 'سالم', 'email' => 'two@example.com', 'phone_country' => 'KW', 'phone' => '51234568', 'password' => bcrypt('x12345678'), 'status' => 'active', 'email_verified_at' => now()]);
        $this->login('a');
        $this->register('a');
        $this->via('a', 'POST', 'account/login', ['email' => 'two@example.com', 'password' => 'x12345678', 'remember' => true])->assertOk();
        $this->assertSame($o->id, $this->me('a'));
        $this->register('a')->assertJsonPath('customer', $o->id);
        $this->assertSame([], $this->linked());
        $this->assertSame([$o->id], DB::table('customer_devices')->pluck('customer_id')->all());
    }

    public function test_password_change_signs_out_the_other_phones_and_keeps_this_one(): void
    {
        foreach (['a', 'b'] as $p) {
            $this->login($p);
        }
        $this->via('a', 'PUT', 'account/password', ['current_password' => 'x12345678', 'password' => 'Yy12345678', 'password_confirmation' => 'Yy12345678'])->assertOk();
        $this->assertSame($this->c->id, $this->me('a'));
        $this->assertNull($this->me('b'));
        $this->sessionsExpire();
        $this->assertNull($this->me('b'));
        $this->assertSame($this->c->id, $this->me('a'));
    }

    public function test_account_opened_in_the_app_stays_logged_in(): void
    {
        app(\App\Services\Settings::class)->set('customer_accounts', ['email_verification' => false]);
        $this->via('a', 'POST', 'account/register', ['full_name' => 'محمد العلي', 'email' => 'new@example.com', 'phone_country' => 'KW', 'phone' => '51234569',
            'password' => 'Yy12345678', 'password_confirmation' => 'Yy12345678', 'terms' => true])->assertSuccessful();
        $this->sessionsExpire();
        $this->assertNotNull($this->me('a'));
    }
}
