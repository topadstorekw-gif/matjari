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

    /** النوافذ الثلاث (الأقسام، السلة، الدخول) تظهر وتختفي فوراً بدون أي حركة، بطلب المالك */
    public function test_windows_open_without_motion(): void
    {
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertStringNotContainsString('--win-', $css);
        // أي قاعدة على النافذة نفسها أو تعتيمها: لا transition ولا animation ولا تصغير
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', preg_replace('~/\*.*?\*/~s', '', $css), $rules, PREG_SET_ORDER);
        $seen = 0;
        foreach ($rules as [, $selector, $body]) {
            if (! preg_match('/(\.drawer|\.cart-drawer|\.auth-modal|\.auth-overlay|\.drawer-overlay|\.cart-overlay)(\.[\w-]+)*(::before)?\s*(,|$)/', trim($selector))) {
                continue;
            }
            $seen++;
            $this->assertDoesNotMatchRegularExpression('/\btransition: (?!none|visibility 0s \.3s;)|\banimation: (?!none)|\bscale\(/', $body, trim($selector));
        }
        $this->assertGreaterThan(20, $seen);
        // التعتيم يختفي فوراً لكنه يستقبل الضغط 0.3 ثانية، حتى لا تروح ضغطة الإغلاق المزدوجة للصفحة وراه. وأقصر من مؤقت main.js
        foreach (['.drawer-overlay', '.cart-overlay', '.auth-overlay'] as $dim) {
            $this->assertMatchesRegularExpression('/^'.preg_quote($dim, '/').' \{[^}]*visibility: hidden; transition: visibility 0s \.3s;/m', $css);
        }
        foreach (['body.drawer-open .drawer-overlay', '.cart-overlay.open', '.auth-overlay.open'] as $open) {
            $this->assertMatchesRegularExpression('/^'.preg_quote($open, '/').' \{[^}]*visibility: visible; transition: none; \}/m', $css);
        }
        $this->assertStringContainsString('bye = setTimeout(clear, 320)', file_get_contents(public_path('js/main.js')));
    }

    /** الأقسام والسلة ثلاثة أرباع شاشة الجوال، والأقسام بدون شريط تمرير على اللمس */
    public function test_side_windows_take_three_quarters_of_the_phone(): void
    {
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertMatchesRegularExpression('/^\.drawer\.dr-list \{[^}]*width: min\(400px, max\(75vw, 260px\)\);/m', $css);
        $this->assertMatchesRegularExpression('/^\.cart-drawer \{[^}]*width: min\(420px, max\(75vw, 300px\)\);/m', $css);
        $this->assertMatchesRegularExpression('/^\.cd-row \{[^}]*flex-wrap: wrap;/m', $css);
        $this->assertStringContainsString('body:not([class*="mc-"]) .cd-actions { display: flex; flex-wrap: wrap; }', $css);
        $this->assertStringContainsString("@media (pointer: coarse) {\n  .drawer-body { scrollbar-width: none; }\n  .drawer-body::-webkit-scrollbar { display: none; }\n}", $css);
    }
}
