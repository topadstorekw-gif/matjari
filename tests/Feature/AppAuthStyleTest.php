<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شكل صفحة تسجيل الدخول في التطبيق (app_control.auth_style): من لوحة التحكم إلى settings/public */
class AppAuthStyleTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_changes_login_page_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $public = fn () => $this->getJson('/api/settings/public')->assertOk()->json('app.auth_style');

        $this->assertSame(0, $public());                                       // قبل أي اختيار: الشكل الحالي
        foreach (Settings::AUTH_STYLES as $style) {
            $this->putJson('/api/admin/app-manage/look', ['auth_style' => $style])->assertOk()
                ->assertJsonPath('control.auth_style', $style)->assertJsonPath('message', 'تم تغيير شكل صفحة تسجيل الدخول في التطبيق.');
            $this->assertSame($style, $public());
            $this->assertFileExists(public_path("images/aauth/$style.webp"));  // صورته في لوحة التحكم
        }
        // رقم غير معتمد: لا يتغير شيء
        foreach ([3, 5, 13, 17, -1, 'x'] as $bad) {
            $this->putJson('/api/admin/app-manage/look', ['auth_style' => $bad])->assertStatus(422);
        }
        $this->assertSame(16, $public());

        // تغيير شكل آخر لا يمس صفحة الدخول، والعكس
        $this->putJson('/api/admin/app-manage/look', ['nav_style' => 2])->assertOk();
        $this->assertSame(16, $public());
        $this->putJson('/api/admin/app-manage/look', ['auth_style' => 0])->assertOk()->assertJsonPath('control.nav_style', 2);

        // قيمة قديمة أو تالفة في القاعدة = الحالي
        app(Settings::class)->set('app_control', ['auth_style' => 9]);
        $this->assertSame(0, $public());
    }
}
