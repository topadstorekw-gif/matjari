<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * «ستوري المنتجات» في رئيسية التطبيق (تحت البحث): دوائر لمنتجات يختارها المالك من لوحة التحكم ← التطبيق: تحكم وإحصاءات.
 * Settings app_stories {enabled, product_ids (بالترتيب), seconds}. /api/home ← stories {seconds, products[]} للتطبيق فقط:
 * لا يُرسل إذا موقف أو لا يوجد منتج يظهر. المخفي والنافد (بدون حجز مسبق) لا يُرسل، ويرجع لحاله إذا توفر.
 */
class AppStories
{
    public const MAX = 20;

    /** كم ثانية يبقى المنتج مفتوحاً قبل الانتقال للتالي: أقل وأكثر */
    public const SECONDS = [3, 15];

    public static function cfg(): array
    {
        return app(Settings::class)->get('app_stories');
    }

    /** @return int[] */
    public static function ids(array $c): array
    {
        return array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($c['product_ids'] ?? []))))), 0, self::MAX);
    }

    public static function seconds(array $c): int
    {
        return max(self::SECONDS[0], min(self::SECONDS[1], (int) ($c['seconds'] ?? 6)));
    }

    private static function sellable(array $p): bool
    {
        return $p['stock'] > 0 || $p['preorder'];
    }

    /** جزء /api/home: ['stories' => …] أو [] */
    public static function payload(): array
    {
        $c = self::cfg();
        $list = empty($c['enabled']) ? [] : array_values(array_filter(ProductWeek::products(self::ids($c)), self::sellable(...)));

        return $list ? ['stories' => ['seconds' => self::seconds($c), 'products' => $list]] : [];
    }

    /** للوحة: كل المختارة بالترتيب، وسبب عدم الظهور off (hidden مخفي، stock نافد) */
    public static function admin(): array
    {
        $c = self::cfg();
        $ids = self::ids($c);
        $shown = collect(ProductWeek::products($ids))->keyBy('id');
        $rest = array_diff($ids, $shown->keys()->all());
        $names = $rest ? DB::table('products')->whereIn('id', $rest)->pluck('name_ar', 'id') : collect();
        $list = [];
        foreach ($ids as $id) {
            if ($p = $shown[$id] ?? null) {
                $list[] = $p + ['off' => self::sellable($p) ? null : 'stock'];
            } elseif (isset($names[$id])) {
                $list[] = ['id' => $id, 'name' => $names[$id], 'price' => null, 'old' => null, 'image' => null, 'off' => 'hidden'];
            }
        }

        return ['enabled' => ! empty($c['enabled']), 'seconds' => self::seconds($c), 'products' => $list, 'live' => self::payload() !== []];
    }
}
