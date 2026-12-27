<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** استعادة كلمة المرور برمز على واتساب */
class PasswordResetWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $s = app(Settings::class);
        $s->set('notifications', ['whatsapp_enabled' => true, 'provider' => 'evolution', 'evo_url' => 'http://127.0.0.1:8080',
            'evo_key' => Crypt::encryptString('k'), 'evo_instance' => 'topad']);
        Http::fake(function ($req) {
            $this->sent[] = $req->data();

            return Http::response(['key' => ['id' => '1']], 201);
        });
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        Customer::forceCreate(['full_name' => 'سالم', 'email' => 'a@x.com', 'phone_country' => 'KW', 'phone' => '51234567',
            'password' => 'Old-pass1', 'email_verified_at' => null, 'phone_verified_at' => now(), 'status' => 'active']);
    }

    private function code(): string
    {
        preg_match('/\*(\d{6})\*/', end($this->sent)['text'], $m);

        return $m[1];
    }

    public function test_full_flow(): void
    {
        $this->getJson('/api/settings/public')->assertJsonPath('reset_whatsapp', true);
        $this->postJson('/api/account/forgot-phone', ['phone' => '051234567', 'phone_country' => 'KW'])->assertOk();
        $this->assertSame('96551234567', end($this->sent)['number']);
        $this->postJson('/api/account/forgot-phone/verify', ['phone' => '51234567', 'phone_country' => 'KW', 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/account/forgot-phone/verify', ['phone' => '51234567', 'phone_country' => 'KW', 'code' => $this->code()])->assertOk();
        $this->postJson('/api/account/reset', ['password' => 'New-pass12', 'password_confirmation' => 'New-pass12'])->assertOk();
        $c = Customer::first();
        $this->assertTrue(Hash::check('New-pass12', $c->password));
        $this->assertNull($c->email_verified_at, 'رمز واتساب لا يفعّل البريد');
        $this->assertGuest('customer');   // لا دخول تلقائي بعد الاستعادة
    }

    public function test_unknown_number_is_generic_and_sends_nothing(): void
    {
        $this->postJson('/api/account/forgot-phone', ['phone' => '59999999', 'phone_country' => 'KW'])->assertOk()
            ->assertJsonPath('message', 'إذا كان الرقم مسجّلاً ومؤكداً لدينا، سيصلك خلال لحظات رمز من 6 أرقام على واتساب. إذا لم يصلك تواصل مع المتجر.');
        $this->assertSame([], $this->sent);
    }

    public function test_five_wrong_codes_lock_and_disabled_setting(): void
    {
        $this->postJson('/api/account/forgot-phone', ['phone' => '51234567', 'phone_country' => 'KW'])->assertOk();
        $code = $this->code();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/account/forgot-phone/verify', ['phone' => '51234567', 'phone_country' => 'KW', 'code' => '000000'])->assertStatus(422);
        }
        $this->postJson('/api/account/forgot-phone/verify', ['phone' => '51234567', 'phone_country' => 'KW', 'code' => '000000'])->assertStatus(429);
        $this->postJson('/api/account/forgot-phone/verify', ['phone' => '51234567', 'phone_country' => 'KW', 'code' => $code])->assertStatus(410);

        app(Settings::class)->set('customer_accounts', ['reset_whatsapp' => false]);
        $this->getJson('/api/settings/public')->assertJsonPath('reset_whatsapp', false);
        $this->postJson('/api/account/forgot-phone', ['phone' => '51234567', 'phone_country' => 'KW'])->assertStatus(403);
    }
}
