<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الأشكال حسب الجهاز (ديسكتوب/تابلت/هاتف): appearance.per_device + PUT admin/appearance {…_style, devices} + Seo يختار حسب نص المتصفح */
class DeviceStylesTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    private const IPAD = 'Mozilla/5.0 (iPad; CPU OS 16_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.0 Mobile/15E148 Safari/604.1';

    private const ANDROID_TAB = 'Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

    private const MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';

    private function page(string $url, string $ua, array $cookies = []): string
    {
        return $this->withHeader('User-Agent', $ua)->withUnencryptedCookies($cookies)->get($url)->getContent();
    }

    public function test_styles_per_device(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');

        // بدون devices = كل الأجهزة (السلوك القديم)
        $this->putJson('/api/admin/appearance', ['header_style' => 'light'])->assertOk()
            ->assertJsonPath('appearance.per_device.header_style', ['d' => 'light', 't' => 'light', 'm' => 'light']);

        // الهاتف فقط
        $this->putJson('/api/admin/appearance', ['header_style' => 'float', 'devices' => ['m']])->assertOk()
            ->assertJsonPath('appearance.header_style', 'light')
            ->assertJsonPath('appearance.per_device.header_style', ['d' => 'light', 't' => 'light', 'm' => 'float']);
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'tiles', 'devices' => ['t', 'm']])->assertOk();
        $this->putJson('/api/admin/appearance', ['auth_style' => 'sheet', 'devices' => ['m']])->assertOk();
        $this->putJson('/api/admin/appearance', ['minicart_style' => 'right', 'devices' => ['d']])->assertOk();
        $this->putJson('/api/admin/appearance', ['cart_style' => 'receipt', 'devices' => ['t']])->assertOk();
        $this->putJson('/api/admin/appearance', ['checkout_style' => 'split', 'devices' => ['d', 't']])->assertOk()
            ->assertJsonPath('appearance.per_device.auth_style.m', 'sheet')->assertJsonPath('appearance.per_device.auth_style.d', 'classic');
        // الحفظ الآخر لا يغيّر غيره
        $this->putJson('/api/admin/appearance', ['dark_mode' => true])->assertOk()->assertJsonPath('appearance.per_device.header_style.m', 'float');
        $this->getJson('/api/admin/appearance')->assertJsonPath('appearance.per_device.cart_style', ['d' => 'classic', 't' => 'receipt', 'm' => 'classic']);

        $this->putJson('/api/admin/appearance', ['header_style' => 'center', 'devices' => []])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['header_style' => 'center', 'devices' => ['x']])->assertStatus(422);
        $this->putJson('/api/admin/appearance', ['devices' => ['m']])->assertStatus(422);
        $this->app['auth']->forgetGuards();

        // الهاتف
        $h = $this->page('/cart', self::IPHONE);
        $this->assertStringContainsString('<html data-dv="m"', $h);
        $this->assertStringContainsString('<header class="site-header hd-float"', $h);
        $this->assertStringContainsString('<aside class="drawer dr-tiles"', $h);
        $this->assertStringContainsString('auth-overlay au-sheet', $h);
        $this->assertStringContainsString('<main class="cart-page">', $h);
        $this->assertStringContainsString('<body>', $h);
        $this->assertStringContainsString('cart-page checkout-page">', $this->page('/checkout', self::IPHONE));

        // التابلت (آيباد وأندرويد بدون Mobile)
        foreach ([self::IPAD, self::ANDROID_TAB] as $ua) {
            $h = $this->page('/cart', $ua);
            $this->assertStringContainsString('<html data-dv="t"', $h);
            $this->assertStringContainsString('<header class="site-header hd-light"', $h);
            $this->assertStringContainsString('<aside class="drawer dr-tiles"', $h);
            $this->assertStringContainsString('<main class="cart-page ct-receipt">', $h);
            $this->assertStringNotContainsString('au-sheet', $h);
            $this->assertStringContainsString('checkout-page ck-split">', $this->page('/checkout', $ua));
        }

        // الديسكتوب
        $h = $this->page('/cart', self::MAC);
        $this->assertStringContainsString('<html data-dv="d" data-dvx', $h);   // شكل الكمبيوتر غير التابلت ← السكربت يصحّح الآيباد
        $this->assertStringContainsString('<header class="site-header hd-light"', $h);
        $this->assertStringContainsString('<aside class="drawer"', $h);
        $this->assertStringContainsString('<body class="mc-right">', $h);
        $this->assertStringContainsString('<main class="cart-page">', $h);
        $this->assertStringContainsString("document.cookie='mj_dv='", $h);
        $this->assertStringContainsString('checkout-page ck-split">', $this->page('/checkout', self::MAC));

        // آيباد يرسل نص متصفح «ماك»: الكوكي mj_dv=t من السكربت ← تابلت
        $h = $this->page('/cart', self::MAC, ['mj_dv' => 't']);
        $this->assertStringContainsString('<html data-dv="t"', $h);
        $this->assertStringContainsString('<main class="cart-page ct-receipt">', $h);
        // الكوكي لا يغيّر جوالاً حقيقياً
        $this->assertStringContainsString('<html data-dv="m"', $this->page('/cart', self::IPHONE, ['mj_dv' => 'd']));

        $this->assertSame('receipt', Site::styleFor('cart_style', 't'));
    }

    public function test_product_page_style_per_device(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $id = DB::table('products')->insertGetId(['slug' => 'pp-1', 'name_ar' => 'منتج', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'PP1', 'price' => 5, 'stock_qty' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->putJson('/api/admin/appearance', ['product_style' => 'dark'])->assertOk();
        $this->putJson('/api/admin/appearance', ['product_style' => 'wide', 'devices' => ['m']])->assertOk()
            ->assertJsonPath('appearance.product_style', 'dark')->assertJsonPath('message', 'تم حفظ تصميم صفحة المنتج.')
            ->assertJsonPath('appearance.per_device.product_style', ['d' => 'dark', 't' => 'dark', 'm' => 'wide']);
        $this->putJson('/api/admin/appearance', ['product_style' => 'center', 'devices' => ['t']])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->assertStringContainsString('<main class="cart-page product-page pp-wide">', $this->page('/p/pp-1', self::IPHONE));
        $this->assertStringContainsString('<main class="cart-page product-page pp-center">', $this->page('/p/pp-1', self::IPAD));
        $this->assertStringContainsString('<main class="cart-page product-page pp-dark">', $this->page('/p/pp-1', self::MAC));
        $this->assertStringContainsString('<main class="cart-page product-page pp-center">', $this->page('/p/pp-1', self::MAC, ['mj_dv' => 't']));
        $this->assertSame('classic', Site::styleFor('cart_style', 'd'));
    }

    public function test_footer_style_per_device(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $base = ['show_quick' => true, 'show_payments' => true];
        $this->putJson('/api/admin/footer', $base + ['style' => 'black'])->assertOk()->assertJsonPath('footer_devices', ['d' => 'black', 't' => 'black', 'm' => 'black']);
        $this->putJson('/api/admin/footer', $base + ['style' => 'orange', 'devices' => ['m']])->assertOk()
            ->assertJsonPath('footer.style', 'black')->assertJsonPath('footer_devices', ['d' => 'black', 't' => 'black', 'm' => 'orange']);
        $this->putJson('/api/admin/footer', $base + ['style' => 'wave', 'devices' => ['t']])->assertOk();
        // حفظ الفوتر بدون style لا يغيّر أشكال الأجهزة
        $this->putJson('/api/admin/footer', $base + ['about' => 'نبذة'])->assertOk()->assertJsonPath('footer_devices', ['d' => 'black', 't' => 'wave', 'm' => 'orange']);
        $this->putJson('/api/admin/footer', $base + ['style' => 'wave', 'devices' => []])->assertStatus(422);
        $this->getJson('/api/admin/pages')->assertJsonPath('footer_devices.m', 'orange');
        $this->app['auth']->forgetGuards();

        $m = $this->page('/', self::IPHONE);
        $this->assertStringContainsString('<footer class="site-footer fs-orange"', $m);
        $this->assertStringContainsString('id="ftColor"', $m);   // لون الشكل 7 على الهاتف فقط
        $t = $this->page('/', self::IPAD);
        $this->assertStringContainsString('<footer class="site-footer fs-wave"', $t);
        $this->assertStringNotContainsString('id="ftColor"', $t);
        $d = $this->page('/', self::MAC);
        $this->assertStringContainsString('<footer class="site-footer fs-black"', $d);
        $this->assertStringContainsString('<html data-dv="d" data-dvx', $d);
        $this->assertStringContainsString('fs-wave', $this->page('/', self::MAC, ['mj_dv' => 't']));
    }

    public function test_same_style_everywhere_has_no_reload_flag(): void
    {
        $h = $this->withHeader('User-Agent', self::MAC)->get('/')->getContent();
        $this->assertStringContainsString('<html data-dv="d" lang=', $h);
    }
}
