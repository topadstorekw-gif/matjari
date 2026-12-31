<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * «منتج الأسبوع» في رئيسية تطبيق الجوال: منتج يختاره المالك من اللوحة ← بطاقة كبيرة بعدّاد حتى نهاية العرض.
 * Settings app_week {enabled, product_id, title, note, ends_at (UTC), timer (false = بدون عدّاد ولا نهاية)}. السعر = سعر المنتج الحالي (والسعر قبل الخصم إن وُجد).
 * /api/home ← product_week (null إذا موقف، أو انتهى الوقت، أو كل المنتجات مخفية/محذوفة).
 * أكثر من منتج: product_ids بالترتيب ← products[] (الظاهرة فقط)، و product = أولها للنسخ القديمة من التطبيق (حتى 0.11.53).
 */
class ProductWeek
{
    public static function cfg(): array
    {
        return app(Settings::class)->get('app_week');
    }

    public const MAX = 10;

    /** شكل البطاقة (نفس القيمة للمتجر والتطبيق من 1.0.6): classic الأصلي، hero البطاقة الصفراء الكبيرة */
    public const STYLES = ['classic', 'hero'];

    /** التغيير التلقائي للشكل الأصفر: أقل وأكثر ثواني */
    public const SECONDS = [2, 30];

    /** كل كم ثانية تتغير البطاقة (0 = التغيير التلقائي موقّف) */
    public static function autoplay(array $c): int
    {
        return ($c['auto'] ?? true) === false ? 0 : max(self::SECONDS[0], min(self::SECONDS[1], (int) ($c['seconds'] ?? 3)));
    }

    public static function style(?array $c = null): string
    {
        $s = ($c ?? self::cfg())['style'] ?? null;

        return in_array($s, self::STYLES, true) ? $s : 'classic';
    }

    /** المنتجات المختارة بالترتيب (product_ids، أو product_id القديم) */
    public static function ids(array $c): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($c['product_ids'] ?? [])))));
        if (! $ids && ! empty($c['product_id'])) {
            $ids = [(int) $c['product_id']];
        }

        return array_slice($ids, 0, self::MAX);
    }

    /** المنتجات الظاهرة فقط بنفس الترتيب (استعلامان لكل المنتجات معاً بدل استعلامين لكل منتج) */
    public static function products(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (! $ids) {
            return [];
        }
        $rows = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->whereIn('p.id', array_unique($ids))->where('p.is_visible', true)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', Catalog::preorderCol(), \App\Services\ProductOptions::col(), 'v.price', 'v.compare_at_price', 'v.stock_qty'])->keyBy('id');
        if ($rows->isEmpty()) {
            return [];
        }
        // أول صورة لكل منتج (نفس الترتيب: sort_order ثم id)
        $imgs = DB::table('product_images')->whereIn('product_id', $rows->keys()->all())->orderBy('sort_order')->orderBy('id')
            ->get(['product_id', 'url', 'alt_ar'])->groupBy('product_id');
        $out = [];
        foreach ($ids as $id) {
            if ($p = $rows[$id] ?? null) {
                $out[] = self::row($p, ($imgs[$id] ?? collect())->first());
            }
        }

        return $out;
    }

    public static function product(int $id): ?array
    {
        return self::products([$id])[0] ?? null;
    }

    private static function row(object $p, ?object $img): array
    {
        return [
            'id' => $p->id, 'slug' => $p->slug, 'name' => $p->name_ar, 'name_en' => $p->name_en,
            'price' => (float) $p->price, 'old' => $p->compare_at_price !== null && (float) $p->compare_at_price > (float) $p->price ? (float) $p->compare_at_price : null,
            'stock' => (int) $p->stock_qty, 'preorder' => (bool) $p->preorder, 'options' => (bool) $p->has_options, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $p->name_ar),
        ];
    }

    public static function publicData(?array $c = null): ?array
    {
        $c ??= self::cfg();
        $ids = self::ids($c);
        if (empty($c['enabled']) || ! $ids) {
            return null;
        }
        // عدّاد الوقت موقّف: بدون نهاية ولا عدّاد (ends_at يبقى محفوظاً للتشغيل مرة ثانية)
        $ends = ($c['timer'] ?? true) !== false && ! empty($c['ends_at']) ? CarbonImmutable::parse($c['ends_at']) : null;
        if ($ends && $ends->isPast()) {
            return null;
        }
        $list = self::products($ids);

        return $list ? [
            'title' => (string) ($c['title'] ?: 'منتج الأسبوع'),
            'note' => (string) ($c['note'] ?? ''),
            'style' => self::style($c),
            'autoplay' => self::autoplay($c),
            'ends_at' => $ends?->toIso8601String(),
            'product' => $list[0],
            'products' => $list,
        ] : null;
    }

    /** للوحة: الإعداد + المنتج المختار + هل يظهر الآن */
    public static function admin(): array
    {
        $c = self::cfg();

        // كل المختارة بالترتيب؛ المخفي في المتجر يظهر بعلامة hidden (لا يظهر في التطبيق)
        $list = [];
        $ids = self::ids($c);
        $shown = collect(self::products($ids))->keyBy('id');
        $rest = array_diff($ids, $shown->keys()->all());
        $hidden = $rest ? DB::table('products')->whereIn('id', $rest)->get(['id', 'name_ar'])->keyBy('id') : collect();
        foreach ($ids as $id) {
            if ($p = $shown[$id] ?? null) {
                $list[] = $p;
            } elseif ($row = $hidden[$id] ?? null) {
                $list[] = ['id' => $row->id, 'name' => $row->name_ar, 'price' => null, 'old' => null, 'image' => null, 'hidden' => true];
            }
        }

        return ['product_ids' => array_column($list, 'id'), 'style' => self::style($c)] + $c + [
            'product' => $list[0] ?? null,
            'products' => $list,
            'live' => self::publicData() !== null,
        ];
    }

    /** رئيسية المتجر: نفس بطاقة التطبيق تحت السلايدر (من نفس الإعداد؛ '' إذا موقف/انتهى) */
    public static function html(?array $d = null): string
    {
        $d ??= self::publicData();
        if (! $d) {
            return '';
        }
        if (($d['style'] ?? 'classic') === 'hero') {
            return self::heroHtml($d);
        }
        $list = $d['products'];
        $n = count($list);
        $fmt = fn ($v) => number_format((float) $v, 3, '.', '').' د.ك';
        $items = '';
        foreach ($list as $i => $p) {
            $href = '/p/'.rawurlencode((string) $p['slug']);
            $src = ($p['thumb'] ?? null) ?: $p['image'];   // الصورة صغيرة في البطاقة ← النسخة 400px إن وجدت
            $img = $src ? (preg_match('#^https?://#', $src) ? $src : '/'.ltrim($src, '/')) : '';
            $off = $p['old'] ? (int) round((1 - $p['price'] / $p['old']) * 100) : 0;
            $items .= '<div class="pw-item" role="group" aria-roledescription="منتج" aria-label="'.($i + 1).' من '.$n.'">'
                .'<a class="pw-img" href="'.e($href).'" tabindex="-1" aria-hidden="true">'
                .($img ? '<img src="'.e($img).'" alt="" loading="'.($i ? 'lazy' : 'eager').'" decoding="async" draggable="false">' : '')
                .Catalog::newBadge((int) $p['id']).($off > 0 ? '<span class="pw-off">خصم '.$off.'%</span>' : '').'</a>'
                .'<div class="pw-tx"><a class="pw-name" href="'.e($href).'">'.e($p['name']).'</a>'
                .($d['note'] !== '' ? '<p class="pw-note">'.e($d['note']).'</p>' : '')
                .'<div class="pw-pr"><b'.($p['old'] ? ' class="pw-sale"' : '').'>'.$fmt($p['price']).'</b>'.($p['old'] ? '<s>'.$fmt($p['old']).'</s>' : '').'</div>'
                .'<a class="pw-btn" href="'.e($href).'">تسوّق الآن<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6"/></svg></a></div></div>';
        }
        $multi = $n > 1;
        $nav = $multi
            ? '<button type="button" class="pw-ar pw-prev" aria-label="المنتج السابق"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>'
              .'<button type="button" class="pw-ar pw-next" aria-label="المنتج التالي"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></button>'
            : '';
        $dots = $multi
            ? '<div class="pw-dots" role="group" aria-label="اختيار المنتج">'.implode('', array_map(fn ($i) => '<button type="button" aria-label="المنتج '.($i + 1).'"'.($i === 0 ? ' aria-current="true"' : '').'></button>', range(0, $n - 1))).'</div>'
            : '';
        $timer = $d['ends_at']
            ? '<span class="pw-cd" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9.5 2.5h5"/></svg><span class="pw-days"></span><span class="pw-t" dir="ltr"></span></span>'
            : '';

        return '<section class="pw'.($multi ? ' pw-multi' : '').'" id="productWeek" aria-labelledby="pwTitle"'.($d['ends_at'] ? ' data-ends="'.e($d['ends_at']).'"' : '').'>'
            .'<div class="pw-card"><div class="pw-bar"><span class="pw-star" aria-hidden="true">⭐</span><h2 id="pwTitle">'.e($d['title']).'</h2>'.$timer.'</div>'
            .'<div class="pw-body"><div class="pw-track">'.$items.'</div>'.$nav.'</div></div>'.$dots.'</section>';
    }

    /** الاسم العربي بدون تكرار الاسم الإنجليزي الطويل في آخره (رقم الموديل القصير يبقى) — نفس التطبيق و home.js */
    private static function shortName(string $name): string
    {
        $name = trim($name);

        return preg_match('/\s+[A-Za-z][A-Za-z0-9 .\-–&,]{19,}$/u', $name, $m) && mb_strlen($name) - mb_strlen($m[0]) >= 10
            ? mb_substr($name, 0, mb_strlen($name) - mb_strlen($m[0])) : $name;
    }

    /** شكل hero: بطاقة صفراء كبيرة لكل منتج (الشكل .pwh-* آخر css/style.css، والعدّاد والتقليب من js/product-week.js) */
    private static function heroHtml(array $d): string
    {
        $list = $d['products'];
        $n = count($list);
        $timer = $d['ends_at']
            ? '<span class="pw-cd pwh-cd" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9.5 2.5h5"/></svg><span class="pw-days"></span><span class="pw-t" dir="ltr"></span></span>'
            : '';
        $items = '';
        foreach ($list as $i => $p) {
            $src = $p['image'] ?: ($p['thumb'] ?? null);
            $img = $src ? (preg_match('#^https?://#', $src) ? $src : '/'.ltrim($src, '/')) : '';
            $off = $p['old'] ? (int) round((1 - $p['price'] / $p['old']) * 100) : 0;
            [$whole, $fils] = explode('.', number_format((float) $p['price'], 3, '.', ''));
            $pill = $i ? '<span class="pwh-pill" aria-hidden="true">'.e($d['title']).'</span>' : '<h2 class="pwh-pill" id="pwTitle">'.e($d['title']).'</h2>';
            $items .= '<div class="pwh-item"'.($n > 1 ? ' role="group" aria-roledescription="منتج" aria-label="'.($i + 1).' من '.$n.'"' : '').'><div class="pwh-card">'
                .'<i class="pwh-disc" aria-hidden="true"></i>'
                .($img ? '<span class="pwh-pic"><img src="'.e($img).'" alt="" loading="'.($i ? 'lazy' : 'eager').'" decoding="async" draggable="false"></span>' : '')
                .Catalog::newBadge((int) $p['id'])
                .'<div class="pwh-tx"><div class="pwh-tags">'.$pill.($off > 0 ? '<span class="pwh-off">خصم '.$off.'%</span>' : '').'</div>'
                .'<p class="pwh-name">'.e(self::shortName($p['name'])).'</p>'
                .($d['note'] !== '' ? '<p class="pwh-note">'.e($d['note']).'</p>' : '')
                .'<div class="pw-pr pwh-pr">'.($p['old'] ? '<s>'.number_format((float) $p['old'], 3, '.', '').' د.ك</s>' : '')
                .'<b><bdi dir="ltr">'.$whole.'<small>.'.$fils.'</small></bdi> <em>د.ك</em></b></div>'
                .'<a class="pwh-btn" href="'.e('/p/'.rawurlencode((string) $p['slug'])).'" aria-label="تسوّق الآن: '.e($p['name']).'" draggable="false">تسوّق الآن<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6"/></svg></a></div>'
                .$timer.'</div></div>';
        }
        $nav = $n > 1
            ? '<button type="button" class="pwh-ar pw-prev" aria-label="المنتج السابق"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>'
              .'<button type="button" class="pwh-ar pw-next" aria-label="المنتج التالي"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></button>'
            : '';
        $dots = $n > 1
            ? '<div class="pwh-dots" role="group" aria-label="اختيار المنتج">'.implode('', array_map(fn ($i) => '<button type="button" aria-label="المنتج '.($i + 1).'"'.($i === 0 ? ' aria-current="true"' : '').'></button>', range(0, $n - 1))).'</div>'
            : '';

        return '<section class="pw pw-hero pwh pwh-n'.min($n, 4).'" id="productWeek" aria-labelledby="pwTitle"'.($n > 1 ? ' data-autoplay="'.(int) ($d['autoplay'] ?? 0).'"' : '').($d['ends_at'] ? ' data-ends="'.e($d['ends_at']).'"' : '').'>'
            .'<div class="pwh-body"><div class="pwh-track">'.$items.'</div>'.$nav.'</div>'.$dots.'</section>';
    }
}
