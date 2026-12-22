<?php

namespace App\Http\Controllers\Admin;

use App\Services\External;
use App\Http\Controllers\Controller;
use App\Services\Coupons;
use App\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * لوحة التحكم ← الكوبونات والعروض
 * عرض للجميع، والإنشاء والتعديل والحذف وتشغيل/إيقاف الخانة للمالك والمدير.
 */
class CouponController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** GET admin/coupons */
    public function index(): JsonResponse
    {
        // الاستخدام الفعلي من الطلبات (بدون الملغاة): عدد الطلبات، مجموع الخصم، والمبيعات — بدون المنتجات الخارجية (حد الاستخدام used_count يعدّ الكل)
        $stats = External::joinOrders(DB::table('orders as o'))->whereNotNull('o.coupon_id')->where('o.status', '!=', 'cancelled')->groupBy('o.coupon_id')
            ->select('o.coupon_id', DB::raw('SUM('.External::orderCounts().') as orders'),
                DB::raw('SUM(o.discount - COALESCE(o.discount * '.External::orderLines().' / NULLIF(o.subtotal, 0), 0)) as discount'), DB::raw('SUM(o.total - '.External::orderAmount().') as sales'))
            ->get()->keyBy('coupon_id');
        $list = DB::table('coupons')->orderByDesc('is_active')->orderByDesc('id')->get()
            ->map(fn ($c) => $this->present($c, $stats[$c->id] ?? null));

        return response()->json([
            'coupons' => $list,
            'settings' => Coupons::settings(),
            'countries' => collect($this->settings->public()['shipping_countries'])->map(fn ($c) => ['code' => $c, 'name' => Settings::COUNTRY_NAMES[$c] ?? $c])->values(),
            'categories' => DB::table('categories')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'parent_id']),
            'brands' => DB::table('brands')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name']),
        ]);
    }

    /** GET admin/coupons/products?q= أو ?ids=1,2 — اختيار المنتجات في نموذج الكوبون */
    public function products(Request $request): JsonResponse
    {
        $q = DB::table('products as p')->leftJoin('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id'))
            ->select('p.id', 'p.name_ar', DB::raw('MIN(v.price) as price'), DB::raw('MIN(v.sku) as sku'))->groupBy('p.id', 'p.name_ar');
        if ($ids = $request->query('ids')) {
            $q->whereIn('p.id', array_slice(array_map('intval', explode(',', (string) $ids)), 0, 200));
        } else {
            $term = trim((string) $request->query('q', ''));
            if ($term !== '') {
                $q->where(fn ($w) => $w->where('p.name_ar', 'like', '%'.$term.'%')->orWhere('p.name_en', 'like', '%'.$term.'%')->orWhere('v.sku', 'like', '%'.$term.'%'));
            }
            $q->orderByDesc('p.id')->limit(20);
        }
        $rows = $q->get();
        $imgs = DB::table('product_images')->whereIn('product_id', $rows->pluck('id'))->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url'])->groupBy('product_id');

        return response()->json(['products' => $rows->map(fn ($p) => ['id' => $p->id, 'name' => $p->name_ar, 'sku' => $p->sku, 'price' => (float) $p->price,
            'image' => ($imgs[$p->id] ?? collect())->first()?->url])]);
    }

    /** POST admin/coupons */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $id = DB::table('coupons')->insertGetId($data + ['used_count' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->log($request, 'coupon.create', $id, ['code' => $data['code']]);

        return response()->json(['message' => $data['is_auto'] ? 'تم إنشاء العرض.' : 'تم إنشاء الكوبون.', 'coupon' => $this->present(DB::table('coupons')->find($id))], 201);
    }

    /** PUT admin/coupons/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        $c = DB::table('coupons')->find($id) ?? abort(404, 'الكوبون غير موجود.');
        $data = $this->validated($request, $c);
        DB::table('coupons')->where('id', $id)->update($data + ['updated_at' => now()]);
        $this->log($request, 'coupon.update', $id, ['code' => $data['code']]);

        return response()->json(['message' => 'تم حفظ التعديلات.', 'coupon' => $this->present(DB::table('coupons')->find($id))]);
    }

    /** PATCH admin/coupons/{id}/active */
    public function toggle(Request $request, int $id): JsonResponse
    {
        $c = DB::table('coupons')->find($id) ?? abort(404, 'الكوبون غير موجود.');
        $on = $request->validate(['active' => ['required', 'boolean']])['active'];
        DB::table('coupons')->where('id', $id)->update(['is_active' => $on, 'updated_at' => now()]);
        $this->log($request, 'coupon.toggle', $id, ['code' => $c->code, 'active' => $on]);

        return response()->json(['message' => $on ? 'تم التفعيل.' : 'تم الإيقاف.']);
    }

    /** DELETE admin/coupons/{id} — الطلبات السابقة تحتفظ بالكود ومبلغ الخصم */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $c = DB::table('coupons')->find($id) ?? abort(404, 'الكوبون غير موجود.');
        DB::table('coupons')->where('id', $id)->delete();
        $this->log($request, 'coupon.delete', $id, ['code' => $c->code]);

        return response()->json(['message' => 'تم الحذف.']);
    }

    /** PUT admin/coupons/settings — خانة كود الخصم في السلة، والعروض التلقائية */
    public function settings(Request $request): JsonResponse
    {
        $d = $request->validate(['codes_enabled' => ['required', 'boolean'], 'offers_enabled' => ['required', 'boolean']]);
        $this->settings->set('coupons', $d);
        $this->log($request, 'coupon.settings', null, $d);

        return response()->json(['message' => 'تم الحفظ.', 'settings' => Coupons::settings()]);
    }

    private function validated(Request $request, ?object $current = null): array
    {
        $auto = $request->boolean('is_auto');
        if ($auto && ! $request->filled('code')) {
            // العرض التلقائي لا يحتاج كوداً يكتبه العميل: نولّد معرّفاً داخلياً
            $request->merge(['code' => $current && $current->is_auto ? $current->code : 'OFFER-'.strtoupper(\Illuminate\Support\Str::random(6))]);
        }
        $request->merge(['code' => Coupons::normalize((string) $request->input('code'))]);
        $d = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9\x{0600}-\x{06FF}_-]+$/u', Rule::unique('coupons', 'code')->ignore($current?->id)],
            'title' => [$auto ? 'required' : 'nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300'],
            'is_auto' => ['boolean'],
            'type' => ['required', Rule::in(array_keys(Coupons::TYPES))],
            'value' => ['required_unless:type,free_shipping', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'max_discount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'free_shipping' => ['boolean'],
            'min_order' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'min_items' => ['nullable', 'integer', 'min:0', 'max:999'],
            'applies_to' => ['required', Rule::in(array_keys(Coupons::APPLIES))],
            'target_ids' => ['nullable', 'array', 'max:500'],
            'target_ids.*' => ['integer', 'min:1'],
            'exclude_ids' => ['nullable', 'array', 'max:500'],
            'exclude_ids.*' => ['integer', 'min:1'],
            'exclude_sale' => ['boolean'],
            'countries' => ['nullable', 'array', 'max:20'],
            'countries.*' => ['string', Rule::in(array_keys(Settings::COUNTRY_NAMES))],
            'customer_scope' => ['required', Rule::in(array_keys(Coupons::SCOPES))],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'per_customer_limit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['boolean'],
        ], [
            'code.required' => 'اكتب كود الخصم.',
            'code.min' => 'الكود 3 أحرف على الأقل.',
            'code.regex' => 'الكود: حروف وأرقام و - أو _ فقط، بدون مسافات.',
            'code.unique' => 'هذا الكود مستخدم في كوبون آخر.',
            'title.required' => 'اكتب اسم العرض (يظهر للعميل في السلة).',
            'value.required_unless' => 'اكتب قيمة الخصم.',
            'ends_at.after' => 'تاريخ الانتهاء يجب أن يكون بعد تاريخ البدء.',
        ]);
        if ($d['type'] === 'percent' && (float) ($d['value'] ?? 0) > 100) {
            abort(response()->json(['error' => ['message' => 'النسبة لا تزيد عن 100%.', 'fields' => ['value' => ['النسبة لا تزيد عن 100%.']]]], 422));
        }
        if ($d['applies_to'] !== 'all' && empty($d['target_ids'])) {
            $what = ['products' => 'المنتجات', 'categories' => 'الأقسام', 'brands' => 'العلامات التجارية'][$d['applies_to']];
            abort(response()->json(['error' => ['message' => "اختر {$what} التي يشملها الخصم.", 'fields' => ['target_ids' => ["اختر {$what}."]]]], 422));
        }
        $ids = fn ($a) => $a ? json_encode(array_values(array_unique(array_map('intval', $a)))) : null;
        $tz = 'Asia/Kuwait';

        return [
            'code' => $d['code'],
            'title' => trim((string) ($d['title'] ?? '')) ?: null,
            'note' => trim((string) ($d['note'] ?? '')) ?: null,
            'is_auto' => $auto,
            'type' => $d['type'],
            'value' => $d['type'] === 'free_shipping' ? 0 : round((float) $d['value'], 3),
            'max_discount' => $d['type'] === 'percent' && ($d['max_discount'] ?? null) ? round((float) $d['max_discount'], 3) : null,
            'free_shipping' => $d['type'] !== 'free_shipping' && $request->boolean('free_shipping'),
            'min_order' => round((float) ($d['min_order'] ?? 0), 3),
            'min_items' => (int) ($d['min_items'] ?? 0),
            'applies_to' => $d['applies_to'],
            'target_ids' => $d['applies_to'] === 'all' ? null : $ids($d['target_ids'] ?? []),
            'exclude_ids' => $ids($d['exclude_ids'] ?? []),
            'exclude_sale' => $request->boolean('exclude_sale'),
            'countries' => ! empty($d['countries']) ? json_encode(array_values(array_unique($d['countries']))) : null,
            'customer_scope' => $d['customer_scope'],
            'usage_limit' => $d['usage_limit'] ?? null,
            'per_customer_limit' => (int) ($d['per_customer_limit'] ?? 0),
            // التواريخ تُكتب بتوقيت الكويت في اللوحة
            'starts_at' => ! empty($d['starts_at']) ? CarbonImmutable::parse($d['starts_at'], $tz)->utc() : null,
            'ends_at' => ! empty($d['ends_at']) ? CarbonImmutable::parse($d['ends_at'], $tz)->utc() : null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ];
    }

    private function present(object $c, ?object $s = null): array
    {
        $now = now();
        $state = ! $c->is_active ? 'off'
            : ($c->ends_at && $now->gt($c->ends_at) ? 'expired'
            : ($c->starts_at && $now->lt($c->starts_at) ? 'scheduled'
            : ($c->usage_limit !== null && \App\Services\Coupons::used($c) >= $c->usage_limit ? 'used_up' : 'active')));
        $iso = fn ($t) => $t ? CarbonImmutable::parse($t)->toIso8601String() : null;

        return [
            'id' => $c->id, 'code' => $c->code, 'title' => $c->title, 'note' => $c->note, 'is_auto' => (bool) $c->is_auto,
            'type' => $c->type, 'value' => (float) $c->value, 'max_discount' => $c->max_discount !== null ? (float) $c->max_discount : null,
            'free_shipping' => (bool) $c->free_shipping, 'min_order' => (float) $c->min_order, 'min_items' => (int) $c->min_items,
            'applies_to' => $c->applies_to, 'target_ids' => json_decode((string) $c->target_ids, true) ?: [],
            'exclude_ids' => json_decode((string) $c->exclude_ids, true) ?: [], 'exclude_sale' => (bool) $c->exclude_sale,
            'countries' => json_decode((string) $c->countries, true) ?: [], 'customer_scope' => $c->customer_scope,
            'usage_limit' => $c->usage_limit !== null ? (int) $c->usage_limit : null, 'per_customer_limit' => (int) $c->per_customer_limit,
            'used_count' => \App\Services\Coupons::used($c), 'starts_at' => $iso($c->starts_at), 'ends_at' => $iso($c->ends_at),
            'is_active' => (bool) $c->is_active, 'state' => $state, 'label' => Coupons::label($c),
            'stats' => ['orders' => (int) ($s->orders ?? 0), 'discount' => round((float) ($s->discount ?? 0), 3), 'sales' => round((float) ($s->sales ?? 0), 3)],
        ];
    }

    private function log(Request $request, string $action, ?int $id, array $details): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'coupon', 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
