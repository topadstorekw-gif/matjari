<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ImageUploader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** إدارة أقسام المتجر: رئيسية وفرعية بأي عمق (حتى 5 مستويات) مع صورة لكل قسم */
class CategoryController extends Controller
{
    public const MAX_DEPTH = 5;
    public const CACHE_KEY = 'categories.tree';

    public function __construct(private ImageUploader $images) {}

    /** GET /api/categories — شجرة الأقسام الظاهرة للمتجر */
    public static function publicTree(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $rows = DB::table('categories')->where('is_active', true)
                ->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'parent_id', 'slug', 'name_ar', 'name_en', 'image_url']);
            $byParent = $rows->groupBy(fn ($r) => $r->parent_id ?? 0);
            // القسم المخفي يخفي معه كل أقسامه الفرعية
            $build = function ($parentId) use (&$build, $byParent) {
                return ($byParent[$parentId] ?? collect())->map(fn ($r) => [
                    'id' => $r->id,
                    'slug' => $r->slug,
                    'name' => $r->name_ar,
                    'name_en' => $r->name_en,
                    'image' => $r->image_url,
                    'children' => $build($r->id),
                ])->values()->all();
            };

            return $build(0);
        });
    }

    /** GET /api/admin/categories — كل الأقسام (قائمة مسطحة) مع عدد المنتجات */
    public function index(): JsonResponse
    {
        $counts = DB::table('products')->whereNotNull('category_id')
            ->groupBy('category_id')->pluck(DB::raw('COUNT(*)'), 'category_id');

        $list = DB::table('categories')->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn ($c) => $this->present($c, (int) ($counts[$c->id] ?? 0)));

        return response()->json(['categories' => $list, 'max_depth' => self::MAX_DEPTH]);
    }

    /** POST /api/admin/categories */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->checkParent(null, $data['parent_id'] ?? null);

        $image = $request->hasFile('image') ? $this->upload($request) : null;
        $parentId = $data['parent_id'] ?? null;

        $id = DB::table('categories')->insertGetId([
            'parent_id' => $parentId,
            'slug' => $this->uniqueSlug($data['slug'] ?? null, $data['name_en'] ?? null),
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'image_url' => $image,
            // القسم الجديد يظهر في آخر إخوته
            'sort_order' => (int) DB::table('categories')->where('parent_id', $parentId)->max('sort_order') + 1,
            'is_active' => $data['is_active'] ?? true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->log($request, 'category.create', $id, ['name' => $data['name_ar'], 'parent_id' => $parentId]);

        return response()->json(['category' => $this->find($id), 'message' => 'تمت إضافة القسم.'], 201);
    }

    /** POST /api/admin/categories/{id} — تعديل (POST لأن رفع الملفات لا يعمل مع PUT) */
    public function update(Request $request, int $id): JsonResponse
    {
        $cat = DB::table('categories')->find($id) ?? abort(404, 'القسم غير موجود.');
        $data = $this->validated($request, $id);
        $parentId = $data['parent_id'] ?? null;
        $this->checkParent($id, $parentId);

        $image = $cat->image_url;
        if ($request->hasFile('image')) {
            $image = $this->upload($request);
            $this->images->delete($cat->image_url);
        } elseif ($request->boolean('remove_image')) {
            $this->images->delete($cat->image_url);
            $image = null;
        }

        $changes = [
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'image_url' => $image,
            'is_active' => $data['is_active'] ?? (bool) $cat->is_active,
            'updated_at' => now(),
        ];
        if (! empty($data['slug']) && $data['slug'] !== $cat->slug) {
            $changes['slug'] = $this->uniqueSlug($data['slug'], null, $id);
        }
        if ($parentId != $cat->parent_id) {
            $changes['parent_id'] = $parentId;
            $changes['sort_order'] = (int) DB::table('categories')->where('parent_id', $parentId)->max('sort_order') + 1;
        }
        DB::table('categories')->where('id', $id)->update($changes);

        $this->log($request, 'category.update', $id, ['before' => (array) $cat, 'after' => $changes]);

        return response()->json(['category' => $this->find($id), 'message' => 'تم حفظ القسم.']);
    }

    /** PATCH /api/admin/categories/{id}/active — إظهار أو إخفاء سريع */
    public function toggle(Request $request, int $id): JsonResponse
    {
        DB::table('categories')->find($id) ?? abort(404, 'القسم غير موجود.');
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        DB::table('categories')->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
        $this->log($request, 'category.toggle', $id, ['is_active' => (bool) $active]);

        return response()->json(['category' => $this->find($id), 'message' => $active ? 'القسم ظاهر في المتجر.' : 'تم إخفاء القسم.']);
    }

    /** POST /api/admin/categories/{id}/move — تحريك القسم للأعلى أو للأسفل بين إخوته */
    public function move(Request $request, int $id): JsonResponse
    {
        $cat = DB::table('categories')->find($id) ?? abort(404, 'القسم غير موجود.');
        $dir = $request->validate(['dir' => ['required', 'in:up,down']])['dir'];

        DB::transaction(function () use ($cat, $dir) {
            $ids = DB::table('categories')->where('parent_id', $cat->parent_id)
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $i = array_search($cat->id, $ids);
            $j = $dir === 'up' ? $i - 1 : $i + 1;
            if ($j < 0 || $j >= count($ids)) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $order => $cid) {
                DB::table('categories')->where('id', $cid)->update(['sort_order' => $order]);
            }
        });
        Cache::forget(self::CACHE_KEY);

        return $this->index();
    }

    /** DELETE /api/admin/categories/{id} — أقسامه الفرعية تنتقل للقسم الأعلى، ومنتجاته تبقى بدون قسم */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $cat = DB::table('categories')->find($id) ?? abort(404, 'القسم غير موجود.');

        DB::transaction(function () use ($cat) {
            DB::table('categories')->where('parent_id', $cat->id)->update(['parent_id' => $cat->parent_id, 'updated_at' => now()]);
            DB::table('products')->where('category_id', $cat->id)->update(['category_id' => null]);
            DB::table('categories')->where('id', $cat->id)->delete();
        });
        $this->images->delete($cat->image_url);
        $this->log($request, 'category.delete', $id, (array) $cat);

        return response()->json(['message' => "تم حذف قسم «{$cat->name_ar}»."]);
    }

    // ===== أدوات داخلية =====

    private function validated(Request $request, ?int $id = null): array
    {
        // القيم القادمة من نموذج الرفع تكون نصوصاً
        $request->merge([
            'parent_id' => $request->input('parent_id') ?: null,
            'is_active' => $request->has('is_active') ? filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN) : null,
            'slug' => $request->filled('slug') ? Str::slug($request->input('slug')) : null,
        ]);

        return array_filter($request->validate([
            'name_ar' => ['required', 'string', 'max:80'],
            'name_en' => ['nullable', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:90', 'regex:/^[a-z0-9-]+$/'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['bail', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000'],
        ], [
            'name_ar.required' => 'اكتب اسم القسم بالعربي.',
            'name_ar.max' => 'اسم القسم طويل جداً (80 حرفاً كحد أقصى).',
            'name_en.max' => 'الاسم الإنجليزي طويل جداً.',
            'slug.regex' => 'رابط القسم يقبل أحرفاً إنجليزية صغيرة وأرقاماً وشرطة فقط.',
            'parent_id.exists' => 'القسم الرئيسي المختار غير موجود.',
            'image.mimes' => 'الصورة يجب أن تكون JPG أو PNG أو WebP.',
            'image.max' => 'حجم الصورة كبير جداً (الحد 5 ميجا).',
            'image.dimensions' => 'أبعاد الصورة كبيرة جداً.',
            'image.uploaded' => 'تعذّر رفع الصورة. قد تكون أكبر من الحجم المسموح في السيرفر.',
        ]), fn ($v) => $v !== null);
    }

    /** يمنع وضع القسم داخل نفسه أو داخل أحد أقسامه الفرعية، ويحدد أقصى عمق */
    private function checkParent(?int $id, ?int $parentId): void
    {
        if (! $parentId) {
            return;
        }
        $all = DB::table('categories')->get(['id', 'parent_id'])->keyBy('id');

        $depth = 1;   // مستوى القسم الأب
        for ($p = $all[$parentId] ?? null; $p; $p = $all[$p->parent_id] ?? null, $depth++) {
            if ($id && $p->id == $id) {
                throw ValidationException::withMessages(['parent_id' => 'لا يمكن وضع القسم داخل نفسه أو داخل أحد أقسامه الفرعية.']);
            }
            if ($depth > self::MAX_DEPTH) {
                break;
            }
        }
        $depth--;   // عدد المستويات فوق القسم

        $height = $id ? $this->height($id, $all->groupBy('parent_id')) : 1;
        if ($depth + $height > self::MAX_DEPTH) {
            throw ValidationException::withMessages(['parent_id' => 'الحد الأقصى '.self::MAX_DEPTH.' مستويات من الأقسام المتداخلة.']);
        }
    }

    private function height(int $id, Collection $byParent): int
    {
        return 1 + (($byParent[$id] ?? collect())->map(fn ($c) => $this->height($c->id, $byParent))->max() ?? 0);
    }

    private function uniqueSlug(?string $slug, ?string $nameEn, ?int $ignore = null): string
    {
        $base = Str::slug($slug ?: ($nameEn ?: '')) ?: 'cat-'.Str::lower(Str::random(6));
        $s = $base;
        for ($n = 2; DB::table('categories')->where('slug', $s)->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))->exists(); $n++) {
            $s = "$base-$n";
        }

        return $s;
    }

    private function upload(Request $request): string
    {
        try {
            return $this->images->store($request->file('image'), 'categories');
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }
    }

    private function find(int $id): array
    {
        $c = DB::table('categories')->find($id);

        return $this->present($c, DB::table('products')->where('category_id', $id)->count());
    }

    private function present(object $c, int $products): array
    {
        return [
            'id' => $c->id,
            'parent_id' => $c->parent_id,
            'slug' => $c->slug,
            'name_ar' => $c->name_ar,
            'name_en' => $c->name_en,
            'image' => $c->image_url,
            'sort_order' => $c->sort_order,
            'is_active' => (bool) $c->is_active,
            'products' => $products,
        ];
    }

    private function log(Request $request, string $action, int $id, array $details): void
    {
        Cache::forget(self::CACHE_KEY);
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id,
            'action' => $action,
            'entity' => 'category',
            'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
