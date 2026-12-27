<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Services\Systempos\Inventory;
use App\Services\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** إصلاحات الفحص الدوري (20 ديسمبر 2026) */
class HealthCheckFixesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A '.$role, 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function product(float $price, int $stock = 50, ?float $cost = null): array
    {
        static $n = 0;
        $n++;
        $id = DB::table('products')->insertGetId(['slug' => "hc{$n}", 'name_ar' => "منتج {$n}", 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        $vid = DB::table('product_variants')->insertGetId(['product_id' => $id, 'sku' => "HC{$n}", 'price' => $price, 'cost' => $cost, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $vid];
    }

    private function body(int $pid, int $qty, float $price, float $expected, array $over = []): array
    {
        return $over + [
            'token' => 'tok-'.bin2hex(random_bytes(8)), 'items' => [['id' => "db-{$pid}", 'qty' => $qty, 'price' => $price]],
            'country' => 'KW', 'delivery' => 'standard', 'payment' => 'cod', 'expected_total' => $expected,
            'name' => 'سالم علي', 'phone' => '+96551234567', 'email' => 'buyer@x.com', 'governorate' => 'العاصمة', 'area' => 'الشامية',
            'block' => '1', 'street' => '2', 'house' => '3',
        ];
    }

    private function editPayload(object $o, int $vid, int $qty, float $price): array
    {
        return ['name' => $o->customer_name, 'phone' => '+96551234999', 'email' => '', 'country' => 'KW', 'area' => 'الشامية', 'block' => '1',
            'items' => [['variant_id' => $vid, 'name' => 'x', 'qty' => $qty, 'price' => $price]], 'shipping_fee' => (float) $o->shipping_fee,
            'payment_status' => 'pending', 'discount' => 0];
    }

    /** 2) تعديل طلب قديم لا يغيّر تكلفة القطعة وقت البيع (ولا ربحه في التقارير) */
    public function test_editing_order_keeps_unit_cost(): void
    {
        [$pid, $vid] = $this->product(10, 20, 4);
        $this->postJson('/api/orders', $this->body($pid, 2, 10, 22))->assertCreated();
        $o = DB::table('orders')->latest('id')->first();
        $this->assertEquals(4, DB::table('order_items')->where('order_id', $o->id)->value('unit_cost'));
        DB::table('product_variants')->where('id', $vid)->update(['cost' => 7]);   // التكلفة تغيّرت بعد الطلب

        $this->actingAs($this->admin(), 'admin');
        $r = $this->postJson("/api/admin/orders/{$o->id}", $this->editPayload($o, $vid, 2, 10));
        $this->assertSame(200, $r->status(), $r->getContent());
        $this->assertEquals(4, DB::table('order_items')->where('order_id', $o->id)->value('unit_cost'));
        // زيادة الكمية: القطعتان القديمتان بـ 4 والجديدتان بـ 7 ← 5.5
        $this->postJson("/api/admin/orders/{$o->id}", $this->editPayload($o, $vid, 4, 10))->assertOk();
        $this->assertEquals(5.5, DB::table('order_items')->where('order_id', $o->id)->value('unit_cost'));
    }

    /** 3) جهاز الكاشير: بعد دخول كاشير برمزه تبقى صفحات اللوحة خارج نقطة البيع مقفلة لنفس الجلسة */
    public function test_cashier_device_locks_rest_of_dashboard(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->postJson(self::API.'/cashiers', ['name' => 'سارة', 'pin' => '1234', 'role' => 'cashier'])->assertOk();
        $this->postJson(self::API.'/cashiers', ['name' => 'مدير', 'pin' => '432100', 'role' => 'manager'])->assertOk();
        $this->putJson(self::API.'/settings', ['pin' => ['required' => true]])->assertOk();
        $this->getJson('/api/admin/orders')->assertOk();   // قبل دخول أي كاشير: عادي

        $tok = $this->postJson(self::API.'/pin/login', ['pin' => '1234'])->assertOk()->assertJsonPath('pos_device', true)->json('token');
        $this->getJson('/api/admin/orders')->assertForbidden()->assertJsonPath('error.code', 'pos_device');
        $this->getJson('/api/admin/backups')->assertForbidden();
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('pos_device', true);
        $this->getJson(self::API.'/sell/boot', ['X-POS-User' => $tok])->assertOk();
        // الخروج من رمز الكاشير لا يفتح اللوحة
        $this->postJson(self::API.'/pin/logout', [], ['X-POS-User' => $tok])->assertOk();
        $this->getJson('/api/admin/orders')->assertForbidden();
        // المدير برمزه يرجع الجهاز طبيعي
        $this->postJson(self::API.'/pin/login', ['pin' => '432100'])->assertOk()->assertJsonPath('pos_device', false);
        $this->getJson('/api/admin/orders')->assertOk();
        // «PIN إلزامي» مطفي = لا قفل حتى لو دخل كاشير
        $this->postJson(self::API.'/pin/login', ['pin' => '1234'])->assertOk();
        \App\Services\Systempos\PosConfig::set(['pin' => ['required' => false]]);
        $this->getJson('/api/admin/orders')->assertOk();
    }

    /** 4) العميل الموقوف لا يطلب حتى لو كان داخلاً */
    public function test_blocked_customer_cannot_order_from_open_session(): void
    {
        [$pid] = $this->product(10);
        $c = Customer::forceCreate(['full_name' => 'سالم', 'email' => 'c@x.com', 'phone_country' => 'KW', 'phone' => '51234567', 'password' => bcrypt('x12345678'), 'status' => 'active', 'email_verified_at' => now()]);
        $this->actingAs($c, 'customer')->postJson('/api/orders', $this->body($pid, 1, 10, 12))->assertCreated();
        $c->forceFill(['status' => 'blocked'])->save();
        $this->actingAs($c, 'customer')->postJson('/api/orders', $this->body($pid, 1, 10, 12))->assertForbidden()->assertJsonPath('error.code', 'blocked');
        $this->assertSame(1, DB::table('orders')->count());
    }

    /** 8) طلب حجز مسبق صار «تم الشحن» قبل دخول البضاعة ← يُخصم عند دخولها */
    public function test_shipped_preorder_takes_stock_when_goods_arrive(): void
    {
        [$pid, $vid] = $this->product(10, 0, 3);
        DB::table('products')->where('id', $pid)->update(['preorder' => true]);
        $this->postJson('/api/orders', $this->body($pid, 1, 10, 12))->assertCreated();
        $o = DB::table('orders')->latest('id')->first();
        $this->assertTrue((bool) DB::table('order_items')->where('order_id', $o->id)->value('preorder'));
        DB::table('orders')->where('id', $o->id)->update(['status' => 'shipped']);
        $old = DB::table('orders')->insertGetId((array) collect((array) $o)->except(['id', 'order_number'])->merge(['status' => 'completed', 'created_at' => '2026-11-01 10:00:00'])->all());
        DB::table('order_items')->insert(['order_id' => $old, 'product_id' => $pid, 'variant_id' => $vid, 'name_ar' => 'x', 'sku' => 'HC', 'unit_price' => 10, 'qty' => 1, 'line_total' => 10, 'preorder' => true]);

        $this->actingAs($this->admin(), 'admin');
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 10, 'stock_qty' => 3, 'stock_seen' => 0])->assertOk()->assertJsonPath('product.stock_qty', 2);
        $this->assertFalse((bool) DB::table('order_items')->where('order_id', $o->id)->value('preorder'));
        $this->assertEquals(3, DB::table('order_items')->where('order_id', $o->id)->value('unit_cost'));
        // الطلب القديم (قبل الإصلاح) لا يُلمس
        $this->assertTrue((bool) DB::table('order_items')->where('order_id', $old)->value('preorder'));
    }

    /** 14) الطلب الملغي لا يستهلك كود الخصم */
    public function test_cancelled_order_frees_coupon_use(): void
    {
        [$pid] = $this->product(10);
        $cid = DB::table('coupons')->insertGetId(['code' => 'ONE', 'type' => 'fixed', 'value' => 1, 'usage_limit' => 1, 'used_count' => 0, 'is_active' => true, 'min_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/orders', $this->body($pid, 1, 10, 11, ['coupon' => 'ONE']))->assertCreated();
        $this->assertSame(1, (int) DB::table('coupons')->where('id', $cid)->value('used_count'));
        $this->postJson('/api/orders', $this->body($pid, 1, 10, 11, ['coupon' => 'ONE', 'phone' => '+96551234568']))->assertStatus(422);
        DB::table('orders')->update(['status' => 'cancelled']);
        $this->postJson('/api/orders', $this->body($pid, 1, 10, 11, ['coupon' => 'ONE', 'phone' => '+96551234568']))->assertCreated();
    }

    /** 15) قفل الشهر بتاريخ الكويت */
    public function test_month_lock_uses_kuwait_date(): void
    {
        $this->assertSame('2026-12-01', \App\Services\Systempos\Sales::kwDate('2026-11-30 22:30:00'));
        $this->assertSame('2026-11-30', \App\Services\Systempos\Sales::kwDate('2026-11-30 20:59:59'));
    }

    /** 12، 13، 17) صفحة 404 عربية، عنوان H1 في الرئيسية، والروابط الغريبة لا تعطي 500 */
    public function test_404_page_home_h1_and_array_params(): void
    {
        $this->get('/zzz-not-here')->assertNotFound()->assertSee('الصفحة غير موجودة')->assertSee('الرجوع للرئيسية')->assertSee('noindex', false);
        $this->assertStringContainsString('<h1', $this->get('/')->assertOk()->getContent());
        $this->getJson('/api/orders/view?n[]=1')->assertNotFound();
        $this->getJson('/api/search?q[]=x')->assertOk();
    }

    /** 6) النسخة الصغيرة من الصورة إن وجدت */
    public function test_thumb_url_only_when_file_exists(): void
    {
        $dir = public_path('uploads/hc-test');
        @mkdir($dir, 0755, true);
        file_put_contents("$dir/a.webp", 'x');
        file_put_contents("$dir/a-thumb.webp", 'x');
        file_put_contents("$dir/b.webp", 'x');
        try {
            $this->assertSame('uploads/hc-test/a-thumb.webp', \App\Services\Catalog::thumb('uploads/hc-test/a.webp'));
            $this->assertNull(\App\Services\Catalog::thumb('uploads/hc-test/b.webp'));
            $this->assertNull(\App\Services\Catalog::thumb('images/cat-1.webp'));
        } finally {
            array_map('unlink', glob("$dir/*"));
            @rmdir($dir);
        }
    }

    /** 19) لا رجوع لملفات التحديث السابق بعد تحديث قاعدة البيانات */
    public function test_updater_rollback_refused_after_migrations(): void
    {
        $f = Updater::dir().'/last.json';
        @mkdir(dirname($f), 0755, true);
        $had = is_file($f) ? file_get_contents($f) : null;
        try {
            file_put_contents($f, json_encode(['backup' => '/nope', 'replaced' => [], 'created' => [], 'dirs' => []]));
            $u = app(Updater::class);
            $this->assertTrue($u->canRollback());
            $u->markMigrated(['2027_01_01_000001_x']);
            $this->assertFalse($u->canRollback());
            $this->assertFalse($u->rollback());
            $this->assertFileExists($f);
        } finally {
            $had === null ? @unlink($f) : file_put_contents($f, $had);
        }
    }
}
