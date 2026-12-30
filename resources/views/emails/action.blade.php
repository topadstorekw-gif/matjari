<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background:#eaeded;font-family:Tahoma,'Segoe UI',Arial,sans-serif;direction:rtl;">
@if($preheader)<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}</div>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eaeded;padding:28px 12px;">
  <tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
      <!-- الشعار -->
    <tr><td style="background:#131921;border-radius:14px 14px 0 0;padding:16px 24px;text-align:right;">
        @php $logo = app(\App\Services\Settings::class)->logoUrl(); @endphp
        <a href="{{ $storeUrl }}" style="color:#ffffff;text-decoration:none;">
          <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            @if($logo)<td style="padding-left:12px;vertical-align:middle;"><img src="{{ $logo }}" alt="{{ $storeName }}" width="48" height="48" style="display:block;width:48px;height:48px;border-radius:12px;background:#ffffff;border:0;"></td>@endif
            <td style="vertical-align:middle;font-size:22px;font-weight:bold;color:#ffffff;font-family:Tahoma,'Segoe UI',Arial,sans-serif;">{{ $storeName }}</td>
          </tr></table>
        </a>
      </td></tr>
      <!-- المحتوى -->
      <tr><td style="background:#ffffff;padding:32px 28px 26px;text-align:right;color:#0f1111;">
        <h1 style="margin:0 0 16px;font-size:22px;line-height:1.5;color:#0f1111;">{{ $heading }}</h1>
        @foreach($lines as $line)
          <p style="margin:0 0 14px;font-size:15px;line-height:1.9;color:#374151;">{{ $line }}</p>
        @endforeach
        @if($code)
          <div style="margin:22px 0 22px;padding:18px 12px;background:#f3f4f6;border:1px dashed #9ca3af;border-radius:12px;text-align:center;">
            <span style="font-size:34px;font-weight:bold;letter-spacing:10px;color:#0f1111;font-family:Consolas,'Courier New',monospace;direction:ltr;unicode-bidi:embed;">{{ $code }}</span>
          </div>
        @endif
        @if($buttonText && $buttonUrl)
          <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 22px;">
            <tr><td style="background:#ffd814;border:1px solid #fcd200;border-radius:24px;">
              <a href="{{ $buttonUrl }}" style="display:inline-block;padding:13px 34px;font-size:16px;font-weight:bold;color:#0f1111;text-decoration:none;">{{ $buttonText }}</a>
            </td></tr>
          </table>
        @endif
        @foreach($after as $line)
          <p style="margin:0 0 10px;font-size:13px;line-height:1.8;color:#6b7280;">{{ $line }}</p>
        @endforeach
        @if($buttonUrl)
          <p style="margin:18px 0 0;padding-top:16px;border-top:1px solid #e5e7eb;font-size:12px;line-height:1.8;color:#6b7280;">
            إذا لم يعمل الزر، انسخ هذا الرابط والصقه في المتصفح:<br>
            <a href="{{ $buttonUrl }}" style="color:#007185;word-break:break-all;direction:ltr;unicode-bidi:embed;">{{ $buttonUrl }}</a>
          </p>
        @endif
      </td></tr>
      @if($app)@include('emails.partials.app', ['name' => $storeName])@endif
      <!-- التذييل -->
      <tr><td style="background:#232f3e;border-radius:0 0 14px 14px;padding:18px 28px;text-align:center;color:#d1d5db;font-size:12px;line-height:1.8;">
        وصلتك هذه الرسالة لأن بريدك استُخدم في <a href="{{ $storeUrl }}" style="color:#febd69;text-decoration:none;">{{ $storeName }}</a>.<br>
        © {{ date('Y') }} {{ $storeName }}. جميع الحقوق محفوظة.
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
