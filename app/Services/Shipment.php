<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * معلومات شحن الطلب: المندوب أو شركة شحن + رقم التتبع ورابط التتبع.
 * رابط التتبع يُبنى تلقائياً لشركات الشحن المعروفة من رقم التتبع، ويمكن للمدير كتابة رابط بنفسه (يتقدّم على التلقائي).
 */
class Shipment
{
    /** {n} = رقم التتبع */
    public const CARRIERS = [
        'courier' => ['ar' => 'مندوب المتجر', 'en' => 'Store courier', 'url' => null],
        'dhl' => ['ar' => 'DHL', 'en' => 'DHL', 'url' => 'https://www.dhl.com/global-en/home/tracking/tracking-express.html?submit=1&tracking-id={n}'],
        'aramex' => ['ar' => 'أرامكس', 'en' => 'Aramex', 'url' => 'https://www.aramex.com/track/results?mode=0&ShipmentNumber={n}'],
        'arabex' => ['ar' => 'ارابكس', 'en' => 'Arabex', 'url' => null],
        'fedex' => ['ar' => 'فيديكس', 'en' => 'FedEx', 'url' => 'https://www.fedex.com/fedextrack/?trknbr={n}'],
        'other' => ['ar' => 'شركة شحن أخرى', 'en' => 'Other carrier', 'url' => null],
    ];

    public static function validUrl(?string $url): bool
    {
        return is_string($url) && $url !== '' && preg_match('#^https?://[^\s<>"]+$#i', $url) && strlen($url) <= 500;
    }

    /** رابط التتبع: رابط المدير أولاً، وإلا رابط الشركة من رقم التتبع */
    public static function url(?string $carrier, ?string $number, ?string $manual): ?string
    {
        if (self::validUrl($manual)) {
            return $manual;
        }
        $tpl = self::CARRIERS[$carrier]['url'] ?? null;

        return $tpl && $number !== null && $number !== '' ? str_replace('{n}', rawurlencode($number), $tpl) : null;
    }

    /** للعميل والفواتير والتطبيق: null إن لم تُسجّل معلومات شحن */
    public static function present(object $o): ?array
    {
        $code = $o->shipping_carrier ?? null;
        if (! $code || ! isset(self::CARRIERS[$code])) {
            return null;
        }
        $c = self::CARRIERS[$code];
        $name = $code === 'other' && ! empty($o->shipping_carrier_name) ? $o->shipping_carrier_name : $c['ar'];
        $number = $o->tracking_number ?: null;

        return [
            'carrier' => $code,
            'carrier_name' => $name,
            'carrier_name_en' => $code === 'other' && ! empty($o->shipping_carrier_name) ? $o->shipping_carrier_name : $c['en'],
            'is_courier' => $code === 'courier',
            'tracking_number' => $number,
            'tracking_url' => self::url($code, $number, $o->tracking_url ?? null),
            'tracking_url_manual' => $o->tracking_url ?: null,
            'shipped_at' => ! empty($o->shipped_at) ? CarbonImmutable::parse($o->shipped_at)->toIso8601String() : null,
        ];
    }

    /** سطر نصي للرسائل (واتساب/البريد) */
    public static function text(?array $s): string
    {
        if (! $s) {
            return '';
        }
        $line = $s['is_courier'] ? 'الشحن: مع مندوب المتجر' : 'شركة الشحن: '.$s['carrier_name'];
        if ($s['tracking_number']) {
            $line .= "\nرقم التتبع: ".$s['tracking_number'];
        }
        if ($s['tracking_url']) {
            $line .= "\nتتبع الشحنة: ".$s['tracking_url'];
        }

        return $line;
    }

    /** قائمة الشركات للوحة التحكم */
    public static function options(): array
    {
        return array_map(fn ($c, $k) => ['code' => $k, 'name' => $c['ar'], 'auto_url' => (bool) $c['url'], 'url' => $c['url']], self::CARRIERS, array_keys(self::CARRIERS));
    }
}
