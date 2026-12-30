<?php

namespace App\Http\Controllers\Systempos;

use App\Services\External;
use App\Http\Controllers\Admin\HomeSectionController;
use App\Http\Controllers\Admin\ProductController as AdminProducts;
use App\Services\Systempos\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * منتجات نقطة البيع — نفس جداول المتجر (products + product_variants)، المتغير الأول هو المنتج
 * الخيارات: is_visible = يظهر في المتجر (210)، in_dashboard = يظهر في لوحة التحكم (211)، is_service = خدمة بدون مخزون (28)
 */
class ProductController extends Base
{
    /** $options = كل خيار (لون…) سطر وحده، وإلا سطر واحد لكل منتج */
    private function base(bool $options = false)
    {
        return DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->where(fn ($w) => $w->whereRaw(\App\Services\ProductOptions::pick())
                ->when($options, fn ($x) => $x->orWhere(fn ($y) => $y->whereNotNull('p.options')->where('v.is_active', true)->whereNotNull('v.option_key')))));
    }

    /** GET systempos/products?q=&filter=all|store|pos_only|hidden_dash|low|out|service|no_cost|no_barcode&category=&page= */
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $per = min(100, max(10, $request->integer('per', 40)));
        $options = $request->boolean('options') && \App\Services\ProductOptions::enabled();   // فاتورة الشراء والملصقات
        $base = $this->base($options)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('p.name_ar', 'like', "%$q%")->orWhere('p.name_en', 'like', "%$q%")
                ->orWhere('v.sku', 'like', "%$q%")->orWhere('v.barcode', $q)))
            ->when($request->filled('category'), fn ($w) => $w->where('p.category_id', $request->integer('category')));
        match ($request->query('filter')) {
            'store' => $base->where('p.is_visible', true),
            'pos_only' => $base->where('p.is_visible', false),
            'hidden_dash' => $base->where('p.in_dashboard', false),
            'low' => External::own($base, 'p')->where('p.is_service', false)->where('v.stock_qty', '>', 0)->whereColumn('v.stock_qty', '<=', 'v.low_stock_threshold'),
            'out' => External::own($base, 'p')->where('p.is_service', false)->where('v.stock_qty', 0),
            'service' => $base->where('p.is_service', true),
            'no_cost' => External::own($base, 'p')->where('p.is_service', false)->whereNull('v.cost'),
            'no_barcode' => $base->where(fn ($x) => $x->whereNull('v.barcode')->orWhere('v.barcode', '')),
            default => null,
        };
        $total = (clone $base)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($request->integer('page', 1), $pages));
        $rows = $base->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->orderByDesc('p.updated_at')->orderByDesc('p.id')->when($options, fn ($w) => $w->orderBy('v.sort_order')->orderBy('v.id'))->offset(($page - 1) * $per)->limit($per)
            ->get(['p.id', 'p.name_ar', 'p.is_visible', 'p.in_dashboard', 'p.is_service', 'v.id as variant_id', 'v.sku', 'v.barcode',
                'v.price', 'v.compare_at_price', 'v.cost', 'v.stock_qty', 'v.low_stock_threshold', 'c.name_ar as category', External::col(), ...($options ? [DB::raw('IF(v.option_key IS NULL, NULL, v.name_ar) as variant')] : [])]);

        return response()->json([
            'products' => $this->present($rows, $this->seesCost($request)),
            'total' => $total, 'page' => $page, 'pages' => $pages,
        ]);
    }

    /** GET systempos/products/lookup?code= — بحث بالباركود أو SKU (المسح بالكاميرا أو القارئ) */
    public function lookup(Request $request): JsonResponse
    {
        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return response()->json(['product' => null]);
        }
        $cols = ['p.id', 'p.name_ar', 'p.is_visible', 'p.in_dashboard', 'p.is_service', 'v.id as variant_id', 'v.sku', 'v.barcode',
            'v.price', 'v.compare_at_price', 'v.cost', 'v.stock_qty', 'v.low_stock_threshold', 'c.name_ar as category', External::col()];
        $row = $this->base()->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where(fn ($x) => $x->where('v.barcode', $code)->orWhere('v.sku', $code))
            ->when(\App\Services\ProductOptions::enabled(), fn ($w) => $w->whereNull('v.option_key'))->first($cols);   // خيار المنتج يُقرأ تحت باسمه
        if (! $row) {
            // خيار من شبكة المقاسات والألوان (المرحلة 5)
            $row = DB::table('products as p')->join('product_variants as v', 'v.product_id', '=', 'p.id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->where(fn ($x) => $x->where('v.barcode', $code)->orWhere('v.sku', $code))->first([...$cols, 'v.name_ar as variant']);
        }

        return response()->json(['product' => $row ? $this->present(collect([$row]), $this->seesCost($request))[0] : null]);
    }

    /** GET systempos/products/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['product' => $this->full($id, $this->seesCost($request))]);
    }

    /** POST systempos/products — منتج جديد من نقطة البيع */
    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request);
        $seesCost = $this->seesCost($request);
        $id = DB::transaction(function () use ($d, $seesCost) {
            $slug = $this->uniqueSlug(AdminProducts::slugify($d['name_en'] ?: $d['name_ar']) ?: 'product');
            $id = DB::table('products')->insertGetId($this->productRow($d) + ['slug' => $slug, 'created_at' => now()]);
            $sale = $d['sale_price'] !== null;
            $vid = DB::table('product_variants')->insertGetId([
                'product_id' => $id,
                'sku' => $d['sku'] ?: ('P'.$id.'-'.Str::upper(Str::random(5))),
                'barcode' => $d['barcode'] ?: null,
                'price' => $sale ? $d['sale_price'] : $d['price'],
                'compare_at_price' => $sale ? $d['price'] : null,
                'cost' => $seesCost ? $d['cost'] : null,
                'stock_qty' => 0,
                'low_stock_threshold' => $d['low_stock_threshold'] ?? 5,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            // الكمية الافتتاحية تُسجَّل كحركة مخزون بتكلفتها
            $qty = $d['is_service'] ? 0 : (int) ($d['stock_qty'] ?? 0);
            if ($qty > 0) {
                if ($seesCost && $d['cost'] !== null) {
                    DB::table('product_variants')->where('id', $vid)->update(['cost' => null]);
                    Inventory::receive($vid, $qty, (float) $d['cost'], 'new', null, null, 'الكمية عند إضافة المنتج');
                } else {
                    Inventory::setQty($vid, $qty, 'new', null, null, 'الكمية عند إضافة المنتج');
                }
            }
            if (! empty($d['category_id'])) {
                DB::table('category_product')->insertOrIgnore(['category_id' => $d['category_id'], 'product_id' => $id]);
            }
            $this->saveImage($id, $d['media_id'] ?? null);

            return $id;
        });
        $this->flushStore();
        $this->audit($request, 'product.create', 'product', $id, ['name' => $d['name_ar']]);

        return response()->json(['product' => $this->full($id, $seesCost), 'message' => 'تمت إضافة المنتج.'], 201);
    }

    /** POST systempos/products/{id} — تعديل (الكمية لا تتغير هنا: من الجرد أو «تعديل الكمية») */
    public function update(Request $request, int $id): JsonResponse
    {
        DB::table('products')->where('id', $id)->exists() || abort(404, 'المنتج غير موجود.');
        \App\Services\ProductOptions::refuse($id, 'price');
        $d = $this->validated($request, $id);
        $seesCost = $this->seesCost($request);
        if (External::is($id)) {   // منتج خارجي: بدون تكلفة وليس خدمة
            unset($d['cost']);
            $d['is_service'] = false;
        }
        DB::transaction(function () use ($id, $d, $seesCost) {
            DB::table('products')->where('id', $id)->update($this->productRow($d));
            $v = DB::table('product_variants')->where('product_id', $id)->orderBy('id')->lockForUpdate()->first();
            $sale = $d['sale_price'] !== null;
            $upd = [
                'barcode' => $d['barcode'] ?: null,
                'price' => $sale ? $d['sale_price'] : $d['price'],
                'compare_at_price' => $sale ? $d['price'] : null,
                'low_stock_threshold' => $d['low_stock_threshold'] ?? $v->low_stock_threshold,
                'updated_at' => now(),
            ] + ($d['sku'] ? ['sku' => $d['sku']] : []) + ($seesCost && array_key_exists('cost', $d) ? ['cost' => $d['cost']] : []);
            DB::table('product_variants')->where('id', $v->id)->update($upd);
            Inventory::compareVariant($v, (int) $v->id, 'systempos', 'manual');
            if (! empty($d['category_id']) && ! DB::table('category_product')->where('product_id', $id)->where('category_id', $d['category_id'])->exists()) {
                DB::table('category_product')->insert(['category_id' => $d['category_id'], 'product_id' => $id]);
            }
            if (array_key_exists('media_id', $d) && $d['media_id']) {
                $this->saveImage($id, $d['media_id']);
            }
        });
        $this->flushStore();
        $this->audit($request, 'product.update', 'product', $id);

        return response()->json(['product' => $this->full($id, $seesCost), 'message' => 'تم حفظ المنتج.']);
    }

    /** POST systempos/products/{id}/flags {is_visible?, in_dashboard?} — تشغيل/إيقاف الظهور بسرعة */
    public function flags(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['is_visible' => ['sometimes', 'boolean'], 'in_dashboard' => ['sometimes', 'boolean']]);
        DB::table('products')->where('id', $id)->exists() || abort(404, 'المنتج غير موجود.');
        if ($d) {
            DB::table('products')->where('id', $id)->update($d + ['updated_at' => now()]);
            $this->flushStore();
            $this->audit($request, 'product.flags', 'product', $id, $d);
        }

        return response()->json(['product' => $this->full($id, $this->seesCost($request)), 'message' => 'تم الحفظ.']);
    }

    /** POST systempos/products/{id}/stock {mode: add|subtract|set, qty, note} — تعديل الكمية يدوياً مع السبب */
    public function stock(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'mode' => ['required', 'in:add,subtract,set'],
            'qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'note' => ['required', 'string', 'max:300'],
        ], ['note.required' => 'اكتب سبب تعديل الكمية.', 'qty.*' => 'اكتب كمية صحيحة.']);
        \App\Services\ProductOptions::refuse($id, 'qty');
        DB::transaction(function () use ($id, $d) {
            $v = DB::table('product_variants')->where('product_id', $id)->orderBy('id')->lockForUpdate()->first() ?? abort(404, 'المنتج غير موجود.');
            $target = match ($d['mode']) {
                'add' => $v->stock_qty + $d['qty'],
                'subtract' => $v->stock_qty - $d['qty'],
                default => $d['qty'],
            };
            if ($target < 0) {
                throw ValidationException::withMessages(['qty' => "لا يمكن أن يصبح المخزون سالباً (المتوفر {$v->stock_qty})."]);
            }
            Inventory::setQty((int) $v->id, (int) $target, 'manual', null, null, $d['note']);
            External::setAvailable($id, $target);
        });
        $this->flushStore();

        return response()->json(['product' => $this->full($id, $this->seesCost($request)), 'message' => 'تم تعديل الكمية.']);
    }

    /** POST systempos/products/{id}/barcode — يولّد باركود EAN-13 داخلي (يبدأ بـ 200) */
    public function barcode(Request $request, int $id): JsonResponse
    {
        $v = DB::table('product_variants')->find(\App\Services\ProductOptions::mainId($id)) ?? abort(404, 'المنتج غير موجود.');
        $code = self::newBarcode();
        DB::table('product_variants')->where('id', $v->id)->update(['barcode' => $code, 'updated_at' => now()]);

        return response()->json(['barcode' => $code, 'product' => $this->full($id, $this->seesCost($request))]);
    }

    /** GET systempos/barcode/new — باركود جديد غير مستخدم (لنموذج المنتج الجديد) */
    public function newCode(): JsonResponse
    {
        return response()->json(['barcode' => self::newBarcode()]);
    }

    /** GET systempos/products/{id}/history — حركة المخزون وسجل السعر والتكلفة لمنتج */
    public function history(Request $request, int $id): JsonResponse
    {
        $seesCost = $this->seesCost($request);
        $moves = DB::table('pos_stock_movements as m')->leftJoin('admins as a', 'a.id', '=', 'm.admin_id')
            ->where('m.product_id', $id)->orderByDesc('m.id')->limit(100)
            ->get(['m.*', 'a.name as admin']);
        $prices = DB::table('pos_price_log as l')->leftJoin('admins as a', 'a.id', '=', 'l.admin_id')
            ->where('l.product_id', $id)->when(! $seesCost, fn ($q) => $q->where('l.field', '!=', 'cost'))
            ->orderByDesc('l.id')->limit(100)->get(['l.*', 'a.name as admin']);

        return response()->json([
            'movements' => $moves->map(fn ($m) => MovementController::row($m, $seesCost)),
            'prices' => $prices->map(fn ($l) => [
                'field' => $l->field, 'field_label' => ['price' => 'سعر البيع', 'compare' => 'السعر قبل الخصم', 'cost' => 'التكلفة'][$l->field] ?? $l->field,
                'old' => $l->old_value !== null ? (float) $l->old_value : null, 'new' => $l->new_value !== null ? (float) $l->new_value : null,
                'source' => ['systempos' => 'نقطة البيع', 'dashboard' => 'لوحة التحكم', 'purchase' => 'فاتورة شراء', 'count' => 'جرد'][$l->source] ?? $l->source,
                'admin' => $l->admin, 'at' => $l->created_at,
            ]),
        ]);
    }

    /** POST systempos/labels {items:[{id, qty}]} — بيانات ملصقات الباركود للطباعة */
    public function labels(Request $request): JsonResponse
    {
        $d = $request->validate(['items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.id' => ['required', 'integer'], 'items.*.variant_id' => ['nullable', 'integer'], 'items.*.qty' => ['required', 'integer', 'min:1', 'max:500']]);
        $ids = collect($d['items'])->pluck('id')->all();
        $rows = $this->base()->whereIn('p.id', $ids)->get(['p.id', 'p.name_ar', 'v.id as variant_id', 'v.sku', 'v.barcode', 'v.price', 'v.compare_at_price'])->keyBy('id');
        $cols = ['p.id', 'p.name_ar', 'v.id as variant_id', 'v.sku', 'v.barcode', 'v.price', 'v.compare_at_price', 'v.name_ar as variant'];
        $opts = \App\Services\ProductOptions::enabled() ? $this->base(true)->whereNotNull('v.option_key')->whereIn('v.id', collect($d['items'])->pluck('variant_id')->filter()->all())->get($cols)->keyBy('variant_id') : collect();
        $has = \App\Services\ProductOptions::among($ids);
        $out = [];
        foreach ($d['items'] as $it) {
            $r = $opts[$it['variant_id'] ?? 0] ?? (isset($has[(int) $it['id']]) ? null : ($rows[$it['id']] ?? null));   // ملصق الخيار المختار (لون…)
            if (! $r && isset($has[(int) $it['id']])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => '«'.($rows[$it['id']]->name_ar ?? 'منتج').'» له خيارات (مثل اللون): احذفه من القائمة ثم اختر الخيار من البحث.']);
            }
            if (! $r) {
                continue;
            }
            if (! $r->barcode) {   // منتج بدون باركود: نولّد له واحداً
                $r->barcode = self::newBarcode();
                DB::table('product_variants')->where('id', $r->variant_id)->update(['barcode' => $r->barcode, 'updated_at' => now()]);
            }
            $out[] = ['id' => $r->id, 'variant_id' => isset($has[(int) $r->id]) ? $r->variant_id : null, 'name' => $r->name_ar.(($r->variant ?? '') !== '' ? ' — '.$r->variant : ''), 'barcode' => $r->barcode, 'price' => (float) $r->price,
                'compare_at_price' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null, 'qty' => $it['qty']];
        }

        return response()->json(['labels' => $out, 'store' => app(\App\Services\Settings::class)->get('store')['name'] ?? '']);
    }

    // ===== أدوات =====

    private function validated(Request $request, ?int $id = null): array
    {
        $num = fn ($k) => $request->input($k) === '' ? null : $request->input($k);
        $request->merge([
            'name_ar' => trim((string) $request->input('name_ar')),
            'name_en' => trim((string) $request->input('name_en')) ?: null,
            'sku' => trim((string) $request->input('sku')) ?: null,
            'barcode' => preg_replace('/\s+/', '', (string) $request->input('barcode')) ?: null,
            'sale_price' => $num('sale_price'), 'cost' => $num('cost'),
        ]);
        $d = $request->validate([
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['nullable', 'string', 'max:200'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'sku' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/'],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'stock_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'media_id' => ['nullable', 'integer', 'exists:media,id'],
            'is_visible' => ['nullable', 'boolean'],
            'in_dashboard' => ['nullable', 'boolean'],
            'is_service' => ['nullable', 'boolean'],
        ], [
            'name_ar.required' => 'اكتب اسم المنتج.',
            'price.required' => 'اكتب سعر البيع.',
            'price.numeric' => 'السعر يجب أن يكون رقماً.',
            'sale_price.lt' => 'سعر الخصم يجب أن يكون أقل من السعر.',
            'cost.numeric' => 'التكلفة يجب أن تكون رقماً.',
            'sku.regex' => 'رمز SKU يقبل أحرفاً إنجليزية وأرقاماً و . _ - فقط.',
            'barcode.regex' => 'الباركود يقبل أحرفاً إنجليزية وأرقاماً فقط.',
            'stock_qty.*' => 'الكمية يجب أن تكون رقماً صحيحاً.',
            '*.exists' => 'عنصر مختار غير موجود.',
        ]);
        $vid = $id ? DB::table('product_variants')->where('product_id', $id)->min('id') : null;
        if ($d['sku'] && DB::table('product_variants')->where('sku', $d['sku'])->when($vid, fn ($q) => $q->where('id', '!=', $vid))->exists()) {
            throw ValidationException::withMessages(['sku' => 'رمز SKU مستخدم لمنتج آخر.']);
        }
        if ($d['barcode'] && DB::table('product_variants')->where('barcode', $d['barcode'])->when($vid, fn ($q) => $q->where('id', '!=', $vid))->exists()) {
            throw ValidationException::withMessages(['barcode' => 'هذا الباركود مستخدم لمنتج آخر.']);
        }
        if (! $request->has('cost')) {
            unset($d['cost']);
        }
        $d += ['cost' => null, 'sale_price' => null, 'is_service' => false, 'stock_qty' => 0];

        return $d;
    }

    private function productRow(array $d): array
    {
        return [
            'name_ar' => $d['name_ar'],
            'name_en' => $d['name_en'] ?? null,
            'category_id' => $d['category_id'] ?? null,
            'brand_id' => $d['brand_id'] ?? null,
            'is_visible' => (bool) ($d['is_visible'] ?? false),
            'in_dashboard' => (bool) ($d['in_dashboard'] ?? true),
            'is_service' => (bool) ($d['is_service'] ?? false),
            'updated_at' => now(),
        ];
    }

    private function saveImage(int $productId, ?int $mediaId): void
    {
        $m = $mediaId ? DB::table('media')->find($mediaId) : null;
        if (! $m) {
            return;
        }
        DB::table('product_images')->where('product_id', $productId)->where('sort_order', 0)->delete();
        DB::table('product_images')->insert(['product_id' => $productId, 'media_id' => $m->id, 'url' => $m->path, 'alt_ar' => $m->alt, 'sort_order' => 0]);
    }

    private function uniqueSlug(string $slug): string
    {
        $s = $slug;
        for ($n = 2; DB::table('products')->where('slug', $s)->exists(); $n++) {
            $s = preg_replace('/-\d+$/', '', $slug)."-$n";
        }

        return $s;
    }

    /** EAN-13 داخلي: 200 + 9 أرقام + رقم التحقق */
    public static function newBarcode(): string
    {
        do {
            $body = '200'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
            $sum = 0;
            foreach (str_split($body) as $i => $c) {
                $sum += (int) $c * ($i % 2 ? 3 : 1);
            }
            $code = $body.((10 - $sum % 10) % 10);
        } while (DB::table('product_variants')->where('barcode', $code)->exists());

        return $code;
    }

    public static function flushStore(): void
    {
        Cache::forget('sitemap.xml');
        \App\Services\Merchant::forget();
        Cache::forget(HomeSectionController::CACHE_KEY);
        Cache::forget(\App\Http\Controllers\StoreSearchController::CACHE_KEY);
    }

    private function present($rows, bool $seesCost): array
    {
        $images = DB::table('product_images')->whereIn('product_id', $rows->pluck('id'))->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url'])->groupBy('product_id');

        return $rows->map(fn ($r) => [
            'id' => (int) $r->id, 'variant_id' => (int) $r->variant_id, 'name' => $r->name_ar,
            'sku' => $r->sku, 'barcode' => $r->barcode,
            'price' => (float) $r->price, 'compare_at_price' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
            'stock' => (int) $r->stock_qty, 'low_stock' => (int) $r->low_stock_threshold,
            'category' => $r->category ?? null,
            'is_visible' => (bool) $r->is_visible, 'in_dashboard' => (bool) $r->in_dashboard, 'is_service' => (bool) $r->is_service, 'is_external' => (bool) $r->is_external,
            'image' => optional(($images[$r->id] ?? collect())->first())->url,
        ] + (($r->variant ?? null) !== null ? ['variant' => $r->variant] : []) + ($seesCost ? ['cost' => $r->cost !== null ? (float) $r->cost : null] : []))->values()->all();
    }

    public function full(int $id, bool $seesCost): array
    {
        $p = DB::table('products')->find($id) ?? abort(404, 'المنتج غير موجود.');
        $v = DB::table('product_variants')->find(\App\Services\ProductOptions::mainId($id));
        $sale = $v && $v->compare_at_price !== null;
        $img = DB::table('product_images')->where('product_id', $id)->orderBy('sort_order')->orderBy('id')->first();

        return [
            'id' => (int) $p->id, 'slug' => $p->slug, 'name_ar' => $p->name_ar, 'name_en' => $p->name_en,
            'variant_id' => $v ? (int) $v->id : null, 'sku' => $v->sku ?? null, 'barcode' => $v->barcode ?? null,
            'price' => $v ? (float) ($sale ? $v->compare_at_price : $v->price) : 0,
            'sale_price' => $sale ? (float) $v->price : null,
            'selling_price' => $v ? (float) $v->price : 0,
            'stock' => (int) ($v->stock_qty ?? 0), 'low_stock_threshold' => (int) ($v->low_stock_threshold ?? 5),
            'category_id' => $p->category_id, 'brand_id' => $p->brand_id,
            'is_visible' => (bool) $p->is_visible, 'in_dashboard' => (bool) ($p->in_dashboard ?? true), 'is_service' => (bool) ($p->is_service ?? false), 'is_external' => (bool) ($p->is_external ?? false),
            'image' => $img->url ?? null, 'media_id' => $img->media_id ?? null,
            'store_url' => $p->is_visible ? '/p/'.rawurlencode($p->slug) : null,
            'updated_at' => $p->updated_at,
        ] + ($seesCost ? ['cost' => $v && $v->cost !== null ? (float) $v->cost : null] : []);
    }
}
