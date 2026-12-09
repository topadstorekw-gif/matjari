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

    /** الشعار كملف محلي (لا يجلب mPDF روابط خارجية) */
    private static function logo(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $path = public_path(ltrim((string) parse_url($url, PHP_URL_PATH), '/'));
        $real = realpath($path);
        $root = realpath(public_path());
        if (! $real || ! $root || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR) || ! is_file($real)) {
            return null;
        }
        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        if ($ext === 'webp' && function_exists('imagecreatefromwebp')) {   // mPDF لا يدعم webp: تحويل إلى PNG
            $im = @imagecreatefromwebp($real);
            if (! $im) {
                return null;
            }
            imagesavealpha($im, true);
            ob_start();
            imagepng($im);
            $png = ob_get_clean();
            imagedestroy($im);

            return 'data:image/png;base64,'.base64_encode($png);
        }

        return in_array($ext, ['png', 'jpg', 'jpeg', 'gif'], true) ? $real : null;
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
