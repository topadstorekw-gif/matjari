<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Settings;
use App\Services\Site;
use App\Services\StorePopup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** لوحة التحكم ← إعلانات popup (نافذة أول زيارة في المتجر) */
class PopupController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** GET /api/admin/popup */
    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    private function payload(): array
    {
        $has = StorePopup::accounts();
        $store = $this->settings->get('store');

        return [
            'popup' => $this->settings->get('popup'),
            'defaults' => StorePopup::TEXTS,
            'store' => trim((string) $store['name_ar']) ?: 'متجري',
            'apps' => StorePopup::apps(),
            'accounts' => array_map(fn ($k) => ['key' => $k, 'label' => Site::SOCIAL[$k][0], 'url' => $has[$k] ?? null], array_keys(Site::SOCIAL)),
            'shot' => 'images/apd/'.$this->settings->appControl()['product_style'].'.webp',
        ];
    }

    /** PUT /api/admin/popup */
    public function update(Request $request): JsonResponse
    {
        $rules = [
            'enabled' => ['required', 'boolean'],
            'style_m' => ['required', Rule::in(StorePopup::STYLES)],
            'style_d' => ['required', Rule::in(StorePopup::STYLES)],
            'apps' => ['required', 'boolean'],
            'shot' => ['nullable', 'string', 'max:300', 'regex:#^(uploads|images)/[\w./-]+$#'],
            'nets' => ['present', 'array'],
            'nets.*' => [Rule::in(array_keys(Site::SOCIAL))],
            'texts' => ['present', 'array'],
        ];
        foreach (StorePopup::TEXTS as $style => $keys) {
            foreach ($keys as $k => $v) {
                $rules["texts.$style.$k"] = ['nullable', 'string', 'max:'.($k === 'text' ? 160 : 60)];
            }
        }
        $d = $request->validate($rules, [
            'texts.*.*.max' => 'النص طويل: الحد :max حرف.', 'style_m.in' => 'شكل الجوال غير معروف.', 'style_d.in' => 'شكل الكمبيوتر غير معروف.',
            'shot.regex' => 'اختر الصورة من مكتبة الوسائط.', '*.boolean' => 'قيمة غير صحيحة.',
        ]);
        $texts = [];
        foreach (StorePopup::TEXTS as $style => $keys) {
            foreach ($keys as $k => $v) {
                $texts[$style][$k] = trim((string) ($d['texts'][$style][$k] ?? ''));
            }
        }
        $this->settings->set('popup', [
            'enabled' => (bool) $d['enabled'], 'style_m' => $d['style_m'], 'style_d' => $d['style_d'], 'apps' => (bool) $d['apps'],
            'shot' => (string) ($d['shot'] ?? ''), 'nets' => array_values(array_unique($d['nets'])), 'texts' => $texts,
        ]);
        $empty = $d['enabled'] && StorePopup::config() === null;

        return response()->json($this->payload() + ['message' => match (true) {
            $empty => 'تم الحفظ، لكن النافذة ما تظهر: أضف رابط التطبيق أو حساباً واحداً على الأقل.',
            (bool) $d['enabled'] => 'تم الحفظ، والنافذة شغالة في المتجر.',
            default => 'تم الحفظ، والنافذة مطفية.',
        }, 'empty' => $empty]);
    }
}
