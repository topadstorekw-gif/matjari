<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «عرض المتجر»: appearance.per_device.page_width ← <html data-pw="full"> لكل الصفحات عدا الرئيسية حسب الجهاز، وزر الشبكة والقائمة في صفحات المنتجات */
class PageWidthTest extends TestCase
{
    use RefreshDatabase;

    private const UA = [
        'm' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
        't' => 'Mozilla/5.0 (iPad; CPU OS 16_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.0 Mobile/15E148 Safari/604.1',
        'd' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
    ];

    private function html(string $url, string $dv, array $cookies = []): string
    {
        return $this->withHeader('User-Agent', self::UA[$dv] ?? $dv)->withUnencryptedCookies($cookies)->get($url)->getContent();
    }

    private function login(string $role = 'owner'): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => $role.'@example.com', 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]), 'admin');
    }

    public function test_box_by_default_and_full_per_device(): void
    {
        foreach (['m', 't', 'd'] as $dv) {
            $this->assertStringNotContainsString('data-pw', $this->html('/cart', $dv));
        }
        $this->login();
        $this->getJson('/api/admin/appearance')->assertOk()->assertJsonPath('appearance.per_device.page_width', ['d' => 'classic', 't' => 'classic', 'm' => 'classic']);
        $this->putJson('/api/admin/appearance', ['page_width' => 'full', 'devices' => ['m']])->assertOk()
            ->assertJsonPath('appearance.per_device.page_width', ['d' => 'classic', 't' => 'classic', 'm' => 'full']);
        $this->putJson('/api/admin/appearance', ['page_width' => 'full', 'devices' => ['t']])->assertOk()
            ->assertJsonPath('appearance.per_device.page_width', ['d' => 'classic', 't' => 'full', 'm' => 'full']);

        foreach (['/cart', '/checkout', '/account', '/track', '/order', '/search', '/products', '/deals', '/brands'] as $url) {
            $this->assertStringContainsString('data-pw="full"', $this->html($url, 'm'), $url);
            $this->assertStringContainsString('data-pw="full"', $this->html($url, 't'), $url);
            $this->assertStringNotContainsString('data-pw', $this->html($url, 'd'), $url);
        }
        // الرئيسية لا تتأثر أبداً
        foreach (['m', 't', 'd'] as $dv) {
            $this->assertStringNotContainsString('data-pw', $this->html('/', $dv));
        }
        // آيباد يقول إنه «ماك»: الكوكي يعرّفه، وقبله السكربت يصحّحه (data-dvx)
        $mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';
        $this->assertMatchesRegularExpression('#<html data-dv="d" data-dvx(?! data-pw)#', $this->html('/cart', $mac));
        $this->assertStringContainsString('data-dv="t" data-dvx data-pw="full"', $this->html('/cart', $mac, ['mj_dv' => 't']));

        // الرجوع لـ Box
        $this->putJson('/api/admin/appearance', ['page_width' => 'classic', 'devices' => ['m']])->assertOk();
        $this->assertStringNotContainsString('data-pw', $this->html('/cart', 'm'));
    }

    public function test_validation_and_roles(): void
    {
        $this->login();
        $this->putJson('/api/admin/appearance', ['page_width' => 'wide'])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['page_width' => 'full', 'devices' => ['x']])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->login('staff');
        $this->putJson('/api/admin/appearance', ['page_width' => 'full'])->assertStatus(403);
    }

    public function test_grid_list_switch_on_product_pages_only(): void
    {
        foreach (['/search', '/products', '/deals'] as $url) {
            $h = $this->html($url, 'm');
            $this->assertSame(1, substr_count($h, 'class="vwt"'), $url);
            $this->assertStringContainsString("localStorage.getItem('mj-view')", $h);
            $this->assertStringContainsString('js/list-view.js', $h);
            // اختيار «قائمة» يُطبَّق قبل رسم الصفحة
            $this->assertLessThan(strpos($h, '<body'), strpos($h, "'vw-list'"));
        }
        $this->assertStringNotContainsString('list-view.js', $this->html('/cart', 'm'));
    }
}
