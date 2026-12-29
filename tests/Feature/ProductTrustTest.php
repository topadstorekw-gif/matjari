<?php

namespace Tests\Feature;

use App\Services\Settings;
use App\Services\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** صف المزايا وبطاقة «اسأل عن المنتج على واتساب» في صفحة المنتج بالمتجر (Services/ProductTrust) */
class ProductTrustTest extends TestCase
{
    use RefreshDatabase;

    private function html(string $style = 'classic'): string
    {
        app(Settings::class)->set('appearance', ['product_style' => $style]);

        return $this->get('/p/dock-1')->assertOk()->getContent();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $id = DB::table('products')->insertGetId(['slug' => 'dock-1', 'name_ar' => 'دوك "أ" & <ب> $1', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'D1', 'price' => 12.5, 'stock_qty' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        app(Settings::class)->set('footer', ['whatsapp' => '50000000']);
    }

    public function test_perks_and_whatsapp_in_every_design(): void
    {
        foreach (Site::PRODUCT_STYLES as $style) {
            $h = $this->html($style);
            $this->assertSame(1, substr_count($h, 'id="pdPerks"'), $style);
            $this->assertGreaterThan(strpos($h, 'id="pdNow"'), strpos($h, 'id="pdPerks"'), $style);
            $this->assertSame(1, substr_count($h, 'id="pdWa"'), $style);
            $this->assertGreaterThan(strpos($h, 'id="pdNow"'), strpos($h, 'id="pdWa"'), $style);
            preg_match('#id="pdWa" href="([^"]+)"#', $h, $m);
            [$to, $text] = explode('?text=', html_entity_decode($m[1]));
            $this->assertSame('https://wa.me/96550000000', $to);
            $this->assertSame("مرحباً، أستفسر عن هذا المنتج:\nدوك \"أ\" & <ب> \$1\n".url('/p/dock-1'), rawurldecode($text));
        }
    }

    public function test_hidden_without_number_or_cod(): void
    {
        app(Settings::class)->set('footer', ['whatsapp' => '']);
        app(Settings::class)->set('store', ['phone' => '']);
        $h = $this->html();
        $this->assertStringNotContainsString('id="pdWa"', $h);
        $this->assertStringContainsString('class="pk-cod"', $h);

        app(Settings::class)->set('payments', ['cod' => ['enabled' => false] + app(Settings::class)->get('payments')['cod']]);
        $h = $this->html();
        $this->assertStringNotContainsString('class="pk-cod"', $h);
        $this->assertStringContainsString('class="pk-truck"', $h);
        $this->assertStringNotContainsString('id="pdPerks"', $this->get('/p/none')->getContent());
    }
}
