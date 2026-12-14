<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<style>
  body { font-family: tajawal; font-size: 10pt; color: #1f2328; }
  .mut { color: #6b7280; }
  .ltr { direction: ltr; }
  table { border-collapse: collapse; width: 100%; }
  .head td { vertical-align: top; }
  .store-name { font-size: 15pt; font-weight: bold; }
  .title { font-size: 22pt; font-weight: bold; color: #e77600; text-align: left; }
  .meta { text-align: left; font-size: 9.5pt; }
  .bar { height: 3px; background: #e77600; margin: 10px 0 14px; }
  .parties td { vertical-align: top; width: 33.3%; padding: 10px; background: #f6f7f8; border: 3px solid #fff; }
  .parties h3 { font-size: 9pt; color: #6b7280; margin: 0 0 4px; font-weight: bold; }
  .items { margin-top: 14px; }
  .items th { background: #1f2328; color: #fff; font-weight: bold; padding: 7px 8px; font-size: 9.5pt; text-align: right; }
  .items td { padding: 7px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: middle; }
  .items .num { text-align: center; white-space: nowrap; }
  .items .money { text-align: left; white-space: nowrap; }
  .items small { color: #6b7280; font-size: 8.5pt; }
  .sum { width: 46%; margin-top: 12px; }
  .sum td { padding: 5px 8px; }
  .sum .v { text-align: left; white-space: nowrap; }
  .sum .disc td { color: #067d62; }
  .sum .total td { background: #fff4e5; font-size: 12.5pt; font-weight: bold; border-top: 2px solid #e77600; padding: 8px; }
  .paid { color: #067d62; font-weight: bold; }
  .unpaid { color: #b45309; font-weight: bold; }
  .notes { margin-top: 12px; padding: 8px 10px; border: 1px dashed #d1d5db; font-size: 9.5pt; }
  .thanks { margin-top: 22px; text-align: center; font-size: 11pt; font-weight: bold; }
</style>
</head>
<body>
@php($items = collect($o['items'])->values())
<table class="head">
  <tr>
    <td style="width:60%">
      <table><tr>
        @if ($logo)
          <td style="width:62px;padding-left:10px"><img src="{{ $logo }}" style="width:56px;height:56px"></td>
        @endif
        <td>
          <div class="store-name">{{ $o['store']['name'] }}</div>
          <div class="mut" style="font-size:9pt">
            @if (! empty($o['store']['phone']))<bdo dir="ltr">{{ $o['store']['phone'] }}</bdo><br>@endif
            @if (! empty($o['store']['email'])){{ $o['store']['email'] }}<br>@endif
            <bdo dir="ltr">{{ $site }}</bdo>
          </div>
        </td>
      </tr></table>
    </td>
    <td style="width:40%">
      <div class="title">فاتورة</div>
      <table class="meta" style="width:auto" align="left">
        <tr><td class="mut">رقم الفاتورة</td><td style="padding-right:14px"><b><bdo dir="ltr">{{ $o['number'] }}</bdo></b></td></tr>
        <tr><td class="mut">التاريخ</td><td style="padding-right:14px">{{ $date }} · {{ $time }}</td></tr>
        <tr><td class="mut">حالة الطلب</td><td style="padding-right:14px">{{ $o['status_ar'] }}</td></tr>
      </table>
    </td>
  </tr>
</table>
<div class="bar"></div>

<table class="parties">
  <tr>
    <td>
      <h3>الفاتورة إلى</h3>
      <b>{{ $o['customer']['name'] }}</b><br>
      <bdo dir="ltr">{{ $o['customer']['phone'] }}</bdo>
      @if (! empty($o['customer']['email']))<br>{{ $o['customer']['email'] }}@endif
    </td>
    <td>
      <h3>الشحن إلى</h3>
      @if (! empty($o['address']['recipient']) && $o['address']['recipient'] !== $o['customer']['name'])<b>{{ $o['address']['recipient'] }}</b><br>@endif
      @forelse ($ship as $line){{ $line }}@if (! $loop->last)<br>@endif @empty — @endforelse
      @if (! empty($o['delivery']['label']))<br><span class="mut">{{ $o['delivery']['label'] }}</span>@endif
      @if (! empty($o['shipment']))
        <br><span class="mut">الشحن عبر:</span> <b>{{ $o['shipment']['is_courier'] ? 'مندوب المتجر' : $o['shipment']['carrier_name'] }}</b>
        @if (! empty($o['shipment']['tracking_number']))<br><span class="mut">رقم التتبع:</span> <bdo dir="ltr">{{ $o['shipment']['tracking_number'] }}</bdo>@endif
      @endif
    </td>
    <td>
      <h3>الدفع</h3>
      <b>{{ $o['payment_label'] }}</b><br>
      <span class="{{ ($o['payment_status'] ?? '') === 'paid' ? 'paid' : 'unpaid' }}">{{ $o['payment_status_ar'] }}</span>
    </td>
  </tr>
</table>

<table class="items">
  <thead>
    <tr><th style="width:5%" class="num">#</th><th>المنتج</th><th style="width:16%" class="money">السعر</th><th style="width:10%" class="num">الكمية</th><th style="width:18%" class="money">الإجمالي</th></tr>
  </thead>
  <tbody>
    @foreach ($items as $n => $i)
      <tr>
        <td class="num mut">{{ $n + 1 }}</td>
        <td>
          <table><tr>
            @if (! empty($imgs[$n]))<td style="width:40px;padding:0 0 0 8px;border:0"><img src="{{ $imgs[$n] }}" style="width:34px;height:34px"></td>@endif
            <td style="padding:0;border:0">
              {{ $i['name'] }}
              @if (! empty($i['variant']))<br><small>{{ $i['variant'] }}</small>@endif
              @if (! empty($i['sku']))<br><small><bdo dir="ltr">{{ $i['sku'] }}</bdo></small>@endif
              @if (! empty($i['serials']))<br><small style="color:#111">IMEI / سيريال: <bdo dir="ltr">{{ implode(' ، ', $i['serials']) }}</bdo></small>@endif
              @if (! empty($i['warranty_months']))
                <table style="margin-top:5px;border-collapse:collapse"><tr><td style="padding:5px 9px;border:1px solid #9fd8c2;background:#effaf5;color:#05664f;font-size:9pt">
                  <b>ضمان {{ $i['warranty_months'] }} شهر</b><br>
                  <span style="color:#374151;font-size:8.5pt">من <bdo dir="ltr">{{ $i['warranty_start'] }}</bdo> إلى <bdo dir="ltr">{{ $i['warranty_until'] }}</bdo></span>
                </td></tr></table>
              @endif
            </td>
          </tr></table>
        </td>
        <td class="money">{{ $kwd($i['price']) }}</td>
        <td class="num">{{ $i['qty'] }}</td>
        <td class="money"><b>{{ $kwd($i['total']) }}</b></td>
      </tr>
    @endforeach
  </tbody>
</table>

<table style="margin-top:0">
  <tr>
    <td style="width:44%"></td>
    <td style="vertical-align:top">
      <table class="sum" style="width:100%">
        <tr><td>المجموع الفرعي</td><td class="v">{{ $kwd($o['subtotal']) }}</td></tr>
        @if ((float) $o['discount'] > 0)
          <tr class="disc"><td>الخصم @if (! empty($o['coupon']))(<bdo dir="ltr">{{ $o['coupon'] }}</bdo>)@endif</td><td class="v">− {{ $kwd($o['discount']) }}</td></tr>
        @endif
        <tr><td>التوصيل</td><td class="v">{{ (float) $o['shipping_fee'] > 0 ? $kwd($o['shipping_fee']) : 'مجاني' }}</td></tr>
        <tr class="total"><td style="white-space:nowrap">{{ $cod ? 'المبلغ المطلوب عند الاستلام' : 'الإجمالي' }}</td><td class="v">{{ $kwd($o['total']) }}</td></tr>
      </table>
    </td>
  </tr>
</table>

@if (! empty($o['notes']))
  <table style="margin-top:14px"><tr><td style="padding:8px 10px;background:#f6f7f8;border-right:3px solid #e77600;font-size:9.5pt"><b>ملاحظات العميل:</b> {{ $o['notes'] }}</td></tr></table>
@endif
<div class="thanks">شكراً لتسوقك معنا</div>
<div class="mut" style="text-align:center;font-size:9pt;margin-top:4px">لأي استفسار عن طلبك تواصل معنا واذكر رقم الطلب <bdo dir="ltr">{{ $o['number'] }}</bdo></div>
</body>
</html>
