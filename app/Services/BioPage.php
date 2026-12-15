<?php

namespace App\Services;

/**
 * صفحة Bio (روابط إنستغرام) على /links.
 * الإعدادات محفوظة في Settings «bio» وتُعدّل من لوحة التحكم ← الإعدادات ← صفحة Bio.
 * هنا: أنواع الأزرار، التحقق من قيمة كل زر، وتحويل الإعدادات لبيانات الصفحة (js/links.js).
 */
class BioPage
{
    /** أنواع أزرار التواصل: [الاسم في اللوحة، نوع القيمة] */
    public const TYPES = [
        'whatsapp' => ['واتساب', 'number'],
        'phone' => ['اتصال', 'number'],
        'location' => ['موقع المحل', 'url'],
        'instagram' => ['إنستغرام', 'social'],
        'snapchat' => ['سناب شات', 'social'],
        'tiktok' => ['تيك توك', 'social'],
        'x' => ['إكس (تويتر)', 'social'],
        'youtube' => ['يوتيوب', 'social'],
        'facebook' => ['فيسبوك', 'social'],
        'email' => ['البريد الإلكتروني', 'email'],
        'link' => ['رابط آخر', 'url'],
    ];

    /** أيقونات المزايا تحت الوصف */
    public const PERK_ICONS = ['truck', 'cash', 'shield', 'star', 'gift', 'clock', 'headset', 'tag'];

    public const MAX_LINKS = 12;

    public const MAX_PERKS = 4;

    public const MAX_SHOWCASE = 4;

    /** أشكال الصفحة (classic = التصميم الأصلي) — كلاس bs-<style> على body من الخادم + CSS في links.css */
    public const STYLES = ['classic', 'light', 'gradient', 'dark', 'minimal', 'glass', 'colors', 'wave', 'tiles', 'neon', 'retro'];

    public static function style(?array $bio): string
    {
        $s = (string) ($bio['style'] ?? 'classic');

        return in_array($s, self::STYLES, true) ? $s : 'classic';
    }

    public function __construct(private Settings $settings) {}

    /** القيمة الافتراضية للزر إن تُركت فارغة (رقم المتجر / حسابات الفوتر) */
    public function fallback(string $type): string
    {
        $store = $this->settings->get('store');
        $footer = $this->settings->get('footer');

        return match ($type) {
            'whatsapp' => (string) (($footer['whatsapp'] ?? '') ?: ($store['phone'] ?? '')),
            'phone' => (string) ($store['phone'] ?? ''),
            'email' => (string) ($store['email'] ?? ''),
            'instagram', 'snapchat', 'tiktok', 'x', 'youtube', 'facebook' => (string) ($footer[$type] ?? ''),
            default => '',
        };
    }

    /** رابط الزر من قيمته، أو null إن كانت القيمة غير صالحة */
    public static function url(string $type, string $value): ?string
    {
        $v = trim($value);
        if ($v === '') {
            return null;
        }

        return match (self::TYPES[$type][1] ?? null) {
            'number' => $type === 'whatsapp'
                ? Site::socialUrl('whatsapp', $v)
                : (strlen(preg_replace('/\D/', '', $v)) >= 6 ? 'tel:'.(str_starts_with($v, '+') ? '+' : '').preg_replace('/\D/', '', $v) : null),
            'social' => Site::socialUrl($type, $v),
            'email' => filter_var($v, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$v : null,
            'url' => preg_match('#^https?://[^\s<>"]+$#i', $v) || ($type === 'link' && preg_match('#^/[^\s<>"]*$#', $v)) ? $v : null,
            default => null,
        };
    }

    /** النص الصغير تحت الزر إن تُرك فارغاً: الرقم، @الحساب، البريد */
    private static function autoSub(string $type, string $value): string
    {
        $v = trim($value);

        return match (self::TYPES[$type][1] ?? null) {
            'number' => $v,
            'email' => $v,
            'social' => '@'.ltrim((string) preg_replace('#^https?://[^/]+/(add/)?#i', '', rtrim($v, '/')), '@'),
            default => '',
        };
    }

    /** رابط صورة من الوسائط (uploads/... أو images/...) */
    private static function img(?string $path): ?string
    {
        $p = ltrim(trim((string) $path), '/');

        return preg_match('#^(uploads|images)/[\w./-]+$#', $p) && ! str_contains($p, '..') ? '/'.$p : null;
    }

    /** بيانات الصفحة كما يقرؤها js/links.js (كل نص بالعربي والإنجليزي) */
    public function config(?array $bio = null): array
    {
        $b = $bio ?? $this->settings->get('bio');
        $store = $this->settings->get('store');
        // نص بالعربي والإنجليزي: الإنجليزي الفارغ يأخذ العربي، وكلاهما فارغ = القيمة الافتراضية
        $pair = fn (array $src, string $k, string $fallback = '', ?string $fallbackEn = null) => [
            'ar' => trim((string) ($src[$k] ?? '')) ?: $fallback,
            'en' => trim((string) ($src[$k.'_en'] ?? '')) ?: (trim((string) ($src[$k] ?? '')) ?: ($fallbackEn ?? $fallback)),
        ];
        $tr = fn (string $k, string $fallback = '', ?string $fallbackEn = null) => $pair($b, $k, $fallback, $fallbackEn);
        $name = [
            'ar' => trim((string) $b['name']) ?: ($store['name_ar'] ?: 'متجري'),
            'en' => trim((string) $b['name_en']) ?: (trim((string) ($store['name_en'] ?? '')) ?: (trim((string) $b['name']) ?: ($store['name_ar'] ?: 'Store'))),
        ];
        $logo = self::img($b['logo'] ?? '') ?: self::img($store['logo'] ?? '') ?: '/images/store-logo.png';

        $items = [];
        foreach ($b['links'] ?? [] as $l) {
            $type = (string) ($l['type'] ?? '');
            if (empty($l['enabled']) || ! isset(self::TYPES[$type])) {
                continue;
            }
            $value = trim((string) ($l['value'] ?? '')) ?: $this->fallback($type);
            $url = self::url($type, $value);
            if (! $url) {
                continue;  // بدون قيمة صالحة لا يظهر الزر
            }
            $auto = self::autoSub($type, $value);
            $sub = $pair($l, 'sub', $auto);
            $items[] = [
                'type' => $type, 'url' => $url,
                'label' => $pair($l, 'label', self::TYPES[$type][0]),
                'sub' => $sub,
                // الأرقام والحسابات تُكتب دائماً من اليسار لليمين
                'ltrSub' => $sub['ar'] === $auto && $auto !== '' && in_array(self::TYPES[$type][1], ['number', 'social', 'email'], true),
            ];
        }

        $https = fn ($v) => preg_match('#^https://[^\s<>"]+$#i', $v = trim((string) $v)) ? $v : '';
        $ios = $https($b['ios_url'] ?? '');
        $android = $https($b['android_url'] ?? '');
        $shopUrl = trim((string) ($b['shop_url'] ?? ''));
        $shopUrl = preg_match('#^(/(?!/)|https?://)[^\s<>"]*$#i', $shopUrl) ? $shopUrl : '/';
        $apps = ! empty($b['apps_enabled']) && ($ios !== '' || $android !== '');

        return [
            'defaultLang' => 'ar',
            'style' => self::style($b),
            'showLangSwitch' => (bool) ($b['lang_switch'] ?? true),
            'store' => [
                'name' => $name,
                'tagline' => $tr('tagline'),
                'logo' => $logo,
                'verified' => (bool) ($b['verified'] ?? false),
                'perks' => array_values(array_map(fn ($p) => [
                    'icon' => in_array($p['icon'] ?? '', self::PERK_ICONS, true) ? $p['icon'] : 'star',
                    'ar' => trim((string) ($p['text'] ?? '')),
                    'en' => trim((string) ($p['text_en'] ?? '')) ?: trim((string) ($p['text'] ?? '')),
                ], array_filter($b['perks'] ?? [], fn ($p) => trim((string) ($p['text'] ?? '')) !== ''))),
                'showcase' => array_values(array_filter(array_map(fn ($p) => self::img($p), $b['showcase'] ?? []))),
            ],
            'shop' => empty($b['shop_enabled']) ? null : [
                'url' => $shopUrl,
                'label' => $tr('shop_label', 'تسوّق الآن', 'Shop now'),
                'hint' => $tr('shop_hint'),
            ],
            'contact' => empty($b['contact_enabled']) || ! $items ? null : [
                'title' => $tr('contact_title'),
                'items' => $items,
            ],
            'apps' => ! $apps ? null : [
                'title' => $tr('apps_title'),
                'text' => $tr('apps_text'),
                'icon' => self::img($b['apps_icon'] ?? '') ?: $logo,
                'ios' => $ios === '' ? null : ['url' => $ios, 'small' => ['ar' => 'حمّله من', 'en' => 'Download on the'], 'label' => 'App Store'],
                'android' => $android === '' ? null : ['url' => $android, 'small' => ['ar' => 'متوفر على', 'en' => 'GET IT ON'], 'label' => 'Google Play'],
            ],
            'ui' => [
                'visitStore' => ['ar' => 'زيارة المتجر', 'en' => 'Visit store'],
                'rights' => $tr('footer_text', 'جميع الحقوق محفوظة', 'All rights reserved'),
                'verified' => ['ar' => 'متجر موثّق', 'en' => 'Verified store'],
                'switchTo' => ['ar' => 'EN', 'en' => 'ع'],
            ],
        ];
    }
}
