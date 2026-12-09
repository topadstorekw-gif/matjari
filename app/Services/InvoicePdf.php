<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Mpdf\Mpdf;

/**
 * فاتورة الطلب PDF (عربي من اليمين لليسار، خط Tajawal في resources/fonts).
 * $order بنفس شكل OrderController::present() — نفس بيانات صفحة الفاتورة وبريد الطلب.
 * تُستخدم في: صفحة الطلب للعميل، مرفق بريد الطلب، وطباعة الفاتورة من لوحة التحكم.
 */
class InvoicePdf
{
    public static function filename(array $order): string
    {
        return 'invoice-'.preg_replace('/[^A-Za-z0-9\-]/', '', (string) $order['number']).'.pdf';
    }

    /**
     * صورة من مجلد الموقع العام كملف أو data URI يفهمه mPDF (لا يجلب روابط خارجية).
     * webp ← PNG عبر GD أو Imagick. مجلد uploads قد يكون رابطاً رمزياً، لذلك نرفض «..» بدل realpath.
     */
    private static function logo(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $rel = ltrim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
        if ($rel === '' || preg_match('#(^|/)\.\.(/|$)#', $rel) || str_contains($rel, "\0")) {
            return null;
        }
        $path = public_path($rel);
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }
        $data = @file_get_contents($path);
        if ($data === false || $data === '') {
            return null;
        }
        $type = self::sniff($data);
        if (in_array($type, ['png', 'jpeg', 'gif'], true)) {
            return $path;
        }
        if ($type !== 'webp') {
            return null;
        }
        $png = self::webpToPng($path, $data);

        return $png ? 'data:image/png;base64,'.base64_encode($png) : null;
    }

    /** نوع الصورة من أول بايتات الملف (الامتداد قد لا يطابق المحتوى) */
    private static function sniff(string $d): ?string
    {
        return match (true) {
            str_starts_with($d, "\x89PNG") => 'png',
            str_starts_with($d, "\xFF\xD8") => 'jpeg',
            str_starts_with($d, 'GIF8') => 'gif',
            str_starts_with($d, 'RIFF') && substr($d, 8, 4) === 'WEBP' => 'webp',
            default => null,
        };
    }

    private static function webpToPng(string $path, string $data): ?string
    {
        $im = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
        if (! $im && function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($data);
        }
        if ($im) {
            // تصغير الصورة الكبيرة (الفاتورة تعرضها صغيرة) ليبقى حجم الملف مناسباً للبريد وواتساب
            $w = imagesx($im);
            $h = imagesy($im);
            if (max($w, $h) > 240) {
                $r = 240 / max($w, $h);
                $small = imagecreatetruecolor(max(1, (int) ($w * $r)), max(1, (int) ($h * $r)));
                imagealphablending($small, false);
                imagesavealpha($small, true);
                imagecopyresampled($small, $im, 0, 0, 0, 0, imagesx($small), imagesy($small), $w, $h);
                imagedestroy($im);
                $im = $small;
            }
            imagesavealpha($im, true);
            ob_start();
            imagepng($im, null, 6);
            $png = ob_get_clean();
            imagedestroy($im);

            return $png ?: null;
        }
        if (class_exists(\Imagick::class)) {
            try {
                $m = new \Imagick();
                $m->readImageBlob($data);
                $m->thumbnailImage(240, 240, true);
                $m->setImageFormat('png');

                return $m->getImageBlob() ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        return null;
    }

    public static function html(array $o): string
    {
        $a = $o['address'] ?? [];
        $place = implode('، ', array_filter([$a['country_name'] ?? null, $a['governorate'] ?? null, $a['city'] ?? null, $a['area'] ?? null]));
        $street = implode('، ', array_filter([
            ! empty($a['block']) ? 'قطعة '.$a['block'] : null, ! empty($a['street']) ? 'شارع '.$a['street'] : null,
            ! empty($a['avenue']) ? 'جادة '.$a['avenue'] : null, ! empty($a['building']) ? 'منزل '.$a['building'] : null,
        ]));
        $date = CarbonImmutable::parse($o['created_at'])->timezone(config('app.timezone') ?: 'Asia/Kuwait');
        $months = ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

        return view('invoice-pdf', [
            'o' => $o,
            'logo' => self::logo($o['store']['logo'] ?? null),
            'imgs' => array_map(fn ($i) => self::logo($i['image'] ?? null), is_array($o['items']) ? $o['items'] : collect($o['items'])->all()),
            'site' => rtrim(preg_replace('#^https?://#', '', (string) ($o['store']['url'] ?? '')), '/'),
            'date' => $date->day.' '.$months[$date->month].' '.$date->year,
            'time' => $date->format('h:i').' '.($date->hour < 12 ? 'ص' : 'م'),
            'ship' => array_values(array_filter([$place, $street])),
            'cod' => ($o['payment_method'] ?? '') === 'cod' && ($o['payment_status'] ?? '') !== 'paid',
            'kwd' => fn ($n) => number_format((float) $n, 3, '.', ',').' د.ك',
        ])->render();
    }

    /** مجلد مؤقت قابل للكتابة لـ mPDF (على بعض السيرفرات مجلد cache غير قابل للكتابة) */
    public static function tempDir(): string
    {
        foreach ([storage_path('framework/cache/mpdf'), storage_path('app/mpdf'), storage_path('framework/mpdf'), rtrim(sys_get_temp_dir(), '/').'/matjari-mpdf'] as $dir) {
            if ((is_dir($dir) || @mkdir($dir, 0775, true)) && is_writable($dir)) {
                return $dir;
            }
        }
        throw new \RuntimeException('لا يوجد مجلد مؤقت قابل للكتابة. اجعل مجلد matjari-app/storage قابلاً للكتابة (صلاحيات 755 والمالك www).');
    }

    /** فحص متطلبات السيرفر لإنشاء الفاتورة: [] إذا كان كل شيء سليماً */
    public static function problems(): array
    {
        $p = [];
        foreach (['mbstring', 'gd'] as $ext) {
            extension_loaded($ext) || $p[] = "إضافة PHP «{$ext}» غير مفعّلة (aaPanel ← App Store ← PHP 8.3 ← Settings ← Install extensions).";
        }
        if (extension_loaded('gd') && empty(gd_info()['WebP Support']) && ! class_exists(\Imagick::class)) {
            $p[] = 'إضافة gd بدون دعم WebP، فصور المنتجات (webp) لا تظهر في الفاتورة: فعّل إضافة imagick من aaPanel ← PHP 8.3 ← Install extensions.';
        }
        $off = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        foreach (['chmod', 'tempnam', 'rename', 'file_put_contents'] as $fn) {
            in_array($fn, $off, true) && $p[] = "الدالة {$fn} معطّلة في PHP (aaPanel ← PHP 8.3 ← Settings ← Disabled functions): احذفها من القائمة.";
        }
        is_file(resource_path('fonts/Tajawal-Regular.ttf')) || $p[] = 'ملف الخط resources/fonts/Tajawal-Regular.ttf غير موجود: ارفع ملفات التحديث كاملة.';
        class_exists(Mpdf::class) || $p[] = 'مكتبة mPDF غير موجودة في matjari-app/vendor: ارفع ملفات التحديث كاملة.';

        return $p;
    }

    /** يُنشئ الفاتورة؛ إن فشل بسبب الصور يعيد المحاولة بدونها */
    public static function render(array $order): string
    {
        try {
            return self::build($order, true);
        } catch (\Throwable $e) {
            report($e);

            return self::build($order, false);
        }
    }

    private static function build(array $order, bool $images): string
    {
        if (! $images) {
            $order['store']['logo'] = null;
            $order['items'] = collect($order['items'])->map(fn ($i) => ['image' => null] + $i)->all();
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => self::tempDir(),
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 14,
            'fontDir' => [resource_path('fonts')],
            'fontdata' => ['tajawal' => ['R' => 'Tajawal-Regular.ttf', 'B' => 'Tajawal-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75]],
            'default_font' => 'tajawal',
            'directionality' => 'rtl',
            'autoScriptToLang' => false, 'autoLangToFont' => false,
            'enableImports' => false,
        ]);
        $mpdf->SetTitle('فاتورة '.$order['number'].' — '.($order['store']['name'] ?? ''));
        $mpdf->SetAuthor((string) ($order['store']['name'] ?? ''));
        $mpdf->SetCreator((string) ($order['store']['name'] ?? ''));
        $mpdf->SetHTMLFooter('<div style="text-align:center;font-size:8pt;color:#8a8f98">'.e($order['store']['name'] ?? '').' · {PAGENO}/{nbpg}</div>');
        $mpdf->WriteHTML(self::html($order));

        return $mpdf->Output('', 'S');
    }
}
