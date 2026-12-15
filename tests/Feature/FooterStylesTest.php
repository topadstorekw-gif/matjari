<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شكل الفوتر من لوحة التحكم ← الصفحات والفوتر: footer.style، والخادم يضيف fs-<style> على footer.site-footer في كل صفحات المتجر */
class FooterStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_footer_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $base = ['show_quick' => true, 'show_payments' => true];

        // الافتراضي: الكلاسيكي بدون كلاس
        $this->assertStringContainsString('<footer class="site-footer" id="siteFooter"', $this->get('/')->getContent());
        $this->getJson('/api/admin/pages')->assertJsonPath('footer.style', 'classic');

        $this->putJson('/api/admin/footer', $base + ['style' => 'neon'])->assertStatus(422)->assertJsonPath('error.fields.style.0', 'شكل الفوتر غير معروف.');
        $this->putJson('/api/admin/footer', $base + ['style' => 'wave'])->assertOk()->assertJsonPath('footer.style', 'wave');
        foreach (['/', '/cart', '/search', '/track'] as $url) {
            $this->assertStringContainsString('<footer class="site-footer fs-wave" id="siteFooter"', $this->get($url)->getContent(), $url);
        }

        // الحفظ بدون style يبقي الشكل السابق
        $this->putJson('/api/admin/footer', $base + ['about' => 'نبذة'])->assertOk()->assertJsonPath('footer.style', 'wave');
        $this->putJson('/api/admin/footer', $base + ['style' => 'classic'])->assertOk();
        $this->assertStringContainsString('<footer class="site-footer" id="siteFooter"', $this->get('/')->getContent());
    }
}
