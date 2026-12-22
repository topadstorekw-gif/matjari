<?php

namespace App\Services\Systempos;

use App\Services\InvoicePdf;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;

/**
 * «جرد المخزون» PDF من تبويب رأس المال في تقارير الشركة: A4 طولي أو عرضي، أسود فقط وجاهز للطباعة.
 * الأعمدة: المنتج، SKU، الكمية، سعر الشراء، سعر البيع، رأس المال (الكمية × سعر الشراء).
 * رأس المال الكامل في آخر الملف (آخر صفحة). نفس البضاعة اللي في reports/capital-products (كل خيار كميته > 0 بدون الخدمات).
 */
class StocktakePdf
{
    /** @return array<int, object> */
    public static function rows(string $kind = 'all', string $q = ''): array
    {
        $used = \App\Support\Has::column('products', 'is_used');
        $rows = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('v.stock_qty', '>', 0)->where('p.is_service', false)->whereRaw(\App\Services\External::ownLine('p'))
            ->when($used && $kind !== 'all', fn ($w) => $w->where('p.is_used', $kind === 'used'))
            ->when(! $used && $kind === 'used', fn ($w) => $w->whereRaw('1 = 0'))
            ->orderBy('p.name_ar')->orderBy('v.name_ar')->orderBy('v.id')->limit(5000)
            ->get(['p.name_ar as name', 'v.name_ar as variant', 'v.sku', 'v.stock_qty as qty', 'v.cost', 'v.price', ...($used ? ['p.is_used', 'p.used_ram'] : [])]);
        // نفس بحث الشاشة: الاسم + الخيار بدون حساسية للأحرف
        $t = mb_strtolower(trim($q));

        return $t === '' ? $rows->all() : $rows->filter(fn ($r) => str_contains(mb_strtolower($r->name.' '.($r->variant ?? '')), $t))->values()->all();
    }

    public static function render(string $orientation = 'portrait', string $kind = 'all', string $q = ''): string
    {
        $rows = self::rows($kind, $q);
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $m = fn ($v) => number_format((float) $v, 3);
        $store = app(\App\Services\Settings::class)->get('store')['name_ar'] ?? '';
        $now = now('Asia/Kuwait');

        $total = 0.0;
        $units = 0;
        $missing = 0;
        $body = '';
        foreach ($rows as $i => $r) {
            $qty = (int) $r->qty;
            $cap = $r->cost !== null ? $qty * (float) $r->cost : 0.0;
            $total += $cap;
            $units += $qty;
            $missing += $r->cost === null ? 1 : 0;
            $name = $e($r->name).($r->variant ? ' <span class="v">— '.$e($r->variant).'</span>' : '')
                .(! empty($r->is_used) ? ' <span class="v">· مستعمل'.(! empty($r->used_ram) ? ' · '.$e($r->used_ram) : '').'</span>' : '');
            $body .= '<tr><td class="c">'.($i + 1).'</td><td>'.$name.'</td><td class="n">'.$e($r->sku).'</td><td class="c">'.$qty.'</td>'
                .'<td class="n">'.($r->cost !== null ? $m($r->cost) : '—').'</td><td class="n">'.$m($r->price).'</td><td class="n b">'.$m($cap).'</td></tr>';
        }
        if ($body === '') {
            $body = '<tr><td colspan="7" class="c">لا توجد بضاعة متوفرة.</td></tr>';
        }

        $what = match ($kind) {
            'new' => 'المنتجات (بدون الأجهزة المستعملة)',
            'used' => 'الأجهزة المستعملة',
            default => 'كل المنتجات مع الأجهزة المستعملة',
        };
        $sub = $what.($q !== '' ? ' · بحث: '.$q : '');

        $css = '<style>
            body{font-family:tajawal;font-size:9.5pt;color:#000}
            h1{font-size:17pt;margin:0}
            .meta{font-size:9.5pt;margin:2pt 0 8pt}
            table.t{width:100%;border-collapse:collapse}
            table.t th,table.t td{border:0.6pt solid #000;padding:3.5pt 4pt;text-align:right;vertical-align:middle;color:#000}
            table.t th{font-weight:bold;border-bottom:1.4pt solid #000}
            td.n{direction:ltr;text-align:left;white-space:nowrap}
            td.c,th.c{text-align:center}
            td.b{font-weight:bold}
            .v{font-size:8.5pt}
            table.sum{width:60%;border-collapse:collapse;margin-top:12pt;page-break-inside:avoid}
            table.sum td{border:0.6pt solid #000;padding:5pt 7pt;color:#000}
            table.sum td.n{font-weight:bold}
            table.sum tr.all td{border:1.6pt solid #000;font-size:13pt;font-weight:bold}
            .note{font-size:8.5pt;margin-top:5pt}
        </style>';
        $html = $css
            .'<h1>جرد المخزون</h1>'
            .'<div class="meta">'.$e($store).' · '.$e($sub).' · <span dir="ltr">'.$e($now->format('Y-m-d H:i')).'</span></div>'
            .'<table class="t" repeat_header="1"><thead><tr>'
            .'<th class="c" width="5%">#</th><th>المنتج</th><th width="15%">SKU</th><th class="c" width="7%">الكمية</th>'
            .'<th width="11%">سعر الشراء</th><th width="11%">سعر البيع</th><th width="13%">رأس المال</th>'
            .'</tr></thead><tbody>'.$body.'</tbody></table>'
            .'<table class="sum">'
            .'<tr><td>عدد الأصناف</td><td class="n">'.count($rows).'</td></tr>'
            .'<tr><td>عدد القطع</td><td class="n">'.$units.'</td></tr>'
            .'<tr class="all"><td>رأس المال الكامل</td><td class="n">'.$m($total).' د.ك</td></tr>'
            .'</table>'
            .'<div class="note">رأس المال = الكمية × سعر الشراء · الأسعار بالدينار الكويتي'.($missing ? ' · '.$missing.' صنف بدون سعر شراء (محسوب صفر)' : '').'</div>';

        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => $orientation === 'landscape' ? 'A4-L' : 'A4', 'tempDir' => InvoicePdf::tempDir(),
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 14, 'margin_footer' => 6,
            'fontDir' => [resource_path('fonts')],
            'fontdata' => ['tajawal' => ['R' => 'Tajawal-Regular.ttf', 'B' => 'Tajawal-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75]],
            'default_font' => 'tajawal', 'directionality' => 'rtl', 'autoScriptToLang' => false, 'autoLangToFont' => false,
            'enableImports' => false,
        ]);
        $mpdf->SetTitle('جرد المخزون — '.$store);
        $mpdf->SetAuthor((string) $store);
        $mpdf->SetHTMLFooter('<div style="font-size:8pt;color:#000;border-top:0.6pt solid #000;padding-top:3pt;text-align:center">'
            .'جرد المخزون · <span dir="ltr">'.$e($now->format('Y-m-d')).'</span> · صفحة {PAGENO} من {nbpg}</div>');
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }
}
