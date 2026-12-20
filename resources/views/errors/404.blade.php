@php
    // صفحة «غير موجودة» بالعربي مع شعار واسم المتجر وزر للرئيسية (بدل صفحة Laravel الإنجليزية)
    try {
        $store = app(\App\Services\Settings::class)->get('store');
    } catch (\Throwable $e) {
        $store = [];
    }
    $name = trim((string) ($store['name_ar'] ?? '')) ?: 'المتجر';
    $logo = (string) (($store['logo_small'] ?? '') ?: ($store['logo'] ?? ''));
    $logo = $logo === '' ? '' : (preg_match('#^https?://#', $logo) ? $logo : '/'.ltrim($logo, '/'));
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>الصفحة غير موجودة | {{ $name }}</title>
<style>
  .nf-body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #eaeded; color: #0f1111; font-family: system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; padding: 16px; box-sizing: border-box; }
  .nf-box { width: 100%; max-width: 440px; background: #fff; border: 1px solid #d5d9d9; border-radius: 14px; padding: 32px 24px; text-align: center; box-sizing: border-box; }
  .nf-brand { display: inline-flex; align-items: center; gap: 8px; color: inherit; text-decoration: none; font-weight: 800; font-size: 18px; margin-bottom: 18px; }
  .nf-brand img { width: 40px; height: 40px; border-radius: 10px; object-fit: contain; background: #fff; }
  .nf-box .nf-code { font-size: 54px; font-weight: 800; line-height: 1; color: #f08804; margin: 0 0 10px; }
  .nf-box h1 { font-size: 20px; margin: 0 0 8px; }
  .nf-box p { color: #565959; line-height: 1.8; margin: 0 0 20px; font-size: 14px; }
  .nf-btn { display: inline-block; background: #ffd814; color: #0f1111; border-radius: 999px; padding: 11px 26px; font-weight: 700; text-decoration: none; }
  .nf-btn:hover { background: #f7ca00; }
  @media (prefers-color-scheme: dark) {
    .nf-body { background: #0f1720; color: #e8eaed; }
    .nf-box { background: #17212b; border-color: #2a3644; }
    .nf-box p { color: #a9b3bd; }
  }
</style>
</head>
<body class="nf-body">
<main class="nf-box">
  <a class="nf-brand" href="/">@if ($logo)<img src="{{ $logo }}" alt="">@endif<span>{{ $name }}</span></a>
  <p class="nf-code" aria-hidden="true">404</p>
  <h1>الصفحة غير موجودة</h1>
  <p>الرابط غلط أو الصفحة انحذفت. تقدر ترجع للرئيسية وتكمل التسوّق.</p>
  <a class="nf-btn" href="/">الرجوع للرئيسية</a>
</main>
</body>
</html>
