<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * «ستوري المنتجات» في رئيسية التطبيق (تحت البحث): دوائر لمنتجات يختارها المالك من لوحة التحكم ← التطبيق: تحكم وإحصاءات.
 * Settings app_stories {enabled, product_ids (بالترتيب), seconds}. /api/home ← stories {seconds, products[]} للتطبيق فقط:
 * لا يُرسل إذا موقف أو لا يوجد شيء يظهر. المخفي والنافد (بدون حجز مسبق) لا يُرسل، ويرجع لحاله إذا توفر.
 * صورة برابط أو قسم (من 1.0.15): items[] = الكل بالترتيب، يُرسل فقط إذا فيه صورة أو اسم قصير؛ والنسخ الأقدم تقرأ products[] فتعرض المنتجات وحدها.
 * short = الاسم القصير تحت دائرة المنتج (اختياري، يقرأه التطبيق من 1.0.17).
 * قسم بمنتجاته: {type category, category_id, count, sort, title?} = دائرة واحدة باسمه، وفتحها يمرّر بين منتجاته. التطبيق من 1.0.37 يقرأها من circles،
 * والأقدم ما يعرف دائرة بأكثر من منتج فتصله منتجات القسم دوائر عادية في products/items (حتى LEGACY).
 * واجهة المتجر: نفس القائمة بمفتاح مستقل web ← html() أول <main class="home"> + css/stories.css + js/stories.js (لا يُحمّل شيء إذا موقف).
 */
class AppStories
{
    public const MAX = 20;

    /** أكثر مجموع (منتجات وصور ومنتجات الأقسام) حتى تبقى الرئيسية خفيفة */
    public const TOTAL = 100;

    /** النسخ الأقدم من 1.0.37: كل منتج دائرة وخط وقت، وأكثر من هذا ما تدخل الخطوط في جوال صغير */
    private const LEGACY = 40;

    /** ترتيب منتجات القسم؛ random يتبدّل كل ساعة ويبقى ثابتاً بينها حتى لا تقفز الدوائر مع كل تحديث للصفحة */
    public const SORTS = ['new', 'old', 'best', 'random'];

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

    /** الدوائر الظاهرة للعميل الآن؛ المفتاح = رقم السطر في اللوحة. كل قسم دائرة واحدة فيها منتجاته */
    private static function circles(array $c): array
    {
        $rows = self::items($c);
        $ids = array_map(fn ($i) => $i['type'] === 'product' ? [$i['id']] : [], $rows);
        if (in_array('category', array_column($rows, 'type'), true)) {
            $cats = DB::table('categories')->where('is_active', true)->get(['id', 'parent_id', 'name_ar', 'name_en'])->keyBy('id');
            $parents = $cats->map(fn ($x) => $x->parent_id)->all();
            foreach ($rows as $n => $i) {
                $ids[$n] = $i['type'] === 'category' ? self::categoryIds($parents, $i) : $ids[$n];
            }
        }
        $byId = array_column(array_filter(ProductWeek::products(array_values(array_unique(array_merge(...$ids)))), self::sellable(...)), null, 'id');
        $out = [];
        foreach ($rows as $n => $i) {
            $products = array_values(array_filter(array_map(fn ($id) => $byId[$id] ?? null, $ids[$n])));
            if ($i['type'] === 'image') {
                if (self::imageOff($i) === null) {
                    $out[$n] = ['type' => 'image', 'id' => $i['id'], 'name' => $i['title'], 'image' => $i['image'], 'thumb' => Catalog::thumb($i['image']), 'w' => $i['w'] ?? 0, 'h' => $i['h'] ?? 0, 'link' => HomeSlider::href($i)];
                }
            } elseif ($products && $i['type'] === 'category') {
                $title = (string) ($i['title'] ?? '');
                $out[$n] = ['type' => 'category', 'id' => 'c'.$i['category_id'], 'name' => $title ?: $cats[$i['category_id']]->name_ar, 'name_en' => $title ? null : $cats[$i['category_id']]->name_en, 'products' => $products];
            } elseif ($products) {
                $short = (string) ($i['short'] ?? '');
                $out[$n] = ['type' => 'product'] + $products[0] + ($short !== '' ? ['short' => $short] : []);
            }
        }

        return $out;
    }

    /** @return int[] منتجات القسم وأقسامه الفرعية: الظاهرة والمتوفرة (أو حجز مسبق) فقط، بترتيبها وعددها */
    private static function categoryIds(array $cats, array $i): array
    {
        if (! array_key_exists($i['category_id'], $cats)) {
            return [];   // القسم مخفي أو محذوف
        }
        $ids = $level = [$i['category_id']];
        while ($level = array_diff(array_keys(array_filter($cats, fn ($p) => $p !== null && in_array((int) $p, $level, true))), $ids)) {
            $ids = array_merge($ids, $level);
        }
        $q = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(ProductOptions::pick()))
            ->where('p.is_visible', true)
            ->where(fn ($w) => $w->where('v.stock_qty', '>', 0)->when(Catalog::hasPreorder(), fn ($w) => $w->orWhere('p.preorder', true)))
            ->where(fn ($w) => $w->whereIn('p.category_id', $ids)
                ->orWhereExists(fn ($e) => $e->from('category_product')->whereColumn('product_id', 'p.id')->whereIn('category_id', $ids)));
        if ($i['sort'] === 'random') {
            $hour = intdiv(now()->getTimestamp(), 3600);

            return $q->pluck('p.id')->sortBy(fn ($id) => md5($hour.'-'.$id))->take($i['count'])->values()->all();
        }
        match ($i['sort']) {
            'old' => $q->orderBy('p.created_at')->orderBy('p.id'),
            'best' => $q->leftJoinSub(ProductBlocks::soldQuery(), 'sold', 'sold.product_id', '=', 'p.id')->orderByRaw('COALESCE(sold.qty, 0) DESC'),
            default => null,
        };

        return $q->orderByDesc('p.created_at')->orderByDesc('p.id')->limit($i['count'])->pluck('p.id')->all();
    }

    /** جزء /api/home: ['stories' => …] أو [] */
    public static function payload(): array
    {
        $c = self::cfg();
        if (empty($c['enabled'])) {
            return [];
        }
        if (! $circles = array_values(self::circles($c))) {
            return [];
        }
        // النسخ الأقدم: منتجات القسم دوائر عادية بدون تكرار (المختار بنفسه يبقى في مكانه)
        $used = array_flip(array_column(array_filter($circles, fn ($x) => $x['type'] === 'product'), 'id'));
        $old = [];
        foreach ($circles as $x) {
            foreach ($x['type'] === 'category' ? $x['products'] : [$x] as $p) {
                if ($x['type'] === 'category') {
                    if (isset($used[$p['id']])) {
                        continue;
                    }
                    $used[$p['id']] = true;
                    $p = ['type' => 'product'] + $p;
                }
                $old[] = $p;
            }
        }
        $old = array_slice($old, 0, self::LEGACY);
        $types = array_column($circles, 'type');
        $products = array_map(fn ($p) => array_diff_key($p, ['type' => 1, 'short' => 1]), array_values(array_filter($old, fn ($p) => $p['type'] === 'product')));

        return ['stories' => ['seconds' => self::seconds($c), 'products' => $products]
            + (in_array('image', $types, true) || array_column($circles, 'short') ? ['items' => $old] : [])
            + (in_array('category', $types, true) ? ['circles' => $circles] : [])];
    }

    /** يظهر في واجهة المتجر؟ مستقل عن التطبيق؛ الحفظ القديم (بدون web) = مثل التطبيق */
    public static function webOn(array $c): bool
    {
        return (bool) ($c['web'] ?? $c['enabled'] ?? false);
    }

    /** ستوري رئيسية المتجر: الدوائر من الخادم بدون وميض، والعارض في js/stories.js. '' = موقف أو لا يوجد شيء يظهر */
    public static function html(): string
    {
        $c = self::cfg();
        $circles = self::webOn($c) ? array_values(self::circles($c)) : [];
        if (! $circles) {
            return '';
        }
        $src = fn (?string $u) => ($u = trim((string) $u)) === '' ? null : (preg_match('#^(https?:)?/#i', $u) ? $u : '/'.$u);
        $out = [];
        $dots = '';
        foreach ($circles as $n => $x) {
            $pic = $x['type'] === 'image';
            $all = $x['type'] === 'category' ? $x['products'] : [$x];
            foreach ($all as $i) {
                $image = $src($i['image']);
                // c = رقم دائرته، g = من منتجات قسم
                $out[] = ['type' => $pic ? 'image' : 'product', 'c' => $n, 'id' => $i['id'], 'name' => $i['name'], 'image' => $image, 'thumb' => $src($i['thumb'] ?? null) ?? $image]
                    + ($pic ? ['link' => $i['link']] : ['slug' => $i['slug'], 'price' => $i['price'], 'old' => $i['old'], 'stock' => $i['stock'], 'preorder' => $i['preorder'], 'options' => $i['options']])
                    + ($x['type'] === 'category' ? ['g' => 1] : []);
            }
            $thumb = $src($all[0]['thumb'] ?? null) ?? $src($all[0]['image']);   // صورة القسم = أول منتج فيه
            $dots .= '<button type="button" class="stq-i'.($pic ? ' pic' : '').'" data-id="'.e(implode(' ', array_column($all, 'id'))).'" aria-label="'.e($x['name']).'"><span class="stq-r"><span>'
                .($thumb ? '<img src="'.e($thumb).'" alt="" decoding="async"'.($n > 11 ? ' loading="lazy"' : '').'>' : '')
                .'</span></span><span class="stq-n">'.e(($x['short'] ?? '') ?: $x['name']).'</span></button>';
        }
        $store = Seo::get('store');
        $json = json_encode(['seconds' => self::seconds($c), 'name' => Seo::storeName(), 'logo' => $src(($store['logo_small'] ?? '') ?: ($store['logo'] ?? '')), 'items' => $out],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $v = fn (string $f) => '/'.$f.'?v='.(@filemtime(public_path($f)) ?: 1);   // ?v= حتى لا يبقى الملف القديم في كاش المتصفح بعد التحديث
        $arrow = fn (string $d) => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="'.$d.'"/></svg>';

        return '<link rel="stylesheet" href="'.$v('css/stories.css').'">'
            .'<section class="stq" id="stories" aria-label="ستوري المنتجات"><div class="stq-in">'.$dots.'</div>'
            .'<button type="button" class="stq-a p" aria-label="السابق">'.$arrow('m9 5 7 7-7 7').'</button><button type="button" class="stq-a n" aria-label="المزيد">'.$arrow('m15 5-7 7 7 7').'</button>'
            .'<script type="application/json" id="storiesData">'.$json.'</script>'
            // المشاهدة قبل: حلقتها رمادية من أول لحظة (القسم: بعد مشاهدة كل منتجاته)
            .'<script>try{(function(s){document.querySelectorAll("#stories [data-id]").forEach(function(b){b.dataset.id.split(" ").every(function(i){return s.indexOf(i)>-1})&&b.classList.add("seen")})})(JSON.parse(localStorage.getItem("stories-seen-v1"))||[])}catch(e){}</script>'
            .'</section><script src="'.$v('js/stories.js').'" defer></script>'."\n  ";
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
        $rows = self::items($c);
        $cats = DB::table('categories')->whereIn('id', array_column($rows, 'category_id'))->get(['id', 'name_ar', 'image_url', 'is_active'])->keyBy('id');
        $circles = self::circles($c);
        foreach ($rows as $n => $i) {
            if ($i['type'] === 'category') {
                // now = كم منتج منه يظهر للعميل الآن
                $cat = $cats[$i['category_id']] ?? null;
                $products = $circles[$n]['products'] ?? [];
                $items[] = ['name' => $cat->name_ar ?? 'قسم محذوف', 'image' => $products[0]['image'] ?? $cat->image_url ?? null, 'now' => count($products),
                    'off' => ! $cat || ! $cat->is_active ? 'link' : ($products ? null : 'empty')] + $i + ['title' => ''];
            } elseif ($i['type'] === 'image') {
                $items[] = ['name' => $i['title'], 'off' => self::imageOff($i)] + $i;
            } elseif (isset($byId[$i['id']])) {
                $items[] = ['type' => 'product', 'short' => (string) ($i['short'] ?? '')] + $byId[$i['id']];
            }
        }

        return ['enabled' => ! empty($c['enabled']), 'seconds' => self::seconds($c), 'products' => $list, 'items' => $items,
            'web' => self::webOn($c), 'live' => (! empty($c['enabled']) || self::webOn($c)) && $circles !== []];
    }
}
