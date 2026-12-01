<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/** واجهة المتجر: أقسام الصفحة الرئيسية وترتيبها، ومنتجات كل قسم */
class HomeSectionController extends Controller
{
    public const CACHE_KEY = 'home.data';
    public const SOURCES = ['category' => 'من قسم', 'latest' => 'أحدث المنتجات', 'sale' => 'المنتجات المخفّضة', 'featured' => 'المنتجات المميزة'];

    /** GET /api/home — الصفحة الرئيسية للمتجر بالترتيب، مع منتجات كل قسم */
    public static function publicData(): array
    {
        if (! Schema::hasTable('home_sections')) {
            return ['sections' => null];   // قبل تحديث قاعدة البيانات: المتجر يعرض التصميم الحالي
        }

        return Cache::remember(self::CACHE_KEY, 300, function () {
            $out = [];
            $sections = DB::table('home_sections as h')->leftJoin('categories as c', 'c.id', '=', 'h.category_id')
                ->where('h.is_active', true)->orderBy('h.sort_order')->orderBy('h.id')
                ->get(['h.*', 'c.name_ar as category_name', 'c.is_active as category_active']);
            foreach ($sections as $s) {
                if ($s->type !== 'products') {
                    $out[] = ['type' => $s->type, 'title' => $s->title];
                    continue;
                }
                if ($s->source === 'category' && (! $s->category_id || ! $s->category_active)) {
                    continue;
                }
                $products = self::products($s);
                if (! $products) {
                    continue;   // لا نعرض قسماً فارغاً
                }
                $out[] = [
                    'type' => 'products', 'id' => $s->id, 'title' => $s->title ?: $s->category_name, 'layout' => $s->layout,
                    'link' => $s->show_link && $s->source === 'category' ? 'search.html?q='.rawurlencode($s->category_name) : null,
                    'products' => $products,
                ];
            }

            return ['sections' => $out];
        });
    }

    /** منتجات قسم: الظاهرة فقط، مع السعر والمخزون والصورة الأولى */
    public static function products(object $s): array
    {
        $q = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->where('p.is_visible', true);

        if ($s->source === 'category') {
            // القسم وكل أقسامه الفرعية
            $ids = [$s->category_id];
            for ($level = $ids, $i = 0; $level && $i < 6; $i++) {
                $level = DB::table('categories')->whereIn('parent_id', $level)->where('is_active', true)->pluck('id')->all();
                $ids = array_merge($ids, $level);
            }
            $q->whereExists(fn ($e) => $e->from('category_product')->whereColumn('product_id', 'p.id')->whereIn('category_id', $ids));
        }
        if ($s->source === 'sale') {
            $q->whereNotNull('v.compare_at_price')->whereColumn('v.compare_at_price', '>', 'v.price');
        }
        if ($s->source === 'featured') {
            $q->where('p.is_featured', true);
        }
        $rows = $q->orderByRaw('v.stock_qty = 0')->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->limit(max(1, min(24, (int) $s->item_limit)))
            ->get(['p.id', 'p.slug', 'p.name_ar', 'v.price', 'v.compare_at_price', 'v.stock_qty']);
        $images = DB::table('product_images')->whereIn('product_id', $rows->pluck('id'))->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');

        return $rows->map(function ($r) use ($images) {
            $img = ($images[$r->id] ?? collect())->first();

            return [
                'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name_ar,
                'price' => (float) $r->price, 'old' => $r->compare_at_price !== null ? (float) $r->compare_at_price : null,
                'stock' => (int) $r->stock_qty, 'image' => $img->url ?? null, 'alt' => $img->alt_ar ?? $r->name_ar,
            ];
        })->all();
    }

    /** GET /api/admin/home-sections */
    public function index(): JsonResponse
    {
        $rows = DB::table('home_sections as h')->leftJoin('categories as c', 'c.id', '=', 'h.category_id')
            ->orderBy('h.sort_order')->orderBy('h.id')->get(['h.*', 'c.name_ar as category_name']);

        return response()->json([
            'sections' => $rows->map(fn ($s) => $this->present($s)),
            'sources' => self::SOURCES,
        ]);
    }

    /** POST /api/admin/home-sections — قسم منتجات جديد */
    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request);
        $id = DB::table('home_sections')->insertGetId($d + [
            'type' => 'products',
            'sort_order' => (int) DB::table('home_sections')->max('sort_order') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->touch($request, 'home.create', $id);

        return response()->json(['section' => $this->find($id), 'message' => 'تمت إضافة القسم إلى الصفحة الرئيسية.'], 201);
    }

    /** POST /api/admin/home-sections/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        $s = DB::table('home_sections')->find($id) ?? abort(404, 'القسم غير موجود.');
        if ($s->type === 'products') {
            DB::table('home_sections')->where('id', $id)->update($this->validated($request) + ['updated_at' => now()]);
        } else {
            // البنر وبطاقات الأقسام والعلامات: العنوان فقط
            $title = $request->validate(['title' => ['nullable', 'string', 'max:120']])['title'] ?? null;
            DB::table('home_sections')->where('id', $id)->update(['title' => $title ?: $s->title, 'updated_at' => now()]);
        }
        $this->touch($request, 'home.update', $id);

        return response()->json(['section' => $this->find($id), 'message' => 'تم حفظ القسم.']);
    }

    /** PATCH /api/admin/home-sections/{id}/active */
    public function toggle(Request $request, int $id): JsonResponse
    {
        DB::table('home_sections')->find($id) ?? abort(404, 'القسم غير موجود.');
        $on = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        DB::table('home_sections')->where('id', $id)->update(['is_active' => $on, 'updated_at' => now()]);
        $this->touch($request, 'home.toggle', $id);

        return response()->json(['section' => $this->find($id), 'message' => $on ? 'القسم ظاهر في الصفحة الرئيسية.' : 'تم إخفاء القسم من الصفحة الرئيسية.']);
    }

    /** POST /api/admin/home-sections/{id}/move */
    public function move(Request $request, int $id): JsonResponse
    {
        DB::table('home_sections')->find($id) ?? abort(404, 'القسم غير موجود.');
        $dir = $request->validate(['dir' => ['required', 'in:up,down,top,bottom']])['dir'];
        DB::transaction(function () use ($id, $dir) {
            $ids = DB::table('home_sections')->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $i = array_search($id, $ids);
            array_splice($ids, $i, 1);
            $j = match ($dir) { 'up' => max(0, $i - 1), 'down' => min(count($ids), $i + 1), 'top' => 0, 'bottom' => count($ids) };
            array_splice($ids, $j, 0, [$id]);
            foreach ($ids as $order => $sid) {
                DB::table('home_sections')->where('id', $sid)->update(['sort_order' => $order]);
            }
        });
        Cache::forget(self::CACHE_KEY);

        return $this->index();
    }

    /** DELETE /api/admin/home-sections/{id} — أقسام المنتجات فقط */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $s = DB::table('home_sections')->find($id) ?? abort(404, 'القسم غير موجود.');
        if ($s->type !== 'products') {
            abort(422, 'هذا القسم أساسي في الصفحة ولا يمكن حذفه. تستطيع إخفاءه.');
        }
        DB::table('home_sections')->where('id', $id)->delete();
        $this->touch($request, 'home.delete', $id);

        return response()->json(['message' => 'تم حذف القسم من الصفحة الرئيسية.']);
    }

    /** ربط قسم المتجر بالصفحة الرئيسية من نموذج القسم: none | carousel | grid */
    public static function syncCategory(int $categoryId, string $layout, string $name): void
    {
        $existing = DB::table('home_sections')->where('type', 'products')->where('source', 'category')->where('category_id', $categoryId)->first();
        if ($layout === 'none') {
            if ($existing) {
                DB::table('home_sections')->where('id', $existing->id)->delete();
            }
        } elseif ($existing) {
            DB::table('home_sections')->where('id', $existing->id)->update(['layout' => $layout, 'is_active' => true, 'updated_at' => now()]);
        } else {
            // في آخر الصفحة، وقبل العلامات التجارية إذا كانت هي آخر قسم
            $last = DB::table('home_sections')->orderByDesc('sort_order')->orderByDesc('id')->first();
            $order = $last ? $last->sort_order + 1 : 0;
            if ($last && $last->type === 'brands') {
                $order = $last->sort_order;
                DB::table('home_sections')->where('id', $last->id)->increment('sort_order');
            }
            DB::table('home_sections')->insert([
                'type' => 'products', 'title' => $name, 'source' => 'category', 'category_id' => $categoryId,
                'layout' => $layout, 'item_limit' => $layout === 'grid' ? 8 : 12, 'show_link' => true, 'is_active' => true,
                'sort_order' => $order,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    // ===== أدوات داخلية =====

    private function validated(Request $request): array
    {
        $request->merge(['category_id' => $request->input('category_id') ?: null]);
        $d = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'source' => ['required', Rule::in(array_keys(self::SOURCES))],
            'category_id' => ['nullable', 'required_if:source,category', 'integer', 'exists:categories,id'],
            'layout' => ['required', 'in:carousel,grid'],
            'item_limit' => ['required', 'integer', 'min:2', 'max:24'],
            'show_link' => ['nullable', 'boolean'],
        ], [
            'source.required' => 'اختر مصدر المنتجات.',
            'category_id.required_if' => 'اختر القسم الذي تُعرض منتجاته.',
            'category_id.exists' => 'القسم المختار غير موجود.',
            'layout.required' => 'اختر طريقة العرض.',
            'item_limit.min' => 'أقل عدد منتجين.',
            'item_limit.max' => 'أكثر عدد 24 منتجاً.',
            'title.max' => 'العنوان طويل جداً.',
        ]);
        if ($d['source'] === 'category' && empty($d['title'])) {
            $d['title'] = DB::table('categories')->where('id', $d['category_id'])->value('name_ar');
        }
        if (empty($d['title'])) {
            $d['title'] = self::SOURCES[$d['source']];
        }
        if ($d['source'] !== 'category') {
            $d['category_id'] = null;
        }
        $d['show_link'] = (bool) ($d['show_link'] ?? true);

        return $d;
    }

    private function find(int $id): array
    {
        return $this->present(DB::table('home_sections as h')->leftJoin('categories as c', 'c.id', '=', 'h.category_id')
            ->where('h.id', $id)->first(['h.*', 'c.name_ar as category_name']));
    }

    private function present(object $s): array
    {
        $count = $s->type === 'products' ? count(self::products($s)) : null;

        return [
            'id' => $s->id, 'type' => $s->type, 'title' => $s->title, 'source' => $s->source,
            'category_id' => $s->category_id, 'category_name' => $s->category_name ?? null,
            'layout' => $s->layout, 'item_limit' => (int) $s->item_limit, 'show_link' => (bool) $s->show_link,
            'is_active' => (bool) $s->is_active, 'products' => $count,
        ];
    }

    private function touch(Request $request, string $action, int $id): void
    {
        Cache::forget(self::CACHE_KEY);
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'home_section', 'entity_id' => $id,
            'details' => null, 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
