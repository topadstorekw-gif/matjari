<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * المرحلة 5 — مخزون متقدم:
 * الأرقام التسلسلية والضمان (20، 21)، تاريخ الانتهاء (22)، شبكة المقاسات والألوان (30)
 */
class StockController extends Base
{
    /** GET systempos/serials?q= — البحث برقم تسلسلي/IMEI: الحالة، الفاتورة، العميل، الضمان */
    public function serials(Request $request): JsonResponse
    {
        \App\Services\Systempos\Sales::pruneSerials();
        $q = trim((string) $request->query('q', ''));
        $base = DB::table('pos_serials as sn')->leftJoin('products as p', 'p.id', '=', 'sn.product_id')->leftJoin('product_variants as v', 'v.id', '=', 'sn.variant_id')
            ->leftJoin('pos_sales as s', 's.id', '=', 'sn.sale_id')->leftJoin('pos_purchases as pu', 'pu.id', '=', 'sn.purchase_id');
        $rows = $q === '' ? $base->orderByDesc('sn.updated_at')->limit(30) : $base->where('sn.serial', 'like', '%'.addcslashes($q, '%_\\').'%')->limit(50);
        $today = self::today();

        return response()->json(['serials' => $rows->get(['sn.*', 'p.name_ar', 'v.name_ar as variant', 's.number as sale_number', 's.customer_name', 's.customer_phone', 'pu.number as purchase_number'])
            ->map(fn ($r) => [
                'id' => (int) $r->id, 'serial' => $r->serial, 'product_id' => $r->product_id, 'name' => trim($r->name_ar.($r->variant ? ' — '.$r->variant : '')),
                'status' => $r->status, 'status_label' => ['in_stock' => 'في المخزون', 'sold' => 'مباع', 'returned' => 'مرتجع'][$r->status] ?? $r->status,
                'sale_id' => $r->sale_id, 'sale_number' => $r->sale_number, 'customer' => $r->customer_name, 'phone' => $r->customer_phone,
                'purchase_id' => $r->purchase_id, 'purchase_number' => $r->purchase_number, 'sold_at' => $r->sold_at,
                'warranty_until' => $r->warranty_until, 'in_warranty' => $r->warranty_until !== null && $r->warranty_until >= $today,
            ])]);
    }

    /** DELETE systempos/serials/{id} — حذف رقم تسلسلي وضمانه يدوياً (المالك) */
    public function destroySerial(int $id): JsonResponse
    {
        DB::table('pos_serials')->where('id', $id)->delete() || abort(404, 'الرقم غير موجود.');

        return response()->json(['message' => 'تم حذف الرقم التسلسلي.']);
    }

    /** GET systempos/expiry?days=60 — بضاعة تنتهي صلاحيتها قريباً (من تواريخ الانتهاء في فواتير الشراء المستلمة) */
    public function expiry(Request $request): JsonResponse
    {
        $days = max(1, min(365, $request->integer('days', 60)));
        $today = self::today();
        $rows = DB::table('pos_purchase_items as i')->join('pos_purchases as pu', 'pu.id', '=', 'i.purchase_id')
            ->join('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->where('pu.status', 'received')->whereNotNull('i.expiry_date')->where('i.expiry_date', '<=', now('Asia/Kuwait')->addDays($days)->toDateString())
            ->where('v.stock_qty', '>', 0)->orderBy('i.expiry_date')->limit(300)
            ->get(['i.id', 'i.product_id', 'i.name', 'i.qty', 'i.expiry_date', 'pu.id as purchase_id', 'pu.number', 'v.stock_qty']);

        return response()->json(['items' => $rows->map(fn ($r) => [
            'id' => (int) $r->id, 'product_id' => $r->product_id, 'name' => $r->name, 'expiry_date' => $r->expiry_date,
            'expired' => $r->expiry_date < $today, 'days' => (int) round((strtotime($r->expiry_date) - strtotime($today)) / 86400),
            'qty' => min((int) $r->qty, (int) $r->stock_qty), 'purchase_id' => (int) $r->purchase_id, 'purchase' => $r->number,
        ]), 'days' => $days]);
    }

    /** GET systempos/products/{id}/grid — شبكة المقاسات والألوان */
    public function grid(int $id): JsonResponse
    {
        return response()->json(['grid' => $this->gridData($id)]);
    }

    /**
     * POST systempos/products/{id}/grid {sizes: [], colors: []} — يُنشئ الخيارات الناقصة (مقاس × لون)
     * أول خيار يأخذ مكان الخيار الأساسي، وهو الذي يعرضه المتجر الإلكتروني؛ الباقي يُباع في المحل
     */
    public function saveGrid(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'sizes' => ['nullable', 'array', 'max:20'], 'sizes.*' => ['nullable', 'string', 'max:40'],
            'colors' => ['nullable', 'array', 'max:20'], 'colors.*' => ['nullable', 'string', 'max:40'],
        ]);
        $clean = fn ($a) => array_values(array_unique(array_filter(array_map(fn ($x) => trim((string) $x), $a ?? []), fn ($x) => $x !== '')));
        $sizes = $clean($d['sizes'] ?? []) ?: [null];
        $colors = $clean($d['colors'] ?? []) ?: [null];
        if ($sizes === [null] && $colors === [null]) {
            throw ValidationException::withMessages(['sizes' => 'اكتب مقاساً أو لوناً واحداً على الأقل.']);
        }
        $made = DB::transaction(function () use ($id, $sizes, $colors) {
            $all = DB::table('product_variants')->where('product_id', $id)->orderBy('id')->lockForUpdate()->get();
            $main = $all->first() ?? abort(404, 'المنتج غير موجود.');
            $made = 0;
            $n = $all->count();
            foreach ($sizes as $sz) {
                foreach ($colors as $co) {
                    if ($all->first(fn ($v) => $v->option1 === $sz && $v->option2 === $co)) {
                        continue;
                    }
                    $name = implode(' / ', array_filter([$sz, $co]));
                    // المنتج بخيار واحد بدون مقاس/لون: أول مربع يصبح هو الخيار الأساسي
                    if ($all->count() === 1 && $main->option1 === null && $main->option2 === null && $made === 0) {
                        DB::table('product_variants')->where('id', $main->id)->update(['option1' => $sz, 'option2' => $co, 'name_ar' => $name, 'updated_at' => now()]);
                        $main->option1 = $sz;
                        $main->option2 = $co;
                        $made++;

                        continue;
                    }
                    do {
                        $sku = mb_substr($main->sku, 0, 50).'-'.(++$n);
                    } while (DB::table('product_variants')->where('sku', $sku)->exists());
                    $vid = DB::table('product_variants')->insertGetId([
                        'product_id' => $id, 'sku' => $sku, 'name_ar' => $name, 'option1' => $sz, 'option2' => $co,
                        'price' => $main->price, 'compare_at_price' => $main->compare_at_price, 'cost' => $main->cost,
                        'stock_qty' => 0, 'low_stock_threshold' => $main->low_stock_threshold, 'weight_grams' => $main->weight_grams,
                        'is_active' => true, 'sort_order' => $n, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $all->push((object) ['id' => $vid, 'option1' => $sz, 'option2' => $co]);
                    $made++;
                }
            }

            return $made;
        });
        $this->audit($request, 'product.grid', 'product', $id, ['made' => $made]);

        return response()->json(['grid' => $this->gridData($id), 'message' => $made ? "تمت إضافة {$made} خيار." : 'كل الخيارات موجودة.']);
    }

    /** POST systempos/products/{id}/grid/cells {cells: [{id, stock?, barcode?, price?, is_active?}], note?} — تعديل الكميات والباركود والسعر من الشبكة */
    public function saveCells(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'cells' => ['required', 'array', 'min:1', 'max:400'], 'cells.*.id' => ['required', 'integer'],
            'cells.*.stock' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'cells.*.barcode' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'cells.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'cells.*.is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['cells.*.barcode.regex' => 'الباركود يقبل أحرفاً إنجليزية وأرقاماً فقط.']);
        DB::transaction(function () use ($id, $d) {
            $vs = DB::table('product_variants')->where('product_id', $id)->lockForUpdate()->get()->keyBy('id');
            $mainId = $vs->keys()->min();
            foreach ($d['cells'] as $k => $c) {
                $v = $vs[$c['id']] ?? throw ValidationException::withMessages(["cells.$k" => 'خيار غير موجود.']);
                $up = [];
                if (array_key_exists('barcode', $c)) {
                    $bc = $c['barcode'] ?: null;
                    if ($bc && DB::table('product_variants')->where('barcode', $bc)->where('id', '!=', $v->id)->exists()) {
                        throw ValidationException::withMessages(["cells.$k.barcode" => "الباركود {$bc} مستخدم لمنتج آخر."]);
                    }
                    $up['barcode'] = $bc;
                }
                if (isset($c['price']) && $c['price'] !== null && (float) $c['price'] !== (float) $v->price && $v->compare_at_price === null) {
                    $up['price'] = round((float) $c['price'], 3);
                    Inventory::priceChanged((int) $id, (int) $v->id, 'price', (float) $v->price, (float) $c['price'], 'systempos');
                }
                if (array_key_exists('is_active', $c) && $c['is_active'] !== null && (int) $v->id !== (int) $mainId) {
                    $up['is_active'] = (bool) $c['is_active'];
                }
                if ($up) {
                    DB::table('product_variants')->where('id', $v->id)->update($up + ['updated_at' => now()]);
                }
                if (isset($c['stock']) && $c['stock'] !== null && (int) $c['stock'] !== (int) $v->stock_qty) {
                    Inventory::setQty((int) $v->id, (int) $c['stock'], 'manual', null, null, $d['note'] ?? 'شبكة المقاسات والألوان');
                }
            }
        });
        ProductController::flushStore();

        return response()->json(['grid' => $this->gridData($id), 'message' => 'تم الحفظ.']);
    }

    private function gridData(int $id): array
    {
        $p = DB::table('products')->find($id, ['id', 'name_ar']) ?? abort(404, 'المنتج غير موجود.');
        $vs = DB::table('product_variants')->where('product_id', $id)->orderBy('id')->get();
        $mainId = $vs->first()->id ?? null;

        return [
            'product' => ['id' => (int) $p->id, 'name' => $p->name_ar],
            'sizes' => $vs->pluck('option1')->filter(fn ($x) => $x !== null)->unique()->values(),
            'colors' => $vs->pluck('option2')->filter(fn ($x) => $x !== null)->unique()->values(),
            'variants' => $vs->map(fn ($v) => [
                'id' => (int) $v->id, 'size' => $v->option1, 'color' => $v->option2, 'name' => $v->name_ar, 'sku' => $v->sku, 'barcode' => $v->barcode,
                'price' => (float) $v->price, 'stock' => (int) $v->stock_qty,
                'is_active' => (bool) $v->is_active, 'is_main' => $v->id === $mainId,
            ])->values(),
            'total' => (int) $vs->sum('stock_qty'),
        ];
    }
}
