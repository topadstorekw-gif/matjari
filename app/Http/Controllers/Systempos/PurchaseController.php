<?php

namespace App\Http\Controllers\Systempos;

use App\Services\External;
use App\Services\Systempos\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * فواتير الشراء (2): مسودة ← (أمر شراء للمورد = شحنة قادمة) ← «استلام» يزيد المخزون ويحدّث متوسط التكلفة
 * توزيع الشحن والجمارك والخصم على التكلفة (3) حسب قيمة كل بند
 * المرحلة 5: أمر الشراء PDF وواتساب للمورد (6)، إشعار طلبات الحجز عند الوصول (10)،
 * تاريخ الانتهاء (22) والأرقام التسلسلية (20) عند الاستلام
 */
class PurchaseController extends Base
{
    public const STATUSES = ['draft' => 'مسودة', 'ordered' => 'أمر شراء · قادمة', 'received' => 'مستلمة', 'cancelled' => 'ملغاة'];

    /** GET systempos/purchases?status=&supplier=&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $per = 30;
        $q = trim((string) $request->query('q', ''));
        $base = DB::table('pos_purchases as pu')->leftJoin('pos_suppliers as s', 's.id', '=', 'pu.supplier_id')
            ->when($request->filled('status'), fn ($w) => $w->where('pu.status', $request->query('status')))
            ->when($request->filled('supplier'), fn ($w) => $w->where('pu.supplier_id', $request->integer('supplier')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('pu.number', 'like', "%$q%")->orWhere('pu.supplier_ref', 'like', "%$q%")->orWhere('s.name', 'like', "%$q%")
                // اسم المنتج أو IMEI/السيريال داخل الفاتورة
                ->orWhereExists(fn ($e) => $e->from('pos_purchase_items as i')->whereColumn('i.purchase_id', 'pu.id')
                    ->where(fn ($y) => $y->where('i.name', 'like', "%$q%")->orWhereRaw('LOWER(CAST(i.serials AS CHAR)) LIKE ?', ['%'.mb_strtolower($q).'%'])))));
        $total = (clone $base)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($request->integer('page', 1), $pages));
        $rows = $base->orderByDesc('pu.id')->offset(($page - 1) * $per)->limit($per)
            ->get(['pu.*', 's.name as supplier']);
        $counts = DB::table('pos_purchase_items')->whereIn('purchase_id', $rows->pluck('id'))->groupBy('purchase_id')->pluck(DB::raw('SUM(qty)'), 'purchase_id');
        $paid = $this->paidMap($rows->pluck('id')->all());

        $hits = $q !== '' ? self::hits($rows->pluck('id')->all(), $q) : [];

        return response()->json([
            'purchases' => $rows->map(fn ($p) => $this->summary($p, (int) ($counts[$p->id] ?? 0), $paid[$p->id] ?? 0) + ($q !== '' ? ['hits' => $hits[$p->id] ?? []] : [])),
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
        if (! in_array($p->status, ['draft', 'ordered'], true)) {
            // بعد الاستلام: يمكن تعديل رقم فاتورة المورد والموعد والملاحظات فقط
            $d = $request->validate(['supplier_ref' => ['nullable', 'string', 'max:60'], 'due_date' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:1000']]);
            DB::table('pos_purchases')->where('id', $id)->update($d + ['updated_at' => now()]);

            return response()->json(['purchase' => $this->full($id), 'message' => 'تم الحفظ.']);
        }
        $d = $this->validated($request);
        DB::transaction(function () use ($id, $d, $request, $p) {
            DB::table('pos_purchases')->where('id', $id)->update($this->row($d) + ($p->status === 'ordered' && $request->has('expected_at') ? ['expected_at' => $request->input('expected_at') ?: null] : []));
            DB::table('pos_purchase_items')->where('purchase_id', $id)->delete();
            $this->saveItems($id, $d);
            if ($request->boolean('receive')) {
                $this->doReceive($id, $request);
            }
        });

        return response()->json(['purchase' => $this->full($id), 'message' => $request->boolean('receive') ? 'تم استلام الفاتورة وإضافة الكميات للمخزون.' : 'تم الحفظ.']);
    }

    /** POST systempos/purchases/{id}/order {expected_at?} — المسودة تصبح «أمر شراء» أُرسل للمورد */
    public function order(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['expected_at' => ['nullable', 'date']], ['expected_at.date' => 'تاريخ الوصول غير صحيح.']);
        $p = DB::table('pos_purchases')->find($id) ?? abort(404, 'الفاتورة غير موجودة.');
        if (! in_array($p->status, ['draft', 'ordered'], true)) {
            throw ValidationException::withMessages(['purchase' => 'الفاتورة مستلمة أو ملغاة.']);
        }
        DB::table('pos_purchases')->where('id', $id)->update([
            'status' => 'ordered', 'expected_at' => $d['expected_at'] ?? $p->expected_at, 'ordered_at' => $p->ordered_at ?? now(),
            'share_key' => $p->share_key ?? \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(24)), 'updated_at' => now(),
        ]);
        $this->audit($request, 'purchase.order', 'purchase', $id);

        return response()->json(['purchase' => $this->full($id), 'message' => 'تم تحويلها إلى أمر شراء. أرسلها للمورد بالواتساب.']);
    }

    /** GET systempos/purchases/{id}/pdf — أمر الشراء PDF (بدون التكلفة الفعلية) */
    public function pdf(int $id)
    {
        return self::pdfResponse($this->full($id));
    }

    /** GET /po/{key} — رابط أمر الشراء للمورد (من رسالة الواتساب) */
    public function shared(string $key)
    {
        $id = DB::table('pos_purchases')->where('share_key', $key)->whereIn('status', ['ordered', 'received'])->value('id') ?? abort(404);

        return self::pdfResponse($this->full((int) $id));
    }

    private static function pdfResponse(array $p)
    {
        $st = app(\App\Services\Settings::class)->get('store');
        $html = view('pos-purchase-pdf', ['p' => $p, 'store' => $st])->render();
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => \App\Services\InvoicePdf::tempDir(),
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 14,
            'fontDir' => [resource_path('fonts')],
            'fontdata' => ['tajawal' => ['R' => 'Tajawal-Regular.ttf', 'B' => 'Tajawal-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75]],
            'default_font' => 'tajawal', 'directionality' => 'rtl', 'autoScriptToLang' => false, 'autoLangToFont' => false, 'enableImports' => false,
        ]);
        $mpdf->SetTitle('أمر شراء '.$p['number']);
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$p['number'].'.pdf"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** الكمية القادمة لكل متغير (أوامر شراء لم تُستلم) */
    public static function incomingQty(array $variantIds = []): array
    {
        return DB::table('pos_purchase_items as i')->join('pos_purchases as pu', 'pu.id', '=', 'i.purchase_id')->where('pu.status', 'ordered')
            ->when($variantIds, fn ($q) => $q->whereIn('i.variant_id', $variantIds))->whereNotNull('i.variant_id')
            ->groupBy('i.variant_id')->selectRaw('i.variant_id, SUM(i.qty) as n')->pluck('n', 'variant_id')->map(fn ($x) => (int) $x)->all();
    }

    /**
     * طلبات تنتظر هذه البضاعة (10): طلبات المتجر بالحجز المسبق + طلبات المحل الخاصة/الحجوزات المفتوحة
     * تُعرض بعد الاستلام مع زر واتساب لكل عميل
     */
    public static function waiting(array $productIds): array
    {
        if (! $productIds) {
            return [];
        }
        $out = [];
        if (\App\Support\Has::column('order_items', 'preorder')) {
            $orders = DB::table('orders as o')->join('order_items as i', 'i.order_id', '=', 'o.id')
                ->where('i.preorder', true)->whereIn('i.product_id', $productIds)->whereIn('o.status', ['new', 'processing', 'on_hold'])
                ->groupBy('o.id', 'o.order_number', 'o.customer_name', 'o.customer_phone')
                ->get(['o.id', 'o.order_number', 'o.customer_name', 'o.customer_phone', DB::raw('GROUP_CONCAT(i.name_ar SEPARATOR "، ") as names')]);
            foreach ($orders as $o) {
                $out[] = ['type' => 'order', 'id' => (int) $o->id, 'number' => $o->order_number, 'customer' => $o->customer_name,
                    'phone' => preg_replace('/\D/', '', (string) $o->customer_phone), 'items' => $o->names, 'link' => '#orders/'.$o->id];
            }
        }
        return $out;
    }

    /** POST systempos/purchases/{id}/receive {pay_amount?, pay_method?} — استلام البضاعة */
    public function receive(Request $request, int $id): JsonResponse
    {
        DB::transaction(fn () => $this->doReceive($id, $request));
        $this->audit($request, 'purchase.receive', 'purchase', $id);
        $pids = DB::table('pos_purchase_items')->where('purchase_id', $id)->whereNotNull('product_id')->pluck('product_id')->all();

        return response()->json(['purchase' => $this->full($id), 'waiting' => self::waiting($pids), 'message' => 'تم استلام الفاتورة وإضافة الكميات للمخزون.']);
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
                $items = $items->reject(fn ($it) => External::variant((int) $it->variant_id));   // صار منتجاً خارجياً بعد الشراء: كميته خرجت من المخزون عند التحويل
                // خياراته أُوقفت بعد الاستلام وكميته انتقلت لصف المنتج ← تُسحب منه
                $lines = $items->groupBy('variant_id')->map(fn ($g) => (int) $g->sum('qty'));
                foreach ($items as $it) {
                    $it->was = (int) $it->variant_id;
                    if (\App\Services\ProductOptions::merged($it->was) >= $lines[$it->was]) {
                        $it->variant_id = \App\Services\ProductOptions::home($it->was);
                    }
                }
                foreach ($items as $it) {
                    $v = DB::table('product_variants')->where('id', $it->variant_id)->lockForUpdate()->first();
                    $on = $items->where('variant_id', $it->variant_id);
                    $need = $on->contains(fn ($x) => $x->was !== (int) $x->variant_id) ? (int) $on->sum('qty') : (int) $it->qty;
                    if (! $v || $v->stock_qty < $need) {
                        $short[] = $it->name.' (المتوفر '.($v->stock_qty ?? 0).')';
                    }
                }
                if ($short) {
                    throw ValidationException::withMessages(['purchase' => 'لا يمكن الإلغاء، الكمية بيعت جزئياً: '.implode('، ', $short)]);
                }
                $out = [];
                foreach ($items as $it) {
                    $out[$it->variant_id] = ($out[$it->variant_id] ?? false) || $it->was !== $it->variant_id || self::movedOut($id, $it->variant_id);   // قبل تسجيل حركات الإلغاء
                }
                foreach ($items as $it) {
                    $v = DB::table('product_variants')->find($it->variant_id);
                    $left = (int) $v->stock_qty - (int) $it->qty;
                    $cost = self::reverseCost($v, (int) $it->qty, (float) $it->landed_cost, $out[$it->variant_id]);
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
        if (! in_array($p->status, ['draft', 'cancelled'], true)) {
            throw ValidationException::withMessages(['purchase' => $p->status === 'ordered' ? 'أمر الشراء أُرسل للمورد. استخدم «إلغاء».' : 'الفاتورة المستلمة لا تُحذف. استخدم «إلغاء الفاتورة».']);
        }
        PurchaseFileController::removeAll($p);
        DB::table('pos_purchases')->where('id', $id)->delete();
        $this->audit($request, 'purchase.delete', 'purchase', $id);

        return response()->json(['message' => 'تم حذف الفاتورة.']);
    }

    /**
     * POST systempos/purchases/{id}/purge — حذف نهائي لأي فاتورة شراء (المالك).
     * المستلمة: تُخصم كمياتها من المخزون (لا تنزل تحت الصفر) ويرجع متوسط التكلفة، وتنحذف دفعاتها للمورد وقيودها،
     * والأرقام التسلسلية التي ما زالت في المخزون، وحركات المخزون الخاصة بها.
     */
    public function purge(Request $request, int $id): JsonResponse
    {
        $num = self::purgeOne($id);
        $this->audit($request, 'purchase.purge', 'purchase', $id, ['number' => $num]);

        return response()->json(['message' => 'تم حذف فاتورة الشراء '.$num.' نهائياً.']);
    }

    /** POST systempos/purchases/bulk-delete {ids[]} أو {all: true, status?, q?} — حذف نهائي جماعي (المالك) */
    public function bulkDestroy(Request $request): JsonResponse
    {
        $d = $request->validate(['ids' => ['array', 'max:5000'], 'ids.*' => ['integer'], 'all' => ['boolean']]);
        if ($request->boolean('all')) {
            $q = trim((string) $request->input('q', ''));
            $ids = DB::table('pos_purchases as pu')->leftJoin('pos_suppliers as s', 's.id', '=', 'pu.supplier_id')
                ->when($request->filled('status'), fn ($w) => $w->where('pu.status', $request->input('status')))
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('pu.number', 'like', "%$q%")->orWhere('pu.supplier_ref', 'like', "%$q%")->orWhere('s.name', 'like', "%$q%")))
                ->limit(5000)->pluck('pu.id')->all();
        } else {
            $ids = array_values(array_unique(array_map('intval', $d['ids'] ?? [])));
        }
        $ids || abort(422, 'اختر الفواتير المراد حذفها.');
        $done = 0;
        $failed = [];
        foreach ($ids as $id) {
            try {
                self::purgeOne((int) $id);
                $done++;
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $failed[] = $e->getMessage();
            }
        }
        $this->audit($request, 'purchase.bulk_delete', 'purchase', 0, ['count' => $done]);
        $msg = 'تم حذف '.$done.' فاتورة شراء نهائياً.'.($failed ? ' لم تُحذف '.count($failed).': '.collect($failed)->unique()->take(2)->implode('، ') : '');

        return response()->json(['message' => $msg, 'deleted' => $done, 'failed' => count($failed)]);
    }

    private static function purgeOne(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $p = DB::table('pos_purchases')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الفاتورة غير موجودة.');
            \App\Services\Systempos\PosConfig::locked((string) $p->purchase_date) && abort(422, 'هذه الفترة مقفلة (قفل الشهر).');
            $num = $p->number ?: ('#'.$id);
            $mv = DB::table('pos_stock_movements')->where('ref_type', 'purchase')->where('ref_id', $id);
            // تكلفة القطعة لكل منتج من كل سطوره (نفس المنتج في سطرين بسعرين ← متوسطهما بالكمية)
            $landed = DB::table('pos_purchase_items')->where('purchase_id', $id)->whereNotNull('variant_id')->groupBy('variant_id')
                ->selectRaw('variant_id, SUM(qty * landed_cost) / NULLIF(SUM(qty), 0) as lc')->pluck('lc', 'variant_id');
            $rows = (clone $mv)->groupBy('variant_id')->selectRaw('variant_id, MAX(product_id) as product_id, SUM(qty_change) as net')->get();
            $sum = $rows->groupBy('product_id')->map(fn ($g) => (int) $g->sum('net'));
            foreach ($rows as $m) {
                $net = (int) $m->net;
                $was = (int) $m->variant_id;
                if ($p->status === 'cancelled' && $sum[$m->product_id] >= 0) {
                    continue;   // أُلغيت بعد إيقاف خيارات المنتج: حركة الإلغاء على صف المنتج الأساسي، والمجموع صفر
                }
                if ($net > 0 && \App\Services\ProductOptions::home($was) !== $was) {   // خيار متوقف: يُسحب من صف المنتج ما انتقل إليه فقط
                    $net = min($net, \App\Services\ProductOptions::merged($was));
                    $m->variant_id = \App\Services\ProductOptions::home($was);
                }
                $moved = $was !== (int) $m->variant_id;
                $v = $m->variant_id ? DB::table('product_variants')->where('id', $m->variant_id)->lockForUpdate()->first() : null;
                // ملغاة وصافيها موجب: أُلغيت والمنتج خارجي، وكميتها خرجت عند التحويل. (صافيها سالب = خدمة نقصت عند الإلغاء ← ترجع)
                if (! $v || $net === 0 || ($p->status === 'cancelled' && $net > 0) || External::is((int) $v->product_id)) {
                    continue;
                }
                $left = max(0, (int) $v->stock_qty - $net);
                $cost = $net > 0 ? self::reverseCost($v, $net, (float) ($landed[$v->id] ?? 0), $moved || self::movedOut($id, (int) $v->id)) : $v->cost;
                DB::table('product_variants')->where('id', $v->id)->update(['stock_qty' => $left, 'cost' => $cost, 'updated_at' => now()]);
            }
            $mv->delete();
            foreach (DB::table('pos_supplier_payments')->where('purchase_id', $id)->pluck('id') as $pay) {
                \App\Services\Systempos\Money::removeRef('supplier_payment', (int) $pay);
                DB::table('pos_supplier_payments')->where('id', $pay)->delete();
            }
            if (\App\Support\Has::table('pos_serials')) {
                DB::table('pos_serials')->where('purchase_id', $id)->where('status', 'in_stock')->delete();
            }
            PurchaseFileController::removeAll($p);
            DB::table('pos_purchases')->where('id', $id)->delete();

            return $num;
        });
    }

    // ===== أدوات =====

    /**
     * متوسط التكلفة بعد إخراج كمية فاتورة شراء (إلغاء/حذف نهائي):
     * لم يخرج شيء من المنتج بعد استلامها ← نعكس أثرها بالضبط (القطع الباقية هي القديمة)،
     * خرج شيء (بيع، طلب، تعديل بالنقص) ← القطع الباقية خليط فتبقى بالمتوسط الحالي وتنقص الكمية فقط.
     */
    private static function reverseCost(object $v, int $qty, float $landed, bool $movedOut): ?float
    {
        $left = (int) $v->stock_qty - $qty;
        if ($v->cost === null || $left <= 0 || $movedOut) {
            return $v->cost !== null ? (float) $v->cost : null;
        }

        return max(0, round(((int) $v->stock_qty * (float) $v->cost - $qty * $landed) / $left, 3));
    }

    /** هل خرجت كمية من المنتج بعد استلام هذه الفاتورة؟ (بدون سجل استلام ← نعم، فيبقى المتوسط) */
    private static function movedOut(int $purchaseId, int $variantId): bool
    {
        $in = DB::table('pos_stock_movements')->where('ref_type', 'purchase')->where('ref_id', $purchaseId)
            ->where('variant_id', $variantId)->where('qty_change', '>', 0)->min('id');

        return ! $in || DB::table('pos_stock_movements')->where('variant_id', $variantId)->where('id', '>', $in)->where('qty_change', '<', 0)->exists();
    }

    /** خيار انحذف بعد حفظ المسودة: لا تدخل بضاعته على صف مخفي. خيارات أُوقفت كلها ← صف المنتج الأساسي */
    private static function liveOptions(iterable $items): void
    {
        $has = \App\Services\ProductOptions::among(collect($items)->pluck('product_id')->filter());
        foreach ($items as $it) {
            if (! $it->variant_id) {
                continue;
            }
            if (isset($has[(int) $it->product_id])) {
                if (! DB::table('product_variants')->where('id', $it->variant_id)->where('is_active', true)->whereNotNull('option_key')->exists()) {
                    throw ValidationException::withMessages(['items' => "خيار «{$it->name}» انحذف من المنتج. عدّل الفاتورة: احذف السطر ثم اختر الخيار من البحث."]);
                }
            } elseif (($to = \App\Services\ProductOptions::home((int) $it->variant_id)) !== (int) $it->variant_id) {
                DB::table('pos_purchase_items')->where('id', $it->id)->update(['variant_id' => $it->variant_id = $to]);
            }
        }
    }

    private function doReceive(int $id, Request $request): void
    {
        $p = DB::table('pos_purchases')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الفاتورة غير موجودة.');
        if (! in_array($p->status, ['draft', 'ordered'], true)) {
            throw ValidationException::withMessages(['purchase' => 'الفاتورة '.($p->status === 'received' ? 'مستلمة' : 'ملغاة').' مسبقاً.']);
        }
        self::noExternal(DB::table('pos_purchase_items')->where('purchase_id', $id)->pluck('product_id')->filter()->all());   // تحوّل إلى خارجي بعد حفظ المسودة
        $this->saveLineExtras($id, $request);
        $items = DB::table('pos_purchase_items')->where('purchase_id', $id)->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'أضف منتجاً واحداً على الأقل.']);
        }
        // توزيع (الشحن + الجمارك − الخصم) على البنود حسب قيمتها
        $sub = (float) $p->subtotal;
        $spread = (float) $p->extras_total - (float) $p->discount;
        self::liveOptions($items);
        foreach ($items as $it) {
            $share = $sub > 0 ? ((float) $it->line_total / $sub) * $spread : 0;
            $landed = max(0, round((float) $it->unit_cost + ($it->qty > 0 ? $share / $it->qty : 0), 3));
            DB::table('pos_purchase_items')->where('id', $it->id)->update(['landed_cost' => $landed]);
            if ($it->variant_id) {
                $isService = DB::table('products')->where('id', $it->product_id)->value('is_service');
                if (! $isService) {
                    Inventory::receive((int) $it->variant_id, (int) $it->qty, $landed, 'purchase', 'purchase', $id, $p->number);
                }
                // الأرقام التسلسلية المستلمة تدخل المخزون (20) — الرقم الموجود في المخزون من فاتورة ثانية مرفوض
                $sns = json_decode($it->serials ?? '[]', true) ?: [];
                $dup = $sns ? DB::table('pos_serials')->where('product_id', $it->product_id)->whereIn('serial', $sns)->where('status', 'in_stock')
                    ->where(fn ($w) => $w->whereNull('purchase_id')->orWhere('purchase_id', '!=', $id))->pluck('serial')->all() : [];
                if ($dup) {
                    throw ValidationException::withMessages(['items' => 'رقم IMEI / سيريال موجود في المخزون مسبقاً: '.implode('، ', $dup)]);
                }
                foreach ($sns as $sn) {
                    DB::table('pos_serials')->updateOrInsert(['product_id' => $it->product_id, 'serial' => $sn],
                        ['variant_id' => $it->variant_id, 'status' => 'in_stock', 'purchase_id' => $id, 'sale_id' => null, 'sold_at' => null, 'warranty_until' => null, 'created_at' => now(), 'updated_at' => now()]);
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

    /**
     * عند الاستلام: lines = [{id, expiry_date?, serials?: []}] — تاريخ الانتهاء والأرقام التسلسلية لكل بند
     */
    private function saveLineExtras(int $id, Request $request): void
    {
        $lines = $request->input('lines');
        if (! is_array($lines) || ! $lines) {
            return;
        }
        $request->validate([
            'lines' => ['array', 'max:500'], 'lines.*.id' => ['required', 'integer'],
            'lines.*.expiry_date' => ['nullable', 'date'], 'lines.*.serials' => ['nullable', 'array', 'max:1000'], 'lines.*.serials.*' => ['nullable', 'string', 'max:80'],
        ], ['lines.*.expiry_date.date' => 'تاريخ الانتهاء غير صحيح.']);
        $items = DB::table('pos_purchase_items')->where('purchase_id', $id)->get()->keyBy('id');
        foreach ($lines as $k => $l) {
            $it = $items[(int) ($l['id'] ?? 0)] ?? null;
            if (! $it) {
                continue;
            }
            $serials = array_values(array_unique(array_filter(array_map(fn ($x) => trim((string) $x), $l['serials'] ?? []), fn ($x) => $x !== '')));
            if (count($serials) > $it->qty) {
                throw ValidationException::withMessages(["lines.$k.serials" => "عدد الأرقام التسلسلية أكبر من الكمية: {$it->name}"]);
            }
            $dup = $serials ? DB::table('pos_serials')->where('product_id', $it->product_id)->whereIn('serial', $serials)->where('status', 'in_stock')->pluck('serial')->all() : [];
            if ($dup) {
                throw ValidationException::withMessages(["lines.$k.serials" => 'رقم تسلسلي موجود في المخزون مسبقاً: '.implode('، ', $dup)]);
            }
            DB::table('pos_purchase_items')->where('id', $it->id)->update([
                'expiry_date' => $l['expiry_date'] ?? null, 'serials' => $serials ? json_encode($serials, JSON_UNESCAPED_UNICODE) : null,
            ]);
        }
    }

    /** المنتج الخارجي ليس من بضاعة المتجر: لا يدخل المشتريات ولا المخزون */
    private static function noExternal(array $productIds): void
    {
        if ($names = External::names($productIds)) {
            throw ValidationException::withMessages(['items' => 'منتج خارجي لا يدخل المشتريات والمخزون: '.implode('، ', $names)]);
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
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:999999'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.serials' => ['nullable', 'array', 'max:1000'],   // IMEI / السيريال لكل قطعة (اختياري)
            'items.*.serials.*' => ['nullable', 'string', 'max:80'],
        ], [
            'items.*.serials.*.max' => 'رقم IMEI / السيريال طويل جداً.',
            'items.required' => 'أضف منتجاً واحداً على الأقل.',
            'items.min' => 'أضف منتجاً واحداً على الأقل.',
            'items.*.qty.*' => 'اكتب كمية صحيحة لكل منتج.',
            'items.*.unit_cost.*' => 'اكتب سعر الشراء لكل منتج.',
            'extras.*.label.required' => 'اكتب اسم المصروف (شحن، جمارك…).',
            'extras.*.amount.*' => 'اكتب مبلغ المصروف.',
            'supplier_id.exists' => 'المورد غير موجود.',
        ]);
        foreach ($d['items'] as $k => &$it) {
            $it['serials'] = array_values(array_unique(array_filter(array_map(fn ($x) => trim((string) $x), $it['serials'] ?? []), fn ($x) => $x !== '')));
            if (count($it['serials']) > $it['qty']) {
                throw ValidationException::withMessages(["items.$k.serials" => 'عدد أرقام IMEI / السيريال أكبر من الكمية.']);
            }
        }
        unset($it);
        self::noExternal(array_column($d['items'], 'product_id'));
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
        $products = DB::table('products as p')->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->whereIn('p.id', collect($d['items'])->pluck('product_id'))->get(['p.id', 'p.name_ar', 'v.id as variant_id', 'v.price', 'v.compare_at_price'])->keyBy('id');
        // خيار محدد (مقاس/لون) إن أُرسل وكان من نفس المنتج
        $withOpts = \App\Services\ProductOptions::among($products->keys());
        $opts = DB::table('product_variants')->whereIn('id', collect($d['items'])->pluck('variant_id')->filter())->get(['id', 'product_id', 'name_ar', 'is_active'])
            ->filter(fn ($v) => $v->is_active || ! isset($withOpts[(int) $v->product_id]))->keyBy('id');   // خيار محذوف = لازم يُختار غيره
        foreach ($d['items'] as $it) {
            $p = $products[$it['product_id']];
            $opt = ! empty($it['variant_id']) && isset($opts[$it['variant_id']]) && (int) $opts[$it['variant_id']]->product_id === (int) $p->id ? $opts[$it['variant_id']] : null;
            if (! $opt && isset($withOpts[(int) $p->id])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => "«{$p->name_ar}» له خيارات (مثل اللون): احذف السطر ثم اختر الخيار من البحث."]);
            }
            DB::table('pos_purchase_items')->insert([
                'purchase_id' => $id, 'product_id' => $p->id, 'variant_id' => $opt->id ?? $p->variant_id, 'name' => $p->name_ar.($opt && $opt->name_ar ? ' — '.$opt->name_ar : ''),
                'qty' => $it['qty'], 'unit_cost' => round($it['unit_cost'], 3), 'line_total' => round($it['qty'] * $it['unit_cost'], 3),
                'serials' => $it['serials'] ? json_encode($it['serials'], JSON_UNESCAPED_UNICODE) : null,
            ]);
            // تحديث سعر البيع من فاتورة الشراء (اختياري)
            if (! $opt && isset($it['price']) && $it['price'] !== null && round((float) $it['price'], 3) !== round((float) $p->price, 3) && $p->compare_at_price === null) {
                DB::table('product_variants')->where('id', $p->variant_id)->update(['price' => round($it['price'], 3), 'updated_at' => now()]);
                Inventory::priceChanged((int) $p->id, (int) $p->variant_id, 'price', (float) $p->price, (float) $it['price'], 'purchase');
            }
        }
    }

    /** نتائج البحث داخل الفواتير: IMEI/سيريال مطابق ({serial, name}) أو منتج مطابق ({name, qty}) */
    private static function hits(array $ids, string $q): array
    {
        $out = [];
        $lq = mb_strtolower($q);
        foreach (DB::table('pos_purchase_items')->whereIn('purchase_id', $ids)->orderBy('id')->get(['purchase_id', 'name', 'qty', 'serials']) as $i) {
            $sn = array_values(array_filter(json_decode($i->serials ?? '[]', true) ?: [], fn ($x) => str_contains(mb_strtolower((string) $x), $lq)));
            foreach ($sn as $x) {
                $out[$i->purchase_id][] = ['serial' => $x, 'name' => $i->name];
            }
            if (! $sn && str_contains(mb_strtolower((string) $i->name), $lq)) {
                $out[$i->purchase_id][] = ['name' => $i->name, 'qty' => (int) $i->qty];
            }
        }

        return array_map(fn ($h) => array_slice($h, 0, 6), $out);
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
            'status' => $p->status, 'status_label' => self::STATUSES[$p->status] ?? $p->status,
            'expected_at' => $p->expected_at ?? null, 'ordered_at' => $p->ordered_at ?? null,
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
            ->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->leftJoin('products as pr', 'pr.id', '=', 'i.product_id')
            ->where('i.purchase_id', $id)->orderBy('i.id')
            ->get(['i.*', 'v.barcode', 'v.sku', 'v.price', 'v.stock_qty', 'pr.track_serial', External::col('pr'),
                DB::raw('(SELECT im.url FROM product_images im WHERE im.product_id = i.product_id ORDER BY im.sort_order, im.id LIMIT 1) as image')]);
        $sup = $p->supplier_id ? DB::table('pos_suppliers')->find($p->supplier_id, ['phone']) : null;
        // حالة كل IMEI/سيريال من هذه الفاتورة: مباع ← فاتورة البيع
        $byOrder = \App\Support\Has::column('pos_serials', 'order_id');
        $snState = \App\Support\Has::table('pos_serials') ? DB::table('pos_serials as sn')->leftJoin('pos_sales as sa', 'sa.id', '=', 'sn.sale_id')
            ->when($byOrder, fn ($q) => $q->leftJoin('orders as o', 'o.id', '=', 'sn.order_id'))
            ->whereIn('sn.product_id', $items->pluck('product_id')->filter())->whereIn('sn.serial', $items->flatMap(fn ($i) => json_decode($i->serials ?? '[]', true) ?: []))
            ->get(array_merge(['sn.product_id', 'sn.serial', 'sn.status', 'sn.sale_id', 'sa.number as sale_number'], $byOrder ? ['sn.order_id', 'o.order_number'] : []))
            ->keyBy(fn ($r) => $r->product_id.'|'.$r->serial) : collect();
        $payments = DB::table('pos_supplier_payments')->where('purchase_id', $id)->orderBy('id')->get();
        $paid = (float) $payments->sum('amount');

        return $this->summary($p, (int) $items->sum('qty'), $paid) + [
            'notes' => $p->notes, 'created_by' => $p->created_by_name, 'supplier_phone' => $sup->phone ?? null,
            'attachments' => PurchaseFileController::present($p),
            'share_url' => $p->share_key ? \App\Services\SiteUrl::to('/po/'.$p->share_key) : null,
            'extras' => json_decode($p->extras ?? '[]', true) ?: [],
            'items' => $items->map(fn ($i) => [
                'id' => (int) $i->id, 'product_id' => $i->product_id, 'variant_id' => $i->variant_id, 'name' => $i->name, 'image' => $i->image,
                'barcode' => $i->barcode, 'sku' => $i->sku, 'qty' => (int) $i->qty, 'unit_cost' => self::money($i->unit_cost),
                'landed_cost' => self::money($i->landed_cost), 'line_total' => self::money($i->line_total),
                'price' => $i->price !== null ? (float) $i->price : null, 'stock' => $i->stock_qty !== null && ! $i->is_external ? (int) $i->stock_qty : null,
                'expiry_date' => $i->expiry_date, 'serials' => json_decode($i->serials ?? '[]', true) ?: [], 'track_serial' => (bool) $i->track_serial,
                // مباع في المحل ← {id, number}، أو في طلب أونلاين ← {order: true, id, number}
                'serial_sales' => (object) collect(json_decode($i->serials ?? '[]', true) ?: [])->mapWithKeys(fn ($x) => [$x => ($r = $snState[$i->product_id.'|'.$x] ?? null) && $r->status === 'sold'
                    ? ($r->sale_id ? ['id' => (int) $r->sale_id, 'number' => $r->sale_number]
                        : (! empty($r->order_id) ? ['order' => true, 'id' => (int) $r->order_id, 'number' => (string) ($r->order_number ?: $r->order_id)] : null))
                    : null])->filter()->all(),
            ]),
            'payments' => $payments->map(fn ($x) => ['id' => (int) $x->id, 'amount' => self::money($x->amount), 'method' => $x->method,
                'method_label' => SupplierController::METHODS[$x->method] ?? $x->method, 'paid_on' => $x->paid_on, 'note' => $x->note]),
        ];
    }
}
