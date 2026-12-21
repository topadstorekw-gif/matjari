<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «حمّل تطبيق المتجر» في الفوتر: footer.show_apps / ios_url / android_url (الفارغ = رابط صفحة Bio) ← /api/site footer.apps */
class FooterAppsTest extends TestCase
{
    use RefreshDatabase;

    public function test_footer_app_buttons(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $base = ['show_quick' => true, 'show_payments' => true];

        // الافتراضي: مفعّل بدون روابط = لا يظهر
        $this->getJson('/api/admin/pages')->assertJsonPath('footer.show_apps', true)->assertJsonPath('footer.ios_url', '');
        $this->assertNull($this->getJson('/api/site')->json('footer.apps'));

        // روابط صفحة Bio تُستخدم إذا روابط الفوتر فارغة (وحفظ Bio يحدّث الفوتر)
        app(Settings::class)->set('bio', ['ios_url' => 'https://apps.apple.com/app/id1', 'android_url' => '']);
        \App\Services\Site::flush();
        $this->getJson('/api/site')->assertJsonPath('footer.apps', ['title' => 'حمّل تطبيق المتجر', 'ios' => 'https://apps.apple.com/app/id1', 'android' => null]);

        // رابط غير https مرفوض
        $this->putJson('/api/admin/footer', $base + ['android_url' => 'http://x.com'])->assertStatus(422)
            ->assertJsonPath('error.fields.android_url.0', 'الصق رابط التطبيق من Google Play كاملاً (يبدأ بـ https://).');

        // رابط الفوتر أولاً
        $this->putJson('/api/admin/footer', $base + ['ios_url' => ' https://apps.apple.com/app/id2 ', 'android_url' => 'https://play.google.com/store/apps/details?id=a'])
            ->assertOk()->assertJsonPath('footer.ios_url', 'https://apps.apple.com/app/id2');
        $this->getJson('/api/site')->assertJsonPath('footer.apps.ios', 'https://apps.apple.com/app/id2')
            ->assertJsonPath('footer.apps.android', 'https://play.google.com/store/apps/details?id=a');

        // الحفظ بدون الحقول (تطبيق الإدارة) يبقي الروابط
        $this->putJson('/api/admin/footer', $base + ['about' => 'نبذة'])->assertOk()->assertJsonPath('footer.ios_url', 'https://apps.apple.com/app/id2');

        // الإيقاف
        $this->putJson('/api/admin/footer', $base + ['show_apps' => false])->assertOk();
        $this->assertNull($this->getJson('/api/site')->json('footer.apps'));

        // روابط تطبيق الجوال (app/config) من الفوتر
        $this->assertSame('https://apps.apple.com/app/id2', app(Settings::class)->appControl()['ios_url']);
    }
}
