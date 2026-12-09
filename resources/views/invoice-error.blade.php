<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>تعذّر إنشاء الفاتورة</title>
<style>body{font-family:system-ui,-apple-system,'Segoe UI',Tahoma,sans-serif;background:#f3f4f6;color:#1f2328;margin:0;padding:24px 16px}.c{max-width:560px;margin:40px auto;background:#fff;border-radius:14px;padding:24px;box-shadow:0 2px 10px rgba(0,0,0,.06)}h1{font-size:20px;margin:0 0 8px}p{line-height:1.7;margin:0 0 10px;color:#4b5563}ul{padding-inline-start:20px;line-height:1.8}li{margin-bottom:6px;word-break:break-word}a{color:#007185}</style></head>
<body><div class="c">
<h1>تعذّر إنشاء الفاتورة PDF</h1>
@if ($admin)
  <p>السبب وطريقة الحل:</p>
  <ul>@foreach ($why as $w)<li>{{ $w }}</li>@endforeach</ul>
  <p>انسخ هذه الرسالة وأرسلها للدعم الفني إذا احتجت مساعدة.</p>
@else
  <p>نعتذر، حدثت مشكلة مؤقتة أثناء تجهيز الفاتورة. يمكنك طباعة الفاتورة من صفحة الطلب مباشرة، أو المحاولة لاحقاً.</p>
  <p><a href="javascript:history.back()">رجوع</a></p>
@endif
</div></body></html>
