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

    /** الأقسام والسلة والدخول بحركة واحدة فقط (مقاسة من أمازون)، بطلب المالك */
    public function test_windows_motion(): void
    {
        $css = file_get_contents(public_path('css/style.css'));
        $plain = preg_replace('~/\*.*?\*/~s', '', $css);
        $motion = [
            '.drawer, .cart-drawer { visibility: hidden; transform: var(--off); will-change: transform; transition: transform .25s ease-in-out, visibility 0s .25s; }',
            'body.drawer-open .drawer, .cart-drawer.open { visibility: visible; transform: var(--on); transition: transform .25s ease-in-out, visibility 0s; }',
            '.drawer-overlay, .cart-overlay { position: fixed; inset: 0; opacity: .105; visibility: hidden; transition: opacity .25s ease-in-out, visibility 0s .25s; }',
            'body.drawer-open .drawer-overlay, .cart-overlay.open { opacity: 1; visibility: visible; transition: opacity .25s ease-in-out, visibility 0s; }',
        ];
        array_push($motion, 'visibility: hidden; transition: visibility 0s .25s;', '.auth-overlay.open { visibility: visible; transition: visibility 0s; }',
            'opacity: 0; transition: opacity .25s ease-in-out;', 'transform: var(--off); transition: transform .25s ease-in-out;',
            '@media (prefers-reduced-motion: reduce) and (pointer: coarse) { .auth-overlay, .auth-overlay.open, .auth-overlay::before, .auth-modal { transition: none; } }');
        foreach ($motion as $rule) {
            $this->assertSame(1, substr_count($plain, $rule), $rule);
            $plain = str_replace($rule, '', $plain);
        }
        // غيرها: ولا شكل يضيف حركة، ولا يكتب transform بنفسه (يلغي الانزلاق)، ولا شفافية (تحت 0.1 يظهر محتوى الصفحة فوق الهيدر في سفاري 26)
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $plain, $rules, PREG_SET_ORDER);
        $seen = 0;
        foreach ($rules as [, $selector, $body]) {
            if (! preg_match('/(\.drawer|\.cart-drawer|\.auth-modal|\.auth-overlay|\.drawer-overlay|\.cart-overlay)(\.[\w-]+)*(::before)?\s*(,|$)/', trim($selector))) {
                continue;
            }
            $seen++;
            $this->assertDoesNotMatchRegularExpression('/\btransition: (?!none)|\banimation: (?!none)|\bscale\(/', $body, trim($selector));
            if (! str_contains($selector, 'auth-')) {
                $this->assertDoesNotMatchRegularExpression('/(^|[\s;])(transform|opacity):/', $body, trim($selector));
            }
        }
        $this->assertGreaterThan(20, $seen);
        // «تقليل الحركة» يوقفها على الجوال فقط (ويندوز يطفّي تأثيرات الحركة في أجهزة كثيرة)
        $this->assertStringContainsString("@media (prefers-reduced-motion: reduce) and (pointer: coarse) {\n  .drawer, .cart-drawer,", $css);
        // كل شكل له مكان خارج الشاشة
        foreach (['dr-list', 'dr-sheet', 'dr-full', 'dr-chips'] as $style) {
            $this->assertMatchesRegularExpression('/^\.drawer\.'.$style.' \{[^}]*--on: [^;]+; --off: [^;]+;/m', $css);
        }
        // الضغطة الثانية من ضغطة إغلاق مزدوجة يمنعها main.js، والكيبورد يطلع بعد ما تقف نافذة الدخول
        $js = file_get_contents(public_path('js/main.js'));
        $this->assertStringContainsString('? 60 : 270); // الحركة 250 في style.css', $js);
        foreach (['now !== last.open && e.timeStamp - last.at < 300', "addEventListener('mousedown', guard, true)", "addEventListener('click', guard, true)"] as $guard) {
            $this->assertStringContainsString($guard, $js);
        }
    }

    /** معرض صور المنتج: المجاورة ملاصقة للحالية، ولا تتلاشى الأولى قبل ما تجي الثانية */
    public function test_product_photo_viewer_has_no_empty_gap(): void
    {
        $js = file_get_contents(public_path('js/product-page.js'));
        $viewer = substr($js, strpos($js, '// التنقل بين الصور مثل معرض الجوال'), 4000);
        $this->assertStringContainsString('[lbImg, lbNext] = [lbNext, lbImg];', $viewer);
        $this->assertStringNotContainsString('opacity', $viewer);
    }

    /** الهيدر الأساسي في الجوال: الكلمات تحت الأيقونات، والأشكال الثانية ما تتأثر */
    public function test_classic_header_labels_sit_under_icons(): void
    {
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertStringContainsString('.site-header:not([class*="hd-"]) .search-toggle::after { content: "بحث";', $css);
        $this->assertStringContainsString('.site-header:not([class*="hd-"]) .logo-text { font-size: 19px; }', $css);
        $this->assertStringContainsString('.site-header:not([class*="hd-"]) .account-mobile { flex-direction: column-reverse;', $css);
        $this->assertStringContainsString('.site-header:not([class*="hd-"]) .account-mobile::before { content: "حسابي";', $css);
    }

    /** عرض الأقسام والسلة على الجوال، والأقسام بدون شريط تمرير على اللمس */
    public function test_side_windows_leave_part_of_the_phone_visible(): void
    {
        $css = file_get_contents(public_path('css/style.css'));
        $this->assertMatchesRegularExpression('/^\.drawer\.dr-list \{[^}]*width: min\(400px, max\(83vw, 260px\)\);/m', $css);
        $this->assertMatchesRegularExpression('/^\.cart-drawer \{[^}]*width: min\(420px, max\(87vw, 300px\)\);/m', $css);
        $this->assertMatchesRegularExpression('/^\.cd-row \{[^}]*flex-wrap: wrap;/m', $css);
        $this->assertStringContainsString('body:not([class*="mc-"]) .cd-actions { display: flex; flex-wrap: wrap; }', $css);
        $this->assertStringContainsString("@media (pointer: coarse) {\n  .drawer-body { scrollbar-width: none; }\n  .drawer-body::-webkit-scrollbar { display: none; }\n}", $css);
    }
}
