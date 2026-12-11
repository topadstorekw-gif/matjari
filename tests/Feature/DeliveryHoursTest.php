<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\DeliveryHours;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** تنبيه خارج أوقات عمل التوصيل في السلة والدفع */
class DeliveryHoursTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    /** وقت بتوقيت الكويت */
    private function at(string $hm): CarbonImmutable
    {
        return CarbonImmutable::parse("2026-12-10 {$hm}", 'Asia/Kuwait');
    }

    public function test_window_across_midnight_and_same_day(): void
    {
        foreach (['23:00' => true, '23:59' => true, '01:30' => true, '13:59' => true, '14:00' => false, '18:00' => false, '22:59' => false] as $t => $in) {
            $this->assertSame($in, DeliveryHours::inWindow('23:00', '14:00', $this->at($t)), $t);
        }
        $this->assertTrue(DeliveryHours::inWindow('08:00', '12:00', $this->at('09:00')));
        $this->assertFalse(DeliveryHours::inWindow('08:00', '12:00', $this->at('12:00')));
        $this->assertSame(3600, DeliveryHours::secondsToFlip('23:00', '14:00', $this->at('13:00')));
        $this->assertSame(3600, DeliveryHours::secondsToFlip('23:00', '14:00', $this->at('22:00')));
        $this->assertSame('2:00 م', DeliveryHours::label('14:00'));
        $this->assertSame('12:30 ص', DeliveryHours::label('00:30'));
    }

    public function test_banner_on_cart_and_checkout_only_in_window(): void
    {
        Carbon::setTestNow($this->at('23:30'));
        CarbonImmutable::setTestNow($this->at('23:30'));
        $cart = $this->get('/cart')->getContent();
        $this->assertMatchesRegularExpression('~<div class="dh-notice" id="dhNotice"[^>]*data-active="1"[^>]*>~', $cart);
        $this->assertStringNotContainsString('data-countries="KW" hidden', $cart);
        $this->assertStringContainsString('خارج أوقات عمل التوصيل', $this->get('/checkout')->getContent());
        $this->assertStringNotContainsString('dhNotice', $this->get('/track')->getContent());
        // تطبيق الجوال يقرأ الحالة من settings/public
        $this->getJson('/api/settings/public')->assertOk()->assertJsonPath('delivery_notice.active', true)
            ->assertJsonPath('delivery_notice.countries', ['KW'])->assertJsonPath('delivery_notice.flip_in', 14 * 3600 + 30 * 60);
        app(\App\Services\Settings::class)->set('footer', ['whatsapp' => '']);
        app(\App\Services\Settings::class)->set('store', ['phone' => '+965 5123 4567']);
        $this->getJson('/api/settings/public')->assertJsonPath('whatsapp', '96551234567');
        app(\App\Services\Settings::class)->set('footer', ['whatsapp' => 'https://wa.me/966500000000']);
        $this->getJson('/api/settings/public')->assertJsonPath('whatsapp', '966500000000');

        Carbon::setTestNow($this->at('16:00'));
        CarbonImmutable::setTestNow($this->at('16:00'));
        $this->assertMatchesRegularExpression('~id="dhNotice"[^>]*data-active="0"[^>]*hidden>~', $this->get('/cart')->getContent());
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    public function test_admin_saves_settings_and_page_follows(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $base = $this->getJson('/api/admin/settings')->assertOk()->assertJsonPath('delivery_hours.from', '23:00')->json();
        $body = fn (array $dh) => [
            'store' => $base['store'], 'customer_accounts' => $base['customer_accounts'],
            'delivery_hours' => $dh + ['enabled' => true, 'from' => '20:00', 'to' => '08:00', 'message' => 'التوصيل يبدأ الساعة {to}', 'countries' => ['SA'], 'show_cart' => true, 'show_checkout' => false],
        ];
        $this->putJson('/api/admin/settings', $body(['to' => '20:00']))->assertStatus(422)->assertJsonPath('error.fields', fn ($f) => isset($f['delivery_hours.to']));
        $this->putJson('/api/admin/settings', $body(['countries' => ['XX']]))->assertStatus(422);
        $this->putJson('/api/admin/settings', $body(['message' => '']))->assertStatus(422);
        $this->putJson('/api/admin/settings', $body([]))->assertOk()->assertJsonPath('delivery_hours.countries', ['SA']);

        Carbon::setTestNow($this->at('21:00'));
        CarbonImmutable::setTestNow($this->at('21:00'));
        $cart = $this->get('/cart')->getContent();
        $this->assertStringContainsString('التوصيل يبدأ الساعة 8:00 ص', $cart);
        $this->assertStringContainsString('data-countries="SA" hidden', $cart);   // الكويت افتراضياً: يُظهره الجافاسكربت لعملاء السعودية
        $this->assertStringNotContainsString('dhNotice', $this->get('/checkout')->getContent());   // متوقف في صفحة الدفع

        $this->putJson('/api/admin/settings', $body(['enabled' => false, 'message' => '']))->assertOk();
        $this->assertStringNotContainsString('dhNotice', $this->get('/cart')->getContent());
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        $this->actingAs($this->admin('staff'), 'admin');
        $this->putJson('/api/admin/settings', $body([]))->assertForbidden();
    }
}
