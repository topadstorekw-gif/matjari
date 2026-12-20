<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * حفظ الصور المرفوعة من لوحة التحكم داخل public_html/uploads
 * - الملف يُحفظ باسم عشوائي وامتداد صورة فقط (لا يمكن رفع ملف PHP أو SVG)
 * - إن توفرت مكتبة GD: تُصغَّر الصورة وتُعاد كتابتها بصيغة WebP (أخف وأسرع، وتحذف أي بيانات مخفية)
 * - قاعدة البيانات تحفظ مسار الصورة فقط، مثل uploads/categories/abc.webp
 */
class ImageUploader
{
    public function store(UploadedFile $file, string $folder, int $maxSize = 800): string
    {
        $dir = public_path('uploads/'.$folder);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('تعذّر إنشاء مجلد الصور. تأكد من صلاحية الكتابة على public_html/uploads');
        }
        $this->protect(public_path('uploads'));

        $name = Str::lower(Str::random(24));

        if (function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
            if ($img === false) {
                throw new RuntimeException('الملف ليس صورة صالحة.');
            }
            $this->trueColor($img);
            $img = $this->resize($img, $maxSize);
            $ext = function_exists('imagewebp') ? 'webp' : 'png';
            $path = "$dir/$name.$ext";
            $ok = $ext === 'webp' ? imagewebp($img, $path, 84) : imagepng($img, $path, 7);
            imagedestroy($img);
            if (! $ok) {
                throw new RuntimeException('تعذّر حفظ الصورة.');
            }
        } else {
            // بدون GD: نحفظ الملف كما هو بعد التأكد من نوعه
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$file->getMimeType()] ?? null;
            if (! $ext) {
                throw new RuntimeException('نوع الصورة غير مدعوم.');
            }
            $file->move($dir, "$name.$ext");
        }

        return "uploads/$folder/$name.$ext";
    }

    /**
     * رفع صورة لمكتبة الوسائط: نسخة كبيرة (حتى 1600px) + نسخة مصغّرة (400px)
     * اسم الملف مأخوذ من اسم الصورة الأصلي ليكون مفهوماً لمحركات البحث، مثل gaming-headset-x7k2.webp
     */
    public function storeMedia(UploadedFile $file): array
    {
        $sub = 'media/'.date('Y/m');
        $dir = public_path('uploads/'.$sub);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('تعذّر إنشاء مجلد الصور. تأكد من صلاحية الكتابة على public_html/uploads');
        }
        $this->protect(public_path('uploads'));

        $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'image';
        $base = Str::limit($base, 60, '').'-'.Str::lower(Str::random(4));

        if (! function_exists('imagecreatefromstring')) {
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$file->getMimeType()] ?? null;
            if (! $ext) {
                throw new RuntimeException('نوع الصورة غير مدعوم.');
            }
            [$w, $h] = @getimagesize($file->getRealPath()) ?: [null, null];
            $size = $file->getSize();
            $mime = $file->getMimeType();
            $file->move($dir, "$base.$ext");

            return ['path' => "uploads/$sub/$base.$ext", 'thumb_path' => null, 'width' => $w, 'height' => $h, 'size' => $size, 'mime' => $mime];
        }

        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($src === false) {
            throw new RuntimeException('الملف ليس صورة صالحة.');
        }
        $this->trueColor($src);
        $webp = function_exists('imagewebp');
        $ext = $webp ? 'webp' : 'png';
        $save = fn ($img, $path) => $webp ? imagewebp($img, $path, 84) : imagepng($img, $path, 7);

        $thumb = $this->resize($this->copy($src), 400);
        $save($thumb, "$dir/$base-thumb.$ext");
        imagedestroy($thumb);

        $big = $this->resize($src, 1600);
        $w = imagesx($big);
        $h = imagesy($big);
        if (! $save($big, "$dir/$base.$ext")) {
            throw new RuntimeException('تعذّر حفظ الصورة.');
        }
        imagedestroy($big);
        clearstatcache();

        return [
            'path' => "uploads/$sub/$base.$ext", 'thumb_path' => "uploads/$sub/$base-thumb.$ext",
            'width' => $w, 'height' => $h, 'size' => filesize("$dir/$base.$ext"), 'mime' => $webp ? 'image/webp' : 'image/png',
        ];
    }

    /** حذف ملفات صورة من مكتبة الوسائط */
    public function deleteMedia(?string ...$paths): void
    {
        foreach ($paths as $path) {
            if ($path && preg_match('#^uploads/media/\d{4}/\d{2}/[a-z0-9-]+\.(webp|png|jpg)$#', $path)) {
                @unlink(public_path($path));
            }
        }
    }

    private function copy(\GdImage $img): \GdImage
    {
        $c = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagealphablending($c, false);
        imagesavealpha($c, true);
        imagefill($c, 0, 0, imagecolorallocatealpha($c, 0, 0, 0, 127));   // شفاف (وإلا تبقى المساحة الشفافة سوداء)
        imagecopy($c, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));

        return $c;
    }

    /** صور PNG بألوان محدودة (palette) شفافيتها لون واحد: تتحول لألوان كاملة بشفافية حقيقية قبل التصغير — وإلا خلفية النسخة الصغيرة تطلع سوداء */
    private function trueColor(\GdImage $img): void
    {
        if (! imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        imagealphablending($img, false);
        imagesavealpha($img, true);
    }

    /**
     * يعيد بناء النسخة الصغيرة (400px) من الصورة الكبيرة إذا كانت الكبيرة بخلفية شفافة والصغيرة بلا شفافية (الخلفية السوداء القديمة).
     * true = أُعيد بناؤها
     */
    public function repairThumb(string $path, string $thumbPath): bool
    {
        $big = public_path($path);
        $small = public_path($thumbPath);
        if (! function_exists('imagecreatefromstring') || ! is_file($big) || ! is_file($small) || ! preg_match('/\.(webp|png)$/i', $thumbPath, $m)) {
            return false;
        }
        $corners = function (\GdImage $im): int {   // عدد الأطراف الشفافة (الزوايا ومنتصف الحواف)
            $w = imagesx($im) - 1;
            $h = imagesy($im) - 1;
            $n = 0;
            foreach ([[0, 0], [$w, 0], [0, $h], [$w, $h], [intdiv($w, 2), 0], [intdiv($w, 2), $h], [0, intdiv($h, 2)], [$w, intdiv($h, 2)]] as [$x, $y]) {
                $n += ((imagecolorat($im, $x, $y) >> 24) & 0x7F) > 100 ? 1 : 0;
            }

            return $n;
        };
        $src = @imagecreatefromstring((string) file_get_contents($big));
        $old = @imagecreatefromstring((string) file_get_contents($small));
        if ($src === false || $old === false) {
            return false;
        }
        $this->trueColor($src);
        $this->trueColor($old);
        $need = $corners($src) > 0 && $corners($old) === 0;
        imagedestroy($old);
        if (! $need) {
            imagedestroy($src);

            return false;
        }
        $thumb = $this->resize($src, 400);
        $ok = strtolower($m[1]) === 'webp' && function_exists('imagewebp') ? imagewebp($thumb, $small, 84) : imagepng($thumb, $small, 7);
        imagedestroy($thumb);

        return (bool) $ok;
    }

    /** حذف صورة رفعناها سابقاً (لا يحذف صور التصميم الأصلية في مجلد images) */
    public function delete(?string $path): void
    {
        if ($path && preg_match('#^uploads/[a-z0-9_-]+/[a-z0-9]+\.(webp|png|jpg)$#', $path)) {
            @unlink(public_path($path));
        }
    }

    private function resize(\GdImage $img, int $max): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);

        return $out;
    }

    /** يمنع تشغيل أي سكربت داخل مجلد الرفع، ويسمح بالصور فقط */
    private function protect(string $root): void
    {
        $file = "$root/.htaccess";
        if (! is_file($file)) {
            @file_put_contents($file, "Options -Indexes -ExecCGI\n<FilesMatch \"(?i)\\.(php\\d?|phtml|phar|cgi|pl|py|sh|html?|svg|js)$\">\n  Require all denied\n</FilesMatch>\n");
        }
    }
}
