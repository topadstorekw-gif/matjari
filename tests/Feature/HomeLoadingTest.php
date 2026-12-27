<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** مربعات التحميل في الرئيسية: تشغيل وإيقاف من لوحة التحكم ← واجهة المتجر ← إعدادات أخرى */
class HomeLoadingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role): void
    {
        $this->actingAs(Admin::create(['name' => $role, 'email' => $role.'@x.com', 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]), 'admin');
    }

    public function test_owner_turns_loading_squares_off_and_on(): void
    {
        $this->assertStringNotContainsString('data-quick', $this->get('/')->assertOk()->getContent());   // الافتراضي: شغالة

        $this->admin('owner');
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.home_loading', true);
        $this->putJson('/api/admin/appearance', ['home_loading' => false])->assertOk()
            ->assertJsonPath('appearance.home_loading', false)->assertJsonPath('appearance.ship_bar', true)->assertJsonPath('appearance.dark_mode', true);
        $this->assertSame(1, substr_count($this->get('/')->getContent(), 'id="productRows" data-quick'));

        // حفظ خيار ثانٍ لا يرجّعها
        $this->putJson('/api/admin/appearance', ['old_price' => false])->assertOk()->assertJsonPath('appearance.home_loading', false);
        $this->putJson('/api/admin/appearance', ['home_loading' => 'x'])->assertStatus(422);

        $this->putJson('/api/admin/appearance', ['home_loading' => true])->assertOk();
        $this->assertStringNotContainsString('data-quick', $this->get('/')->getContent());
        $this->assertStringContainsString("root.hasAttribute('data-quick')", file_get_contents(public_path('js/home.js')));
    }
}
