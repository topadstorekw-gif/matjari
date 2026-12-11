<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\HomeSlider;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** لوحة التحكم ← واجهة المتجر ← سلايدر الصفحة الرئيسية */
class SliderController extends Controller
{
    public function __construct(private Settings $settings, private HomeSlider $slider) {}

    /** GET admin/slider */
    public function show(): JsonResponse
    {
        $c = $this->slider->config();
        $pids = collect($c['slides'] ?? [])->where('link_type', 'product')->pluck('link_id')->filter()->all();

        return response()->json([
            'slider' => $c,
            'sizes' => HomeSlider::SIZES,
            'max' => HomeSlider::MAX,
            'effects' => HomeSlider::EFFECTS,
            'categories' => DB::table('categories')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'parent_id', 'is_active']),
            'brands' => DB::table('brands')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name', 'is_active']),
            'products' => DB::table('products')->whereIn('id', $pids)->get(['id', 'name_ar as name', 'is_visible']),
        ]);
    }

    /** PUT admin/slider */
    public function save(Request $request): JsonResponse
    {
        $img = ['nullable', 'array'];
        $url = ['string', 'max:300', 'regex:#^(uploads|images)/[\w./-]+\.(webp|png|jpe?g)$#i', 'not_regex:#\.\.#'];
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'autoplay' => ['required', 'boolean'],
            'interval' => ['required', 'integer', 'min:3', 'max:15'],
            'effect' => ['sometimes', Rule::in(array_keys(HomeSlider::EFFECTS))],
            'shadow' => ['sometimes', 'array'],
            'shadow.enabled' => ['required_with:shadow', 'boolean'],
            'shadow.strength' => ['required_with:shadow', 'integer', 'min:0', 'max:100'],
            'shadow.color' => ['required_with:shadow', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'slides' => ['present', 'array', 'max:'.HomeSlider::MAX],
            'slides.*.id' => ['nullable', 'string', 'max:20', 'alpha_dash'],
            'slides.*.active' => ['boolean'],
            'slides.*.alt' => ['nullable', 'string', 'max:160'],
            'slides.*.image' => ['required', 'array'],
            'slides.*.image.desktop' => ['required', 'array'],
            'slides.*.image.desktop.url' => ['required', ...$url],
            'slides.*.image.tablet' => $img,
            'slides.*.image.tablet.url' => ['required_with:slides.*.image.tablet', ...$url],
            'slides.*.image.mobile' => $img,
            'slides.*.image.mobile.url' => ['required_with:slides.*.image.mobile', ...$url],
            'slides.*.link_type' => ['required', Rule::in(HomeSlider::LINKS)],
            'slides.*.link_id' => ['nullable', 'integer', 'min:1'],
            'slides.*.link_url' => ['nullable', 'string', 'max:500'],
            'slides.*.new_tab' => ['boolean'],
        ], [
            'slides.max' => 'الحد الأقصى '.HomeSlider::MAX.' شرائح.',
            'slides.*.image.desktop.url.required' => 'اختر صورة الكمبيوتر للشريحة.',
            'slides.*.image.desktop.required' => 'اختر صورة الكمبيوتر للشريحة.',
            'slides.*.*.*.regex' => 'اختر الصورة من مكتبة الوسائط.',
            'slides.*.alt.max' => 'وصف الصورة طويل (160 حرفاً كحد أقصى).',
        ]);

        $slides = [];
        foreach ($d['slides'] as $i => $s) {
            $err = fn (string $f, string $m) => throw ValidationException::withMessages(["slides.$i.$f" => 'الشريحة '.($i + 1).': '.$m]);
            $type = $s['link_type'];
            $id = (int) ($s['link_id'] ?? 0);
            $link = trim((string) ($s['link_url'] ?? ''));
            $table = ['category' => 'categories', 'product' => 'products', 'brand' => 'brands'][$type] ?? null;
            if ($table && ! DB::table($table)->where('id', $id)->exists()) {
                $err('link_id', ['category' => 'اختر القسم.', 'product' => 'اختر المنتج.', 'brand' => 'اختر العلامة التجارية.'][$type]);
            }
            if ($type === 'url' && ! preg_match('#^(/[^/\\\\]|/$|https?://[^\s]+$)#i', $link)) {
                $err('link_url', 'الرابط يبدأ بـ / (مثل /deals) أو https://');
            }
            $image = [];
            foreach (array_keys(HomeSlider::SIZES) as $k) {
                $u = $s['image'][$k]['url'] ?? null;
                if (! $u) {
                    continue;
                }
                if (! is_file(public_path($u))) {
                    $err("image.$k", 'الصورة غير موجودة، اخترها من جديد.');
                }
                // الأبعاد من مكتبة الوسائط (لحجز مكان الصورة قبل تحميلها)
                $m = DB::table('media')->where('path', $u)->first(['width', 'height']);
                [$w, $h] = $m && $m->width ? [$m->width, $m->height] : (@getimagesize(public_path($u)) ?: [0, 0]);
                $image[$k] = ['url' => $u, 'w' => (int) $w, 'h' => (int) $h];
            }
            $slides[] = [
                'id' => ($s['id'] ?? '') ?: Str::lower(Str::random(8)),
                'active' => (bool) ($s['active'] ?? true),
                'alt' => trim((string) ($s['alt'] ?? '')),
                'image' => $image,
                'link_type' => $type,
                'link_id' => $table ? $id : null,
                'link_url' => $type === 'url' ? $link : '',
                'new_tab' => $type === 'url' && ! empty($s['new_tab']),
            ];
        }
        $cur = $this->settings->get('slider');
        $saved = $this->settings->set('slider', [
            'enabled' => (bool) $d['enabled'], 'autoplay' => (bool) $d['autoplay'], 'interval' => (int) $d['interval'],
            'effect' => $d['effect'] ?? HomeSlider::effect($cur['effect'] ?? null),
            'shadow' => isset($d['shadow']) ? ['enabled' => (bool) $d['shadow']['enabled'], 'strength' => (int) $d['shadow']['strength'], 'color' => strtolower($d['shadow']['color'])] : $cur['shadow'],
            'slides' => $slides,
        ]);
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => 'slider.update', 'entity' => 'settings',
            'details' => json_encode(['slides' => count($slides), 'enabled' => $saved['enabled']]), 'ip' => $request->ip(), 'created_at' => now(),
        ]);

        return response()->json(['slider' => $saved, 'message' => 'تم حفظ السلايدر.']);
    }
}
