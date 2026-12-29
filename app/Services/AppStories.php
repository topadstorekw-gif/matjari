<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * «ستوري المنتجات» في رئيسية التطبيق (تحت البحث): دوائر لمنتجات يختارها المالك من لوحة التحكم ← التطبيق: تحكم وإحصاءات.
 * Settings app_stories {enabled, product_ids (بالترتيب), seconds}. /api/home ← stories {seconds, products[]} للتطبيق فقط:
 * لا يُرسل إذا موقف أو لا يوجد شيء يظهر. المخفي والنافد (بدون حجز مسبق) لا يُرسل، ويرجع لحاله إذا توفر.
 * صورة برابط أو قسم (من 1.0.15): items[] = الكل بالترتيب، يُرسل فقط إذا فيه صورة أو اسم قصير؛ والنسخ الأقدم تقرأ products[] فتعرض المنتجات وحدها.
 * short = الاسم القصير تحت دائرة المنتج (اختياري، يقرأه التطبيق من 1.0.17).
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

    /** الكل بالترتيب؛ الحفظ القديم (بدون items) = المنتجات فقط */
    public static function items(array $c): array
    {
        return is_array($c['items'] ?? null)
            ? array_slice($c['items'], 0, self::MAX)
            : array_map(fn ($id) => ['type' => 'product', 'id' => $id], self::ids($c));
    }

    /** سبب عدم ظهور الصورة: image حُذفت من المكتبة، link القسم مخفي أو محذوف */
    private static function imageOff(array $i): ?string
    {
        return ! HomeSlider::validImage($i['image'] ?? null) ? 'image' : (HomeSlider::href($i) === null ? 'link' : null);
    }

    private static function sellable(array $p): bool
    {
        return $p['stock'] > 0 || $p['preorder'];
    }

    /** جزء /api/home: ['stories' => …] أو [] */
    public static function payload(): array
    {
        $c = self::cfg();
        if (empty($c['enabled'])) {
            return [];
        }
        $products = array_values(array_filter(ProductWeek::products(self::ids($c)), self::sellable(...)));
        $byId = array_column($products, null, 'id');
        $items = [];
        $mixed = false;
        foreach (self::items($c) as $i) {
            if ($i['type'] === 'product') {
                if ($p = $byId[$i['id']] ?? null) {
                    $short = (string) ($i['short'] ?? '');
                    $mixed = $mixed || $short !== '';
                    $items[] = ['type' => 'product'] + $p + ($short !== '' ? ['short' => $short] : []);
                }
            } elseif (self::imageOff($i) === null) {
                $mixed = true;
                $items[] = ['type' => 'image', 'id' => $i['id'], 'name' => $i['title'], 'image' => $i['image'], 'thumb' => Catalog::thumb($i['image']), 'w' => $i['w'] ?? 0, 'h' => $i['h'] ?? 0, 'link' => HomeSlider::href($i)];
            }
        }

        return $items ? ['stories' => ['seconds' => self::seconds($c), 'products' => $products] + ($mixed ? ['items' => $items] : [])] : [];
    }

    /** للوحة: كل المختارة بالترتيب، وسبب عدم الظهور off (hidden مخفي، stock نافد، image/link للصور) */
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

        $byId = array_column($list, null, 'id');
        $items = [];
        foreach (self::items($c) as $i) {
            if ($i['type'] === 'image') {
                $items[] = ['name' => $i['title'], 'off' => self::imageOff($i)] + $i;
            } elseif (isset($byId[$i['id']])) {
                $items[] = ['type' => 'product', 'short' => (string) ($i['short'] ?? '')] + $byId[$i['id']];
            }
        }

        return ['enabled' => ! empty($c['enabled']), 'seconds' => self::seconds($c), 'products' => $list, 'items' => $items, 'live' => self::payload() !== []];
    }
}
