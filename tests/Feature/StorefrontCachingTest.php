<?php

namespace Tests\Feature;

use App\Services\Activity;
use App\Services\BackupAuto;
use App\Services\OrderStock;
use App\Services\ProductBlocks;
use App\Services\Settings;
use App\Support\Has;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** حفظ البيانات العامة في المتصفح، فحص الجداول بين الطلبات، حذف الكاش المنتهي، نبضة cron للنسخ، وترتيب الأكثر مبيعاً */
class StorefrontCachingTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_endpoints_cacheable_in_browser_others_no_store(): void
    {
        foreach (['/api/site', '/api/categories', '/api/brands'] as $u) {
            $cc = (string) $this->getJson($u)->assertOk()->headers->get('Cache-Control');
            $this->assertStringContainsString('max-age=60', $cc, $u);
            $this->assertStringContainsString('private', $cc, $u);
            $this->assertStringNotContainsString('public', $cc, $u);
            $this->assertStringNotContainsString('no-store', $cc, $u);
        }
        foreach (['/api/settings/public', '/api/account/me', '/api/brands/nope', '/api/categories/nope', '/api/admin/settings', '/api/nope', '/api/orders/reasons'] as $u) {
            $this->assertStringContainsString('no-store', (string) $this->getJson($u)->headers->get('Cache-Control'), $u);
        }
        $this->assertStringContainsString('no-store', (string) $this->postJson('/api/cart/discount', ['items' => []])->headers->get('Cache-Control'));
    }

    public function test_thumb_fields_are_added(): void
    {
        DB::table('categories')->insert(['slug' => 'cx', 'name_ar' => 'قسم', 'is_active' => true, 'image_url' => 'images/cat-1.webp', 'created_at' => now(), 'updated_at' => now()]);
        $c = collect($this->getJson('/api/categories')->json('categories'))->firstWhere('slug', 'cx');
        $this->assertSame('images/cat-1.webp', $c['image']);
        $this->assertSame('images/cat-1.webp', $c['image_thumb']);   // بدون مصغّرة = الأصلية

        DB::table('brands')->insert(['slug' => 'bx', 'name' => 'BX', 'name_ar' => 'بي', 'is_active' => true, 'logo_url' => 'images/brand-xiaomi.webp', 'created_at' => now(), 'updated_at' => now()]);
        $b = collect($this->getJson('/api/brands')->json('brands'))->firstWhere('slug', 'bx');
        $this->assertSame('images/brand-xiaomi.webp', $b['logo']);
        $this->assertSame('images/brand-xiaomi.webp', $b['logo_thumb']);
        $this->assertArrayHasKey('count', $b);

        // صورة مرفوعة لها مصغّرة -thumb
        $dir = public_path('uploads/zz-thumb-test');
        @mkdir($dir, 0777, true);
        touch("$dir/a.webp");
        touch("$dir/a-thumb.webp");
        try {
            DB::table('categories')->insert(['slug' => 'cy', 'name_ar' => 'قسم2', 'is_active' => true, 'image_url' => 'uploads/zz-thumb-test/a.webp', 'created_at' => now(), 'updated_at' => now()]);
            \Illuminate\Support\Facades\Cache::forget(\App\Http\Controllers\Admin\CategoryController::CACHE_KEY);
            $c = collect($this->getJson('/api/categories')->json('categories'))->firstWhere('slug', 'cy');
            $this->assertSame('uploads/zz-thumb-test/a-thumb.webp', $c['image_thumb']);
            DB::table('brands')->insert(['slug' => 'by', 'name' => 'BY', 'name_ar' => 'بي2', 'is_active' => true, 'logo_url' => '/uploads/zz-thumb-test/a.webp', 'created_at' => now(), 'updated_at' => now()]);
            \Illuminate\Support\Facades\Cache::forget(\App\Http\Controllers\Admin\BrandController::CACHE_KEY);
            $b = collect($this->getJson('/api/brands')->json('brands'))->firstWhere('slug', 'by');
            $this->assertSame('/uploads/zz-thumb-test/a.webp', $b['logo']);
            $this->assertSame('/uploads/zz-thumb-test/a-thumb.webp', $b['logo_thumb']);
        } finally {
            @unlink("$dir/a.webp");
            @unlink("$dir/a-thumb.webp");
            @rmdir($dir);
        }
    }

    public function test_has_is_not_persisted_in_tests(): void
    {
        $this->assertFalse(Has::table('zz_has_probe'));
        Schema::create('zz_has_probe', fn ($t) => $t->id());
        // نفس الطلب: الذاكرة باقية، وبعد الطلب تُمسح ولا يوجد حفظ بين الطلبات في الاختبارات
        Has::flush();
        $this->assertTrue(Has::table('zz_has_probe'));
        $this->assertTrue(Has::column('zz_has_probe', 'id'));
        Schema::drop('zz_has_probe');
        Has::flush();
        $this->assertFalse(Has::table('zz_has_probe'));
        $this->assertFalse(Has::column('zz_has_probe', 'id'));
    }

    public function test_prune_expired_cache_rows_only_for_database_store(): void
    {
        DB::table('cache')->insert([
            ['key' => 'old1', 'value' => 's:1:"x";', 'expiration' => time() - 10],
            ['key' => 'old2', 'value' => 's:1:"x";', 'expiration' => time() - 99999],
            ['key' => 'live', 'value' => 's:1:"x";', 'expiration' => time() + 3600],
        ]);
        // الكاش ليس في قاعدة البيانات: لا شيء
        $this->assertSame(0, Activity::pruneCache());
        $this->assertSame(3, DB::table('cache')->count());

        config(['cache.default' => 'database']);
        $this->artisan('cache:prune-expired')->assertSuccessful();
        $this->assertSame(['live'], DB::table('cache')->pluck('key')->all());

        // بدون cron: مرة يومياً من الصيانة التلقائية عند فتح اللوحة
        DB::table('cache')->insert(['key' => 'old3', 'value' => 's:1:"x";', 'expiration' => time() - 5]);
        Activity::housekeeping();
        $this->assertFalse(DB::table('cache')->where('key', 'old3')->exists());
        DB::table('cache')->insert(['key' => 'old4', 'value' => 's:1:"x";', 'expiration' => time() - 5]);
        Activity::housekeeping();
        $this->assertTrue(DB::table('cache')->where('key', 'old4')->exists());
    }

    public function test_backup_tick_skips_when_cron_heartbeat_is_recent(): void
    {
        // النسخ متوقف حتى لا تُنشأ نسخة فعلية في الاختبار (الفحص نفسه يعمل)
        app(Settings::class)->set(BackupAuto::KEY, ['enabled' => false] + app(Settings::class)->get(BackupAuto::KEY));
        // بدون cron: الفحص يعمل كالسابق
        BackupAuto::check();
        $this->assertNotNull(Cache::get('backup_auto.next_check'));

        // backup:auto من cron يسجّل النبضة، وبعدها tick لا يفعل شيئاً
        Cache::forget('backup_auto.next_check');
        $this->artisan('backup:auto')->assertSuccessful();
        $this->assertTrue(BackupAuto::cronAlive());
        BackupAuto::check();
        $this->assertNull(Cache::get('backup_auto.next_check'));

        // نبضة أقدم من ساعتين = لا يوجد cron
        Cache::put(BackupAuto::HEARTBEAT, time() - 3 * 3600, 3600);
        $this->assertFalse(BackupAuto::cronAlive());
        BackupAuto::check();
        $this->assertNotNull(Cache::get('backup_auto.next_check'));
    }

    private function product(string $slug, int $stock = 5, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'منتج '.$slug, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => 5, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function sell(int $pid, int $qty, string $status = 'completed'): void
    {
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $oid = DB::table('orders')->insertGetId([
            'order_number' => (string) random_int(100000, 999999), 'status' => $status, 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'total' => 10, 'customer_name' => 'سالم', 'customer_email' => 'c@x.com', 'customer_phone' => '+96550000001', 'shipping_country' => 'KW',
            'shipping_address' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_items')->insert(['order_id' => $oid, 'product_id' => $pid, 'name_ar' => 'x', 'sku' => 'S'.$pid, 'unit_price' => 5, 'qty' => $qty, 'line_total' => 5 * $qty]);
    }

    /** الحساب القديم بدون كاش (للمقارنة) */
    private function reference(int $limit, array $exclude): array
    {
        $ids = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->join('products as p', 'p.id', '=', 'i.product_id')->where('p.is_visible', true)
            ->whereNotIn('o.status', OrderStock::INACTIVE)->where('o.created_at', '>=', now()->subDays(180))
            ->whereNotIn('i.product_id', $exclude ?: [0])
            ->groupBy('i.product_id')->orderByDesc(DB::raw('SUM(i.qty)'))->limit($limit)->pluck('i.product_id')->all();
        $more = count($ids) >= $limit ? [] : DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->where('p.is_visible', true)->whereNotIn('p.id', array_merge($ids, $exclude) ?: [0])
            ->orderByRaw('v.stock_qty = 0')->orderByDesc('p.created_at')->orderByDesc('p.id')->limit($limit - count($ids))->pluck('p.id')->all();

        return array_map('intval', array_merge(array_slice($ids, 0, $limit), $more));
    }

    public function test_best_sellers_cached_ranking_gives_same_output_and_live_visibility(): void
    {
        $p = [];
        foreach (range(1, 8) as $n) {
            $p[$n] = $this->product('b'.$n, $n === 3 ? 0 : 5);
        }
        $hidden = $this->product('bh', 5, false);
        foreach ([1 => 9, 2 => 7, 3 => 5, 4 => 3, 5 => 1] as $n => $q) {
            $this->sell($p[$n], $q);
        }
        $this->sell($hidden, 20);
        $this->sell($p[6], 50, OrderStock::INACTIVE[0]);   // ملغي لا يُحسب

        $cases = [[3, []], [4, [$p[1]]], [10, [$p[2], $p[4]]], [2, [$p[1], $p[2], $p[3]]], [6, [$hidden]]];
        foreach ($cases as [$limit, $ex]) {
            $this->assertSame($this->reference($limit, $ex), array_map('intval', ProductBlocks::bestSellers($limit, $ex)), json_encode([$limit, $ex]));
        }
        $this->assertNotNull(Cache::get(ProductBlocks::RANK_CACHE));

        // إخفاء منتج بعد حفظ الترتيب يطبّق فوراً (الظهور يُفحص مباشرة)
        DB::table('products')->where('id', $p[1])->update(['is_visible' => false]);
        ProductBlocks::flushMemo();
        $this->assertNotContains($p[1], ProductBlocks::bestSellers(5));
        $this->assertSame($this->reference(5, []), array_map('intval', ProductBlocks::bestSellers(5)));

        // صفوف صفحة المنتج نفسها عبر الـ API
        $blocks = collect($this->getJson("/api/products/{$p[2]}/blocks")->assertOk()->json('blocks'));
        $best = $blocks->firstWhere('type', 'best_sellers');
        $this->assertSame($this->reference(10, [$p[2]]), array_column($best['products'], 'id'));
    }
}
