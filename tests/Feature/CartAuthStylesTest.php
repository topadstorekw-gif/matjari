<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** أشكال نافذة الدخول، صفحة السلة، إتمام الطلب، السلة الجانبية (لوحة التحكم ← واجهة المتجر ← إعدادات أخرى): الخادم يضيف au- ct- ck- mc- */
class CartAuthStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_cart_checkout_minicart_styles(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        foreach ([Site::AUTH_STYLES, Site::CART_STYLES, Site::CHECKOUT_STYLES, Site::MINICART_STYLES] as $list) {
            $this->assertCount(7, $list);
            $this->assertSame('classic', $list[0]);
        }
        $this->getJson('/api/admin/appearance')->assertOk()
            ->assertJsonPath('appearance.auth_style', 'classic')->assertJsonPath('appearance.cart_style', 'classic')
            ->assertJsonPath('appearance.checkout_style', 'classic')->assertJsonPath('appearance.minicart_style', 'classic');
        $cart = $this->get('/cart')->getContent();
        $this->assertStringContainsString('<div class="auth-overlay" id="authOverlay"', $cart);
        $this->assertStringContainsString('<main class="cart-page">', $cart);
        $this->assertStringContainsString('<body>', $cart);

        foreach (['auth_style' => 'شكل نافذة الدخول غير معروف.', 'cart_style' => 'شكل صفحة السلة غير معروف.', 'checkout_style' => 'شكل صفحة إتمام الطلب غير معروف.', 'minicart_style' => 'شكل السلة الجانبية غير معروف.'] as $k => $msg) {
            $this->putJson('/api/admin/appearance', [$k => 'bad'])->assertStatus(422)->assertJsonPath("error.fields.$k.0", $msg);
        }
        $this->putJson('/api/admin/appearance', ['drawer_style' => 'tiles'])->assertOk();
        $this->putJson('/api/admin/appearance', ['auth_style' => 'banner'])->assertOk()->assertJsonPath('message', 'تم حفظ الشكل.')
            ->assertJsonPath('appearance.auth_style', 'banner')->assertJsonPath('appearance.drawer_style', 'tiles');
        $this->putJson('/api/admin/appearance', ['cart_style' => 'receipt', 'checkout_style' => 'split', 'minicart_style' => 'float'])->assertOk()
            ->assertJsonPath('appearance.auth_style', 'banner');

        $cart = $this->get('/cart')->getContent();
        $this->assertStringContainsString('<div class="auth-overlay au-banner" id="authOverlay"', $cart);
        $this->assertStringContainsString('<main class="cart-page ct-receipt">', $cart);
        $this->assertStringContainsString('<body class="mc-float">', $cart);
        $co = $this->get('/checkout')->getContent();
        $this->assertStringContainsString('<main class="cart-page checkout-page ck-split">', $co);
        $this->assertStringNotContainsString('ct-receipt', $co);
        // صفحة المنتج وغيرها: شكل السلة لا يُضاف على main (product-page يستخدم cart-page)، والنافذة والسلة الجانبية في كل صفحة
        $home = $this->get('/')->getContent();
        $this->assertStringContainsString('au-banner', $home);
        $this->assertStringContainsString('<body class="mc-float">', $home);
        $this->assertStringNotContainsString('ct-receipt', $home);
        $this->assertStringNotContainsString('ct-receipt', $this->get('/track')->getContent());

        $this->putJson('/api/admin/appearance', ['auth_style' => 'classic', 'cart_style' => 'classic', 'checkout_style' => 'classic', 'minicart_style' => 'classic'])->assertOk();
        $cart = $this->get('/cart')->getContent();
        $this->assertStringNotContainsString('au-', $cart);
        $this->assertStringNotContainsString('mc-float', $cart);
        $this->assertStringContainsString('<main class="cart-page">', $cart);
    }

    /** سفاري الآيفون: الكيبورد يغطي النافذة الثابتة ولا يصغّر الصفحة، فنرفعها فوقه بـ visualViewport (كل الأشكال) */
    public function test_auth_window_stays_above_phone_keyboard(): void
    {
        $js = file_get_contents(public_path('js/main.js'));
        $this->assertStringContainsString("vv.addEventListener('resize'", $js);
        $this->assertStringContainsString("modal.addEventListener('focusin'", $js);
        // ثابتة من فوق على الجوال: الكيبورد يزيد مسافة داخلها فقط ولا يغيّر مكانها
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertStringContainsString('align-items: flex-start; padding-top: calc(var(--kb-top, 0px) + var(--au-y)) !important; }', $css);
        $this->assertStringContainsString('.auth-overlay.kb .auth-modal::after { content: ""; display: block; height: var(--kb); }', $css);
        $this->assertStringNotContainsString('padding-bottom: var(--kb)', $css);
        // سفاري ما يسحب الصفحة: نركّز بدون سحب ونوقف تركيزه الثاني بعدنا، والسحب بالإصبع لا يحرّك الصفحة وراها
        $this->assertStringContainsString('e.target.focus({ preventScroll: true });', $js);
        $this->assertStringContainsString('if (IOS) e.preventDefault();', $js);
        $this->assertStringContainsString('e.relatedTarget.focus({ preventScroll: true })', $js);
        $this->assertStringContainsString("authOverlay.addEventListener('touchmove'", $js);
        // ولا فراغ تحتها
        $this->assertStringContainsString('.auth-overlay::before {', $css);
        $this->assertStringContainsString('--au-more: 0 10vh 0 var(--au-ext), 0 20vh 0 var(--au-ext), 0 30vh 0 var(--au-ext), 0 40vh 0 var(--au-ext), 0 50vh 0 var(--au-ext), 0 60vh 0 var(--au-ext), 0 70vh 0 var(--au-ext), 0 80vh 0 var(--au-ext), 0 90vh 0 var(--au-ext); }', $css);
        $this->assertStringContainsString('.auth-overlay.au-sheet .auth-modal { box-shadow: var(--au-more),', $css);
        $this->assertStringContainsString('.auth-overlay.au-full .auth-modal { box-shadow: var(--au-more); }', $css);
        $this->assertStringContainsString('.auth-overlay { --au-ext: #181c21; }', file_get_contents(public_path('css/dark.css')));
    }

    /** النوافذ الثلاث تظهر في مكانها بتلاشٍ وحركة 26 نقطة (اختيار المالك من جواله)، ولا تنزلق من برا الشاشة */
    public function test_windows_move_smoothly(): void
    {
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertStringContainsString(':root { --win-go: 26px; --win-in: .26s cubic-bezier(.2, .6, .2, 1); --win-out: .18s ease-out; --win-fade: .18s ease-out; --win-dim: .3s ease; }', $css);
        foreach (['body.drawer-open .drawer', '.cart-drawer.open', '.auth-overlay.open .auth-modal'] as $open) {
            $this->assertMatchesRegularExpression('/^'.preg_quote($open, '/').' \{[^}]*transition: transform var\(--win-in\)/m', $css);
        }
        // التعتيم طبقة لحالها
        $this->assertStringContainsString('.auth-overlay.open::before { opacity: 1; }', $css);
        foreach (['.drawer.dr-list {', '.drawer.dr-sheet {', '.drawer.dr-chips {', '.mc-right .cart-drawer {', '.au-top .auth-modal {'] as $slide) {
            $this->assertMatchesRegularExpression('/^'.preg_quote($slide, '/').'[^}]*transform: [^;]*var\(--win-go\)/m', $css);
        }
        $this->assertDoesNotMatchRegularExpression('/^\s*\.(drawer|cart-drawer|mc-\w+ \.cart-drawer|au-\w+ \.auth-modal)[^}]*translate[XY]?\([^;]*100%/m', $css);
        // إغلاق الدخول ينتهي قبل ما ينظّف main.js مكان الكيبورد
        $this->assertStringContainsString('bye = setTimeout(clear, 320)', file_get_contents(public_path('js/main.js')));
    }
}
