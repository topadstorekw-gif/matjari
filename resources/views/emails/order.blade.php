@php
  $o = $order; $s = $o['store']; $a = $o['address'] ?? [];
  $abs = fn ($u) => $u ? (preg_match('#^https?://#', $u) ? $u : rtrim($s['url'], '/').'/'.ltrim($u, '/')) : null;
  $kwd = fn ($n) => number_format((float) $n, 3).' د.ك';
  $colors = ['new' => ['#e3eefa', '#0b5cad'], 'processing' => ['#fff1db', '#b25e00'], 'on_hold' => ['#f1ecfb', '#5b3aa8'], 'shipped' => ['#e4f3fb', '#0e6b96'], 'completed' => ['#e6f4ef', '#067d62'], 'cancelled' => ['#fde8e2', '#b12704'], 'refunded' => ['#fde8e2', '#b12704']];
  [$bg, $fg] = $colors[$o['status']] ?? ['#eaeded', '#0f1111'];
  $steps = [['new', 'تم الطلب'], ['processing', 'جاري التجهيز'], ['shipped', 'تم الشحن'], ['completed', 'مكتمل']];
  $idx = array_search($o['status'], array_column($steps, 0));
  $showSteps = $idx !== false && $kind !== 'admin_new';
  $addr = implode('، ', array_filter([$a['country_name'] ?? null, $a['governorate'] ?? null, $a['city'] ?? null, $a['area'] ?? null]));
  $addr2 = implode('، ', array_filter([!empty($a['block']) ? 'قطعة '.$a['block'] : null, !empty($a['street']) ? 'شارع '.$a['street'] : null, !empty($a['avenue']) ? 'جادة '.$a['avenue'] : null, !empty($a['building']) ? 'منزل '.$a['building'] : null]));
  $date = \Carbon\Carbon::parse($o['created_at'])->timezone('Asia/Kuwait')->locale('ar')->translatedFormat('j F Y · g:i A');
  $codDue = $o['payment_method'] === 'cod' && $o['payment_status'] !== 'paid' && !in_array($o['status'], ['cancelled', 'refunded']);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#eaeded;font-family:Tahoma,'Segoe UI',Arial,sans-serif;direction:rtl;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $intro }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eaeded;padding:24px 10px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;">

  <!-- الشعار -->
<tr><td style="background:#131921;border-radius:14px 14px 0 0;padding:16px 24px;text-align:right;">
        @php $logo = app(\App\Services\Settings::class)->logoUrl(); @endphp
        <a href="{{ $s['url'] }}" style="color:#ffffff;text-decoration:none;">
          <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            @if($logo)<td style="padding-left:12px;vertical-align:middle;"><img src="{{ $logo }}" alt="{{ $s['name'] }}" width="48" height="48" style="display:block;width:48px;height:48px;border-radius:12px;background:#ffffff;border:0;"></td>@endif
            <td style="vertical-align:middle;font-size:22px;font-weight:bold;color:#ffffff;font-family:Tahoma,'Segoe UI',Arial,sans-serif;">{{ $s['name'] }}</td>
          </tr></table>
        </a>
      </td></tr>

  <!-- العنوان -->
  <tr><td style="background:#ffffff;padding:30px 26px 8px;text-align:center;">
    <div style="display:inline-block;width:58px;height:58px;line-height:58px;border-radius:50%;background:{{ $bg }};color:{{ $fg }};font-size:28px;font-weight:bold;">{{ in_array($o['status'], ['cancelled', 'refunded']) && $kind === 'status' ? '!' : '✓' }}</div>
    <h1 style="margin:14px 0 8px;font-size:22px;line-height:1.5;color:#0f1111;">{{ $title }}</h1>
    <p style="margin:0 auto;max-width:460px;font-size:15px;line-height:1.9;color:#374151;">{{ $intro }}</p>
  </td></tr>

  <!-- رقم الطلب والحالة -->
  <tr><td style="background:#ffffff;padding:18px 26px 6px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7f8f8;border:1px dashed #c7cbcb;border-radius:12px;">
      <tr>
        <td style="padding:14px 16px;text-align:right;">
          <div style="font-size:12px;color:#6b7280;">رقم الطلب</div>
          <div style="font-size:19px;font-weight:bold;color:#0f1111;direction:ltr;unicode-bidi:embed;">#{{ $o['number'] }}</div>
          <div style="font-size:12px;color:#6b7280;margin-top:2px;">{{ $date }}</div>
        </td>
        <td style="padding:14px 16px;text-align:left;vertical-align:middle;">
          <span style="display:inline-block;padding:6px 14px;border-radius:14px;background:{{ $bg }};color:{{ $fg }};font-size:13px;font-weight:bold;">{{ $o['status_ar'] }}</span>
        </td>
      </tr>
    </table>
  </td></tr>

  @if($note)
  <!-- رسالة من المتجر -->
  <tr><td style="background:#ffffff;padding:12px 26px 0;">
    <div style="background:#fff8e6;border-right:4px solid #febd69;border-radius:8px;padding:12px 14px;font-size:14px;line-height:1.8;color:#3d3d3d;text-align:right;">
      <b style="color:#0f1111;">رسالة من المتجر:</b><br>{!! nl2br(e($note)) !!}
    </div>
  </td></tr>
  @endif

  @if($showSteps)
  <!-- مراحل الطلب -->
  <tr><td style="background:#ffffff;padding:18px 26px 4px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
      <tr>
      @foreach($steps as $i => [$k, $t])
        @php $done = $i <= $idx; @endphp
        <td width="25%" style="text-align:center;vertical-align:top;padding:0 2px;">
          <div style="height:6px;border-radius:3px;background:{{ $done ? '#067d62' : '#e3e6e6' }};"></div>
          <div style="margin-top:7px;font-size:12px;font-weight:{{ $i === $idx ? 'bold' : 'normal' }};color:{{ $done ? '#067d62' : '#8a8f8f' }};">{{ $t }}</div>
        </td>
      @endforeach
      </tr>
    </table>
  </td></tr>
  @endif

  @if(!empty($o['shipment']) && !in_array($o['status'], ['cancelled', 'refunded'], true))
  @php $sh = $o['shipment']; @endphp
  <!-- معلومات الشحن ورقم التتبع -->
  <tr><td style="background:#ffffff;padding:16px 26px 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef6fb;border-radius:10px;">
      <tr><td style="padding:12px 14px;text-align:right;font-size:14px;line-height:1.8;color:#0f1111;">
        <span style="font-size:12px;color:#6b7280;">{{ $sh['is_courier'] ? 'الشحن' : 'شركة الشحن' }}</span><br>
        <b style="font-size:16px;">🚚 {{ $sh['is_courier'] ? 'مع مندوب المتجر' : $sh['carrier_name'] }}</b>
        @if($sh['tracking_number'])<br><span style="color:#6b7280;">رقم التتبع:</span> <b dir="ltr" style="font-family:monospace;font-size:15px;">{{ $sh['tracking_number'] }}</b>@endif
        @if($sh['tracking_url'])<br><a href="{{ $sh['tracking_url'] }}" style="display:inline-block;margin-top:8px;padding:8px 18px;border-radius:18px;background:#232f3e;color:#ffffff;text-decoration:none;font-weight:bold;font-size:13px;">تتبع الشحنة ←</a>@endif
      </td></tr>
    </table>
  </td></tr>
  @endif

  @if($delivery)
  <!-- التوصيل المتوقع -->
  <tr><td style="background:#ffffff;padding:16px 26px 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f0f8f5;border-radius:10px;">
      <tr><td style="padding:12px 14px;text-align:right;">
        <span style="font-size:12px;color:#6b7280;">التوصيل المتوقع</span><br>
        <b style="font-size:16px;color:#067d62;">{{ $delivery }}</b>
        @if(!empty($o['delivery']['label']))<span style="font-size:12px;color:#6b7280;"> · {{ $o['delivery']['label'] }}@if(!empty($o['delivery']['eta'])) ({{ $o['delivery']['eta'] }})@endif</span>@endif
      </td></tr>
    </table>
  </td></tr>
  @endif

  <!-- الفاتورة -->
  <tr><td style="background:#ffffff;padding:22px 26px 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;">
      <tr><td colspan="2" style="background:#232f3e;padding:12px 16px;text-align:right;">
        <span style="color:#febd69;font-size:16px;font-weight:bold;">الفاتورة</span>
        <span style="color:#d1d5db;font-size:12px;"> · {{ $o['number'] }}</span>
      </td></tr>
      @foreach($o['items'] as $it)
      <tr>
        <td style="padding:12px 14px;border-bottom:1px solid #f0f0f0;text-align:right;">
          <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            @if($abs($it['image']))<td style="padding-left:10px;vertical-align:middle;"><img src="{{ $abs($it['image']) }}" alt="" width="48" height="48" style="display:block;width:48px;height:48px;border:1px solid #eee;border-radius:6px;object-fit:contain;background:#fff;"></td>@endif
            <td style="vertical-align:middle;">
              <div style="font-size:14px;font-weight:bold;color:#0f1111;line-height:1.5;">{{ $it['name'] }}</div>
              @if(!empty($it['variant']))<div style="font-size:12px;color:#6b7280;">{{ $it['variant'] }}</div>@endif
              <div style="font-size:12px;color:#6b7280;">{{ $it['qty'] }} × {{ $kwd($it['price']) }}</div>
            </td>
          </tr></table>
        </td>
        <td style="padding:12px 14px;border-bottom:1px solid #f0f0f0;text-align:left;white-space:nowrap;font-size:14px;font-weight:bold;color:#0f1111;">{{ $kwd($it['total']) }}</td>
      </tr>
      @endforeach
      <tr><td style="padding:10px 14px 2px;text-align:right;font-size:14px;color:#6b7280;">المجموع الفرعي</td><td style="padding:10px 14px 2px;text-align:left;font-size:14px;color:#0f1111;white-space:nowrap;">{{ $kwd($o['subtotal']) }}</td></tr>
      @if($o['discount'] > 0)
      <tr><td style="padding:4px 14px;text-align:right;font-size:14px;color:#6b7280;">الخصم @if($o['coupon'])({{ $o['coupon'] }})@endif</td><td style="padding:4px 14px;text-align:left;font-size:14px;color:#067d62;white-space:nowrap;">− {{ $kwd($o['discount']) }}</td></tr>
      @endif
      <tr><td style="padding:4px 14px 12px;text-align:right;font-size:14px;color:#6b7280;">التوصيل</td><td style="padding:4px 14px 12px;text-align:left;font-size:14px;color:#0f1111;white-space:nowrap;">{{ $o['shipping_fee'] > 0 ? $kwd($o['shipping_fee']) : 'مجاني' }}</td></tr>
      <tr><td style="background:#f7f8f8;padding:14px;text-align:right;font-size:15px;font-weight:bold;color:#0f1111;">{{ $codDue ? 'المبلغ المطلوب عند الاستلام' : 'الإجمالي' }}</td><td style="background:#f7f8f8;padding:14px;text-align:left;font-size:19px;font-weight:bold;color:#b12704;white-space:nowrap;">{{ $kwd($o['total']) }}</td></tr>
    </table>
  </td></tr>

  <!-- العنوان والدفع -->
  <tr><td style="background:#ffffff;padding:18px 26px 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
      <tr>
        <td width="50%" style="vertical-align:top;padding-left:8px;text-align:right;">
          <div style="font-size:12px;color:#8a8f8f;margin-bottom:4px;">الشحن إلى</div>
          <div style="font-size:13.5px;line-height:1.8;color:#374151;">
            <b style="color:#0f1111;">{{ $o['customer']['name'] }}</b><br>
            <span style="direction:ltr;unicode-bidi:embed;">{{ $o['customer']['phone'] }}</span><br>
            {{ $addr }}@if($addr2)<br>{{ $addr2 }}@endif
          </div>
        </td>
        <td width="50%" style="vertical-align:top;padding-right:8px;text-align:right;">
          <div style="font-size:12px;color:#8a8f8f;margin-bottom:4px;">الدفع</div>
          <div style="font-size:13.5px;line-height:1.8;color:#374151;"><b style="color:#0f1111;">{{ $o['payment_label'] }}</b><br>{{ $o['payment_status_ar'] }}</div>
          @if(!empty($o['notes']))
          <div style="font-size:12px;color:#8a8f8f;margin:10px 0 4px;">ملاحظاتك</div>
          <div style="font-size:13px;line-height:1.7;color:#374151;">{{ $o['notes'] }}</div>
          @endif
        </td>
      </tr>
    </table>
  </td></tr>

  <!-- الزر -->
  <tr><td style="background:#ffffff;padding:24px 26px 28px;text-align:center;">
    <table role="presentation" cellpadding="0" cellspacing="0" align="center"><tr><td style="background:#ffd814;border:1px solid #fcd200;border-radius:24px;">
      <a href="{{ $viewUrl }}" style="display:inline-block;padding:13px 32px;font-size:15px;font-weight:bold;color:#0f1111;text-decoration:none;">{{ $kind === 'admin_new' ? 'فتح الطلب في لوحة التحكم' : 'عرض الطلب والفاتورة' }}</a>
    </td></tr></table>
    @if($kind !== 'admin_new' && ($s['phone'] || $s['email']))
    <p style="margin:18px 0 0;font-size:13px;line-height:1.8;color:#6b7280;">لأي استفسار تواصل معنا @if($s['phone'])على <span style="direction:ltr;unicode-bidi:embed;">{{ $s['phone'] }}</span>@endif @if($s['email']) أو {{ $s['email'] }}@endif</p>
    @endif
  </td></tr>

  @include('emails.partials.app', ['name' => $s['name']])
  <!-- التذييل -->
  <tr><td style="background:#232f3e;border-radius:0 0 14px 14px;padding:18px 26px;text-align:center;color:#d1d5db;font-size:12px;line-height:1.8;">
    وصلتك هذه الرسالة لأنك طلبت من <a href="{{ $s['url'] }}" style="color:#febd69;text-decoration:none;">{{ $s['name'] }}</a>.<br>
    © {{ date('Y') }} {{ $s['name'] }}. جميع الحقوق محفوظة.
  </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
