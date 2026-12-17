<?php

namespace Tests\Feature;

use App\Http\Controllers\OrderController;
use App\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** التوصيل المتوقع بالساعات يُحسب داخل أوقات عمل التوصيل فقط (خارج فترة تنبيه delivery_hours: 14:00 ← 23:00 افتراضياً) */
class DeliveryEstimateHoursTest extends TestCase
{
    use RefreshDatabase;

    private function by(string $time, ?string $country = 'KW'): string
    {
        $e = OrderController::estimate('خلال 3-4 ساعات', CarbonImmutable::parse("2026-12-17 $time", 'Asia/Kuwait'), $country);

        return CarbonImmutable::parse($e['by'])->setTimezone('Asia/Kuwait')->format('Y-m-d H:i');
    }

    public function test_hours_estimate_inside_delivery_hours(): void
    {
        $this->assertSame('2026-12-17 18:00', $this->by('02:20'));   // قبل الفتح: من 2:00 م + 4 ساعات
        $this->assertSame('2026-12-17 19:00', $this->by('15:00'));   // داخل الأوقات
        $this->assertSame('2026-12-18 16:00', $this->by('21:00'));   // ساعتان قبل الإغلاق والباقي اليوم التالي
        $this->assertSame('2026-12-17 06:20', $this->by('02:20', 'SA')); // دولة خارج التنبيه
        $this->assertSame('2026-12-17 06:20', $this->by('02:20', null)); // الاستلام من المحل
        $s = app(Settings::class);
        $s->set('delivery_hours', ['enabled' => false] + $s->get('delivery_hours'));
        $this->assertSame('2026-12-17 06:20', $this->by('02:20'));
    }
}
