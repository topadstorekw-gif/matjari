<?php

namespace Tests\Feature;

use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «منتج الأسبوع» في رئيسية المتجر: نفس اختيار لوحة التحكم ← التطبيق */
class StoreProductWeekTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, float $price, ?float $old = null, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'منتج '.$slug, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => $price, 'compare_at_price' => $old, 'stock_qty' => 4, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function week(array $c): void
    {
        app(Settings::class)->set('app_week', $c + ['enabled' => true, 'title' => 'منتج الأسبوع', 'note' => 'الكمية محدودة', 'ends_at' => now()->addDays(3)->toIso8601String()]);
        Settings::flushMemo();
    }

    public function test_home_shows_week_card_with_products_in_order(): void
    {
        $a = $this->product('pods', 24.5, 32);
        $b = $this->product('pad', 18.7);
        $h = $this->product('hidden', 5, null, false);
        $this->week(['product_ids' => [$b, $h, $a]]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('id="productWeek"', $html);
        $this->assertStringContainsString('pw-multi', $html);
        $this->assertStringContainsString('الكمية محدودة', $html);
        $this->assertStringContainsString('js/product-week.js', $html);
        $this->assertLessThan(strpos($html, 'href="/p/pods"'), strpos($html, 'href="/p/pad"'));
        $this->assertStringNotContainsString('/p/hidden', $html);
        $this->assertStringContainsString('24.500 د.ك', $html);
        $this->assertStringContainsString('<s>32.000 د.ك</s>', $html);
        $this->assertStringContainsString('خصم 23%', $html);
        $this->assertSame(2, substr_count($html, 'class="pw-item"'));
    }

    public function test_single_product_has_no_arrows_and_off_or_expired_hides_it(): void
    {
        $a = $this->product('one', 10);
        $this->week(['product_ids' => [$a]]);
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('id="productWeek"', $html);
        $this->assertStringNotContainsString('pw-prev', $html);
        $this->assertStringNotContainsString('pw-dots', $html);

        $this->week(['product_ids' => [$a], 'ends_at' => now()->subMinute()->toIso8601String()]);
        $this->assertStringNotContainsString('id="productWeek"', $this->get('/')->getContent());

        $this->week(['product_ids' => [$a], 'enabled' => false]);
        $this->assertStringNotContainsString('id="productWeek"', $this->get('/')->getContent());
    }
}
