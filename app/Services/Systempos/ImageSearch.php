<?php

namespace App\Services\Systempos;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * البحث بالصورة (44) بدون أي خدمة خارجية: بصمة شكل (dHash 64 بت) + توزيع الألوان (64 خانة، بدون الخلفية البيضاء)
 * لكل صورة منتج رئيسية، تُحسب مرة وتُحفظ في الكاش (تُعاد عند تغيّر الملف). صورة الكاميرا تُقص من الوسط لتقليل الخلفية.
 * النتيجة «أقرب» المنتجات شكلاً ولوناً — مساعدة للبحث وليست مطابقة دقيقة.
 */
class ImageSearch
{
    private const KEY = 'pos_imghash_v1';

    /** @return array<int, array{product_id:int, variant_id:int, name:string, price:float, stock:int, image:string, score:int}> */
    public static function match(string $path, int $limit = 8): array
    {
        $q = self::sign((string) @file_get_contents($path), true);
        if (! $q) {
            return [];
        }
        $rows = DB::table('products as p')
            ->join('product_images as im', fn ($j) => $j->on('im.product_id', '=', 'p.id')->whereRaw('im.id = (select id from product_images where product_id = p.id order by sort_order, id limit 1)'))
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->limit(5000)->get(['p.id', 'p.name_ar', 'im.url', 'v.id as variant_id', 'v.price', 'v.stock_qty', \App\Services\External::col()]);
        $cache = Cache::get(self::KEY, []);
        $dirty = false;
        $deadline = microtime(true) + 12;   // أول مرة: لا تتجاوز 12 ثانية، والباقي في المرات التالية
        $out = [];
        foreach ($rows as $r) {
            $file = public_path(ltrim((string) $r->url, '/'));
            if (str_contains((string) $r->url, '://') || ! is_file($file)) {
                continue;
            }
            $k = md5($file.'|'.filemtime($file));
            if (! isset($cache[$k])) {
                if (microtime(true) > $deadline) {
                    continue;
                }
                $cache[$k] = self::sign((string) file_get_contents($file), false) ?: false;
                $dirty = true;
            }
            if (! $cache[$k]) {
                continue;
            }
            $out[] = ['product_id' => (int) $r->id, 'variant_id' => (int) $r->variant_id, 'name' => $r->name_ar, 'price' => (float) $r->price, 'stock' => (int) $r->stock_qty, 'is_external' => (bool) $r->is_external,
                'image' => ltrim((string) $r->url, '/'), 'score' => self::score($q, $cache[$k])];
        }
        if ($dirty) {
            Cache::forever(self::KEY, $cache);
        }
        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($out, 0, $limit);
    }

    /** بصمة الصورة: [hash (16 hex), hist (64 نسبة)] */
    public static function sign(string $bytes, bool $crop): ?array
    {
        if ($bytes === '' || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $im = @imagecreatefromstring($bytes);
        if (! $im) {
            return null;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        [$x, $y, $cw, $ch] = $crop ? [(int) ($w * .2), (int) ($h * .2), (int) ($w * .6), (int) ($h * .6)] : [0, 0, $w, $h];
        // شكل: 9×8 رمادي
        $s = imagecreatetruecolor(9, 8);
        imagecopyresampled($s, $im, 0, 0, $x, $y, 9, 8, $cw, $ch);
        $bits = '';
        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                $bits .= self::gray($s, $c, $r) < self::gray($s, $c + 1, $r) ? '1' : '0';
            }
        }
        // ألوان: 32×32، بدون الأبيض/الرمادي الفاتح جداً (خلفية صور المتجر)
        $t = imagecreatetruecolor(32, 32);
        imagecopyresampled($t, $im, 0, 0, $x, $y, 32, 32, $cw, $ch);
        $hist = array_fill(0, 64, 0);
        $n = 0;
        for ($i = 0; $i < 32; $i++) {
            for ($j = 0; $j < 32; $j++) {
                $c = imagecolorat($t, $i, $j);
                [$R, $G, $B] = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
                if ($R > 235 && $G > 235 && $B > 235) {
                    continue;
                }
                $hist[(intdiv($R, 64) << 4) | (intdiv($G, 64) << 2) | intdiv($B, 64)]++;
                $n++;
            }
        }
        imagedestroy($s);
        imagedestroy($t);
        imagedestroy($im);

        return [implode('', array_map(fn ($b) => dechex(bindec($b)), str_split($bits, 4))), $n ? array_map(fn ($v) => round($v / $n, 4), $hist) : $hist];
    }

    private static function gray($im, int $x, int $y): int
    {
        $c = imagecolorat($im, $x, $y);

        return (int) ((($c >> 16) & 255) * .299 + (($c >> 8) & 255) * .587 + ($c & 255) * .114);
    }

    /** التشابه 0–100: 45% شكل + 55% ألوان */
    public static function score(array $a, array $b): int
    {
        $ham = 0;
        for ($i = 0; $i < 16; $i++) {
            $ham += substr_count(decbin(hexdec($a[0][$i]) ^ hexdec($b[0][$i])), '1');
        }
        $inter = 0.0;
        foreach ($a[1] as $k => $v) {
            $inter += min($v, $b[1][$k] ?? 0);
        }

        return (int) round((1 - $ham / 64) * 45 + $inter * 55);
    }
}
