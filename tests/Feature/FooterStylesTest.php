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

    public function test_footer_color_and_icons(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $base = ['show_quick' => true, 'show_payments' => true];

        // اللون: الافتراضي رمادي، ويطبَّق فقط على الشكل 7
        $this->getJson('/api/admin/pages')->assertJsonPath('footer.color', '#f2f3f5')->assertJsonStructure(['footer_icons' => [['name', 'label', 'svg']], 'footer_columns']);
        $this->putJson('/api/admin/footer', $base + ['color' => 'red'])->assertStatus(422)->assertJsonPath('error.fields.color.0', 'اللون غير صحيح.');
        $this->putJson('/api/admin/footer', $base + ['style' => 'wave', 'color' => '#FFFFFF'])->assertOk()->assertJsonPath('footer.color', '#ffffff');
        $this->assertStringNotContainsString('id="ftColor"', $this->get('/')->getContent());
        $this->putJson('/api/admin/footer', $base + ['style' => 'orange'])->assertOk()->assertJsonPath('footer.color', '#ffffff');
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('<footer class="site-footer fs-orange"', $html);
        $this->assertMatchesRegularExpression('/<style id="ftColor">[^<]*--fo-bg:#ffffff/', $html);

        // الأيقونات: لعنوان القسم (col1/col2/quick) ولكل رابط، أو بدون
        $this->putJson('/api/admin/footer', $base + ['icons' => ['col1' => 'rocket']])->assertStatus(422);
        $this->assertSame('أيقونة غير معروفة.', $this->putJson('/api/admin/footer', $base + ['icons' => ['col1' => 'rocket']])->json('error.fields')['icons.col1'][0] ?? null);
        $cols = $this->getJson('/api/site')->json('footer.columns');
        $link = $cols[0]['links'][0]['url'];
        $r = $this->putJson('/api/admin/footer', $base + ['icons' => ['col1' => 'info', $link => 'truck', 'quick' => '']])->assertOk();
        $this->assertSame(['col1' => 'info', $link => 'truck'], $r->json('footer.icons'));
        $cols = $this->getJson('/api/site')->json('footer.columns');
        $this->assertStringContainsString('<', $cols[0]['icon']);
        $this->assertStringContainsString('<', $cols[0]['links'][0]['icon']);
        $this->assertNull(collect($cols)->firstWhere('key', 'quick')['icon'] ?? null);

        // الحفظ بدون icons/color يبقيهما
        $this->putJson('/api/admin/footer', $base + ['about' => 'نبذة'])->assertOk()->assertJsonPath('footer.icons.col1', 'info')->assertJsonPath('footer.color', '#ffffff');
    }
}
