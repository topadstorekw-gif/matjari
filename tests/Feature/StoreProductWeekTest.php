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

    public function test_place_in_home_sections(): void
    {
        $this->actingAs(\App\Models\Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $a = $this->product('pods', 24.5);
        $this->week(['product_ids' => [$a], 'style' => 'hero']);
        $at = fn () => $this->getJson('/api/home')->assertOk()->json('product_week.at');
        $before = $this->getJson('/api/home')->json('sections');
        $this->assertSame(0, $at());

        // أول فتح لواجهة المتجر: يظهر في القائمة أول الصفحة (مكانه الحالي)، مرة واحدة فقط، والمتجر لا يتغير
        $rows = $this->getJson('/api/admin/home-sections')->assertOk()->json('sections');
        $this->assertSame('week', $rows[0]['type']);
        $this->assertTrue($rows[0]['is_active']);
        $this->assertFalse($rows[0]['deletable']);
        $this->assertSame(1, $rows[0]['products']);
        $id = $rows[0]['id'];
        $this->getJson('/api/admin/home-sections')->assertOk();
        $this->assertSame(1, DB::table('home_sections')->where('type', 'week')->count());
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertSame(0, $at());
        $html = $this->get('/')->getContent();
        $this->assertStringNotContainsString('pw-mid', $html);

        // الأقسام نفسها لا تتغير للتطبيق، والمكان يُحسب بالأقسام الظاهرة فقط
        $this->postJson("/api/admin/home-sections/$id/move", ['dir' => 'bottom'])->assertOk();
        $this->assertSame($before, $this->getJson('/api/home')->json('sections'));
        $this->assertSame(count($before), $at());
        $html = $this->get('/')->getContent();
        $this->assertSame(1, substr_count($html, 'id="productWeek"'));
        $this->assertGreaterThan(strpos($html, 'id="t-brands"'), strpos($html, 'class="pw pw-mid pw-hero'));

        // قسم جديد من صفحة الأقسام: قبل العلامات التجارية حتى لو «منتج الأسبوع» آخر الصفحة
        $cat = DB::table('categories')->insertGetId(['name_ar' => 'ساعات', 'slug' => 'wk-watches', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        \App\Http\Controllers\Admin\HomeSectionController::syncCategory($cat, 'carousel', 'ساعات');
        $order = DB::table('home_sections')->orderBy('sort_order')->orderBy('id')->get()->map(fn ($r) => $r->source === 'category' ? 'new' : $r->type)->all();
        $this->assertSame(['new', 'brands', 'week'], array_slice($order, -3));
        \App\Http\Controllers\Admin\HomeSectionController::syncCategory($cat, 'none', 'ساعات');

        // بعد بطاقات الأقسام مباشرة
        $types = array_column($before, 'type');
        $c = array_search('categories', $types, true);
        $this->postJson("/api/admin/home-sections/$id/move", ['dir' => 'top'])->assertOk();
        for ($i = 0; $i <= $c; $i++) {
            $this->postJson("/api/admin/home-sections/$id/move", ['dir' => 'down'])->assertOk();
        }
        $this->assertSame($c + 1, $at());
        $html = $this->get('/')->getContent();
        $this->assertGreaterThan(strpos($html, 'class="acr-wrap'), strpos($html, 'id="productWeek"'));
        $this->assertLessThan(strpos($html, 'id="productRows"'), strpos($html, 'id="productWeek"'));

        // الزر = نفس تفعيل «منتج الأسبوع»، والحذف ممنوع
        $this->patchJson("/api/admin/home-sections/$id/active", ['is_active' => false])->assertOk()->assertJsonPath('section.is_active', false);
        $this->assertFalse(app(Settings::class)->get('app_week')['enabled']);
        $this->assertSame([$a], app(Settings::class)->get('app_week')['product_ids']);
        $this->assertStringNotContainsString('id="productWeek"', $this->get('/')->getContent());
        $this->patchJson("/api/admin/home-sections/$id/active", ['is_active' => true])->assertOk()->assertJsonPath('section.products', 1);
        $this->week(['product_ids' => [$a], 'enabled' => false, 'ends_at' => now()->subDay()->toIso8601String()]);
        $this->patchJson("/api/admin/home-sections/$id/active", ['is_active' => true])->assertStatus(422);
        $this->assertFalse(app(Settings::class)->get('app_week')['enabled']);
        $this->deleteJson("/api/admin/home-sections/$id")->assertStatus(422);
    }

    public function test_auto_change_seconds_and_switch(): void
    {
        $this->actingAs(\App\Models\Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $ids = [$this->product('pods', 24.5), $this->product('pad', 18)];
        $base = ['enabled' => true, 'product_ids' => $ids, 'style' => 'hero', 'timer' => false];
        $put = fn (array $x) => $this->putJson('/api/admin/app-manage/week', $base + $x);
        $auto = fn () => $this->getJson('/api/home')->json('product_week.autoplay');

        $put([])->assertOk();   // الافتراضي 3 ثواني
        $this->assertSame(3, $auto());
        $this->assertStringContainsString('data-autoplay="3"', $this->get('/')->getContent());
        $put(['auto' => true, 'seconds' => 7])->assertOk()->assertJsonPath('week.seconds', 7);
        $this->assertSame(7, $auto());
        $put(['auto' => false])->assertOk()->assertJsonPath('week.auto', false)->assertJsonPath('week.seconds', 7);
        $this->assertSame(0, $auto());
        $this->assertStringContainsString('data-autoplay="0"', $this->get('/')->getContent());
        foreach ([1, 31, 'x', 2.5] as $bad) {
            $put(['auto' => true, 'seconds' => $bad])->assertStatus(422);
        }
        $put([])->assertOk()->assertJsonPath('week.auto', false);   // بدون الحقل يبقى السابق
    }
}
