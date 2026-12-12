<?php

namespace App\Services\Systempos;

use App\Services\InvoicePdf;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

/** تصدير التقارير (128): Excel (CSV بترميز UTF-8 يفتحه Excel بالعربي) و PDF (mPDF بخط Tajawal) */
class Export
{
    /** @param array<int, array<int, mixed>> $rows */
    public static function csv(string $name, array $head, array $rows): Response
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");   // BOM حتى يقرأ Excel العربي صحيحاً
        fputcsv($out, $head);
        foreach ($rows as $r) {
            fputcsv($out, array_map(fn ($v) => is_bool($v) ? ($v ? 'نعم' : 'لا') : $v, $r));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @param  array<string, string>  $summary  عنوان ← قيمة (فوق الجدول)
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function pdf(string $name, string $title, array $head, array $rows, array $summary = [], string $sub = '', bool $landscape = false): Response
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $store = app(\App\Services\Settings::class)->get('store')['name_ar'] ?? '';
        $html = '<style>body{font-family:tajawal;font-size:10pt;color:#111}h1{font-size:15pt;margin:0 0 2pt}.sub{color:#666;font-size:9pt;margin-bottom:8pt}
            table{width:100%;border-collapse:collapse}th{background:#f1f3f5;font-weight:bold}th,td{border:1px solid #d9dde3;padding:4pt 5pt;text-align:right}
            .sum td{border:none;padding:2pt 6pt}.sum b{font-size:11pt}td.n{direction:ltr;text-align:left}</style>';
        $html .= '<h1>'.$e($title).'</h1><div class="sub">'.$e($store).($sub ? ' · '.$e($sub) : '').' · '.now('Asia/Kuwait')->format('Y-m-d H:i').'</div>';
        if ($summary) {
            $html .= '<table class="sum" style="margin-bottom:8pt">';
            foreach (array_chunk($summary, 3, true) as $chunk) {
                $html .= '<tr>';
                foreach ($chunk as $k => $v) {
                    $html .= '<td>'.$e($k).': <b>'.$e($v).'</b></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</table>';
        }
        if ($head) {
            $html .= '<table><thead><tr>'.implode('', array_map(fn ($h) => '<th>'.$e($h).'</th>', $head)).'</tr></thead><tbody>';
            foreach ($rows as $r) {
                $html .= '<tr>'.implode('', array_map(fn ($v) => '<td'.(is_numeric($v) ? ' class="n"' : '').'>'.$e(is_bool($v) ? ($v ? 'نعم' : 'لا') : $v).'</td>', $r)).'</tr>';
            }
            $html .= '</tbody></table>';
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => $landscape ? 'A4-L' : 'A4', 'tempDir' => InvoicePdf::tempDir(),
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 12,
            'fontDir' => [resource_path('fonts')],
            'fontdata' => ['tajawal' => ['R' => 'Tajawal-Regular.ttf', 'B' => 'Tajawal-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75]],
            'default_font' => 'tajawal', 'directionality' => 'rtl', 'autoScriptToLang' => false, 'autoLangToFont' => false,
        ]);
        $mpdf->SetTitle($title);
        $mpdf->SetHTMLFooter('<div style="text-align:center;font-size:8pt;color:#8a8f98">{PAGENO}/{nbpg}</div>');
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** يصدّر بالصيغة المطلوبة (?format=csv|pdf) */
    public static function as(string $format, string $name, string $title, array $head, array $rows, array $summary = [], string $sub = ''): Response
    {
        return $format === 'pdf' ? self::pdf($name, $title, $head, $rows, $summary, $sub, count($head) > 7) : self::csv($name, $head, $rows);
    }
}
