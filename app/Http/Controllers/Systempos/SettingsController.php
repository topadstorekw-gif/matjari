<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\PosConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** إعدادات نقطة البيع: العمولات، التوصيل، الإيصال، التقريب، التقرير اليومي، الأمان، قفل الشهر… */
class SettingsController extends Base
{
    /** GET systempos/settings */
    public function show(): JsonResponse
    {
        $c = PosConfig::get();
        unset($c['daily_sent']);

        return response()->json(['settings' => $c, 'whatsapp' => app(\App\Services\WhatsApp::class)->configured()]);
    }

    /** PUT systempos/settings {أي جزء من الإعدادات} */
    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'fees.knet_pct' => ['nullable', 'numeric', 'min:0', 'max:20'], 'fees.card_pct' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'fees.knet_fixed' => ['nullable', 'numeric', 'min:0', 'max:10'], 'fees.card_fixed' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'delivery_cost' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'margin.low' => ['nullable', 'numeric', 'min:0', 'max:100'], 'margin.mid' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'online_profit' => ['nullable', 'in:all,completed'],
            'daily_report.enabled' => ['nullable', 'boolean'], 'daily_report.time' => ['nullable', 'date_format:H:i'],
            'daily_report.numbers' => ['nullable', 'array', 'max:5'], 'daily_report.numbers.*' => ['string', 'max:20'],
            'rounding.step' => ['nullable', 'in:none,0.005,0.010,0.050,0.100,0.250,0.500,1'], 'rounding.mode' => ['nullable', 'in:nearest,down'],
            'below_cost' => ['nullable', 'in:block,warn,allow'],
            'receipt.paper' => ['nullable', 'in:80,58,a4'], 'receipt.lang' => ['nullable', 'in:ar,en,both'], 'receipt.copies' => ['nullable', 'integer', 'min:1', 'max:3'],
            'receipt.*' => ['nullable'],
            'pin.required' => ['nullable', 'boolean'], 'pin.idle_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'alerts.discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'], 'alerts.drawer_diff' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'sell.quick' => ['nullable', 'array', 'max:24'], 'sell.quick.*' => ['integer'],
            'few_left.max' => ['nullable', 'integer', 'min:1', 'max:20'],
            'locked_until' => ['nullable', 'date'],
            'returns.days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'wa.*' => ['nullable', 'string', 'max:1000'],
        ]);
        $allowed = array_keys(PosConfig::DEFAULTS);
        $in = array_intersect_key($request->all(), array_flip($allowed));
        unset($in['daily_sent']);
        // قفل الشهر للمالك فقط
        if (array_key_exists('locked_until', $in) && $request->user('admin')->role !== 'owner') {
            throw ValidationException::withMessages(['locked_until' => 'قفل الشهر للمالك فقط.']);
        }
        if (! empty($in['locked_until'])) {
            $in['locked_until'] = \Carbon\Carbon::parse($in['locked_until'])->endOfMonth()->toDateString();
        }
        if (isset($in['daily_report']['numbers'])) {
            $in['daily_report']['numbers'] = array_values(array_filter(array_map(fn ($n) => preg_replace('/[^\d+]/', '', (string) $n), $in['daily_report']['numbers'])));
        }
        $c = PosConfig::set($in);
        $this->audit($request, 'settings', 'settings', null, array_keys($in));
        unset($c['daily_sent']);

        return response()->json(['message' => 'تم حفظ الإعدادات.', 'settings' => $c]);
    }
}
