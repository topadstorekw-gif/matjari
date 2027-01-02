<?php

namespace App\Http\Controllers\Systempos;

use App\Services\External;
use App\Services\SiteUrl;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Sales;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** شاشة البيع (المرحلة 3): البحث والمسح، الدفع، التعليق، آخر الفواتير، الإلغاء، الآجل، الإيصال وواتساب */
class SaleController extends Base
{
    /** GET systempos/sell/boot — إعدادات شاشة البيع + الأكثر مبيعاً + المعلّقة */
    public function boot(Request $request): JsonResponse
    {
        $cfg = PosConfig::get();
        $ctx = $this->ctx($request);
        $sees = $this->seesCost($request);
        // الأكثر مبيعاً آخر 30 يوماً (32) + الأزرار التي اختارها المالك
        $quick = array_map('intval', $cfg['sell']['quick'] ?? []);
        $top = DB::table('pos_sale_items as i')->join('pos_sales as s', 's.id', '=', 'i.sale_id')->where('s.status', 'completed')
            ->where('s.completed_at', '>=', now()->subDays(30))->whereNotNull('i.variant_id')->groupBy('i.variant_id')
            ->orderByRaw('SUM(i.qty) DESC')->limit(16)->pluck('i.variant_id')->all();
        $ids = array_values(array_unique(array_merge($quick, $top)));
        $rows = $ids ? Sales::variants()->whereIn('v.id', $ids)->get(Sales::cols())->keyBy('variant_id') : collect();
        $best = collect($ids)->map(fn ($id) => $rows[$id] ?? null)->filter()->take(16)->map(fn ($r) => Sales::variantRow($r, $sees, $cfg))->values();

        return response()->json([
            'settings' => [
                'rounding' => $cfg['rounding'], 'below_cost' => $cfg['below_cost'], 'receipt' => $cfg['receipt'], 'pin' => $cfg['pin'],
                'credit' => (bool) $cfg['sell']['credit'], 'big_touch' => (bool) $cfg['sell']['big_touch'], 'show_images' => (bool) $cfg['sell']['show_images'],
                'returns_days' => (int) $cfg['returns']['days'],
                // التوصيل مع «عند الاستلام»: رسوم على العميل (سعر التوصيل العادي في الكويت) + أجرة المندوب
                'delivery' => \App\Services\DeliveryCost::posDefaults(),
            ],
            'methods' => Sales::METHODS, 'kinds' => Sales::KINDS,
            'best' => $best,
            'held' => DB::table('pos_sales')->where('status', 'held')->count(),
            'supervisor' => $ctx['supervisor'], 'sees_cost' => $sees,
            'categories' => DB::table('categories')->where('is_active', true)->orderBy('sort_order')->orderBy('name_ar')->get(['id', 'name_ar as name', 'parent_id']),
            // العلامات التجارية التي لها منتجات (فلتر شاشة البيع)
            'brands' => DB::table('brands as b')->where('b.is_active', true)->whereExists(fn ($x) => $x->from('products as p')->whereColumn('p.brand_id', 'b.id'))
                ->orderBy('b.sort_order')->orderBy('b.name')->get(['b.id', DB::raw('COALESCE(NULLIF(b.name_ar, \'\'), b.name) as name')]),
            'whatsapp' => app(WhatsApp::class)->configured(), 'whatsapp_docs' => app(WhatsApp::class)->canSendDocuments(),
            'store' => Sales::receiptStore(),
        ]);
    }

    /** GET systempos/sell/products?q=&category=&brand=&page=&group=1 — بحث ذكي (185) بالصور (33). group=1 = بطاقة واحدة للمنتج بخياراته (Sales::grouped) */
    public function products(Request $request): JsonResponse
    {
        $cfg = PosConfig::get();
        $q = Sales::variants()->where('v.is_active', true);
        if ($t = trim((string) $request->query('q'))) {
            Sales::search($q, $t);
        }
        if ($c = $request->integer('category')) {
            $sub = DB::table('categories')->where('parent_id', $c)->pluck('id')->push($c);
            $q->whereIn('p.category_id', $sub);
        }
        if ($b = $request->integer('brand')) {
            $q->where('p.brand_id', $b);
        }
        $page = max(1, $request->integer('page', 1));
        $per = min(60, max(12, $request->integer('per', 36)));
        if ($request->boolean('group')) {
            $total = (clone $q)->distinct()->count('v.product_id');

            return response()->json(['products' => Sales::grouped($q, $page, $per, $this->seesCost($request), $cfg, $t !== ''), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per))]);
        }
        $total = (clone $q)->count();
        $rows = $q->orderByRaw('v.stock_qty = 0 AND p.is_service = 0')->orderByDesc('p.updated_at')->orderBy('v.sort_order')->orderBy('v.id')
            ->forPage($page, $per)->get(Sales::sellCols());
        $sees = $this->seesCost($request);

        return response()->json(['products' => Sales::withUsed($rows->map(fn ($r) => Sales::variantRow($r, $sees, $cfg))->all(), $rows), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per))]);
    }

    /** GET systempos/sell/lookup?code= — مسح باركود/SKU (31، 183) وفحص السعر (186) */
    public function lookup(Request $request): JsonResponse
    {
        $code = trim((string) $request->query('code'));
        if ($vid = $request->integer('variant_id')) {   // من البحث الشامل/بالصورة (المرحلة 8)
            $r = Sales::variants()->where('v.id', $vid)->first(Sales::sellCols());

            return response()->json(['product' => $r ? Sales::withUsed([Sales::variantRow($r, $this->seesCost($request))], [$r])[0] : null]);
        }
        if ($code === '') {
            return response()->json(['product' => null]);
        }
        $r = Sales::variants()->where(fn ($x) => $x->where('v.barcode', $code)->orWhere('v.sku', $code))->orderByDesc('v.is_active')->first(Sales::sellCols());
        $extra = [];
        if (! $r && \App\Support\Has::column('products', 'used_serials')) {
            // سيريال جهاز مستعمل (#pos/used)
            $r = Sales::variants()->where('p.is_used', true)->where(fn ($x) => $x->where('p.used_serials', $code)->orWhere('p.used_serials', 'like', $code."\n%")
                ->orWhere('p.used_serials', 'like', "%\n".$code)->orWhere('p.used_serials', 'like', "%\n".$code."\n%"))->first(Sales::sellCols());
            $r && $extra = ['serial' => ['id' => null, 'serial' => $code, 'status' => 'in_stock']];
        }
        if (! $r && \App\Support\Has::table('pos_serials')) {
            // سيريال/IMEI (المرحلة 5)
            $sn = DB::table('pos_serials')->where('serial', $code)->first();
            if ($sn) {
                $r = Sales::variants()->where('v.id', $sn->variant_id)->first(Sales::sellCols());
                $extra = ['serial' => ['id' => $sn->id, 'serial' => $sn->serial, 'status' => $sn->status]];
            }
        }

        return response()->json(['product' => $r ? Sales::withUsed([Sales::variantRow($r, $this->seesCost($request))], [$r])[0] + $extra : null]);
    }

    /** POST systempos/sales/preview — يحسب الإجمالي بنفس منطق الحفظ (للتأكد قبل الدفع) */
    public function preview(Request $request): JsonResponse
    {
        $b = Sales::build($request->all(), $this->ctx($request), false);

        return response()->json(['subtotal' => $b['subtotal'], 'discount' => $b['discount'], 'rounding' => $b['rounding'], 'total' => $b['total'], 'below' => $b['below'], 'saved' => $b['saved']]);
    }

    /** POST systempos/sales — إتمام البيع */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:300'], 'items.*.variant_id' => ['required', 'integer'], 'items.*.qty' => ['required', 'integer', 'min:1'],
            'payments' => ['nullable', 'array', 'max:6'], 'discount' => ['nullable', 'numeric', 'min:0'], 'note' => ['nullable', 'string', 'max:500'],
            'customer.phone' => ['nullable', 'string', 'max:20'], 'customer.name' => ['nullable', 'string', 'max:150'], 'client_ref' => ['nullable', 'string', 'max:40'],
        ], ['items.*' => 'الفاتورة فارغة.']);
        $id = Sales::complete($request->all(), $this->ctx($request));

        return response()->json(['message' => 'تم البيع.', 'sale' => Sales::present($id, $this->seesCost($request))], 201);
    }

    /** POST systempos/sales/hold {items, customer, label, note, id?} — تعليق الفاتورة (37) */
    public function hold(Request $request): JsonResponse
    {
        $request->validate(['items' => ['required', 'array', 'min:1', 'max:300'], 'label' => ['nullable', 'string', 'max:60']], ['items.*' => 'الفاتورة فارغة.']);
        $ctx = $this->ctx($request);
        $b = Sales::build(array_merge($request->all(), ['discount_reason' => $request->input('discount_reason') ?: 'معلّقة', 'override' => true]), array_merge($ctx, ['supervisor' => true]), false);
        $now = now();
        $row = ['status' => 'held', 'customer_name' => $request->input('customer.name'), 'customer_phone' => Sales::phone($request->input('customer.phone')),
            'pos_user_id' => $ctx['pos_user_id'], 'admin_id' => $ctx['admin_id'], 'register' => $ctx['register'], 'subtotal' => $b['subtotal'], 'discount' => $b['discount'],
            'discount_reason' => $request->input('discount_reason'), 'total' => $b['total'], 'note' => $request->input('note'),
            'label' => mb_substr((string) ($request->input('label') ?: ($request->input('customer.name') ?: 'فاتورة '.now('Asia/Kuwait')->format('H:i'))), 0, 60),
            'meta' => json_encode(['items' => $request->input('items')], JSON_UNESCAPED_UNICODE), 'updated_at' => $now];
        $id = $request->integer('id');
        if ($id && DB::table('pos_sales')->where('id', $id)->where('status', 'held')->exists()) {
            DB::table('pos_sales')->where('id', $id)->update($row);
            DB::table('pos_sale_items')->where('sale_id', $id)->delete();
        } else {
            $id = DB::table('pos_sales')->insertGetId($row + ['created_at' => $now]);
        }
        DB::table('pos_sale_items')->insert(Sales::itemRows($id, $b['lines']));
        Sales::activity('hold', 'sale', $id, ['total' => $b['total']], $ctx);

        return response()->json(['message' => 'تم تعليق الفاتورة.', 'id' => $id], 201);
    }

    /** GET systempos/sales/held — قائمة المعلّق (209) */
    public function held(Request $request): JsonResponse
    {
        $rows = DB::table('pos_sales as s')->leftJoin('pos_users as u', 'u.id', '=', 's.pos_user_id')->leftJoin('admins as a', 'a.id', '=', 's.admin_id')
            ->where('s.status', 'held')->orderByDesc('s.updated_at')->limit(100)->get(['s.*', 'u.name as cashier', 'a.name as admin']);
        $items = DB::table('pos_sale_items')->whereIn('sale_id', $rows->pluck('id'))->get()->groupBy('sale_id');

        return response()->json(['held' => $rows->map(fn ($s) => [
            'id' => $s->id, 'label' => $s->label, 'total' => (float) $s->total, 'customer' => ['name' => $s->customer_name, 'phone' => $s->customer_phone],
            'note' => $s->note, 'discount' => (float) $s->discount, 'discount_reason' => $s->discount_reason, 'who' => $s->cashier ?: $s->admin, 'register' => $s->register,
            'updated_at' => $s->updated_at, 'count' => (int) ($items[$s->id] ?? collect())->sum('qty'),
            'items' => ($items[$s->id] ?? collect())->map(fn ($i) => ['variant_id' => $i->variant_id, 'qty' => (int) $i->qty, 'price' => (float) $i->unit_price,
                'list_price' => (float) $i->list_price, 'discount' => (float) $i->discount, 'name' => $i->name, 'variant' => $i->variant_name, 'note' => $i->note])->values(),
        ])]);
    }

    /** DELETE systempos/sales/held/{id} — حذف فاتورة معلّقة (ليست فاتورة بيع، لا تؤثر على المخزون) */
    public function dropHeld(Request $request, int $id): JsonResponse
    {
        $n = DB::table('pos_sales')->where('id', $id)->where('status', 'held')->delete();
        $n || abort(404, 'الفاتورة المعلّقة غير موجودة.');
        Sales::activity('held.delete', 'sale', $id, [], $this->ctx($request));

        return response()->json(['message' => 'تم حذف الفاتورة المعلّقة.']);
    }

    /** GET systempos/sales?q=&status=&date=&customer_id=&due=1&page= — آخر الفواتير (38) */
    /** فلتر قائمة الفواتير (نفسه في القائمة والحذف الجماعي) */
    private function filtered(Request $request)
    {
        return DB::table('pos_sales as s')->leftJoin('pos_users as u', 'u.id', '=', 's.pos_user_id')->leftJoin('admins as a', 'a.id', '=', 's.admin_id')
            ->where('s.status', '!=', 'held')
            ->when($request->input('status'), fn ($w, $v) => $w->where('s.status', $v))
            ->when($request->input('kind'), fn ($w, $v) => $w->where('s.kind', $v))
            ->when($request->integer('customer_id'), fn ($w, $v) => $w->where('s.customer_id', $v))
            ->when($request->boolean('due'), fn ($w) => $w->where('s.status', 'completed')->whereRaw('s.total - s.refunded - s.paid > 0.0005'))
            // حالة الدفع: paid مدفوعة بالكامل، due مستحقة على العميل، cod الدفع عند الاستلام (المدفوعة والمستحقة)
            ->when($request->input('pay'), fn ($w, $v) => match ($v) {
                'paid' => $w->where('s.status', 'completed')->whereRaw('s.total - s.refunded - s.paid <= 0.0005'),
                'due' => $w->where('s.status', 'completed')->whereRaw('s.total - s.refunded - s.paid > 0.0005'),
                'cod' => $w->where('s.status', 'completed')->whereExists(fn ($x) => $x->from('pos_sale_payments as pp')->whereColumn('pp.sale_id', 's.id')->where('pp.method', 'cod')),
                default => $w,
            })
            ->when($request->input('date'), fn ($w, $v) => $w->where('s.created_at', '>=', MovementController::kwt($v))->where('s.created_at', '<', MovementController::kwt($v, true)))
            ->when($request->input('from'), fn ($w, $v) => $w->where('s.created_at', '>=', MovementController::kwt($v)))
            ->when($request->input('to'), fn ($w, $v) => $w->where('s.created_at', '<', MovementController::kwt($v, true)))
            ->when(trim((string) $request->input('q')), function ($w, $v) {
                $ph = Sales::phone($v);
                $w->where(fn ($x) => $x->where('s.number', 'like', "%{$v}%")->orWhere('s.customer_name', 'like', "%{$v}%")
                    ->when($ph, fn ($y) => $y->orWhere('s.customer_phone', 'like', '%'.substr($ph, -8).'%'))
                    // IMEI / السيريال المباع في الفاتورة
                    ->orWhereExists(fn ($e) => $e->from('pos_sale_items as si')->whereColumn('si.sale_id', 's.id')
                        ->whereRaw('LOWER(CAST(si.serials AS CHAR)) LIKE ?', ['%'.mb_strtolower($v).'%'])));
            });
    }

    /** POST systempos/sales/bulk-delete {ids[]} أو {all: true + نفس فلاتر القائمة} — حذف نهائي جماعي (المالك) */
    public function bulkDestroy(Request $request): JsonResponse
    {
        $d = $request->validate(['ids' => ['array', 'max:5000'], 'ids.*' => ['integer'], 'all' => ['boolean']]);
        $ids = $request->boolean('all')
            ? $this->filtered($request)->orderBy('s.id')->limit(5000)->pluck('s.id')->all()
            : array_values(array_unique(array_map('intval', $d['ids'] ?? [])));
        $ids || abort(422, 'اختر الفواتير المراد حذفها.');
        $ctx = $this->ctx($request);
        $done = 0;
        $failed = [];
        foreach ($ids as $id) {
            try {
                Sales::destroy((int) $id, $ctx);
                $done++;
            } catch (\Throwable $e) {
                $failed[] = $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $e->getMessage() : 'خطأ';
            }
        }
        $msg = 'تم حذف '.$done.' فاتورة نهائياً ورجعت الكميات للمخزون.';
        if ($failed) {
            $msg .= ' لم تُحذف '.count($failed).': '.collect($failed)->unique()->take(2)->implode('، ');
        }

        return response()->json(['message' => $msg, 'deleted' => $done, 'failed' => count($failed)]);
    }

    public function index(Request $request): JsonResponse
    {
        $q = $this->filtered($request);
        $total = (clone $q)->count();
        $page = max(1, $request->integer('page', 1));
        $sees = $this->seesCost($request);
        // ملخص الفترة (أول صفحة فقط): المبيعات المكتملة بعد المرتجع، العدد، الآجل غير المحصّل
        $sum = null;
        if ($page === 1) {
            $dc = \App\Support\Has::column('pos_sales', 'delivery_cost') ? 'COALESCE(SUM(s.delivery_cost * '.External::saleCounts().'),0)' : '0';
            // المبيعات والربح بدون المنتجات الخارجية، والآجل كامل
            $r = External::joinSales(clone $q)->where('s.status', 'completed')->selectRaw('COALESCE(SUM('.External::saleCounts().'),0) as n, COALESCE(SUM(s.total - s.refunded - '.External::saleAmount().'),0) as net, COALESCE(SUM(GREATEST(s.total - s.refunded - s.paid, 0)),0) as due, '.$dc.' as dcost')->first();
            $voids = (clone $q)->where('s.status', 'void')->count();
            $sum = ['count' => (int) $r->n, 'total' => round((float) $r->net, 3), 'average' => $r->n ? round($r->net / $r->n, 3) : 0, 'due' => round((float) $r->due, 3), 'voids' => $voids];
            if ($sees) {   // ربح كل الفواتير في الفلتر = صافي المبيعات (مع رسوم التوصيل) − تكلفة القطع − أجرة المندوب
                $cost = (float) self::costQuery()->whereIn('i.sale_id', (clone $q)->where('s.status', 'completed')->select('s.id'))->value('c');
                $sum['cost'] = round($cost, 3);
                $sum['delivery_cost'] = round((float) $r->dcost, 3);
                $sum['profit'] = round((float) $r->net - $cost - (float) $r->dcost, 3);
            }
        }
        $rows = External::joinSales($q)->orderByDesc('s.id')->forPage($page, 40)->get([DB::raw(External::saleAmount().' as ext'), DB::raw(External::saleCounts().' as counted'), 's.id', 's.number', 's.status', 's.kind', 's.total', 's.paid', 's.refunded', 's.customer_name', 's.customer_phone',
            's.completed_at', 's.created_at', 'u.name as cashier', 'a.name as admin', ...(\App\Support\Has::column('pos_sales', 'delivery_cost') ? ['s.delivery_cost'] : [])]);
        $ids = $rows->pluck('id');
        $items = DB::table('pos_sale_items')->whereIn('sale_id', $ids)->orderBy('id')->get(['sale_id', 'name', 'qty', 'serials'])->groupBy('sale_id');
        // البحث بـ IMEI / السيريال: يظهر الرقم المطابق والمنتج في كل فاتورة
        $lq = mb_strtolower(trim((string) $request->input('q')));
        $hits = fn ($sid) => $lq === '' ? [] : ($items[$sid] ?? collect())->flatMap(fn ($i) => collect(json_decode($i->serials ?? '[]', true) ?: [])
            ->filter(fn ($x) => str_contains(mb_strtolower((string) $x), $lq))->map(fn ($x) => ['serial' => $x, 'name' => $i->name]))->take(6)->values()->all();
        $methods = DB::table('pos_sale_payments')->whereIn('sale_id', $ids)->where('kind', 'payment')->where('amount', '>', 0)
            ->select('sale_id', 'method')->distinct()->get()->groupBy('sale_id');
        $cods = DB::table('pos_sale_payments')->whereIn('sale_id', $ids)->where('method', 'cod')->distinct()->pluck('sale_id')->flip();
        $costs = $sees ? self::costQuery()->addSelect('i.sale_id')->whereIn('i.sale_id', $ids)->groupBy('i.sale_id')->pluck('c', 'sale_id') : collect();
        return response()->json(['sales' => $rows->map(fn ($s) => ['id' => $s->id, 'number' => $s->number, 'status' => $s->status, 'kind' => $s->kind,
            'kind_label' => Sales::KINDS[$s->kind] ?? $s->kind, 'total' => (float) $s->total, 'paid' => (float) $s->paid, 'refunded' => (float) $s->refunded,
            'net' => round($s->total - $s->refunded - (float) $s->ext, 3), 'counted' => (int) $s->counted,   // لمجاميع الصفحة: بدون المنتجات الخارجية
            'due' => $s->status === 'completed' ? round(max(0, $s->total - $s->refunded - $s->paid), 3) : 0, 'customer' => $s->customer_name ?: ($s->customer_phone ? '+'.$s->customer_phone : null),
            'phone' => $s->customer_phone, 'at' => $s->completed_at ?: $s->created_at, 'who' => $s->cashier ?: $s->admin,
            'items' => ($items[$s->id] ?? collect())->take(3)->map(fn ($i) => $i->name)->values(),
            'count' => (int) ($items[$s->id] ?? collect())->sum('qty'), 'lines' => ($items[$s->id] ?? collect())->count(),
            'methods' => ($methods[$s->id] ?? collect())->pluck('method')->values(),
            'cod' => isset($cods[$s->id]),
            'hits' => $hits($s->id),
            ] + ($sees ? ['cost' => round((float) ($costs[$s->id] ?? 0), 3), 'profit' => $s->status === 'completed' ? round($s->total - $s->refunded - (float) $s->ext - (float) ($costs[$s->id] ?? 0) - (float) ($s->delivery_cost ?? 0) * (int) $s->counted, 3) : 0] : [])),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 40)), 'summary' => $sum]);
    }

    /** تكلفة القطع المباعة (بعد المرتجع) لفواتير المحل: SUM ‏c */
    private static function costQuery()
    {
        return External::own(DB::table('pos_sale_items as i'), 'i')->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')
            ->selectRaw('COALESCE(SUM(COALESCE(i.unit_cost, v.cost, 0) * (i.qty - i.returned_qty)), 0) as c');
    }

    /** DELETE systempos/sales/{id} — حذف الفاتورة نهائياً من جذورها (المالك فقط) */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $n = Sales::destroy($id, $this->ctx($request));

        return response()->json(['message' => 'تم حذف الفاتورة '.$n.' نهائياً ورجعت الكميات للمخزون.']);
    }

    /** GET systempos/sales/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['sale' => Sales::present($id, $this->seesCost($request))]);
    }

    /** POST systempos/sales/{id}/void {reason} — للمشرف/المدير (164) */
    public function void(Request $request, int $id): JsonResponse
    {
        $this->supervisor($request) || abort(403, 'إلغاء الفاتورة يحتاج مشرف أو مدير.');
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']], ['reason.*' => 'اكتب سبب الإلغاء.']);
        Sales::void($id, $d['reason'], $this->ctx($request));

        return response()->json(['message' => 'تم إلغاء الفاتورة وإرجاع البضاعة والمبلغ.', 'sale' => Sales::present($id, $this->seesCost($request))]);
    }

    /** POST systempos/sales/{id}/return {items:[{item_id, qty, damaged}], method, reason} — المرتجع والتالف (76) */
    public function returnItems(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.item_id' => ['required', 'integer'], 'items.*.qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.damaged' => ['nullable', 'boolean'], 'method' => ['nullable', 'in:cash,knet,card,bank,link'], 'reason' => ['nullable', 'string', 'max:300']]);
        $r = Sales::returnItems($id, $d['items'], $d['method'] ?? 'cash', $d['reason'] ?? null, $this->ctx($request));

        return response()->json(['message' => 'تم المرتجع: '.number_format($r['amount'], 3).' د.ك'.($r['refund'] > 0 ? ' (يُرجع للعميل '.number_format($r['refund'], 3).')' : '').($r['from_due'] > 0 ? ' — خُصم '.number_format($r['from_due'], 3).' من الآجل' : '').'.',
            'sale' => Sales::present($id, $this->seesCost($request))] + $r);
    }

    /** POST systempos/sales/{id}/pay {method, amount} — تحصيل الآجل (60) */
    public function pay(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['method' => ['required', 'in:cash,knet,card,bank,link'], 'amount' => ['required', 'numeric', 'gt:0'], 'ref' => ['nullable', 'string', 'max:60']],
            ['amount.*' => 'اكتب المبلغ.', 'method.*' => 'اختر طريقة الدفع.']);
        $paid = Sales::payDebt($id, $d['method'], (float) $d['amount'], $this->ctx($request), $d['ref'] ?? null);

        return response()->json(['message' => 'تم تحصيل '.number_format($paid, 3).' د.ك', 'sale' => Sales::present($id, $this->seesCost($request))]);
    }

    /** POST systempos/sales/{id}/whatsapp {phone?, pdf?} — إرسال الفاتورة على واتساب (78، 79) */
    public function whatsapp(Request $request, int $id, WhatsApp $wa): JsonResponse
    {
        $sale = Sales::present($id);
        $sale['receipt_url'] = SiteUrl::of($sale['receipt_url']);
        $phone = Sales::phone($request->input('phone')) ?? ($sale['customer']['phone'] ?? null);
        $phone || throw \Illuminate\Validation\ValidationException::withMessages(['phone' => 'اكتب رقم جوال العميل.']);
        $cfg = PosConfig::get()['receipt'];
        $store = Sales::receiptStore();
        $text = WhatsApp::fill($cfg['whatsapp_text'], ['store' => $store['name'], 'number' => $sale['number'], 'total' => number_format($sale['total'], 3),
            'link' => $sale['receipt_url'].($request->input('paper') === 'a4' ? '?paper=a4' : ''),
            'name' => $sale['customer']['name'] ?? '']);
        $link = 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
        if (! $wa->configured()) {
            return response()->json(['message' => 'افتح واتساب لإرسال الفاتورة.', 'wa_link' => $link, 'sent' => false]);
        }
        $paper = $request->input('paper') === 'a4' ? 'a4' : '80';
        $err = $request->boolean('pdf', true) && $wa->canSendDocuments()
            ? $wa->sendDocument($phone, ReceiptController::pdfBytes($sale, null, $paper), ($sale['number'] ?: 'receipt').'.pdf', $text)
            : $wa->sendText($phone, $text);
        if ($err) {
            return response()->json(['message' => $err.' — تستطيع الإرسال يدوياً.', 'wa_link' => $link, 'sent' => false]);
        }
        Sales::activity('whatsapp', 'sale', $id, ['phone' => $phone], $this->ctx($request));
        if ($sale['customer'] === null || empty($sale['customer']['phone'])) {
            $c = Sales::customer($phone);
            $c && DB::table('pos_sales')->where('id', $id)->update(['customer_id' => $c->id, 'customer_phone' => $c->phone, 'customer_name' => $sale['customer']['name'] ?? $c->name]);
        }

        return response()->json(['message' => 'تم إرسال الفاتورة على واتساب.', 'sent' => true]);
    }

    /**
     * POST systempos/sales/{id}/thanks {amount, phone?, pdf?: bool, paper?: 80|a4}
     * رسالة «تم استلام المبلغ، شكراً لك» بعد التحصيل — مع الفاتورة (PDF) أو رسالة فقط.
     */
    public function thanks(Request $request, int $id, WhatsApp $wa): JsonResponse
    {
        $d = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], 'phone' => ['nullable', 'string', 'max:30'], 'pdf' => ['boolean'], 'paper' => ['nullable', 'in:80,a4']]);
        $sale = Sales::present($id);
        $phone = Sales::phone($d['phone'] ?? null) ?? ($sale['customer']['phone'] ?? null);
        $phone || throw \Illuminate\Validation\ValidationException::withMessages(['phone' => 'اكتب رقم جوال العميل.']);
        $status = $sale['due'] > 0.0005
            ? 'المتبقي على الفاتورة '.$sale['number'].': '.number_format($sale['due'], 3).' د.ك'
            : 'الفاتورة '.$sale['number'].' مدفوعة بالكامل ✅';
        $r = self::sendThanks($wa, $phone, $sale['customer']['name'] ?? null, (float) $d['amount'], $status, $request->boolean('pdf') ? [$sale] : [], $d['paper'] ?? '80');
        $r['sent'] && Sales::activity('thanks', 'sale', $id, ['phone' => $phone, 'pdf' => $request->boolean('pdf')], $this->ctx($request));

        return response()->json($r);
    }

    /** إرسال رسالة الشكر (+ فواتير PDF اختيارياً) — مشتركة بين الفاتورة والعميل */
    public static function sendThanks(WhatsApp $wa, string $phone, ?string $name, float $amount, string $status, array $sales, string $paper): array
    {
        $sales = array_map(fn ($s) => ['receipt_url' => SiteUrl::of($s['receipt_url'])] + $s, $sales);
        $store = Sales::receiptStore();
        $text = WhatsApp::fill(PosConfig::get()['wa']['paid'] ?? "تم استلام مبلغ {amount} د.ك\n{status}\nشكراً لك", [
            'name' => $name ?: 'عميلنا العزيز', 'amount' => number_format($amount, 3), 'status' => $status, 'store' => $store['name']]);
        $q = $paper === 'a4' ? '?paper=a4' : '';
        $links = collect($sales)->map(fn ($s) => '🧾 '.$s['number'].': '.$s['receipt_url'].$q)->implode("\n");
        $withLinks = $text.($links ? "\n\n".$links : '');
        $manual = 'https://wa.me/'.$phone.'?text='.rawurlencode($withLinks);
        if (! $wa->configured()) {
            return ['message' => 'افتح واتساب لإرسال الرسالة.', 'wa_link' => $manual, 'sent' => false];
        }
        if ($sales && $wa->canSendDocuments()) {
            $err = $wa->sendText($phone, $text);
            foreach (array_slice($sales, 0, 10) as $s) {
                $err ??= $wa->sendDocument($phone, ReceiptController::pdfBytes($s, null, $paper), ($s['number'] ?: 'receipt').'.pdf', 'الفاتورة '.$s['number']);
            }
        } else {
            $err = $wa->sendText($phone, $withLinks);
        }
        if ($err) {
            return ['message' => $err.' — تستطيع الإرسال يدوياً.', 'wa_link' => $manual, 'sent' => false];
        }

        return ['message' => $sales ? 'تم إرسال رسالة الشكر مع الفاتورة.' : 'تم إرسال رسالة الشكر للعميل.', 'sent' => true];
    }

    /** GET systempos/sales/{id}/pdf */
    public function pdf(Request $request, int $id): Response
    {
        $sale = Sales::present($id);

        return response(ReceiptController::pdfBytes($sale, null, $request->query('paper')), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.($sale['number'] ?: 'receipt').'.pdf"']);
    }
}
