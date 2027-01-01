<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** واجهة المتجر: أقسام الصفحة الرئيسية وترتيبها، ومنتجات كل قسم */
class HomeSectionController extends Controller
{
    public const CACHE_KEY = 'home.data';
    /** بوكس العروض: لون الخلفية الافتراضي (برتقالي) */
    public const DEALS_BG = '#ec6b2c';
    /** بطاقات الأقسام: الأشكال المتاحة (classic = التصميم الأصلي) */
    public const CARD_STYLES = ['classic', 'soft', 'circles', 'dark', 'pastel', 'feature', 'tiles', 'strip', 'strip-photo', 'strip-color', 'strip-box'];
    /** الصندوق الخارجي لشريط الأقسام (config.box): classic الأبيض الأصلي، plain بدون صندوق، round بطاقة مدوّرة، tint بلون هادئ، bar العنوان في شريط */
    public const STRIP_BOXES = ['classic', 'plain', 'round', 'tint', 'bar', 'wide'];
    /** شريط الأقسام (strip*): العنوان الافتراضي فوق الشريط، والفارغ = بدون عنوان */
    public const STRIP_HEAD = 'تسوّق حسب القسم';
    /** أقسام المنتجات: أشكال بطاقة المنتج (classic = التصميم الأصلي) */
    public const PRODUCT_STYLES = ['classic', 'clean', 'circle', 'fab', 'dark', 'tag', 'band', 'row', 'tall', 'shelf', 'mini',
        'polaroid', 'ovbtn', 'orange', 'navy', 'top', 'price', 'overlay', 'sticker', 'pastel', 'line'];

    /**
     * طريقة عرض قسم المنتجات (home_sections.layout): carousel متحرك، grid ثابت، والستة الجديدة
     * featured منتج مميز + شبكة، list قائمة مرقّمة، spot عرض كبير متحرك، circles دوائر، bento فسيفساء، band شريط بعرض الشاشة
     */
    public const LAYOUTS = ['carousel', 'grid', 'featured', 'list', 'spot', 'circles', 'bento', 'band'];

    /** تطبيق الجوال يعرف carousel و grid فقط: الطرق الجديدة تُرسل له كأقرب واحدة منهما (والطريقة الحقيقية في view) */
    public const APP_LAYOUT = ['featured' => 'grid', 'list' => 'grid', 'bento' => 'grid', 'spot' => 'carousel', 'circles' => 'carousel', 'band' => 'carousel'];

    /** عدد المنتجات الافتراضي عند إضافة القسم للرئيسية من نموذج القسم */
    public const LAYOUT_LIMITS = ['grid' => 8, 'featured' => 7, 'list' => 6, 'spot' => 6, 'bento' => 6];

    /** طريقة عرض منتجات «تبويبات الأقسام» (config.view)؛ grid = الشكل الأصلي، وهو الباقي للتبويبات المحفوظة قبل هذا الخيار */
    public const TAB_VIEWS = ['carousel', 'grid', 'featured', 'list', 'spot'];

    /** شكل شريط أسماء الأقسام في التبويبات (config.bar): pills كبسولات (الأصلي)، photos صور دائرية، line خط تحت المختار، folder شريط كحلي وتبويب متصل */
    public const TAB_BARS = ['pills', 'photos', 'line', 'folder'];

    /** أي منتجات تظهر أولاً في القسم والتبويبات (config.sort)؛ new = الترتيب الأصلي. مصدر «أحدث المنتجات» و«الأكثر مبيعاً» له ترتيبه */
    public const SORTS = ['new', 'old', 'price_desc', 'price_asc', 'best'];

    /** عرض القسم في الجوال والتابلت (config.width): box = بمسافة يمين ويسار (الأصلي)، full = من طرف الشاشة لطرفها */
    public const WIDTHS = ['box', 'full'];

    public const SOURCES = ['category' => 'من قسم', 'latest' => 'أحدث المنتجات', 'best' => 'الأكثر مبيعاً (من الطلبات)', 'sale' => 'المنتجات المخفّضة', 'featured' => 'المنتجات المميزة'];

    /** GET /api/home — الصفحة الرئيسية للمتجر بالترتيب، مع منتجات كل قسم */
    public static function publicData(): array
    {
        if (! \App\Support\Has::table('home_sections')) {
            return ['sections' => null];   // قبل تحديث قاعدة البيانات: المتجر يعرض التصميم الحالي
        }

        return Cache::remember(self::CACHE_KEY, 300, function () {
            $out = [];
            $sections = DB::table('home_sections')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
            $active = DB::table('categories')->where('is_active', true)->pluck('name_ar', 'id');
            $slugs = DB::table('categories')->where('is_active', true)->pluck('slug', 'id');
            $weekAt = null;
            foreach ($sections as $s) {
                $full = self::width($s) === 'full' ? ['width' => 'full'] : [];   // box لا يُرسل: الرد كما هو للأقسام الحالية
                if ($s->type === 'week') {
                    // «منتج الأسبوع»: مكانه فقط (عدد الأقسام قبله)، ولا يدخل القائمة حتى لا تتغير الأقسام في التطبيق
                    $weekAt = count($out);
                    continue;
                }
                if ($s->type === 'categories') {
                    $out[] = ['type' => 'categories', 'title' => $s->title, 'style' => self::cardStyle($s), 'cards' => self::cards($s)] + (self::isStrip(self::cardStyle($s)) ? ['head' => self::stripHead($s), 'view' => self::stripView($s), 'box' => self::stripBox($s)] : []) + (self::cardStyle($s) === 'strip-box' ? ['rows' => self::stripRows($s)] : []) + $full;
                    continue;
                }
                if ($s->type === 'deals') {
                    // بوكس العروض: المنتجات المخفّضة تلقائياً بخلفية ملوّنة
                    if ($products = self::products($s)) {
                        $out[] = ['type' => 'deals', 'id' => $s->id, 'title' => $s->title, 'bg' => self::dealsBg($s),
                            'link' => $s->show_link ? '/deals' : null, 'products' => $products] + $full;
                    }
                    continue;
                }
                if ($s->type === 'bundle') {
                    // «كمّل جهازك»: جهاز وكمالياته بسعر خاص (App\Services\Bundles)
                    if ($b = \App\Services\Bundles::publicData($s)) {
                        $out[] = $b + $full;
                    }
                    continue;
                }
                if ($s->type === 'tabs') {
                    // تبويبات الأقسام: تبويب لكل قسم ومنتجاته (القسم الفارغ أو المخفي لا يظهر)
                    if ($tabs = self::tabs($s, $active, $slugs)) {
                        $out[] = ['type' => 'tabs', 'id' => $s->id, 'title' => (string) $s->title, 'view' => self::tabsView($s), 'style' => self::productStyle($s), 'bar' => self::tabsBar($s), 'tabs' => $tabs] + $full;
                    }
                    continue;
                }
                if ($s->type !== 'products') {
                    $out[] = ['type' => $s->type, 'title' => $s->title] + ($s->type === 'brands' ? ['style' => BrandController::homeStyle()] + $full : []);
                    continue;
                }
                $cats = array_values(array_filter(self::catIds($s), fn ($id) => isset($active[$id])));
                if ($s->source === 'category' && ! $cats) {
                    continue;   // كل أقسامه مخفية أو محذوفة
                }
                $products = self::products($s);
                if (! $products) {
                    continue;   // لا نعرض قسماً فارغاً
                }
                $out[] = [
                    'type' => 'products', 'id' => $s->id, 'title' => $s->title ?: ($active[$cats[0]] ?? ''),
                    'layout' => self::APP_LAYOUT[$s->layout] ?? $s->layout, 'view' => $s->layout,
                    'style' => self::productStyle($s),
                    // «عرض الكل» لقسم واحد فقط: يفتح صفحة القسم
                    'link' => $s->show_link && $s->source === 'category' && count($cats) === 1 ? '/c/'.rawurlencode($slugs[$cats[0]]) : null,
                    'products' => $products,
                ] + $full;
            }

            return ['sections' => $out, 'week_at' => $weekAt];
        });
    }

    /**
     * بطاقات الأقسام للمتجر: كل بطاقة لها عنوان وحتى 4 أقسام (صورة واسم)
     * null = لم تُضبط بعد (يبقى تصميم المتجر الحالي)، [] = لا توجد بطاقات ظاهرة
     */
    public static function cards(object $s): ?array
    {
        $cfg = json_decode($s->config ?? 'null', true);
        if (! is_array($cfg) || ! array_key_exists('cards', $cfg)) {
            // لم تُضبط بعد: بطاقات تلقائية من الأقسام الرئيسية وأقسامها الفرعية (من قاعدة البيانات)
            $all = DB::table('categories')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'parent_id', 'name_ar']);
            $cfg = ['cards' => $all->whereNull('parent_id')->take(4)->map(function ($top) use ($all) {
                $kids = $all->where('parent_id', $top->id)->take(4)->pluck('id')->all();

                return ['title' => $top->name_ar, 'category_ids' => $kids ?: [$top->id]];
            })->values()->all()];
        }
        $ids = collect($cfg['cards'])->pluck('category_ids')->flatten()->unique()->all();
        $cats = DB::table('categories as c')->leftJoin('media as m', 'm.id', '=', 'c.media_id')
            ->whereIn('c.id', $ids ?: [0])->where('c.is_active', true)
            ->get(['c.id', 'c.slug', 'c.name_ar', 'c.image_url', 'm.alt'])->keyBy('id');
        $out = [];
        foreach ($cfg['cards'] as $card) {
            $items = [];
            foreach ($card['category_ids'] ?? [] as $id) {
                if ($c = $cats[$id] ?? null) {
                    // sub = الجملة تحت اسم القسم (شكل «بطاقات عريضة» tiles فقط)
                    $items[] = ['id' => $c->id, 'name' => $c->name_ar, 'image' => $c->image_url, 'thumb' => \App\Services\Catalog::thumb($c->image_url), 'alt' => $c->alt ?: $c->name_ar,
                        'link' => '/c/'.rawurlencode($c->slug), 'sub' => (string) ($card['subs'][$id] ?? '')];
                }
            }
            if ($items) {
                // «عرض المزيد»: قسم واحد ← صفحته، أكثر من قسم ← كل منتجات أقسام البطاقة معاً
                $link = count($items) > 1 && isset($s->id) ? "/h/{$s->id}/".count($out) : $items[0]['link'];
                $out[] = ['title' => $card['title'], 'items' => $items, 'link' => $link];
            }
        }

        return $out;
    }

    /** التبويبات بترتيب الأقسام المختارة: [{id, name, link, image, products}]؛ القسم بدون صورة يأخذ صورة أول منتج */
    public static function tabs(object $s, $names, $slugs): array
    {
        $out = [];
        $images = DB::table('categories')->whereIn('id', self::catIds($s))->pluck('image_url', 'id');
        foreach (self::catIds($s) as $id) {
            if (isset($names[$id]) && ($products = self::products((object) ['type' => 'tabs', 'source' => 'category', 'category_ids' => json_encode([$id]), 'category_id' => $id, 'item_limit' => $s->item_limit, 'config' => json_encode(['sort' => self::sort($s)])]))) {
                $out[] = ['id' => $id, 'name' => $names[$id], 'link' => $s->show_link ? '/c/'.rawurlencode($slugs[$id]) : null,
                    'image' => \App\Services\Catalog::thumb($images[$id] ?? null) ?: (($images[$id] ?? null) ?: ($products[0]['thumb'] ?: $products[0]['image'])), 'products' => $products];
            }
        }

        return $out;
    }

    /** أقسام البلوك: category_ids، أو category_id للبلوكات القديمة */
    public static function catIds(object $s): array
    {
        $ids = json_decode($s->category_ids ?? 'null', true);
        if (! is_array($ids) || ! $ids) {
            $ids = $s->category_id ? [(int) $s->category_id] : [];
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** عرض القسم في الجوال والتابلت (config.width) */
    public static function width(object $s): string
    {
        return (json_decode($s->config ?? 'null', true)['width'] ?? null) === 'full' ? 'full' : 'box';
    }

    /** يضيف width المرسل إلى config؛ بدون width يبقى عرض القسم السابق (أو box للجديد) */
    private function withWidth(Request $request, array $row, ?object $s = null): array
    {
        $w = $request->validate(['width' => ['nullable', Rule::in(self::WIDTHS)]], ['width.in' => 'عرض القسم غير معروف.'])['width'] ?? ($s ? self::width($s) : 'box');
        $cfg = json_decode($row['config'] ?? 'null', true) ?: [];
        if ($w === 'full') {
            $cfg['width'] = 'full';
        } elseif (isset($cfg['width'])) {
            unset($cfg['width']);
        } else {
            return $row;
        }

        return ['config' => $cfg ? json_encode($cfg, JSON_UNESCAPED_UNICODE) : null] + $row;
    }

    /** شكل بطاقات الأقسام لهذا البلوك (config.style) */
    public static function cardStyle(object $s): string
    {
        $st = json_decode($s->config ?? 'null', true)['style'] ?? null;

        return in_array($st, self::CARD_STYLES, true) ? $st : 'classic';
    }

    /** «شريط الأقسام»: كل أقسام البلوك في صف واحد يُسحب يمين ويسار (بلوك مستقل لا يُدمج مع غيره) */
    public static function isStrip(string $style): bool
    {
        return str_starts_with($style, 'strip');
    }

    /** العنوان فوق شريط الأقسام (config.head) */
    public static function stripHead(object $s): string
    {
        return (string) (json_decode($s->config ?? 'null', true)['head'] ?? self::STRIP_HEAD);
    }

    /** حركة شريط الأقسام (config.view): scroll متحرك يُسحب، grid ثابت (شبكة 3 في السطر على الجوال) */
    public static function stripView(object $s): string
    {
        return (json_decode($s->config ?? 'null', true)['view'] ?? null) === 'grid' ? 'grid' : 'scroll';
    }

    /** عدد صفوف «مربعات صغيرة» (strip-box، config.rows): 1–4، و0 = كل الأقسام (للثابت فقط) */
    public static function stripRows(object $s): int
    {
        $n = (int) (json_decode($s->config ?? 'null', true)['rows'] ?? 2);

        return $n >= 1 && $n <= 4 ? $n : ($n === 0 && self::stripView($s) === 'grid' ? 0 : 2);
    }

    /**
     * «مربعات صغيرة»: قياسات الشبكة للمتصفح (نفسها في home.js boxLay): c أعمدة الصفوف المطلوبة، و t/d أعمدة الثابت على الآيباد والكمبيوتر
     * (تقل حتى تمتلئ الصفوف). أكبر من الصفوف المطلوبة يختفي بكلاس لكل مقاس: x3 x4 x6 x8 x11 = عدد الأعمدة.
     */
    public static function boxLay(int $count, int $rows, bool $grid): array
    {
        $c = $rows ? (int) ceil($count / $rows) : $count;
        $t = min(8, max(6, $c));
        $d = min(11, max(8, $c));

        return ['style' => '--r:'.($rows ?: 1).";--c:$c;--t:$t;--d:$d",
            'hide' => fn (int $i) => $grid && $rows ? implode('', array_map(fn ($n, $k) => $i >= $rows * $n ? " x$k" : '', [3, 4, 6, $t, $d], [3, 4, 6, 8, 11])) : '',
            'dots' => $grid ? '' : implode('', array_map(fn ($n) => $c > $n ? " d$n" : '', [3, 6, 8, 11]))];
    }

    /** شكل الصندوق الخارجي لشريط الأقسام */
    public static function stripBox(object $s): string
    {
        $b = json_decode($s->config ?? 'null', true)['box'] ?? null;

        $b = in_array($b, self::STRIP_BOXES, true) ? $b : 'classic';

        // «مربعات صغيرة» تصميمها بطاقة مدوّرة: بدون اختيار (أو «الحالي» من شكل سابق) = round، في المتجر والتطبيق
        // wide = نفس البطاقة من طرف الشاشة لطرفها، لـ«مربعات صغيرة» فقط (باقي الأشكال لها Box/Full)
        $sq = self::cardStyle($s) === 'strip-box';

        return $b === 'classic' && $sq ? 'round' : ($b === 'wide' && ! $sq ? 'classic' : $b);
    }

    /** شكل بطاقات المنتجات لقسم منتجات أو تبويبات أقسام (config.style) */
    public static function productStyle(object $s): string
    {
        $st = json_decode($s->config ?? 'null', true)['style'] ?? null;

        return in_array($st, self::PRODUCT_STYLES, true) ? $st : 'classic';
    }

    /** طريقة عرض منتجات التبويبات (config.view وليس عمود layout: التبويبات القديمة محفوظ فيه carousel وهي معروضة شبكة) */
    public static function tabsView(object $s): string
    {
        $v = json_decode($s->config ?? 'null', true)['view'] ?? null;

        return in_array($v, self::TAB_VIEWS, true) ? $v : 'grid';
    }

    /** شكل شريط أسماء الأقسام في التبويبات (config.bar) */
    public static function tabsBar(object $s): string
    {
        $b = json_decode($s->config ?? 'null', true)['bar'] ?? null;

        return in_array($b, self::TAB_BARS, true) ? $b : 'pills';
    }

    /** ترتيب المنتجات داخل القسم (config.sort) */
    public static function sort(object $s): string
    {
        $v = json_decode($s->config ?? 'null', true)['sort'] ?? null;

        return in_array($v, self::SORTS, true) && ! (($s->type ?? null) === 'products' && in_array($s->source, ['latest', 'best'], true)) ? $v : 'new';
    }

    /** لون خلفية بوكس العروض (#rrggbb) */
    public static function dealsBg(object $s): string
    {
        $bg = json_decode($s->config ?? 'null', true)['bg'] ?? null;

        return is_string($bg) && preg_match('/^#[0-9a-f]{6}$/i', $bg) ? strtolower($bg) : self::DEALS_BG;
    }

    /** منتجات قسم: الظاهرة فقط، مع السعر والمخزون والصورة الأولى */
    public static function products(object $s): array
    {
        $deals = ($s->type ?? null) === 'deals';
        if ($s->source === 'best') {
            $limit = max(1, min(24, (int) $s->item_limit));

            return \App\Services\ProductBlocks::cards(\App\Services\ProductBlocks::bestSellers($limit));
        }
        $q = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->where('p.is_visible', true);

        if ($s->source === 'category') {
            // القسم وكل أقسامه الفرعية
            $ids = DB::table('categories')->whereIn('id', self::catIds($s))->where('is_active', true)->pluck('id')->all();
            for ($level = $ids, $i = 0; $level && $i < 6; $i++) {
                $level = DB::table('categories')->whereIn('parent_id', $level)->where('is_active', true)->pluck('id')->all();
                $ids = array_merge($ids, $level);
            }
            $q->where(fn ($w) => $w->whereIn('p.category_id', $ids)
                ->orWhereExists(fn ($e) => $e->from('category_product')->whereColumn('product_id', 'p.id')->whereIn('category_id', $ids)));
        }
        if ($s->source === 'sale' || $deals) {
            $q->whereNotNull('v.compare_at_price')->whereColumn('v.compare_at_price', '>', 'v.price');
        }
        if ($deals) {
            $q->orderByRaw('v.stock_qty = 0')->orderByRaw('(v.compare_at_price - v.price) / v.compare_at_price DESC');   // المتوفر ثم الخصم الأكبر
        }
        if ($s->source === 'featured') {
            $q->where('p.is_featured', true);
        }
        $q->orderByRaw('v.stock_qty = 0');   // النافد آخر القسم دائماً
        match ($deals ? 'new' : self::sort($s)) {
            'old' => $q->orderBy('p.created_at')->orderBy('p.id'),
            'price_desc' => $q->orderByDesc('v.price'),
            'price_asc' => $q->orderBy('v.price'),
            'best' => $q->leftJoinSub(\App\Services\ProductBlocks::soldQuery(), 'sold', 'sold.product_id', '=', 'p.id')->orderByRaw('COALESCE(sold.qty, 0) DESC'),
            default => null,
        };
        $rows = $q->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->limit(max(1, min(24, (int) $s->item_limit)))
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.name_en', \App\Services\Catalog::preorderCol(), \App\Services\ProductOptions::col(), 'v.price', 'v.compare_at_price', 'v.stock_qty']);
        $images = DB::table('product_images')->whereIn('product_id', $rows->pluck('id'))->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');

        return \App\Services\ProductOptions::withColors($rows->map(function ($r) use ($images) {
            $img = ($images[$r->id] ?? collect())->first();

            return [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                'stock' => (int) $r->stock_qty, 'preorder' => (bool) $r->preorder, 'options' => (bool) $r->has_options, 'name_en' => $r->name_en, 'image' => $img->url ?? null, 'thumb' => \App\Services\Catalog::thumb($img->url ?? null), 'alt' => \App\Services\Catalog::alt($img->alt_ar ?? null, $r->name_ar),
                'images' => \App\Services\Catalog::gallery($images[$r->id] ?? null), 'images_thumb' => \App\Services\Catalog::galleryThumbs($images[$r->id] ?? null),
            ];
        })->all());
    }

    /** GET /api/admin/home-sections */
    public function index(): JsonResponse
    {
        self::ensureWeek();
        $rows = DB::table('home_sections')->orderBy('sort_order')->orderBy('id')->get();

        return response()->json([
            'sections' => $rows->map(fn ($s) => $this->present($s)),
            'sources' => self::SOURCES,
        ]);
    }

    /**
     * «منتج الأسبوع» في قائمة الأقسام: صف type=week للترتيب فقط (المنتجات والشكل في Settings app_week).
     * يُنشأ أول الصفحة = مكانه قبل هذا الخيار (تحت السلايدر)، فلا يتغير شيء حتى ينقله المالك.
     */
    private static function ensureWeek(): void
    {
        if (DB::table('home_sections')->where('type', 'week')->exists()) {
            return;
        }
        DB::transaction(function () {
            $rows = DB::table('home_sections')->lockForUpdate()->get(['id', 'type', 'sort_order']);
            if ($rows->contains('type', 'week')) {
                return;
            }
            DB::table('home_sections')->insert(['type' => 'week', 'title' => 'منتج الأسبوع', 'sort_order' => (int) $rows->min('sort_order') - 1, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** POST /api/admin/home-sections — قسم منتجات جديد */
    public function store(Request $request): JsonResponse
    {
        // بلوك بطاقات أقسام جديد (يمكن تكراره في أكثر من مكان بالصفحة)
        if ($request->input('type') === 'categories') {
            $title = $request->validate(['title' => ['nullable', 'string', 'max:120']])['title'] ?? null;
            $id = DB::table('home_sections')->insertGetId([
                'type' => 'categories', 'title' => $title ?: 'بطاقات الأقسام', 'config' => json_encode(['cards' => []]),
                'sort_order' => (int) DB::table('home_sections')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->touch($request, 'home.create', $id);

            return response()->json(['section' => $this->find($id), 'message' => 'تمت إضافة بلوك بطاقات أقسام. أضف البطاقات الآن.'], 201);
        }
        if ($request->input('type') === 'deals') {
            $d = $this->withWidth($request, $this->dealsValidated($request));
            $id = DB::table('home_sections')->insertGetId($d + [
                'type' => 'deals', 'source' => 'sale',
                'sort_order' => (int) DB::table('home_sections')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->touch($request, 'home.create', $id);

            return response()->json(['section' => $this->find($id), 'message' => 'تمت إضافة بوكس العروض إلى الصفحة الرئيسية.'], 201);
        }
        if (in_array($request->input('type'), ['bundle', 'tabs'], true)) {
            $type = $request->input('type');
            $id = DB::table('home_sections')->insertGetId($this->withWidth($request, $type === 'bundle' ? $this->bundleValidated($request) : $this->tabsValidated($request)) + [
                'type' => $type,
                'sort_order' => (int) DB::table('home_sections')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->touch($request, 'home.create', $id);

            return response()->json(['section' => $this->find($id), 'message' => $type === 'bundle' ? 'تمت إضافة قسم «كمّل جهازك» إلى الصفحة الرئيسية.' : 'تمت إضافة تبويبات الأقسام إلى الصفحة الرئيسية.'], 201);
        }
        $d = $this->withWidth($request, $this->validated($request));
        $id = DB::table('home_sections')->insertGetId($d + [
            'type' => 'products',
            'sort_order' => (int) DB::table('home_sections')->max('sort_order') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->touch($request, 'home.create', $id);

        return response()->json(['section' => $this->find($id), 'message' => 'تمت إضافة القسم إلى الصفحة الرئيسية.'], 201);
    }

    /** POST /api/admin/home-sections/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        $s = DB::table('home_sections')->find($id) ?? abort(404, 'القسم غير موجود.');
        if ($s->type === 'products') {
            DB::table('home_sections')->where('id', $id)->update($this->withWidth($request, $this->validated($request, self::productStyle($s), self::sort($s)), $s) + ['updated_at' => now()]);
        } elseif ($s->type === 'deals') {
            DB::table('home_sections')->where('id', $id)->update($this->withWidth($request, $this->dealsValidated($request), $s) + ['updated_at' => now()]);
        } elseif ($s->type === 'bundle' || $s->type === 'tabs') {
            DB::table('home_sections')->where('id', $id)->update($this->withWidth($request, $s->type === 'bundle' ? $this->bundleValidated($request) : $this->tabsValidated($request, self::tabsView($s), self::productStyle($s), self::tabsBar($s), self::sort($s)), $s) + ['updated_at' => now()]);
        } else {
            // البنر والعلامات: العنوان فقط. بطاقات الأقسام: العنوان + البطاقات
            $rules = ['title' => ['nullable', 'string', 'max:120']];
            if ($s->type === 'categories') {
                $rules += [
                    'cards' => ['present', 'array', 'max:8'],
                    'cards.*.title' => ['required', 'string', 'max:60'],
                    'cards.*.category_ids' => ['required', 'array', 'min:1', 'max:4'],
                    'cards.*.category_ids.*' => ['integer', 'exists:categories,id'],
                    // جملة تحت اسم كل قسم لشكل «بطاقات عريضة»: {category_id: نص}
                    'cards.*.subs' => ['sometimes', 'nullable', 'array'],
                    'cards.*.subs.*' => ['nullable', 'string', 'max:60'],
                    'style' => ['nullable', Rule::in(self::CARD_STYLES)],
                    'head' => ['sometimes', 'nullable', 'string', 'max:60'],
                    'view' => ['nullable', Rule::in(['scroll', 'grid'])],
                    'box' => ['nullable', Rule::in(self::STRIP_BOXES)],
                    'rows' => ['nullable', 'integer', 'between:0,4'],
                ];
            }
            $d = $request->validate($rules, [
                'cards.max' => 'الحد الأقصى 8 بطاقات.',
                'cards.*.title.required' => 'اكتب عنوان البطاقة.',
                'cards.*.title.max' => 'عنوان البطاقة طويل جداً (60 حرفاً).',
                'cards.*.category_ids.required' => 'اختر قسماً واحداً على الأقل في كل بطاقة.',
                'cards.*.category_ids.min' => 'اختر قسماً واحداً على الأقل في كل بطاقة.',
                'cards.*.category_ids.max' => 'كل بطاقة تعرض 4 أقسام كحد أقصى.',
                'cards.*.category_ids.*.exists' => 'قسم مختار غير موجود.',
                'cards.*.subs.*.max' => 'الجملة تحت اسم القسم طويلة جداً (60 حرفاً).',
                'style.in' => 'شكل البطاقات غير معروف.',
                'head.max' => 'عنوان الشريط طويل جداً (60 حرفاً).',
            ]);
            $changes = ['title' => ($d['title'] ?? null) ?: $s->title, 'updated_at' => now()];
            if ($s->type === 'categories') {
                $changes['config'] = json_encode(['cards' => array_map(function ($c) {
                    $ids = array_values(array_unique(array_map('intval', $c['category_ids'])));
                    // الجمل لأقسام البطاقة فقط، والفارغة لا تُحفظ
                    $subs = [];
                    foreach ((array) ($c['subs'] ?? []) as $id => $t) {
                        $t = trim((string) $t);
                        if ($t !== '' && in_array((int) $id, $ids, true)) {
                            $subs[(string) (int) $id] = $t;
                        }
                    }

                    return ['title' => trim($c['title']), 'category_ids' => $ids] + ($subs ? ['subs' => $subs] : []);
                }, $d['cards']), 'style' => $d['style'] ?? self::cardStyle($s), 'head' => array_key_exists('head', $d) ? trim((string) $d['head']) : self::stripHead($s), 'view' => $d['view'] ?? self::stripView($s), 'box' => $d['box'] ?? self::stripBox($s), 'rows' => $d['rows'] ?? self::stripRows($s)], JSON_UNESCAPED_UNICODE);
            }
            if (in_array($s->type, ['categories', 'brands'], true)) {
                $changes = $this->withWidth($request, $changes + ['config' => $s->config], $s);
            }
            DB::table('home_sections')->where('id', $id)->update($changes);
        }
        $this->touch($request, 'home.update', $id);

        return response()->json(['section' => $this->find($id), 'message' => 'تم حفظ القسم.']);
    }

    /** PATCH /api/admin/home-sections/{id}/active */
    public function toggle(Request $request, int $id): JsonResponse
    {
        $s = DB::table('home_sections')->find($id) ?? abort(404, 'القسم غير موجود.');
        $on = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        if ($s->type === 'week') {
            // نفس زر «تفعيل منتج الأسبوع» في التطبيق: تحكم وإحصاءات (إعداد واحد للمتجر والتطبيق)
            if ($on && ! \App\Services\ProductWeek::publicData(['enabled' => true] + \App\Services\ProductWeek::cfg())) {
                abort(422, 'اختر المنتجات ووقت النهاية أولاً من «التطبيق: تحكم وإحصاءات» ← منتج الأسبوع.');
            }
            app(\App\Services\Settings::class)->set('app_week', ['enabled' => $on]);
            $this->touch($request, 'home.toggle', $id);

            return response()->json(['section' => $this->find($id), 'message' => $on ? '«منتج الأسبوع» ظاهر في المتجر والتطبيق.' : 'تم إيقاف «منتج الأسبوع» في المتجر والتطبيق.']);
        }
        DB::table('home_sections')->where('id', $id)->update(['is_active' => $on, 'updated_at' => now()]);
        $this->touch($request, 'home.toggle', $id);

        return response()->json(['section' => $this->find($id), 'message' => $on ? 'القسم ظاهر في الصفحة الرئيسية.' : 'تم إخفاء القسم من الصفحة الرئيسية.']);
    }

    /** POST /api/admin/home-sections/{id}/move */
    public function move(Request $request, int $id): JsonResponse
    {
        DB::table('home_sections')->find($id) ?? abort(404, 'القسم غير موجود.');
        $dir = $request->validate(['dir' => ['required', 'in:up,down,top,bottom']])['dir'];
        self::ensureWeek();
        DB::transaction(function () use ($id, $dir) {
            $ids = DB::table('home_sections')->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $i = array_search($id, $ids);
            array_splice($ids, $i, 1);
            $j = match ($dir) { 'up' => max(0, $i - 1), 'down' => min(count($ids), $i + 1), 'top' => 0, 'bottom' => count($ids) };
            array_splice($ids, $j, 0, [$id]);
            foreach ($ids as $order => $sid) {
                DB::table('home_sections')->where('id', $sid)->update(['sort_order' => $order]);
            }
        });
        Cache::forget(self::CACHE_KEY);

        return $this->index();
    }

    /** POST /api/admin/home-sections/reorder — الترتيب الجديد كاملاً (بعد السحب بالماوس) */
    public function reorder(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']])['ids'];
        DB::transaction(function () use ($ids) {
            $all = DB::table('home_sections')->lockForUpdate()->orderBy('sort_order')->orderBy('id')->pluck('id')->all();
            // أي قسم غير موجود في القائمة المرسلة يبقى في آخر الصفحة بترتيبه الحالي
            $order = array_values(array_unique(array_merge(array_values(array_intersect($ids, $all)), $all)));
            foreach ($order as $i => $id) {
                DB::table('home_sections')->where('id', $id)->update(['sort_order' => $i]);
            }
        });
        $this->touch($request, 'home.reorder', (int) $ids[0]);

        return $this->index();
    }

    /** DELETE /api/admin/home-sections/{id} — أقسام المنتجات فقط */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $s = DB::table('home_sections')->find($id) ?? abort(404, 'القسم غير موجود.');
        if (! $this->deletable($s)) {
            abort(422, 'هذا القسم أساسي في الصفحة ولا يمكن حذفه. تستطيع إخفاءه.');
        }
        DB::table('home_sections')->where('id', $id)->delete();
        $this->touch($request, 'home.delete', $id);

        return response()->json(['message' => 'تم حذف القسم من الصفحة الرئيسية.']);
    }

    /** ربط قسم المتجر بالصفحة الرئيسية من نموذج القسم: none أو إحدى LAYOUTS */
    public static function syncCategory(int $categoryId, string $layout, string $name): void
    {
        $existing = self::singleCategoryBlock($categoryId);
        if ($layout === 'none') {
            if ($existing) {
                DB::table('home_sections')->where('id', $existing->id)->delete();
            }
        } elseif ($existing) {
            DB::table('home_sections')->where('id', $existing->id)->update(['layout' => $layout, 'is_active' => true, 'updated_at' => now()]);
        } else {
            // في آخر الصفحة، وقبل العلامات التجارية إذا كانت هي آخر قسم
            // (صف «منتج الأسبوع» للترتيب فقط: لا يُحسب آخر قسم، وإذا كان تحت يبقى تحت)
            $last = DB::table('home_sections')->where('type', '!=', 'week')->orderByDesc('sort_order')->orderByDesc('id')->first();
            $order = $last ? $last->sort_order + ($last->type === 'brands' ? 0 : 1) : 0;
            DB::table('home_sections')->where('sort_order', '>=', $order)
                ->where(fn ($q) => $q->where('type', 'week')->orWhere('id', $last?->type === 'brands' ? $last->id : 0))->increment('sort_order');
            DB::table('home_sections')->insert([
                'type' => 'products', 'title' => $name, 'source' => 'category', 'category_id' => $categoryId, 'category_ids' => json_encode([$categoryId]),
                'layout' => $layout, 'item_limit' => self::LAYOUT_LIMITS[$layout] ?? 12, 'show_link' => true, 'is_active' => true,
                'sort_order' => $order,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    /** البلوك الخاص بقسم واحد (البلوكات التي تجمع أكثر من قسم لا يغيّرها نموذج القسم) */
    public static function singleCategoryBlock(int $categoryId): ?object
    {
        return DB::table('home_sections')->where('type', 'products')->where('source', 'category')->where('category_id', $categoryId)
            ->get()->first(fn ($b) => self::catIds($b) === [$categoryId]);
    }

    /** طريقة عرض كل قسم في الصفحة الرئيسية: [category_id => إحدى LAYOUTS] */
    public static function categoryLayouts(): array
    {
        $out = [];
        foreach (DB::table('home_sections')->where('type', 'products')->where('source', 'category')->get() as $b) {
            $ids = self::catIds($b);
            if (count($ids) === 1) {
                $out[$ids[0]] = $b->layout;
            }
        }

        return $out;
    }

    // ===== أدوات داخلية =====

    private function validated(Request $request, string $style = 'classic', string $sort = 'new'): array
    {
        $request->merge(['category_ids' => array_values(array_filter((array) $request->input('category_ids', [])))]);
        $d = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'source' => ['required', Rule::in(array_keys(self::SOURCES))],
            'category_ids' => ['nullable', 'required_if:source,category', 'array', 'max:30'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'layout' => ['required', Rule::in(self::LAYOUTS)],
            'item_limit' => ['required', 'integer', 'min:2', 'max:24'],
            'show_link' => ['nullable', 'boolean'],
            'style' => ['nullable', Rule::in(self::PRODUCT_STYLES)],
            'sort' => ['nullable', Rule::in(self::SORTS)],
        ], [
            'style.in' => 'شكل بطاقات المنتجات غير معروف.',
            'sort.in' => 'ترتيب المنتجات غير معروف.',
            'source.required' => 'اختر مصدر المنتجات.',
            'category_ids.required_if' => 'اختر قسماً واحداً على الأقل.',
            'category_ids.max' => 'الحد الأقصى 30 قسماً في البلوك.',
            'category_ids.*.exists' => 'قسم مختار غير موجود.',
            'layout.required' => 'اختر طريقة العرض.',
            'layout.in' => 'طريقة العرض غير معروفة.',
            'item_limit.min' => 'أقل عدد منتجين.',
            'item_limit.max' => 'أكثر عدد 24 منتجاً.',
            'title.max' => 'العنوان طويل جداً.',
        ]);
        $ids = array_values(array_unique(array_map('intval', $d['category_ids'] ?? [])));
        if ($d['source'] === 'category' && empty($d['title'])) {
            // بدون عنوان: أسماء الأقسام، مثل «سماعات وشواحن»
            $names = DB::table('categories')->whereIn('id', $ids)->pluck('name_ar', 'id');
            $list = array_values(array_filter(array_map(fn ($id) => $names[$id] ?? null, $ids)));
            $d['title'] = count($list) > 2 ? implode('، ', array_slice($list, 0, -1)).' و'.end($list) : implode(' و', $list);
        }
        if (empty($d['title'])) {
            $d['title'] = self::SOURCES[$d['source']];
        }
        $d['category_ids'] = $d['source'] === 'category' ? json_encode($ids) : null;
        // البلوك المرتبط بنموذج القسم يبقى مرتبطاً بقسمه الأول
        $d['category_id'] = $d['source'] === 'category' ? ($ids[0] ?? null) : null;
        $d['show_link'] = (bool) ($d['show_link'] ?? true);
        // شكل البطاقات: بدون style يبقى الشكل السابق (أو الكلاسيكي للقسم الجديد)
        $d['config'] = json_encode(['style' => $d['style'] ?? $style, 'sort' => $d['sort'] ?? $sort]);
        unset($d['style'], $d['sort']);

        return $d;
    }

    /** بوكس العروض: العنوان، لون الخلفية، عدد المنتجات، زر «اكتشف كل العروض» */
    private function dealsValidated(Request $request): array
    {
        $d = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'bg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'item_limit' => ['nullable', 'integer', 'min:2', 'max:24'],
            'show_link' => ['nullable', 'boolean'],
        ], [
            'bg.regex' => 'اختر لوناً صحيحاً.',
            'item_limit.min' => 'أقل عدد منتجين.',
            'item_limit.max' => 'أكثر عدد 24 منتجاً.',
            'title.max' => 'العنوان طويل جداً.',
        ]);

        return [
            'title' => trim((string) ($d['title'] ?? '')) ?: 'أفضل العروض',
            'item_limit' => (int) ($d['item_limit'] ?? 12),
            'show_link' => (bool) ($d['show_link'] ?? true),
            'config' => json_encode(['bg' => strtolower($d['bg'] ?? self::DEALS_BG)]),
        ];
    }

    /** «كمّل جهازك»: العنوان، الجملة، الجهاز، والكماليات (سعر خاص أو خصم وتشغيل/إيقاف لكل واحدة) */
    private function bundleValidated(Request $request): array
    {
        $d = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:120'],
            'main_id' => ['required', 'integer', 'exists:products,id'],
            'require_main' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:'.\App\Services\Bundles::MAX_ITEMS],
            'items.*.id' => ['required', 'integer', 'distinct', 'different:main_id', 'exists:products,id'],
            'items.*.mode' => ['required', Rule::in(array_keys(\App\Services\Bundles::MODES))],
            'items.*.value' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'items.*.active' => ['nullable', 'boolean'],
        ], [
            'title.max' => 'العنوان طويل جداً.', 'subtitle.max' => 'الجملة طويلة جداً (120 حرفاً).',
            'main_id.*' => 'اختر الجهاز أولاً.',
            'items.required' => 'أضف كمالية واحدة على الأقل.', 'items.min' => 'أضف كمالية واحدة على الأقل.',
            'items.max' => 'الحد الأقصى '.\App\Services\Bundles::MAX_ITEMS.' كمالية.',
            'items.*.id.different' => 'الجهاز نفسه لا يُضاف ككمالية.', 'items.*.id.*' => 'كمالية مختارة غير موجودة.',
            'items.*.value.*' => 'اكتب رقماً صحيحاً للسعر أو الخصم.',
        ]);
        $names = DB::table('products')->whereIn('id', array_column($d['items'], 'id'))->pluck('name_ar', 'id');
        $prices = DB::table('products as p')->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->whereIn('p.id', array_column($d['items'], 'id'))->pluck('v.price', 'p.id');   // السعر المعروض لكل منتج
        $items = $errors = [];
        foreach (array_values($d['items']) as $n => $i) {
            $item = ['id' => (int) $i['id'], 'mode' => $i['mode'], 'value' => $i['mode'] === 'none' ? 0.0 : round((float) ($i['value'] ?? 0), 3), 'active' => (bool) ($i['active'] ?? true)];
            // سعر أعلى من السعر الحالي، أو خصم يجعلها مجانية: ننبّه بدل حفظ خصم لا يعمل
            if ($item['mode'] !== 'none' && \App\Services\Bundles::special($item, (float) ($prices[$item['id']] ?? 0)) === null) {
                $errors["items.$n.value"] = ['«'.($names[$item['id']] ?? '').'»: '.match (true) {
                    $item['value'] <= 0 => 'اكتب السعر الخاص أو قيمة الخصم.',
                    $item['mode'] === 'price' => 'السعر الخاص لازم يكون أقل من السعر الحالي ('.number_format((float) ($prices[$item['id']] ?? 0), 3).' د.ك).',
                    default => 'الخصم لازم يكون أقل من سعر المنتج ('.number_format((float) ($prices[$item['id']] ?? 0), 3).' د.ك).',
                }];
            }
            $items[] = $item;
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        return [
            'title' => trim((string) ($d['title'] ?? '')) ?: \App\Services\Bundles::TITLE,
            'config' => json_encode(['subtitle' => trim((string) ($d['subtitle'] ?? '')), 'main_id' => (int) $d['main_id'], 'require_main' => (bool) ($d['require_main'] ?? false), 'items' => $items], JSON_UNESCAPED_UNICODE),
        ];
    }

    /** تبويبات الأقسام: العنوان (اختياري)، الأقسام بالترتيب، عدد المنتجات في كل تبويب، زر «عرض الكل»، طريقة العرض وشكل بطاقات المنتجات وشكل شريط الأقسام (بدونها يبقى الحالي) */
    private function tabsValidated(Request $request, string $view = 'grid', string $style = 'classic', string $bar = 'pills', string $sort = 'new'): array
    {
        $d = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'category_ids' => ['required', 'array', 'min:1', 'max:12'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'item_limit' => ['nullable', 'integer', 'min:2', 'max:12'],
            'show_link' => ['nullable', 'boolean'],
            'view' => ['nullable', Rule::in(self::TAB_VIEWS)],
            'style' => ['nullable', Rule::in(self::PRODUCT_STYLES)],
            'bar' => ['nullable', Rule::in(self::TAB_BARS)],
            'sort' => ['nullable', Rule::in(self::SORTS)],
        ], [
            'title.max' => 'العنوان طويل جداً.',
            'category_ids.required' => 'اختر قسماً واحداً على الأقل.', 'category_ids.min' => 'اختر قسماً واحداً على الأقل.',
            'category_ids.max' => 'الحد الأقصى 12 قسماً في التبويبات.', 'category_ids.*.exists' => 'قسم مختار غير موجود.',
            'item_limit.min' => 'أقل عدد منتجين.', 'item_limit.max' => 'أكثر عدد 12 منتجاً في التبويب.',
            'view.in' => 'طريقة العرض غير معروفة.', 'style.in' => 'شكل بطاقات المنتجات غير معروف.', 'bar.in' => 'شكل شريط الأقسام غير معروف.', 'sort.in' => 'ترتيب المنتجات غير معروف.',
        ]);

        return [
            'title' => trim((string) ($d['title'] ?? '')),
            // category_id يبقى فارغاً: حذف قسم واحد لا يحذف التبويبات كلها (cascade)
            'category_ids' => json_encode(array_values(array_unique(array_map('intval', $d['category_ids'])))),
            'item_limit' => (int) ($d['item_limit'] ?? 8),
            'show_link' => (bool) ($d['show_link'] ?? true),
            'config' => json_encode(['view' => $d['view'] ?? $view, 'style' => $d['style'] ?? $style, 'bar' => $d['bar'] ?? $bar, 'sort' => $d['sort'] ?? $sort]),
        ];
    }

    /** أقسام المنتجات وبلوكات البطاقات الإضافية تُحذف؛ البنر والعلامات وأول بلوك بطاقات أساسية (تُخفى فقط) */
    private function deletable(object $s): bool
    {
        if (in_array($s->type, ['products', 'deals', 'bundle', 'tabs'], true)) {
            return true;
        }
        if ($s->type === 'categories') {
            return (int) $s->id !== (int) DB::table('home_sections')->where('type', 'categories')->min('id');
        }

        return false;
    }

    private function find(int $id): array
    {
        return $this->present(DB::table('home_sections')->find($id));
    }

    private function present(object $s): array
    {
        $count = match ($s->type) {
            'products', 'deals' => count(self::products($s)),
            'bundle' => count(\App\Services\Bundles::publicData($s)['items'] ?? []),   // الكماليات الظاهرة للعميل الآن
            'week' => count(\App\Services\ProductWeek::publicData()['products'] ?? []),   // 0 = لا يظهر الآن
            'tabs' => count(self::tabs($s, DB::table('categories')->where('is_active', true)->pluck('name_ar', 'id'), DB::table('categories')->where('is_active', true)->pluck('slug', 'id'))),   // التبويبات الظاهرة
            default => null,
        };
        $ids = self::catIds($s);
        $names = $ids ? DB::table('categories')->whereIn('id', $ids)->pluck('name_ar', 'id') : collect();

        return [
            'id' => $s->id, 'type' => $s->type, 'title' => $s->title, 'source' => $s->source,
            'category_ids' => $ids,
            'category_names' => array_values(array_filter(array_map(fn ($id) => $names[$id] ?? null, $ids))),
            'layout' => $s->layout, 'item_limit' => (int) $s->item_limit, 'show_link' => (bool) $s->show_link,
            'is_active' => $s->type === 'week' ? ! empty(\App\Services\ProductWeek::cfg()['enabled']) : (bool) $s->is_active, 'products' => $count,
            'cards' => $s->type === 'categories' ? (json_decode($s->config ?? 'null', true)['cards'] ?? null) : null,
            'head' => $s->type === 'categories' ? self::stripHead($s) : null,
            'box' => $s->type === 'categories' ? self::stripBox($s) : null,
            'rows' => $s->type === 'categories' ? self::stripRows($s) : null,
            'style' => match ($s->type) { 'categories' => self::cardStyle($s), 'products', 'tabs' => self::productStyle($s), default => null },
            'deletable' => $this->deletable($s),
            'width' => self::width($s),
            'bg' => $s->type === 'deals' ? self::dealsBg($s) : null,
            'view' => match ($s->type) { 'tabs' => self::tabsView($s), 'categories' => self::stripView($s), default => null },
            'bar' => $s->type === 'tabs' ? self::tabsBar($s) : null,
            'sort' => in_array($s->type, ['products', 'tabs'], true) ? self::sort($s) : null,
            'bundle' => $s->type === 'bundle' ? \App\Services\Bundles::admin($s) : null,
        ];
    }

    private function touch(Request $request, string $action, int $id): void
    {
        Cache::forget(self::CACHE_KEY);
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'home_section', 'entity_id' => $id,
            'details' => null, 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
