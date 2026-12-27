<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\DeliveryFeedback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** تنبيه التقييم السيئ للتوصيل + «منتج الأسبوع» + أعطال التطبيق */
class AppWeekErrorsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): Admin
    {
        return Admin::create(['name' => 'Owner', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
    }

    private function product(string $slug, float $price, ?float $old = null, bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'منتج '.$slug, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => $price, 'compare_at_price' => $old, 'stock_qty' => 4, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_bad_delivery_rating_alerts_owner_on_whatsapp(): void
    {
        $a = $this->owner();
        $cfg = $this->actingAs($a, 'admin')->getJson('/api/admin/notifications')->json('notifications');
        $this->putJson('/api/admin/notifications', array_merge($cfg, [
            'whatsapp_enabled' => true, 'provider' => 'evolution', 'evo_url' => 'http://127.0.0.1:8080', 'evo_key' => 'k-1', 'evo_instance' => 'topad',
            'merchant_whatsapp' => true, 'merchant_push' => false, 'merchant_numbers' => ['96550000001'],
            'current_password' => 'x12345678',
        ]))->assertOk();

        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            $sent[] = $req->data();

            return Http::response(['key' => ['id' => 'x']], 201);
        });
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'Kuwait', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^[4569]\\d{7}$', 'currency_code' => 'KWD']);
        $id = DB::table('orders')->insertGetId([
            'order_number' => '700001', 'status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cod', 'currency_code' => 'KWD',
            'subtotal' => 5, 'total' => 5, 'customer_name' => 'سالم', 'customer_email' => 'f@x.com', 'customer_phone' => '+96550000002', 'shipping_country' => 'KW',
            'shipping_address' => '{}', 'delivery_rating' => 1, 'delivery_note' => 'تأخر المندوب', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(1, DeliveryFeedback::alert($id));
        $sent = array_values(array_filter($sent, fn ($d) => isset($d['text'])));   // الأول فحص الرقم على واتساب
        $this->assertCount(1, $sent);
        $this->assertSame('96550000001', $sent[0]['number']);
        $this->assertStringContainsString('تقييم توصيل سيئ', $sent[0]['text']);
        $this->assertStringContainsString('تأخر المندوب', $sent[0]['text']);
        $this->assertStringContainsString('/dashboard#orders/'.$id, $sent[0]['text']);
        $log = DB::table('audit_log')->where('entity_id', $id)->where('action', 'order.whatsapp')->first();
        $this->assertSame('delivery_bad', json_decode($log->details, true)['kind']);
    }

    public function test_product_of_the_week_from_dashboard_to_app_home(): void
    {
        $a = $this->owner();
        $p = $this->product('pad', 12.5, 15);
        $hidden = $this->product('hid', 3, null, false);
        $this->getJson('/api/home')->assertOk()->assertJsonPath('product_week', null);

        $this->actingAs($a, 'admin');
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_id' => $hidden])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_id' => $p, 'ends_at' => now('Asia/Kuwait')->subHour()->format('Y-m-d\TH:i')])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_id' => $p, 'title' => 'عرض الأسبوع', 'note' => 'الكمية محدودة'])->assertOk()
            ->assertJsonPath('week.live', true);

        $w = $this->getJson('/api/home')->assertOk()->json('product_week');
        $this->assertSame('عرض الأسبوع', $w['title']);
        $this->assertSame('الكمية محدودة', $w['note']);
        $this->assertSame($p, $w['product']['id']);
        $this->assertEquals(12.5, $w['product']['price']);
        $this->assertEquals(15, $w['product']['old']);
        $this->assertTrue(now()->addDays(6)->lt($w['ends_at']));
        $this->getJson('/api/admin/app-manage')->assertOk()->assertJsonPath('week.product.id', $p);

        DB::table('products')->where('id', $p)->update(['is_visible' => false]);   // المخفي لا يظهر
        $this->getJson('/api/home')->assertJsonPath('product_week', null);
        DB::table('products')->where('id', $p)->update(['is_visible' => true]);
        $this->putJson('/api/admin/app-manage/week', ['enabled' => false, 'product_id' => $p])->assertOk();
        $this->getJson('/api/home')->assertJsonPath('product_week', null);
    }

    public function test_product_of_the_week_with_several_products_in_order(): void
    {
        $a = $this->owner();
        $p1 = $this->product('w1', 10, 14);
        $p2 = $this->product('w2', 20, null);
        $p3 = $this->product('w3', 30, null);
        $hidden = $this->product('wh', 3, null, false);
        $this->actingAs($a, 'admin');

        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => []])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p1, $hidden]])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => range(1, 11)])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p3, $p1, $p2]])->assertOk()
            ->assertJsonPath('week.product_ids', [$p3, $p1, $p2])->assertJsonPath('week.live', true);

        $w = $this->getJson('/api/home')->assertOk()->json('product_week');
        $this->assertSame([$p3, $p1, $p2], array_column($w['products'], 'id'));   // نفس الترتيب
        $this->assertSame($p3, $w['product']['id']);                               // النسخ القديمة: أول منتج
        $this->assertEquals(14, $w['products'][1]['old']);

        DB::table('products')->where('id', $p3)->update(['is_visible' => false]);   // المخفي يختفي من البطاقة فقط
        $w = $this->getJson('/api/home')->json('product_week');
        $this->assertSame([$p1, $p2], array_column($w['products'], 'id'));
        $this->assertSame($p1, $w['product']['id']);
        $this->assertTrue($this->getJson('/api/admin/app-manage')->json('week.products.0.hidden'));

        // الإعداد القديم (product_id فقط) يبقى يعمل
        app(\App\Services\Settings::class)->set('app_week', ['enabled' => true, 'product_id' => $p2, 'product_ids' => [], 'title' => '', 'note' => '', 'ends_at' => now()->addDay()->toIso8601String()]);
        $this->assertSame([$p2], array_column($this->getJson('/api/home')->json('product_week.products'), 'id'));
    }

    public function test_product_of_the_week_timer_can_be_turned_off(): void
    {
        $a = $this->owner();
        $p = $this->product('t1', 10);
        $this->actingAs($a, 'admin');
        $past = now('Asia/Kuwait')->subHour()->format('Y-m-d\\TH:i');

        // العدّاد شغّال: وقت مضى مرفوض، والبطاقة فيها وقت النهاية
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p], 'ends_at' => $past])->assertStatus(422);
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p]])->assertOk()->assertJsonPath('week.timer', true);
        $this->assertNotNull($this->getJson('/api/home')->json('product_week.ends_at'));
        $this->assertStringContainsString('data-ends=', $this->get('/')->getContent());

        // العدّاد موقّف: بدون نهاية ولا عدّاد، حتى لو الوقت المحفوظ مضى
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p], 'ends_at' => $past, 'timer' => false])->assertOk()
            ->assertJsonPath('week.timer', false)->assertJsonPath('week.live', true);
        $this->assertNull($this->getJson('/api/home')->json('product_week.ends_at'));
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('id="productWeek"', $html);
        $this->assertStringNotContainsString('data-ends=', $html);

        // حفظ بدون الحقل (نسخة قديمة من اللوحة) يبقيه موقّفاً
        $this->putJson('/api/admin/app-manage/week', ['enabled' => true, 'product_ids' => [$p]])->assertOk()->assertJsonPath('week.timer', false);
    }

    public function test_app_errors_are_grouped_and_listed_for_the_owner(): void
    {
        $e = ['platform' => 'android', 'version' => '0.11.52', 'model' => 'SM-S918B', 'os' => '14',
            'message' => 'Null check operator used on a null value', 'stack' => "#0 Foo.bar (package:topad/a.dart:10)\n#1 main", 'fatal' => false];
        $this->postJson('/api/app/errors', $e)->assertOk();
        $this->postJson('/api/app/errors', $e)->assertOk();
        $this->postJson('/api/app/errors', ['message' => 'Bad state'] + $e)->assertOk();
        $this->postJson('/api/app/errors', ['platform' => 'web'] + $e)->assertStatus(422);
        $this->postJson('/api/app/errors', ['message' => ''] + $e)->assertStatus(422);

        $this->getJson('/api/admin/app-manage/errors')->assertUnauthorized();
        $a = $this->owner();
        $r = $this->actingAs($a, 'admin')->getJson('/api/admin/app-manage/errors')->assertOk();
        $this->assertSame(2, $r->json('total'));
        $this->assertSame(3, $r->json('last_7'));
        $top = collect($r->json('errors'))->firstWhere('message', $e['message']);
        $this->assertSame(2, $top['count']);

        $this->deleteJson('/api/admin/app-manage/errors/'.$top['id'])->assertOk()->assertJsonPath('total', 1);
        $this->deleteJson('/api/admin/app-manage/errors')->assertOk()->assertJsonPath('total', 0);
    }
}
