<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * فواتير الشراء (2): مسودة ← «استلام» يزيد المخزون ويحدّث متوسط التكلفة
 * توزيع الشحن والجمارك والخصم على التكلفة (3) حسب قيمة كل بند
 */
class PurchaseController extends Base
{
    /** GET systempos/purchases?status=&supplier=&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $per = 30;
        $q = trim((string) $request->query('q', ''));
        $base = DB::table('pos_purchases as pu')->leftJoin('pos_suppliers as s', 's.id', '=', 'pu.supplier_id')
            ->when($request->filled('status'), fn ($w) => $w->where('pu.status', $request->query('status')))
            ->when($request->filled('supplier'), fn ($w) => $w->where('pu.supplier_id', $request->integer('supplier')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('pu.number', 'like', "%$q%")->orWhere('pu.supplier_ref', 'like', "%$q%")->orWhere('s.name', 'like', "%$q%")));
        $total = (clone $base)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($request->integer('page', 1), $pages));
        $rows = $base->orderByDesc('pu.id')->offset(($page - 1) * $per)->limit($per)
            ->get(['pu.*', 's.name as supplier']);
        $counts = DB::table('pos_purchase_items')->whereIn('purchase_id', $rows->pluck('id'))->groupBy('purchase_id')->pluck(DB::raw('SUM(qty)'), 'purchase_id');
        $paid = $this->paidMap($rows->pluck('id')->all());

        return response()->json([
            'purchases' => $rows->map(fn ($p) => $this->summary($p, (int) ($counts[$p->id] ?? 0), $paid[$p->id] ?? 0)),
            'total' => $total, 'page' => $page, 'pages' => $pages,
        ]);
    }

    /** GET systempos/purchases/{id} */
    public function show(int $id): JsonResponse
    {
        return response()->json(['purchase' => $this->full($id)]);
    }

    /** POST systempos/purchases — مسودة جديدة (أو استلام مباشر مع receive=1) */
    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request);
        $id = DB::transaction(function () use ($d, $request) {
            $id = DB::table('pos_purchases')->insertGetId($this->row($d) + [
                'status' => 'draft', 'created_by' => $this->adminId($request), 'created_at' => now(),
            ]);
            DB::table('pos_purchases')->where('id', $id)->update(['number' => Inventory::number('pos_purchases', 'PO', $id)]);
            $this->saveItems($id, $d);
            if ($request->boolean('receive')) {
                $this->doReceive($id, $request);
            }

            return $id;
        });
        $this->audit($request, 'purchase.create', 'purchase', $id);

        return response()->json(['purchase' => $this->full($id), 'message' => $request->boolean('receive') ? 'تم استلام الفاتورة وإضافة الكميات للمخزون.' : 'تم حفظ الفاتورة كمسودة.'], 201);
    }

    /** POST systempos/purchases/{id} — تعديل المسودة فقط */
    public function update(Request $request, int $id): JsonResponse
    {
        $p = DB::table('pos_purchases')->find($id) ?? abort(404, 'الفاتورة غير موجودة.');
        if ($p->status !== 'draft') {
            // بعد الاستلام: يمكن تعديل رقم فاتورة المورد والموعد والملاحظات فقط
            $d = $request->validate(['supplier_ref' => ['nullable', 'string', 'max:60'], 'due_date' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:1000']]);
            DB::table('pos_purchases')->where('id', $id)->update($d + ['updated_at' => now()]);

            return response()->json(['purchase' => $this->full($id), 'message' => 'تم الحفظ.']);
        }
        $d = $this->validated($request);
        DB::transaction(function () use ($id, $d, $request) {
            DB::table('pos_purchases')->where('id', $id)->update($this->row($d));
            DB::table('pos_purchase_items')->where('purchase_id', $id)->delete();
            $this->saveItems($id, $d);
            if ($request->boolean('receive')) {
                $this->doReceive($id, $request);
            }
        });

        return response()->json(['purchase' => $this->full($id), 'message' => $request->boolean('receive') ? 'تم استلام الفاتورة وإضافة الكميات للمخزون.' : 'تم حفظ المسودة.']);
    }

    /** POST systempos/purchases/{id}/receive {pay_amount?, pay_method?} — استلام البضاعة */
    public function receive(Request $request, int $id): JsonResponse
    {
        DB::transaction(fn () => $this->doReceive($id, $request));
        $this->audit($request, 'purchase.receive', 'purchase', $id);

        return response()->json(['purchase' => $this->full($id), 'message' => 'تم استلام الفاتورة وإضافة الكميات للمخزون.']);
    }

    /** POST systempos/purchases/{id}/cancel — المسودة تُلغى، والمستلمة ترجع كمياتها من المخزون */
    public function cancel(Request $request, int $id): JsonResponse
    {
        DB::transaction(function () use ($id) {
            $p = DB::table('pos_purchases')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الفاتورة غير موجودة.');
            if ($p->status === 'cancelled') {
                return;
            }
            if ($p->status === 'received') {
                if (DB::table('pos_supplier_payments')->where('purchase_id', $id)->exists()) {
                    throw ValidationException::withMessages(['purchase' => 'على الفاتورة دفعات مسجلة. احذف الدفعات أولاً من كشف حساب المورد.']);
                }
                $items = DB::table('pos_purchase_items')->where('purchase_id', $id)->whereNotNull('variant_id')->get();
                $short = [];
                foreach ($items as $it) {
                    $v = DB::table('product_variants')->where('id', $it->variant_id)->lockForUpdate()->first();
                    if (! $v || $v->stock_qty < $it->qty) {
                        $short[] = $it->name.' (المتوفر '.($v->stock_qty ?? 0).')';
                    }
                }
                if ($short) {
                    throw ValidationException::withMessages(['purchase' => 'لا يمكن الإلغاء، الكمية بيعت جزئياً: '.implode('، ', $short)]);
                }
                foreach ($items as $it) {
                    $v = DB::table('product_variants')->find($it->variant_id);
                    $left = (int) $v->stock_qty - (int) $it->qty;
                    // نعكس أثر الفاتورة على متوسط التكلفة
                    $cost = $v->cost !== null && $left > 0 ? max(0, round(((int) $v->stock_qty * (float) $v->cost - (int) $it->qty * (float) $it->landed_cost) / $left, 3)) : $v->cost;
                    DB::table('product_variants')->where('id', $v->id)->update(['stock_qty' => $left, 'cost' => $cost, 'updated_at' => now()]);
                    Inventory::priceChanged((int) $v->product_id, (int) $v->id, 'cost', $v->cost !== null ? (float) $v->cost : null, $cost !== null ? (float) $cost : null, 'purchase');
                    Inventory::log((int) $v->id, -(int) $it->qty, 'purchase_cancel', 'purchase', $id, $p->number, (float) $it->landed_cost);
                }
            }
            DB::table('pos_purchases')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
        });
        $this->audit($request, 'purchase.cancel', 'purchase', $id);

        return response()->json(['purchase' => $this->full($id), 'message' => 'تم إلغاء الفاتورة.']);
    }

    /** DELETE systempos/purchases/{id} — حذف مسودة */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $p = DB::table('pos_purchases')->find($id) ?? abort(404, 'الفاتورة غير موجودة.');
        if ($p->status === 'received') {
            throw ValidationException::withMessages(['purchase' => 'الفاتورة المستلمة لا تُحذف. استخدم «إلغاء الفاتورة».']);
        }
        DB::table('pos_purchases')->where('id', $id)->delete();
        $this->audit($request, 'purchase.delete', 'purchase', $id);

        return response()->json(['message' => 'تم حذف الفاتورة.']);
    }

    // ===== أدوات =====

    private function doReceive(int $id, Request $request): void
    {
        $p = DB::table('pos_purchases')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الفاتورة غير موجودة.');
        if ($p->status !== 'draft') {
            throw ValidationException::withMessages(['purchase' => 'الفاتورة '.($p->status === 'received' ? 'مستلمة' : 'ملغاة').' مسبقاً.']);
        }
        $items = DB::table('pos_purchase_items')->where('purchase_id', $id)->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'أضف منتجاً واحداً على الأقل.']);
        }
        // توزيع (الشحن + الجمارك − الخصم) على البنود حسب قيمتها
        $sub = (float) $p->subtotal;
        $spread = (float) $p->extras_total - (float) $p->discount;
        foreach ($items as $it) {
            $share = $sub > 0 ? ((float) $it->line_total / $sub) * $spread : 0;
            $landed = max(0, round((float) $it->unit_cost + ($it->qty > 0 ? $share / $it->qty : 0), 3));
            DB::table('pos_purchase_items')->where('id', $it->id)->update(['landed_cost' => $landed]);
            if ($it->variant_id) {
                $isService = DB::table('products')->where('id', $it->product_id)->value('is_service');
                if (! $isService) {
                    Inventory::receive((int) $it->variant_id, (int) $it->qty, $landed, 'purchase', 'purchase', $id, $p->number);
                }
            }
        }
        DB::table('pos_purchases')->where('id', $id)->update(['status' => 'received', 'received_at' => now(), 'updated_at' => now()]);
        // دفعة عند الاستلام (اختياري)
        $pay = round((float) $request->input('pay_amount', 0), 3);
        if ($pay > 0 && $p->supplier_id) {
            $method = in_array($request->input('pay_method'), array_keys(SupplierController::METHODS), true) ? $request->input('pay_method') : 'cash';
            $payId = DB::table('pos_supplier_payments')->insertGetId([
                'supplier_id' => $p->supplier_id, 'purchase_id' => $id, 'amount' => min($pay, (float) $p->total), 'method' => $method,
                'paid_on' => self::today(), 'note' => 'دفعة عند الاستلام', 'admin_id' => $this->adminId($request), 'created_at' => now(),
            ]);
            SupplierController::ledger($payId, $request->integer('pay_account_id') ?: null);
        }
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'supplier_id' => ['nullable', 'integer', 'exists:pos_suppliers,id'],
            'supplier_ref' => ['nullable', 'string', 'max:60'],
            'purchase_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'extras' => ['nullable', 'array', 'max:10'],
            'extras.*.label' => ['required', 'string', 'max:60'],
            'extras.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:999999'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ], [
            'items.required' => 'أضف منتجاً واحداً على الأقل.',
            'items.min' => 'أضف منتجاً واحداً على الأقل.',
            'items.*.qty.*' => 'اكتب كمية صحيحة لكل منتج.',
            'items.*.unit_cost.*' => 'اكتب سعر الشراء لكل منتج.',
            'extras.*.label.required' => 'اكتب اسم المصروف (شحن، جمارك…).',
            'extras.*.amount.*' => 'اكتب مبلغ المصروف.',
            'supplier_id.exists' => 'المورد غير موجود.',
        ]);
        $sub = 0;
        foreach ($d['items'] as $it) {
            $sub += $it['qty'] * $it['unit_cost'];
        }
        $extras = array_values(array_filter(array_map(fn ($e) => ['label' => trim($e['label']), 'amount' => round((float) $e['amount'], 3)], $d['extras'] ?? []), fn ($e) => $e['amount'] > 0));
        $d['subtotal'] = round($sub, 3);
        $d['extras'] = $extras;
        $d['extras_total'] = round(array_sum(array_column($extras, 'amount')), 3);
        $d['discount'] = round((float) ($d['discount'] ?? 0), 3);
        if ($d['discount'] > $d['subtotal'] + $d['extras_total']) {
            throw ValidationException::withMessages(['discount' => 'الخصم أكبر من قيمة الفاتورة.']);
        }
        $d['total'] = round($d['subtotal'] + $d['extras_total'] - $d['discount'], 3);

        return $d;
    }

    private function row(array $d): array
    {
        return [
            'supplier_id' => $d['supplier_id'] ?? null, 'supplier_ref' => $d['supplier_ref'] ?? null,
            'purchase_date' => $d['purchase_date'] ?? self::today(), 'due_date' => $d['due_date'] ?? null,
            'notes' => $d['notes'] ?? null, 'subtotal' => $d['subtotal'], 'extras' => json_encode($d['extras'], JSON_UNESCAPED_UNICODE),
            'extras_total' => $d['extras_total'], 'discount' => $d['discount'], 'total' => $d['total'], 'updated_at' => now(),
        ];
    }

    private function saveItems(int $id, array $d): void
    {
        $products = DB::table('products as p')->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->whereIn('p.id', collect($d['items'])->pluck('product_id'))->get(['p.id', 'p.name_ar', 'v.id as variant_id', 'v.price', 'v.compare_at_price'])->keyBy('id');
        foreach ($d['items'] as $it) {
            $p = $products[$it['product_id']];
            DB::table('pos_purchase_items')->insert([
                'purchase_id' => $id, 'product_id' => $p->id, 'variant_id' => $p->variant_id, 'name' => $p->name_ar,
                'qty' => $it['qty'], 'unit_cost' => round($it['unit_cost'], 3), 'line_total' => round($it['qty'] * $it['unit_cost'], 3),
            ]);
            // تحديث سعر البيع من فاتورة الشراء (اختياري)
            if (isset($it['price']) && $it['price'] !== null && round((float) $it['price'], 3) !== round((float) $p->price, 3) && $p->compare_at_price === null) {
                DB::table('product_variants')->where('id', $p->variant_id)->update(['price' => round($it['price'], 3), 'updated_at' => now()]);
                Inventory::priceChanged((int) $p->id, (int) $p->variant_id, 'price', (float) $p->price, (float) $it['price'], 'purchase');
            }
        }
    }

    private function paidMap(array $ids): array
    {
        return $ids ? DB::table('pos_supplier_payments')->whereIn('purchase_id', $ids)->groupBy('purchase_id')->pluck(DB::raw('SUM(amount)'), 'purchase_id')->map(fn ($x) => (float) $x)->all() : [];
    }

    private function summary(object $p, int $units, float $paid): array
    {
        return [
            'id' => (int) $p->id, 'number' => $p->number, 'supplier_id' => $p->supplier_id, 'supplier' => $p->supplier ?? null,
            'supplier_ref' => $p->supplier_ref, 'purchase_date' => $p->purchase_date, 'due_date' => $p->due_date,
            'status' => $p->status, 'status_label' => ['draft' => 'مسودة', 'received' => 'مستلمة', 'cancelled' => 'ملغاة'][$p->status] ?? $p->status,
            'subtotal' => self::money($p->subtotal), 'extras_total' => self::money($p->extras_total), 'discount' => self::money($p->discount),
            'total' => self::money($p->total), 'units' => $units, 'paid_linked' => round($paid, 3),
            'received_at' => $p->received_at, 'created_at' => $p->created_at,
        ];
    }

    private function full(int $id): array
    {
        $p = DB::table('pos_purchases as pu')->leftJoin('pos_suppliers as s', 's.id', '=', 'pu.supplier_id')->leftJoin('admins as a', 'a.id', '=', 'pu.created_by')
            ->where('pu.id', $id)->first(['pu.*', 's.name as supplier', 'a.name as created_by_name']) ?? abort(404, 'الفاتورة غير موجودة.');
        $items = DB::table('pos_purchase_items as i')
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->where('i.purchase_id', $id)->orderBy('i.id')
            ->get(['i.*', 'v.barcode', 'v.sku', 'v.price', 'v.stock_qty']);
        $payments = DB::table('pos_supplier_payments')->where('purchase_id', $id)->orderBy('id')->get();
        $paid = (float) $payments->sum('amount');

        return $this->summary($p, (int) $items->sum('qty'), $paid) + [
            'notes' => $p->notes, 'created_by' => $p->created_by_name,
            'extras' => json_decode($p->extras ?? '[]', true) ?: [],
            'items' => $items->map(fn ($i) => [
                'id' => (int) $i->id, 'product_id' => $i->product_id, 'variant_id' => $i->variant_id, 'name' => $i->name,
                'barcode' => $i->barcode, 'sku' => $i->sku, 'qty' => (int) $i->qty, 'unit_cost' => self::money($i->unit_cost),
                'landed_cost' => self::money($i->landed_cost), 'line_total' => self::money($i->line_total),
                'price' => $i->price !== null ? (float) $i->price : null, 'stock' => $i->stock_qty !== null ? (int) $i->stock_qty : null,
            ]),
            'payments' => $payments->map(fn ($x) => ['id' => (int) $x->id, 'amount' => self::money($x->amount), 'method' => $x->method,
                'method_label' => SupplierController::METHODS[$x->method] ?? $x->method, 'paid_on' => $x->paid_on, 'note' => $x->note]),
        ];
    }
}
