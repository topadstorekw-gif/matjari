<?php

namespace App\Services;

use App\Services\Systempos\Inventory;
use App\Support\Has;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * خيارات المنتج في المتجر (اللون، الرام، السعة…): سعر وكمية لكل خيار، وصور لكل لون.
 *
 * products.options = {base: {price, sale, cost}, groups: [{name, type c|t, vals: [{id: v1, t, c?}]}]} — NULL = منتج عادي.
 * كل خيار = صف في product_variants (option_key = أرقام القيم «v1-v4»، name_ar = «أسود / 16 رام»)، فالمخزون ورأس المال
 * والتقارير ونقطة البيع تعمل عليه كما هي. product_images.option_value = القيمة صاحبة الصورة (NULL = لكل الخيارات).
 * رقم السلة: db-<منتج> للعادي و db-<منتج>-<خيار> لمنتج له خيارات.
 */
class ProductOptions
{
    public const MAX_GROUPS = 3;

    public const MAX_VALUES = 20;

    public const MAX_COMBOS = 100;

    public static function enabled(): bool
    {
        return Has::column('product_variants', 'option_key');
    }

    // ===== الاستعلامات =====

    /**
     * شرط الخيار الذي يمثّل المنتج في القوائم (بدل min(id)): العادي = أول خيار كما كان،
     * ومنتج الخيارات = المتوفر أولاً ثم الأقل سعراً ثم ترتيب المالك. $p = جدول products في الاستعلام، $v = جدول الخيارات.
     */
    public static function pick(string $p = 'p', string $v = 'v'): string
    {
        if (! self::enabled()) {
            return "{$v}.id = (select min(id) from product_variants where product_id = {$p}.id)";
        }
        $on = "{$p}.options is null";

        return "{$v}.id = (select pov.id from product_variants pov where pov.product_id = {$p}.id order by "
            ."case when $on then 0 when pov.is_active = 0 or pov.option_key is null then 2 when pov.stock_qty = 0 then 1 else 0 end, "
            ."case when $on then 0 else pov.price end, case when $on then 0 else pov.sort_order end, pov.id limit 1)";
    }

    /** نفس ترتيب pick على صفوف محمّلة */
    public static function display(Collection $variants, bool $has): ?object
    {
        return $has
            ? $variants->sort(fn ($a, $b) => self::rank($a) <=> self::rank($b))->first()
            : $variants->sortBy('id')->first();
    }

    private static function rank(object $v): array
    {
        return [! $v->is_active || $v->option_key === null ? 2 : ((int) $v->stock_qty === 0 ? 1 : 0), (float) $v->price, (int) $v->sort_order, (int) $v->id];
    }

    /** عمود «له خيارات» في قوائم المنتجات (زر السلة يفتح صفحة المنتج) */
    public static function col(string $p = 'p')
    {
        return DB::raw(self::enabled() ? "({$p}.options is not null) as has_options" : '0 as has_options');
    }

    public static function decode($json): ?array
    {
        $o = is_string($json) ? json_decode($json, true) : null;

        return is_array($o) && ! empty($o['groups']) ? $o : null;
    }

    public static function of(int $pid): ?array
    {
        return self::enabled() ? self::decode(DB::table('products')->where('id', $pid)->value('options')) : null;
    }

    public static function has(int $pid): bool
    {
        return self::of($pid) !== null;
    }

    /** الخيار الذي يحمل رمز المنتج وباركوده: أول خيار مفعّل، وللمنتج العادي أول خيار */
    public static function mainId(int $pid): ?int
    {
        $q = fn () => DB::table('product_variants')->where('product_id', $pid);
        $id = self::has($pid) ? $q()->where('is_active', true)->whereNotNull('option_key')->min('id') : null;

        return ($id ??= $q()->min('id')) ? (int) $id : null;
    }

    /** شاشة لا تعرف الخيارات (تحرير سريع، تطبيق الإدارة…): لا تعدّل سعر أو كمية خيار بالغلط */
    public static function refuse(int $pid, string $field = 'stock_qty'): void
    {
        if (self::has($pid)) {
            throw ValidationException::withMessages([$field => 'هذا المنتج له خيارات (مثل اللون). عدّل السعر والكمية من تحرير المنتج في لوحة التحكم.']);
        }
    }

    // ===== كمية ترجع لخيار متوقف =====

    /**
     * الصف الذي تُحسب عليه كمية هذا الخيار الآن: أُوقفت خيارات المنتج كلها ← الصف الأساسي (وإلا رجعت الكمية لصف مخفي).
     * خيار حُذف وحده والمنتج ما زال له خيارات ← يبقى صفه، وتظهر كميته في المحرر (left).
     * خيار المتجر المتوقف بلا option1/option2 (stop يمسحهما)، ومربع شبكة نقطة البيع المتوقف له مقاس أو لون فلا يتغير.
     */
    public static function home(int $vid): int
    {
        if (! self::enabled()) {
            return $vid;
        }
        $v = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $vid)->first(['v.product_id', 'v.is_active', 'v.option1', 'v.option2', 'p.options']);
        if (! $v || $v->is_active || $v->options !== null || $v->option1 !== null || $v->option2 !== null) {
            return $vid;
        }
        $main = DB::table('product_variants')->where('product_id', $v->product_id)->orderBy('id')->first(['id', 'is_active']);

        return $main->is_active ? (int) $main->id : $vid;
    }

    private const MERGED = 'إيقاف خيارات المنتج';

    /** كم قطعة من هذا الخيار انتقلت لصف المنتج الأساسي عند إيقاف الخيارات (0 = لم ينتقل شيء، أو حُذف الخيار وحده قبلها) */
    public static function merged(int $vid): int
    {
        if (self::home($vid) === $vid || ! Has::table('pos_stock_movements')) {
            return 0;
        }
        $m = DB::table('pos_stock_movements')->where('variant_id', $vid)->where('type', 'dashboard')->orderByDesc('id')->first(['qty_change', 'note']);

        return $m && str_starts_with((string) $m->note, self::MERGED) ? max(0, -(int) $m->qty_change) : 0;
    }

    /** الصف نفسه والخيارات المتوقفة التي كميتها عليه الآن */
    public static function family(int $vid): array
    {
        if (! self::enabled()) {
            return [$vid];
        }
        $off = DB::table('product_variants')->where('product_id', DB::table('product_variants')->where('id', $vid)->value('product_id'))
            ->where('is_active', false)->whereNull('option1')->whereNull('option2')->where('id', '!=', $vid)->pluck('id');

        return $off->isNotEmpty() && self::home((int) $off[0]) === $vid ? [$vid, ...$off->map(fn ($i) => (int) $i)->all()] : [$vid];
    }

    /** كميات رجعت لخيارات محذوفة (إلغاء طلب قديم): [{name, qty}] */
    public static function left(int $pid): array
    {
        return External::is($pid) ? [] : DB::table('product_variants')->where('product_id', $pid)->where('is_active', false)->where('stock_qty', '>', 0)->orderBy('id')
            ->get(['name_ar', 'stock_qty'])->map(fn ($v) => ['name' => (string) $v->name_ar, 'qty' => (int) $v->stock_qty])->all();
    }

    /** رمز أو باركود على خيار متوقف من نفس المنتج يُترك للصف الذي يأخذه الآن */
    public static function release(int $pid, int $vid, array $code): void
    {
        $q = fn () => DB::table('product_variants')->where('product_id', $pid)->where('id', '!=', $vid)->where('is_active', false);
        if (! empty($code['sku']) && ($id = $q()->where('sku', $code['sku'])->value('id'))) {
            DB::table('product_variants')->where('id', $id)->update(['sku' => 'P'.$pid.'-X'.$id]);
        }
        if (! empty($code['barcode'])) {
            $q()->where('barcode', $code['barcode'])->update(['barcode' => null]);
        }
    }

    /** أقل سعر للمنتج بدون النظر للتوفر (تنبيه نزول السعر): نفاد خيار ورجوعه ليس تغيّر سعر */
    public static function lowest(string $p = 'p', string $v = 'v'): string
    {
        return self::enabled() ? "(case when {$p}.options is null then {$v}.price else coalesce((select min(plo.price) from product_variants plo where plo.product_id = {$p}.id "
            ."and plo.is_active = 1 and plo.option_key is not null), {$v}.price) end)" : "{$v}.price";
    }

    // ===== السلة والطلب =====

    /** رقم المنتج في السلة ← [رقم المنتج، رقم الخيار أو null]، أو null لرقم غير معروف */
    public static function parse($cartId): ?array
    {
        return preg_match('/^db-(\d{1,18})(?:-(\d{1,18}))?$/D', (string) $cartId, $m) ? [(int) $m[1], isset($m[2]) ? (int) $m[2] : null] : null;
    }

    /** خيار سطر السلة من خيارات المنتج: null = الرقم لا يطابق المنتج الآن (اختيار ناقص، أو خيار انحذف) */
    public static function pickLine(Collection $variants, bool $has, ?int $vid): ?object
    {
        if (! $has) {
            return $vid === null ? $variants->sortBy('id')->first() : null;
        }

        return $vid === null ? null : $variants->first(fn ($v) => (int) $v->id === $vid && $v->is_active && $v->option_key !== null);
    }

    /** أرقام المنتجات التي لها خيارات من قائمة: [id => true] */
    public static function among(iterable $ids): array
    {
        return self::enabled() ? DB::table('products')->whereIn('id', collect($ids))->whereNotNull('options')->pluck('id')->mapWithKeys(fn ($i) => [(int) $i => true])->all() : [];
    }

    // ===== الصور =====

    /** صور الخيار: صور قيمه أولاً ثم الصور العامة؛ لا صور له = العامة، وإلا الكل. نفسها gal() في product-page.js */
    public static function gallery(array $images, ?string $key): array
    {
        if ($key === null) {
            return $images;
        }
        $ids = explode('-', $key);
        $own = array_values(array_filter($images, fn ($i) => ($i['v'] ?? null) !== null && in_array($i['v'], $ids, true)));
        $any = array_values(array_filter($images, fn ($i) => ($i['v'] ?? null) === null));

        return array_merge($own, $any) ?: $images;
    }

    /** أول صورة للخيار (سطر الطلب والسلة) من صفوف product_images */
    public static function imageOf(?Collection $rows, ?string $key): ?string
    {
        $all = collect($rows ?? [])->map(fn ($r) => ['url' => $r->url, 'v' => $r->option_value ?? null])->values()->all();

        return self::gallery($all, $key)[0]['url'] ?? null;
    }

    // ===== ألوان المنتج على بطاقته =====

    /**
     * يضيف لكل منتج له ألوان: colors = [{id, name, hex, v, price, old, stock, image, thumb, images, images_thumb}] و color = المختار أولاً.
     * products.js والتطبيق يرسمان الدوائر تحت الصورة، والضغط يبدّل صورة البطاقة وسعرها. v = أفضل خيار بهذا اللون (/p/slug?v=).
     * الألوان النافدة لا تظهر إلا إذا نفد المنتج كله، ولون واحد لا يُعرض. الإيقاف من لوحة التحكم (appearance.card_colors).
     */
    public static function withColors(array $items): array
    {
        $ids = array_column(array_filter($items, fn ($p) => ! empty($p['options'])), 'id');
        if (! $ids || ! self::enabled() || ! (app(Settings::class)->get('appearance')['card_colors'] ?? true)) {
            return $items;
        }
        $set = DB::table('products')->whereIn('id', $ids)->pluck('options', 'id');
        $vars = DB::table('product_variants')->whereIn('product_id', $ids)->get()->groupBy('product_id');
        $pics = DB::table('product_images')->whereIn('product_id', $ids)->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url', 'option_value'])->groupBy('product_id');
        foreach ($items as &$p) {
            if (empty($p['options'])) {
                continue;
            }
            $imgs = ($pics[$p['id']] ?? collect())->map(fn ($i) => ['url' => $i->url] + ($i->option_value !== null ? ['v' => $i->option_value] : []))->all();
            $o = self::forStore((object) ['options' => $set[$p['id']] ?? null], $vars[$p['id']] ?? collect(), $imgs);
            $g = $o ? array_search('c', array_column($o['groups'], 'type'), true) : false;
            if ($g === false) {
                continue;
            }
            $of = fn ($v) => explode('-', $v['key'])[$g] ?? null;
            $any = ! empty($p['preorder']) || array_filter($o['variants'], fn ($v) => $v['stock'] > 0);
            $sel = collect($o['variants'])->firstWhere('id', $o['selected']);
            $out = [];
            foreach ($o['groups'][$g]['vals'] as $c) {
                // الخيار المعروض لهذا اللون: المختار أصلاً، وإلا المتوفر ثم الأرخص (نفس pick)
                $v = $of($sel) === $c['id'] ? $sel : collect($o['variants'])->filter(fn ($v) => $of($v) === $c['id'])->sortBy([fn ($a, $b) => [$a['stock'] === 0, $a['price']] <=> [$b['stock'] === 0, $b['price']]])->first();
                if (! $v || ($any && $v['stock'] === 0 && empty($p['preorder']))) {
                    continue;
                }
                $urls = array_slice(array_values(array_unique(array_column(self::gallery($imgs, $v['key']), 'url'))), 0, 5);
                $small = array_map(fn ($u) => Catalog::thumb($u), $urls);
                $out[] = ['id' => $c['id'], 'name' => $c['t'], 'hex' => $c['c'], 'v' => $v['id'], 'price' => $v['price'], 'old' => $v['old'], 'stock' => $v['stock'],
                    'image' => $urls[0] ?? null, 'thumb' => $small[0] ?? null,
                    'images' => count($urls) > 1 ? $urls : [], 'images_thumb' => count($urls) > 1 ? array_map(fn ($t, $u) => $t ?? $u, $small, $urls) : []];
            }
            if (count($out) > 1) {
                $p['colors'] = $out;
                $p['color'] = $of($sel);
            }
        }

        return $items;
    }

    // ===== صفحة المنتج =====

    /** للمتجر والتطبيق: {groups, variants[{id, key, price, old, stock, sku}], selected} أو null */
    public static function forStore(object $p, Collection $variants, array $images): ?array
    {
        $o = self::enabled() ? self::decode($p->options ?? null) : null;
        $on = $o ? $variants->filter(fn ($v) => $v->is_active && $v->option_key !== null)->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values() : collect();
        if ($on->isEmpty()) {
            return null;
        }
        // البداية = الخيار المعروض في القوائم، ومن المساوين له (نفس السعر والتوفر) صاحب أول صورة: صورة البطاقة هي صورة الصفحة
        $pick = self::display($on, true);
        $tag = $images[0]['v'] ?? null;
        $sel = $tag === null ? $pick : ($on->first(fn ($v) => array_slice(self::rank($v), 0, 2) == array_slice(self::rank($pick), 0, 2)
            && in_array($tag, explode('-', $v->option_key), true)) ?? $pick);
        $used = $on->flatMap(fn ($v) => explode('-', $v->option_key))->flip();

        return [
            'groups' => array_map(fn ($g) => ['name' => $g['name'], 'type' => $g['type'],
                'vals' => array_values(array_filter($g['vals'], fn ($x) => isset($used[$x['id']])))], $o['groups']),
            'variants' => $on->map(fn ($v) => ['id' => (int) $v->id, 'key' => $v->option_key, 'name' => $v->name_ar, 'price' => (float) $v->price,
                'old' => $v->compare_at_price !== null ? (float) $v->compare_at_price : null, 'stock' => (int) $v->stock_qty, 'sku' => $v->sku])->all(),
            'selected' => (int) $sel->id,
        ];
    }

    /** إطار بطاقة اللون = لونه. الفاتح جداً يغمق على الصفحة الفاتحة [0]، والغامق يفتح على الداكنة [1] حتى يظهر. نفسها edge() في product-page.js */
    private static function edge(string $c): array
    {
        [$r, $g, $b] = array_map('hexdec', str_split(substr($c, 1), 2));
        $l = (.3 * $r + .59 * $g + .11 * $b) / 255;
        $hex = fn ($k) => '#'.implode('', array_map(fn ($x) => str_pad(dechex((int) round($k < 0 ? $x * (1 + $k) : $x + (255 - $x) * $k)), 2, '0', STR_PAD_LEFT), [$r, $g, $b]));

        return [$l > .8 ? $hex(-.38) : $c, $l < .35 ? $hex(.5) : $c];
    }

    /** السعر يختلف بين قيم المجموعة؟ عندها يظهر داخل كل بطاقة. نفسها vary() في product-page.js */
    private static function vary(array $variants, int $g): bool
    {
        $seen = [];
        foreach ($variants as $v) {
            $k = explode('-', $v['key']);
            unset($k[$g]);
            $k = implode('-', $k);
            if (($seen[$k] ??= $v['price']) !== $v['price']) {
                return true;
            }
        }

        return false;
    }

    /** نفس markup الذي يرسمه product-page.js (html) — أي تعديل في الاثنين. $pre = المنتج يقبل الحجز المسبق وهو نافد */
    public static function html(array $o, array $images, bool $pre = false): string
    {
        $e = fn ($s) => strtr((string) $s, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;']);
        $all = collect($o['variants']);
        $key = explode('-', $all->firstWhere('id', $o['selected'])['key']);
        $out = '';
        foreach ($o['groups'] as $i => $g) {
            $cur = collect($g['vals'])->firstWhere('id', $key[$i]);
            $c = $g['type'] === 'c';
            $vary = self::vary($o['variants'], $i);
            $btn = '';
            foreach ($g['vals'] as $v) {
                $k = $key;
                $k[$i] = $v['id'];
                $hit = $all->firstWhere('key', implode('-', $k));
                $no = ! $hit || ($hit['stock'] === 0 && ! $pre);
                $price = ($hit ?? $all->first(fn ($x) => explode('-', $x['key'])[$i] === $v['id']))['price'];
                $on = $v['id'] === $key[$i];
                $pic = $c ? (collect($images)->firstWhere('v', $v['id']) ?? null) : null;
                [$l, $d] = $c ? self::edge($v['c']) : ['', ''];
                $btn .= '<button type="button" role="radio" class="pvo-'.($c ? 'i' : 't').($no ? ' pvo-x' : '').'"'.($c ? ' style="--cl:'.$l.';--cd:'.$d.'"' : '').' data-g="'.$i.'" data-v="'.$v['id'].'" aria-checked="'.($on ? 'true' : 'false')
                    .'" tabindex="'.($on ? '0' : '-1').'">'
                    .($c ? '<i'.($pic ? '' : ' style="background:'.$v['c'].'"').'>'.($pic ? '<img src="'.$e($pic['thumb'] ?: $pic['url']).'" alt="">' : '').'</i>' : '')
                    .'<span>'.$e($v['t']).'</span>'.($vary ? '<em><b>'.number_format($price, 3, '.', '').'</b> د.ك</em>' : '')
                    .'<small>'.($no ? 'غير متوفر' : ($hit['stock'] === 0 ? 'حجز مسبق' : 'متوفر')).'</small></button>';
            }
            $out .= '<div class="pvo-g" role="radiogroup" aria-label="'.$e($g['name']).'"><p class="pvo-h">'.$e($g['name']).': <b>'.$e($cur['t'] ?? '').'</b></p><div class="pvo-w"><div class="pvo-l'
                .($c ? (count($g['vals']) > 3 ? ' pvo-sc' : ' pvo-c') : '').'">'.$btn.'</div></div></div>';
        }

        return $out;
    }

    // ===== لوحة التحكم =====

    /** سعر البيع الأساسي (الخيار الذي ليس له سعر خاص) */
    private static function sell(array $base): float
    {
        return round((float) ($base['sale'] ?? $base['price']), 3);
    }

    /** محرر المنتج: {groups, rows[{id, key, name, price|null, qty, cost|null}]} */
    public static function admin(int $pid, ?array $o, bool $seesCost): ?array
    {
        if (! $o) {
            return null;
        }
        $base = $o['base'];
        $rows = DB::table('product_variants')->where('product_id', $pid)->where('is_active', true)->whereNotNull('option_key')->orderBy('sort_order')->orderBy('id')->get();

        return ['groups' => $o['groups'], 'rows' => $rows->map(fn ($v) => [
            'id' => (int) $v->id, 'key' => $v->option_key, 'name' => $v->name_ar, 'qty' => (int) $v->stock_qty,
            'price' => abs((float) $v->price - self::sell($base)) < 0.0005 ? null : (float) $v->price,
        ] + ($seesCost ? ['cost' => $v->cost === null || ($base['cost'] ?? null) !== null && abs((float) $v->cost - (float) $base['cost']) < 0.0005 ? null : (float) $v->cost] : []))->all()];
    }

    /** خيارات شبكة نقطة البيع لمنتج بدون خيارات متجر: تُملأ في المحرر عند التشغيل حتى لا تضيع كمياتها */
    public static function grid(int $pid, bool $seesCost = false): array
    {
        $rows = DB::table('product_variants')->where('product_id', $pid)->where('is_active', true)->orderBy('id')->get();

        return $rows->count() < 2 ? [] : $rows->map(fn ($v) => ['id' => (int) $v->id, 'size' => $v->option1, 'color' => $v->option2, 'qty' => (int) $v->stock_qty,
            'price' => (float) $v->price] + ($seesCost ? ['cost' => $v->cost !== null ? (float) $v->cost : null] : []))->all();
    }

    /** قواعد التحقق لحقل option_set */
    public static function rules(bool $seesCost): array
    {
        return self::enabled() ? [
            'option_set' => ['sometimes', 'nullable', 'array'],
            'option_set.groups' => ['array', 'max:'.self::MAX_GROUPS],
            'option_set.groups.*.name' => ['nullable', 'string', 'max:30'],
            'option_set.groups.*.type' => ['nullable', 'in:c,t'],
            'option_set.groups.*.vals' => ['array', 'max:'.self::MAX_VALUES],
            'option_set.groups.*.vals.*.id' => ['nullable', 'string', 'max:6'],
            'option_set.groups.*.vals.*.t' => ['nullable', 'string', 'max:40'],
            'option_set.groups.*.vals.*.c' => ['nullable', 'string', 'max:9'],
            'option_set.rows' => ['array', 'max:400'],
            'option_set.rows.*.id' => ['nullable', 'integer'],
            'option_set.rows.*.key' => ['required', 'string', 'max:40'],
            'option_set.rows.*.price' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'option_set.rows.*.qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'option_set.rows.*.seen' => ['nullable', 'integer', 'min:0'],
        ] + ($seesCost ? ['option_set.rows.*.cost' => ['nullable', 'numeric', 'min:0', 'max:999999']] : []) : [];
    }

    public const MESSAGES = [
        'option_set.groups.max' => 'الحد الأقصى 3 أنواع خيارات للمنتج.',
        'option_set.groups.*.vals.max' => 'الحد الأقصى 20 قيمة لكل خيار.',
        'option_set.rows.*.price.*' => 'سعر الخيار يجب أن يكون رقماً أكبر من صفر، أو اتركه فارغاً.',
        'option_set.rows.*.qty.*' => 'كمية الخيار يجب أن تكون رقماً صحيحاً.',
        'option_set.rows.*.cost.*' => 'تكلفة الخيار يجب أن تكون رقماً.',
    ];

    /** المجموعات نظيفة بأرقام قيم فريدة؛ null = بدون خيارات */
    public static function clean(?array $set): ?array
    {
        $bad = fn (string $m) => throw ValidationException::withMessages(['option_set' => $m]);
        $groups = [];
        $ids = [];
        foreach ((array) ($set['groups'] ?? []) as $g) {
            $type = ($g['type'] ?? 't') === 'c' ? 'c' : 't';
            $name = self::text($g['name'] ?? '', 30) ?: ($type === 'c' ? 'اللون' : 'الخيار');
            $vals = [];
            foreach ((array) ($g['vals'] ?? []) as $v) {
                $t = self::text($v['t'] ?? '', 40);
                if ($t === '') {
                    $bad("اكتب اسم كل قيمة في «{$name}» أو احذفها.");
                }
                if (in_array($t, array_column($vals, 't'), true)) {
                    $bad("«{$t}» مكررة في «{$name}».");
                }
                $id = (string) ($v['id'] ?? '');
                if (! preg_match('/^v\d{1,5}$/', $id) || isset($ids[$id])) {
                    $bad('خيارات المنتج غير صحيحة. حدّث الصفحة ثم حاول مرة أخرى.');
                }
                $ids[$id] = true;
                $vals[] = ['id' => $id, 't' => $t] + ($type === 'c' ? ['c' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($v['c'] ?? '')) ? strtolower($v['c']) : '#888888'] : []);
            }
            if ($vals) {
                $groups[] = ['name' => $name, 'type' => $type, 'vals' => $vals];
            }
        }
        if (! $groups) {
            return null;
        }
        if (array_product(array_map(fn ($g) => count($g['vals']), $groups)) > self::MAX_COMBOS) {
            $bad('عدد الخيارات كبير (الحد '.self::MAX_COMBOS.' خيار لكل منتج). قلّل القيم.');
        }

        return $groups;
    }

    private static function text($s, int $max): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', str_replace(['<', '>'], '', (string) $s))), 0, $max);
    }

    /** كل الخيارات الممكنة بالترتيب: [key => [القيم]] */
    public static function combos(array $groups): array
    {
        $out = [[]];
        foreach ($groups as $g) {
            $next = [];
            foreach ($out as $c) {
                foreach ($g['vals'] as $v) {
                    $next[] = [...$c, $v + ['type' => $g['type']]];
                }
            }
            $out = $next;
        }

        return array_combine(array_map(fn ($c) => implode('-', array_column($c, 'id')), $out), $out);
    }

    /**
     * يحفظ خيارات المنتج (داخل معاملة الحفظ). $d = بيانات النموذج، $shared = الحقول المشتركة لكل الخيارات (الوزن، حد التنبيه).
     * الخيار المحذوف لا يُحذف صفه (طلباته السابقة): يتوقف وتصير كميته صفراً بحركة مخزون.
     */
    public static function sync(int $pid, array $groups, array $d, array $shared): void
    {
        $old = self::of($pid);
        $ext = External::is($pid);
        $base = ['price' => round((float) $d['price'], 3), 'sale' => isset($d['sale_price']) && $d['sale_price'] !== '' ? round((float) $d['sale_price'], 3) : null,
            'cost' => array_key_exists('cost', $d) ? ($d['cost'] === null ? null : round((float) $d['cost'], 3)) : ($old['base']['cost'] ?? null)];
        $all = DB::table('product_variants')->where('product_id', $pid)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $main = $all->first();
        if (! $old && $main && ! array_key_exists('cost', $d)) {
            $base['cost'] = $main->cost !== null ? (float) $main->cost : null;
        }
        $rows = collect($d['option_set']['rows'] ?? [])->keyBy('key');
        $combos = self::combos($groups);
        // مطابقة كل خيار بصفه: الرقم المرسل، ثم مفتاحه، ثم اسمه (رجع بعد حذفه)، وأول تشغيل: صف المنتج نفسه
        $map = [];
        $free = $all->all();
        $take = function (string $key, ?object $v) use (&$map, &$free) {
            if ($v && isset($free[$v->id])) {
                $map[$key] = $v;
                unset($free[$v->id]);
            }
        };
        $names = array_map(fn ($c) => implode(' / ', array_column($c, 't')), $combos);
        foreach ([
            fn ($k) => $free[(int) ($rows[$k]['id'] ?? 0)] ?? null,
            // أول تشغيل: الخيار الذي أخذ كمية المنتج في المحرر = صف المنتج نفسه
            fn ($k) => ! $old && $main && isset($rows[$k]['seen']) && empty($rows[$k]['id']) ? ($free[$main->id] ?? null) : null,
            fn ($k) => collect($free)->first(fn ($v) => $v->option_key === $k),
            fn ($k) => collect($free)->first(fn ($v) => $v->option_key === null && (string) $v->name_ar === $names[$k]),
            fn ($k) => $main && $main->option_key === null && (string) $main->name_ar === '' ? ($free[$main->id] ?? null) : null,
        ] as $find) {
            foreach (array_keys($combos) as $k) {
                isset($map[$k]) || $take($k, $find($k));
            }
        }
        // الخيارات المحذوفة تتوقف (الموقوف سابقاً لا يُلمس)
        foreach ($free as $v) {
            if ($v->is_active) {
                self::free($v);
                self::stop($v, $ext);
            } elseif ($v->option_key !== null) {
                DB::table('product_variants')->where('id', $v->id)->update(['option_key' => null]);
            }
        }
        $sort = 0;
        $n = $all->count();
        $sku = (string) ($d['sku'] ?? '') ?: ($main->sku ?? 'P'.$pid);
        foreach ($combos as $key => $vals) {
            $r = $rows[$key] ?? [];
            $v = $map[$key] ?? null;
            $own = isset($r['price']) ? round((float) $r['price'], 3) : null;
            $own = $own !== null && abs($own - self::sell($base)) >= 0.0005 ? $own : null;
            $text = fn (string $t) => mb_substr(implode(' / ', array_column(array_filter($vals, fn ($x) => $x['type'] === $t), 't')), 0, 40) ?: null;
            $set = [
                'name_ar' => $names[$key], 'option1' => $text('t'), 'option2' => $text('c'), 'option_key' => $key, 'is_active' => true, 'sort_order' => $sort++,
                'price' => $own ?? self::sell($base), 'compare_at_price' => $own === null && $base['sale'] !== null ? $base['price'] : null, 'updated_at' => now(),
            ] + $shared;
            if (! $ext && (array_key_exists('cost', $r) || ! $v)) {
                // أول تشغيل لمنتج له مقاسات/ألوان من نقطة البيع: تكلفة كل خيار تبقى ما لم تُكتب غيرها
                $keep = ! $old && $v && $v->is_active && $v->id !== $main->id && $v->cost !== null;
                $set['cost'] = isset($r['cost']) ? round((float) $r['cost'], 3) : ($keep ? (float) $v->cost : $base['cost']);
            }
            $qty = $ext ? ((int) ($d['stock_qty'] ?? 0) > 0 ? External::qty($r['qty'] ?? 1) : 0) : (int) ($r['qty'] ?? 0);
            if (! $v) {
                do {
                    $code = mb_substr($sku, 0, 50).'-'.(++$n);
                } while (DB::table('product_variants')->where('sku', $code)->exists());
                $id = DB::table('product_variants')->insertGetId($set + ['stock_qty' => $qty, 'product_id' => $pid, 'sku' => $code, 'created_at' => now()]);
                Inventory::compareVariant(null, (int) $id, 'dashboard', 'dashboard');

                continue;
            }
            $seen = $ext || ! array_key_exists('stock_seen', $d) || $d['stock_seen'] === null ? null : ($r['seen'] ?? null);
            if ($seen === null || $qty !== (int) $seen || ! $v->is_active) {
                if (! $ext && $seen === null && ! $v->is_active && (int) $v->stock_qty > 0) {   // خيار محذوف رجعت له كمية ثم أُضيف من جديد
                    self::changed($names[$key], (int) $v->stock_qty, $key, "«{$names[$key]}» له {$v->stock_qty} قطعة رجعت من طلب قديم، وانكتبت في خانته. راجع الكمية ثم احفظ.");
                }
                if ($seen !== null && (int) $v->stock_qty !== (int) $seen) {
                    self::changed($names[$key], (int) $v->stock_qty, $key);
                }
                $set['stock_qty'] = $qty;
            }
            DB::table('product_variants')->where('id', $v->id)->update($set);
            Inventory::compareVariant($v, (int) $v->id, 'dashboard', 'dashboard');
        }
        DB::table('products')->where('id', $pid)->update(['options' => json_encode(['base' => $base, 'groups' => $groups], JSON_UNESCAPED_UNICODE)]);
    }

    /** إيقاف الخيارات: يرجع منتجاً عادياً بخيار واحد (أول صف)، والباقي يتوقف بكمية صفر. يُستدعى قبل حفظ الخيار الأساسي */
    public static function off(int $pid): void
    {
        $all = DB::table('product_variants')->where('product_id', $pid)->orderBy('id')->lockForUpdate()->get();
        $ext = External::is($pid);
        foreach ($all->slice(1) as $v) {
            $v->is_active && self::stop($v, $ext, self::MERGED);
        }
        if ($main = $all->first()) {
            DB::table('product_variants')->where('id', $main->id)->update(['name_ar' => null, 'option1' => null, 'option2' => null, 'option_key' => null, 'is_active' => true, 'sort_order' => 0]);
        }
        DB::table('products')->where('id', $pid)->update(['options' => null]);
        Has::column('product_images', 'option_value') && DB::table('product_images')->where('product_id', $pid)->update(['option_value' => null]);
    }

    /** مجموع كميات المنتج المفعّلة */
    public static function total(int $pid, bool $lock = false): int
    {
        $sum = (int) DB::table('product_variants')->where('product_id', $pid)->where('is_active', true)->when($lock, fn ($q) => $q->lockForUpdate())->get(['stock_qty'])->sum('stock_qty');

        return External::is($pid) ? min($sum, External::STOCK) : $sum;
    }

    /** خيار عليه حجز مسبق لم تصل بضاعته لا يُحذف: كميته ما كانت راح تنخصم عند وصولها */
    private static function free(object $v): void
    {
        if (Has::column('order_items', 'preorder') && DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->where('i.variant_id', $v->id)->where('i.preorder', true)->whereIn('o.status', Preorders::OPEN)->exists()) {
            throw ValidationException::withMessages(['option_set' => "«{$v->name_ar}» عليه طلب حجز مسبق لم تصل بضاعته. أكمل الطلب أو ألغه قبل حذف الخيار."]);
        }
    }

    private static function stop(object $v, bool $ext, string $why = 'حذف خيار من المنتج'): void
    {
        DB::table('product_variants')->where('id', $v->id)->update(['is_active' => false, 'stock_qty' => 0, 'option_key' => null, 'option1' => null, 'option2' => null, 'updated_at' => now()]);
        if (! $ext && (int) $v->stock_qty !== 0) {
            Inventory::log((int) $v->id, -(int) $v->stock_qty, 'dashboard', null, null, $why.($v->name_ar ? ': '.$v->name_ar : ''));
        }
    }

    private static function changed(string $name, int $now, string $key, ?string $m = null): never
    {
        $m ??= "كمية «{$name}» تغيّرت إلى {$now} (بيع أو طلب بعد فتح النافذة). راجع الكمية ثم احفظ.";
        throw new HttpResponseException(response()->json(['error' => ['message' => $m, 'code' => 'option_stock_changed', 'key' => $key, 'stock' => $now, 'fields' => ['option_set' => [$m]]]], 409));
    }
}
