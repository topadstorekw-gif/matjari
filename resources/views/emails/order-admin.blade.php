@php
  // بريد «لديك طلب جديد» للتاجر: كل تفاصيل الطلب والعميل والشحن والدفع والمخزون
  $o = $order; $s = $o['store']; $a = $o['address'] ?? []; $d = $o['delivery'] ?? []; $x = $extra;
  $logo = app(\App\Services\Settings::class)->logoUrl();
  $abs = fn ($u) => $u ? (preg_match('#^https?://#', $u) ? $u : rtrim($s['url'], '/').'/'.ltrim($u, '/')) : null;
  $kwd = fn ($n) => number_format((float) $n, 3).' د.ك';
  $date = \Carbon\Carbon::parse($o['created_at'])->timezone('Asia/Kuwait')->locale('ar')->translatedFormat('l j F Y · g:i A');
  $colors = ['new' => ['#e3eefa', '#0b5cad'], 'processing' => ['#fff1db', '#b25e00'], 'on_hold' => ['#f1ecfb', '#5b3aa8'], 'shipped' => ['#e4f3fb', '#0e6b96'], 'completed' => ['#e6f4ef', '#067d62'], 'cancelled' => ['#fde8e2', '#b12704'], 'refunded' => ['#fde8e2', '#b12704']];
  [$bg, $fg] = $colors[$o['status']] ?? ['#eaeded', '#0f1111'];
  $codDue = $o['payment_method'] === 'cod' && $o['payment_status'] !== 'paid';
  $count = collect($o['items'])->sum('qty');
  $row = fn ($k, $v) => $v !== null && $v !== '' ? '<tr><td style="padding:5px 0;color:#6b7280;font-size:13px;width:38%;vertical-align:top;">'.e($k).'</td><td style="padding:5px 0;color:#0f1111;font-size:14px;font-weight:bold;vertical-align:top;">'.$v.'</td></tr>' : '';
  $since = !empty($x['account']['since']) ? \Carbon\Carbon::parse($x['account']['since'])->locale('ar')->translatedFormat('j F Y') : null;
  $section = fn ($title) => '<div style="font-size:15px;font-weight:bold;color:#0f1111;margin:0 0 10px;padding-bottom:8px;border-bottom:2px solid #febd69;">'.$title.'</div>';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<title>طلب جديد {{ $o['number'] }}</title>
<style>
  @media only screen and (max-width: 560px) {
    .col { display: block !important; width: 100% !important; padding: 0 0 16px 0 !important; }
    .hide-sm { display: none !important; }
  }
</style>
</head>
<body style="margin:0;padding:0;background:#eaeded;font-family:Tahoma,'Segoe UI',Arial,sans-serif;direction:rtl;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">طلب جديد {{ $o['number'] }} من {{ $o['customer']['name'] }} — {{ $kwd($o['total']) }} — {{ $count }} قطعة</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eaeded;padding:20px 8px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:680px;">

  <!-- الرأس -->
  <tr><td style="background:#131921;border-radius:14px 14px 0 0;padding:14px 22px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
      <td style="text-align:right;">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
          @if($logo)<td style="padding-left:10px;vertical-align:middle;"><img src="{{ $logo }}" alt="" width="40" height="40" style="display:block;width:40px;height:40px;border-radius:10px;background:#fff;"></td>@endif
          <td style="vertical-align:middle;font-size:19px;font-weight:bold;color:#fff;">{{ $s['name'] }}</td>
        </tr></table>
      </td>
      <td style="text-align:left;color:#febd69;font-size:13px;font-weight:bold;">لوحة التاجر</td>
    </tr></table>
  </td></tr>

  <!-- لديك طلب جديد -->
  <tr><td style="background:linear-gradient(135deg,#232f3e,#37475a);background-color:#232f3e;padding:26px 22px;text-align:center;">
    <div style="font-size:30px;line-height:1;">🛒</div>
    <h1 style="margin:10px 0 6px;font-size:24px;color:#ffffff;">لديك طلب جديد!</h1>
    <div style="font-size:14px;color:#d1d5db;">{{ $date }}</div>
    <table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin-top:16px;"><tr>
      <td style="padding:0 10px;text-align:center;border-left:1px solid #4b5563;">
        <div style="font-size:12px;color:#9ca3af;">رقم الطلب</div>
        <div style="font-size:18px;font-weight:bold;color:#fff;direction:ltr;unicode-bidi:embed;">#{{ $o['number'] }}</div>
      </td>
      <td style="padding:0 10px;text-align:center;border-left:1px solid #4b5563;">
        <div style="font-size:12px;color:#9ca3af;">الإجمالي</div>
        <div style="font-size:18px;font-weight:bold;color:#febd69;">{{ $kwd($o['total']) }}</div>
      </td>
      <td style="padding:0 10px;text-align:center;">
        <div style="font-size:12px;color:#9ca3af;">المنتجات</div>
        <div style="font-size:18px;font-weight:bold;color:#fff;">{{ $count }} قطعة</div>
      </td>
    </tr></table>
    <div style="margin-top:14px;">
      <span style="display:inline-block;padding:5px 12px;border-radius:12px;background:{{ $bg }};color:{{ $fg }};font-size:12px;font-weight:bold;">{{ $o['status_ar'] }}</span>
      <span style="display:inline-block;padding:5px 12px;border-radius:12px;background:{{ $o['payment_status'] === 'paid' ? '#e6f4ef' : '#fff1db' }};color:{{ $o['payment_status'] === 'paid' ? '#067d62' : '#b25e00' }};font-size:12px;font-weight:bold;">{{ $o['payment_label'] }} · {{ $o['payment_status_ar'] }}</span>
    </div>
  </td></tr>

  <!-- أزرار سريعة -->
  <tr><td style="background:#ffffff;padding:18px 22px 6px;text-align:center;">
    <a href="{{ $viewUrl }}" style="display:inline-block;margin:4px;padding:12px 22px;border-radius:22px;background:#ffd814;border:1px solid #fcd200;color:#0f1111;font-size:14px;font-weight:bold;text-decoration:none;">فتح الطلب في لوحة التحكم</a>
    <a href="{{ $x['tel'] ?? '#' }}" style="display:inline-block;margin:4px;padding:12px 18px;border-radius:22px;background:#f0f2f2;border:1px solid #d5d9d9;color:#0f1111;font-size:14px;font-weight:bold;text-decoration:none;">📞 اتصال بالعميل</a>
    <a href="{{ $x['wa'] ?? '#' }}" style="display:inline-block;margin:4px;padding:12px 18px;border-radius:22px;background:#e7f8ee;border:1px solid #b7e4c7;color:#0b7a3e;font-size:14px;font-weight:bold;text-decoration:none;">💬 واتساب العميل</a>
  </td></tr>

  @if(!empty($o['notes']))
  <!-- ملاحظات العميل -->
  <tr><td style="background:#ffffff;padding:14px 22px 0;">
    <div style="background:#fff8e6;border-right:4px solid #febd69;border-radius:8px;padding:12px 14px;font-size:14px;line-height:1.8;color:#3d3d3d;text-align:right;">
      <b style="color:#0f1111;">📝 ملاحظات العميل:</b><br>{!! nl2br(e($o['notes'])) !!}
    </div>
  </td></tr>
  @endif

  <!-- العميل والشحن -->
  <tr><td style="background:#ffffff;padding:18px 22px 4px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
      <td width="50%" class="col" style="vertical-align:top;padding-left:10px;text-align:right;">
        {!! $section('👤 العميل') !!}
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
          {!! $row('الاسم', e($o['customer']['name'])) !!}
          {!! $row('الجوال', '<a href="'.e($x['tel'] ?? '#').'" style="color:#007185;text-decoration:none;direction:ltr;unicode-bidi:embed;">'.e($o['customer']['phone']).'</a>') !!}
          {!! $row('البريد', $o['customer']['email'] ? '<a href="mailto:'.e($o['customer']['email']).'" style="color:#007185;text-decoration:none;word-break:break-all;">'.e($o['customer']['email']).'</a>' : '<span style="color:#b12704;font-weight:normal;">لا يوجد</span>') !!}
          {!! $row('الحساب', $since ? 'عميل مسجّل منذ '.e($since) : 'زائر (بدون حساب)') !!}
          {!! $row('طلبات سابقة', ($x['previous_orders'] ?? 0) ? e($x['previous_orders']).' طلب · '.e($kwd($x['previous_total'] ?? 0)) : 'أول طلب ✨') !!}
        </table>
      </td>
      <td width="50%" class="col" style="vertical-align:top;padding-right:10px;text-align:right;">
        {!! $section('🚚 الشحن والتوصيل') !!}
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
          {!! $row('الدولة', e($a['country_name'] ?? $a['country'] ?? '')) !!}
          {!! $row('المحافظة', e($a['governorate'] ?? '')) !!}
          {!! $row('المدينة', e($a['city'] ?? '')) !!}
          {!! $row('المنطقة', e($a['area'] ?? '')) !!}
          {!! $row('القطعة', e($a['block'] ?? '')) !!}
          {!! $row('الشارع', e($a['street'] ?? '')) !!}
          {!! $row('الجادة', e($a['avenue'] ?? '')) !!}
          {!! $row('المنزل / المبنى', e($a['building'] ?? '')) !!}
          {!! $row('طريقة التوصيل', e(trim(($d['label'] ?? '').(!empty($d['eta']) ? ' ('.$d['eta'].')' : '')))) !!}
          {!! $row('التوصيل المتوقع', e($delivery ?? '')) !!}
          {!! $row('رسوم التوصيل', $o['shipping_fee'] > 0 ? e($kwd($o['shipping_fee'])) : 'مجاني') !!}
        </table>
      </td>
    </tr></table>
  </td></tr>

  <!-- المنتجات -->
  <tr><td style="background:#ffffff;padding:18px 22px 0;">
    {!! $section('📦 المنتجات ('.$count.' قطعة)') !!}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;">
      <tr style="background:#f7f8f8;">
        <td style="padding:9px 10px;font-size:12px;color:#6b7280;font-weight:bold;text-align:right;">المنتج</td>
        <td style="padding:9px 6px;font-size:12px;color:#6b7280;font-weight:bold;text-align:center;">السعر</td>
        <td style="padding:9px 6px;font-size:12px;color:#6b7280;font-weight:bold;text-align:center;">الكمية</td>
        <td style="padding:9px 10px;font-size:12px;color:#6b7280;font-weight:bold;text-align:left;">الإجمالي</td>
      </tr>
      @foreach($o['items'] as $i => $it)
      @php $st = $x['stock'][$i]['stock'] ?? null; $low = $x['stock'][$i]['low'] ?? 5; @endphp
      <tr>
        <td style="padding:10px;border-top:1px solid #f0f0f0;text-align:right;">
          <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            @if($abs($it['image']))<td style="padding-left:10px;vertical-align:top;"><img src="{{ $abs($it['image']) }}" alt="" width="52" height="52" style="display:block;width:52px;height:52px;border:1px solid #eee;border-radius:6px;object-fit:contain;background:#fff;"></td>@endif
            <td style="vertical-align:top;">
              <div style="font-size:14px;font-weight:bold;color:#0f1111;line-height:1.5;">{{ $it['name'] }}</div>
              @if(!empty($it['variant']))<div style="font-size:12px;color:#6b7280;">{{ $it['variant'] }}</div>@endif
              <div style="font-size:12px;color:#6b7280;direction:ltr;text-align:right;">SKU: {{ $it['sku'] }}</div>
              @if($st !== null)
                <div style="font-size:12px;margin-top:2px;font-weight:bold;color:{{ $st === 0 ? '#b12704' : ($st <= $low ? '#b25e00' : '#067d62') }};">
                  {{ $st === 0 ? '⚠ نفد المخزون بعد هذا الطلب' : ($st <= $low ? '⚠ متبقي '.$st.' فقط في المخزون' : 'متبقي في المخزون: '.$st) }}
                </div>
              @else
                <div style="font-size:12px;color:#6b7280;">منتج يدوي</div>
              @endif
            </td>
          </tr></table>
        </td>
        <td style="padding:10px 6px;border-top:1px solid #f0f0f0;text-align:center;font-size:13px;color:#374151;white-space:nowrap;">{{ $kwd($it['price']) }}</td>
        <td style="padding:10px 6px;border-top:1px solid #f0f0f0;text-align:center;font-size:15px;font-weight:bold;color:#0f1111;">× {{ $it['qty'] }}</td>
        <td style="padding:10px;border-top:1px solid #f0f0f0;text-align:left;font-size:14px;font-weight:bold;color:#0f1111;white-space:nowrap;">{{ $kwd($it['total']) }}</td>
      </tr>
      @endforeach
    </table>
  </td></tr>

  <!-- الفاتورة والدفع -->
  <tr><td style="background:#ffffff;padding:18px 22px 4px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
      <td width="50%" class="col" style="vertical-align:top;padding-left:10px;text-align:right;">
        {!! $section('💳 الدفع') !!}
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
          {!! $row('طريقة الدفع', e($o['payment_label'])) !!}
          {!! $row('حالة الدفع', e($o['payment_status_ar'])) !!}
          {!! $row('كود الخصم', $o['coupon'] ? e($o['coupon']) : null) !!}
          {!! $row('العملة', e($o['currency'] ?? 'KWD')) !!}
          {!! $row('مصدر الطلب', e($x['source'] ?? 'المتجر')) !!}
        </table>
      </td>
      <td width="50%" class="col" style="vertical-align:top;padding-right:10px;text-align:right;">
        {!! $section('🧾 الفاتورة') !!}
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
          <tr><td style="padding:5px 0;font-size:13px;color:#6b7280;">المجموع الفرعي</td><td style="padding:5px 0;font-size:14px;text-align:left;white-space:nowrap;">{{ $kwd($o['subtotal']) }}</td></tr>
          @if($o['discount'] > 0)<tr><td style="padding:5px 0;font-size:13px;color:#6b7280;">الخصم @if($o['coupon'])({{ $o['coupon'] }})@endif</td><td style="padding:5px 0;font-size:14px;text-align:left;color:#067d62;white-space:nowrap;">− {{ $kwd($o['discount']) }}</td></tr>@endif
          <tr><td style="padding:5px 0;font-size:13px;color:#6b7280;">التوصيل</td><td style="padding:5px 0;font-size:14px;text-align:left;white-space:nowrap;">{{ $o['shipping_fee'] > 0 ? $kwd($o['shipping_fee']) : 'مجاني' }}</td></tr>
          <tr><td colspan="2" style="padding-top:8px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#232f3e;border-radius:10px;"><tr>
              <td style="padding:12px;font-size:13px;color:#fff;font-weight:bold;">{{ $codDue ? 'المطلوب تحصيله عند الاستلام' : 'الإجمالي' }}</td>
              <td style="padding:12px;font-size:19px;color:#febd69;font-weight:bold;text-align:left;white-space:nowrap;">{{ $kwd($o['total']) }}</td>
            </tr></table>
          </td></tr>
        </table>
      </td>
    </tr></table>
  </td></tr>

  <!-- الخطوة التالية -->
  <tr><td style="background:#ffffff;padding:16px 22px 22px;text-align:center;border-radius:0 0 0 0;">
    <div style="background:#f0f8ff;border-radius:10px;padding:12px 14px;font-size:13px;line-height:1.8;color:#0b5cad;text-align:right;">
      <b>الخطوة التالية:</b> افتح الطلب في لوحة التحكم، تواصل مع العميل لتأكيده، ثم غيّر حالته إلى «جاري التجهيز» ليصله إشعار تلقائي.
    </div>
    <div style="margin-top:12px;"><a href="{{ $viewUrl }}" style="color:#007185;font-size:13px;text-decoration:none;">فتح الطلب #{{ $o['number'] }} ›</a></div>
  </td></tr>

  <tr><td style="background:#232f3e;border-radius:0 0 14px 14px;padding:14px 22px;text-align:center;color:#d1d5db;font-size:12px;line-height:1.8;">
    إشعار تلقائي من متجر {{ $s['name'] }} لصاحب المتجر · تتحكم بهذه الرسائل من لوحة التحكم ← الإشعارات
  </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
