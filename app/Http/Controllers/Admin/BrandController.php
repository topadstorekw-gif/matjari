<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** العلامات التجارية: اسم عربي وإنجليزي، شعار من مكتبة الوسائط، إظهار وإخفاء وترتيب وحذف جماعي */
class BrandController extends Controller
{
    public const CACHE_KEY = 'brands.public';

    /** شكل قسم العلامات في الرئيسية (الموقع والتطبيق): الحالي + بطاقات بالسحب + فسيفساء + بطاقات عريضة */
    public const HOME_STYLES = ['classic', 'posters', 'mosaic', 'wide'];

    /** GET /api/brands — العلامات الظاهرة في المتجر */
    public static function publicList(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            if (! \App\Support\Has::column('brands', 'name_ar')) {
                return [];   // قبل تحديث قاعدة البيانات يستخدم المتجر العلامات المكتوبة في الصفحة
            }

            return DB::table('brands as b')->leftJoin('media as m', 'm.id', '=', 'b.media_id')
                ->where('b.is_active', true)->orderBy('b.sort_order')->orderBy('b.id')
                ->get(['b.id', 'b.slug', 'b.name', 'b.name_ar', 'b.description', 'b.color', 'b.logo_url', 'm.alt', 'm.title'])
                ->map(fn ($b) => [
                    'id' => $b->id, 'slug' => $b->slug, 'name' => $b->name, 'name_ar' => $b->name_ar ?: $b->name,
                    'description' => $b->description, 'color' => $b->color,
            'meta_title' => $b->meta_title ?? null, 'meta_description' => $b->meta_description ?? null, 'logo' => $b->logo_url,
                    'alt' => $b->alt ?: $b->name, 'title' => $b->title,
                ])->all();
        });
    }

    /** العلامات الظاهرة مع عدد منتجاتها الظاهرة (لصفحة كل العلامات) */
    public static function publicListWithCounts(): array
    {
        $counts = DB::table('products')->where('is_visible', true)->whereNotNull('brand_id')->groupBy('brand_id')->pluck(DB::raw('COUNT(*)'), 'brand_id');

        $list = self::publicList();
        $home = self::homeIds(array_column($list, 'id'));

        // logo_thumb: الشعار المصغّر (400px) للمربعات الصغيرة، وإلا الأصلي — home: تظهر في الصفحة الرئيسية (الموقع والتطبيق)
        return array_map(fn ($b) => $b + ['home' => in_array($b['id'], $home, true), 'count' => (int) ($counts[$b['id']] ?? 0), 'logo_thumb' => \App\Services\Catalog::thumb($b['logo']) ?? $b['logo']], $list);
    }

    /**
     * العلامات المحددة للصفحة الرئيسية (لوحة التحكم ← واجهة المتجر ← العلامات التجارية). الترتيب من sort_order نفسه.
     * قبل أول تحديد: أول 8 ظاهرة كما كانت.
     */
    private static function homeIds(array $visibleIds): array
    {
        $saved = app(\App\Services\Settings::class)->get('home_brands')['ids'] ?? null;

        return is_array($saved) ? array_map('intval', $saved) : array_slice(array_map('intval', $visibleIds), 0, 8);
    }

    /** PUT /api/admin/brands/home {ids: [العلامات المحددة بترتيبها]} — المحددة أولاً بالترتيب ثم الباقي كما هو */
    public function home(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['present', 'array', 'max:1000'], 'ids.*' => ['integer', 'distinct']])['ids'];
        $ids = array_map('intval', array_values($ids));
        DB::transaction(function () use (&$ids) {
            $all = DB::table('brands')->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($v) => (int) $v)->all();
            $ids = array_values(array_intersect($ids, $all));
            foreach (array_merge($ids, array_values(array_diff($all, $ids))) as $order => $bid) {
                DB::table('brands')->where('id', $bid)->update(['sort_order' => $order]);
            }
            app(\App\Services\Settings::class)->set('home_brands', ['ids' => $ids]);
        });
        $this->log($request, 'brand.home', null, ['ids' => $ids]);

        return $this->index();
    }

    /** شكل قسم العلامات المختار (settings home_brands_style — صف مستقل عن home_brands حتى لا يمسح حفظ أحدهما الآخر) */
    public static function homeStyle(): string
    {
        $style = app(\App\Services\Settings::class)->get('home_brands_style')['style'] ?? null;

        return in_array($style, self::HOME_STYLES, true) ? $style : 'classic';
    }

    /** PUT /api/admin/brands/home-style {style} — نفس الشكل للموقع والتطبيق (/api/home ‏sections[].style) */
    public function setHomeStyle(Request $request): JsonResponse
    {
        $style = $request->validate(['style' => ['required', 'string', \Illuminate\Validation\Rule::in(self::HOME_STYLES)]])['style'];
        app(\App\Services\Settings::class)->set('home_brands_style', ['style' => $style]);
        Cache::forget(HomeSectionController::CACHE_KEY);
        $this->log($request, 'brand.home', null, ['style' => $style]);

        return response()->json(['home_style' => $style]);
    }

    /** GET /api/admin/brands */
    public function index(): JsonResponse
    {
        $counts = DB::table('products')->whereNotNull('brand_id')->groupBy('brand_id')->pluck(DB::raw('COUNT(*)'), 'brand_id');
        $rows = $this->query()->orderBy('b.sort_order')->orderBy('b.id')->get();
        $home = self::homeIds($rows->where('is_active', true)->pluck('id')->all());
        $list = $rows->map(fn ($b) => $this->present($b, (int) ($counts[$b->id] ?? 0)) + ['home' => in_array((int) $b->id, $home, true)]);

        return response()->json(['brands' => $list, 'home_style' => self::homeStyle()]);
    }

    /** POST /api/admin/brands */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $id = DB::table('brands')->insertGetId([
            'slug' => $this->uniqueSlug($data['slug'] ?? $data['name']),
            'name' => $data['name'],
            'name_ar' => $data['name_ar'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? null,
            'media_id' => $data['media_id'] ?? null,
            'logo_url' => isset($data['media_id']) ? DB::table('media')->where('id', $data['media_id'])->value('path') : null,
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => (int) DB::table('brands')->max('sort_order') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ] + \App\Support\SeoFields::from($request, 'brands'));
        $this->log($request, 'brand.create', $id, ['name' => $data['name']]);

        return response()->json(['brand' => $this->find($id), 'message' => 'تمت إضافة العلامة التجارية.'], 201);
    }

    /** POST /api/admin/brands/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        $b = DB::table('brands')->find($id) ?? abort(404, 'العلامة غير موجودة.');
        $data = $this->validated($request, $id);
        $changes = [
            'name' => $data['name'],
            'name_ar' => $data['name_ar'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? null,
            'is_active' => $data['is_active'] ?? (bool) $b->is_active,
            'updated_at' => now(),
        ] + \App\Support\SeoFields::from($request, 'brands');
        if (! empty($data['media_id'])) {
            $changes['media_id'] = $data['media_id'];
            $changes['logo_url'] = DB::table('media')->where('id', $data['media_id'])->value('path');
        } elseif ($request->boolean('remove_image')) {
            $changes['media_id'] = null;
            $changes['logo_url'] = null;
        }
        if (! empty($data['slug']) && $data['slug'] !== $b->slug) {
            $changes['slug'] = $this->uniqueSlug($data['slug'], $id);
        }
        DB::table('brands')->where('id', $id)->update($changes);
        $this->log($request, 'brand.update', $id, ['before' => (array) $b, 'after' => $changes]);

        return response()->json(['brand' => $this->find($id), 'message' => 'تم حفظ العلامة التجارية.']);
    }

    /** PATCH /api/admin/brands/{id}/active */
    public function toggle(Request $request, int $id): JsonResponse
    {
        DB::table('brands')->find($id) ?? abort(404, 'العلامة غير موجودة.');
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        DB::table('brands')->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
        $this->log($request, 'brand.toggle', $id, ['is_active' => (bool) $active]);

        return response()->json(['brand' => $this->find($id), 'message' => $active ? 'العلامة ظاهرة في المتجر.' : 'تم إخفاء العلامة.']);
    }

    /** POST /api/admin/brands/{id}/move */
    public function move(Request $request, int $id): JsonResponse
    {
        DB::table('brands')->find($id) ?? abort(404, 'العلامة غير موجودة.');
        $dir = $request->validate(['dir' => ['required', 'in:up,down']])['dir'];
        DB::transaction(function () use ($id, $dir) {
            $ids = DB::table('brands')->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $i = array_search($id, $ids);
            $j = $dir === 'up' ? $i - 1 : $i + 1;
            if ($j < 0 || $j >= count($ids)) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $order => $bid) {
                DB::table('brands')->where('id', $bid)->update(['sort_order' => $order]);
            }
        });
        Cache::forget(self::CACHE_KEY);

        return $this->index();
    }

    /** POST /api/admin/brands/bulk — إظهار أو إخفاء أو حذف عدة علامات */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:show,hide,delete'],
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'حدد علامة واحدة على الأقل.']);
        $ids = DB::table('brands')->whereIn('id', $data['ids'])->pluck('id');
        $n = $ids->count();
        $word = CategoryController::count($n, 'علامة واحدة', 'علامتين', 'علامات', 'علامة');

        if ($data['action'] === 'delete') {
            DB::transaction(function () use ($ids) {
                DB::table('products')->whereIn('brand_id', $ids)->update(['brand_id' => null]);
                DB::table('brands')->whereIn('id', $ids)->delete();
            });
            $this->log($request, 'brand.bulk_delete', $ids->first(), ['ids' => $ids]);

            return response()->json(['message' => "تم حذف $word."]);
        }
        DB::table('brands')->whereIn('id', $ids)->update(['is_active' => $data['action'] === 'show', 'updated_at' => now()]);
        $this->log($request, 'brand.bulk_'.$data['action'], $ids->first(), ['ids' => $ids]);

        return response()->json(['message' => ($data['action'] === 'show' ? 'تم إظهار ' : 'تم إخفاء ').$word.'.']);
    }

    /** DELETE /api/admin/brands/{id} — منتجاتها تبقى بدون علامة */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $b = DB::table('brands')->find($id) ?? abort(404, 'العلامة غير موجودة.');
        DB::transaction(function () use ($id) {
            DB::table('products')->where('brand_id', $id)->update(['brand_id' => null]);
            DB::table('brands')->where('id', $id)->delete();
        });
        $this->log($request, 'brand.delete', $id, (array) $b);

        return response()->json(['message' => "تم حذف «{$b->name}»."]);
    }

    // ===== أدوات داخلية =====

    private function validated(Request $request, ?int $id = null): array
    {
        $request->merge([
            'media_id' => $request->input('media_id') ?: null,
            'is_active' => $request->has('is_active') ? filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN) : null,
            'slug' => $request->filled('slug') ? Str::slug($request->input('slug')) : null,
            'color' => $request->filled('color') ? strtolower($request->input('color')) : null,
            'name' => trim((string) $request->input('name')),
            'name_ar' => trim((string) $request->input('name_ar')),
        ]);

        return array_filter($request->validate([
            'name' => ['required', 'string', 'max:80'],
            'name_ar' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:200'],
            'color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/'],
            'slug' => ['nullable', 'string', 'max:90', 'regex:/^[a-z0-9-]+$/'],
            'media_id' => ['nullable', 'integer', 'exists:media,id'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'اكتب اسم العلامة بالإنجليزي.',
            'name_ar.required' => 'اكتب اسم العلامة بالعربي.',
            'name.max' => 'الاسم طويل جداً.',
            'name_ar.max' => 'الاسم طويل جداً.',
            'description.max' => 'الوصف طويل جداً (200 حرف كحد أقصى).',
            'color.regex' => 'اللون غير صحيح.',
            'slug.regex' => 'الرابط يقبل أحرفاً إنجليزية صغيرة وأرقاماً وشرطة فقط.',
            'media_id.exists' => 'الشعار المختار غير موجود في مكتبة الوسائط.',
        ]), fn ($v) => $v !== null);
    }

    private function uniqueSlug(string $source, ?int $ignore = null): string
    {
        $base = Str::slug($source) ?: 'brand-'.Str::lower(Str::random(5));
        $s = $base;
        for ($n = 2; DB::table('brands')->where('slug', $s)->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))->exists(); $n++) {
            $s = "$base-$n";
        }

        return $s;
    }

    private function query()
    {
        return DB::table('brands as b')->leftJoin('media as m', 'm.id', '=', 'b.media_id')->select('b.*', 'm.alt as logo_alt');
    }

    private function find(int $id): array
    {
        return $this->present($this->query()->where('b.id', $id)->first(), DB::table('products')->where('brand_id', $id)->count());
    }

    private function present(object $b, int $products): array
    {
        return [
            'id' => $b->id, 'slug' => $b->slug, 'name' => $b->name, 'name_ar' => $b->name_ar,
            'description' => $b->description, 'color' => $b->color,
            'logo' => $b->logo_url, 'media_id' => $b->media_id, 'logo_alt' => $b->logo_alt,
            'is_active' => (bool) $b->is_active, 'sort_order' => $b->sort_order, 'products' => $products,
        ];
    }

    private function log(Request $request, string $action, ?int $id, array $details): void
    {
        Cache::forget(self::CACHE_KEY);
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'brand', 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
