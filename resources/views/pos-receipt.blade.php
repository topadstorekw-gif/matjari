@php
    /** إيصال نقطة البيع (77–82): حراري 80/58 ملم أو A4، عربي/إنجليزي/الاثنين، QR لرابط الإيصال. نفس القالب للطباعة والرابط العام و PDF */
    $r = $store['receipt'];
    $lang = $lang ?? ($r['lang'] === 'both' ? 'both' : ($sale['lang'] ?: $r['lang']));
    $paper = $paper ?? $r['paper'];
    $L = [
        'invoice' => ['فاتورة', 'Invoice'], 'date' => ['التاريخ', 'Date'], 'cashier' => ['الكاشير', 'Cashier'], 'customer' => ['العميل', 'Customer'], 'address' => ['عنوان التوصيل', 'Delivery address'],
        'item' => ['الصنف', 'Item'], 'qty' => ['الكمية', 'Qty'], 'price' => ['السعر', 'Price'], 'total' => ['المجموع', 'Total'],
        'subtotal' => ['المجموع الفرعي', 'Subtotal'], 'discount' => ['الخصم', 'Discount'], 'rounding' => ['التقريب', 'Rounding'], 'grand' => ['الإجمالي', 'Grand total'],
        'paid' => ['المدفوع', 'Paid'], 'change' => ['الباقي للعميل', 'Change'], 'due' => ['المتبقي على العميل', 'Balance due'], 'method' => ['طريقة الدفع', 'Payment method'], 'pay_type' => ['نوع الدفع', 'Payment type'], 'unpaid' => ['لم يُدفع', 'Not paid'], 'status' => ['الحالة', 'Status'], 'paid_s' => ['مدفوعة', 'Paid'], 'due_s' => ['غير مدفوعة', 'Unpaid'], 'part_s' => ['مدفوعة جزئياً', 'Partially paid'], 'tendered' => ['المستلم', 'Tendered'],
        'void' => ['فاتورة ملغاة', 'VOID'], 'note' => ['ملاحظة', 'Note'], 'kwd' => ['د.ك', 'KWD'], 'tax' => ['الرقم الضريبي', 'Tax No.'],
        'quote' => ['عرض سعر', 'Quotation'], 'deposit' => ['عربون', 'Deposit'], 'refund' => ['مرتجع', 'Refund'], 'scan' => ['امسح لعرض الفاتورة', 'Scan to view invoice'],
        'debt' => ['تحصيل آجل', 'Debt payment'], 'reserve' => ['حجز', 'Reservation'], 'special' => ['طلب خاص', 'Special order'], 'later' => ['استلام لاحقاً', 'Pick up later'],
        'delivery' => ['توصيل', 'Delivery'], 'warranty' => ['الكفالة', 'Warranty'], 'serial' => ['IMEI / سيريال', 'IMEI / S/N'], 'w_from' => ['بداية الكفالة', 'Warranty start'], 'w_to' => ['نهاية الكفالة', 'Warranty end'],
        'months' => ['شهر', 'months'],
    ];
    $methods = ['cash' => ['كاش', 'Cash'], 'knet' => ['كي نت', 'KNET'], 'card' => ['بطاقة', 'Card'], 'bank' => ['تحويل', 'Bank'], 'link' => ['رابط دفع', 'Pay link'], 'credit' => ['آجل', 'Credit'], 'cod' => ['عند الاستلام', 'Cash on delivery']];
    // نوع الدفع: عند الاستلام / آجل (من سطر cod أو credit) — والدفعات الحقيقية فقط في القائمة
    $hasCod = collect($sale['payments'])->contains(fn ($p) => $p['method'] === 'cod');
    $payType = $hasCod ? 'cod' : ($sale['due'] > 0.0005 ? 'credit' : null);
    $pays = array_values(array_filter($sale['payments'], fn ($p) => ! in_array($p['method'], ['credit', 'cod'], true)));
    $t = function ($k) use ($L, $lang) { $v = $L[$k] ?? [$k, $k]; return $lang === 'en' ? $v[1] : ($lang === 'both' ? $v[0].' / '.$v[1] : $v[0]); };
    $m = fn ($v) => number_format((float) $v, 3);
    $mname = function ($k) use ($methods, $lang) { $v = $methods[$k] ?? [$k, $k]; return $lang === 'en' ? $v[1] : ($lang === 'both' ? $v[0].' / '.$v[1] : $v[0]); };
    $dir = $lang === 'en' ? 'ltr' : 'rtl';
    $title = $sale['kind'] === 'quote' ? $t('quote') : $t('invoice');
    $txt = fn ($ar, $en) => $lang === 'en' ? ($en ?: $ar) : ($lang === 'both' && $en ? $ar.'<br>'.$en : $ar);
    $width = $paper === '58' ? '48mm' : ($paper === 'a4' ? '180mm' : '72mm');
    $at = \Carbon\Carbon::parse($sale['completed_at'] ?? $sale['created_at'])->tz('Asia/Kuwait')->format('Y-m-d H:i');
@endphp
<!DOCTYPE html>
<html lang="{{ $lang === 'en' ? 'en' : 'ar' }}" dir="{{ $dir }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $title }} {{ $sale['number'] }} | {{ $store['name'] }}</title>
<style>
  @if (empty($pdf))@page { size: {{ $paper === 'a4' ? 'A4' : ($paper === '58' ? '58mm auto' : '80mm auto') }}; margin: {{ $paper === 'a4' ? '12mm' : '3mm 4mm' }}; }@endif
  * { box-sizing: border-box; }
  body { margin: 0; font-family: Tajawal, "Segoe UI", Tahoma, Arial, sans-serif; color: #000; background: #f2f3f5; font-size: {{ $paper === '58' ? '11px' : '12.5px' }}; line-height: 1.45; }
  .rc { width: {{ $width }}; max-width: 100%; margin: 12px auto; background: #fff; padding: 12px 10px; }
  .c { text-align: center; }
  .logo { max-width: 46%; max-height: 64px; display: block; margin: 0 auto 6px; }
  h1 { font-size: 1.35em; margin: 2px 0; }
  .muted { color: #333; font-size: .92em; }
  hr { border: 0; border-top: 1px dashed #000; margin: 8px 0; }
  table { width: 100%; border-collapse: collapse; }
  td, th { padding: 2px 0; vertical-align: top; text-align: start; }
  th { font-weight: 700; border-bottom: 1px solid #000; font-size: .9em; }
  .n { text-align: end; white-space: nowrap; direction: ltr; unicode-bidi: plaintext; }
  .it small { display: block; color: #333; }
  .tot { width: 100%; }
  .tot td { padding: 1px 0; }
  .tot td.n { text-align: {{ $dir === 'rtl' ? 'left' : 'right' }}; }
  .grand td { font-size: 1.3em; font-weight: 800; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 4px 0; }
  .void { border: 3px solid #c00; color: #c00; font-weight: 800; font-size: 1.4em; padding: 4px; margin: 6px 0; transform: rotate(-4deg); text-align: center; }
  .qr { width: 110px; margin: 6px auto 0; } .qr svg { width: 100%; height: auto; display: block; }
  .qr svg rect, .qr svg path { fill: #000; }
  .meta td:first-child { color: #333; width: 42%; }
  .bar { position: sticky; bottom: 0; display: flex; gap: 8px; justify-content: center; padding: 10px; background: #fff; border-top: 1px solid #ddd; }
  .bar a, .bar button { font: inherit; padding: 10px 16px; border-radius: 10px; border: 1px solid #131921; background: #131921; color: #fff; text-decoration: none; cursor: pointer; }
  .bar .o { background: #fff; color: #131921; }
  @media print { body { background: #fff; } .rc { margin: 0; padding: 0; width: auto; } .bar { display: none; } }
  {{-- إذا الطابعة تجاهلت مقاس الورق (مثلاً A4 أو Letter من إعدادات الطابعة): الإيصال يبقى بعرضه من الطرف الأيسر حيث تطبع الطابعة الحرارية --}}
  {{-- عرض الطباعة أقل من مساحة الطباعة الفعلية للطابعة الحرارية (72 ملم لورق 80، 48 لورق 58) مع الهامش، وكل النصوص أسود كامل (الرمادي يطلع منقّط وباهت) --}}
  @if (empty($pdf) && $paper !== 'a4')@media print { .rc { width: {{ $paper === '58' ? '44mm' : '66mm' }}; max-width: 100%; margin: 0 auto 0 0; } .rc, .rc * { color: #000 !important; } .rc th.n, .rc td.n { padding-inline-start: 6px; } }@endif
</style>
</head>
<body>
<div class="rc">
  <div class="c">
    <h1>{!! $txt(e($store['name']), e($store['name_en'])) !!}</h1>
    @if ($r['header_ar'] || $r['header_en'])<div class="muted">{!! $txt(nl2br(e($r['header_ar'])), nl2br(e($r['header_en']))) !!}</div>@endif
    @if ($r['address_ar'] || $r['address_en'])<div class="muted">{!! $txt(e($r['address_ar']), e($r['address_en'])) !!}</div>@endif
    @if ($store['phone'])<div class="muted" dir="ltr">{{ $store['phone'] }}</div>@endif
    @if ($r['tax_no'])<div class="muted">{{ $t('tax') }}: {{ $r['tax_no'] }}</div>@endif
  </div>
  <hr>
  <div class="c"><b style="font-size:1.15em">{{ $title }}@if($sale['kind'] !== 'sale' && $sale['kind'] !== 'quote') — {{ $t($sale['kind']) }}@endif</b></div>
  @if ($sale['status'] === 'void')<div class="void">{{ $t('void') }}</div>@endif
  <table class="meta">
    <tr><td>{{ $t('invoice') }}</td><td class="n"><b>{{ $sale['number'] ?: '#'.$sale['id'] }}</b></td></tr>
    <tr><td>{{ $t('date') }}</td><td class="n">{{ $at }}</td></tr>
    @if ($r['show_cashier'] && $sale['cashier'])<tr><td>{{ $t('cashier') }}</td><td class="n">{{ $sale['cashier'] }}</td></tr>@endif
    @if ($r['show_customer'] && $sale['customer'])<tr><td>{{ $t('customer') }}</td><td class="n">{{ $sale['customer']['name'] ?? '' }} @if(!empty($sale['customer']['phone']))<span dir="ltr">{{ '+'.$sale['customer']['phone'] }}</span>@endif</td></tr>
    @if (!empty($sale['customer']['address']))<tr><td>{{ $t('address') }}</td><td class="n" style="white-space:normal">{{ $sale['customer']['address'] }}</td></tr>@endif @endif
  </table>
  <hr>
  <table>
    <thead><tr><th>{{ $t('item') }}</th><th class="n">{{ $t('qty') }}</th><th class="n">{{ $t('total') }}</th></tr></thead>
    <tbody>
    @foreach ($sale['items'] as $i)
      <tr class="it">
        <td>{{ $i['name'] }}@if($i['variant']) — {{ $i['variant'] }}@endif
          <small dir="ltr" style="text-align:{{ $dir === 'rtl' ? 'right' : 'left' }}">{{ $i['qty'] }} × {{ $m($i['unit_price']) }}@if($i['unit_price'] < $i['list_price']) <s>{{ $m($i['list_price']) }}</s>@endif @if($i['discount'] > 0) − {{ $m($i['discount']) }}@endif</small>
          @if (!empty($i['serials']))<small>{{ $t('serial') }}: <span dir="ltr">{{ implode('، ', $i['serials']) }}</span></small>@endif
          @if (!empty($i['warranty_until']))
            <small>🛡 {{ $t('warranty') }}: @if($i['warranty_months']){{ $i['warranty_months'] }} {{ $t('months') }}@endif</small>
            <small>{{ $t('w_from') }}: <span dir="ltr">{{ $i['warranty_start'] }}</span></small>
            <small>{{ $t('w_to') }}: <span dir="ltr">{{ $i['warranty_until'] }}</span></small>
          @endif
          @if ($i['returned_qty'] > 0)<small>{{ $t('refund') }}: {{ $i['returned_qty'] }}</small>@endif
        </td>
        <td class="n">{{ $i['qty'] }}</td>
        <td class="n">{{ $m($i['line_total']) }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  <hr>
  <table class="tot">
    @if ($sale['discount'] > 0 || $sale['rounding'] != 0 || ($sale['delivery_fee'] ?? 0) > 0)<tr><td>{{ $t('subtotal') }}</td><td class="n">{{ $m($sale['subtotal']) }}</td></tr>@endif
    @if ($sale['discount'] > 0)<tr><td>{{ $t('discount') }}</td><td class="n">− {{ $m($sale['discount']) }}</td></tr>@endif
    @if ($sale['rounding'] != 0)<tr><td>{{ $t('rounding') }}</td><td class="n">{{ $m($sale['rounding']) }}</td></tr>@endif
    @if (($sale['delivery_fee'] ?? 0) > 0)<tr><td>{{ $t('delivery') }}</td><td class="n">{{ $m($sale['delivery_fee']) }}</td></tr>@endif
    <tr class="grand"><td>{{ $t('grand') }}</td><td class="n">{{ $m($sale['total']) }} {{ $t('kwd') }}</td></tr>
    <tr><td colspan="2" style="padding-top:5px"><b>{{ $t('method') }}</b></td></tr>
    @forelse ($pays as $p)
      <tr><td>&nbsp;· {{ $mname($p['method']) }}@if($p['kind'] === 'deposit') ({{ $t('deposit') }})@elseif($p['kind'] === 'debt') ({{ $t('debt') }})@elseif($p['kind'] === 'refund') ({{ $t('refund') }})@endif</td><td class="n">{{ $m($p['amount']) }}</td></tr>
    @empty
      <tr><td>&nbsp;· {{ $t('unpaid') }}</td><td class="n">0.000</td></tr>
    @endforelse
    @if ($payType)<tr><td>{{ $t('pay_type') }}</td><td class="n"><b>{{ $mname($payType) }}</b></td></tr>@endif
    <tr><td><b>{{ $t('paid') }}</b></td><td class="n"><b>{{ $m($sale['paid']) }}</b></td></tr>
    @if ($sale['change'] > 0)<tr><td>{{ $t('change') }}</td><td class="n">{{ $m($sale['change']) }}</td></tr>@endif
    <tr><td><b>{{ $t('due') }}</b></td><td class="n"><b>{{ $m($sale['due']) }}</b></td></tr>
    @if ($sale['status'] !== 'void')<tr><td>{{ $t('status') }}</td><td class="n"><b>{{ $t($sale['due'] > 0.0005 ? ($sale['paid'] > 0.0005 ? 'part_s' : 'due_s') : 'paid_s') }}</b></td></tr>@endif
  </table>
  @if ($sale['note'])<hr><div>{{ $t('note') }}: {{ $sale['note'] }}</div>@endif
  @if ($r['policy_ar'] || $r['policy_en'])<hr><div class="muted" style="font-size:.85em">{!! $txt(nl2br(e($r['policy_ar'])), nl2br(e($r['policy_en']))) !!}</div>@endif
  <hr>
  <div class="c">
    @if ($r['footer_ar'] || $r['footer_en'])<div><b>{!! $txt(e($r['footer_ar']), e($r['footer_en'])) !!}</b></div>@endif
    @if ($r['show_qr'] && !empty($qr))<div class="qr">{!! $qr !!}</div><div class="muted" style="font-size:.8em">{{ $t('scan') }}</div>@endif
  </div>
</div>
@if (empty($pdf))
<div class="bar">
  <button type="button" onclick="window.print()">{{ $lang === 'en' ? 'Print' : 'طباعة' }}</button>
  @if (!empty($pdfUrl))<a class="o" href="{{ $pdfUrl }}">PDF</a>@endif
</div>
@if (!empty($autoPrint))
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
@endif
@endif
</body>
</html>
