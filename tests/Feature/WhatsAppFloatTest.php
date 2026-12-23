<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** زر واتساب العائم في المتجر (Seo::waFloat) + حجمه appearance.wa_size (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى) */
class WhatsAppFloatTest extends TestCase
{
    use RefreshDatabase;

    public function test_whatsapp_float_button_and_size(): void
    {
        $s = app(Settings::class);
        $s->set('store', ['phone' => ''] + $s->get('store'));
        $s->set('footer', ['whatsapp' => ''] + $s->get('footer'));
        $this->assertStringNotContainsString('id="waFloat"', $this->get('/')->getContent());

        $s->set('footer', ['whatsapp' => '96551234567'] + $s->get('footer'));
        foreach (['/', '/cart', '/search', '/track'] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertSame(1, substr_count($html, 'id="waFloat"'), $url);
            $this->assertStringContainsString('href="https://wa.me/96551234567"', $html, $url);
            $this->assertStringContainsString('style="--wf-s:1"', $html, $url);
            $this->assertStringContainsString('/js/wa-float.js', $html, $url);
        }
        $this->assertStringNotContainsString('id="waFloat"', $this->get('/links')->getContent());

        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.wa_size', 100);
        $this->putJson('/api/admin/appearance', ['wa_size' => 200])->assertStatus(422)->assertJsonPath('error.fields.wa_size.0', 'حجم زر واتساب بين 60% و 160%.');
        $this->putJson('/api/admin/appearance', ['wa_size' => 130])->assertOk()
            ->assertJsonPath('appearance.wa_size', 130)->assertJsonPath('appearance.dark_mode', true)->assertJsonPath('message', 'تم حفظ حجم زر واتساب: 130%.');
        $this->assertStringContainsString('style="--wf-s:1.3"', $this->get('/')->getContent());
        // مفتاح آخر يبقي الحجم
        $this->putJson('/api/admin/appearance', ['old_price' => false])->assertOk()->assertJsonPath('appearance.wa_size', 130);
    }

    public function test_whatsapp_float_can_be_turned_off(): void
    {
        $s = app(Settings::class);
        $s->set('footer', ['whatsapp' => '96551234567'] + $s->get('footer'));
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.wa_float', true);
        $this->putJson('/api/admin/appearance', ['wa_size' => 120])->assertOk();
        $this->putJson('/api/admin/appearance', ['wa_float' => false])->assertOk()->assertJsonPath('appearance.wa_float', false)->assertJsonPath('appearance.wa_size', 120);
        foreach (['/', '/cart', '/search'] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertStringNotContainsString('id="waFloat"', $html, $url);
            $this->assertStringNotContainsString('wa-float.js', $html, $url);
        }
        $this->assertSame('96551234567', app(Settings::class)->get('footer')['whatsapp']);   // روابط الفوتر لا تتأثر
        $this->putJson('/api/admin/appearance', ['wa_float' => true])->assertOk();
        $this->assertStringContainsString('style="--wf-s:1.2"', $this->get('/')->getContent());
    }
}
