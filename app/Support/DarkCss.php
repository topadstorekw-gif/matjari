<?php

namespace App\Support;

/**
 * الوضع الليلي للمتجر: يبني css/dark.css تلقائياً من css/style.css (و links-dark.css من links.css).
 * لكل قاعدة فيها لون تُكتب نفس القاعدة بلون داكن: الخلفيات الفاتحة ← داكنة، النص الغامق ← فاتح،
 * الحدود الفاتحة ← داكنة. الألوان الزاهية (الأصفر/البرتقالي…) تبقى كما هي ومعها لون نصها.
 * خلفيات صور المنتجات والأقسام تبقى فاتحة (نفس قرار التطبيق: الصور على خلفية بيضاء).
 * بعد أي تعديل في style.css أو links.css: php artisan store:dark-css (اختبار DarkModeTest يتأكد).
 * الإضافات اليدوية (المتغيرات والإصلاحات) في resources/dark/dark-extra.css و links-dark-extra.css.
 */
class DarkCss
{
    /** الملفات: المصدر ← الناتج ← الإضافات اليدوية */
    public const FILES = [
        'css/style.css' => ['css/dark.css', 'dark/dark-extra.css'],
        'css/links.css' => ['css/links-dark.css', 'dark/links-dark-extra.css'],
    ];

    /** خلفية عنصر صورة (تبقى فاتحة) */
    /** خلفية مربعات الصور في الوضع الليلي (رمادي فاتح بدل الأبيض) */
    private const TILE = '#d5d9de';

    private const IMAGE_TILE = '/(img|image|thumb|logo|\.atl\b|\.atl-ph|photo|pic\b|swatch|\.lb-)/i';

    private const COLOR_PROPS = '/^(color|background|background-color|background-image|border|border-(top|right|bottom|left|inline|block|inline-start|inline-end|block-start|block-end)(-color)?|border-color|outline|outline-color|fill|stroke|caret-color|text-decoration|text-decoration-color|column-rule|accent-color|box-shadow|text-shadow)$/';

    public static function all(): array
    {
        $out = [];
        foreach (self::FILES as $src => [$dest, $extra]) {
            $out[$dest] = self::build(
                (string) file_get_contents(public_path($src)),
                (string) @file_get_contents(resource_path($extra)),
                $src
            );
        }

        return $out;
    }

    public static function build(string $css, string $extra = '', string $src = 'style.css'): string
    {
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        $body = self::blocks($css);

        return "/* الوضع الليلي — ملف مُولَّد تلقائياً من {$src} (لا تعدّله يدوياً): php artisan store:dark-css */\n"
            .$body."\n/* ===== إضافات يدوية ===== */\n".trim($extra)."\n";
    }

    /** يقرأ القواعد (مع @media المتداخلة) ويرجع القواعد الداكنة فقط */
    private static function blocks(string $css): string
    {
        $out = '';
        $i = 0;
        $n = strlen($css);
        while ($i < $n) {
            $open = strpos($css, '{', $i);
            if ($open === false) {
                break;
            }
            $prelude = trim(substr($css, $i, $open - $i));
            // نهاية القوس المطابق
            $depth = 1;
            $j = $open + 1;
            $q = null;
            for (; $j < $n && $depth; $j++) {
                $c = $css[$j];
                if ($q) {
                    if ($c === $q && $css[$j - 1] !== '\\') {
                        $q = null;
                    }
                } elseif ($c === '"' || $c === "'") {
                    $q = $c;
                } elseif ($c === '{') {
                    $depth++;
                } elseif ($c === '}') {
                    $depth--;
                }
            }
            $inner = substr($css, $open + 1, $j - $open - 2);
            $i = $j;
            // بقايا قبل القاعدة مثل @import; أو @charset;
            if (str_contains($prelude, ';')) {
                $prelude = trim(substr($prelude, strrpos($prelude, ';') + 1));
            }
            if ($prelude === '') {
                continue;
            }
            if ($prelude[0] === '@') {
                if (preg_match('/^@(media|supports|container)\b/i', $prelude) && ! preg_match('/prefers-color-scheme/i', $prelude)) {
                    $sub = self::blocks($inner);
                    if ($sub !== '') {
                        $out .= $prelude." {\n".$sub."}\n";
                    }
                }

                continue;   // @keyframes @font-face @page …
            }
            if (str_contains($prelude, ':root')) {
                continue;   // المتغيرات في dark-extra.css
            }
            $rule = self::rule($prelude, $inner);
            if ($rule !== '') {
                $out .= $rule;
            }
        }

        return $out;
    }

    private static function rule(string $selector, string $body): string
    {
        $decls = [];
        foreach (self::split($body) as $d) {
            $p = strpos($d, ':');
            if ($p === false) {
                continue;
            }
            $decls[] = [strtolower(trim(substr($d, 0, $p))), trim(substr($d, $p + 1))];
        }
        // خلفية زاهية في نفس القاعدة (زر أصفر…) ← لون النص يبقى كما هو
        $keepText = false;
        foreach ($decls as [$prop, $val]) {
            if (str_starts_with($prop, 'background') && self::hasBright($val)) {
                $keepText = true;
            }
        }
        // عنصر معكوس (خلفية سوداء ونص أبيض، مثل شارة الخصم): يصبح فاتحاً بنص غامق حتى يظهر على الخلفية الداكنة
        $inverse = false;
        foreach ($decls as [$prop, $val]) {
            if (($prop === 'background' || $prop === 'background-color') && ($c = self::parse(trim($val))) && $c[3] > .5) {
                [, $bs, $bl] = self::hsl($c);
                if ($bl < .13 && $bs < .25) {
                    foreach ($decls as [$p2, $v2]) {
                        if ($p2 === 'color' && ($t = self::parse(trim($v2))) && self::hsl($t)[2] > .85) {
                            $inverse = true;
                        }
                    }
                }
            }
        }
        if ($inverse) {
            $out = [];
            foreach ($decls as [$prop, $val]) {
                if ($prop === 'background' || $prop === 'background-color') {
                    $out[] = "{$prop}: #e3e6e8";
                } elseif ($prop === 'color') {
                    $out[] = 'color: #0f1111';
                } elseif (preg_match('/^border(-color)?$/', $prop) && ($c = self::parse(trim(preg_replace('/^.*\s/', '', $val)))) && self::hsl($c)[2] < .13) {
                    $out[] = "{$prop}: ".preg_replace(self::COLOR_RE, '#e3e6e8', $val);
                }
            }

            return preg_replace('/\s+/', ' ', $selector).' { '.implode('; ', $out)." }\n";
        }
        $image = self::isImageTile($selector);
        $out = [];
        foreach ($decls as [$prop, $val]) {
            if (str_starts_with($prop, '--') || ! preg_match(self::COLOR_PROPS, $prop)) {
                continue;
            }
            $role = match (true) {
                str_starts_with($prop, 'background') => 'bg',
                str_starts_with($prop, 'border') || str_starts_with($prop, 'outline') || $prop === 'column-rule' => 'line',
                str_ends_with($prop, 'shadow') => 'shadow',
                default => 'text',
            };
            if ($role === 'bg' && str_contains($val, 'transparent')) {
                continue;   // تدرّج لمعة فوق عنصر (يبقى)
            }
            if ($role === 'shadow') {
                // فقط الظل الذي يعمل كإطار (بدون إزاحة وبدون تمويه): 0 0 0 1px #ddd
                $new = implode(',', array_map(fn ($one) => preg_match('/^\s*(inset\s+)?0(px)?\s+0(px)?\s+0(px)?\s+[\d.]+px\s/', $one) ? self::mapValue($one, 'line') : $one, self::commas($val)));
                if ($new !== $val) {
                    $out[] = "{$prop}: {$new}";
                }

                continue;
            }
            if ($role === 'bg' && $image) {
                // خلفية الصور البيضاء ← رمادي فاتح (أخف على العين بالليل؛ الصور بـ multiply تأخذ نفس اللون)
                $new = preg_replace_callback(self::COLOR_RE, function ($m) {
                    $c = self::parse($m[0]);
                    if (! $c || $c[3] <= .5) {
                        return $m[0];
                    }
                    [, $cs, $cl] = self::hsl($c);

                    return $cl >= .85 && $cs < .35 ? self::TILE : $m[0];
                }, $val);
                if ($new !== $val && ! str_contains($val, 'url(')) {
                    $out[] = "{$prop}: {$new}";
                }

                continue;
            }
            if ($role === 'text' && $keepText) {
                if ($role === 'text' && $keepText && str_contains($val, 'var(--text)')) {
                    $out[] = "{$prop}: ".str_replace('var(--text)', '#0f1111', $val);
                }

                continue;
            }
            $new = self::mapValue($val, $role);
            if ($new !== $val) {
                $out[] = "{$prop}: {$new}";
            }
        }
        if (! $out) {
            return '';
        }
        $sel = preg_replace('/\s+/', ' ', $selector);

        return $sel.' { '.implode('; ', $out)." }\n";
    }

    private static function isImageTile(string $selector): bool
    {
        if (stripos($selector, 'skel') !== false) {
            return false;
        }
        // كل المحددات المفصولة بفاصلة يجب أن تكون صوراً
        foreach (explode(',', $selector) as $s) {
            $last = preg_split('/[\s>+~]+/', trim($s));
            if (! preg_match(self::IMAGE_TILE, (string) end($last))) {
                return false;
            }
        }

        return true;
    }

    /** يقسم التصريحات بـ ; مع تجاهل ما داخل الأقواس والنصوص (روابط data:) */
    private static function split(string $body): array
    {
        $parts = [];
        $buf = '';
        $depth = 0;
        $q = null;
        $n = strlen($body);
        for ($i = 0; $i < $n; $i++) {
            $c = $body[$i];
            if ($q) {
                if ($c === $q) {
                    $q = null;
                }
            } elseif ($c === '"' || $c === "'") {
                $q = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
            } elseif ($c === ';' && $depth === 0) {
                $parts[] = $buf;
                $buf = '';

                continue;
            }
            $buf .= $c;
        }
        $parts[] = $buf;

        return array_filter(array_map('trim', $parts));
    }

    /** يقسم القيمة بالفواصل خارج الأقواس */
    private static function commas(string $val): array
    {
        $out = [];
        $buf = '';
        $d = 0;
        foreach (str_split($val) as $ch) {
            if ($ch === '(') {
                $d++;
            } elseif ($ch === ')') {
                $d--;
            } elseif ($ch === ',' && $d === 0) {
                $out[] = $buf;
                $buf = '';

                continue;
            }
            $buf .= $ch;
        }
        $out[] = $buf;

        return $out;
    }

    private const COLOR_RE = '/#[0-9a-fA-F]{3,8}\b|rgba?\([^)]*\)|\b(white|black)\b(?![-\w])/';

    private static function mapValue(string $val, string $role): string
    {
        if (str_contains($val, 'url(')) {
            // لا نلمس ألوان داخل صور SVG المضمّنة
            $parts = preg_split('/(url\((?:[^()"\']|"[^"]*"|\'[^\']*\')*\))/', $val, -1, PREG_SPLIT_DELIM_CAPTURE);

            return implode('', array_map(fn ($p) => str_starts_with($p, 'url(') ? $p : self::mapValue($p, $role), $parts));
        }

        return preg_replace_callback(self::COLOR_RE, function ($m) use ($role) {
            $c = self::parse($m[0]);
            if (! $c) {
                return $m[0];
            }
            if ($c[3] <= .5) {
                return $m[0];   // ألوان شفافة (تظليل/لمعة فوق الأزرار) تبقى
            }
            $t = self::transform($c, $role);

            return array_map('round', array_slice($t, 0, 3)) == array_map('round', array_slice($c, 0, 3)) ? $m[0] : self::format($t, $m[0]);
        }, $val);
    }

    private static function hasBright(string $val): bool
    {
        if (preg_match('/var\(--(accent|orange|yellow|focus|brand)/', $val)) {
            return true;
        }
        if (str_contains($val, 'url(')) {
            $val = preg_replace('/url\([^)]*\)/', '', $val);
        }
        preg_match_all(self::COLOR_RE, $val, $m);
        foreach ($m[0] as $c) {
            if (($p = self::parse($c)) && $p[3] > .5) {
                [$h, $s, $l] = self::hsl($p);
                if ($s >= .5 && $l >= .45 && $l <= .85) {
                    return true;   // أصفر/برتقالي/أخضر زاهي…
                }
            }
        }

        return false;
    }

    /** [r, g, b, a] (0-255، a من 0 إلى 1) */
    private static function parse(string $c): ?array
    {
        $c = strtolower($c);
        if ($c === 'white') {
            return [255, 255, 255, 1];
        }
        if ($c === 'black') {
            return [0, 0, 0, 1];
        }
        if ($c[0] === '#') {
            $h = substr($c, 1);
            if (strlen($h) === 3 || strlen($h) === 4) {
                $h = implode('', array_map(fn ($x) => $x.$x, str_split($h)));
            }
            if (strlen($h) !== 6 && strlen($h) !== 8) {
                return null;
            }

            return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)), strlen($h) === 8 ? hexdec(substr($h, 6, 2)) / 255 : 1];
        }
        if (preg_match('/rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,\/]+([\d.]+%?))?\s*\)/', $c, $m)) {
            $a = isset($m[4]) ? (str_ends_with($m[4], '%') ? (float) $m[4] / 100 : (float) $m[4]) : 1;

            return [(float) $m[1], (float) $m[2], (float) $m[3], $a];
        }

        return null;
    }

    private static function hsl(array $c): array
    {
        [$r, $g, $b] = [$c[0] / 255, $c[1] / 255, $c[2] / 255];
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max == $min) {
            return [0, 0, $l];
        }
        $d = $max - $min;
        $s = $l > .5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => fmod(($g - $b) / $d + ($g < $b ? 6 : 0), 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        } * 60;

        return [$h, $s, $l];
    }

    private static function rgb(float $h, float $s, float $l): array
    {
        $f = function ($n) use ($h, $s, $l) {
            $k = fmod($n + $h / 30, 12);
            $a = $s * min($l, 1 - $l);

            return round(255 * ($l - $a * max(-1, min($k - 3, 9 - $k, 1))));
        };

        return [$f(0), $f(8), $f(4)];
    }

    /** قلب اللون حسب دوره: خلفية / نص / حد */
    private static function transform(array $c, string $role): array
    {
        [$h, $s, $l] = self::hsl($c);
        $a = $c[3];
        $neutral = $s < .2 || ($l > .9 && $s < .35) || ($l < .12);
        $N = [213, .16];   // الرمادي الداكن مائل للكحلي (نفس الهيدر)
        if ($role === 'bg') {
            if ($l >= .74 && $a > .5) {   // الطبقات الشفافة (تظليل فوق الهيدر…) تبقى
                if ($neutral) {
                    return [...self::rgb($N[0], $N[1], .035 + ($l - .74) * .3), $a];
                }

                return [...self::rgb($h, min($s, .55), .14), $a];   // خلفيات ملوّنة فاتحة (تنبيهات) ← داكنة بنفس اللون
            }

            return $c;
        }
        if ($role === 'line') {
            if (! $neutral && $s >= .5 && $l <= .85) {
                return $c;   // حدود زاهية (برتقالي/أصفر) تبقى
            }
            if ($l >= .62) {
                return $neutral ? [...self::rgb($N[0], $N[1], .16 + (1 - $l) * .5), $a] : [...self::rgb($h, min($s, .5), .3), $a];
            }
            if ($neutral && $l < .3) {
                return [...self::rgb($N[0], .1, .82), $a];   // حد غامق (زر بإطار أسود) ← فاتح
            }

            return $c;
        }
        // text
        if ($neutral && $l < .62) {
            return [...self::rgb($N[0], .1, .95 - $l * .45), $a];
        }
        if (! $neutral && $l < .5) {
            return [...self::rgb($h, min(.85, $s), max(.62, $l)), $a];
        }

        return $c;
    }

    private static function format(array $c, string $orig): string
    {
        [$r, $g, $b, $a] = $c;
        if ($a < 1 || str_starts_with(strtolower($orig), 'rgba')) {
            return sprintf('rgba(%d, %d, %d, %s)', $r, $g, $b, rtrim(rtrim(number_format($a, 3, '.', ''), '0'), '.') ?: '0');
        }

        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}
