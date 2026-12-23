<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Catalog;
use App\Services\FitDevices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** أنواع الأجهزة لاختيار «شنو جهازك؟» في صفحة القسم (App\Services\FitDevices) */
class FitDeviceController extends Controller
{
    /** GET /api/admin/fit-devices */
    public function index(): JsonResponse
    {
        $this->ready();
        $counts = DB::table('fit_device_product')->groupBy('fit_device_id')->pluck(DB::raw('COUNT(*)'), 'fit_device_id');

        return response()->json(['devices' => $this->query()->orderBy('d.sort_order')->orderBy('d.id')->get()
            ->map(fn ($d) => $this->present($d, (int) ($counts[$d->id] ?? 0)))]);
    }

    /** POST /api/admin/fit-devices */
    public function store(Request $request): JsonResponse
    {
        $this->ready();
        $d = $this->validated($request);
        $id = DB::table('fit_devices')->insertGetId([
            'name' => $d['name'], 'name_en' => $d['name_en'] ?? null,
            'media_id' => $d['media_id'] ?? null, 'image_url' => $this->path($d['media_id'] ?? null),
            'is_active' => $d['is_active'] ?? true,
            'sort_order' => (int) DB::table('fit_devices')->max('sort_order') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->log($request, 'fit_device.create', $id, ['name' => $d['name']]);

        return response()->json(['device' => $this->find($id), 'message' => 'تمت إضافة الجهاز. حدد منتجاته من صفحة كل منتج.'], 201);
    }

    /** POST /api/admin/fit-devices/{id} — بدون media_id تبقى الصورة، و remove_image يحذفها */
    public function update(Request $request, int $id): JsonResponse
    {
        $before = $this->row($id);
        $d = $this->validated($request, $id);
        $changes = ['name' => $d['name'], 'updated_at' => now()]
            + ($request->has('name_en') ? ['name_en' => $d['name_en'] ?? null] : [])
            + (isset($d['is_active']) ? ['is_active' => $d['is_active']] : []);
        if (! empty($d['media_id'])) {
            $changes += ['media_id' => $d['media_id'], 'image_url' => $this->path($d['media_id'])];
        } elseif ($request->boolean('remove_image')) {
            $changes += ['media_id' => null, 'image_url' => null];
        }
        DB::table('fit_devices')->where('id', $id)->update($changes);
        $this->log($request, 'fit_device.update', $id, ['before' => (array) $before, 'after' => $changes]);

        return response()->json(['device' => $this->find($id), 'message' => 'تم حفظ الجهاز.']);
    }

    /** PATCH /api/admin/fit-devices/{id}/active */
    public function toggle(Request $request, int $id): JsonResponse
    {
        $this->row($id);
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        DB::table('fit_devices')->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
        $this->log($request, 'fit_device.toggle', $id, ['is_active' => (bool) $active]);

        return response()->json(['device' => $this->find($id), 'message' => $active ? 'الجهاز ظاهر للعملاء.' : 'تم إخفاء الجهاز، ومنتجاته باقية في المتجر.']);
    }

    /** POST /api/admin/fit-devices/{id}/move {dir: up|down} */
    public function move(Request $request, int $id): JsonResponse
    {
        $this->row($id);
        $dir = $request->validate(['dir' => ['required', 'in:up,down']])['dir'];
        DB::transaction(function () use ($id, $dir) {
            $ids = DB::table('fit_devices')->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $i = array_search($id, $ids);
            $j = $dir === 'up' ? $i - 1 : $i + 1;
            if ($i === false || $j < 0 || $j >= count($ids)) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $order => $did) {
                DB::table('fit_devices')->where('id', $did)->update(['sort_order' => $order]);
            }
        });

        return $this->index();
    }

    /** DELETE /api/admin/fit-devices/{id} — المنتجات تبقى كما هي */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $d = $this->row($id);
        $this->log($request, 'fit_device.delete', $id, (array) $d + ['product_ids' => DB::table('fit_device_product')->where('fit_device_id', $id)->pluck('product_id')]);
        DB::table('fit_devices')->where('id', $id)->delete();

        return response()->json(['message' => "تم حذف «{$d->name}»."]);
    }

    // ===== أدوات داخلية =====

    private function ready(): void
    {
        abort_unless(FitDevices::enabled(), 404, 'حدّث قاعدة البيانات أولاً: سجل التحديثات ← «تحديث الآن».');
    }

    private function row(int $id): object
    {
        $this->ready();

        return DB::table('fit_devices')->find($id) ?? abort(404, 'الجهاز غير موجود.');
    }

    private function validated(Request $request, ?int $id = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name')), 'media_id' => $request->input('media_id') ?: null]
            + ($request->has('name_en') ? ['name_en' => trim((string) $request->input('name_en')) ?: null] : []));

        return $request->validate([
            'name' => ['required', 'string', 'max:80', \Illuminate\Validation\Rule::unique('fit_devices', 'name')->ignore($id)],
            'name_en' => ['nullable', 'string', 'max:80'],
            'media_id' => ['nullable', 'integer', 'exists:media,id'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'اكتب اسم الجهاز.', 'name.max' => 'الاسم طويل جداً.', 'name.unique' => 'هذا الجهاز مضاف من قبل.',
            'name_en.max' => 'الاسم طويل جداً.', 'media_id.exists' => 'الصورة المختارة غير موجودة في مكتبة الوسائط.',
        ]);
    }

    private function path(?int $mediaId): ?string
    {
        return $mediaId ? DB::table('media')->where('id', $mediaId)->value('path') : null;
    }

    private function query()
    {
        return DB::table('fit_devices as d')->leftJoin('media as m', 'm.id', '=', 'd.media_id')->select('d.*', 'm.alt as image_alt');
    }

    private function find(int $id): array
    {
        return $this->present($this->query()->where('d.id', $id)->first(), DB::table('fit_device_product')->where('fit_device_id', $id)->count());
    }

    private function present(object $d, int $products): array
    {
        return [
            'id' => (int) $d->id, 'name' => $d->name, 'name_en' => $d->name_en,
            'image' => $d->image_url, 'image_thumb' => Catalog::thumb($d->image_url) ?? $d->image_url,
            'media_id' => $d->media_id, 'image_alt' => $d->image_alt,
            'is_active' => (bool) $d->is_active, 'sort_order' => (int) $d->sort_order, 'products' => $products,
        ];
    }

    private function log(Request $request, string $action, int $id, array $details): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'fit_device', 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
