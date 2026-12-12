<?php

namespace App\Http\Controllers\Systempos;

use App\Http\Controllers\Controller;
use App\Services\InvoicePdf;
use App\Services\Settings;
use App\Services\Systempos\Inventory;
use App\Services\Systempos\Qr;
use App\Services\Systempos\Sales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * الإيصال (77–82): رابط عام سري /r/{key} (من رمز QR على الإيصال أو رسالة واتساب) + PDF.
 * نفس القالب resources/views/pos-receipt.blade.php للطباعة الحرارية 80/58 ملم و A4.
 */
class ReceiptController extends Controller
{
    private function sale(string $key): array
    {
        Inventory::complete() || abort(404);
        $id = DB::table('pos_sales')->where('receipt_key', $key)->value('id') ?? abort(404);

        return Sales::present((int) $id);
    }

    public static function html(array $sale, array $opt = []): string
    {
        $store = Sales::receiptStore();
        if (! empty($opt['pdf'])) {
            $st = app(Settings::class)->get('store');
            $p = $st['logo'] ?? null;
            $store['logo'] = $p && is_file(public_path(ltrim($p, '/'))) && ! str_ends_with($p, '.webp') ? public_path(ltrim($p, '/')) : null;
        }
        $qr = $sale['receipt_url'] && $store['receipt']['show_qr']
            ? (! empty($opt['pdf']) ? '<img src="'.Qr::dataUri($sale['receipt_url']).'" style="width:28mm;height:28mm" alt="">' : Qr::svg($sale['receipt_url'])) : null;

        $paper = in_array($opt['paper'] ?? null, ['80', '58', 'a4'], true) ? $opt['paper'] : null;
        // A4 = فاتورة كاملة بتصميم مستقل؛ 80/58 = الإيصال الحراري
        $isA4 = ($paper ?? $store['receipt']['paper']) === 'a4';

        return view($isA4 ? 'pos-invoice-a4' : 'pos-receipt', [
            'sale' => $sale, 'store' => $store, 'qr' => $qr,
            'lang' => in_array($opt['lang'] ?? null, ['ar', 'en', 'both'], true) ? $opt['lang'] : null,
            'paper' => $paper,
            'pdf' => ! empty($opt['pdf']), 'autoPrint' => ! empty($opt['print']), 'pdfUrl' => $opt['pdfUrl'] ?? null,
        ])->render();
    }

    /** GET /r/{key}?print=1&paper=80|58|a4&lang=ar|en|both */
    public function show(Request $request, string $key): Response
    {
        $sale = $this->sale($key);

        return response(self::html($sale, ['print' => $request->boolean('print'), 'paper' => $request->query('paper'), 'lang' => $request->query('lang'),
            'pdfUrl' => url('/r/'.$key.'/pdf').(in_array($request->query('paper'), ['80', '58', 'a4'], true) ? '?paper='.$request->query('paper') : '')]), 200, ['Content-Type' => 'text/html; charset=UTF-8', 'X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store']);
    }

    /** GET /r/{key}/pdf */
    public function pdf(Request $request, string $key): Response
    {
        $sale = $this->sale($key);

        return response(self::pdfBytes($sale, $request->query('lang'), $request->query('paper')), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.($sale['number'] ?: 'receipt').'.pdf"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** PDF الفاتورة: $paper = a4 (فاتورة كاملة) أو 80 (إيصال حراري — الافتراضي) */
    public static function pdfBytes(array $sale, ?string $lang = null, ?string $paper = null): string
    {
        $a4 = $paper === 'a4';
        $html = self::html($sale, ['pdf' => true, 'paper' => $a4 ? 'a4' : '80', 'lang' => $lang]);
        $height = 150 + count($sale['items']) * 12 + count($sale['payments']) * 6;
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => $a4 ? 'A4' : [80, min(1000, $height)], 'tempDir' => InvoicePdf::tempDir(),
            'margin_left' => $a4 ? 0 : 4, 'margin_right' => $a4 ? 0 : 4, 'margin_top' => $a4 ? 0 : 4, 'margin_bottom' => $a4 ? 6 : 4,
            'fontDir' => [resource_path('fonts')],
            'fontdata' => ['tajawal' => ['R' => 'Tajawal-Regular.ttf', 'B' => 'Tajawal-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75]],
            'default_font' => 'tajawal', 'directionality' => ($lang ?? $sale['lang']) === 'en' ? 'ltr' : 'rtl', 'autoScriptToLang' => false, 'autoLangToFont' => false,
        ]);
        $mpdf->SetTitle(($sale['number'] ?: 'receipt'));
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }
}
