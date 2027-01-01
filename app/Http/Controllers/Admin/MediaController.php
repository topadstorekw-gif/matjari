<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ImageUploader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** مكتبة الوسائط: مجلدات وصور مع النص البديل والعنوان والوصف (SEO) */
class MediaController extends Controller
{
    public function __construct(private ImageUploader $images) {}

    /** GET /api/admin/media?folder=ID&q=نص — محتوى مجلد، أو نتائج البحث (المجلدات بالاسم والصور) في كل المجلدات */
    public function index(Request $request): JsonResponse
    {
        $folderId = $request->integer('folder') ?: null;
        $q = trim((string) $request->query('q', ''));
        if ($folderId && ! DB::table('media_folders')->where('id', $folderId)->exists()) {
            $folderId = null;
        }

        $files = DB::table('media')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('alt', 'like', "%$q%")
                ->orWhere('title', 'like', "%$q%")->orWhere('original_name', 'like', "%$q%")))
            ->when($q === '', fn ($w) => $w->where('folder_id', $folderId))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(500)->get();

        $usage = $this->usage($files->pluck('id')->all());

        // البحث يشمل أسماء المجلدات في كل المستويات (مع مكان المجلد path)
        $folders = $q !== ''
            ? DB::table('media_folders')->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orderBy('name')->limit(200)->get()
                ->map(fn ($f) => $this->presentFolder($f) + ['path' => array_column($this->breadcrumbs($f->parent_id), 'name')])
            : DB::table('media_folders')->where('parent_id', $folderId)->orderBy('name')->get()
                ->map(fn ($f) => $this->presentFolder($f));

        return response()->json([
            'folder' => $folderId,
            'breadcrumbs' => $this->breadcrumbs($folderId),
            'folders' => $folders,
            'files' => $files->map(fn ($m) => $this->present($m, $usage[$m->id] ?? 0)),
            'all_folders' => DB::table('media_folders')->orderBy('name')->get(['id', 'parent_id', 'name']),
        ]);
    }

    /** POST /api/admin/media — رفع صورة داخل مجلد */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['bail', 'required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:max_width=10000,max_height=10000'],
            'folder_id' => ['nullable', 'integer', 'exists:media_folders,id'],
            'alt' => ['nullable', 'string', 'max:160'],
            'copy_of' => ['nullable', 'integer'],   // نسخة معدّلة من صورة: تأخذ مجلدها ونصوصها
        ], [
            'file.required' => 'اختر صورة للرفع.',
            'file.mimes' => 'الصورة يجب أن تكون JPG أو PNG أو WebP.',
            'file.max' => 'حجم الصورة كبير جداً (الحد 10 ميجا).',
            'file.dimensions' => 'أبعاد الصورة كبيرة جداً.',
            'file.uploaded' => 'تعذّر رفع الصورة. قد تكون أكبر من الحجم المسموح في السيرفر.',
            'folder_id.exists' => 'المجلد غير موجود.',
        ]);

        try {
            $info = $this->images->storeMedia($request->file('file'));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $from = ! empty($data['copy_of']) ? DB::table('media')->find($data['copy_of']) : null;

        // اقتراح نص بديل من اسم الملف (يمكن تعديله بعد ذلك)
        $name = pathinfo($request->file('file')->getClientOriginalName(), PATHINFO_FILENAME);
        $alt = $data['alt'] ?? $from?->alt ?? trim(preg_replace('/[-_]+/', ' ', $name));

        $id = DB::table('media')->insertGetId($info + [
            'folder_id' => $data['folder_id'] ?? $from?->folder_id,
            'original_name' => mb_substr($request->file('file')->getClientOriginalName(), 0, 250),
            'alt' => mb_substr($alt, 0, 160) ?: null,
            'title' => $from?->title, 'description' => $from?->description,
            'uploaded_by' => $request->user('admin')->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['file' => $this->present(DB::table('media')->find($id), 0), 'message' => 'تم رفع الصورة.'], 201);
    }

    /** POST /api/admin/media/{id} — تعديل النص البديل والعنوان والوصف، أو نقلها لمجلد */
    public function update(Request $request, int $id): JsonResponse
    {
        $m = DB::table('media')->find($id) ?? abort(404, 'الصورة غير موجودة.');
        $data = $request->validate([
            'alt' => ['nullable', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'folder_id' => ['nullable', 'integer', 'exists:media_folders,id'],
        ], [
            'alt.max' => 'النص البديل طويل جداً (160 حرفاً كحد أقصى).',
            'title.max' => 'العنوان طويل جداً (160 حرفاً كحد أقصى).',
            'description.max' => 'الوصف طويل جداً.',
            'folder_id.exists' => 'المجلد غير موجود.',
        ]);

        $changes = ['updated_at' => now()];
        foreach (['alt', 'title', 'description'] as $k) {
            if ($request->has($k)) {
                $changes[$k] = trim((string) ($data[$k] ?? '')) ?: null;
            }
        }
        if ($request->has('folder_id')) {
            $changes['folder_id'] = $data['folder_id'] ?? null;
        }
        DB::table('media')->where('id', $id)->update($changes);
        Cache::forget(CategoryController::CACHE_KEY);   // النص البديل يظهر في صور الأقسام والعلامات بالمتجر
        Cache::forget(BrandController::CACHE_KEY);

        return response()->json(['file' => $this->present(DB::table('media')->find($id), $this->usage([$id])[$id] ?? 0), 'message' => 'تم حفظ بيانات الصورة.']);
    }

    /** POST /api/admin/media/bulk — نقل أو حذف عدة صور */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:move,delete'],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'folder_id' => ['nullable', 'integer', 'exists:media_folders,id'],
        ]);
        $files = DB::table('media')->whereIn('id', $data['ids'])->get();

        if ($data['action'] === 'move') {
            DB::table('media')->whereIn('id', $files->pluck('id'))->update(['folder_id' => $data['folder_id'] ?? null, 'updated_at' => now()]);

            return response()->json(['message' => 'تم نقل '.CategoryController::count($files->count(), 'صورة واحدة', 'صورتين', 'صور', 'صورة').'.']);
        }

        $this->deleteFiles($files, $request);

        return response()->json(['message' => 'تم حذف '.CategoryController::count($files->count(), 'صورة واحدة', 'صورتين', 'صور', 'صورة').'.']);
    }

    /** DELETE /api/admin/media/{id} */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $m = DB::table('media')->find($id) ?? abort(404, 'الصورة غير موجودة.');
        $this->deleteFiles(collect([$m]), $request);

        return response()->json(['message' => 'تم حذف الصورة.']);
    }

    /** POST /api/admin/media/drop-old { ids } — بعد «تبييض وقص»: يحذف القديمة من الوسائط إذا لا يستخدمها شيء */
    public function dropOld(Request $request, \App\Services\MediaCleaner $cleaner): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']]);
        $gone = $cleaner->drop($data['ids']);
        if ($gone) {
            DB::table('audit_log')->insert([
                'admin_id' => $request->user('admin')->id, 'action' => 'media.delete', 'entity' => 'media', 'entity_id' => count($gone) === 1 ? $gone[0]->id : null,
                'details' => json_encode(['ids' => array_column($gone, 'id'), 'files' => array_column($gone, 'path'), 'replaced' => true], JSON_UNESCAPED_UNICODE),
                'ip' => $request->ip(), 'created_at' => now(),
            ]);
        }

        return response()->json(['deleted' => array_column($gone, 'id')]);
    }

    // ===== المجلدات =====

    /** POST /api/admin/media/folders */
    public function storeFolder(Request $request): JsonResponse
    {
        $data = $this->validFolder($request);
        $this->checkFolderName($data['name'], $data['parent_id'] ?? null);
        $id = DB::table('media_folders')->insertGetId([
            'name' => $data['name'], 'parent_id' => $data['parent_id'] ?? null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['folder' => $this->presentFolder(DB::table('media_folders')->find($id)), 'message' => 'تم إنشاء المجلد.'], 201);
    }

    /** POST /api/admin/media/folders/{id} — إعادة تسمية أو نقل */
    public function updateFolder(Request $request, int $id): JsonResponse
    {
        $f = DB::table('media_folders')->find($id) ?? abort(404, 'المجلد غير موجود.');
        $data = $this->validFolder($request);
        $parent = $request->has('parent_id') ? ($data['parent_id'] ?? null) : $f->parent_id;
        // لا يمكن نقل المجلد داخل نفسه أو داخل مجلد فرعي منه
        for ($p = $parent; $p; $p = DB::table('media_folders')->where('id', $p)->value('parent_id')) {
            if ($p == $id) {
                throw ValidationException::withMessages(['parent_id' => 'لا يمكن نقل المجلد داخل نفسه.']);
            }
        }
        $this->checkFolderName($data['name'], $parent, $id);
        DB::table('media_folders')->where('id', $id)->update(['name' => $data['name'], 'parent_id' => $parent, 'updated_at' => now()]);

        return response()->json(['folder' => $this->presentFolder(DB::table('media_folders')->find($id)), 'message' => 'تم حفظ المجلد.']);
    }

    /** DELETE /api/admin/media/folders/{id} — محتواه ينتقل للمجلد الأعلى ولا يُحذف */
    public function destroyFolder(int $id): JsonResponse
    {
        $f = DB::table('media_folders')->find($id) ?? abort(404, 'المجلد غير موجود.');
        DB::transaction(function () use ($f) {
            DB::table('media')->where('folder_id', $f->id)->update(['folder_id' => $f->parent_id]);
            DB::table('media_folders')->where('parent_id', $f->id)->update(['parent_id' => $f->parent_id]);
            DB::table('media_folders')->where('id', $f->id)->delete();
        });

        return response()->json(['message' => "تم حذف مجلد «{$f->name}» ونقل محتواه للأعلى."]);
    }

    // ===== أدوات داخلية =====

    private function deleteFiles($files, Request $request): void
    {
        $ids = $files->pluck('id')->all();
        DB::transaction(function () use ($ids) {
            // الأقسام التي تستخدم الصورة تبقى بدون صورة
            DB::table('categories')->whereIn('media_id', $ids)->update(['media_id' => null, 'image_url' => null, 'updated_at' => now()]);
            DB::table('brands')->whereIn('media_id', $ids)->update(['media_id' => null, 'logo_url' => null, 'updated_at' => now()]);
            if (\App\Services\FitDevices::enabled()) {
                DB::table('fit_devices')->whereIn('media_id', $ids)->update(['media_id' => null, 'image_url' => null, 'updated_at' => now()]);
            }
            DB::table('media')->whereIn('id', $ids)->delete();
        });
        foreach ($files as $m) {
            $this->images->deleteMedia($m->path, $m->thumb_path);
        }
        Cache::forget(CategoryController::CACHE_KEY);
        Cache::forget(BrandController::CACHE_KEY);
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => 'media.delete', 'entity' => 'media',
            'entity_id' => count($ids) === 1 ? $ids[0] : null,
            'details' => json_encode(['ids' => $ids, 'files' => $files->pluck('path')], JSON_UNESCAPED_UNICODE),
            'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }

    private function validFolder(Request $request): array
    {
        $request->merge(['name' => trim((string) $request->input('name')), 'parent_id' => $request->input('parent_id') ?: null]);

        return $request->validate([
            'name' => ['required', 'string', 'max:80', 'not_regex:/[\/\\\\<>]/'],
            'parent_id' => ['nullable', 'integer', 'exists:media_folders,id'],
        ], [
            'name.required' => 'اكتب اسم المجلد.',
            'name.max' => 'اسم المجلد طويل جداً.',
            'name.not_regex' => 'اسم المجلد فيه رموز غير مسموحة.',
            'parent_id.exists' => 'المجلد الأب غير موجود.',
        ]);
    }

    private function checkFolderName(string $name, ?int $parent, ?int $ignore = null): void
    {
        $exists = DB::table('media_folders')->where('parent_id', $parent)->where('name', $name)
            ->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => 'يوجد مجلد بنفس الاسم هنا.']);
        }
    }

    /** عدد الأماكن التي تستخدم كل صورة (الأقسام حالياً، والمنتجات لاحقاً) */
    private function usage(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        $used = [];
        foreach (['categories', 'brands', 'fit_devices'] as $table) {
            if (! \App\Support\Has::column($table, 'media_id')) {
                continue;
            }
            foreach (DB::table($table)->whereIn('media_id', $ids)->groupBy('media_id')->pluck(DB::raw('COUNT(*)'), 'media_id') as $id => $n) {
                $used[$id] = ($used[$id] ?? 0) + (int) $n;
            }
        }

        return $used;
    }

    private function breadcrumbs(?int $id): array
    {
        $trail = [];
        for ($f = $id ? DB::table('media_folders')->find($id) : null; $f; $f = $f->parent_id ? DB::table('media_folders')->find($f->parent_id) : null) {
            array_unshift($trail, ['id' => $f->id, 'name' => $f->name]);
        }

        return $trail;
    }

    private function presentFolder(object $f): array
    {
        return [
            'id' => $f->id, 'parent_id' => $f->parent_id, 'name' => $f->name,
            'files' => DB::table('media')->where('folder_id', $f->id)->count(),
            'folders' => DB::table('media_folders')->where('parent_id', $f->id)->count(),
        ];
    }

    private function present(object $m, int $used): array
    {
        return [
            'id' => $m->id, 'folder_id' => $m->folder_id,
            'url' => $m->path, 'thumb' => $m->thumb_path ?: $m->path,
            'name' => $m->original_name, 'mime' => $m->mime, 'size' => $m->size,
            'width' => $m->width, 'height' => $m->height,
            'alt' => $m->alt, 'title' => $m->title, 'description' => $m->description,
            'used' => $used, 'created_at' => $m->created_at,
        ];
    }
}
