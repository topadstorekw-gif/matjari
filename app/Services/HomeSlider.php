<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * سلايدر الصفحة الرئيسية.
 * - الشرائح في Settings «slider»؛ لكل شريحة صورة للكمبيوتر (مطلوبة) وللتابلت والجوال (اختياريتان).
 * - يُرسم من الخادم داخل الصفحة: أول صورة تبدأ التحميل فوراً (fetchpriority=high + preload حسب الشاشة)،
 *   وباقي الصور lazy، وكل شاشة تحمّل صورة واحدة فقط بفضل <picture>.
 */
class HomeSlider
{
    /** المقاسات المقترحة (العرض × الارتفاع) — نفس نسب الإطار في CSS حتى لا تُقص الصورة */
    public const SIZES = [
        'desktop' => ['w' => 1600, 'h' => 500, 'label' => 'كمبيوتر', 'media' => '(min-width: 1024px)'],
        'tablet' => ['w' => 1200, 'h' => 450, 'label' => 'تابلت', 'media' => '(min-width: 600px) and (max-width: 1023px)'],
        'mobile' => ['w' => 800, 'h' => 400, 'label' => 'جوال', 'media' => '(max-width: 599px)'],
    ];

    public const LINKS = ['none', 'category', 'product', 'brand', 'url'];

    public const MAX = 10;

    /** حركات الانتقال بين الشرائح (يختارها المدير) */
    public const EFFECTS = [
        'slide' => 'انزلاق',
        'fade' => 'تلاشي',
        'zoom' => 'تكبير وتصغير',
        'parallax' => 'عمق (Parallax)',
        'cube' => 'مكعب ثلاثي الأبعاد',
        'cards' => 'بطاقات',
    ];

    /** ظل أسفل السلايدر (الجوال والتابلت): القوة 0-100 واللون → قيمة box-shadow */
    public static function shadowCss(array $sh): string
    {
        if (empty($sh['enabled'])) {
            return 'none';
        }
        $k = max(0, min(100, (int) ($sh['strength'] ?? 40))) / 100;
        $hex = preg_match('/^#[0-9a-f]{6}$/i', (string) ($sh['color'] ?? '')) ? $sh['color'] : '#0f1111';
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        $y = round(2 + $k * 14);
        $blur = round(6 + $k * 30);
        $a = round(0.08 + $k * 0.55, 2);

        return "0 {$y}px {$blur}px -".round($y / 3)."px rgba($r,$g,$b,$a)";
    }

    public static function effect(?string $e): string
    {
        return isset(self::EFFECTS[$e]) ? $e : 'slide';
    }

    public function __construct(private Settings $settings) {}

    public function config(): array
    {
        return $this->settings->get('slider');
    }

    /** الصورة صالحة وموجودة في public */
    public static function validImage(?string $path): bool
    {
        return is_string($path) && preg_match('#^(uploads|images)/[\w./-]+\.(webp|png|jpe?g)$#i', $path) && ! str_contains($path, '..')
            && is_file(public_path($path));
    }

    /** رابط الشريحة: القسم/المنتج/العلامة المخفي أو المحذوف = بدون رابط */
    public static function href(array $s): ?string
    {
        $id = (int) ($s['link_id'] ?? 0);

        return match ($s['link_type'] ?? 'none') {
            'category' => ($slug = DB::table('categories')->where('id', $id)->where('is_active', true)->value('slug')) ? '/c/'.rawurlencode($slug) : null,
            'product' => ($slug = DB::table('products')->where('id', $id)->where('is_visible', true)->value('slug')) ? '/p/'.rawurlencode($slug) : null,
            'brand' => ($slug = DB::table('brands')->where('id', $id)->where('is_active', true)->value('slug')) ? '/b/'.rawurlencode($slug) : null,
            'url' => preg_match('#^(/[^/\\\\]|/$|https?://)#i', (string) ($s['link_url'] ?? '')) ? (string) $s['link_url'] : null,
            default => null,
        };
    }

    /** الشرائح الظاهرة للعملاء، بالترتيب */
    public function slides(): array
    {
        $c = $this->config();
        if (empty($c['enabled'])) {
            return [];
        }
        $out = [];
        foreach ($c['slides'] ?? [] as $s) {
            if (empty($s['active']) || ! self::validImage($s['image']['desktop']['url'] ?? null)) {
                continue;
            }
            $img = [];
            foreach (array_keys(self::SIZES) as $k) {
                $i = $s['image'][$k] ?? null;
                if ($i && self::validImage($i['url'] ?? null)) {
                    $img[$k] = ['url' => $i['url'], 'w' => (int) ($i['w'] ?? 0) ?: self::SIZES[$k]['w'], 'h' => (int) ($i['h'] ?? 0) ?: self::SIZES[$k]['h']];
                }
            }
            // التابلت يأخذ صورة الكمبيوتر، والجوال يأخذ صورة التابلت ثم الكمبيوتر (تُعرض كاملة بدون قص)
            $fit = ['tablet' => ! isset($img['tablet']), 'mobile' => ! isset($img['mobile'])];
            $img['tablet'] ??= $img['desktop'];
            $img['mobile'] ??= $img['tablet'];
            $out[] = ['id' => $s['id'], 'image' => $img, 'fit' => $fit, 'alt' => (string) ($s['alt'] ?? ''), 'href' => self::href($s), 'new_tab' => ($s['link_type'] ?? '') === 'url' && ! empty($s['new_tab'])];
        }

        return $out;
    }

    /** للتطبيق و /api/home */
    public function publicData(): array
    {
        $c = $this->config();

        return ['autoplay' => (bool) $c['autoplay'], 'interval' => (int) $c['interval'], 'effect' => self::effect($c['effect'] ?? null),
            // ظل أسفل السلايدر (الجوال والتابلت؛ التطبيق من 1.0.7)
            'shadow' => ['enabled' => ! empty($c['shadow']['enabled']), 'strength' => max(0, min(100, (int) ($c['shadow']['strength'] ?? 40))), 'color' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($c['shadow']['color'] ?? '')) ? $c['shadow']['color'] : '#0f1111'],
            'sizes' => array_map(fn ($s) => ['w' => $s['w'], 'h' => $s['h']], self::SIZES),
            'slides' => array_map(fn ($s) => ['image' => array_map(fn ($i) => url($i['url']), $s['image']), 'alt' => $s['alt'], 'link' => $s['href'], 'fit' => $s['fit']], $this->slides())];
    }

    /** وسوم preload لأول صورة (كل شاشة تحمّل صورتها فقط) */
    public function preloads(array $slides): string
    {
        if (! $slides) {
            return '';
        }
        $img = $slides[0]['image'];
        $out = [];
        foreach (self::SIZES as $k => $s) {
            $out[] = '<link rel="preload" as="image" href="/'.e($img[$k]['url']).'" media="'.$s['media'].'" fetchpriority="high">';
        }

        return implode("\n", $out);
    }

    public function html(array $slides): string
    {
        if (! $slides) {
            return '';
        }
        $c = $this->config();
        $n = count($slides);
        $items = '';
        foreach ($slides as $i => $s) {
            $img = $s['image'];
            $first = $i === 0;
            $alt = e($s['alt']);
            $pic = '<picture>'
                .'<source media="'.self::SIZES['mobile']['media'].'" srcset="/'.e($img['mobile']['url']).'" width="'.$img['mobile']['w'].'" height="'.$img['mobile']['h'].'">'
                .'<source media="'.self::SIZES['tablet']['media'].'" srcset="/'.e($img['tablet']['url']).'" width="'.$img['tablet']['w'].'" height="'.$img['tablet']['h'].'">'
                .'<img src="/'.e($img['desktop']['url']).'" width="'.$img['desktop']['w'].'" height="'.$img['desktop']['h'].'" alt="'.$alt.'" decoding="async"'
                .($first ? ' fetchpriority="high"' : ' loading="lazy"').' draggable="false">'
                .'</picture>';
            $label = 'aria-roledescription="شريحة" aria-label="'.($i + 1).' من '.$n.($s['alt'] !== '' ? ': '.$alt : '').'"'
                .(! empty($s['fit']['tablet']) ? ' data-fit-t' : '').(! empty($s['fit']['mobile']) ? ' data-fit-m' : '');
            $items .= $s['href']
                ? '<a class="hs-slide" draggable="false" href="'.e($s['href']).'"'.($s['new_tab'] ? ' target="_blank" rel="noopener"' : '').' '.$label.'>'.$pic.'</a>'
                : '<div class="hs-slide" role="group" '.$label.'>'.$pic.'</div>';
        }
        $nav = $n > 1
            ? '<button type="button" class="hs-arrow hs-prev" aria-label="الشريحة السابقة"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>'
              .'<button type="button" class="hs-arrow hs-next" aria-label="الشريحة التالية"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></button>'
              .'<div class="hs-dots" role="group" aria-label="اختيار الشريحة">'.implode('', array_map(fn ($i) => '<button type="button" aria-label="الشريحة '.($i + 1).'"'.($i === 0 ? ' aria-current="true"' : '').'></button>', range(0, $n - 1))).'</div>'
            : '';

        return '<section class="hs" id="homeSlider" aria-roledescription="سلايدر" aria-label="العروض" data-effect="'.self::effect($c['effect'] ?? null).'" style="--hs-sh: '.self::shadowCss((array) ($c['shadow'] ?? [])).'" data-autoplay="'.(! empty($c['autoplay']) && $n > 1 ? max(3, min(15, (int) $c['interval'])) : 0).'">'
            .'<div class="hs-frame"><div class="hs-track" tabindex="0">'.$items.'</div>'.$nav.'</div></section>';
    }
}
