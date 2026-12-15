<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Support\DarkCss;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الوضع الليلي للمتجر: يتبع جهاز العميل، ويُشغَّل أو يُوقف من لوحة التحكم ← واجهة المتجر */
class DarkModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_generated_css_is_up_to_date(): void
    {
        foreach (DarkCss::all() as $file => $css) {
            $this->assertSame($css, file_get_contents(public_path($file)),
                "{$file} قديم: شغّل php artisan store:dark-css بعد تعديل style.css أو links.css");
        }
        $dark = file_get_contents(public_path('css/dark.css'));
        $this->assertStringContainsString('color-scheme: dark', $dark);
        // الزر الأصفر يبقى بنص غامق، والبطاقة البيضاء تصبح داكنة
        $this->assertDoesNotMatchRegularExpression('/^\.pc-add \{[^}]*\bcolor:/m', $dark);
        $this->assertMatchesRegularExpression('/^\.pc \{[^}]*background: #[0-3][0-9a-f]/m', $dark);
    }

    public function test_toggle_from_dashboard(): void
    {
        $page = fn () => $this->get('/')->assertOk()->getContent();
        // مفعّل افتراضياً، ويُطبَّق فقط على شاشة جهاز داكن
        $this->assertStringContainsString('href="/css/dark.css?v=', $page());
        $this->assertStringContainsString('media="screen and (prefers-color-scheme: dark)"', $page());
        $this->assertStringContainsString('<meta name="color-scheme" content="light dark">', $page());
        $this->assertStringContainsString('/css/links-dark.css', $this->get('/links')->getContent());

        $this->actingAs(Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]), 'admin');
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.dark_mode', true);
        $this->putJson('/api/admin/appearance', ['dark_mode' => false])->assertForbidden();

        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->putJson('/api/admin/appearance', ['dark_mode' => 'x'])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['dark_mode' => false])->assertOk()->assertJsonPath('appearance.dark_mode', false);
        $this->assertStringNotContainsString('dark.css', $page());
        $this->assertStringNotContainsString('color-scheme', $page());

        $this->putJson('/api/admin/appearance', ['dark_mode' => true])->assertOk();
        $this->assertStringContainsString('/css/dark.css', $page());

        // السعر السابق: مفعّل افتراضياً، وإيقافه يضيف CSS يخفي المشطوب ولا يغيّر الوضع الليلي
        $this->assertStringNotContainsString('noOldPrice', $page());
        $this->putJson('/api/admin/appearance', [])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['old_price' => false])->assertOk()
            ->assertJsonPath('appearance.old_price', false)->assertJsonPath('appearance.dark_mode', true);
        $this->assertStringContainsString('<style id="noOldPrice">', $page());
        $this->assertStringContainsString('noOldPrice', $this->get('/cart')->getContent());
        $this->assertStringNotContainsString('noOldPrice', $this->get('/links')->getContent());
        $this->getJson('/api/admin/appearance')->assertJsonPath('appearance.old_price', false);
        $this->putJson('/api/admin/appearance', ['dark_mode' => false])->assertOk()->assertJsonPath('appearance.old_price', false);
        $this->putJson('/api/admin/appearance', ['old_price' => true, 'dark_mode' => true])->assertOk();
        $this->assertStringNotContainsString('noOldPrice', $page());
        $this->assertStringContainsString('/css/dark.css', $page());
    }
}
