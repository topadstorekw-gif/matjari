<?php

namespace App\Services;

/**
 * أجرة التوصيل على المتجر (ما يأخذه المندوب أو شركة الشحن) — لا تظهر للعميل أبداً.
 * الإعدادات في Settings «shipping»: kw.courier_cost (أجرة المندوب في الكويت، الافتراضي 3)
 * و countries.XX.carrier_cost (أجرة شركة الشحن لكل دولة، فارغة = غير محسوبة).
 * تُحفظ القيمة على الطلب/الفاتورة وقت إنشائه (orders.delivery_cost و pos_sales.delivery_cost)،
 * فتغيير الإعدادات يؤثر على الطلبات الجديدة فقط. في الأرباح: صافي التوصيل = رسوم التوصيل − الأجرة.
 */
class DeliveryCost
{
    public const COURIER_DEFAULT = 3.0;

    /** أجرة المندوب في الكويت من الإعدادات (null = غير مضبوطة) */
    public static function courier(?array $ship = null): ?float
    {
        $kw = ($ship ?? app(Settings::class)->get('shipping'))['kw'] ?? [];
        $v = array_key_exists('courier_cost', $kw) ? $kw['courier_cost'] : self::COURIER_DEFAULT;

        return $v === null || $v === '' ? null : round((float) $v, 3);
    }

    /** الأجرة لطلب جديد حسب الدولة: الاستلام من المحل = 0، الكويت = المندوب، غيرها = شركة الشحن */
    public static function forOrder(string $country, bool $pickup = false): ?float
    {
        if ($pickup) {
            return 0.0;
        }
        $ship = app(Settings::class)->get('shipping');
        if (strtoupper($country) === 'KW') {
            return self::courier($ship);
        }
        $v = $ship['countries'][strtoupper($country)]['carrier_cost'] ?? null;

        return $v === null || $v === '' ? null : round((float) $v, 3);
    }

    /** القيم الافتراضية في نقطة البيع عند «عند الاستلام»: رسوم على العميل (سعر التوصيل العادي) + أجرة المندوب */
    public static function posDefaults(): array
    {
        $ship = app(Settings::class)->get('shipping');

        return ['fee' => round((float) ($ship['kw']['standard_price'] ?? 0), 3), 'cost' => self::courier($ship)];
    }

    /** للعرض في اللوحة: الرسوم والأجرة والصافي (null إذا لم تُسجَّل أجرة) */
    public static function present(float $fee, $cost): ?array
    {
        if ($cost === null) {
            return null;
        }
        $cost = round((float) $cost, 3);

        return ['fee' => round($fee, 3), 'cost' => $cost, 'net' => round($fee - $cost, 3)];
    }
}
