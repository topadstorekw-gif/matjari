<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\BioPage;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شكل صفحة Bio من لوحة التحكم ← صفحة Bio: bio.style، والخادم يضيف bs-<style> على body في /links */
class BioStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_bio_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $body = Settings::DEFAULTS['bio'];
        unset($body['style']);

        // الافتراضي: الكلاسيكي بدون كلاس
        $this->assertStringContainsString('<body class="bl">', $this->get('/links')->getContent());
        $this->getJson('/api/admin/bio')->assertJsonPath('bio.style', 'classic')->assertJsonPath('styles', BioPage::STYLES);
        $this->assertCount(11, BioPage::STYLES);

        $this->putJson('/api/admin/bio', $body + ['style' => 'bad'])->assertStatus(422)->assertJsonPath('error.fields.style.0', 'شكل الصفحة غير معروف.');
        $this->putJson('/api/admin/bio', $body + ['style' => 'neon'])->assertOk()->assertJsonPath('bio.style', 'neon');
        $html = $this->get('/links')->getContent();
        $this->assertStringContainsString('<body class="bl bs-neon">', $html);
        $this->assertStringContainsString('"style":"neon"', $html);

        // الحفظ بدون style يبقي الشكل السابق
        $this->putJson('/api/admin/bio', $body + ['name' => 'اسم'])->assertOk()->assertJsonPath('bio.style', 'neon');

        // المعاينة تأخذ الشكل غير المحفوظ، والقيمة الغريبة = الكلاسيكي
        $this->postJson('/api/admin/bio/preview', ['style' => 'retro'])->assertOk()->assertJsonPath('config.style', 'retro');
        $this->postJson('/api/admin/bio/preview', ['style' => '"><script>'])->assertOk()->assertJsonPath('config.style', 'classic');
        $this->assertSame('neon', app(Settings::class)->get('bio')['style']);

        $this->putJson('/api/admin/bio', $body + ['style' => 'classic'])->assertOk();
        $this->assertStringContainsString('<body class="bl">', $this->get('/links')->getContent());
    }
}
