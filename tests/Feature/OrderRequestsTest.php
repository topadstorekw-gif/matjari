<?php

namespace Tests\Feature;

use App\Http\Controllers\OrderController;
use App\Models\Admin;
use App\Models\Customer;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** الإلغاء والإرجاع من العميل، الاستلام من المحل، الحد الأدنى للطلب، الحجز المسبق، أسئلة المنتجات، إدارة التطبيق */
class OrderRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        DB::table('coupons')->delete();
    }

    private function product(float $price, int $stock = 50, array $over = []): int
    {
        static $n = 0;
        $n++;
        $id = DB::table('products')->insertGetId($over + ['slug' => "q{$n}", 'name_ar' => "منتج {$n}", 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "QS{$n}", 'price' => $price, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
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

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function placed(): object
    {
        return DB::table('orders')->latest('id')->first();
    }

    public function test_customer_cancels_before_shipping_and_stock_returns(): void
    {
        $p = $this->product(10, 5);
        $this->postJson('/api/orders', $this->body($p, 2, 10, 22))->assertCreated();
        $o = $this->placed();
        $this->assertSame(3, (int) DB::table('product_variants')->where('product_id', $p)->value('stock_qty'));
        $k = OrderController::key($o);

        $this->getJson("/api/orders/view?n={$o->order_number}&k={$k}")->assertOk()->assertJsonPath('order.can_cancel', true);
        $this->getJson('/api/orders/reasons')->assertOk()->assertJsonPath('cancel.0.code', 'changed_mind');

        $this->postJson('/api/orders/cancel', ['n' => $o->order_number, 'k' => 'bad', 'reason' => 'changed_mind'])->assertNotFound();
        $this->postJson('/api/orders/cancel', ['n' => $o->order_number, 'k' => $k, 'reason' => 'nope'])->assertStatus(422);
        $this->postJson('/api/orders/cancel', ['n' => $o->order_number, 'k' => $k, 'reason' => 'duplicate', 'note' => 'كررته'])
            ->assertOk()->assertJsonPath('order.status', 'cancelled');
        $o = DB::table('orders')->find($o->id);
        $this->assertSame('cancelled', $o->status);
        $this->assertStringContainsString('طلب مكرر', $o->cancel_reason);
        $this->assertSame(5, (int) DB::table('product_variants')->where('product_id', $p)->value('stock_qty'));
        // مرة ثانية: لا يمكن
        $this->postJson('/api/orders/cancel', ['n' => $o->order_number, 'k' => $k, 'reason' => 'duplicate'])->assertStatus(422);

        // بعد الشحن لا يُلغى، والإعداد يوقفه
        $this->postJson('/api/orders', $this->body($p, 1, 10, 12))->assertCreated();
        $o2 = $this->placed();
        DB::table('orders')->where('id', $o2->id)->update(['status' => 'shipped']);
        $this->postJson('/api/orders/cancel', ['n' => $o2->order_number, 'k' => OrderController::key($o2), 'reason' => 'late'])->assertStatus(422);
        DB::table('orders')->where('id', $o2->id)->update(['status' => 'new']);
        app(Settings::class)->set('orders', ['customer_cancel' => false, 'returns_enabled' => true, 'returns_days' => 14]);
        $this->postJson('/api/orders/cancel', ['n' => $o2->order_number, 'k' => OrderController::key($o2), 'reason' => 'late'])->assertStatus(422);
    }

    public function test_return_request_with_images_and_admin_review(): void
    {
        Storage::fake('public');
        $p = $this->product(10);
        $this->postJson('/api/orders', $this->body($p, 2, 10, 22))->assertCreated();
        $o = $this->placed();
        $k = OrderController::key($o);
        $item = DB::table('order_items')->where('order_id', $o->id)->value('id');
        $req = fn (array $x = []) => $this->post('/api/orders/return', $x + ['n' => $o->order_number, 'k' => $k, 'type' => 'return', 'reason' => 'defective',
            'items' => [['id' => $item, 'qty' => 1]]], ['Accept' => 'application/json']);

        $req()->assertStatus(422);   // الطلب لم يكتمل بعد
        DB::table('orders')->where('id', $o->id)->update(['status' => 'completed']);
        DB::table('order_status_history')->insert(['order_id' => $o->id, 'from_status' => 'shipped', 'to_status' => 'completed', 'created_at' => now()->subDays(2)]);

        $req(['reason' => 'other'])->assertStatus(422);   // «سبب آخر» بدون ملاحظة
        $req(['items' => [['id' => 999999, 'qty' => 1]]])->assertStatus(422);
        $r = $req(['note' => 'لا يشحن', 'images' => [UploadedFile::fake()->image('a.jpg', 800, 600)]])->assertCreated();
        $this->assertSame('pending', $r->json('request.status'));
        $this->assertCount(1, $r->json('request.images'));
        $req()->assertStatus(422);   // طلب نشط واحد

        $this->getJson("/api/orders/view?n={$o->order_number}&k={$k}")->assertOk()
            ->assertJsonPath('order.can_return', false)->assertJsonPath('order.returns.0.type', 'return');

        $this->getJson('/api/admin/returns')->assertUnauthorized();
        $this->actingAs($this->admin(), 'admin');
        $list = $this->getJson('/api/admin/returns')->assertOk();
        $this->assertSame(1, $list->json('counts.pending'));
        $id = $list->json('returns.0.id');
        $this->putJson("/api/admin/returns/{$id}", ['status' => 'approved', 'admin_note' => 'أرسل المنتج للمحل', 'notify' => false])->assertOk();
        $this->assertSame('approved', DB::table('return_requests')->where('id', $id)->value('status'));
        $this->putJson('/api/admin/returns-settings', ['customer_cancel' => true, 'returns_enabled' => true, 'returns_days' => 1])->assertOk();

        // انتهت المدة (يوم واحد واكتمل قبل يومين)
        DB::table('return_requests')->where('id', $id)->update(['status' => 'completed']);
        $req()->assertStatus(422);
    }

    public function test_pickup_and_min_order(): void
    {
        $p = $this->product(3);
        $s = app(Settings::class);
        $s->set('pickup', ['enabled' => true, 'title' => 'استلام من المحل', 'address' => 'الشويخ، شارع 1', 'hours' => '10ص - 10م', 'map_url' => '', 'note' => '', 'countries' => ['KW']]);
        $ship = $s->get('shipping');
        $ship['kw']['min_order'] = 5;
        $s->set('shipping', $ship);

        $pub = $this->getJson('/api/settings/public')->assertOk();
        $this->assertEquals(5, $pub->json('min_order.KW'));
        $this->assertSame('الشويخ، شارع 1', $pub->json('pickup.address'));

        $q = $this->postJson('/api/shipping/quote', ['country' => 'KW', 'items' => [['id' => "db-{$p}", 'qty' => 1]], 'subtotal' => 3])->assertOk();
        $this->assertContains('pickup', collect($q->json('options'))->pluck('id')->all());

        // أقل من الحد الأدنى
        $this->postJson('/api/orders', $this->body($p, 1, 3, 5))->assertStatus(422)->assertJsonPath('error.code', 'min_order');
        // استلام بدون عنوان وبدون رسوم
        $b = $this->body($p, 2, 3, 6, ['delivery' => 'pickup']);
        unset($b['governorate'], $b['area'], $b['block'], $b['street'], $b['house']);
        $this->postJson('/api/orders', $b)->assertCreated();
        $o = $this->placed();
        $this->assertEquals(0, (float) $o->shipping_fee);
        $this->assertTrue((bool) json_decode($o->shipping_address, true)['pickup']);
    }

    public function test_preorder_out_of_stock_product(): void
    {
        $p = $this->product(10, 0, ['preorder' => true, 'preorder_note' => 'يصل خلال أسبوعين']);
        $plain = $this->product(10, 0);
        $slug = DB::table('products')->where('id', $p)->value('slug');
        $this->getJson("/api/products/{$slug}")->assertOk()->assertJsonPath('product.preorder', true)->assertJsonPath('product.preorder_note', 'يصل خلال أسبوعين');

        $this->postJson('/api/orders', $this->body($plain, 1, 10, 12))->assertStatus(409);
        $this->postJson('/api/orders', $this->body($p, 2, 10, 22))->assertCreated();
        $o = $this->placed();
        $this->assertTrue((bool) DB::table('order_items')->where('order_id', $o->id)->value('preorder'));
        $this->assertSame(0, (int) DB::table('product_variants')->where('product_id', $p)->value('stock_qty'));
        // الإلغاء لا يضيف مخزوناً لمنتج محجوز مسبقاً
        $this->postJson('/api/orders/cancel', ['n' => $o->order_number, 'k' => OrderController::key($o), 'reason' => 'changed_mind'])->assertOk();
        $this->assertSame(0, (int) DB::table('product_variants')->where('product_id', $p)->value('stock_qty'));
    }

    public function test_preorder_takes_stock_when_goods_arrive(): void
    {
        \App\Services\Systempos\Inventory::resetReady();
        $p = $this->product(10, 0, ['preorder' => true]);
        $vid = (int) DB::table('product_variants')->where('product_id', $p)->value('id');
        $this->postJson('/api/orders', $this->body($p, 2, 10, 22))->assertCreated();
        $a = $this->placed();
        $this->postJson('/api/orders', $this->body($p, 1, 10, 12, ['phone' => '+96551234568']))->assertCreated();
        $b = $this->placed();
        $this->postJson('/api/orders', $this->body($p, 1, 10, 12, ['phone' => '+96551234569']))->assertCreated();
        $done = $this->placed();
        DB::table('orders')->where('id', $done->id)->update(['status' => 'completed']);   // المكتمل قبل دخول البضاعة يُخصم له أيضاً (بالدور)
        $pre = fn ($o) => (bool) DB::table('order_items')->where('order_id', $o->id)->value('preorder');
        $stock = fn () => (int) DB::table('product_variants')->where('id', $vid)->value('stock_qty');
        $this->actingAs($this->admin(), 'admin');
        // وصلت قطعة واحدة: الطلب الأقدم يحتاج 2 فينتظر، والأحدث لا يتخطاه
        $this->patchJson("/api/admin/products/{$p}/quick", ['price' => 10, 'stock_qty' => 1, 'stock_seen' => 0])->assertOk()->assertJsonPath('product.stock_qty', 1);
        $this->assertTrue($pre($a));
        $this->assertTrue($pre($b));
        // وصلت 4 أخرى (5): الأقدم يأخذ 2 ثم التالي 1 ثم المكتمل 1، ويبقى 1 للبيع
        $this->patchJson("/api/admin/products/{$p}/quick", ['price' => 10, 'stock_qty' => 5, 'stock_seen' => 1])->assertOk()->assertJsonPath('product.stock_qty', 1);
        $this->assertSame(1, $stock());
        $this->assertFalse($pre($a));
        $this->assertFalse($pre($b));
        $this->assertFalse($pre($done));
        $this->assertSame(3, DB::table('pos_stock_movements')->where('variant_id', $vid)->where('type', 'preorder')->count());
        $this->assertSame(-2, (int) DB::table('pos_stock_movements')->where('type', 'preorder')->where('ref_id', $a->id)->value('qty_change'));
        // إلغاء طلب اكتمل حجزه يرجّع قطعته للمخزون
        $this->postJson('/api/orders/cancel', ['n' => $b->order_number, 'k' => OrderController::key($b), 'reason' => 'changed_mind'])->assertOk();
        $this->assertSame(2, $stock());
    }

    public function test_product_questions_flow(): void
    {
        $p = $this->product(10);
        $this->getJson("/api/products/{$p}/questions")->assertOk()->assertJsonPath('total', 0);
        $this->postJson("/api/products/{$p}/questions", ['question' => 'هل يدعم الشحن السريع؟'])->assertUnauthorized();

        $c = Customer::forceCreate(['full_name' => 'منى أحمد', 'email' => 'm@x.com', 'phone_country' => 'KW', 'phone' => '51234568', 'password' => bcrypt('x12345678'), 'status' => 'active', 'email_verified_at' => now()]);
        $this->actingAs($c, 'customer')->postJson("/api/products/{$p}/questions", ['question' => 'هل'])->assertStatus(422);
        $this->actingAs($c, 'customer')->postJson("/api/products/{$p}/questions", ['question' => 'هل يدعم الشحن السريع؟'])->assertCreated();
        $this->actingAs($c, 'customer')->getJson("/api/products/{$p}/questions")->assertOk()->assertJsonPath('total', 0)->assertJsonCount(1, 'mine');

        $this->actingAs($this->admin('staff'), 'admin');
        $id = $this->getJson('/api/admin/questions?status=pending')->assertOk()->json('questions.0.id');
        $this->putJson("/api/admin/questions/{$id}", ['answer' => 'نعم، يدعم 20 واط.'])->assertOk();
        $this->getJson("/api/products/{$p}/questions")->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('questions.0.answer', 'نعم، يدعم 20 واط.')->assertJsonPath('questions.0.name', 'منى');
        // صفحة المنتج: التقييمات والأسئلة في إطار واحد، وعدد الأسئلة يصل مع الصفحة
        $html = $this->get('/p/'.DB::table('products')->where('id', $p)->value('slug'))->assertOk()->getContent();
        $this->assertStringContainsString('"questions":{"count":1,"name":', $html);
        $this->assertStringContainsString('<div class="pd-card rq" id="rq">', $html);
        $this->deleteJson("/api/admin/questions/{$id}")->assertOk();
        $this->getJson("/api/products/{$p}/questions")->assertJsonPath('total', 0);
    }

    public function test_app_control_popup_stats_and_favorites(): void
    {
        $this->getJson('/api/admin/app-manage')->assertUnauthorized();
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/app-manage')->assertForbidden();
        $this->actingAs($this->admin(), 'admin');
        $this->getJson('/api/admin/app-manage')->assertOk();
        $this->putJson('/api/admin/app-manage/control', ['min_version' => 'abc'])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/control', ['min_version' => '0.11.0', 'latest_version' => '0.12', 'update_message' => 'حدّث',
            'maintenance' => true, 'maintenance_message' => 'صيانة'])->assertOk();
        $this->putJson('/api/admin/app-manage/popup', ['enabled' => true, 'image' => 'javascript:x', 'frequency' => 'once'])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/popup', ['enabled' => true, 'image' => 'uploads/a.webp', 'link' => '/deals', 'button' => 'تسوّق', 'frequency' => 'daily'])->assertOk();

        $this->assertSame(0, $this->getJson('/api/settings/public')->json('app.card_style'));
        $this->putJson('/api/admin/app-manage/card-style', ['card_style' => 13])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/card-style', ['card_style' => 7])->assertOk();

        $pub = $this->getJson('/api/settings/public')->assertOk();
        $this->assertSame(7, $pub->json('app.card_style'));
        // خط التطبيق
        $this->assertSame(0, $pub->json('app.font_style'));
        $this->putJson('/api/admin/app-manage/font-style', ['font_style' => 3])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/font-style', ['font_style' => 2])->assertOk();
        $this->assertSame(2, $this->getJson('/api/settings/public')->json('app.font_style'));
        $this->assertSame(7, $this->getJson('/api/settings/public')->json('app.card_style'));
        // شكل الشريط السفلي وصفحة الأقسام
        $this->assertSame(0, $pub->json('app.nav_style'));
        $this->assertSame(0, $pub->json('app.cats_style'));
        $this->putJson('/api/admin/app-manage/look', ['nav_style' => 8])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/look', ['nav_style' => 7])->assertOk();
        $this->assertSame(7, $this->getJson('/api/settings/public')->json('app.nav_style'));
        $this->putJson('/api/admin/app-manage/look', [])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/look', ['nav_style' => 5])->assertOk();
        $this->putJson('/api/admin/app-manage/look', ['cats_style' => 3])->assertOk();
        $p2 = $this->getJson('/api/settings/public');
        $this->assertSame(5, $p2->json('app.nav_style'));
        $this->assertSame(3, $p2->json('app.cats_style'));
        // شكل البحث والتصفية في صفحات الأقسام
        $this->assertSame(0, $pub->json('app.bar_style'));
        $this->putJson('/api/admin/app-manage/look', ['bar_style' => 4])->assertStatus(422);
        $this->assertSame(0, $pub->json('app.suggest_style'));
        $this->putJson('/api/admin/app-manage/look', ['suggest_style' => 4])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/look', ['suggest_style' => 3])->assertOk()->assertJsonPath('control.suggest_style', 3);
        $this->assertSame(3, $this->getJson('/api/settings/public')->json('app.suggest_style'));
        $this->putJson('/api/admin/app-manage/look', ['bar_style' => 2])->assertOk();
        $p3 = $this->getJson('/api/settings/public');
        $this->assertSame(2, $p3->json('app.bar_style'));
        $this->assertSame(5, $p3->json('app.nav_style'));
        // شكل صفحة المنتج
        $this->assertSame(0, $pub->json('app.product_style'));
        $this->putJson('/api/admin/app-manage/look', ['product_style' => 4])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/look', ['product_style' => 3])->assertOk()->assertJsonPath('control.product_style', 3);
        $p5 = $this->getJson('/api/settings/public');
        $this->assertSame(3, $p5->json('app.product_style'));
        $this->assertSame(2, $p5->json('app.bar_style'));
        $this->assertSame(5, $p5->json('app.nav_style'));
        // تقليب صور المنتج داخل البطاقة
        $this->assertTrue($pub->json('app.card_gallery'));
        $this->putJson('/api/admin/app-manage/look', ['card_gallery' => 'x'])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/look', ['card_gallery' => false])->assertOk()->assertJsonPath('control.card_gallery', false);
        $p4 = $this->getJson('/api/settings/public');
        $this->assertFalse($p4->json('app.card_gallery'));
        $this->assertSame(2, $p4->json('app.bar_style'));
        $this->assertSame(2, $p2->json('app.font_style'));
        $this->assertSame('0.11.0', $pub->json('app.min_version'));
        $this->assertTrue($pub->json('app.maintenance'));
        $this->assertSame('daily', $pub->json('app_popup.frequency'));
        $this->assertStringEndsWith('/uploads/a.webp', $pub->json('app_popup.image'));

        // مفضلة الجهاز
        $p = $this->product(10);
        $q = $this->product(5);
        $this->postJson('/api/app/devices', ['token' => str_repeat('t', 40), 'platform' => 'android', 'app_version' => '0.11.0'])->assertOk();
        $this->postJson('/api/app/favorites', ['token' => str_repeat('t', 40), 'ids' => [$p, $q]])->assertOk()->assertJsonPath('count', 2);
        $this->postJson('/api/app/favorites', ['token' => str_repeat('t', 40), 'ids' => [$p]])->assertOk();
        $this->assertSame([$p], DB::table('app_favorites')->pluck('product_id')->map(fn ($x) => (int) $x)->all());
        $this->assertEquals(10, (float) DB::table('app_favorites')->value('price_seen'));
        $this->postJson('/api/app/favorites', ['token' => str_repeat('z', 40), 'ids' => [$p]])->assertStatus(422);

        $st = $this->getJson('/api/admin/app-manage/stats')->assertOk();
        $this->assertSame(1, $st->json('devices.total'));
    }
}
