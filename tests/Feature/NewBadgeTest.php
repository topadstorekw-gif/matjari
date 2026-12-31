<?php

namespace Tests\Feature;

use App\Services\Catalog;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** علامة «جديد»: آخر 15 منتجاً ظاهراً، في كل صفحات المتجر (data-nw) وصفحة المنتج وإعدادات التطبيق */
class NewBadgeTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $minutes, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['name_ar' => "منتج $minutes", 'slug' => "p-$minutes", 'is_visible' => $visible,
            'created_at' => now()->addMinutes($minutes), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "S$minutes", 'price' => 5, 'stock_qty' => 5]);

        return $id;
    }

    public function test_last_fifteen_visible_products_carry_the_badge(): void
    {
        DB::table('products')->update(['is_visible' => false]);
        $ids = array_map(fn ($m) => $this->product($m), range(1, 17));
        $hidden = $this->product(50, false);
        Catalog::flushMemo();
        $want = array_reverse(array_slice($ids, 2));   // الأحدث أولاً بدون أقدم اثنين والمخفي

        $this->assertSame($want, Catalog::newest());
        $this->assertNotContains($hidden, Catalog::newest());
        $this->assertSame($want, $this->getJson('/api/settings/public')->assertOk()->json('new_products'));
        foreach (['/', '/search', '/cart'] as $url) {
            $this->assertStringContainsString(' data-nw="'.implode(',', $want).'"', $this->get($url)->getContent(), $url);
        }

        // منتج أحدث يدخل القائمة ويخرج أقدمها
        $new = $this->product(60);
        Catalog::flushMemo();
        $this->assertSame([$new, ...array_slice($want, 0, 14)], Catalog::newest());
    }

    public function test_product_page_has_the_badge_on_its_photo_in_every_style(): void
    {
        DB::table('products')->update(['is_visible' => false]);
        array_map(fn ($m) => $this->product($m), range(1, 16));
        foreach (\App\Services\Site::PRODUCT_STYLES as $style) {
            $s = app(Settings::class);
            $s->set('appearance', ['product_style' => $style] + $s->get('appearance'));
            Settings::flushMemo();
            $this->assertMatchesRegularExpression('#id="pdMain".*?<span class="nw-b nw-p">.*?جديد</span><span class="pd-count"#su', $this->get('/p/p-16')->assertOk()->getContent(), $style);
            $this->assertStringNotContainsString('nw-p', $this->get('/p/p-1')->assertOk()->getContent(), $style);
        }
    }
}
