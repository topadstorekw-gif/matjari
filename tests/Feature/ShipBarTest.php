<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شريط الشحن أعلى المتجر (App\Services\ShipBar) + التشغيل/الإيقاف appearance.ship_bar */
class ShipBarTest extends TestCase
{
    use RefreshDatabase;

    public function test_ship_bar_shows_above_header_and_can_be_turned_off(): void
    {
        foreach (['/', '/cart', '/search', '/track', '/brands'] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertSame(1, substr_count($html, 'id="shipBar"'), $url);
            $this->assertSame(3, substr_count($html, 'class="snb snb-'), $url);
            $this->assertMatchesRegularExpression('#id="shipBar".*?</script>\s*<header class="site-header#s', $html, $url);
            $this->assertStringContainsString('/js/ship-bar.js', $html, $url);
            $this->assertStringContainsString('<bdi dir="ltr">2-3</bdi> ساعات', $html, $url);
            $this->assertStringContainsString('3 أيام عمل', $html, $url);
            $this->assertStringContainsString('توصيل سريع وآمن لجميع الطلبات', $html, $url);
        }
        $this->assertStringNotContainsString('id="shipBar"', $this->get('/links')->getContent());
        $this->getJson('/api/settings/public')->assertJsonPath('app.ship_bar', true);

        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.ship_bar', true);
        $this->putJson('/api/admin/appearance', ['ship_bar' => false])->assertOk()
            ->assertJsonPath('appearance.ship_bar', false)->assertJsonPath('appearance.dark_mode', true)
            ->assertJsonPath('message', 'تم إيقاف شريط الشحن: لا يظهر في المتجر.');
        $this->assertStringNotContainsString('id="shipBar"', $this->get('/')->getContent());
        $this->assertStringNotContainsString('ship-bar.js', $this->get('/cart')->getContent());
        $this->getJson('/api/settings/public')->assertJsonPath('app.ship_bar', false);

        // مفتاح آخر يبقيه مطفياً
        $this->putJson('/api/admin/appearance', ['old_price' => false])->assertOk()->assertJsonPath('appearance.ship_bar', false);
        $this->putJson('/api/admin/appearance', ['ship_bar' => 'x'])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['ship_bar' => true])->assertOk()->assertJsonPath('message', 'تم تشغيل شريط الشحن أعلى المتجر.');
        $this->assertStringContainsString('id="shipBar"', $this->get('/')->getContent());
    }
}
