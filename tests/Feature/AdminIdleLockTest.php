<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الإعدادات ← الأمان: قفل لوحة التحكم بعد عدم الاستخدام وفتحها برمز PIN (AdminLock + AdminIdleLock) */
class AdminIdleLockTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role, string $email): Admin
    {
        return Admin::create(['name' => $role, 'email' => $email, 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function login(string $email): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->postJson('/api/admin/auth/login', ['login' => $email, 'password' => 'x12345678', 'gate' => 'admin'])->assertOk()->assertJsonPath('twoFactor', false);
    }

    public function test_dashboard_locks_after_idle_and_opens_with_pin(): void
    {
        config(['app.admin_otp' => false]);
        $this->admin('owner', 'o@x.com');
        $this->admin('staff', 's@x.com');
        $this->login('o@x.com');

        // الافتراضي: القفل متوقف
        $this->getJson('/api/admin/security/lock')->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('has_pin', false)->assertJsonPath('can_toggle', true);
        // التشغيل يحتاج رمز PIN أولاً
        $this->putJson('/api/admin/security/lock', ['enabled' => true, 'seconds' => 30])->assertStatus(422)->assertJsonPath('error.code', 'pin_required');
        $this->putJson('/api/admin/security/pin', ['pin' => '12ab', 'current_password' => 'x12345678'])->assertStatus(422);
        $this->putJson('/api/admin/security/pin', ['pin' => '4321', 'current_password' => 'wrong'])->assertStatus(422);
        $this->putJson('/api/admin/security/pin', ['pin' => '4321', 'current_password' => 'x12345678'])->assertOk()->assertJsonPath('has_pin', true);
        $this->putJson('/api/admin/security/lock', ['enabled' => true, 'seconds' => 45])->assertStatus(422);
        $this->putJson('/api/admin/security/lock', ['enabled' => true, 'seconds' => 30])->assertOk()->assertJsonPath('enabled', true)->assertJsonPath('seconds', 30);
        // لا يُحذف الرمز والقفل شغّال
        $this->putJson('/api/admin/security/pin', ['pin' => null, 'current_password' => 'x12345678'])->assertStatus(422);

        $this->getJson('/api/admin/auth/me')->assertJsonPath('lock.locked', false)->assertJsonPath('lock.enabled', true);
        $this->getJson('/api/admin/devices')->assertOk();

        // الحركة (ping) تؤخر القفل
        $this->travel(25)->seconds();
        $this->postJson('/api/admin/auth/ping')->assertOk()->assertJsonPath('locked', false);
        $this->travel(25)->seconds();
        $this->getJson('/api/admin/devices')->assertOk();

        // بعد المدة بدون حركة: كل واجهات اللوحة 423 حتى الرمز
        $this->travel(60)->seconds();
        $this->getJson('/api/admin/devices')->assertStatus(423)->assertJsonPath('error.code', 'admin_locked');
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('lock.locked', true);
        $this->postJson('/api/admin/auth/ping')->assertJsonPath('locked', true);
        $this->postJson('/api/admin/auth/unlock', ['pin' => '0000'])->assertStatus(422);
        $this->postJson('/api/admin/auth/unlock', ['pin' => '4321'])->assertOk()->assertJsonPath('locked', false);
        $this->getJson('/api/admin/devices')->assertOk();

        // القفل اليدوي من الواجهة + 5 محاولات خاطئة = تسجيل خروج
        $this->postJson('/api/admin/auth/lock')->assertJsonPath('locked', true);
        $this->getJson('/api/admin/devices')->assertStatus(423);
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/admin/auth/unlock', ['pin' => '1111'])->assertStatus(422);
        }
        $this->postJson('/api/admin/auth/unlock', ['pin' => '1111'])->assertStatus(401)->assertJsonPath('error.code', 'logged_out');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/auth/me')->assertStatus(401);

        // الموظف: لا يغيّر الإعداد، وبدون رمز يفتح بكلمة المرور
        $this->login('s@x.com');
        $this->getJson('/api/admin/security/lock')->assertJsonPath('can_toggle', false)->assertJsonPath('has_pin', false);
        $this->putJson('/api/admin/security/lock', ['enabled' => false])->assertForbidden();
        $this->postJson('/api/admin/auth/lock');
        $this->getJson('/api/admin/devices')->assertStatus(423);
        $this->postJson('/api/admin/auth/unlock', ['password' => 'x12345678'])->assertOk();
        $this->getJson('/api/admin/devices')->assertOk();

        // الإيقاف: لا قفل مهما طالت المدة
        $this->login('o@x.com');
        $this->putJson('/api/admin/security/lock', ['enabled' => false])->assertOk()->assertJsonPath('enabled', false);
        $this->travel(2)->hours();
        $this->getJson('/api/admin/devices')->assertOk();
        $this->putJson('/api/admin/security/pin', ['pin' => null, 'current_password' => 'x12345678'])->assertOk()->assertJsonPath('has_pin', false);
    }

    public function test_remembered_session_without_activity_needs_pin_and_mobile_is_not_locked(): void
    {
        config(['app.admin_otp' => false]);
        $owner = $this->admin('owner', 'o@x.com');
        \App\Services\AdminLock::setPin($owner, '2468');
        app(\App\Services\Settings::class)->set('security', ['idle_lock' => true, 'idle_seconds' => 60]);

        // جلسة جديدة بدون دخول من النموذج (مثل «تذكرني» بعد إغلاق المتصفح) ← مقفلة
        $this->actingAs($owner, 'admin');
        $this->getJson('/api/admin/devices')->assertStatus(423);
        $this->postJson('/api/admin/auth/unlock', ['pin' => '2468'])->assertOk();
        $this->getJson('/api/admin/devices')->assertOk();

        // تطبيق الآيفون لا يتأثر
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $token = $this->postJson('/api/mobile/auth/login', ['login' => 'o@x.com', 'password' => 'x12345678', 'device_id' => 'dev-1', 'device_name' => 'iPhone', 'app_version' => '1.0.0'])->assertOk()->json('token');
        $this->travel(1)->hours();
        $this->withToken($token)->getJson('/api/mobile/admin/devices')->assertOk();
    }
}
