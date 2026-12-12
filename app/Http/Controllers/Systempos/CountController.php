<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Backup;
use App\Services\Systempos\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * الجرد والجرد الافتتاحي (15) + الجرد بكاميرا الجوال (24) + نسخة احتياطية قبل الاعتماد (182)
 * الجرد مفتوح ← العد (بالمسح أو يدوياً) ← «اعتماد» يضبط الكميات على المعدود ويسجّل الفروقات كحركة مخزون
 */
class CountController extends Base
{
    public const KINDS = ['opening' => 'جرد افتتاحي', 'full' => 'جرد شامل', 'partial' => 'جرد جزئي'];

    /** GET systempos/counts */
    public function index(): JsonResponse
    {
        $rows = DB::table('pos_stock_counts as c')->leftJoin('admins as a', 'a.id', '=', 'c.created_by')->orderByDesc('c.id')->limit(100)->get(['c.*', 'a.name as admin']);
        $n = DB::table('pos_stock_count_items')->whereIn('count_id', $rows->pluck('id'))->groupBy('count_id')->pluck(DB::raw('COUNT(*)'), 'count_id');

        return response()->json(['counts' => $rows->map(fn ($c) => $this->summary($c, (int) ($n[$c->id] ?? 0)))]);
    }

    /** POST systempos/counts {kind, title?} */
    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['kind' => ['required', 'in:opening,full,partial'], 'title' => ['nullable', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'], 'blind' => ['nullable', 'boolean']], ['kind.*' => 'اختر نوع الجرد.', 'category_id.exists' => 'القسم غير موجود.']);
        // جرد مفاجئ لقسم (168): جزئي، كل منتجات القسم تُضاف بصفر، والعادّ لا يرى الكمية في النظام (blind)
        $cat = ! empty($d['category_id']) ? (int) $d['category_id'] : null;
        if ($cat) {
            $d['kind'] = 'partial';
        }
        if (DB::table('pos_stock_counts')->where('status', 'open')->count() >= 5) {
            throw ValidationException::withMessages(['kind' => 'عندك 5 جرود مفتوحة. اعتمد أو ألغِ واحداً أولاً.']);
        }
        $id = DB::table('pos_stock_counts')->insertGetId([
            'kind' => $d['kind'], 'title' => ($d['title'] ?? null) ?: ($cat ? 'جرد مفاجئ: '.DB::table('categories')->where('id', $cat)->value('name_ar') : null), 'status' => 'open',
            'category_id' => $cat, 'blind' => (bool) ($d['blind'] ?? (bool) $cat),
            'created_by' => $this->adminId($request), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pos_stock_counts')->where('id', $id)->update(['number' => Inventory::number('pos_stock_counts', 'CNT', $id)]);
        if ($cat) {
            $vids = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.is_service', false)->where('v.is_active', true)
                ->where(fn ($w) => $w->where('p.category_id', $cat)->orWhereExists(fn ($e) => $e->from('category_product')->whereColumn('product_id', 'p.id')->where('category_id', $cat)))
                ->limit(2000)->get(['v.id', 'v.stock_qty']);
            if ($vids->isEmpty()) {
                DB::table('pos_stock_counts')->where('id', $id)->delete();
                throw ValidationException::withMessages(['category_id' => 'لا توجد منتجات في هذا القسم.']);
            }
            foreach ($vids->chunk(500) as $ch) {
                DB::table('pos_stock_count_items')->insert($ch->map(fn ($v) => ['count_id' => $id, 'variant_id' => $v->id, 'expected' => (int) $v->stock_qty,
                    'counted' => 0, 'created_at' => now(), 'updated_at' => now()])->values()->all());
            }
        }

        return response()->json(['count' => $this->full($id, $this->seesCost($request)), 'message' => 'تم بدء الجرد.'], 201);
    }

    /** GET systempos/counts/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['count' => $this->full($id, $this->seesCost($request))]);
    }

    /**
     * POST systempos/counts/{id}/items {product_id | code, counted?, add?, unit_cost?}
     * add=1 يزيد المعدود بواحد (المسح المتكرر)، counted يضبط الرقم
     */
    public function item(Request $request, int $id): JsonResponse
    {
        $c = $this->open($id);
        $d = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'code' => ['nullable', 'string', 'max:64'],
            'counted' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'add' => ['nullable', 'integer', 'min:-1000', 'max:1000'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);
        $vq = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)');
        $v = ! empty($d['product_id']) ? (clone $vq)->where('p.id', $d['product_id'])->first(['v.id', 'v.stock_qty', 'v.cost', 'p.name_ar', 'p.is_service'])
            : (! empty($d['code']) ? DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')   // أي خيار (مقاس/لون) بباركوده
                ->where(fn ($x) => $x->where('v.barcode', trim($d['code']))->orWhere('v.sku', trim($d['code'])))->first(['v.id', 'v.stock_qty', 'v.cost', 'p.name_ar', 'p.is_service']) : null);
        if (! $v) {
            throw ValidationException::withMessages(['code' => 'المنتج غير موجود. تأكد من الباركود.']);
        }
        if ($v->is_service) {
            throw ValidationException::withMessages(['code' => 'هذا المنتج خدمة بدون مخزون.']);
        }
        $row = DB::table('pos_stock_count_items')->where('count_id', $id)->where('variant_id', $v->id)->first();
        $counted = array_key_exists('counted', $d) && $d['counted'] !== null ? (int) $d['counted'] : max(0, (int) ($row->counted ?? 0) + (int) ($d['add'] ?? 1));
        $vals = ['counted' => $counted, 'updated_at' => now()];
        if ($c->kind === 'opening' && array_key_exists('unit_cost', $d) && $this->seesCost($request)) {
            $vals['unit_cost'] = $d['unit_cost'];
        }
        if ($row) {
            DB::table('pos_stock_count_items')->where('id', $row->id)->update($vals);
        } else {
            DB::table('pos_stock_count_items')->insert($vals + ['count_id' => $id, 'variant_id' => $v->id, 'expected' => (int) $v->stock_qty,
                'unit_cost' => $vals['unit_cost'] ?? ($c->kind === 'opening' && $v->cost !== null ? $v->cost : null), 'created_at' => now()]);
        }
        DB::table('pos_stock_counts')->where('id', $id)->update(['updated_at' => now()]);

        return response()->json(['item' => ['name' => $v->name_ar, 'counted' => $counted, 'system' => empty($c->blind) ? (int) $v->stock_qty : null], 'count' => $this->full($id, $this->seesCost($request))]);
    }

    /** DELETE systempos/counts/{id}/items/{variant} */
    public function removeItem(Request $request, int $id, int $variant): JsonResponse
    {
        $this->open($id);
        DB::table('pos_stock_count_items')->where('count_id', $id)->where('variant_id', $variant)->delete();

        return response()->json(['count' => $this->full($id, $this->seesCost($request))]);
    }

    /** POST systempos/counts/{id}/apply {backup?: bool, zero_missing?: bool} — اعتماد الجرد (المالك والمدير) */
    public function apply(Request $request, int $id): JsonResponse
    {
        $c = $this->open($id);
        if (! DB::table('pos_stock_count_items')->where('count_id', $id)->exists() && ! $request->boolean('zero_missing')) {
            throw ValidationException::withMessages(['count' => 'لم يتم عد أي منتج بعد.']);
        }
        // نسخة احتياطية قبل الاعتماد (182)
        $backup = null;
        if ($request->boolean('backup', true)) {
            try {
                $backup = app(Backup::class)->create();
            } catch (\Throwable $e) {
                Log::warning('[نقطة البيع] تعذّر إنشاء نسخة احتياطية قبل الجرد: '.$e->getMessage());
                if (! $request->boolean('force')) {
                    throw ValidationException::withMessages(['backup' => 'تعذّر إنشاء النسخة الاحتياطية قبل الجرد. يمكنك الاعتماد بدون نسخة.']);
                }
            }
        }
        $stats = DB::transaction(function () use ($c, $id, $request) {
            $type = $c->kind === 'opening' ? 'opening' : 'count';
            $items = DB::table('pos_stock_count_items')->where('count_id', $id)->get();
            $up = 0;
            $down = 0;
            foreach ($items as $it) {
                $v = DB::table('product_variants')->where('id', $it->variant_id)->lockForUpdate()->first();
                if (! $v) {
                    continue;
                }
                DB::table('pos_stock_count_items')->where('id', $it->id)->update(['expected' => (int) $v->stock_qty]);
                $diff = Inventory::setQty((int) $v->id, (int) $it->counted, $type, 'count', $id, $c->number);
                $diff > 0 ? $up++ : ($diff < 0 ? $down++ : null);
                // الجرد الافتتاحي: التكلفة المكتوبة تصبح متوسط التكلفة
                if ($c->kind === 'opening' && $it->unit_cost !== null && $this->seesCost($request)) {
                    $old = $v->cost !== null ? (float) $v->cost : null;
                    DB::table('product_variants')->where('id', $v->id)->update(['cost' => round((float) $it->unit_cost, 3)]);
                    Inventory::priceChanged((int) $v->product_id, (int) $v->id, 'cost', $old, (float) $it->unit_cost, 'count');
                }
            }
            // جرد شامل: المنتجات التي لم تُعد تصبح صفراً (اختياري)
            $zeroed = 0;
            if ($c->kind === 'full' && $request->boolean('zero_missing')) {
                $missing = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
                    ->where('p.is_service', false)->where('v.stock_qty', '>', 0)
                    ->whereNotIn('v.id', $items->pluck('variant_id')->all() ?: [0])->pluck('v.id');
                foreach ($missing as $vid) {
                    $was = (int) DB::table('product_variants')->where('id', $vid)->value('stock_qty');
                    DB::table('pos_stock_count_items')->insert(['count_id' => $id, 'variant_id' => $vid, 'expected' => $was, 'counted' => 0, 'created_at' => now(), 'updated_at' => now()]);
                    Inventory::setQty((int) $vid, 0, $type, 'count', $id, $c->number.' (لم يُعد)');
                    $zeroed++;
                }
            }

            return ['up' => $up, 'down' => $down, 'zeroed' => $zeroed];
        });
        DB::table('pos_stock_counts')->where('id', $id)->update(['status' => 'applied', 'applied_at' => now(), 'backup_name' => $backup, 'updated_at' => now()]);
        $this->audit($request, 'count.apply', 'count', $id, $stats + ['backup' => $backup]);

        return response()->json(['count' => $this->full($id, $this->seesCost($request)), 'stats' => $stats, 'backup' => $backup,
            'message' => 'تم اعتماد الجرد وتحديث المخزون.'.($backup ? ' (أُخذت نسخة احتياطية قبلها)' : '')]);
    }

    /** POST systempos/counts/{id}/cancel */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $this->open($id);
        DB::table('pos_stock_counts')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);

        return response()->json(['count' => $this->full($id, $this->seesCost($request)), 'message' => 'تم إلغاء الجرد.']);
    }

    private function open(int $id): object
    {
        $c = DB::table('pos_stock_counts')->find($id) ?? abort(404, 'الجرد غير موجود.');
        if ($c->status !== 'open') {
            throw ValidationException::withMessages(['count' => 'هذا الجرد '.($c->status === 'applied' ? 'معتمد' : 'ملغى').' ولا يمكن تعديله.']);
        }

        return $c;
    }

    private function summary(object $c, int $items): array
    {
        return [
            'id' => (int) $c->id, 'number' => $c->number, 'kind' => $c->kind, 'kind_label' => self::KINDS[$c->kind] ?? $c->kind,
            'title' => $c->title, 'status' => $c->status, 'status_label' => ['open' => 'مفتوح', 'applied' => 'معتمد', 'cancelled' => 'ملغى'][$c->status] ?? $c->status,
            'items' => $items, 'admin' => $c->admin ?? null, 'backup_name' => $c->backup_name,
            'created_at' => $c->created_at, 'applied_at' => $c->applied_at,
        ];
    }

    private function full(int $id, bool $seesCost): array
    {
        $c = DB::table('pos_stock_counts as c')->leftJoin('admins as a', 'a.id', '=', 'c.created_by')->where('c.id', $id)->first(['c.*', 'a.name as admin']) ?? abort(404, 'الجرد غير موجود.');
        $items = DB::table('pos_stock_count_items as i')->join('product_variants as v', 'v.id', '=', 'i.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('i.count_id', $id)->orderByDesc('i.updated_at')->orderByDesc('i.id')
            ->get(['i.*', 'v.product_id', 'v.stock_qty', 'v.cost', 'v.barcode', 'v.sku', 'v.name_ar as variant', 'p.name_ar']);
        $open = $c->status === 'open';
        $hide = $open && ! empty($c->blind);   // الجرد المفاجئ: الكمية في النظام والفروقات تظهر بعد الاعتماد فقط
        $list = $items->map(function ($i) use ($open, $seesCost, $hide) {
            $system = $open ? (int) $i->stock_qty : (int) $i->expected;
            $diff = (int) $i->counted - $system;
            if ($hide) {
                return ['variant_id' => (int) $i->variant_id, 'product_id' => (int) $i->product_id, 'name' => $i->name_ar.($i->variant ? ' — '.$i->variant : ''),
                    'barcode' => $i->barcode, 'sku' => $i->sku, 'system' => null, 'counted' => (int) $i->counted, 'diff' => null];
            }

            return [
                'variant_id' => (int) $i->variant_id, 'product_id' => (int) $i->product_id, 'name' => $i->name_ar.($i->variant ? ' — '.$i->variant : ''), 'barcode' => $i->barcode, 'sku' => $i->sku,
                'system' => $system, 'counted' => (int) $i->counted, 'diff' => $diff,
            ] + ($seesCost ? ['unit_cost' => $i->unit_cost !== null ? (float) $i->unit_cost : null, 'diff_value' => round($diff * (float) ($i->unit_cost ?? $i->cost ?? 0), 3)] : []);
        });

        return $this->summary($c, $items->count()) + [
            'blind' => $hide, 'category_id' => $c->category_id ?? null,
            'lines' => $list->values(),
            'totals' => $hide ? ['plus' => null, 'minus' => null, 'matched' => null, 'counted' => $list->where('counted', '>', 0)->count()]
                : ['plus' => $list->where('diff', '>', 0)->sum('diff'), 'minus' => $list->where('diff', '<', 0)->sum('diff'), 'matched' => $list->where('diff', 0)->count()]
                + ($seesCost ? ['value' => round($list->sum('diff_value'), 3)] : []),
        ];
    }
}
