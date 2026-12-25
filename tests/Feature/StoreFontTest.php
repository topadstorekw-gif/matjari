<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** خط المتجر: لوحة التحكم ← واجهة المتجر ← إعدادات أخرى ← الخطوط */
class StoreFontTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role): void
    {
        $this->actingAs(Admin::create(['name' => $role, 'email' => $role.'@x.com', 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]), 'admin');
    }

    public function test_font_changes_every_store_page(): void
    {
        // الافتراضي: المتجر كما هو (خط جهاز العميل) بدون أي ملف خط
        $this->assertStringNotContainsString('storeFont', $this->get('/')->assertOk()->getContent());

        $this->admin('owner');
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.font', 'default');

        $files = ['cairo' => ['cairo'], 'plex' => ['ibmplex-arabic-regular', 'ibmplex-arabic-bold'],
            'almarai' => ['almarai-arabic-regular', 'almarai-latin-regular', 'almarai-arabic-bold', 'almarai-latin-bold']];
        $this->assertSame(Site::FONTS, ['default', ...array_keys($files)]);
        foreach ($files as $font => $list) {
            $this->putJson('/api/admin/appearance', ['font' => $font])->assertOk()->assertJsonPath('appearance.font', $font);
            foreach (['/', '/cart', '/checkout', '/account', '/search', '/deals', '/brands', '/track', '/links', '/no-such-page'] as $url) {
                $html = $this->get($url)->getContent();
                $this->assertSame(1, substr_count($html, '<style id="storeFont">'), "$font $url");
                foreach ($list as $f) {
                    $this->assertStringContainsString("url(/fonts/$f.woff2)", $html);
                }
            }
            foreach ($list as $f) {
                $this->assertSame('wOF2', file_get_contents(public_path("fonts/$f.woff2"), false, null, 0, 4));
            }
            // الخط المختار فقط
            $this->assertSame(count($list), substr_count($html, '@font-face'));
        }

        // لوحة التحكم وصفحة الدخول لا تتأثر
        $this->assertStringNotContainsString('storeFont', (string) file_get_contents($this->get('/admin')->baseResponse->getFile()->getPathname()));

        $this->putJson('/api/admin/appearance', ['font' => 'default'])->assertOk();
        $this->assertStringNotContainsString('storeFont', $this->get('/')->getContent());
    }

    public function test_only_known_fonts_and_other_settings_stay(): void
    {
        $this->admin('owner');
        $this->putJson('/api/admin/appearance', ['old_price' => false, 'wa_size' => 80])->assertOk();
        $this->putJson('/api/admin/appearance', ['font' => 'comic'])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['font' => 'cairo'])->assertOk()
            ->assertJsonPath('appearance.old_price', false)->assertJsonPath('appearance.wa_size', 80)->assertJsonPath('appearance.dark_mode', true);
        // حفظ خيار ثاني لا يرجّع الخط
        $this->putJson('/api/admin/appearance', ['dark_mode' => false])->assertOk()->assertJsonPath('appearance.font', 'cairo');

        // قيمة غريبة محفوظة = خط الجهاز
        app(Settings::class)->set('appearance', ['font' => 'x']);
        $this->assertSame('default', Site::font());
        $this->assertStringNotContainsString('storeFont', $this->get('/')->getContent());

        $this->admin('staff');
        $this->putJson('/api/admin/appearance', ['font' => 'plex'])->assertForbidden();
    }
}
