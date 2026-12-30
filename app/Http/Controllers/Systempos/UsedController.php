<?php

namespace App\Http\Controllers\Systempos;

use App\Http\Controllers\Admin\ProductController as AdminProducts;
use App\Services\Systempos\Inventory;
use App\Support\Has;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الأجهزة المستعملة (#pos/used): كل جهاز منتج عادي في المخزون (تكلفة بمتوسط التكلفة، يدخل رأس المال والأرباح،
 * ويُباع من شاشة البيع)، لكنه مخفي من المتجر (is_visible=false) ومن قائمة منتجات اللوحة (in_dashboard=false).
 * products.is_used + used_ram + used_serials (سطر لكل جهاز). السيريال المباع = pos_serials status=sold لنفس المنتج.
 */
class UsedController extends Base
{
    /** GET systempos/used?q=&status=in|sold|all */
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $seesCost = $this->seesCost($request);
        $rows = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->where('p.is_used', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('p.name_ar', 'like', "%$q%")->orWhere('p.used_serials', 'like', "%$q%")
                ->orWhereExists(fn ($e) => $e->from('pos_serials as ps')->whereColumn('ps.product_id', 'p.id')->where('ps.serial', 'like', "%$q%"))
                ->orWhere('p.used_ram', 'like', "%$q%")->orWhere('v.barcode', $q)))
            // مع البحث: كل الأجهزة (المتوفرة والمباعة) حتى يظهر الجهاز بالسيريال/IMEI بعد بيعه
            ->when($q === '' && $request->query('status', 'in') === 'in', fn ($w) => $w->where('v.stock_qty', '>', 0))
            ->when($q === '' && $request->query('status') === 'sold', fn ($w) => $w->where('v.stock_qty', '<=', 0))
            ->orderByDesc('p.created_at')->orderByDesc('p.id')->limit(300)
            ->get(['p.id', 'p.name_ar', 'p.used_ram', 'p.used_serials', 'p.warranty_months', 'p.created_at', 'v.id as variant_id', 'v.price', 'v.cost', 'v.stock_qty', 'v.barcode']);
        $sold = $this->soldSerials($rows->pluck('id')->all());
        $imgs = $this->images($rows->pluck('id')->all());
        $all = DB::table('products as p')->join('product_variants as v', 'v.product_id', '=', 'p.id')->where('p.is_used', true)->where('v.stock_qty', '>', 0)
            ->selectRaw('COALESCE(SUM(v.stock_qty),0) n, COALESCE(SUM(v.stock_qty * COALESCE(v.cost,0)),0) c, COALESCE(SUM(v.stock_qty * v.price),0) s')->first();

        return response()->json([
            'devices' => $rows->map(fn ($r) => $this->row($r, $sold[$r->id] ?? [], $seesCost, $imgs[$r->id] ?? null, $q))->values(),
            'summary' => ['count' => (int) $all->n, 'sell' => round((float) $all->s, 3)] + ($seesCost ? ['capital' => round((float) $all->c, 3)] : []),
        ]);
    }

    /** POST systempos/used {name, cost, price, qty, ram, serials} */
    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request);
        $id = DB::transaction(function () use ($d) {
            $slug = 'used-'.Str::lower(Str::random(10));
            $id = DB::table('products')->insertGetId([
                'name_ar' => $d['name'], 'slug' => $slug, 'is_visible' => false, 'in_dashboard' => false, 'is_service' => false,
                'is_used' => true, 'used_ram' => $d['ram'], 'used_serials' => $d['serials'] ? implode("\n", $d['serials']) : null,
                'warranty_months' => $d['warranty_months'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $vid = DB::table('product_variants')->insertGetId([
                'product_id' => $id, 'sku' => 'U'.$id.'-'.Str::upper(Str::random(4)), 'barcode' => $this->barcode($d['serials']),
                'price' => $d['price'], 'cost' => null, 'stock_qty' => 0, 'low_stock_threshold' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Inventory::receive($vid, $d['qty'], $d['cost'], 'new', null, null, 'جهاز مستعمل');
            $this->image($id, $d);

            return $id;
        });
        $this->audit($request, 'used.create', 'product', $id, ['name' => $d['name']]);

        return response()->json(['device' => $this->one($id, $request), 'message' => 'تمت إضافة الجهاز.'], 201);
    }

    /** POST systempos/used/{id} — تعديل؛ الكمية الجديدة تُسجَّل كحركة مخزون (زيادة بسعر الشراء، نقص = تعديل يدوي) */
    public function update(Request $request, int $id): JsonResponse
    {
        $p = DB::table('products')->where('id', $id)->where('is_used', true)->first() ?? abort(404, 'الجهاز غير موجود.');
        \App\Services\ProductOptions::refuse($id, 'qty');
        $d = $this->validated($request, $id);
        DB::transaction(function () use ($d, $id) {
            $v = DB::table('product_variants')->where('product_id', $id)->orderBy('id')->lockForUpdate()->first();
            DB::table('products')->where('id', $id)->update([
                'name_ar' => $d['name'], 'used_ram' => $d['ram'], 'used_serials' => $d['serials'] ? implode("\n", $d['serials']) : null,
                'warranty_months' => $d['warranty_months'], 'updated_at' => now(),
            ]);
            DB::table('product_variants')->where('id', $v->id)->update(['price' => $d['price'], 'cost' => $d['cost'], 'barcode' => $this->barcode($d['serials'], $v->id), 'updated_at' => now()]);
            $diff = $d['qty'] - (int) $v->stock_qty;
            if ($diff > 0) {
                Inventory::receive($v->id, $diff, $d['cost'], 'manual', null, null, 'جهاز مستعمل');
            } elseif ($diff < 0) {
                Inventory::setQty($v->id, $d['qty'], 'manual', null, null, 'جهاز مستعمل');
            }
            $this->image($id, $d);
        });
        $this->audit($request, 'used.update', 'product', $id, ['name' => $d['name']]);

        return response()->json(['device' => $this->one($id, $request), 'message' => 'تم الحفظ.']);
    }

    /** DELETE systempos/used/{id} — حذف (الفواتير السابقة تبقى باسمه وسعره) */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $p = DB::table('products')->where('id', $id)->where('is_used', true)->first() ?? abort(404, 'الجهاز غير موجود.');
        DB::transaction(fn () => AdminProducts::deleteProducts([$id]));
        $this->audit($request, 'used.delete', 'product', $id, ['name' => $p->name_ar]);

        return response()->json(['message' => 'تم حذف الجهاز.']);
    }

    private function validated(Request $request, ?int $id = null): array
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'ram' => trim((string) $request->input('ram')) ?: null,
        ]);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'cost' => ['required', 'numeric', 'min:0', 'max:999999'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'qty' => ['required', 'integer', 'min:'.($id ? 0 : 1), 'max:10000'],
            'ram' => ['nullable', 'string', 'max:20'],
            'serials' => ['nullable'],
            'warranty' => ['nullable', 'boolean'],
            'warranty_months' => [$request->boolean('warranty') ? 'required' : 'nullable', 'integer', 'min:'.($request->boolean('warranty') ? 1 : 0), 'max:120'],
            'media_id' => ['nullable', 'integer', 'exists:media,id'],
            'remove_image' => ['nullable', 'boolean'],
        ], [
            'media_id.exists' => 'الصورة غير موجودة، ارفعها مرة ثانية.',
            'name.required' => 'اكتب اسم الجهاز.',
            'cost.required' => 'اكتب سعر الشراء.',
            'price.required' => 'اكتب سعر البيع.',
            '*.numeric' => 'يجب أن يكون رقماً.',
            'warranty_months.*' => 'اكتب مدة الضمان بالأشهر (من 1 إلى 120).',
            'qty.*' => 'الكمية يجب أن تكون رقماً صحيحاً'.($id ? '.' : ' (1 أو أكثر).'),
        ]);
        $raw = is_array($d['serials'] ?? null) ? implode("\n", $d['serials']) : (string) ($d['serials'] ?? '');
        $sn = array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, 80), preg_split('/[\n,،]+/u', $raw)), fn ($x) => $x !== '')));
        if (count($sn) > 500) {
            throw ValidationException::withMessages(['serials' => 'عدد السيريالات كبير جداً.']);
        }
        $d['serials'] = $sn;
        $d['cost'] = round((float) $d['cost'], 3);
        $d['price'] = round((float) $d['price'], 3);
        $d['qty'] = (int) $d['qty'];
        // الضمان مطفي ← بدون مدة (لا يظهر الضمان في الفاتورة، IMEI يظهر دائماً)
        $d['warranty_months'] = $request->has('warranty') && ! $request->boolean('warranty') ? null : ((int) ($d['warranty_months'] ?? 0) ?: null);

        return $d;
    }

    /** صورة الجهاز: صورة جديدة من مكتبة الوسائط (media_id) أو حذفها (remove_image) */
    private function image(int $id, array $d): void
    {
        $m = ! empty($d['media_id']) ? DB::table('media')->find($d['media_id']) : null;
        if (! $m && empty($d['remove_image'])) {
            return;
        }
        DB::table('product_images')->where('product_id', $id)->delete();
        if ($m) {
            DB::table('product_images')->insert(['product_id' => $id, 'media_id' => $m->id, 'url' => $m->path, 'alt_ar' => $m->alt, 'sort_order' => 0]);
        }
    }

    /** جهاز واحد بسيريال واحد: السيريال يصبح الباركود (يُمسح في شاشة البيع) إن لم يكن مستخدماً */
    private function barcode(array $serials, ?int $vid = null): ?string
    {
        $s = count($serials) === 1 ? $serials[0] : null;
        if (! $s || ! preg_match('/^[A-Za-z0-9._-]{3,64}$/', $s)) {
            return null;
        }

        return DB::table('product_variants')->where('barcode', $s)->when($vid, fn ($q) => $q->where('id', '!=', $vid))->exists() ? null : $s;
    }

    /** @return array<int, array<string, array{id: int, number: string}|null>> المنتج => [السيريال المباع => فاتورة البيع] */
    private function soldSerials(array $ids): array
    {
        if (! $ids || ! Has::table('pos_serials')) {
            return [];
        }

        return DB::table('pos_serials as ps')->leftJoin('pos_sales as s', 's.id', '=', 'ps.sale_id')->whereIn('ps.product_id', $ids)->where('ps.status', 'sold')
            ->get(['ps.product_id', 'ps.serial', 's.id as sale_id', 's.number'])
            ->groupBy('product_id')->map(fn ($g) => $g->mapWithKeys(fn ($x) => [$x->serial => $x->sale_id ? ['id' => (int) $x->sale_id, 'number' => $x->number] : null])->all())->all();
    }

    /** @return array<int, string> المنتج => رابط أول صورة */
    private function images(array $ids): array
    {
        return $ids ? DB::table('product_images')->whereIn('product_id', $ids)->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url'])
            ->unique('product_id')->mapWithKeys(fn ($i) => [$i->product_id => '/'.ltrim((string) $i->url, '/')])->all() : [];
    }

    private function row(object $r, array $sold, bool $seesCost, ?string $image = null, string $q = ''): array
    {
        $all = array_values(array_filter(preg_split('/\n/', (string) $r->used_serials)));
        $soldSn = array_map('strval', array_keys($sold));
        // البحث بالسيريال/IMEI: الأرقام المطابقة مع حالتها (متوفر / مباع ← فاتورة البيع)
        $match = $q === '' ? [] : array_values(array_filter(array_unique(array_merge($all, $soldSn)), fn ($s) => mb_stripos($s, $q) !== false));

        return [
            'id' => (int) $r->id, 'variant_id' => (int) $r->variant_id, 'name' => $r->name_ar, 'ram' => $r->used_ram,
            'serials' => $all, 'available' => array_values(array_diff($all, $soldSn)), 'sold' => array_values(array_intersect($all, $soldSn)),
            'sold_in' => (object) array_filter($sold), 'match' => array_slice($match, 0, 6),
            'warranty_months' => $r->warranty_months !== null ? (int) $r->warranty_months : null,
            'price' => (float) $r->price, 'barcode' => $r->barcode ?? null, 'stock' => (int) $r->stock_qty, 'date' => substr((string) $r->created_at, 0, 10), 'image' => $image,
        ] + ($seesCost ? ['cost' => $r->cost !== null ? (float) $r->cost : null] : []);
    }

    private function one(int $id, Request $request): array
    {
        $r = DB::table('products as p')->join('product_variants as v', 'v.product_id', '=', 'p.id')->where('p.id', $id)->orderBy('v.id')
            ->first(['p.id', 'p.name_ar', 'p.used_ram', 'p.used_serials', 'p.warranty_months', 'p.created_at', 'v.id as variant_id', 'v.price', 'v.cost', 'v.stock_qty', 'v.barcode']);

        return $this->row($r, $this->soldSerials([$id])[$id] ?? [], $this->seesCost($request), $this->images([$id])[$id] ?? null);
    }
}
