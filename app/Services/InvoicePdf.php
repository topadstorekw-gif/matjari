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

    public static function render(array $order): string
    {
        $tmp = storage_path('framework/cache/mpdf');
        is_dir($tmp) || @mkdir($tmp, 0775, true);
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $tmp,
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
