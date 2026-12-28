<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ProductBlocks;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** صفوف المنتجات أسفل صفحة المنتج: إضافة، ترتيب، إخفاء، حذف */
class ProductPageController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** GET /api/admin/product-page */
    public function show(): JsonResponse
    {
        $blocks = ProductBlocks::config();
        $ids = collect($blocks)->pluck('product_ids')->flatten()->filter()->unique()->all();

        return response()->json([
            'blocks' => $blocks,
            'types' => ProductBlocks::TYPES,
            // أسماء وصور المنتجات المختارة يدوياً
            'products' => collect(ProductBlocks::cards($ids))->keyBy('id'),
        ]);
    }

    /** PUT /api/admin/product-page  {blocks: [...]} */
    public function update(Request $request): JsonResponse
    {
        $d = $request->validate([
            'blocks' => ['present', 'array', 'max:12'],
            'blocks.*.id' => ['nullable', 'string', 'max:20'],
            'blocks.*.type' => ['required', Rule::in(array_keys(ProductBlocks::TYPES))],
            'blocks.*.title' => ['nullable', 'string', 'max:60'],
            'blocks.*.layout' => ['required', 'in:scroll,grid'],
            'blocks.*.limit' => ['required', 'integer', 'min:2', 'max:24'],
            'blocks.*.enabled' => ['required', 'boolean'],
            'blocks.*.product_ids' => ['nullable', 'array', 'max:24'],
            'blocks.*.product_ids.*' => ['integer'],
            'blocks.*.style' => ['nullable', Rule::in(HomeSectionController::PRODUCT_STYLES)],
            'blocks.*.width' => ['nullable', Rule::in(HomeSectionController::WIDTHS)],
        ], [
            'blocks.*.style.in' => 'شكل بطاقات المنتجات غير معروف.',
            'blocks.*.width.in' => 'عرض الصف غير معروف.',
            'blocks.max' => 'الحد الأقصى 12 صفاً.',
            'blocks.*.title.max' => 'العنوان طويل جداً (60 حرفاً كحد أقصى).',
            'blocks.*.limit.*' => 'عدد المنتجات بين 2 و 24.',
            'blocks.*.product_ids.max' => 'الحد الأقصى 24 منتجاً في الصف.',
        ]);
        $existing = DB::table('products')->whereIn('id', collect($d['blocks'])->pluck('product_ids')->flatten()->filter()->all() ?: [0])->pluck('id')->all();
        // شكل البطاقات وعرض الصف: بدون style أو width يبقى السابق (نفس id)
        $prev = collect(ProductBlocks::config())->keyBy('id')->all();
        $blocks = array_map(fn ($b) => [
            'id' => preg_match('/^[a-z0-9]{2,20}$/', (string) ($b['id'] ?? '')) ? $b['id'] : Str::lower(Str::random(8)),
            'type' => $b['type'],
            'title' => trim((string) ($b['title'] ?? '')) ?: ProductBlocks::TYPES[$b['type']],
            'layout' => $b['layout'],
            'limit' => (int) $b['limit'],
            'enabled' => (bool) $b['enabled'],
            'style' => $b['style'] ?? ($prev[$b['id'] ?? '']['style'] ?? 'classic'),
            'width' => $b['width'] ?? ($prev[$b['id'] ?? '']['width'] ?? 'box'),
            'product_ids' => $b['type'] === 'manual' ? array_values(array_intersect(array_map('intval', $b['product_ids'] ?? []), $existing)) : [],
        ], $d['blocks']);
        $this->settings->set('product_page', ['blocks' => $blocks]);
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => 'product_page.update', 'entity' => 'settings', 'entity_id' => null,
            'details' => json_encode(['blocks' => count($blocks)]), 'ip' => $request->ip(), 'created_at' => now()]);

        return response()->json($this->show()->getData(true) + ['message' => 'تم حفظ صفوف صفحة المنتج.']);
    }
}
