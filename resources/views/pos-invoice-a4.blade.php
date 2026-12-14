@php
    /**
     * فاتورة نقطة البيع بحجم A4 (تصميم مستقل عن الإيصال الحراري) — للطباعة والرابط العام /r/{key}?paper=a4 و PDF.
     * CSS بسيط بالجداول حتى يعمل في المتصفح و mPDF بنفس الشكل.
     */
    $r = $store['receipt'];
    $lang = $lang ?? ($r['lang'] === 'both' ? 'both' : ($sale['lang'] ?: $r['lang']));
    $en = $lang === 'en';
    $L = [
        'invoice' => ['فاتورة', 'INVOICE'], 'no' => ['رقم الفاتورة', 'Invoice No.'], 'date' => ['التاريخ', 'Date'], 'cashier' => ['الكاشير', 'Cashier'],
        'bill_to' => ['فاتورة إلى', 'Bill to'], 'phone' => ['الجوال', 'Phone'], 'address' => ['عنوان التوصيل', 'Delivery address'], 'cash_customer' => ['عميل نقدي', 'Walk-in customer'],
        'status' => ['حالة الدفع', 'Payment status'], 'paid_s' => ['مدفوعة', 'PAID'], 'due_s' => ['غير مدفوعة', 'UNPAID'], 'part_s' => ['مدفوعة جزئياً', 'PARTIALLY PAID'], 'void_s' => ['ملغاة', 'VOID'],
        'item' => ['المنتج', 'Item'], 'qty' => ['الكمية', 'Qty'], 'price' => ['سعر الوحدة', 'Unit price'], 'disc' => ['الخصم', 'Discount'], 'total' => ['المجموع', 'Amount'],
        'subtotal' => ['المجموع الفرعي', 'Subtotal'], 'discount' => ['خصم الفاتورة', 'Discount'], 'rounding' => ['التقريب', 'Rounding'], 'delivery' => ['التوصيل', 'Delivery'], 'grand' => ['الإجمالي', 'Total'],
        'payments' => ['المدفوعات', 'Payments'], 'change' => ['الباقي للعميل', 'Change'], 'due' => ['المتبقي على العميل', 'Balance due'], 'paid' => ['المدفوع', 'Amount paid'], 'pay_type' => ['نوع الدفع', 'Payment type'], 'unpaid' => ['لم يُدفع شيء بعد', 'Nothing paid yet'], 'kwd' => ['د.ك', 'KWD'],
        'note' => ['ملاحظات', 'Notes'], 'terms' => ['الشروط والسياسة', 'Terms & policy'], 'serial' => ['IMEI / سيريال', 'IMEI / S/N'], 'warranty' => ['الكفالة', 'Warranty'],
        'months' => ['شهر', 'months'], 'from' => ['من', 'from'], 'to' => ['إلى', 'to'], 'refund' => ['مرتجع', 'Returned'], 'scan' => ['امسح لعرض الفاتورة', 'Scan to view'],
        'thanks' => ['شكراً لتعاملكم معنا', 'Thank you for your business'], 'tax' => ['الرقم الضريبي', 'Tax No.'],
    ];
    $methods = ['cash' => ['كاش', 'Cash'], 'knet' => ['كي نت', 'KNET'], 'card' => ['بطاقة', 'Card'], 'bank' => ['تحويل بنكي', 'Bank transfer'], 'link' => ['رابط دفع', 'Pay link'],
        'credit' => ['آجل', 'Credit'], 'cod' => ['عند الاستلام', 'Cash on delivery']];
    $t = fn ($k) => ($v = $L[$k] ?? [$k, $k]) ? ($en ? $v[1] : ($lang === 'both' ? $v[0].' / '.$v[1] : $v[0])) : $k;
    $mname = fn ($k) => ($v = $methods[$k] ?? [$k, $k]) ? ($en ? $v[1] : $v[0]) : $k;
    $m = fn ($v) => number_format((float) $v, 3);
    $dir = $en ? 'ltr' : 'rtl';
    $start = $en ? 'left' : 'right';
    $end = $en ? 'right' : 'left';
    $at = \Carbon\Carbon::parse($sale['completed_at'] ?? $sale['created_at'])->tz('Asia/Kuwait')->format('Y-m-d  H:i');
    $name = $en && $store['name_en'] ? $store['name_en'] : $store['name'];
    $cust = $sale['customer'] ?? null;
    [$stKey, $stColor, $stBg] = $sale['status'] === 'void' ? ['void_s', '#b91c1c', '#fee2e2']
        : ($sale['due'] > 0.0005 ? ($sale['paid'] > 0.0005 ? ['part_s', '#b45309', '#fef3c7'] : ['due_s', '#b91c1c', '#fee2e2']) : ['paid_s', '#047857', '#d1fae5']);
    $pays = array_values(array_filter($sale['payments'], fn ($p) => ! in_array($p['method'], ['credit', 'cod'], true)));
    $hasCod = collect($sale['payments'])->contains(fn ($p) => $p['method'] === 'cod');
    $payType = $hasCod ? 'cod' : ($sale['due'] > 0.0005 ? 'credit' : null);
    $isPdf = ! empty($pdf);
@endphp
<!DOCTYPE html>
<html lang="{{ $en ? 'en' : 'ar' }}" dir="{{ $dir }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $t('invoice') }} {{ $sale['number'] }} | {{ $name }}</title>
<style>
  @if (! $isPdf)@page { size: A4; margin: 10mm; }@endif
  * { box-sizing: border-box; }
  body { margin: 0; font-family: tajawal, Tajawal, "Segoe UI", Tahoma, Arial, sans-serif; color: #1f2937; background: #eef1f5; font-size: 12.5px; line-height: 1.5; }
  .page { width: 190mm; max-width: 100%; margin: 14px auto; background: #fff; padding: 0; @if(! $isPdf) box-shadow: 0 6px 30px rgba(15,23,42,.08); border-radius: 6px; overflow: hidden; @endif }
  .in { padding: 8mm 9mm; }
  table { width: 100%; border-collapse: collapse; }
  td, th { vertical-align: top; text-align: {{ $start }}; }
  .head { background: #131921; color: #fff; }
  .head td { padding: 7mm 9mm; vertical-align: middle; background: #131921; color: #fff; }
  .logo { max-height: 58px; max-width: 150px; background: #fff; border-radius: 8px; padding: 4px; }
  .sname { font-size: 20px; font-weight: bold; color: #fff; }
  .sinfo { color: #cbd5e1; font-size: 11px; }
  .ttl { font-size: 26px; font-weight: bold; color: #febd69; letter-spacing: 1px; text-align: {{ $end }}; }
  .ttl-n { text-align: {{ $end }}; color: #e2e8f0; font-size: 12px; }
  .stripe { height: 4px; background: #febd69; }
  .boxes td.bx { width: 50%; padding: 0; }
  .card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px 12px; }
  .lbl { color: #6b7280; font-size: 10.5px; font-weight: bold; text-transform: uppercase; }
  .big { font-size: 15px; font-weight: bold; color: #111827; }
  .kv td { padding: 2px 0; font-size: 12px; }
  .kv td.k { color: #6b7280; width: 38%; }
  .ltr { direction: ltr; unicode-bidi: embed; }
  .pill { display: inline-block; padding: 3px 12px; border-radius: 20px; font-weight: bold; font-size: 11.5px; color: {{ $stColor }}; background: {{ $stBg }}; }
  .items { margin-top: 6mm; }
  .items th { background: #f3f4f6; color: #374151; font-size: 11px; padding: 8px 8px; border-bottom: 2px solid #131921; }
  .items td { padding: 8px 8px; border-bottom: 1px solid #eef0f3; }
  .items tr.alt td { background: #fafbfc; }
  .items .num { text-align: center; color: #9ca3af; width: 7mm; }
  .items .n { text-align: {{ $end }}; white-space: nowrap; direction: ltr; }
  .items .c { text-align: center; white-space: nowrap; }
  .pn { font-weight: bold; color: #111827; font-size: 12.5px; }
  .pv { color: #6b7280; font-size: 11px; }
  .sn { margin-top: 3px; font-size: 10.5px; color: #374151; }
  .wr { margin-top: 3px; font-size: 10.5px; color: #047857; background: #ecfdf5; border-radius: 4px; padding: 2px 6px; display: inline-block; }
  .wr .ltr { white-space: nowrap; }
  .old { color: #9ca3af; text-decoration: line-through; font-size: 10.5px; }
  .tot td { padding: 4px 0; font-size: 12.5px; }
  .tot td.v { text-align: {{ $end }}; direction: ltr; white-space: nowrap; }
  .tot tr.g td { background: #131921; color: #fff; font-size: 16px; font-weight: bold; padding: 9px 10px; }
  .tot tr.g td.v { color: #febd69; }
  .tot tr.due td { color: #b91c1c; font-weight: bold; }
  .muted { color: #6b7280; }
  .note { margin-top: 5mm; border-{{ $start }}: 3px solid #febd69; background: #fffbeb; padding: 8px 12px; border-radius: 4px; font-size: 11.5px; }
  .foot { margin-top: 6mm; border-top: 1px solid #e5e7eb; padding-top: 4mm; }
  .qr { width: 26mm; }
  .qr svg, .qr img { width: 26mm; height: 26mm; display: block; }
  .qr svg rect, .qr svg path { fill: #000; }
  .thanks { font-size: 15px; font-weight: bold; color: #131921; }
  .void { color: #b91c1c; border: 3px solid #b91c1c; font-size: 26px; font-weight: bold; text-align: center; padding: 6px; margin-bottom: 5mm; border-radius: 6px; }
  .bar { position: sticky; bottom: 0; display: flex; gap: 8px; justify-content: center; padding: 10px; background: #fff; border-top: 1px solid #ddd; }
  .bar a, .bar button { font: inherit; padding: 10px 18px; border-radius: 10px; border: 1px solid #131921; background: #131921; color: #fff; text-decoration: none; cursor: pointer; }
  .bar .o { background: #fff; color: #131921; }
  @media print { body { background: #fff; } .page { margin: 0; width: auto; box-shadow: none; border-radius: 0; } .bar { display: none; }
    .head, .tot tr.g td, .items th, .pill, .wr, .note, .stripe { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
</style>
</head>
<body>
<div class="page">
  <table class="head"><tr>
    @if ($r['show_logo'] && $store['logo'])<td style="width:22mm;padding-{{ $end }}:0"><img class="logo" src="{{ $store['logo'] }}" height="56" alt=""></td>@endif
    <td>
      <div class="sname">{{ $name }}</div>
      @if ($r['address_ar'] || $r['address_en'])<div class="sinfo">{{ $en && $r['address_en'] ? $r['address_en'] : $r['address_ar'] }}</div>@endif
      @if ($store['phone'])<div class="sinfo ltr">{{ $store['phone'] }}</div>@endif
      @if ($r['tax_no'])<div class="sinfo">{{ $t('tax') }}: {{ $r['tax_no'] }}</div>@endif
    </td>
    <td style="width:60mm">
      <div class="ttl">{{ $t('invoice') }}</div>
      <div class="ttl-n ltr">{{ $sale['number'] ?: '#'.$sale['id'] }}</div>
    </td>
  </tr></table>
  <table><tr><td class="stripe" style="height:4px;background:#febd69;font-size:1px;line-height:1px">&nbsp;</td></tr></table>

  <div class="in">
    @if ($sale['status'] === 'void')<div class="void">{{ $t('void_s') }}</div>@endif
    @if ($r['header_ar'] || $r['header_en'])<div class="muted" style="margin-bottom:4mm">{!! nl2br(e($en && $r['header_en'] ? $r['header_en'] : $r['header_ar'])) !!}</div>@endif

    <table class="boxes"><tr>
      <td class="bx" style="padding-{{ $end }}:3mm">
        <div class="card">
          <div class="lbl">{{ $t('bill_to') }}</div>
          @if ($r['show_customer'] && $cust)
            <div class="big">{{ $cust['name'] ?? '' ?: $t('cash_customer') }}</div>
            <table class="kv">
              @if (!empty($cust['phone']))<tr><td class="k">{{ $t('phone') }}</td><td class="ltr">+{{ $cust['phone'] }}</td></tr>@endif
              @if (!empty($cust['address']))<tr><td class="k">{{ $t('address') }}</td><td>{{ $cust['address'] }}</td></tr>@endif
            </table>
          @else
            <div class="big">{{ $t('cash_customer') }}</div>
          @endif
        </div>
      </td>
      <td class="bx" style="padding-{{ $start }}:3mm">
        <div class="card">
          <table class="kv">
            <tr><td class="k">{{ $t('no') }}</td><td class="ltr"><b>{{ $sale['number'] ?: '#'.$sale['id'] }}</b></td></tr>
            <tr><td class="k">{{ $t('date') }}</td><td class="ltr">{{ $at }}</td></tr>
            @if ($r['show_cashier'] && $sale['cashier'])<tr><td class="k">{{ $t('cashier') }}</td><td>{{ $sale['cashier'] }}</td></tr>@endif
            <tr><td class="k">{{ $t('status') }}</td><td><span class="pill">{{ $t($stKey) }}</span></td></tr>
          </table>
        </div>
      </td>
    </tr></table>

    <table class="items">
      <thead><tr>
        <th class="num">#</th><th>{{ $t('item') }}</th><th class="c">{{ $t('qty') }}</th><th class="n">{{ $t('price') }}</th><th class="n">{{ $t('disc') }}</th><th class="n">{{ $t('total') }}</th>
      </tr></thead>
      <tbody>
      @foreach ($sale['items'] as $k => $i)
        <tr class="{{ $k % 2 ? 'alt' : '' }}">
          <td class="num">{{ $k + 1 }}</td>
          <td>
            <div class="pn">{{ $i['name'] }}</div>
            @if ($i['variant'])<div class="pv">{{ $i['variant'] }}</div>@endif
            @if (!empty($i['serials']))<div class="sn">{{ $t('serial') }}: <span class="ltr">{{ implode(' ، ', $i['serials']) }}</span></div>@endif
            @if (!empty($i['warranty_until']))<div class="wr">🛡 {{ $t('warranty') }}@if($i['warranty_months']) {{ $i['warranty_months'] }} {{ $t('months') }}@endif · {{ $t('from') }} <span class="ltr">{{ $i['warranty_start'] }}</span> {{ $t('to') }} <span class="ltr">{{ $i['warranty_until'] }}</span></div>@endif
            @if ($i['returned_qty'] > 0)<div class="pv">{{ $t('refund') }}: {{ $i['returned_qty'] }}</div>@endif
            @if (!empty($i['note']))<div class="pv">📝 {{ $i['note'] }}</div>@endif
          </td>
          <td class="c">{{ $i['qty'] }}</td>
          <td class="n">{{ $m($i['unit_price']) }}@if($i['unit_price'] < $i['list_price'])<br><span class="old">{{ $m($i['list_price']) }}</span>@endif</td>
          <td class="n">{{ $i['discount'] > 0 ? $m($i['discount']) : '—' }}</td>
          <td class="n"><b>{{ $m($i['line_total']) }}</b></td>
        </tr>
      @endforeach
      </tbody>
    </table>

    <table style="margin-top:5mm"><tr>
      <td style="width:52%;padding-{{ $end }}:6mm">
          <div class="lbl" style="margin-bottom:3px">{{ $t('payments') }}</div>
          <table class="kv">
            @forelse ($pays as $p)
              <tr><td class="k">{{ $mname($p['method']) }}</td><td class="ltr" style="text-align:{{ $end }}">{{ $m($p['amount']) }}</td></tr>
            @empty
              <tr><td class="k">{{ $t('unpaid') }}</td><td class="ltr" style="text-align:{{ $end }}">0.000</td></tr>
            @endforelse
            @if ($payType)<tr><td class="k">{{ $t('pay_type') }}</td><td style="text-align:{{ $end }}"><b>{{ $mname($payType) }}</b></td></tr>@endif
          </table>
        @if ($sale['note'])<div class="note"><b>{{ $t('note') }}:</b> {{ $sale['note'] }}</div>@endif
      </td>
      <td>
        <table class="tot">
          @if ($sale['discount'] > 0 || $sale['rounding'] != 0 || ($sale['delivery_fee'] ?? 0) > 0)<tr><td>{{ $t('subtotal') }}</td><td class="v">{{ $m($sale['subtotal']) }}</td></tr>@endif
          @if ($sale['discount'] > 0)<tr><td>{{ $t('discount') }}</td><td class="v">− {{ $m($sale['discount']) }}</td></tr>@endif
          @if ($sale['rounding'] != 0)<tr><td>{{ $t('rounding') }}</td><td class="v">{{ $m($sale['rounding']) }}</td></tr>@endif
          @if (($sale['delivery_fee'] ?? 0) > 0)<tr><td>{{ $t('delivery') }}</td><td class="v">{{ $m($sale['delivery_fee']) }}</td></tr>@endif
          <tr class="g"><td>{{ $t('grand') }}</td><td class="v">{{ $m($sale['total']) }} {{ $t('kwd') }}</td></tr>
          <tr><td>{{ $t('paid') }}</td><td class="v">{{ $m($sale['paid']) }} {{ $t('kwd') }}</td></tr>
          @if ($sale['change'] > 0)<tr><td>{{ $t('change') }}</td><td class="v">{{ $m($sale['change']) }}</td></tr>@endif
          <tr class="{{ $sale['due'] > 0.0005 ? 'due' : '' }}"><td>{{ $t('due') }}</td><td class="v">{{ $m($sale['due']) }} {{ $t('kwd') }}</td></tr>
        </table>
      </td>
    </tr></table>

    @if ($r['policy_ar'] || $r['policy_en'])
      <div class="note" style="background:#f9fafb;border-color:#d1d5db"><b>{{ $t('terms') }}:</b><br>{!! nl2br(e($en && $r['policy_en'] ? $r['policy_en'] : $r['policy_ar'])) !!}</div>
    @endif

    <table class="foot"><tr>
      <td style="vertical-align:middle">
        <div class="thanks">{{ ($en ? ($r['footer_en'] ?: null) : ($r['footer_ar'] ?: null)) ?? $t('thanks') }}</div>
        <div class="muted">{{ $name }}@if($store['phone']) · <span class="ltr">{{ $store['phone'] }}</span>@endif</div>
      </td>
      @if ($r['show_qr'] && !empty($qr))
        <td style="width:30mm;text-align:center"><div class="qr">{!! $qr !!}</div><div class="muted" style="font-size:9.5px">{{ $t('scan') }}</div></td>
      @endif
    </tr></table>
  </div>
</div>
@if (! $isPdf)
<div class="bar">
  <button type="button" onclick="window.print()">{{ $en ? 'Print' : 'طباعة' }}</button>
  @if (!empty($pdfUrl))<a class="o" href="{{ $pdfUrl }}">PDF</a>@endif
</div>
@if (!empty($autoPrint))
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
@endif
@endif
</body>
</html>
