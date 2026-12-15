<?php

namespace Tests\Feature;

use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** اسم المتجر وشعاره يُكتبان من الخادم (Seo::brand) حتى لا تظهر كلمة «متجري» لحظة قبل تحميل js/main.js */
class StoreBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_name_and_logo_from_server(): void
    {
        app(Settings::class)->set('store', ['name_ar' => 'توب <آد>', 'logo' => 'uploads/store/a.png', 'logo_small' => 'uploads/store/a-192.png']);
        Cache::flush();

        $html = $this->get('/cart')->assertOk()->getContent();
        $this->assertStringNotContainsString('<span class="logo-text">متجري</span>', $html);
        $this->assertStringContainsString('<span class="logo-text">توب &lt;آد&gt;</span>', $html);
        $this->assertMatchesRegularExpression('#<title>[^<]*توب &lt;آد&gt;</title>#u', $html);
        $this->assertMatchesRegularExpression('#class="logo hover-box has-logo"[^>]*>\s*<img class="logo-img" src="/uploads/store/a-192.png" alt=""><span class="logo-text">#u', $html);
        $this->assertSame(1, substr_count($html, '<img class="logo-img"'));

        $home = $this->get('/')->getContent();
        $this->assertStringContainsString('<span class="logo-text">توب &lt;آد&gt;</span>', $home);
        $this->assertStringNotContainsString('متجري</title>', $home);
    }
}
