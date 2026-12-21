<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BioPage;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** لوحة التحكم ← الإعدادات ← صفحة Bio (/links) */
class BioController extends Controller
{
    private const IMG = 'regex:#^(uploads|images)/[\w./-]+$#';

    public function __construct(private Settings $settings, private BioPage $bio) {}

    /** GET /api/admin/bio */
    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    private function payload(): array
    {
        $store = $this->settings->get('store');

        return [
            'bio' => $this->settings->get('bio'),
            'url' => url('/links'),
            'styles' => BioPage::STYLES,
            'types' => array_map(fn ($t) => ['label' => $t[0], 'kind' => $t[1]], BioPage::TYPES),
            'perk_icons' => BioPage::PERK_ICONS,
            'limits' => ['links' => BioPage::MAX_LINKS, 'perks' => BioPage::MAX_PERKS, 'showcase' => BioPage::MAX_SHOWCASE],
            // القيم الافتراضية للحقول الفارغة (تظهر كتلميح في اللوحة)
            'store' => ['name' => $store['name_ar'], 'name_en' => $store['name_en'] ?? '', 'logo' => $store['logo'] ?: null],
            'fallbacks' => array_filter(array_map(fn ($t) => $this->bio->fallback($t), array_combine(array_keys(BioPage::TYPES), array_keys(BioPage::TYPES)))),
        ];
    }

    /** POST /api/admin/bio/preview — بيانات الصفحة من الحقول قبل الحفظ (للمعاينة المباشرة في اللوحة، بدون حفظ) */
    public function preview(Request $request): JsonResponse
    {
        $in = $request->json()->all();
        $b = $this->settings->get('bio');
        foreach ($b as $k => $def) {
            if (! array_key_exists($k, $in)) {
                continue;
            }
            $v = $in[$k];
            if (is_array($def)) {
                // قوائم: عناصر مصفوفات (المزايا والأزرار) أو نصوص (الصور)
                $b[$k] = is_array($v) ? array_values(array_filter(array_slice($v, 0, 20), fn ($x) => $k === 'showcase' ? is_string($x) : is_array($x))) : [];
            } elseif (is_bool($def)) {
                $b[$k] = (bool) $v;
            } else {
                $b[$k] = is_scalar($v) ? mb_substr((string) $v, 0, 300) : '';
            }
        }
        $b['links'] = array_map(fn ($l) => array_map(fn ($x) => is_scalar($x) ? (string) $x : '', $l) + ['enabled' => false], $b['links']);
        $b['perks'] = array_map(fn ($p) => array_map(fn ($x) => is_scalar($x) ? (string) $x : '', $p), $b['perks']);

        return response()->json(['config' => $this->bio->config($b)]);
    }

    /** PUT /api/admin/bio */
    public function update(Request $request): JsonResponse
    {
        $s = fn (int $max) => ['nullable', 'string', 'max:'.$max];
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'style' => ['sometimes', Rule::in(BioPage::STYLES)],
            'lang_switch' => ['required', 'boolean'],
            'name' => $s(80), 'name_en' => $s(80),
            'tagline' => $s(200), 'tagline_en' => $s(200),
            'logo' => ['nullable', 'string', 'max:300', self::IMG],
            'verified' => ['required', 'boolean'],
            'perks' => ['present', 'array', 'max:'.BioPage::MAX_PERKS],
            'perks.*.icon' => ['required', Rule::in(BioPage::PERK_ICONS)],
            'perks.*.text' => ['required', 'string', 'max:30'],
            'perks.*.text_en' => $s(30),
            'shop_enabled' => ['required', 'boolean'],
            'shop_label' => $s(40), 'shop_label_en' => $s(40),
            'shop_hint' => $s(80), 'shop_hint_en' => $s(80),
            'shop_url' => ['nullable', 'string', 'max:300', 'regex:#^(/|https?://)[^\s<>"]*$#i'],
            'showcase' => ['present', 'array', 'max:'.BioPage::MAX_SHOWCASE],
            'showcase.*' => ['required', 'string', 'max:300', self::IMG],
            'contact_enabled' => ['required', 'boolean'],
            'contact_title' => $s(40), 'contact_title_en' => $s(40),
            'links' => ['present', 'array', 'max:'.BioPage::MAX_LINKS],
            'links.*.type' => ['required', Rule::in(array_keys(BioPage::TYPES))],
            'links.*.enabled' => ['required', 'boolean'],
            'links.*.value' => $s(300),
            'links.*.label' => ['required', 'string', 'max:50'],
            'links.*.label_en' => $s(50),
            'links.*.sub' => $s(60), 'links.*.sub_en' => $s(60),
            'apps_enabled' => ['required', 'boolean'],
            'apps_title' => $s(50), 'apps_title_en' => $s(50),
            'apps_text' => $s(150), 'apps_text_en' => $s(150),
            'apps_icon' => ['nullable', 'string', 'max:300', self::IMG],
            'ios_url' => ['nullable', 'string', 'max:300', 'regex:#^https://[^\s<>"]+$#i'],
            'android_url' => ['nullable', 'string', 'max:300', 'regex:#^https://[^\s<>"]+$#i'],
            'footer_text' => $s(100), 'footer_text_en' => $s(100),
        ], [
            '*.max' => 'النص طويل جداً.',
            '*.*.max' => 'النص طويل جداً.',
            'perks.max' => 'الحد الأقصى '.BioPage::MAX_PERKS.' مزايا.',
            'perks.*.text.required' => 'اكتب نص الميزة أو احذفها.',
            'showcase.max' => 'الحد الأقصى '.BioPage::MAX_SHOWCASE.' صور.',
            'links.max' => 'الحد الأقصى '.BioPage::MAX_LINKS.' زراً.',
            'links.*.label.required' => 'اكتب عنوان الزر.',
            'shop_url.regex' => 'الرابط يبدأ بـ / (مثل /deals) أو https://',
            'ios_url.regex' => 'الصق رابط التطبيق من App Store كاملاً (يبدأ بـ https://).',
            'android_url.regex' => 'الصق رابط التطبيق من Google Play كاملاً (يبدأ بـ https://).',
            'style.in' => 'شكل الصفحة غير معروف.',
            '*.regex' => 'قيمة غير صحيحة.',
            '*.boolean' => 'قيمة غير صحيحة.',
        ]);

        // قيمة كل زر حسب نوعه (الفارغة تأخذ رقم المتجر أو حساب الفوتر، وإن لم يوجد لا يظهر الزر في الصفحة)
        $errors = [];
        foreach ($d['links'] as $i => $l) {
            $v = trim((string) ($l['value'] ?? ''));
            if ($v !== '' && ! BioPage::url($l['type'], $v)) {
                $errors["links.{$i}.value"] = match (BioPage::TYPES[$l['type']][1]) {
                    'number' => 'اكتب الرقم مع رمز الدولة، مثل +96551234567',
                    'email' => 'البريد الإلكتروني غير صحيح.',
                    'social' => 'اكتب اسم الحساب (مثل topadstore) أو الرابط كاملاً.',
                    default => $l['type'] === 'link' ? 'الرابط يبدأ بـ https:// أو /' : 'الصق الرابط كاملاً (يبدأ بـ https://).',
                };
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $t = fn ($v) => trim((string) ($v ?? ''));
        $before = $this->settings->get('bio');
        $bio = $this->settings->set('bio', [
            'enabled' => (bool) $d['enabled'],
            'style' => $d['style'] ?? BioPage::style($before),
            'lang_switch' => (bool) $d['lang_switch'],
            'name' => $t($d['name'] ?? ''), 'name_en' => $t($d['name_en'] ?? ''),
            'tagline' => $t($d['tagline'] ?? ''), 'tagline_en' => $t($d['tagline_en'] ?? ''),
            'logo' => $t($d['logo'] ?? ''),
            'verified' => (bool) $d['verified'],
            'perks' => array_values(array_map(fn ($p) => ['icon' => $p['icon'], 'text' => $t($p['text']), 'text_en' => $t($p['text_en'] ?? '')], $d['perks'])),
            'shop_enabled' => (bool) $d['shop_enabled'],
            'shop_label' => $t($d['shop_label'] ?? ''), 'shop_label_en' => $t($d['shop_label_en'] ?? ''),
            'shop_hint' => $t($d['shop_hint'] ?? ''), 'shop_hint_en' => $t($d['shop_hint_en'] ?? ''),
            'shop_url' => $t($d['shop_url'] ?? '') ?: '/',
            'showcase' => array_values(array_map($t, $d['showcase'])),
            'contact_enabled' => (bool) $d['contact_enabled'],
            'contact_title' => $t($d['contact_title'] ?? ''), 'contact_title_en' => $t($d['contact_title_en'] ?? ''),
            'links' => array_values(array_map(fn ($l) => [
                'type' => $l['type'], 'enabled' => (bool) $l['enabled'], 'value' => $t($l['value'] ?? ''),
                'label' => $t($l['label']), 'label_en' => $t($l['label_en'] ?? ''),
                'sub' => $t($l['sub'] ?? ''), 'sub_en' => $t($l['sub_en'] ?? ''),
            ], $d['links'])),
            'apps_enabled' => (bool) $d['apps_enabled'],
            'apps_title' => $t($d['apps_title'] ?? ''), 'apps_title_en' => $t($d['apps_title_en'] ?? ''),
            'apps_text' => $t($d['apps_text'] ?? ''), 'apps_text_en' => $t($d['apps_text_en'] ?? ''),
            'apps_icon' => $t($d['apps_icon'] ?? ''),
            'ios_url' => $t($d['ios_url'] ?? ''), 'android_url' => $t($d['android_url'] ?? ''),
            'footer_text' => $t($d['footer_text'] ?? ''), 'footer_text_en' => $t($d['footer_text_en'] ?? ''),
        ]);
        \App\Services\Site::flush();   // روابط التطبيق في الفوتر تأخذ روابط Bio إذا روابط الفوتر فارغة

        // سجل العمليات
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id,
            'action' => 'settings.bio',
            'entity' => 'settings',
            'details' => json_encode(['before' => $before, 'after' => $bio], JSON_UNESCAPED_UNICODE),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->json($this->payload() + ['message' => 'تم حفظ صفحة Bio.']);
    }
}
