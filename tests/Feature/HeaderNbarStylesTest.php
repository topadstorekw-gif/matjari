<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شكل الهيدر والشريط السفلي (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى): appearance.header_style / nbar_style، والخادم يضيف hd-<style> و nb-<style> */
class HeaderNbarStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_and_nbar_styles(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->assertCount(7, Site::HEADER_STYLES);
        $this->assertCount(7, Site::NBAR_STYLES);
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.header_style', 'classic')->assertJsonPath('appearance.nbar_style', 'classic');
        $home = $this->get('/')->getContent();
        $this->assertStringContainsString('<header class="site-header" id="top">', $home);
        $this->assertStringContainsString('<nav class="nbar" ', $home);

        $this->putJson('/api/admin/appearance', ['header_style' => 'bad'])->assertStatus(422)->assertJsonPath('error.fields.header_style.0', 'شكل الهيدر غير معروف.');
        $this->putJson('/api/admin/appearance', ['nbar_style' => 'bad'])->assertStatus(422)->assertJsonPath('error.fields.nbar_style.0', 'شكل الشريط السفلي غير معروف.');
        $this->putJson('/api/admin/appearance', ['product_style' => 'card'])->assertOk();
        $this->putJson('/api/admin/appearance', ['header_style' => 'float'])->assertOk()
            ->assertJsonPath('appearance.header_style', 'float')->assertJsonPath('appearance.nbar_style', 'classic')
            ->assertJsonPath('appearance.product_style', 'card')->assertJsonPath('message', 'تم حفظ الشكل.');
        $this->putJson('/api/admin/appearance', ['nbar_style' => 'center'])->assertOk()
            ->assertJsonPath('appearance.header_style', 'float')->assertJsonPath('appearance.nbar_style', 'center');

        foreach (['/', '/cart', '/track'] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertStringContainsString('<header class="site-header hd-float"', $html, $url);
            $this->assertStringContainsString('<nav class="nbar nb-center"', $html, $url);
        }

        // شكل نافذة الأقسام
        $this->assertCount(7, Site::DRAWER_STYLES);
        $this->assertStringContainsString('<aside class="drawer" ', $this->get('/')->getContent());
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'bad'])->assertStatus(422)->assertJsonPath('error.fields.drawer_style.0', 'شكل نافذة الأقسام غير معروف.');
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'chips'])->assertOk()->assertJsonPath('appearance.drawer_style', 'chips')->assertJsonPath('appearance.nbar_style', 'center');
        foreach (['/', '/cart', '/search'] as $url) {
            $this->assertStringContainsString('<aside class="drawer dr-chips" ', $this->get($url)->getContent(), $url);
        }
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'classic'])->assertOk();
        $this->assertStringNotContainsString('dr-chips', $this->get('/')->getContent());

        // تغيير مفتاح آخر يبقيهما، والرجوع للأصلي يزيل الكلاس
        $this->putJson('/api/admin/appearance', ['old_price' => false])->assertOk()->assertJsonPath('appearance.nbar_style', 'center');
        $this->putJson('/api/admin/appearance', ['header_style' => 'classic', 'nbar_style' => 'classic'])->assertOk();
        $home = $this->get('/')->getContent();
        $this->assertStringNotContainsString('hd-', $home);
        $this->assertStringNotContainsString('nb-center', $home);
    }

    public function test_nbar_hides_on_scroll_switch(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'nh@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.nbar_hide', false);
        $this->assertStringNotContainsString('nbar-hide.js', $this->get('/')->getContent());
        $this->putJson('/api/admin/appearance', ['nbar_hide' => 'x'])->assertStatus(422);

        $this->putJson('/api/admin/appearance', ['nbar_hide' => true])->assertOk()->assertJsonPath('appearance.nbar_hide', true);
        foreach (Site::NBAR_STYLES as $st) {   // كل الأشكال، وتغيير الشكل لا يوقف الخيار
            $this->putJson('/api/admin/appearance', ['nbar_style' => $st])->assertOk()->assertJsonPath('appearance.nbar_hide', true);
            $this->assertSame(1, substr_count($this->get('/')->getContent(), '/js/nbar-hide.js?v='), $st);
        }
        // السلة وإتمام الطلب: الشريط ثابت (زر الدفع فوقه)
        $this->assertStringNotContainsString('nbar-hide.js', $this->get('/cart')->getContent());
        $this->assertStringNotContainsString('nbar-hide.js', $this->get('/checkout')->getContent());

        $this->putJson('/api/admin/appearance', ['nbar_hide' => false])->assertOk();
        $this->assertStringNotContainsString('nbar-hide.js', $this->get('/')->getContent());
    }
}
