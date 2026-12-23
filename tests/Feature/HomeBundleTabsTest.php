<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\HomeSectionController;
use App\Models\Admin;
use App\Services\Bundles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «كمّل جهازك» (سعر خاص للكماليات) وتبويبات الأقسام في الصفحة الرئيسية */
class HomeBundleTabsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function product(string $slug, float $price, int $stock = 50, ?int $cat = null, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => $slug, 'is_visible' => $visible, 'category_id' => $cat, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => $price, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function coupon(array $over = []): int
    {
        return DB::table('coupons')->insertGetId($over + ['code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'min_order' => 0, 'per_customer_limit' => 0, 'used_count' => 0,
            'applies_to' => 'all', 'customer_scope' => 'all', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function check(array $items, array $extra = [])
    {
        return $this->postJson('/api/cart/discount', ['items' => array_map(fn ($q, $id) => ['id' => "db-{$id}", 'qty' => $q], $items, array_keys($items))] + $extra)->assertOk();
    }

    private function section(string $type): ?array
    {
        return collect($this->getJson('/api/home')->assertOk()->json('sections'))->firstWhere('type', $type);
    }

    private function bundle(array $data): int
    {
        return $this->postJson('/api/admin/home-sections', ['type' => 'bundle'] + $data)->assertCreated()->json('section.id');
    }

    public function test_special_price_modes(): void
    {
        $s = fn ($mode, $v, $p = 12.0) => Bundles::special(['mode' => $mode, 'value' => $v], $p);
        $this->assertSame(9.0, $s('price', 9));
        $this->assertSame(9.5, $s('amount', 2.5));
        $this->assertSame(10.8, $s('percent', 10));
        $this->assertNull($s('none', 5));
        // أغلى أو مجاني = لا يُطبَّق
        $this->assertNull($s('price', 12));
        $this->assertNull($s('price', 15));
        $this->assertNull($s('price', 0));
        $this->assertNull($s('amount', 12));
        $this->assertNull($s('percent', 100));
    }

    public function test_bundle_section_admin_and_home(): void
    {
        $main = $this->product('phone', 199);
        $case = $this->product('case', 12);
        $glass = $this->product('glass', 12);
        $out = $this->product('charger', 14, 0);

        $this->actingAs($this->admin('staff'), 'admin');
        $this->postJson('/api/admin/home-sections', ['type' => 'bundle'])->assertForbidden();

        $this->actingAs($this->admin(), 'admin');
        $this->postJson('/api/admin/home-sections', ['type' => 'bundle'])->assertStatus(422);
        // سعر أعلى من الحالي، وخصم يساوي السعر
        $this->postJson('/api/admin/home-sections', ['type' => 'bundle', 'main_id' => $main, 'items' => [['id' => $case, 'mode' => 'price', 'value' => 20]]])->assertStatus(422);
        $this->postJson('/api/admin/home-sections', ['type' => 'bundle', 'main_id' => $main, 'items' => [['id' => $case, 'mode' => 'amount', 'value' => 12]]])->assertStatus(422);
        // الجهاز نفسه ليس كمالية
        $this->postJson('/api/admin/home-sections', ['type' => 'bundle', 'main_id' => $main, 'items' => [['id' => $main, 'mode' => 'none']]])->assertStatus(422);

        $id = $this->bundle(['main_id' => $main, 'subtitle' => 'كل اللي يحتاجه جهازك', 'items' => [
            ['id' => $glass, 'mode' => 'price', 'value' => 9],
            ['id' => $case, 'mode' => 'none', 'active' => false],
            ['id' => $out, 'mode' => 'percent', 'value' => 10],
        ]]);
        $b = $this->section('bundle');
        $this->assertSame('كمّل جهازك', $b['title']);
        $this->assertSame('كل اللي يحتاجه جهازك', $b['subtitle']);
        $this->assertSame('phone', $b['main']['slug']);
        $this->assertSame(['glass'], array_column($b['items'], 'slug'));   // الموقوفة والنافدة لا تظهر
        $this->assertEquals(9, $b['items'][0]['special']);
        $this->assertEquals(12, $b['items'][0]['price']);

        $row = collect($this->getJson('/api/admin/home-sections')->json('sections'))->firstWhere('id', $id);
        $this->assertTrue($row['deletable']);
        $this->assertSame(1, $row['products']);
        $this->assertCount(3, $row['bundle']['items']);
        $this->assertFalse($row['bundle']['items'][1]['active']);
        $this->assertSame('phone', $row['bundle']['main']['name']);

        // الترتيب والإيقاف والحذف مثل باقي الأقسام
        $this->postJson("/api/admin/home-sections/$id/move", ['dir' => 'top'])->assertOk()->assertJsonPath('sections.0.id', $id);
        $this->patchJson("/api/admin/home-sections/$id/active", ['is_active' => false])->assertOk();
        $this->assertNull($this->section('bundle'));
        $this->check([$glass => 1])->assertJsonPath('offer', null);   // القسم موقّف = لا سعر خاص
        $this->patchJson("/api/admin/home-sections/$id/active", ['is_active' => true])->assertOk();
        // إخفاء الجهاز يخفي القسم ويوقف السعر الخاص
        DB::table('products')->where('id', $main)->update(['is_visible' => false]);
        Cache::flush();
        $this->assertNull($this->section('bundle'));
        $this->check([$glass => 1])->assertJsonPath('offer', null);
        $this->deleteJson("/api/admin/home-sections/$id")->assertOk();
    }

    public function test_cart_discount_and_require_main(): void
    {
        $main = $this->product('phone', 199);
        $case = $this->product('case', 12);
        $this->actingAs($this->admin(), 'admin');
        $id = $this->bundle(['main_id' => $main, 'items' => [['id' => $case, 'mode' => 'amount', 'value' => 3]]]);

        $this->check([$case => 2])->assertJsonPath('offer.title', 'كمّل جهازك')->assertJsonPath('offer.discount', 6)->assertJsonPath('offer.free_shipping', false);
        $this->check([$main => 1])->assertJsonPath('offer', null);

        // فقط مع الجهاز، قطعة لكل جهاز
        $this->postJson("/api/admin/home-sections/$id", ['main_id' => $main, 'require_main' => true, 'items' => [['id' => $case, 'mode' => 'amount', 'value' => 3]]])->assertOk();
        $this->check([$case => 2])->assertJsonPath('offer', null);
        $this->check([$main => 1, $case => 2])->assertJsonPath('offer.discount', 3);
        $this->check([$main => 2, $case => 2])->assertJsonPath('offer.discount', 6);

        // نفس الكمالية في قسم ثانٍ: الأوفر فقط بدون جمع
        $this->bundle(['main_id' => $main, 'title' => 'ثاني', 'items' => [['id' => $case, 'mode' => 'price', 'value' => 7]]]);
        $this->check([$main => 1, $case => 1])->assertJsonPath('offer.discount', 5)->assertJsonPath('offer.title', 'ثاني');
    }

    public function test_coupon_does_not_stack_on_same_item(): void
    {
        $main = $this->product('phone', 100);
        $case = $this->product('case', 12);
        $this->actingAs($this->admin(), 'admin');
        $this->bundle(['main_id' => $main, 'items' => [['id' => $case, 'mode' => 'price', 'value' => 9]]]);
        $this->coupon();
        $this->coupon(['code' => 'HALF', 'value' => 50]);
        $this->coupon(['code' => 'SHIP', 'type' => 'free_shipping', 'value' => 0]);

        // 10% على الجهاز فقط (10) + السعر الخاص للكمالية (3)
        $this->check([$main => 1, $case => 1], ['code' => 'SAVE10'])->assertJsonPath('coupon.discount', 13)->assertJsonPath('coupon.bundle', 3);
        // الكود أوفر من السعر الخاص: 50% على الكل
        $this->check([$case => 1], ['code' => 'HALF'])->assertJsonPath('coupon.discount', 6)->assertJsonPath('coupon.bundle', 0);
        // الكود أقل: يبقى السعر الخاص ولا يدفع العميل أكثر
        $this->check([$case => 1], ['code' => 'SAVE10'])->assertJsonPath('coupon.discount', 3);
        $this->check([$case => 1], ['code' => 'SHIP'])->assertJsonPath('coupon.discount', 3)->assertJsonPath('coupon.free_shipping', true);
        // كود خاطئ: العرض يبقى
        $this->check([$case => 1], ['code' => 'NOPE'])->assertJsonPath('coupon', null)->assertJsonPath('offer.discount', 3);
        // عرض تلقائي مع السعر الخاص
        $this->coupon(['code' => 'AUTO', 'is_auto' => true, 'title' => 'عرض اليوم', 'value' => 20]);
        $this->check([$main => 1, $case => 1])->assertJsonPath('offer.title', 'عرض اليوم')->assertJsonPath('offer.discount', 23);
    }

    private function order(array $items, float $total, array $extra = [])
    {
        return $this->postJson('/api/orders', $extra + ['token' => bin2hex(random_bytes(12)), 'items' => $items, 'country' => 'KW', 'delivery' => $this->ship, 'payment' => 'cod',
            'expected_total' => $total, 'name' => 'عميل تجربة', 'phone' => '+96551234567', 'email' => 'c@example.com', 'governorate' => 'حولي', 'area' => 'السالمية', 'block' => '1', 'street' => '2', 'house' => '3']);
    }

    private string $ship = 'standard';

    public function test_order_uses_special_price(): void
    {
        $main = $this->product('phone', 100);
        $case = $this->product('case', 12);
        $this->actingAs($this->admin(), 'admin');
        $this->bundle(['main_id' => $main, 'items' => [['id' => $case, 'mode' => 'price', 'value' => 9]]]);
        auth('admin')->logout();
        $items = [['id' => "db-$main", 'qty' => 1, 'price' => 100], ['id' => "db-$case", 'qty' => 1, 'price' => 12]];
        $q = $this->postJson('/api/shipping/quote', ['country' => 'KW', 'items' => array_map(fn ($i) => ['id' => $i['id'], 'qty' => 1], $items), 'subtotal' => 112])->assertOk()->json();
        $opt = $q['options'][0];
        $this->ship = $opt['id'];

        $this->order($items, 50)->assertStatus(422)->assertJsonPath('error.code', 'total_changed');
        $this->order($items, 109 + $opt['price'])->assertCreated();
        $o = DB::table('orders')->orderByDesc('id')->first();
        $this->assertEquals(112, $o->subtotal);
        $this->assertEquals(3, $o->discount);
        $this->assertEquals(109 + $opt['price'], $o->total);
        $this->assertSame('كمّل جهازك', $o->coupon_code);
        $this->assertNull($o->coupon_id);

        // واجهة لا تعرف الخصم ترسل الإجمالي كاملاً: الطلب يُقبل والعميل يدفع الأقل
        $this->order($items, 112 + $opt['price'])->assertCreated();
        $this->assertEquals(3, DB::table('orders')->orderByDesc('id')->value('discount'));
        // مع كود
        $this->coupon();
        $this->order($items, 99 + $opt['price'], ['coupon' => 'SAVE10', 'phone' => '+96551234568', 'email' => 'd@example.com'])->assertCreated();
        $o = DB::table('orders')->orderByDesc('id')->first();
        $this->assertEquals(13, $o->discount);
        $this->assertSame('SAVE10', $o->coupon_code);
    }

    public function test_tabs_sections(): void
    {
        $cat = fn ($slug, $on = true) => DB::table('categories')->insertGetId(['slug' => $slug, 'name_ar' => $slug, 'is_active' => $on, 'created_at' => now(), 'updated_at' => now()]);
        [$fans, $glass, $empty, $off] = [$cat('fans'), $cat('glass'), $cat('empty'), $cat('off', false)];
        foreach (range(1, 5) as $i) {
            $this->product("fan$i", 5, 50, $fans);
        }
        $this->product('glass1', 5, 50, $glass);
        $this->product('off1', 5, 50, $off);

        $this->actingAs($this->admin(), 'admin');
        $this->postJson('/api/admin/home-sections', ['type' => 'tabs', 'category_ids' => []])->assertStatus(422);
        $id = $this->postJson('/api/admin/home-sections', ['type' => 'tabs', 'title' => 'تسوّق حسب القسم', 'category_ids' => [$glass, $fans, $empty, $off], 'item_limit' => 4])
            ->assertCreated()->assertJsonPath('section.products', 2)->assertJsonPath('section.category_ids', [$glass, $fans, $empty, $off])->json('section.id');
        // أكثر من بلوك تبويبات
        $second = $this->postJson('/api/admin/home-sections', ['type' => 'tabs', 'category_ids' => [$fans], 'show_link' => false])->assertCreated()->json('section.id');

        $t = $this->section('tabs');
        $this->assertSame('تسوّق حسب القسم', $t['title']);
        $this->assertSame(['glass', 'fans'], array_column($t['tabs'], 'name'));
        $this->assertCount(4, $t['tabs'][1]['products']);
        $this->assertSame('/c/fans', $t['tabs'][1]['link']);
        $all = array_values(array_filter($this->getJson('/api/home')->json('sections'), fn ($s) => $s['type'] === 'tabs'));
        $this->assertCount(2, $all);
        $this->assertNull($all[1]['tabs'][0]['link']);

        // الترتيب: الثاني لأعلى الصفحة، وحذف قسم لا يحذف التبويبات
        $this->postJson("/api/admin/home-sections/$second/move", ['dir' => 'top'])->assertOk()->assertJsonPath('sections.0.id', $second);
        $this->postJson("/api/admin/home-sections/$id", ['title' => '', 'category_ids' => [$fans, $glass], 'item_limit' => 2])->assertOk()->assertJsonPath('section.title', '');
        DB::table('categories')->where('id', $glass)->delete();
        Cache::flush();
        $this->assertDatabaseHas('home_sections', ['id' => $id]);
        $this->deleteJson("/api/admin/home-sections/$id")->assertOk();
    }

    public function test_tabs_view(): void
    {
        $c = DB::table('categories')->insertGetId(['slug' => 'c', 'name_ar' => 'c', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->product('p1', 5, 50, $c);
        $this->actingAs($this->admin(), 'admin');
        $base = ['type' => 'tabs', 'category_ids' => [$c]];

        // تبويبات محفوظة قبل الخيار (config فارغ و layout الافتراضي carousel): تبقى شبكة
        $old = DB::table('home_sections')->insertGetId(['type' => 'tabs', 'title' => '', 'category_ids' => json_encode([$c]), 'item_limit' => 8, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('carousel', DB::table('home_sections')->where('id', $old)->value('layout'));
        $this->assertSame('grid', $this->section('tabs')['view']);
        $this->deleteJson("/api/admin/home-sections/$old")->assertOk();

        $this->postJson('/api/admin/home-sections', $base + ['view' => 'bento'])->assertStatus(422)->assertJsonPath('error.fields.view.0', 'طريقة العرض غير معروفة.');
        $id = $this->postJson('/api/admin/home-sections', $base)->assertCreated()->assertJsonPath('section.view', 'grid')->json('section.id');
        foreach (['carousel', 'grid', 'featured', 'list', 'spot'] as $v) {
            $this->postJson("/api/admin/home-sections/$id", $base + ['view' => $v])->assertOk()->assertJsonPath('section.view', $v);
            $this->assertSame($v, $this->section('tabs')['view']);
        }
        // تعديل بدون view يبقي المحفوظ
        $this->postJson("/api/admin/home-sections/$id", $base + ['title' => 'جديد'])->assertOk()->assertJsonPath('section.view', 'spot');
    }

    public function test_tabs_product_card_style(): void
    {
        $c = DB::table('categories')->insertGetId(['slug' => 'c', 'name_ar' => 'c', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->product('p1', 5, 50, $c);
        $this->actingAs($this->admin(), 'admin');
        $base = ['type' => 'tabs', 'category_ids' => [$c]];

        // تبويبات محفوظة قبل الخيار: الشكل الكلاسيكي
        $old = DB::table('home_sections')->insertGetId(['type' => 'tabs', 'title' => '', 'category_ids' => json_encode([$c]), 'item_limit' => 8, 'config' => '{"view":"carousel"}', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('classic', $this->section('tabs')['style']);
        $this->deleteJson("/api/admin/home-sections/$old")->assertOk();

        $this->postJson('/api/admin/home-sections', $base + ['style' => 'x'])->assertStatus(422)->assertJsonPath('error.fields.style.0', 'شكل بطاقات المنتجات غير معروف.');
        $id = $this->postJson('/api/admin/home-sections', $base + ['style' => 'navy'])->assertCreated()->assertJsonPath('section.style', 'navy')->json('section.id');
        foreach (HomeSectionController::PRODUCT_STYLES as $v) {
            $this->postJson("/api/admin/home-sections/$id", $base + ['style' => $v, 'view' => 'carousel'])->assertOk()->assertJsonPath('section.style', $v);
            $this->assertSame($v, $this->section('tabs')['style']);
        }
        // تعديل بدون style يبقي المحفوظ، ولا يمس طريقة العرض
        $this->postJson("/api/admin/home-sections/$id", $base + ['title' => 'جديد'])->assertOk()->assertJsonPath('section.style', 'line')->assertJsonPath('section.view', 'carousel');
    }

    public function test_tabs_bar_shape_and_tab_image(): void
    {
        $mk = fn (string $slug, ?string $img) => DB::table('categories')->insertGetId(['slug' => $slug, 'name_ar' => $slug, 'image_url' => $img, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        [$a, $b] = [$mk('a', 'images/cat-1.webp'), $mk('b', null)];
        $this->product('p1', 5, 50, $a);
        $p = $this->product('p2', 5, 50, $b);
        DB::table('product_images')->insert(['product_id' => $p, 'url' => 'images/p2.webp', 'sort_order' => 0]);
        $this->actingAs($this->admin(), 'admin');
        $base = ['type' => 'tabs', 'category_ids' => [$a, $b]];

        // تبويبات محفوظة قبل الخيار: الكبسولات
        $old = DB::table('home_sections')->insertGetId(['type' => 'tabs', 'title' => '', 'category_ids' => json_encode([$a, $b]), 'item_limit' => 8, 'config' => '{"view":"carousel","style":"navy"}', 'created_at' => now(), 'updated_at' => now()]);
        $s = $this->section('tabs');
        $this->assertSame('pills', $s['bar']);
        // صورة القسم، والقسم بدون صورة يأخذ صورة أول منتج
        $this->assertSame(['images/cat-1.webp', 'images/p2.webp'], array_column($s['tabs'], 'image'));
        $this->deleteJson("/api/admin/home-sections/$old")->assertOk();

        $this->postJson('/api/admin/home-sections', $base + ['bar' => 'x'])->assertStatus(422)->assertJsonPath('error.fields.bar.0', 'شكل شريط الأقسام غير معروف.');
        $id = $this->postJson('/api/admin/home-sections', $base)->assertCreated()->assertJsonPath('section.bar', 'pills')->json('section.id');
        foreach (HomeSectionController::TAB_BARS as $v) {
            $this->postJson("/api/admin/home-sections/$id", $base + ['bar' => $v, 'style' => 'navy', 'view' => 'carousel'])->assertOk()->assertJsonPath('section.bar', $v);
            $this->assertSame($v, $this->section('tabs')['bar']);
            $this->assertFileExists(public_path("images/ctb/$v.webp"));
        }
        // تعديل بدون bar يبقي المحفوظ، ولا يمس شكل البطاقات وطريقة العرض
        $this->postJson("/api/admin/home-sections/$id", $base + ['title' => 'جديد'])->assertOk()
            ->assertJsonPath('section.bar', 'folder')->assertJsonPath('section.style', 'navy')->assertJsonPath('section.view', 'carousel');
    }

    public function test_week_style(): void
    {
        $p = $this->product('week', 10);
        $this->actingAs($this->admin(), 'admin');
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p]])->assertOk()->assertJsonPath('week.style', 'classic');
        $this->getJson('/api/home')->assertJsonPath('product_week.style', 'classic');
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p], 'style' => 'hero'])->assertOk()->assertJsonPath('week.style', 'hero');
        // بدون الحقل يبقى الشكل السابق
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p]])->assertOk()->assertJsonPath('week.style', 'hero');
        $this->getJson('/api/home')->assertJsonPath('product_week.style', 'hero');
        $this->assertStringContainsString('pw-hero', $this->get('/')->assertOk()->getContent());
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p], 'style' => 'x'])->assertStatus(422);
    }

    public function test_section_and_tabs_product_sort(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $cat = DB::table('categories')->insertGetId(['slug' => 'srt', 'name_ar' => 'ترتيب', 'is_active' => true]);
        $ids = [];
        // [السعر، المخزون]: a الأقدم … e الأحدث، و e نافد (يبقى آخر القسم دائماً)
        foreach (['a' => [5, 9], 'b' => [20, 9], 'c' => [2, 9], 'd' => [3, 9], 'e' => [50, 0]] as $k => [$price, $stock]) {
            $ids[$k] = $this->product($k, $price, $stock, $cat);
            DB::table('products')->where('id', $ids[$k])->update(['created_at' => now()->subDays(10 - count($ids))]);
        }
        foreach ([['a', 3, 'completed'], ['c', 7, 'completed'], ['b', 50, 'cancelled']] as $i => [$k, $qty, $status]) {
            $o = DB::table('orders')->insertGetId(['order_number' => "S-$i", 'status' => $status, 'payment_status' => 'pending', 'payment_method' => 'cod', 'currency_code' => 'KWD', 'subtotal' => 1, 'total' => 1,
                'customer_name' => 'سالم', 'customer_email' => 'c@x.com', 'customer_phone' => '+96550000001', 'shipping_country' => 'KW', 'shipping_address' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('order_items')->insert(['order_id' => $o, 'product_id' => $ids[$k], 'variant_id' => null, 'name_ar' => $k, 'sku' => $k, 'unit_price' => 1, 'qty' => $qty, 'line_total' => $qty]);
        }
        $want = ['new' => 'dcbae', 'old' => 'abcde', 'price_desc' => 'badce', 'price_asc' => 'cdabe', 'best' => 'cadbe'];
        $names = fn ($products) => implode('', array_column($products, 'slug'));

        $data = ['source' => 'category', 'category_ids' => [$cat], 'layout' => 'grid', 'item_limit' => 12];
        // بدون اختيار: الترتيب السابق
        $id = $this->postJson('/api/admin/home-sections', $data)->assertCreated()->assertJsonPath('section.sort', 'new')->json('section.id');
        $tabs = $this->postJson('/api/admin/home-sections', ['type' => 'tabs', 'category_ids' => [$cat]])->assertCreated()->assertJsonPath('section.sort', 'new')->json('section.id');
        foreach ($want as $sort => $order) {
            $this->postJson("/api/admin/home-sections/{$id}", $data + ['sort' => $sort])->assertOk()->assertJsonPath('section.sort', $sort);
            $this->postJson("/api/admin/home-sections/{$tabs}", ['type' => 'tabs', 'category_ids' => [$cat], 'sort' => $sort])->assertOk()->assertJsonPath('section.sort', $sort);
            $this->assertSame($order, $names(collect($this->getJson('/api/home')->json('sections'))->firstWhere('id', $id)['products']), $sort);
            $this->assertSame($order, $names($this->section('tabs')['tabs'][0]['products']), $sort);
        }
        // العدد المحدد يأخذ أول المنتجات حسب الترتيب، والتعديل بدون sort يبقيه
        $this->postJson("/api/admin/home-sections/{$id}", ['item_limit' => 2] + $data)->assertOk()->assertJsonPath('section.sort', 'best');
        $this->assertSame('ca', $names(collect($this->getJson('/api/home')->json('sections'))->firstWhere('id', $id)['products']));
        $this->postJson("/api/admin/home-sections/{$id}", ['sort' => 'x'] + $data)->assertStatus(422);
        // «أحدث المنتجات» له ترتيبه
        $this->postJson("/api/admin/home-sections/{$id}", ['source' => 'latest', 'sort' => 'price_asc'] + $data)->assertOk()->assertJsonPath('section.sort', 'new');
    }
}
