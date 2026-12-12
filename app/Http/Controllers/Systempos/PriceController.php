<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Inventory;
use App\Services\Systempos\Qr;
use App\Services\Systempos\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الأسعار (المرحلة 4):
 * - 67 تغيير الأسعار بالجملة (نسبة/مبلغ/سعر ثابت/هامش على التكلفة) لقسم أو علامة أو بحث أو منتجات محددة، مع معاينة وتراجع
 * - 66 سعر المحل: نفس الأداة على الحقل pos_price (فارغ = سعر الموقع)
 * - 97 ملصقات الرف بـ QR (رابط المنتج في المتجر) + السعر
 */
class PriceController extends Base
{
    private function rules(Request $request): array
    {
        return $request->validate([
            'field' => ['required', 'in:price,pos_price'],
            'mode' => ['required', 'in:pct,amount,set,margin,clear'],
            'value' => ['nullable', 'numeric', 'min:-99', 'max:999999'],
            'round' => ['nullable', 'in:none,0.050,0.100,0.250,0.500,1,0.990'],
            'scope.category_id' => ['nullable', 'integer'], 'scope.brand_id' => ['nullable', 'integer'], 'scope.q' => ['nullable', 'string', 'max:100'],
            'scope.variant_ids' => ['nullable', 'array', 'max:2000'], 'scope.all' => ['nullable', 'boolean'], 'scope.only_store' => ['nullable', 'boolean'], 'scope.on_sale' => ['nullable', 'in:any,yes,no'],
            'title' => ['nullable', 'string', 'max:200'],
        ], ['mode.*' => 'اختر طريقة التغيير.']);
    }

    /** يحسب التغييرات بدون حفظ */
    private function compute(array $d): array
    {
        $sc = $d['scope'] ?? [];
        $q = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.is_active', true)
            ->when($sc['category_id'] ?? null, function ($w, $c) {
                $ids = DB::table('categories')->where('parent_id', $c)->pluck('id')->push($c);
                $w->where(fn ($x) => $x->whereIn('p.category_id', $ids)->orWhereIn('p.id', DB::table('category_product')->whereIn('category_id', $ids)->select('product_id')));
            })
            ->when($sc['brand_id'] ?? null, fn ($w, $b) => $w->where('p.brand_id', $b))
            ->when(! empty($sc['variant_ids']), fn ($w) => $w->whereIn('v.id', array_map('intval', $sc['variant_ids'])))
            ->when(! empty($sc['only_store']), fn ($w) => $w->where('p.is_visible', true))
            ->when(($sc['on_sale'] ?? 'any') === 'yes', fn ($w) => $w->whereNotNull('v.compare_at_price'))
            ->when(($sc['on_sale'] ?? 'any') === 'no', fn ($w) => $w->whereNull('v.compare_at_price'));
        if (trim((string) ($sc['q'] ?? '')) !== '') {
            Sales::search($q, $sc['q']);
        }
        if (empty($sc['category_id']) && empty($sc['brand_id']) && empty($sc['variant_ids']) && trim((string) ($sc['q'] ?? '')) === '' && empty($sc['all'])) {
            // حماية من تغيير كل المتجر بالخطأ: يجب اختيار نطاق (أو all=true صراحة)
            if (! request()->boolean('scope.all')) {
                throw ValidationException::withMessages(['scope' => 'اختر قسماً أو علامة أو منتجات، أو فعّل «كل المنتجات».']);
            }
        }
        $rows = $q->limit(3000)->get(['v.id', 'v.product_id', 'p.name_ar', 'v.name_ar as variant', 'v.price', 'v.compare_at_price', 'v.pos_price', 'v.cost']);
        $field = $d['field'];
        $val = (float) ($d['value'] ?? 0);
        $round = $d['round'] ?? 'none';
        $out = [];
        foreach ($rows as $r) {
            $base = $field === 'pos_price' ? (float) ($r->pos_price ?? $r->price) : (float) $r->price;
            $old = $field === 'pos_price' ? ($r->pos_price !== null ? (float) $r->pos_price : null) : (float) $r->price;
            $new = match ($d['mode']) {
                'pct' => $base * (1 + $val / 100),
                'amount' => $base + $val,
                'set' => $val,
                'margin' => $r->cost !== null ? (float) $r->cost * (1 + $val / 100) : null,
                'clear' => null,
            };
            if ($d['mode'] === 'margin' && $new === null) {
                continue;   // بدون تكلفة لا يُحسب الهامش
            }
            if ($new !== null) {
                $new = max(0, $new);
                if ($round === '0.990') {
                    $new = max(0.99, floor($new) + 0.99);   // 4.990 بدل 5
                } elseif ($round !== 'none') {
                    $st = (float) $round;
                    $new = round($new / $st) * $st;
                }
                $new = round($new, 3);
            }
            if ($field === 'price' && $new === null) {
                continue;
            }
            if ($new === $old || ($new !== null && $old !== null && abs($new - $old) < 0.0005)) {
                continue;
            }
            $out[] = ['variant_id' => (int) $r->id, 'product_id' => (int) $r->product_id, 'name' => $r->name_ar.($r->variant ? ' — '.$r->variant : ''),
                'old' => $old, 'new' => $new, 'compare' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null, 'cost' => $r->cost !== null ? (float) $r->cost : null,
                'below_cost' => $new !== null && $r->cost !== null && $new < (float) $r->cost];
        }

        return $out;
    }

    /** POST systempos/prices/preview */
    public function preview(Request $request): JsonResponse
    {
        $ch = $this->compute($this->rules($request));

        return response()->json(['changes' => array_slice($ch, 0, 500), 'count' => count($ch), 'below_cost' => count(array_filter($ch, fn ($c) => $c['below_cost']))]);
    }

    /** POST systempos/prices/apply — يحفظ ويسجّل دفعة يمكن التراجع عنها */
    public function apply(Request $request): JsonResponse
    {
        $d = $this->rules($request);
        $ch = $this->compute($d);
        $ch || abort(422, 'لا يوجد ما يتغير.');
        $field = $d['field'];
        $id = DB::transaction(function () use ($ch, $d, $field, $request) {
            $saved = [];
            foreach ($ch as $c) {
                $v = DB::table('product_variants')->where('id', $c['variant_id'])->lockForUpdate()->first();
                $upd = [$field => $c['new'], 'updated_at' => now()];
                // السعر الجديد أعلى من «السعر قبل الخصم» ← يُلغى الخصم
                if ($field === 'price' && $v->compare_at_price !== null && $c['new'] >= (float) $v->compare_at_price) {
                    $upd['compare_at_price'] = null;
                }
                DB::table('product_variants')->where('id', $v->id)->update($upd);
                $saved[] = ['variant_id' => $v->id, 'old' => $v->{$field} !== null ? (float) $v->{$field} : null, 'new' => $c['new'],
                    'old_compare' => $v->compare_at_price !== null ? (float) $v->compare_at_price : null, 'new_compare' => array_key_exists('compare_at_price', $upd) ? null : ($v->compare_at_price !== null ? (float) $v->compare_at_price : null)];
                if ($field === 'price') {
                    Inventory::compareVariant($v, (int) $v->id, 'bulk', 'manual');
                }
            }
            $modes = ['pct' => 'نسبة', 'amount' => 'مبلغ', 'set' => 'سعر ثابت', 'margin' => 'هامش على التكلفة', 'clear' => 'إلغاء سعر المحل'];
            $title = trim((string) ($d['title'] ?? '')) ?: (($field === 'pos_price' ? 'سعر المحل: ' : 'سعر البيع: ').$modes[$d['mode']].(isset($d['value']) ? ' '.$d['value'] : ''));

            return DB::table('pos_price_batches')->insertGetId(['title' => mb_substr($title, 0, 200), 'field' => $field, 'rule' => json_encode($d, JSON_UNESCAPED_UNICODE),
                'changes' => json_encode($saved), 'count' => count($saved), 'admin_id' => $this->adminId($request), 'created_at' => now(), 'updated_at' => now()]);
        });
        ProductController::flushStore();
        Sales::activity('price.bulk', 'price_batch', $id, ['count' => count($ch), 'field' => $field], $this->ctx($request));

        return response()->json(['message' => 'تم تغيير '.count($ch).' سعر.', 'id' => $id]);
    }

    /** GET systempos/prices/batches */
    public function batches(): JsonResponse
    {
        return response()->json(['batches' => DB::table('pos_price_batches as b')->leftJoin('admins as a', 'a.id', '=', 'b.admin_id')->orderByDesc('b.id')->limit(50)
            ->get(['b.id', 'b.title', 'b.field', 'b.count', 'b.created_at', 'b.undone_at', 'a.name as admin'])]);
    }

    /** POST systempos/prices/batches/{id}/undo — يرجع الأسعار القديمة (ما لم يتغير السعر بعدها) */
    public function undo(Request $request, int $id): JsonResponse
    {
        $b = DB::table('pos_price_batches')->find($id) ?? abort(404, 'غير موجود.');
        $b->undone_at && abort(422, 'تم التراجع عن هذا التغيير من قبل.');
        $skipped = 0;
        $done = 0;
        DB::transaction(function () use ($b, $request, &$skipped, &$done) {
            foreach (json_decode($b->changes, true) as $c) {
                $v = DB::table('product_variants')->where('id', $c['variant_id'])->lockForUpdate()->first();
                $cur = $v ? $v->{$b->field} : null;
                if (! $v || ($cur === null ? $c['new'] !== null : ($c['new'] === null || abs((float) $cur - (float) $c['new']) > 0.0005))) {
                    $skipped++;   // تغيّر السعر بعد الدفعة — لا نلمسه

                    continue;
                }
                $upd = [$b->field => $c['old'], 'updated_at' => now()];
                if ($b->field === 'price' && array_key_exists('old_compare', $c) && $c['old_compare'] !== $c['new_compare']) {
                    $upd['compare_at_price'] = $c['old_compare'];
                }
                DB::table('product_variants')->where('id', $v->id)->update($upd);
                if ($b->field === 'price') {
                    Inventory::compareVariant($v, (int) $v->id, 'bulk', 'manual');
                }
                $done++;
            }
            DB::table('pos_price_batches')->where('id', $b->id)->update(['undone_at' => now(), 'undone_by' => $this->adminId($request), 'updated_at' => now()]);
        });
        ProductController::flushStore();

        return response()->json(['message' => "تم التراجع عن {$done} سعر.".($skipped ? " ({$skipped} تغيّر سعرها بعد ذلك فلم تُلمس)" : '')]);
    }

    /** POST systempos/labels/shelf {items:[{variant_id}], show_qr} — ملصقات الرف (97) */
    public function shelf(Request $request): JsonResponse
    {
        $d = $request->validate(['items' => ['required', 'array', 'min:1', 'max:300'], 'items.*.variant_id' => ['required', 'integer']]);
        $ids = array_map(fn ($i) => (int) $i['variant_id'], $d['items']);
        $rows = Sales::variants()->whereIn('v.id', $ids)->get(array_merge(Sales::VARIANT_COLS, ['p.slug']))->keyBy('variant_id');
        $cfg = \App\Services\Systempos\PosConfig::get();
        $out = [];
        foreach ($ids as $vid) {
            $r = $rows[$vid] ?? null;
            if (! $r) {
                continue;
            }
            $url = $r->is_visible ? url('/p/'.rawurlencode($r->slug)) : null;
            $out[] = ['variant_id' => $vid, 'name' => $r->name_ar, 'variant' => $r->variant_name, 'price' => Sales::price($r, $cfg),
                'compare_at' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null, 'barcode' => $r->barcode, 'url' => $url,
                'qr' => $url ? Qr::svg($url) : null];
        }

        return response()->json(['labels' => $out, 'store' => Sales::receiptStore()['name']]);
    }
}
