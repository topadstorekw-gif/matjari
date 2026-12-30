@php $p = $product; $logo = app(\App\Services\Settings::class)->logoUrl(); @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light only"><title>عاد للمخزون</title></head>
<body style="margin:0;padding:0;background:#eaeded;font-family:Tahoma,'Segoe UI',Arial,sans-serif;direction:rtl;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $p['name'] }} متوفر الآن من جديد. اطلبه قبل أن تنفد الكمية.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eaeded;padding:24px 10px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
  <tr><td style="background:#131921;border-radius:14px 14px 0 0;padding:16px 24px;text-align:right;">
    <a href="{{ $storeUrl }}" style="color:#ffffff;text-decoration:none;">
      <table role="presentation" cellpadding="0" cellspacing="0"><tr>
        @if($logo)<td style="padding-left:12px;vertical-align:middle;"><img src="{{ $logo }}" alt="{{ $storeName }}" width="48" height="48" style="display:block;width:48px;height:48px;border-radius:12px;background:#ffffff;border:0;"></td>@endif
        <td style="vertical-align:middle;font-size:22px;font-weight:bold;color:#ffffff;">{{ $storeName }}</td>
      </tr></table>
    </a>
  </td></tr>
  <tr><td style="background:#ffffff;padding:30px 26px 10px;text-align:center;">
    <div style="display:inline-block;padding:6px 16px;border-radius:16px;background:#e6f4ef;color:#067d62;font-size:13px;font-weight:bold;">✓ متوفر الآن</div>
    <h1 style="margin:14px 0 8px;font-size:22px;line-height:1.5;color:#0f1111;">المنتج الذي طلبته عاد للمخزون!</h1>
    <p style="margin:0 auto;max-width:440px;font-size:15px;line-height:1.9;color:#374151;">طلبت أن نخبرك أول ما يتوفر هذا المنتج، وهو متوفر الآن للشراء. الكمية محدودة، اطلبه قبل أن ينفد مرة أخرى.</p>
  </td></tr>
  <tr><td style="background:#ffffff;padding:18px 26px 6px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:12px;">
      <tr>
        @if($p['image'])<td width="120" style="padding:14px;vertical-align:middle;"><a href="{{ $p['url'] }}"><img src="{{ $p['image'] }}" alt="" width="110" height="110" style="display:block;width:110px;height:110px;object-fit:contain;border-radius:8px;background:#fff;border:0;"></a></td>@endif
        <td style="padding:14px;vertical-align:middle;text-align:right;">
          <a href="{{ $p['url'] }}" style="font-size:16px;font-weight:bold;color:#0f1111;text-decoration:none;line-height:1.6;">{{ $p['name'] }}</a>
          <div style="margin-top:8px;font-size:20px;font-weight:bold;color:#b12704;">{{ number_format($p['price'], 3) }} د.ك
            @if($p['old'])<span style="font-size:13px;color:#6b7280;font-weight:normal;text-decoration:line-through;margin-right:6px;">{{ number_format($p['old'], 3) }} د.ك</span>@endif
          </div>
        </td>
      </tr>
    </table>
  </td></tr>
  <tr><td style="background:#ffffff;padding:22px 26px 28px;text-align:center;">
    <table role="presentation" cellpadding="0" cellspacing="0" align="center"><tr><td style="background:#ffd814;border:1px solid #fcd200;border-radius:24px;">
      <a href="{{ $p['url'] }}" style="display:inline-block;padding:13px 36px;font-size:16px;font-weight:bold;color:#0f1111;text-decoration:none;">اشترِ الآن</a>
    </td></tr></table>
    <p style="margin:18px 0 0;font-size:12px;line-height:1.8;color:#6b7280;">هذا إشعار لمرة واحدة. إذا نفد المنتج مرة أخرى وأردت إشعاراً جديداً، اضغط «أعلمني عند التوفر» في صفحة المنتج.</p>
  </td></tr>
  @include('emails.partials.app', ['name' => $storeName])
  <tr><td style="background:#232f3e;border-radius:0 0 14px 14px;padding:18px 26px;text-align:center;color:#d1d5db;font-size:12px;line-height:1.8;">
    وصلتك هذه الرسالة لأنك طلبت إشعار التوفر من <a href="{{ $storeUrl }}" style="color:#febd69;text-decoration:none;">{{ $storeName }}</a>.<br>© {{ date('Y') }} {{ $storeName }}. جميع الحقوق محفوظة.
  </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
