<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** الإعدادات ← الأمان: المالك يشغّل/يوقف رمز التحقق (OTP) لدخول لوحة التحكم — security.admin_otp */
class AdminOtpToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_turn_admin_otp_off_and_on(): void
    {
        config(['app.admin_otp' => true]);
        Mail::fake();
        app(Settings::class)->set('mail', ['host' => 'smtp.test', 'from_address' => 'shop@x.com']);
        $owner = Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $manager = Admin::create(['name' => 'M', 'email' => 'm@x.com', 'password' => bcrypt('x12345678'), 'role' => 'manager', 'is_active' => true]);

        // الافتراضي: مفعّل ← جهاز جديد يحتاج الرمز
        $this->postJson('/api/admin/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertOk()->assertJsonPath('twoFactor', true);

        $this->actingAs($manager, 'admin');
        $this->getJson('/api/admin/devices')->assertOk()->assertJsonPath('otp', true)->assertJsonPath('can_toggle', false);
        $this->putJson('/api/admin/security/otp', ['enabled' => false, 'current_password' => 'x12345678'])->assertForbidden();

        $this->actingAs($owner, 'admin');
        $this->getJson('/api/admin/devices')->assertJsonPath('can_toggle', true);
        // الإيقاف يحتاج كلمة المرور الحالية
        $this->putJson('/api/admin/security/otp', ['enabled' => false])->assertStatus(422)->assertJsonPath('error.fields.current_password', 'كلمة المرور الحالية غير صحيحة.');
        $this->putJson('/api/admin/security/otp', ['enabled' => false, 'current_password' => 'x12345678'])->assertOk()->assertJsonPath('otp', false);
        $this->getJson('/api/admin/devices')->assertJsonPath('otp', false);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->postJson('/api/admin/auth/logout');
        $this->postJson('/api/admin/auth/login', ['login' => 'm@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertOk()->assertJsonPath('twoFactor', false);
        $this->postJson('/api/mobile/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678', 'device_id' => 'dev-1', 'device_name' => 'iPhone', 'app_version' => '1.0.0'])->assertOk()->assertJsonMissingPath('twoFactor');

        // التشغيل بدون كلمة مرور
        $this->actingAs($owner, 'admin');
        $this->putJson('/api/admin/security/otp', ['enabled' => true])->assertOk()->assertJsonPath('otp', true);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->postJson('/api/admin/auth/login', ['login' => 'm@x.com', 'password' => 'x12345678', 'gate' => 'admin'])->assertOk()->assertJsonPath('twoFactor', true);
    }
}
