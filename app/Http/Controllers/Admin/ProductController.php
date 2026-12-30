<?php

namespace App\Http\Controllers\Admin;

use App\Services\External;
use App\Http\Controllers\Controller;
use App\Services\HtmlSanitizer;
use App\Services\ProductOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * المنتجات في لوحة التحكم
 * كل منتج له خيار أساسي واحد (product_variants) يحمل السعر والمخزون والوزن ورمز SKU
 */
class ProductController extends Controller
{
    public function __construct(private HtmlSanitizer $html) {}

    /** رابط مقروء يحافظ على العربي: «سماعة جيمنج HyperX» ← «سماعة-جيمنج-hyperx» */
    public static function slugify(string $text): string
    {
        $s = mb_strtolower(trim($text));
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0640}]/u', '', $s);   // التشكيل والتطويل
        $s = preg_replace('/[^\p{L}\p{N}]+/u', '-', $s);
        $s = trim(preg_replace('/-+/', '-', $s), '-');

        return mb_substr($s, 0, 90);
    }

    /** منتج بدون وصف بحث: لا وصف جوجل (meta_description) ولا وصف مختصر */
    public static function noDesc($query, string $t = 'products')
    {
        return $query->where(fn ($x) => $x->whereNull("$t.meta_description")->orWhere("$t.meta_description", ''))
            ->where(fn ($x) => $x->whereNull("$t.short_description")->orWhere("$t.short_description", ''));
    }

    /** GET /api/admin/products?q=&category=&brand=&status=&stock=&seo=&page= */
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $per = 25;
        $pos = \App\Services\Systempos\Inventory::ready();
        $filter = $pos ? (string) $request->query('filter', '') : '';
        $base = DB::table('products as p')
            ->leftJoin('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(ProductOptions::pick()))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('p.name_ar', 'like', "%$q%")->orWhere('p.name_en', 'like', "%$q%")->orWhere('v.sku', 'like', "%$q%")
                ->when($pos, fn ($y) => $y->orWhere('v.barcode', $q))
                // رمز أو باركود أي خيار من خيارات المنتج
                ->when(ProductOptions::enabled(), fn ($y) => $y->orWhereExists(fn ($e) => $e->from('product_variants as ov')->whereColumn('ov.product_id', 'p.id')->whereNotNull('ov.option_key')
                    ->where(fn ($o) => $o->where('ov.sku', 'like', "%$q%")->when($pos, fn ($b) => $b->orWhere('ov.barcode', $q)))))))
            ->when($request->filled('category'), fn ($w) => $w->where(fn ($x) => $x->where('p.category_id', $request->integer('category'))
                ->orWhereExists(fn ($e) => $e->from('category_product')->whereColumn('product_id', 'p.id')->where('category_id', $request->integer('category')))))
            ->when($request->filled('brand'), fn ($w) => $w->where('p.brand_id', $request->integer('brand')))
            ->when($request->query('status') === 'visible', fn ($w) => $w->where('p.is_visible', true))
            ->when($request->query('status') === 'hidden', fn ($w) => $w->where('p.is_visible', false))
            ->when($request->query('stock') === 'out', fn ($w) => External::own($w, 'p')->where('v.stock_qty', 0))
            ->when($request->query('stock') === 'low', fn ($w) => External::own($w, 'p')->where(fn ($x) => $x->where(fn ($y) => $y->where('v.stock_qty', '>', 0)->whereColumn('v.stock_qty', '<=', 'v.low_stock_threshold'))
                // منتج له خيارات: أي خيار قارب على النفاد أو نفد والباقي متوفر
                ->when(ProductOptions::enabled(), fn ($y) => $y->orWhere(fn ($z) => $z->where('v.stock_qty', '>', 0)->whereNotNull('p.options')->whereExists(fn ($e) => $e->from('product_variants as ov')
                    ->whereColumn('ov.product_id', 'p.id')->where('ov.is_active', true)->whereNotNull('ov.option_key')->whereColumn('ov.stock_qty', '<=', 'ov.low_stock_threshold'))))))
            // «بدون وصف بحث»: لا وصف جوجل ولا وصف مختصر (نفس فحص صفحة SEO)
            ->when($request->query('seo') === 'no_desc', fn ($w) => self::noDesc($w, 'p'));
        // بدون أي بحث/فلتر: رأس المال يشمل كل شيء (حتى المخفي من اللوحة والأجهزة المستعملة) ليطابق «تقارير الشركة»
        $plain = $q === '' && $filter === '' && ! array_filter($request->only(['category', 'brand', 'status', 'stock', 'seo']), fn ($x) => $x !== null && $x !== '');
        $everything = clone $base;
        // المنتجات المخفية من اللوحة (in_dashboard=false) تظهر فقط بفلتر «مخفي من اللوحة» أو عند البحث
        $base->when($pos && $filter !== 'hidden_dash' && $q === '', fn ($w) => $w->where('p.in_dashboard', true));
        match ($filter) {
            'pos_only' => $base->where('p.is_visible', false),
            'hidden_dash' => $base->where('p.in_dashboard', false),
            'service' => $base->where('p.is_service', true),
            'no_cost' => External::own($base, 'p')->where('p.is_service', false)->whereNull('v.cost'),
            'has_cost' => External::own($base, 'p')->where('p.is_service', false)->whereNotNull('v.cost')->where('v.cost', '>', 0),
            'no_barcode' => $base->where(fn ($x) => $x->whereNull('v.barcode')->orWhere('v.barcode', '')),
            default => null,
        };

        $total = (clone $base)->count();
        // ملخص فلتر «فيها تكلفة» (لمن يرى التكلفة): القطع وقيمتها بالتكلفة وبسعر البيع
        $costSum = $filter === 'has_cost' && $this->seesCost($request)
            ? (clone $base)->join('product_variants as sv', fn ($j) => $j->on('sv.product_id', '=', 'p.id')->where(fn ($x) => $x->whereColumn('sv.id', 'v.id')
                ->when(ProductOptions::enabled(), fn ($y) => $y->orWhere(fn ($z) => $z->whereNotNull('p.options')->where('sv.is_active', true)->whereNotNull('sv.option_key')))))
                ->selectRaw('COALESCE(SUM(sv.stock_qty),0) as units, COALESCE(SUM(sv.stock_qty * sv.cost),0) as cost_value, COALESCE(SUM(sv.stock_qty * sv.price),0) as retail_value')->first()
            : null;
        // رأس مال كل المنتجات المطابقة للبحث/الفلاتر (كل الصفحات وكل الخيارات): الكمية المتوفرة × سعر التكلفة — نفس حساب «تقارير الشركة»
        $capital = null;
        if ($this->seesCost($request)) {
            $src = $plain ? $everything : $base;
            $c = DB::table('product_variants as cv')->join('products as cp', 'cp.id', '=', 'cv.product_id')
                ->whereIn('cv.product_id', (clone $src)->select('p.id'))->where('cv.stock_qty', '>', 0)
                ->when($pos, fn ($w) => External::own($w, 'cp')->where('cp.is_service', false))
                ->selectRaw('COALESCE(SUM(CASE WHEN cv.cost > 0 THEN cv.stock_qty * cv.cost END),0) as value, COALESCE(SUM(cv.stock_qty),0) as units,
                    COUNT(CASE WHEN cv.cost IS NULL OR cv.cost <= 0 THEN 1 END) as missing'.($pos ? ', COALESCE(SUM(CASE WHEN cp.in_dashboard = 0 AND cv.cost > 0 THEN cv.stock_qty * cv.cost END),0) as hidden' : ', 0 as hidden'))->first();
            $capital = ['value' => round((float) $c->value, 3), 'units' => (int) $c->units, 'missing_cost' => (int) $c->missing,
                'hidden_value' => $plain ? round((float) $c->hidden, 3) : 0];
        }
        $page = max(1, min($request->integer('page', 1), max(1, (int) ceil($total / $per))));
        $rows = $base->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->orderByDesc('p.created_at')->orderByDesc('p.id')->offset(($page - 1) * $per)->limit($per)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'p.is_visible', 'p.meta_description', 'p.short_description', 'p.is_featured', 'p.updated_at', 'v.sku', 'v.price', 'v.compare_at_price', 'v.stock_qty', 'v.low_stock_threshold', 'v.cost', 'c.name_ar as category', 'b.name as brand', External::col(), ProductOptions::col(),
                ...($pos ? ['v.barcode', 'p.in_dashboard', 'p.is_service'] : [])]);
        $seesCost = $this->seesCost($request);
        $opts = $this->optionTotals($rows->where('has_options', 1)->pluck('id')->all());
        $images = DB::table('product_images')->whereIn('product_id', $rows->pluck('id'))->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');

        return response()->json([
            'products' => $rows->map(fn ($r) => [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar, 'sku' => $r->sku,
                'price' => (float) $r->price, 'compare_at_price' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                'stock' => $opts[$r->id]['stock'] ?? (int) $r->stock_qty, 'low_stock' => (int) $r->low_stock_threshold,
                'category' => $r->category, 'brand' => $r->brand,
                'is_visible' => (bool) $r->is_visible, 'is_featured' => (bool) $r->is_featured,
                'image' => optional(($images[$r->id] ?? collect())->first())->url,
                'no_desc' => trim((string) $r->meta_description) === '' && trim((string) $r->short_description) === '',
                'is_external' => (bool) $r->is_external,
            ] + (isset($opts[$r->id]) ? ['has_options' => true, 'option_count' => $opts[$r->id]['count'], 'option_out' => $opts[$r->id]['out']]
                + ($seesCost ? ['cost_value' => $opts[$r->id]['value']] : []) : []) + ($pos ? ['barcode' => $r->barcode, 'in_dashboard' => (bool) $r->in_dashboard, 'is_service' => (bool) $r->is_service] : [])
              + ($seesCost ? ['cost' => $r->cost !== null ? (float) $r->cost : null] : [])),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'pos' => $pos, 'sees_cost' => $seesCost, 'external' => External::enabled(), 'option_sets' => ProductOptions::enabled(),
            'capital' => $capital,
            // عدد المنتجات الظاهرة في المتجر بدون وصف بحث (للتنبيه أعلى القائمة)
            'no_desc' => self::noDesc(DB::table('products as p')->where('p.is_visible', true), 'p')->count(),
            'cost_summary' => $costSum ? ['units' => (int) $costSum->units, 'cost_value' => round((float) $costSum->cost_value, 3), 'retail_value' => round((float) $costSum->retail_value, 3)] : null,
        ]);
    }

    /** GET /api/admin/products/{id} — كل تفاصيل المنتج للتعديل */
    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['product' => $this->full($id, $this->seesCost($request))]);
    }

    /** POST /api/admin/products */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $id = DB::transaction(function () use ($data, $request) {
            $id = DB::table('products')->insertGetId($this->productRow($data) + ['created_at' => now()]);
            $this->saveRelations($id, $data, true);

            return $id;
        });
        $this->log($request, 'product.create', $id, ['name' => $data['name_ar']]);

        return response()->json(['product' => $this->full($id, $this->seesCost($request)), 'message' => 'تمت إضافة المنتج.'], 201);
    }

    /** POST /api/admin/products/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        DB::table('products')->find($id) ?? abort(404, 'المنتج غير موجود.');
        $data = $this->keepSpecIcons($this->validated($request, $id), $id);
        DB::transaction(function () use ($id, $data) {
            array_key_exists('is_external', $data) && External::convert($id, (bool) $data['is_external']);
            DB::table('products')->where('id', $id)->update($this->productRow($data));
            $this->saveRelations($id, $data, false);
        });
        $this->log($request, 'product.update', $id, ['name' => $data['name_ar']]);

        return response()->json(['product' => $this->full($id, $this->seesCost($request)), 'message' => 'تم حفظ المنتج.']);
    }

    /**
     * PATCH /api/admin/products/{id}/quick {price, sale_price?, cost?, stock_qty} — التحرير السريع من قائمة المنتجات (أيقونة القلم)
     * السعر نفسه للمتجر والمحل. التكلفة للمالك والمدير فقط.
     */
    public function quick(Request $request, int $id): JsonResponse
    {
        DB::table('products')->find($id) ?? abort(404, 'المنتج غير موجود.');
        $request->merge(['sku' => trim((string) $request->input('sku'))]);
        foreach (['sale_price', 'cost', 'sku'] as $k) {
            if ($request->has($k) && $request->input($k) === '') {
                $request->merge([$k => null]);
            }
        }
        ProductOptions::refuse($id, 'price');
        $seesCost = $this->seesCost($request);
        $ext = External::is($id);
        if ($ext) {   // منتج خارجي: «متوفر» أو «متوقف» فقط، بدون تكلفة
            $request->merge(['stock_qty' => External::qty($request->input('stock_qty')), 'stock_seen' => null]);
            $request->request->remove('cost');
            $request->json()->remove('cost');
        }
        $d = $request->validate([
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'stock_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'stock_seen' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'sku' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/'],
        ] + ($seesCost ? ['cost' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999']] : []), [
            'price.required' => 'اكتب سعر البيع.', 'price.numeric' => 'سعر البيع يجب أن يكون رقماً.',
            'sale_price.lt' => 'سعر الخصم يجب أن يكون أقل من السعر.',
            'stock_qty.required' => 'اكتب الكمية.', 'stock_qty.integer' => 'الكمية رقم صحيح بدون كسور.', 'stock_qty.min' => 'الكمية لا تقل عن صفر.',
            'cost.numeric' => 'التكلفة يجب أن تكون رقماً.',
            'sku.regex' => 'رمز SKU يقبل أحرفاً إنجليزية وأرقاماً و . _ - فقط.', 'sku.max' => 'رمز SKU طويل جداً.',
        ]);
        $vid = DB::table('product_variants')->where('product_id', $id)->min('id') ?? abort(422, 'المنتج بدون سعر — افتح التحرير الكامل.');
        if (! empty($d['sku']) && DB::table('product_variants')->where('sku', $d['sku'])->where('id', '!=', $vid)->exists()) {
            throw ValidationException::withMessages(['sku' => 'رمز SKU مستخدم لمنتج آخر.']);
        }
        $skuUp = ! empty($d['sku']) ? ['sku' => $d['sku']] : [];
        $sale = isset($d['sale_price']);
        DB::transaction(function () use ($id, $ext, $vid, $d, $sale, $skuUp) {
            $before = DB::table('product_variants')->where('id', $vid)->lockForUpdate()->first();
            DB::table('product_variants')->where('id', $vid)->update([
                'price' => $sale ? $d['sale_price'] : $d['price'],
                'compare_at_price' => $sale ? $d['price'] : null,
                'updated_at' => now(),
            ] + self::stockWrite($before, $d) + $skuUp + array_intersect_key($d, ['cost' => 1]));
            \App\Services\Systempos\Inventory::compareVariant($before, (int) $vid, 'dashboard', 'dashboard');
            $ext && External::setAvailable($id, $d['stock_qty']);   // كل المقاسات والألوان
        });
        DB::table('products')->where('id', $id)->update(['updated_at' => now()]);
        \App\Services\StockAlerts::later([$id]);
        \App\Services\Merchant::forget();
        Cache::forget(HomeSectionController::CACHE_KEY);
        Cache::forget(\App\Http\Controllers\StoreSearchController::CACHE_KEY);
        $this->log($request, 'product.quick', $id, array_intersect_key($d, ['price' => 1, 'sale_price' => 1, 'stock_qty' => 1, 'sku' => 1]));

        return response()->json(['product' => $this->full($id, $seesCost), 'message' => 'تم الحفظ.']);
    }

    /** PATCH /api/admin/products/{id}/visible */
    public function toggle(Request $request, int $id): JsonResponse
    {
        DB::table('products')->find($id) ?? abort(404, 'المنتج غير موجود.');
        $on = $request->validate(['is_visible' => ['required', 'boolean']])['is_visible'];
        DB::table('products')->where('id', $id)->update(['is_visible' => $on, 'updated_at' => now()]);
        Cache::forget(HomeSectionController::CACHE_KEY);
        Cache::forget(\App\Http\Controllers\StoreSearchController::CACHE_KEY);
        $this->log($request, 'product.toggle', $id, ['is_visible' => (bool) $on]);
        if ($on) {
            \App\Services\StockAlerts::later([$id]);
        }

        return response()->json(['message' => $on ? 'المنتج ظاهر في المتجر.' : 'تم إخفاء المنتج.']);
    }

    /** POST /api/admin/products/bulk */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:show,hide,delete'],
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'حدد منتجاً واحداً على الأقل.']);
        $ids = DB::table('products')->whereIn('id', $data['ids'])->pluck('id');
        $word = CategoryController::count($ids->count(), 'منتج واحد', 'منتجين', 'منتجات', 'منتجاً');

        if ($data['action'] === 'delete') {
            $this->deleteProducts($ids->all());
            $this->log($request, 'product.bulk_delete', $ids->first(), ['ids' => $ids]);

            return response()->json(['message' => "تم حذف $word."]);
        }
        DB::table('products')->whereIn('id', $ids)->update(['is_visible' => $data['action'] === 'show', 'updated_at' => now()]);
        Cache::forget(HomeSectionController::CACHE_KEY);
        Cache::forget(\App\Http\Controllers\StoreSearchController::CACHE_KEY);
        $this->log($request, 'product.bulk_'.$data['action'], $ids->first(), ['ids' => $ids]);
        if ($data['action'] === 'show') {
            \App\Services\StockAlerts::later($ids->all());
        }

        return response()->json(['message' => ($data['action'] === 'show' ? 'تم إظهار ' : 'تم إخفاء ').$word.'.']);
    }

    /** POST /api/admin/products/{id}/duplicate — نسخة مخفية من المنتج لتعديلها */
    public function duplicate(Request $request, int $id): JsonResponse
    {
        $src = $this->full($id);
        $data = $src;
        $data['name_ar'] = mb_substr($src['name_ar'].' (نسخة)', 0, 200);
        $data['slug'] = $this->uniqueSlug($src['slug'].'-2');
        $data['sku'] = null;
        unset($data['barcode']);
        $data['is_visible'] = false;
        $data['category_ids'] = $src['category_ids'];
        $data['images'] = collect($src['images'])->map(fn ($i) => ['url' => $i['url'], 'media_id' => $i['media_id'], 'alt' => $i['alt'], 'v' => $i['v'] ?? null])->all();
        if (! empty($src['option_set'])) {   // نفس الخيارات والكميات بصفوف جديدة
            $data['option_set']['rows'] = array_map(fn ($r) => array_diff_key($r, ['id' => 1]), $src['option_set']['rows']);
        }
        $newId = DB::transaction(function () use ($data) {
            $nid = DB::table('products')->insertGetId($this->productRow($data) + ['created_at' => now()]);
            $this->saveRelations($nid, $data, true);

            return $nid;
        });
        $this->log($request, 'product.duplicate', $newId, ['from' => $id]);

        return response()->json(['product' => $this->full($newId, $this->seesCost($request)), 'message' => 'تم إنشاء نسخة مخفية من المنتج.'], 201);
    }

    /** GET /api/admin/products/super-sources?q= — منتجات فيها «المنتج الخارق» (للنسخ منها في المحرر) */
    public function superSources(Request $request): JsonResponse
    {
        if (! \App\Services\SuperProduct::enabled()) {
            return response()->json(['products' => []]);
        }
        $q = trim((string) $request->query('q', ''));
        $rows = DB::table('products as p')->whereNotNull('p.super_content')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('p.name_ar', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('p.name_en', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderByDesc('p.updated_at')->limit(30)->get(['p.id', 'p.name_ar', 'p.super_content']);
        $imgs = DB::table('product_images')->whereIn('product_id', $rows->pluck('id'))->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');

        return response()->json(['products' => $rows->map(function ($r) use ($imgs) {
            $s = \App\Services\SuperProduct::decode($r->super_content);

            return ['id' => $r->id, 'name' => $r->name_ar, 'blocks' => count($s['blocks'] ?? []), 'enabled' => ! empty($s['enabled']), 'image' => ($imgs[$r->id] ?? collect())->first()->url ?? null];
        })->filter(fn ($r) => $r['blocks'] > 0)->values()]);
    }

    /** DELETE /api/admin/products/{id} */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $p = DB::table('products')->find($id) ?? abort(404, 'المنتج غير موجود.');
        $this->deleteProducts([$id]);
        $this->log($request, 'product.delete', $id, ['name' => $p->name_ar]);

        return response()->json(['message' => "تم حذف «{$p->name_ar}»."]);
    }

    // ===== أدوات داخلية =====

    private function validated(Request $request, ?int $id = null): array
    {
        $slug = self::slugify((string) ($request->input('slug') ?: $request->input('name_en') ?: $request->input('name_ar')));
        $request->merge([
            'slug' => $slug,
            'name_ar' => trim((string) $request->input('name_ar')),
            'sku' => trim((string) $request->input('sku')) ?: null,
            'sale_price' => $request->input('sale_price') === '' ? null : $request->input('sale_price'),
        ]);
        // حقول نقطة البيع: تُحفظ فقط إن أُرسلت (تطبيق الإدارة القديم لا يرسلها فتبقى كما هي)
        $pos = \App\Services\Systempos\Inventory::ready();
        foreach (['cost'] as $k) {
            if ($request->has($k) && $request->input($k) === '') {
                $request->merge([$k => null]);
            }
        }
        if ($request->has('barcode')) {
            $request->merge(['barcode' => preg_replace('/\s+/', '', (string) $request->input('barcode')) ?: null]);
        }
        $seesCost = $this->seesCost($request);
        $this->externalInput($request, $id, $pos);

        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['nullable', 'string', 'max:200'],
            'is_external' => ['sometimes', 'boolean'],
            'slug' => ['required', 'string', 'max:90', 'regex:/^[\p{L}\p{N}]+(-[\p{L}\p{N}]+)*$/u'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:200000'],
            'highlights' => ['nullable', 'array', 'max:12'],
            'highlights.*' => ['nullable', 'string', 'max:160'],
            'specs' => ['nullable', 'array', 'max:60'],
            'specs.*.k' => ['nullable', 'string', 'max:80'],
            'specs.*.v' => ['nullable', 'string', 'max:300'],
            'specs.*.icon' => ['nullable', 'string', 'max:20'],
            'super' => ['nullable', 'array'],   // «المنتج الخارق» (SuperProduct::clean)
            'spec_design' => ['nullable', 'array'],   // تبويب المواصفات في تصميم «عصري» (SpecDesign::clean)
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'sku' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/'],
            'stock_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'stock_seen' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'category_ids' => ['nullable', 'array', 'max:30'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'device_ids' => ['sometimes', 'array', 'max:200'],   // «يناسب أي جهاز؟» (FitDevices)؛ بدون الحقل تبقى الأجهزة المحفوظة
            'device_ids.*' => ['integer'],
            'images' => ['nullable', 'array', 'max:40'],
            'images.*.media_id' => ['nullable', 'integer', 'exists:media,id'],
            'images.*.url' => ['required_without:images.*.media_id', 'nullable', 'string', 'max:255'],
            'images.*.alt' => ['nullable', 'string', 'max:160'],
            'images.*.v' => ['nullable', 'string', 'max:12'],   // صورة خيار (لون)
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'is_visible' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
            'preorder' => ['nullable', 'boolean'],
            'preorder_note' => ['nullable', 'string', 'max:150'],
        ] + ($pos ? [
            'barcode' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'is_service' => ['sometimes', 'boolean'],
            'in_dashboard' => ['sometimes', 'boolean'],
            'warranty_months' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:240'],
            'track_serial' => ['sometimes', 'boolean'],
        ] + ($seesCost ? ['cost' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999']] : []) : []) + ProductOptions::rules($seesCost), ProductOptions::MESSAGES + [
            'barcode.regex' => 'الباركود يقبل أحرفاً إنجليزية وأرقاماً فقط.',
            'cost.numeric' => 'التكلفة يجب أن تكون رقماً.',
            'name_ar.required' => 'اكتب اسم المنتج.',
            'name_ar.max' => 'اسم المنتج طويل جداً (200 حرف كحد أقصى).',
            'slug.required' => 'اكتب رابط المنتج.',
            'slug.regex' => 'الرابط يقبل أحرفاً وأرقاماً وشرطة بينها فقط.',
            'short_description.max' => 'الوصف المختصر طويل جداً (500 حرف كحد أقصى).',
            'price.required' => 'اكتب سعر المنتج.',
            'price.numeric' => 'السعر يجب أن يكون رقماً.',
            'price.min' => 'السعر لا يمكن أن يكون سالباً.',
            'sale_price.lt' => 'سعر الخصم يجب أن يكون أقل من السعر الأصلي.',
            'sale_price.numeric' => 'سعر الخصم يجب أن يكون رقماً.',
            'sku.regex' => 'رمز SKU يقبل أحرفاً إنجليزية وأرقاماً و . _ - فقط.',
            'stock_qty.required' => 'اكتب الكمية المتوفرة.',
            'stock_qty.integer' => 'الكمية يجب أن تكون رقماً صحيحاً.',
            'stock_qty.min' => 'الكمية لا يمكن أن تكون سالبة.',
            'weight_kg.numeric' => 'الوزن يجب أن يكون رقماً.',
            'meta_title.max' => 'عنوان SEO طويل جداً (70 حرفاً كحد أقصى).',
            'meta_description.max' => 'وصف SEO طويل جداً (170 حرفاً كحد أقصى).',
            'images.max' => 'الحد الأقصى 40 صورة للمنتج.',
            '*.exists' => 'عنصر مختار غير موجود.',
            'category_ids.*.exists' => 'قسم مختار غير موجود.',
        ]);

        if (DB::table('products')->where('slug', $data['slug'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw ValidationException::withMessages(['slug' => 'هذا الرابط مستخدم لمنتج آخر. غيّره قليلاً.']);
        }
        if (! empty($data['sku'])) {
            $variantId = $id ? ProductOptions::mainId($id) : null;
            if (DB::table('product_variants')->where('sku', $data['sku'])->when($variantId, fn ($q) => $q->where('id', '!=', $variantId))
                ->when($id && ProductOptions::enabled(), fn ($q) => $q->where(fn ($w) => $w->where('product_id', '!=', $id)->orWhere('is_active', true)))->exists()) {
                throw ValidationException::withMessages(['sku' => 'رمز SKU مستخدم لمنتج آخر.']);
            }
        }
        if (! empty($data['barcode'])) {
            $variantId = $id ? ProductOptions::mainId($id) : null;
            if (DB::table('product_variants')->where('barcode', $data['barcode'])->when($variantId, fn ($q) => $q->where('id', '!=', $variantId))
                ->when($id && ProductOptions::enabled(), fn ($q) => $q->where(fn ($w) => $w->where('product_id', '!=', $id)->orWhere('is_active', true)))->exists()) {
                throw ValidationException::withMessages(['barcode' => 'هذا الباركود مستخدم لمنتج آخر.']);
            }
        }
        return $data;
    }

    /**
     * «منتج خارجي» (App\Services\External): بدون كمية وتكلفة، فقط «متوفر للبيع» (external_on).
     * بدون الحقل is_external (تطبيق الإدارة) يبقى المنتج على حالته، والكمية المرسلة تعني متوفر أو متوقف.
     */
    private function externalInput(Request $request, ?int $id, bool $pos): void
    {
        $was = External::is($id);
        if (! External::enabled()) {
            $request->request->remove('is_external');
            $request->json()->remove('is_external');

            return;
        }
        if (! ($request->has('is_external') ? $request->boolean('is_external') : $was)) {
            $was && $request->merge(['stock_seen' => null]);   // رجع منتجاً عادياً: كميته هي المكتوبة الآن
            return;
        }
        if ($id && \App\Support\Has::column('products', 'is_used') && DB::table('products')->where('id', $id)->value('is_used')) {
            throw ValidationException::withMessages(['is_external' => 'الجهاز المستعمل لا يكون منتجاً خارجياً.']);
        }
        $on = $request->has('external_on') ? $request->boolean('external_on') : (int) $request->input('stock_qty', 1) > 0;
        $request->request->remove('cost');
        $request->json()->remove('cost');
        $request->merge(['is_external' => true, 'stock_qty' => $on ? External::STOCK : 0, 'stock_seen' => null, 'preorder' => false] + ($pos ? ['is_service' => false] : []));
    }

    /** صف مواصفة بدون الحقل icon (تطبيق الإدارة) يبقى بأيقونته المحفوظة لنفس اسم الخاصية — لا تنمسح أيقونات المواصفات عند الحفظ من التطبيق */
    private function keepSpecIcons(array $d, int $id): array
    {
        if (! isset($d['specs']) || ! is_array($d['specs'])) {
            return $d;
        }
        $old = null;   // [[k, v, icon], ...] — كل أيقونة محفوظة تُستخدم مرة واحدة: نفس الاسم والقيمة أولاً ثم نفس الاسم
        foreach ($d['specs'] as $i => $s) {
            if (! is_array($s) || array_key_exists('icon', $s)) {
                continue;
            }
            $old ??= collect(json_decode((string) DB::table('products')->where('id', $id)->value('specs'), true) ?: [])
                ->filter(fn ($r) => is_array($r) && ! empty($r['icon']))
                ->map(fn ($r) => [trim((string) ($r['k'] ?? '')), trim((string) ($r['v'] ?? '')), $r['icon']])->values()->all();
            $k = trim((string) ($s['k'] ?? ''));
            $v = trim((string) ($s['v'] ?? ''));
            $hit = null;
            foreach ($old as $n => $o) {
                if ($o[0] === $k && $o[1] === $v) {
                    $hit = $n;
                    break;
                }
            }
            if ($hit === null) {
                foreach ($old as $n => $o) {
                    if ($o[0] === $k) {
                        $hit = $n;
                        break;
                    }
                }
            }
            if ($hit !== null) {
                $d['specs'][$i]['icon'] = $old[$hit][2];
                unset($old[$hit]);
            }
        }

        return $d;
    }

    private function productRow(array $d): array
    {
        $cats = array_values(array_unique(array_map('intval', $d['category_ids'] ?? [])));
        $primary = ! empty($d['category_id']) && in_array((int) $d['category_id'], $cats, true) ? (int) $d['category_id'] : ($cats[0] ?? null);
        $clean = fn ($list) => array_values(array_filter(array_map(fn ($x) => is_string($x) ? trim($x) : $x, $list ?? []), fn ($x) => $x !== '' && $x !== null));

        return [
            'slug' => $d['slug'],
            'name_ar' => $d['name_ar'],
            'name_en' => trim((string) ($d['name_en'] ?? '')) ?: null,
            'short_description' => trim((string) ($d['short_description'] ?? '')) ?: null,
            'description_ar' => $this->html->clean($d['description'] ?? null),
            'highlights' => json_encode($clean($d['highlights'] ?? []), JSON_UNESCAPED_UNICODE),
            'specs' => json_encode(array_values(array_filter(array_map(
                fn ($s) => \App\Services\SpecIcons::row((array) $s), $d['specs'] ?? []
            ), fn ($s) => $s['k'] !== '' && $s['v'] !== '')), JSON_UNESCAPED_UNICODE),
            'meta_title' => trim((string) ($d['meta_title'] ?? '')) ?: null,
            'meta_description' => trim((string) ($d['meta_description'] ?? '')) ?: null,
            'category_id' => $primary,
            'brand_id' => $d['brand_id'] ?? null,
            'is_visible' => (bool) ($d['is_visible'] ?? true),
            'is_featured' => (bool) ($d['is_featured'] ?? false),
            'updated_at' => now(),
        ] + (array_key_exists('super', $d) && \App\Services\SuperProduct::enabled()
            ? ['super_content' => ($sp = \App\Services\SuperProduct::clean($d['super'])) && $sp['blocks'] ? json_encode($sp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null]
            : []) + (array_key_exists('spec_design', $d) && \App\Services\SpecDesign::enabled()
            ? ['spec_design' => ($sd = \App\Services\SpecDesign::clean($d['spec_design'])) ? json_encode($sd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null]
            : []) + array_map('boolval', array_intersect_key($d, ['in_dashboard' => 1, 'is_service' => 1, 'track_serial' => 1, 'is_external' => 1]))
          + (array_key_exists('warranty_months', $d) ? ['warranty_months' => $d['warranty_months'] ?: null] : []) + (\App\Services\Catalog::hasPreorder() ? [
            // الحجز المسبق: يُطلب المنتج وهو نافد ويُشحن عند توفره
            'preorder' => (bool) ($d['preorder'] ?? false),
            'preorder_note' => trim((string) ($d['preorder_note'] ?? '')) ?: null,
        ] : []);
    }

    /**
     * الكمية عند حفظ المنتج: stock_seen = الكمية التي ظهرت للمدير عند فتح النموذج.
     * لم يغيّرها ← لا نلمس المخزون (قد يكون تغيّر ببيع بعد فتح النموذج)،
     * غيّرها والمخزون تغيّر بعد فتح النموذج ← 409 code=stock_changed (لا يُحفظ شيء).
     * بدون stock_seen (تطبيق الإدارة القديم) ← تُحفظ الكمية المرسلة كما كانت.
     */
    private static function stockWrite(?object $before, array $d): array
    {
        if (! $before || ! array_key_exists('stock_seen', $d) || $d['stock_seen'] === null) {
            return ['stock_qty' => (int) $d['stock_qty']];
        }
        $seen = (int) $d['stock_seen'];
        $now = (int) $before->stock_qty;
        if ((int) $d['stock_qty'] === $seen) {
            return [];
        }
        if ($now !== $seen) {
            $m = "الكمية تغيّرت إلى {$now} (بيع أو طلب بعد فتح النافذة). راجع الكمية ثم احفظ.";
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(['error' => ['message' => $m, 'code' => 'stock_changed', 'fields' => ['stock_qty' => [$m]]]], 409));
        }

        return ['stock_qty' => (int) $d['stock_qty']];
    }

    /**
     * خيارات المنتج في هذا الحفظ، أو null لمنتج عادي. بدون الحقل option_set (تطبيق الإدارة) تبقى الخيارات وكمياتها كما هي،
     * والسعر الأساسي الجديد يطبَّق على الخيارات التي ليس لها سعر خاص.
     */
    private function optionGroups(int $id, array &$d, bool $new): ?array
    {
        if (! ProductOptions::enabled()) {
            return null;
        }
        $o = $new ? null : ProductOptions::of($id);
        if (array_key_exists('option_set', $d)) {
            $groups = ProductOptions::clean($d['option_set']);
            if (! $groups && $o) {   // أُوقفت الخيارات: يرجع منتجاً عادياً بكميته المكتوبة
                $d += ['stock_seen' => null];
                $total = ProductOptions::total($id, true);   // بقفل: بيع في نفس اللحظة لا يضيع
                $d['stock_qty'] = self::stockWrite((object) ['stock_qty' => $total], $d)['stock_qty'] ?? $total;
                $d['stock_seen'] = null;
                ProductOptions::off($id);
            }

            return $groups;
        }
        if (! $o) {
            return null;
        }
        $rows = array_map(fn ($r) => ['seen' => $r['qty']] + (array_key_exists('cost', $d) ? $r : array_diff_key($r, ['cost' => 1])), ProductOptions::admin($id, $o, true)['rows']);
        if (External::is($id) && ! array_filter(array_column($rows, 'qty'))) {
            $rows = array_map(fn ($r) => ['qty' => 1] + $r, $rows);
        }
        $d['option_set'] = ['rows' => $rows];
        $d['stock_seen'] = 0;   // لا تُلمس كمية أي خيار

        return $o['groups'];
    }

    /** مجموع خيارات كل منتج لقائمة المنتجات: [id => {stock, count, out, value}] */
    private function optionTotals(array $ids): array
    {
        return ! $ids ? [] : DB::table('product_variants')->whereIn('product_id', $ids)->where('is_active', true)->whereNotNull('option_key')->groupBy('product_id')
            ->selectRaw('product_id, SUM(stock_qty) as s, COUNT(*) as n, SUM(stock_qty = 0) as o, SUM(stock_qty * COALESCE(cost, 0)) as c')->get()
            ->mapWithKeys(fn ($r) => [$r->product_id => ['stock' => (int) $r->s, 'count' => (int) $r->n, 'out' => (int) $r->o, 'value' => round((float) $r->c, 3)]])->all();
    }

    private function saveRelations(int $id, array $d, bool $new): void
    {
        // السعر والمخزون: السعر الأصلي + سعر الخصم ← price = السعر الذي يدفعه العميل، compare_at_price = السعر قبل الخصم
        $sale = isset($d['sale_price']) && $d['sale_price'] !== '' && $d['sale_price'] !== null;
        $variant = [
            'price' => $sale ? $d['sale_price'] : $d['price'],
            'compare_at_price' => $sale ? $d['price'] : null,
            'low_stock_threshold' => (int) ($d['low_stock_threshold'] ?? 5),
            'weight_grams' => isset($d['weight_kg']) && $d['weight_kg'] !== '' ? (int) round($d['weight_kg'] * 1000) : null,
            'updated_at' => now(),
        ] + array_intersect_key($d, ['barcode' => 1, 'cost' => 1]);
        $groups = $this->optionGroups($id, $d, $new);
        $variantId = $new ? null : DB::table('product_variants')->where('product_id', $id)->min('id');
        if ($groups) {
            // منتج له خيارات: السعر والكمية لكل خيار (App\Services\ProductOptions)
            if (! $variantId) {
                DB::table('product_variants')->insert($variant + ['stock_qty' => 0, 'product_id' => $id, 'sku' => $d['sku'] ?? ('P'.$id.'-'.Str::upper(Str::random(5))), 'created_at' => now()]);
            }
            $was = $new ? null : DB::table('product_variants')->where('id', ProductOptions::mainId($id))->first(['id', 'sku', 'barcode']);
            ProductOptions::sync($id, $groups, $d, array_intersect_key($variant, ['low_stock_threshold' => 1, 'weight_grams' => 1]));
            $code = (! empty($d['sku']) ? ['sku' => $d['sku']] : []) + array_intersect_key($d, ['barcode' => 1]);
            $main = ProductOptions::mainId($id);
            if ($was && (int) $was->id !== $main) {   // حُذف أول خيار: الخيار الذي بعده يبقى برمزه وباركوده (ملصقاته)، إلا إذا كُتب غيرها
                $code = array_filter($code, fn ($c, $k) => (string) $c !== (string) $was->$k, ARRAY_FILTER_USE_BOTH);
            }
            if ($code) {
                ProductOptions::release($id, $main, $code);
                DB::table('product_variants')->where('id', $main)->update($code);
            }
        } elseif ($variantId) {
            $before = DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->first();
            ProductOptions::enabled() && ProductOptions::release($id, (int) $variantId, array_intersect_key($d, ['sku' => 1, 'barcode' => 1]));
            DB::table('product_variants')->where('id', $variantId)->update($variant + self::stockWrite($before, $d) + (! empty($d['sku']) ? ['sku' => $d['sku']] : []));
            \App\Services\Systempos\Inventory::compareVariant($before, (int) $variantId, 'dashboard', 'dashboard');
        } else {
            $vid = DB::table('product_variants')->insertGetId($variant + ['stock_qty' => (int) $d['stock_qty']] + [
                'product_id' => $id, 'sku' => $d['sku'] ?? ('P'.$id.'-'.Str::upper(Str::random(5))), 'created_at' => now(),
            ]);
            \App\Services\Systempos\Inventory::compareVariant(null, (int) $vid, 'dashboard', 'dashboard');
        }
        $groups || External::setAvailable($id, $d['stock_qty']);   // كل خيارات المنتج الخارجي بنفس حالة التوفر

        // الأقسام
        DB::table('category_product')->where('product_id', $id)->delete();
        foreach (array_unique(array_map('intval', $d['category_ids'] ?? [])) as $cid) {
            DB::table('category_product')->insert(['category_id' => $cid, 'product_id' => $id]);
        }

        if (array_key_exists('device_ids', $d) && \App\Services\FitDevices::enabled()) {
            \App\Services\FitDevices::sync($id, $d['device_ids']);
        }

        // الصور بالترتيب: الأولى هي الصورة الرئيسية. v = الخيار صاحب الصورة (واجهة لا ترسله: يبقى المحفوظ لنفس الصورة)
        $hasV = ProductOptions::enabled();
        $tags = $hasV && $groups ? array_merge(...array_map(fn ($g) => array_column($g['vals'], 'id'), $groups)) : [];
        $was = $tags ? DB::table('product_images')->where('product_id', $id)->whereNotNull('option_value')->pluck('option_value', 'url')->all() : [];
        DB::table('product_images')->where('product_id', $id)->delete();
        foreach (array_values($d['images'] ?? []) as $i => $img) {
            $media = ! empty($img['media_id']) ? DB::table('media')->find($img['media_id']) : null;
            $url = $media->path ?? ($img['url'] ?? null);
            if (! $url || ! preg_match('#^(uploads|images)/[\w./-]+$#', $url)) {
                continue;
            }
            DB::table('product_images')->insert([
                'product_id' => $id, 'media_id' => $media->id ?? null, 'url' => $url,
                'alt_ar' => $media->alt ?? ($img['alt'] ?? null), 'sort_order' => $i,
            ] + ($hasV ? ['option_value' => in_array($tag = array_key_exists('v', $img) ? $img['v'] : ($was[$url] ?? null), $tags, true) ? $tag : null] : []));
        }
        \App\Services\StockAlerts::later([$id]);   // «أعلمني عند التوفر» إذا عاد المخزون
        Cache::forget('sitemap.xml');
        \App\Services\Merchant::forget();
        Cache::forget(HomeSectionController::CACHE_KEY);
        Cache::forget(\App\Http\Controllers\StoreSearchController::CACHE_KEY);
    }

    public static function deleteProducts(array $ids): void
    {
        if (! $ids) {
            return;
        }
        // حركة المخزون: تُسجَّل «حذف منتج» بكميته، ويُحفظ الاسم في ملاحظة حركاته السابقة (تبقى بعد الحذف)
        if (\App\Services\Systempos\Inventory::ready()) {
            $names = DB::table('products')->whereIn('id', $ids)->pluck('name_ar', 'id');
            $admin = \App\Services\Systempos\Inventory::adminId();
            foreach ($names as $pid => $name) {
                $hasName = \App\Support\Has::column('pos_stock_movements', 'product_name');
                $hasName
                    ? DB::table('pos_stock_movements')->where('product_id', $pid)->update(['product_name' => mb_substr((string) $name, 0, 255)])
                    : DB::table('pos_stock_movements')->where('product_id', $pid)->whereNull('note')->update(['note' => mb_substr((string) $name, 0, 300)]);
                if (External::is((int) $pid)) {
                    continue;   // منتج خارجي: لا كمية له
                }
                foreach (DB::table('product_variants')->where('product_id', $pid)->where('stock_qty', '!=', 0)->get(['id', 'stock_qty', 'cost']) as $v) {
                    DB::table('pos_stock_movements')->insert(['product_id' => null, 'variant_id' => null, 'type' => 'deleted', 'qty_change' => -(int) $v->stock_qty, 'qty_after' => 0,
                        'unit_cost' => $v->cost, 'note' => mb_substr((string) $name, 0, 300), 'admin_id' => $admin, 'created_at' => now()]
                        + ($hasName ? ['product_name' => mb_substr((string) $name, 0, 255)] : []));
                }
            }
        }
        // الطلبات السابقة تحتفظ باسم المنتج وسعره، لذلك الحذف آمن
        DB::table('products')->whereIn('id', $ids)->delete();
        Cache::forget('sitemap.xml');
        \App\Services\Merchant::forget();
        Cache::forget(HomeSectionController::CACHE_KEY);
        Cache::forget(\App\Http\Controllers\StoreSearchController::CACHE_KEY);
    }

    private function uniqueSlug(string $slug): string
    {
        $s = $slug;
        for ($n = 2; DB::table('products')->where('slug', $s)->exists(); $n++) {
            $s = preg_replace('/-\d+$/', '', $slug)."-$n";
        }

        return $s;
    }

    public function full(int $id, bool $seesCost = false): array
    {
        $p = DB::table('products')->find($id) ?? abort(404, 'المنتج غير موجود.');
        $opt = ProductOptions::enabled() ? ProductOptions::decode($p->options ?? null) : null;
        $v = DB::table('product_variants')->find($opt ? ProductOptions::mainId($id) : DB::table('product_variants')->where('product_id', $id)->min('id'));
        if ($opt && $v) {   // سعر المنتج الأساسي وتكلفته، وكل الكمية
            [$v->price, $v->compare_at_price] = $opt['base']['sale'] !== null ? [$opt['base']['sale'], $opt['base']['price']] : [$opt['base']['price'], null];
            $v->cost = $opt['base']['cost'] ?? null;
            $v->stock_qty = ProductOptions::total($id);
        }
        $sale = $v && $v->compare_at_price !== null;
        $images = DB::table('product_images as i')->leftJoin('media as m', 'm.id', '=', 'i.media_id')
            ->where('i.product_id', $id)->orderBy('i.sort_order')->orderBy('i.id')
            ->get(['i.url', 'i.media_id', 'm.alt', 'i.alt_ar', 'm.thumb_path', ...(ProductOptions::enabled() ? ['i.option_value'] : [])]);

        return [
            'id' => $p->id, 'slug' => $p->slug, 'name_ar' => $p->name_ar, 'name_en' => $p->name_en,
            'short_description' => $p->short_description, 'description' => $p->description_ar,
            'highlights' => json_decode($p->highlights ?? '[]', true) ?: [],
            'specs' => json_decode($p->specs ?? '[]', true) ?: [],
            'super' => \App\Services\SuperProduct::enabled() ? \App\Services\SuperProduct::decode($p->super_content ?? null) : null,
            'spec_design' => \App\Services\SpecDesign::enabled() ? \App\Services\SpecDesign::decode($p->spec_design ?? null) : null,
            'meta_title' => $p->meta_title, 'meta_description' => $p->meta_description,
            'price' => $v ? (float) ($sale ? $v->compare_at_price : $v->price) : 0,
            'sale_price' => $sale ? (float) $v->price : null,
            'sku' => $v->sku ?? null, 'stock_qty' => (int) ($v->stock_qty ?? 0),
            'low_stock_threshold' => (int) ($v->low_stock_threshold ?? 5),
            'weight_kg' => $v && $v->weight_grams !== null ? $v->weight_grams / 1000 : null,
            'category_id' => $p->category_id,
            'category_ids' => DB::table('category_product')->where('product_id', $id)->pluck('category_id')->map(fn ($x) => (int) $x)->all(),
            'brand_id' => $p->brand_id,
            'images' => $images->map(fn ($i) => ['url' => $i->url, 'thumb' => $i->thumb_path ?: $i->url, 'media_id' => $i->media_id, 'alt' => $i->alt ?? $i->alt_ar, 'v' => $i->option_value ?? null])->all(),
            'is_visible' => (bool) $p->is_visible, 'is_featured' => (bool) $p->is_featured,
            'preorder' => ! empty($p->preorder), 'preorder_note' => $p->preorder_note ?? null,
            'updated_at' => $p->updated_at,
        ] + (ProductOptions::enabled() ? ['option_set' => ProductOptions::admin($id, $opt, $seesCost), 'option_grid' => $opt ? [] : ProductOptions::grid($id, $seesCost), 'option_left' => $opt ? ProductOptions::left($id) : []] : [])
          + (\App\Services\FitDevices::enabled() ? ['device_ids' => \App\Services\FitDevices::of($id)] : [])
          + (External::enabled() ? ['is_external' => (bool) $p->is_external] : []) + (\App\Services\Systempos\Inventory::ready() && $v ? [
            'barcode' => $v->barcode,
            'cost' => $seesCost && $v->cost !== null ? (float) $v->cost : null, 'sees_cost' => $seesCost,
            'is_service' => (bool) $p->is_service, 'in_dashboard' => (bool) $p->in_dashboard,
            'warranty_months' => $p->warranty_months ?? null, 'track_serial' => (bool) ($p->track_serial ?? false),
            'incoming_qty' => \App\Http\Controllers\Systempos\PurchaseController::incomingQty([(int) $v->id])[$v->id] ?? 0,
            'options' => DB::table('product_variants')->where('product_id', $id)->count() - 1,
        ] : []);
    }

    private function seesCost(Request $request): bool
    {
        return in_array($request->user('admin')?->role, ['owner', 'manager'], true);
    }

    private function log(Request $request, string $action, ?int $id, array $details): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'product', 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
