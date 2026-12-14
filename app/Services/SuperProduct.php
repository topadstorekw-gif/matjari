<?php

namespace App\Services;

use App\Support\Has;

/**
 * «المنتج الخارق»: بلوكات عرض فخمة تحت معلومات المنتج (مثل محتوى A+ في أمازون وصفحات ريد ماجيك).
 * تُحفظ في products.super_content كـ JSON:
 *   {enabled, animate, sticky, blocks: [{id, type, hidden, theme, color, title, text, title_en, text_en, note, ...}]}
 * العرض في المتجر: public/js/super-product.js + public/css/super-product.css، والمحرر: public/js/dashboard-super.js
 */
class SuperProduct
{
    /** أنواع البلوكات (نفس الأسماء في المحرر والمتجر) */
    public const TYPES = ['hero', 'duo', 'grid', 'split', 'icons', 'specs', 'video', 'stats', 'compare', 'slider', 'hotspots', 'faq', 'box'];

    public const THEMES = ['light', 'soft', 'dark', 'brand'];

    /** أيقونات بلوك «المميزات السريعة» (الرسم في super-product.js) */
    public const ICONS = ['shield', 'truck', 'check', 'battery', 'bolt', 'star', 'gift', 'clock', 'refresh', 'headset', 'cpu', 'screen',
        'fan', 'wifi', 'bluetooth', 'camera', 'speaker', 'game', 'drop', 'lock', 'medal', 'leaf', 'heart', 'box'];

    public const MAX_BLOCKS = 40;

    public static function enabled(): bool
    {
        return Has::column('products', 'super_content');
    }

    /** يقرأ المحفوظ كما هو (للوحة التحكم) */
    public static function decode(?string $json): ?array
    {
        $d = json_decode((string) $json, true);

        return is_array($d) && isset($d['blocks']) && is_array($d['blocks']) ? $d : null;
    }

    /** للمتجر: null إذا متوقف أو بدون بلوكات ظاهرة فيها محتوى */
    public static function forStore(?string $json): ?array
    {
        $d = self::decode($json);
        if (! $d || empty($d['enabled'])) {
            return null;
        }
        $blocks = array_values(array_filter($d['blocks'], fn ($b) => empty($b['hidden']) && self::hasContent($b)));
        foreach ($blocks as &$b) {
            unset($b['hidden']);
        }
        unset($b);

        return $blocks ? ['animate' => ! empty($d['animate']), 'sticky' => ! empty($d['sticky']), 'blocks' => $blocks] : null;
    }

    /** أسئلة بلوكات «الأسئلة الشائعة» لـ FAQPage في جوجل */
    public static function faq(?array $store): array
    {
        $out = [];
        foreach ($store['blocks'] ?? [] as $b) {
            if ($b['type'] === 'faq') {
                foreach ($b['items'] ?? [] as $it) {
                    if (($it['q'] ?? '') !== '' && ($it['a'] ?? '') !== '') {
                        $out[] = ['q' => $it['q'], 'a' => $it['a']];
                    }
                }
            }
        }

        return $out;
    }

    /** ينظّف ما يرسله المحرر: أنواع وحقول معروفة فقط، نصوص بطول محدود، روابط صور آمنة */
    public static function clean(mixed $in): ?array
    {
        if (! is_array($in)) {
            return null;
        }
        $blocks = [];
        foreach (array_slice(is_array($in['blocks'] ?? null) ? $in['blocks'] : [], 0, self::MAX_BLOCKS) as $b) {
            if (is_array($b) && in_array($b['type'] ?? null, self::TYPES, true)) {
                $blocks[] = self::block($b);
            }
        }

        return [
            'enabled' => (bool) ($in['enabled'] ?? false),
            'animate' => (bool) ($in['animate'] ?? true),
            'sticky' => (bool) ($in['sticky'] ?? true),
            'blocks' => $blocks,
        ];
    }

    private static function block(array $b): array
    {
        $t = $b['type'];
        $o = [
            'id' => preg_match('/^[a-z0-9]{4,16}$/', (string) ($b['id'] ?? '')) ? $b['id'] : substr(bin2hex(random_bytes(5)), 0, 8),
            'type' => $t,
            'hidden' => (bool) ($b['hidden'] ?? false),
            'theme' => in_array($b['theme'] ?? '', self::THEMES, true) ? $b['theme'] : 'light',
            'color' => self::color($b['color'] ?? null),
            'title' => self::str($b['title'] ?? '', 160),
            'text' => self::str($b['text'] ?? '', 1500),
            'title_en' => self::str($b['title_en'] ?? '', 160),
            'text_en' => self::str($b['text_en'] ?? '', 1500),
            'note' => self::str($b['note'] ?? '', 200),
        ];
        $items = fn (int $max, callable $fn) => array_values(array_filter(array_map($fn, array_slice(is_array($b['items'] ?? null) ? $b['items'] : [], 0, $max)), fn ($x) => $x !== null));
        $card = fn ($it) => is_array($it) ? self::card($it) : null;

        switch ($t) {
            case 'hero':
                $o['image'] = self::url($b['image'] ?? null);
                $o['layout'] = in_array($b['layout'] ?? '', ['over', 'below', 'above'], true) ? $b['layout'] : 'over';
                break;
            case 'duo':
                $o['items'] = $items(2, $card);
                break;
            case 'grid':
                $o['cols'] = in_array((int) ($b['cols'] ?? 3), [2, 3, 4], true) ? (int) $b['cols'] : 3;
                $o['items'] = $items(12, $card);
                break;
            case 'split':
                $o['image'] = self::url($b['image'] ?? null);
                $o['side'] = in_array($b['side'] ?? '', ['auto', 'right', 'left'], true) ? $b['side'] : 'auto';
                $o['points'] = array_values(array_filter(array_map(fn ($x) => self::str($x, 160), array_slice(is_array($b['points'] ?? null) ? $b['points'] : [], 0, 8))));
                break;
            case 'icons':
                $o['items'] = $items(12, fn ($it) => is_array($it) ? ['icon' => in_array($it['icon'] ?? '', self::ICONS, true) ? $it['icon'] : 'check'] + self::card($it, false) : null);
                break;
            case 'specs':
                $o['rows'] = array_values(array_filter(array_map(fn ($r) => is_array($r) ? ['k' => self::str($r['k'] ?? '', 80), 'v' => self::str($r['v'] ?? '', 300)] : null,
                    array_slice(is_array($b['rows'] ?? null) ? $b['rows'] : [], 0, 60)), fn ($r) => $r && $r['k'] !== '' && $r['v'] !== ''));
                break;
            case 'video':
                $o['url'] = self::video($b['url'] ?? '');
                break;
            case 'stats':
                $o['items'] = $items(8, fn ($it) => is_array($it) ? [
                    'value' => self::str($it['value'] ?? '', 16), 'unit' => self::str($it['unit'] ?? '', 16),
                    'label' => self::str($it['label'] ?? '', 80), 'label_en' => self::str($it['label_en'] ?? '', 80),
                ] : null);
                break;
            case 'compare':
                $o['before'] = self::url($b['before'] ?? null);
                $o['after'] = self::url($b['after'] ?? null);
                $o['before_label'] = self::str($b['before_label'] ?? '', 40);
                $o['after_label'] = self::str($b['after_label'] ?? '', 40);
                break;
            case 'slider':
                $o['items'] = $items(12, $card);
                break;
            case 'hotspots':
                $o['image'] = self::url($b['image'] ?? null);
                $o['points'] = array_values(array_filter(array_map(fn ($p) => is_array($p) ? [
                    'x' => round(max(0, min(100, (float) ($p['x'] ?? 50))), 2), 'y' => round(max(0, min(100, (float) ($p['y'] ?? 50))), 2),
                    'title' => self::str($p['title'] ?? '', 80), 'text' => self::str($p['text'] ?? '', 300),
                    'title_en' => self::str($p['title_en'] ?? '', 80), 'text_en' => self::str($p['text_en'] ?? '', 300),
                ] : null, array_slice(is_array($b['points'] ?? null) ? $b['points'] : [], 0, 12))));
                break;
            case 'faq':
                $o['items'] = $items(20, fn ($it) => is_array($it) ? [
                    'q' => self::str($it['q'] ?? '', 200), 'a' => self::str($it['a'] ?? '', 1500),
                    'q_en' => self::str($it['q_en'] ?? '', 200), 'a_en' => self::str($it['a_en'] ?? '', 1500),
                ] : null);
                break;
            case 'box':
                $o['items'] = $items(16, fn ($it) => is_array($it) ? [
                    'image' => self::url($it['image'] ?? null), 'label' => self::str($it['label'] ?? '', 80), 'label_en' => self::str($it['label_en'] ?? '', 80),
                ] : null);
                break;
        }

        return $o;
    }

    /** بطاقة: صورة + عنوان + وصف (+ إنجليزي) */
    private static function card(array $it, bool $image = true): array
    {
        return ($image ? ['image' => self::url($it['image'] ?? null)] : []) + [
            'title' => self::str($it['title'] ?? '', 120), 'text' => self::str($it['text'] ?? '', 600),
            'title_en' => self::str($it['title_en'] ?? '', 120), 'text_en' => self::str($it['text_en'] ?? '', 600),
        ];
    }

    /** هل في البلوك شيء يُعرض؟ */
    public static function hasContent(array $b): bool
    {
        if (($b['title'] ?? '') !== '' || ($b['text'] ?? '') !== '') {
            return true;
        }

        return match ($b['type'] ?? '') {
            'hero', 'split' => ! empty($b['image']) || ! empty($b['points']),
            'hotspots' => ! empty($b['image']),
            'specs' => ! empty($b['rows']),
            'video' => ! empty($b['url']),
            'compare' => ! empty($b['before']) && ! empty($b['after']),
            'stats' => (bool) array_filter($b['items'] ?? [], fn ($i) => ($i['value'] ?? '') !== ''),
            'faq' => (bool) array_filter($b['items'] ?? [], fn ($i) => ($i['q'] ?? '') !== ''),
            default => (bool) array_filter($b['items'] ?? [], fn ($i) => ! empty($i['image']) || ($i['title'] ?? '') !== '' || ($i['label'] ?? '') !== ''),
        };
    }

    private static function str(mixed $s, int $max): string
    {
        $s = is_scalar($s) ? trim(preg_replace('/[^\P{C}\n]+/u', '', (string) $s) ?? '') : '';

        return mb_substr(preg_replace("/\n{3,}/", "\n\n", $s), 0, $max);
    }

    private static function color(mixed $c): ?string
    {
        return is_string($c) && preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtolower($c) : null;
    }

    /** صورة من مكتبة الوسائط (مسار نسبي) أو رابط https — بدون javascript:/data: */
    public static function url(mixed $u): ?string
    {
        $u = is_string($u) ? trim($u) : '';
        if ($u === '' || strlen($u) > 500 || preg_match('/[\s"\'<>\\\\]/', $u)) {
            return null;
        }
        if (preg_match('#^https?://#i', $u) || preg_match('#^/?uploads/#', $u)) {
            return $u;
        }

        return null;
    }

    /** يوتيوب (يُحفظ رابط watch) أو ملف mp4/webm مباشر */
    public static function video(mixed $u): ?string
    {
        $u = is_string($u) ? trim($u) : '';
        if (preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $u, $m)) {
            return 'https://www.youtube.com/watch?v='.$m[1];
        }
        $u = self::url($u);

        return $u && preg_match('#\.(mp4|webm)(\?.*)?$#i', $u) ? $u : null;
    }
}
