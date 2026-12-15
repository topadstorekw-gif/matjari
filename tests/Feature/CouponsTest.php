<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الكوبونات والعروض: الحساب في السلة، الشروط، الطلب، ولوحة التحكم */
class CouponsTest extends TestCase
{
    use RefreshDatabase;

    private int $catParent;
    private int $catChild;
    private int $brand;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
        $this->catParent = DB::table('categories')->insertGetId(['slug' => 'acc', 'name_ar' => 'إكسسوارات', 'created_at' => now(), 'updated_at' => now()]);
        $this->catChild = DB::table('categories')->insertGetId(['slug' => 'cables', 'name_ar' => 'كيابل', 'parent_id' => $this->catParent, 'created_at' => now(), 'updated_at' => now()]);
        $this->brand = DB::table('brands')->insertGetId(['slug' => 'anker', 'name' => 'Anker']);
    }

    private function product(float $price, array $over = [], ?float $compare = null, ?int $cat = null): int
    {
        static $n = 0;
        $n++;
        $id = DB::table('products')->insertGetId($over + ['slug' => "p{$n}", 'name_ar' => "منتج {$n}", 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "SKU{$n}", 'price' => $price, 'compare_at_price' => $compare, 'stock_qty' => 50, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        if ($cat) {
            DB::table('category_product')->insert(['category_id' => $cat, 'product_id' => $id]);
        }

        return $id;
    }

    private function coupon(array $over = []): int
    {
        return DB::table('coupons')->insertGetId($over + [
            'code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'min_order' => 0, 'per_customer_limit' => 0, 'used_count' => 0,
            'applies_to' => 'all', 'customer_scope' => 'all', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function check(array $items, array $extra = [])
    {
        return $this->postJson('/api/cart/discount', ['items' => array_map(fn ($q, $id) => ['id' => "db-{$id}", 'qty' => $q], $items, array_keys($items))] + $extra);
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_percent_fixed_and_free_shipping(): void
    {
        $a = $this->product(20);
        $b = $this->product(5);
        $this->coupon(['max_discount' => 2]);
        $this->coupon(['code' => 'FIVE', 'type' => 'fixed', 'value' => 50]);
        $this->coupon(['code' => 'SHIP', 'type' => 'free_shipping', 'value' => 0]);

        $this->check([$a => 1, $b => 2], ['code' => 'save10'])->assertOk()
            ->assertJsonPath('subtotal', 30)->assertJsonPath('coupon.code', 'SAVE10')->assertJsonPath('coupon.discount', 2);   // 3 ← سقف 2
        $this->check([$a => 1, $b => 2], ['code' => 'FIVE'])->assertJsonPath('coupon.discount', 30);   // لا يتجاوز السلة
        $this->check([$a => 1], ['code' => 'SHIP'])->assertJsonPath('coupon.discount', 0)->assertJsonPath('coupon.free_shipping', true);
        $this->check([$a => 1], ['code' => 'NOPE'])->assertJsonPath('coupon', null)->assertJsonPath('error', fn ($e) => is_string($e) && $e !== '');
    }

    public function test_scope_products_categories_with_children_brands_and_exclusions(): void
    {
        $inChild = $this->product(10, [], null, $this->catChild);
        $sale = $this->product(10, ['brand_id' => $this->brand], 15);
        $other = $this->product(10);

        $this->coupon(['code' => 'CAT', 'applies_to' => 'categories', 'target_ids' => json_encode([$this->catParent])]);
        $this->check([$inChild => 1, $other => 1], ['code' => 'CAT'])->assertJsonPath('coupon.discount', 1);

        $this->coupon(['code' => 'PRD', 'applies_to' => 'products', 'target_ids' => json_encode([$other])]);
        $this->check([$inChild => 1, $other => 2], ['code' => 'PRD'])->assertJsonPath('coupon.discount', 2);
        $this->check([$inChild => 1], ['code' => 'PRD'])->assertJsonPath('coupon', null);   // لا منتجات مشمولة

        $this->coupon(['code' => 'BRD', 'applies_to' => 'brands', 'target_ids' => json_encode([$this->brand])]);
        $this->check([$sale => 1, $other => 1], ['code' => 'BRD'])->assertJsonPath('coupon.discount', 1);

        $this->coupon(['code' => 'NOSALE', 'exclude_sale' => true, 'exclude_ids' => json_encode([$inChild])]);
        $this->check([$sale => 1, $other => 1, $inChild => 1], ['code' => 'NOSALE'])->assertJsonPath('coupon.discount', 1);
    }

    public function test_conditions_dates_country_min_and_limits(): void
    {
        $p = $this->product(10);
        $this->coupon(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->coupon(['code' => 'OLD', 'ends_at' => now()->subMinute()]);
        $this->coupon(['code' => 'OFF', 'is_active' => false]);
        $this->coupon(['code' => 'USED', 'usage_limit' => 2, 'used_count' => 2]);
        $this->coupon(['code' => 'MIN', 'min_order' => 25]);
        $this->coupon(['code' => 'ITEMS', 'min_items' => 3]);
        $this->coupon(['code' => 'SAONLY', 'countries' => json_encode(['SA'])]);
        foreach (['LATER', 'OLD', 'OFF', 'USED', 'MIN', 'ITEMS'] as $c) {
            $this->check([$p => 2], ['code' => $c])->assertJsonPath('coupon', null);
        }
        $this->check([$p => 3], ['code' => 'MIN'])->assertJsonPath('coupon.discount', 3);
        $this->check([$p => 3], ['code' => 'ITEMS'])->assertJsonPath('coupon.discount', 3);
        $this->check([$p => 1], ['code' => 'SAONLY'])->assertJsonPath('coupon.discount', 1);   // الدولة غير معروفة بعد (السلة)
        $this->check([$p => 1], ['code' => 'SAONLY', 'country' => 'KW'])->assertJsonPath('coupon', null);
        $this->check([$p => 1], ['code' => 'SAONLY', 'country' => 'SA'])->assertJsonPath('coupon.discount', 1);
    }

    public function test_new_customer_and_per_customer_limit(): void
    {
        $p = $this->product(10);
        $c = $this->coupon(['code' => 'NEW', 'customer_scope' => 'new']);
        $this->coupon(['code' => 'ONCE', 'per_customer_limit' => 1]);
        DB::table('orders')->insert([
            'order_number' => '123456', 'status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 10, 'discount' => 1, 'shipping_fee' => 0, 'total' => 9, 'coupon_id' => DB::table('coupons')->where('code', 'ONCE')->value('id'),
            'customer_name' => 'س', 'customer_email' => 'old@x.com', 'customer_phone' => '+96551234567', 'shipping_country' => 'KW', 'shipping_address' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->check([$p => 1], ['code' => 'NEW', 'phone' => '+96551234567'])->assertJsonPath('coupon', null);
        $this->check([$p => 1], ['code' => 'NEW', 'email' => 'OLD@x.com'])->assertJsonPath('coupon', null);
        $this->check([$p => 1], ['code' => 'NEW', 'phone' => '+96599999999'])->assertJsonPath('coupon.discount', 1);
        $this->check([$p => 1], ['code' => 'ONCE', 'phone' => '+96551234567'])->assertJsonPath('coupon', null);
        $this->check([$p => 1], ['code' => 'ONCE', 'phone' => '+96599999999'])->assertJsonPath('coupon.discount', 1);
        $this->assertNotNull($c);
    }

    public function test_auto_offer_and_switches(): void
    {
        $p = $this->product(10);
        $this->coupon(['code' => 'OFFER-A', 'is_auto' => true, 'title' => 'عرض الشتاء', 'value' => 5]);
        $this->coupon(['code' => 'OFFER-B', 'is_auto' => true, 'title' => 'عرض أكبر', 'value' => 20, 'min_order' => 50]);
        $this->coupon();

        $this->check([$p => 2])->assertJsonPath('offer.title', 'عرض الشتاء')->assertJsonPath('offer.discount', 1)->assertJsonPath('offer.code', null);
        $this->check([$p => 5])->assertJsonPath('offer.title', 'عرض أكبر')->assertJsonPath('offer.discount', 10);
        $this->check([$p => 1], ['code' => 'OFFER-A'])->assertJsonPath('coupon', null);   // العرض لا يُكتب ككود

        app(Settings::class)->set('coupons', ['codes_enabled' => false, 'offers_enabled' => true]);
        $this->check([$p => 1], ['code' => 'SAVE10'])->assertJsonPath('codes_enabled', false)->assertJsonPath('coupon', null);
        $this->getJson('/api/settings/public')->assertJsonPath('coupons_enabled', false);
        $this->assertStringContainsString('id="couponForm" novalidate hidden', $this->get('/cart')->getContent());   // مخفية من الخادم بدون وميض

        app(Settings::class)->set('coupons', ['codes_enabled' => true, 'offers_enabled' => false]);
        $this->assertStringNotContainsString('id="couponForm" novalidate hidden', $this->get('/cart')->getContent());
        $this->check([$p => 2])->assertJsonPath('offer', null);
    }

    private function orderBody(int $pid, int $qty, float $price, float $expected, array $over = []): array
    {
        return $over + [
            'token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => [['id' => "db-{$pid}", 'qty' => $qty, 'price' => $price]],
            'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => $expected,
            'name' => 'سالم علي', 'phone' => '+9655'.random_int(1000000, 9999999), 'email' => 'buyer@x.com', 'governorate' => 'العاصمة', 'area' => 'الشامية',
            'block' => '1', 'street' => '2', 'house' => '3',
        ];
    }

    public function test_order_applies_coupon_offer_and_rejects_invalid(): void
    {
        $p = $this->product(10);
        $id = $this->coupon(['code' => 'SAVE10']);
        // 20 - 2 + توصيل 2 = 20
        $r = $this->postJson('/api/orders', $this->orderBody($p, 2, 10, 20, ['coupon' => 'save10']))->assertCreated();
        $o = DB::table('orders')->latest('id')->first();
        $this->assertSame('SAVE10', $o->coupon_code);
        $this->assertEquals(2, (float) $o->discount);
        $this->assertEquals(1, DB::table('coupons')->where('id', $id)->value('used_count'));

        $this->postJson('/api/orders', $this->orderBody($p, 1, 10, 11, ['coupon' => 'WRONG']))->assertStatus(422);

        // عرض تلقائي بشحن مجاني بدون كود
        DB::table('coupons')->delete();
        $this->coupon(['code' => 'OFFER-X', 'is_auto' => true, 'title' => 'شحن مجاني للجميع', 'type' => 'free_shipping', 'value' => 0]);
        $this->postJson('/api/orders', $this->orderBody($p, 1, 10, 10))->assertCreated();
        $o = DB::table('orders')->latest('id')->first();
        $this->assertSame('شحن مجاني للجميع', $o->coupon_code);
        $this->assertEquals(0, (float) $o->shipping_fee);
        // واجهة لا تعرف العروض (الإجمالي بدون العرض) تُقبل ويُطبّق العرض؛ أي إجمالي آخر يُرفض
        $this->postJson('/api/orders', $this->orderBody($p, 1, 10, 12))->assertCreated();
        $this->assertEquals(10, (float) DB::table('orders')->latest('id')->value('total'));
        $this->postJson('/api/orders', $this->orderBody($p, 1, 10, 13))->assertStatus(422);
        $this->assertNotNull($r);
    }

    public function test_admin_crud_and_permissions(): void
    {
        $p = $this->product(10);
        $this->getJson('/api/admin/coupons')->assertUnauthorized();

        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/coupons')->assertOk();
        $this->postJson('/api/admin/coupons', ['code' => 'X1X', 'type' => 'percent', 'value' => 5, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertForbidden();

        $this->actingAs($this->admin('manager'), 'admin');
        $this->postJson('/api/admin/coupons', ['code' => 'bad code', 'type' => 'percent', 'value' => 5, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertStatus(422);
        $this->postJson('/api/admin/coupons', ['code' => 'P150', 'type' => 'percent', 'value' => 150, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertStatus(422);
        $this->postJson('/api/admin/coupons', ['code' => 'PRD', 'type' => 'fixed', 'value' => 1, 'applies_to' => 'products', 'customer_scope' => 'all'])->assertStatus(422);
        $this->postJson('/api/admin/coupons', ['is_auto' => true, 'type' => 'percent', 'value' => 5, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertStatus(422);   // العرض يحتاج اسماً

        $id = $this->postJson('/api/admin/coupons', [
            'code' => 'vip-25', 'title' => 'كبار العملاء', 'type' => 'percent', 'value' => 25, 'max_discount' => 5, 'free_shipping' => true,
            'applies_to' => 'products', 'target_ids' => [$p], 'countries' => ['KW'], 'customer_scope' => 'registered', 'min_items' => 2,
            'usage_limit' => 100, 'per_customer_limit' => 1, 'starts_at' => '2026-01-01T10:00', 'ends_at' => '2027-01-01T10:00',
        ])->assertCreated()->assertJsonPath('coupon.code', 'VIP-25')->assertJsonPath('coupon.state', 'active')->json('coupon.id');
        $row = DB::table('coupons')->find($id);
        $this->assertSame('2026-01-01 07:00:00', (string) $row->starts_at);   // توقيت الكويت ← UTC
        $this->postJson('/api/admin/coupons', ['code' => 'VIP-25', 'type' => 'fixed', 'value' => 1, 'applies_to' => 'all', 'customer_scope' => 'all'])->assertStatus(422);

        $auto = $this->postJson('/api/admin/coupons', ['is_auto' => true, 'title' => 'عرض', 'type' => 'fixed', 'value' => 1, 'applies_to' => 'all', 'customer_scope' => 'all'])
            ->assertCreated()->json('coupon');
        $this->assertStringStartsWith('OFFER-', $auto['code']);

        $this->putJson("/api/admin/coupons/{$id}", ['code' => 'VIP-25', 'type' => 'fixed', 'value' => 3, 'applies_to' => 'all', 'customer_scope' => 'all'])
            ->assertOk()->assertJsonPath('coupon.type', 'fixed')->assertJsonPath('coupon.target_ids', []);
        $this->patchJson("/api/admin/coupons/{$id}/active", ['active' => false])->assertOk();
        $this->getJson('/api/admin/coupons')->assertOk()->assertJsonPath('coupons.0.state', fn ($s) => in_array($s, ['active', 'off'], true));
        $this->putJson('/api/admin/coupons/settings', ['codes_enabled' => false, 'offers_enabled' => true])->assertOk()->assertJsonPath('settings.codes_enabled', false);
        $this->deleteJson("/api/admin/coupons/{$id}")->assertOk();
        $this->assertNull(DB::table('coupons')->find($id));
        $this->assertTrue(DB::table('audit_log')->where('entity', 'coupon')->where('action', 'coupon.create')->exists());
    }
}
