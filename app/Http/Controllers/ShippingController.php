<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * حساب الشحن في صفحة الدفع
 * الكويت: سعر ثابت (سريع / عادي). باقي الدول: بالوزن = سعر أول كيلو + سعر كل كيلو إضافي
 * الوزن يُقرّب لأعلى كيلو كامل، ويُحسب من وزن المنتجات في لوحة التحكم
 */
class ShippingController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** POST /api/shipping/quote  {country, items: [{id: "db-12", qty: 2}, ...], subtotal} */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['required', 'string', 'max:40'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'subtotal' => ['nullable', 'numeric', 'min:0'],
        ]);
        return response()->json($this->calculate(strtoupper($data['country']), $data['items'], (float) ($data['subtotal'] ?? 0)));
    }

    /**
     * طرق التوصيل + الاستلام من المحل (إن كان مفعّلاً لهذه الدولة) + الحد الأدنى للطلب
     * @param  array<int, array{id: string, qty: int}>  $items
     */
    public function calculate(string $code, array $items, float $subtotal): array
    {
        $r = $this->delivery($code, $items, $subtotal);
        $pickup = $this->settings->pickup();
        if ($pickup && in_array($code, $pickup['countries'], true)) {
            $r['options'][] = ['id' => 'pickup', 'label' => $pickup['title'], 'eta' => $pickup['hours'], 'price' => 0.0,
                'detail' => $pickup['address'], 'pickup' => true, 'map_url' => $pickup['map_url'], 'note' => $pickup['note']];
            // الاستلام متاح حتى لو كان التوصيل لهذه الدولة متوقفاً
            if (empty($r['available'])) {
                $r = ['country' => $code, 'available' => true, 'options' => $r['options'], 'free_over' => null];
            }
        }
        $r['min_order'] = $this->settings->minOrder($code);

        return $r;
    }

    /** طرق التوصيل وسعرها لدولة وسلة معيّنة (تُستخدم في عرض السعر وعند حفظ الطلب) */
    private function delivery(string $code, array $items, float $subtotal): array
    {
        $ship = $this->settings->get('shipping');

        // وزن السلة: المنتجات من قاعدة البيانات بوزنها، وغيرها بالوزن الافتراضي
        $ids = collect($items)->map(fn ($i) => \App\Services\ProductOptions::parse($i['id'])[0] ?? null)->filter()->unique();
        $grams = $ids->isEmpty() ? collect() : DB::table('product_variants')->whereIn('product_id', $ids)
            ->orderBy('id')->get(['id', 'product_id', 'weight_grams'])->groupBy('product_id');
        $default = (float) ($ship['default_weight_kg'] ?? 0.5);
        $weight = 0.0;
        foreach ($items as $i) {
            [$pid, $vid] = \App\Services\ProductOptions::parse($i['id']) ?? [null, null];
            $all = $pid ? ($grams[$pid] ?? collect()) : collect();
            $g = ($all->firstWhere('id', $vid) ?? $all->first())->weight_grams ?? null;   // وزن الخيار المختار
            $weight += ($g !== null ? $g / 1000 : $default) * $i['qty'];
        }
        $weight = round($weight, 3);
        $free = fn ($over) => $over !== null && $over !== '' && $subtotal >= (float) $over;

        if ($code === 'KW') {
            $kw = $ship['kw'];
            if (empty($kw['enabled'])) {
                return $this->unavailable($code);
            }
            $opts = [];
            foreach (['express' => 'توصيل سريع', 'standard' => 'توصيل عادي'] as $key => $label) {
                if (! empty($kw["{$key}_enabled"])) {
                    $opts[] = ['id' => $key, 'label' => $label, 'eta' => $kw["{$key}_eta"] ?: '', 'price' => $free($kw['free_over'] ?? null) ? 0.0 : (float) $kw["{$key}_price"]];
                }
            }

            return ['country' => $code, 'available' => true, 'weight_kg' => $weight, 'options' => $opts, 'free_over' => $kw['free_over'] ?? null];
        }

        $c = $ship['countries'][$code] ?? null;
        if (! $c || empty($c['enabled'])) {
            return $this->unavailable($code);
        }
        $kg = max(1, (int) ceil($weight - 0.0001));   // أقل شيء كيلو واحد
        $price = (float) $c['first_kg'] + max(0, $kg - 1) * (float) $c['per_kg'];

        return [
            'country' => $code, 'available' => true, 'weight_kg' => $weight, 'charged_kg' => $kg,
            'free_over' => $c['free_over'] ?? null,
            'options' => [[
                'id' => 'intl', 'label' => 'شحن إلى '.(Settings::COUNTRY_NAMES[$code] ?? $code),
                'eta' => $c['eta'] ?: '', 'price' => $free($c['free_over'] ?? null) ? 0.0 : round($price, 3),
                'detail' => $kg === 1 ? 'وزن الطلب حتى 1 كجم' : "وزن الطلب {$kg} كجم",
            ]],
        ];
    }

    private function unavailable(string $code): array
    {
        return ['country' => $code, 'available' => false, 'options' => [],
            'message' => 'الشحن إلى '.(Settings::COUNTRY_NAMES[$code] ?? 'هذه الدولة').' غير متاح حالياً.'];
    }
}
