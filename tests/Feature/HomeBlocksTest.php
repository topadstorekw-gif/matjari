<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\HomeSectionController;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** أجزاء الرئيسية من الخادم: الجزء الموقّف لا يظهر لحظة ثم يختفي */
class HomeBlocksTest extends TestCase
{
    use RefreshDatabase;

    private function hero(array $h): void
    {
        app(Settings::class)->set('hero', $h);
        Settings::flushMemo();
        Cache::forget(HomeSectionController::CACHE_KEY);
    }

    public function test_disabled_hero_is_not_in_page(): void
    {
        $this->hero(['enabled' => false, 'title' => 'عنوان البنر', 'text' => 'نص']);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('class="hero', $html);
        $this->assertStringNotContainsString('عنوان البنر', $html);
        // بطاقات الأقسام بدون بنر فوقها لا تصعد فوق ما قبلها (منتج الأسبوع/السلايدر)
        $this->assertStringContainsString('<div class="acr-wrap acr-solo">', $html);
    }

    public function test_enabled_hero_is_rendered_with_content(): void
    {
        $this->hero(['enabled' => true, 'title' => 'عروض $10 الشتاء', 'text' => 'خصومات', 'button_text' => 'تسوق', 'button_link' => '/deals']);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<h1 id="heroTitle">عروض $10 الشتاء</h1>', $html);
        $this->assertStringContainsString('<a class="hero-btn" href="/deals">تسوق</a>', $html);
        $this->assertStringNotContainsString('hero-loading', $html);
        $this->assertStringContainsString('<div class="acr-wrap">', $html);
    }

    public function test_sections_turned_off_have_no_skeleton(): void
    {
        DB::table('home_sections')->whereIn('type', ['categories', 'brands', 'products', 'deals'])->update(['is_active' => false]);
        $this->hero(['enabled' => true, 'title' => 'مرحبا']);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('class="acr-wrap"', $html);
        $this->assertStringNotContainsString('تسوق حسب العلامة التجارية', $html);
        $this->assertStringContainsString('id="productRows" data-empty', $html);
    }
}
