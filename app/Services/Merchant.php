<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Google Merchant Center (تسوق جوجل المجاني):
 * - feed(): ملف المنتجات /feeds/google.xml (RSS 2.0 بصيغة Google) يُسجَّل في Merchant Center مرة واحدة.
 * - shippingDetails() / returnPolicy(): بيانات الشحن والاسترجاع في Schema المنتج (تظهر «توصيل مجاني» و«استرجاع خلال 7 أيام» في جوجل).
 * الشحن يُحسب من إعدادات الشحن الحالية (نفس أسعار صفحة الدفع)، والاسترجاع من إعدادات «merchant».
 */
class Merchant
{
    public const CACHE = 'merchant.feed';

    public static function settings(): array
    {
        return app(Settings::class)->get('merchant');
    }

    /** «خلال 3-5 أيام عمل» ← [3,5]، «خلال 24 ساعة» ← [0,1]، وإن لم يُفهم النص فالقيمة الافتراضية */
    public static function etaDays(?string $eta, array $fallback): array
    {
        $eta = strtr((string) $eta, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        if (! preg_match_all('/\d+/', $eta, $m)) {
            return $fallback;
        }
        $n = array_map('intval', $m[0]);
        $min = min($n);
        $max = max($n);
        if (preg_match('/ساع|hour/iu', $eta)) {   // بالساعات: نفس اليوم أو اليوم التالي
            return [$max <= 12 ? 0 : (int) floor($min / 24), max(1, (int) ceil($max / 24))];
        }
        if (preg_match('/أسبوع|اسبوع|week/iu', $eta)) {
            [$min, $max] = [$min * 7, $max * 7];
        }

        return [min($min, 60), min(max($max, $min), 60)];
    }

    /**
     * خيارات الشحن لمنتج واحد بسعره ووزنه: [['country','service','price','transit'=>[min,max]], ...]
     * الكويت: أرخص طريقة توصيل مفعّلة (أو مجاناً فوق حد التوصيل المجاني). باقي الدول: بالوزن.
     */
    public static function shippingOptions(float $price, ?int $grams, bool $kuwaitOnly = false): array
    {
        $ship = app(Settings::class)->get('shipping');
        $free = fn ($over) => $over !== null && $over !== '' && $price >= (float) $over;
        $out = [];
        $kw = $ship['kw'] ?? [];
        if (! empty($kw['enabled'])) {
            $best = null;
            foreach (['standard' => 'توصيل عادي', 'express' => 'توصيل سريع'] as $k => $label) {
                if (! empty($kw["{$k}_enabled"]) && ($best === null || (float) $kw["{$k}_price"] < $best['price'])) {
                    $best = ['country' => 'KW', 'service' => $label, 'price' => (float) $kw["{$k}_price"], 'transit' => self::etaDays($kw["{$k}_eta"] ?? '', [0, 1])];
                }
            }
            if ($best) {
                $best['price'] = $free($kw['free_over'] ?? null) ? 0.0 : $best['price'];
                $out[] = $best;
            }
        }
        if ($kuwaitOnly) {
            return $out;
        }
        $kg = max(1, (int) ceil((($grams !== null ? $grams / 1000 : (float) ($ship['default_weight_kg'] ?? 0.5))) - 0.0001));
        foreach ($ship['countries'] ?? [] as $code => $c) {
            if (empty($c['enabled']) || ! isset(Settings::COUNTRY_NAMES[$code])) {
                continue;
            }
            $p = (float) $c['first_kg'] + max(0, $kg - 1) * (float) $c['per_kg'];
            $out[] = ['country' => $code, 'service' => 'شحن دولي', 'price' => $free($c['free_over'] ?? null) ? 0.0 : round($p, 3), 'transit' => self::etaDays($c['eta'] ?? '', [3, 7])];
        }

        return $out;
    }

    private static function handling(): array
    {
        $s = self::settings();
        $min = max(0, (int) $s['handling_min']);

        return [$min, max($min, (int) $s['handling_max'])];
    }

    /** OfferShippingDetails لكل دولة شحن */
    public static function shippingDetails(float $price, ?int $grams): array
    {
        [$hMin, $hMax] = self::handling();
        $q = fn ($a, $b) => ['@type' => 'QuantitativeValue', 'minValue' => $a, 'maxValue' => $b, 'unitCode' => 'DAY'];

        return array_map(fn ($o) => [
            '@type' => 'OfferShippingDetails',
            'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => number_format($o['price'], 3, '.', ''), 'currency' => 'KWD'],
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => $o['country']],
            'deliveryTime' => ['@type' => 'ShippingDeliveryTime', 'handlingTime' => $q($hMin, $hMax), 'transitTime' => $q($o['transit'][0], $o['transit'][1])],
        ], self::shippingOptions($price, $grams));
    }

    /** الدول المفعّل الشحن لها */
    public static function countries(): array
    {
        $ship = app(Settings::class)->get('shipping');

        return array_values(array_filter(array_keys(Settings::COUNTRY_NAMES), fn ($c) => $c === 'KW' ? ! empty($ship['kw']['enabled']) : ! empty($ship['countries'][$c]['enabled']))) ?: ['KW'];
    }

    /** MerchantReturnPolicy */
    public static function returnPolicy(): array
    {
        $s = self::settings();
        $countries = self::countries();
        $p = ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => count($countries) === 1 ? $countries[0] : $countries];
        if (empty($s['returns_enabled'])) {
            return $p + ['returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted'];
        }
        $p += [
            'returnPolicyCountry' => 'KW',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => max(1, (int) $s['return_days']),
            'returnMethod' => $s['return_method'] === 'store' ? 'https://schema.org/ReturnInStore' : 'https://schema.org/ReturnByMail',
            'returnFees' => $s['return_fees'] === 'free' ? 'https://schema.org/FreeReturn' : 'https://schema.org/ReturnFeesCustomerResponsibility',
        ];
        if (DB::table('pages')->where('slug', 'returns')->where('is_active', true)->exists()) {
            $p['merchantReturnLink'] = url('/page/returns');
        }

        return $p;
    }

    /** نص نظيف لـ XML (بدون وسوم HTML أو رموز تحكم غير مسموحة) */
    private static function text(?string $s, int $max): string
    {
        $s = html_entity_decode(strip_tags(preg_replace('#<(br|/p|/li|/h\d)[^>]*>#i', ' $0', (string) $s)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s)));

        return Str::limit($s, $max - 1, '…');
    }

    private static function x(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function abs(string $u): string
    {
        return preg_match('#^https?://#', $u) ? $u : url('/'.ltrim($u, '/'));
    }

    /**
     * المنتجات الظاهرة مع سبب الاستبعاد إن وُجد. يُستخدم للملف ولإحصائيات لوحة التحكم.
     * @return array{items: array, skipped: array<string,int>}
     */
    public static function collect(): array
    {
        $products = DB::table('products')->where('is_visible', true)->orderBy('id')
            ->get(['id', 'slug', 'name_ar', 'description_ar', 'short_description', 'brand_id', 'category_id']);
        $withOpts = ProductOptions::among($products->pluck('id'));
        $variants = DB::table('product_variants')->whereIn('product_id', $products->pluck('id'))->orderBy('id')->get()->groupBy('product_id');
        $images = DB::table('product_images')->whereIn('product_id', $products->pluck('id'))->orderBy('sort_order')->orderBy('id')->get(ProductOptions::enabled() ? ['product_id', 'url', 'option_value'] : ['product_id', 'url'])->groupBy('product_id');
        $brands = DB::table('brands')->pluck('name', 'id');
        $cats = DB::table('categories')->get(['id', 'parent_id', 'name_ar'])->keyBy('id');
        $trail = function ($id) use ($cats) {
            $names = [];
            for ($i = 0, $c = $cats[$id] ?? null; $c && $i < 6; $i++, $c = $c->parent_id ? ($cats[$c->parent_id] ?? null) : null) {
                array_unshift($names, $c->name_ar);
            }

            return implode(' > ', $names);
        };
        $items = [];
        $skipped = ['no_image' => 0, 'no_price' => 0];
        foreach ($products as $p) {
            $v = ProductOptions::display($variants[$p->id] ?? collect(), isset($withOpts[$p->id]));   // نفس المتغير المعروض في صفحة المنتج
            $imgs = array_column(ProductOptions::gallery(($images[$p->id] ?? collect())->map(fn ($r) => ['url' => $r->url, 'v' => $r->option_value ?? null])->all(), $v->option_key ?? null), 'url');   // صور الخيار المعروض أولاً
            if (! $v || (float) $v->price <= 0) {
                $skipped['no_price']++;

                continue;
            }
            if (! $imgs) {
                $skipped['no_image']++;

                continue;
            }
            $items[] = [
                'p' => $p, 'v' => $v, 'images' => $imgs,
                'brand' => $p->brand_id ? ($brands[$p->brand_id] ?? null) : null,
                'type' => $p->category_id ? $trail($p->category_id) : '',
            ];
        }

        return ['items' => $items, 'skipped' => $skipped, 'total' => $products->count()];
    }

    /** ملف المنتجات بصيغة Google (يُخزَّن 30 دقيقة) */
    public static function feed(): string
    {
        return Cache::remember(self::CACHE, 1800, function () {
            $store = (string) (app(Settings::class)->get('store')['name_ar'] ?? '') ?: 'متجري';
            [$hMin, $hMax] = self::handling();
            $money = fn ($n) => number_format((float) $n, 3, '.', '').' KWD';
            $out = [];
            foreach (self::collect()['items'] as $it) {
                $p = $it['p'];
                $v = $it['v'];
                $price = (float) $v->price;
                $old = $v->compare_at_price !== null ? (float) $v->compare_at_price : 0;
                $desc = self::text($p->description_ar, 5000) ?: self::text($p->short_description, 5000) ?: self::text($p->name_ar, 5000);
                $tags = [
                    'g:id' => (string) $p->id,
                    'g:title' => self::text($p->name_ar, 150),
                    'g:description' => $desc,
                    'g:link' => url('/p/'.rawurlencode($p->slug)),
                    'g:image_link' => self::abs($it['images'][0]),
                    'g:availability' => (int) $v->stock_qty > 0 ? 'in_stock' : 'out_of_stock',
                    'g:price' => $money($old > $price ? $old : $price),
                    'g:sale_price' => $old > $price ? $money($price) : null,
                    'g:condition' => 'new',
                    'g:brand' => $it['brand'] ? self::text($it['brand'], 70) : null,
                    'g:identifier_exists' => 'no',
                    'g:product_type' => $it['type'] !== '' ? self::text($it['type'], 750) : null,
                    'g:shipping_weight' => $v->weight_grams ? ((int) $v->weight_grams).' g' : null,
                ];
                $xml = '<item>';
                foreach ($tags as $k => $val) {
                    if ($val !== null && $val !== '') {
                        $xml .= "<{$k}>".self::x($val)."</{$k}>";
                    }
                }
                foreach (array_slice($it['images'], 1, 10) as $img) {
                    $xml .= '<g:additional_image_link>'.self::x(self::abs($img)).'</g:additional_image_link>';
                }
                // الشحن للكويت (حساب Merchant Center للكويت بعملة الدينار)
                foreach (self::shippingOptions($price, $v->weight_grams !== null ? (int) $v->weight_grams : null, true) as $o) {
                    $xml .= '<g:shipping><g:country>KW</g:country><g:service>'.self::x($o['service']).'</g:service><g:price>'.$money($o['price']).'</g:price>'
                        ."<g:min_handling_time>{$hMin}</g:min_handling_time><g:max_handling_time>{$hMax}</g:max_handling_time>"
                        ."<g:min_transit_time>{$o['transit'][0]}</g:min_transit_time><g:max_transit_time>{$o['transit'][1]}</g:max_transit_time></g:shipping>";
                }
                $out[] = $xml.'</item>';
            }

            return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>'
                .'<title>'.self::x($store).'</title><link>'.self::x(url('/')).'</link><description>'.self::x($store.' — المنتجات').'</description>'
                .implode("\n", $out).'</channel></rss>';
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }
}
