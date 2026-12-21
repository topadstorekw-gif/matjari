<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\HtmlSanitizer;
use App\Services\Settings;
use App\Services\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** لوحة التحكم ← الصفحات والفوتر: صفحات المتجر، إعدادات الفوتر، والبنر الرئيسي */
class PageController extends Controller
{
    public const COLUMNS = [0 => 'لا تظهر في الفوتر', 1 => 'العمود الأول', 2 => 'العمود الثاني', 3 => 'الشريط السفلي (روابط قانونية)'];

    public function __construct(private Settings $settings, private HtmlSanitizer $html) {}

    private function row(object $p): array
    {
        return ['id' => $p->id, 'system_key' => $p->system_key, 'slug' => $p->slug, 'title' => $p->title, 'content' => $p->content,
            'meta_title' => $p->meta_title, 'meta_description' => $p->meta_description, 'footer_column' => (int) $p->footer_column,
            'sort_order' => (int) $p->sort_order, 'is_active' => (bool) $p->is_active, 'updated_at' => $p->updated_at, 'url' => '/page/'.rawurlencode($p->slug)];
    }

    /** GET /api/admin/pages */
    public function index(): JsonResponse
    {
        return response()->json([
            'pages' => DB::table('pages')->orderBy('footer_column')->orderBy('sort_order')->orderBy('id')->get()->map(fn ($p) => $this->row($p)),
            'columns' => self::COLUMNS,
            'footer' => $this->settings->get('footer'),
            'footer_devices' => Site::deviceStyles(Site::FOOTER_DEVICE_KEY),   // شكل الفوتر لكل جهاز {d, t, m}
            // لأيقونات الفوتر: كل الأيقونات، والأعمدة والروابط الظاهرة الآن بمفاتيحها
            'footer_icons' => collect(Site::FOOTER_ICONS)->map(fn ($v, $k) => ['name' => $k, 'label' => $v[0], 'svg' => $v[1]])->values(),
            'footer_columns' => Site::data()['footer']['columns'],
            'store' => $this->settings->get('store'),
        ]);
    }

    private function slugify(string $s): string
    {
        $s = trim(preg_replace('/[^\p{Arabic}a-z0-9]+/u', '-', mb_strtolower($s)), '-');

        return mb_substr($s, 0, 100) ?: 'page';
    }

    private function validated(Request $request, ?int $id): array
    {
        if ($request->filled('slug')) {
            $request->merge(['slug' => $this->slugify((string) $request->input('slug'))]);
        }
        $d = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:120', Rule::unique('pages', 'slug')->ignore($id)],
            'content' => ['nullable', 'string', 'max:200000'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'footer_column' => ['required', 'integer', Rule::in(array_keys(self::COLUMNS))],
            'is_active' => ['required', 'boolean'],
        ], [
            'title.required' => 'اكتب عنوان الصفحة.',
            'slug.unique' => 'هذا الرابط مستخدم لصفحة أخرى.',
            'meta_title.max' => 'عنوان جوجل طويل (70 حرفاً كحد أقصى).',
            'meta_description.max' => 'وصف جوجل طويل (170 حرفاً كحد أقصى).',
        ]);
        $d['slug'] = $d['slug'] ?? '';
        if ($d['slug'] === '') {
            $base = $this->slugify($d['title']);
            $d['slug'] = $base;
            for ($i = 2; DB::table('pages')->where('slug', $d['slug'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists(); $i++) {
                $d['slug'] = $base.'-'.$i;
            }
        }
        $d['content'] = $this->html->clean($d['content'] ?? '') ?? '';

        return $d;
    }

    private function changed(Request $request, string $action, int $id): void
    {
        Site::flush();
        Cache::forget('sitemap.xml');
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'page', 'entity_id' => $id,
            'details' => null, 'ip' => $request->ip(), 'created_at' => now()]);
    }

    /** POST /api/admin/pages */
    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request, null);
        $id = DB::table('pages')->insertGetId($d + ['sort_order' => (int) DB::table('pages')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->changed($request, 'page.create', $id);

        return response()->json(['page' => $this->row(DB::table('pages')->find($id)), 'message' => 'تم إنشاء الصفحة.'], 201);
    }

    /** POST /api/admin/pages/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        $p = DB::table('pages')->find($id) ?? abort(404, 'الصفحة غير موجودة.');
        $d = $this->validated($request, $id);
        // روابط الصفحات الأساسية ثابتة (مستخدمة داخل صفحات أخرى)
        if ($p->system_key) {
            $d['slug'] = $p->slug;
        }
        DB::table('pages')->where('id', $id)->update($d + ['updated_at' => now()]);
        $this->changed($request, 'page.update', $id);

        return response()->json(['page' => $this->row(DB::table('pages')->find($id)), 'message' => 'تم حفظ الصفحة.']);
    }

    /** PATCH /api/admin/pages/{id}  {is_active?, footer_column?} — تعديل سريع من القائمة */
    public function quick(Request $request, int $id): JsonResponse
    {
        DB::table('pages')->where('id', $id)->exists() || abort(404, 'الصفحة غير موجودة.');
        $d = $request->validate(['is_active' => ['sometimes', 'boolean'], 'footer_column' => ['sometimes', 'integer', Rule::in(array_keys(self::COLUMNS))]]);
        DB::table('pages')->where('id', $id)->update($d + ['updated_at' => now()]);
        $this->changed($request, 'page.quick', $id);

        return response()->json(['page' => $this->row(DB::table('pages')->find($id)), 'message' => 'تم الحفظ.']);
    }

    /** POST /api/admin/pages/reorder {ids: [...]} */
    public function reorder(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'];
        foreach (array_values($ids) as $i => $id) {
            DB::table('pages')->where('id', $id)->update(['sort_order' => $i + 1]);
        }
        Site::flush();

        return $this->index();
    }

    /** DELETE /api/admin/pages/{id} */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $p = DB::table('pages')->find($id) ?? abort(404, 'الصفحة غير موجودة.');
        if ($p->system_key) {
            abort(422, 'هذه صفحة أساسية ولا يمكن حذفها. تستطيع إخفاءها.');
        }
        DB::table('pages')->where('id', $id)->delete();
        $this->changed($request, 'page.delete', $id);

        return response()->json(['message' => 'تم حذف الصفحة.']);
    }

    /** PUT /api/admin/footer */
    public function footer(Request $request): JsonResponse
    {
        $rules = [
            'col1_title' => ['nullable', 'string', 'max:40'], 'col2_title' => ['nullable', 'string', 'max:40'], 'quick_title' => ['nullable', 'string', 'max:40'],
            'show_quick' => ['required', 'boolean'], 'show_track' => ['sometimes', 'boolean'], 'show_payments' => ['required', 'boolean'],
            'show_apps' => ['sometimes', 'boolean'],
            'ios_url' => ['sometimes', 'nullable', 'string', 'max:300', 'regex:#^https://[^\s<>"]+$#i'],
            'android_url' => ['sometimes', 'nullable', 'string', 'max:300', 'regex:#^https://[^\s<>"]+$#i'],
            'about' => ['nullable', 'string', 'max:300'], 'copyright' => ['nullable', 'string', 'max:150'],
            'style' => ['sometimes', Rule::in(Site::FOOTER_STYLES)],
            'color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'icons' => ['sometimes', 'array', 'max:80'],
            'icons.*' => ['nullable', 'string', Rule::in(array_merge([''], array_keys(Site::FOOTER_ICONS)))],
        ];
        foreach (array_keys(Site::SOCIAL) as $k) {
            $rules[$k] = ['nullable', 'string', 'max:200'];
        }
        $d = $request->validate($rules, ['about.max' => 'النبذة طويلة (300 حرف كحد أقصى).', 'style.in' => 'شكل الفوتر غير معروف.', 'color.regex' => 'اللون غير صحيح.', 'icons.*.in' => 'أيقونة غير معروفة.',
            'ios_url.regex' => 'الصق رابط التطبيق من App Store كاملاً (يبدأ بـ https://).', 'android_url.regex' => 'الصق رابط التطبيق من Google Play كاملاً (يبدأ بـ https://).']);
        foreach (['ios_url', 'android_url'] as $k) {   // اختياريان: بدونهما (تطبيق الإدارة) يبقى المحفوظ
            if (array_key_exists($k, $d)) {
                $d[$k] = trim((string) $d[$k]);
            }
        }
        if (isset($d['color'])) {
            $d['color'] = strtolower($d['color']);
        }
        if (array_key_exists('icons', $d)) {   // الأيقونات كاملة كل مرة؛ «بدون أيقونة» لا تُحفظ
            $d['icons'] = array_filter(array_map(fn ($v) => (string) $v, $d['icons']), fn ($v, $k) => $v !== '' && is_string($k) && mb_strlen($k) <= 200, ARRAY_FILTER_USE_BOTH);
        }
        // devices: الأجهزة اللي يظهر عليها الشكل المختار (بدونها = كل الأجهزة)، والأجهزة الأخرى تبقى على شكلها؛ بدون style يبقى الشكل السابق
        $devs = $request->validate(['devices' => ['sometimes', 'array', 'min:1'], 'devices.*' => ['string', Rule::in(Site::DEVICES)]],
            ['devices.min' => 'اختر جهازاً واحداً على الأقل.', 'devices.*.in' => 'جهاز غير معروف.'])['devices'] ?? Site::DEVICES;
        $map = Site::deviceStyles(Site::FOOTER_DEVICE_KEY);
        if (isset($d['style'])) {
            foreach (array_unique($devs) as $dv) {
                $map[$dv] = $d['style'];
            }
        }
        $d['per_device'] = $map;
        $d['style'] = $map['d'];
        foreach (array_keys(Site::SOCIAL) as $k) {
            $v = trim((string) ($d[$k] ?? ''));
            if ($v !== '' && ! Site::socialUrl($k, $v)) {
                throw ValidationException::withMessages([$k => 'رقم واتساب غير صحيح. اكتبه مع رمز الدولة، مثل 96551234567']);
            }
            if ($v !== '' && preg_match('#^https?://#i', $v) && ! filter_var($v, FILTER_VALIDATE_URL)) {
                throw ValidationException::withMessages([$k => 'الرابط غير صحيح.']);
            }
            $d[$k] = $v;
        }
        foreach (['col1_title', 'col2_title', 'quick_title', 'about', 'copyright'] as $k) {
            $d[$k] = trim((string) ($d[$k] ?? ''));
        }
        $footer = $this->settings->set('footer', $d);
        Site::flush();

        return response()->json(['footer' => $footer, 'footer_devices' => $map, 'footer_columns' => Site::data()['footer']['columns'], 'message' => 'تم حفظ إعدادات الفوتر.']);
    }

    /** GET /api/admin/hero */
    public function hero(): JsonResponse
    {
        return response()->json(['hero' => $this->settings->get('hero')]);
    }

    /** PUT /api/admin/hero */
    public function saveHero(Request $request): JsonResponse
    {
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'title' => ['nullable', 'string', 'max:120'],
            'text' => ['nullable', 'string', 'max:300'],
            'button_text' => ['nullable', 'string', 'max:40'],
            'button_link' => ['nullable', 'string', 'max:300', 'regex:#^(/|https?://|[a-z0-9-]+\.html)#i'],
            'image' => ['nullable', 'string', 'max:300', 'regex:#^(uploads|images)/[\w./-]+$#'],
        ], [
            'title.max' => 'العنوان طويل (120 حرفاً كحد أقصى).',
            'text.max' => 'النص طويل (300 حرف كحد أقصى).',
            'button_link.regex' => 'الرابط يبدأ بـ / (مثل /deals) أو https://',
        ]);
        if ($d['enabled'] && trim((string) ($d['title'] ?? '')) === '') {
            throw ValidationException::withMessages(['title' => 'اكتب عنوان البنر أو أوقفه.']);
        }
        $hero = $this->settings->set('hero', array_map(fn ($v) => is_string($v) ? trim($v) : $v, $d + ['image' => '', 'button_link' => '']));

        return response()->json(['hero' => $hero, 'message' => 'تم حفظ البنر الرئيسي.']);
    }
}
