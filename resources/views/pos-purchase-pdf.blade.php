{{-- أمر الشراء للمورد (PDF) — بدون التكلفة الفعلية أو بيانات داخلية --}}
<html dir="rtl" lang="ar"><head><meta charset="utf-8">
<style>
  body { font-family: tajawal; font-size: 10.5pt; color: #111; }
  h1 { font-size: 17pt; margin: 0 0 2mm; }
  .muted { color: #666; }
  .head td { vertical-align: top; }
  table.items { width: 100%; border-collapse: collapse; margin-top: 6mm; }
  table.items th { background: #232f3e; color: #fff; padding: 2.2mm; font-size: 9.5pt; text-align: right; }
  table.items td { padding: 2.2mm; border-bottom: 0.2mm solid #ddd; }
  .n { text-align: left; direction: ltr; }
  .tot { width: 70mm; margin-top: 5mm; border-collapse: collapse; }
  .tot td { padding: 1.5mm 2mm; }
  .tot .big td { font-weight: bold; font-size: 12pt; border-top: 0.3mm solid #111; }
</style></head><body>
<table class="head" width="100%"><tr>
  <td><h1>أمر شراء</h1>
    <div><b dir="ltr">{{ $p['number'] }}</b></div>
    <div class="muted">التاريخ: {{ $p['purchase_date'] }}</div>
    @if ($p['expected_at'])<div class="muted">موعد الوصول المطلوب: {{ $p['expected_at'] }}</div>@endif
  </td>
  <td style="text-align:left">
    <b>{{ $store['name_ar'] ?? '' }}</b>
    @if (! empty($store['phone']))<div class="muted" dir="ltr">{{ $store['phone'] }}</div>@endif
    @if (! empty($store['email']))<div class="muted" dir="ltr">{{ $store['email'] }}</div>@endif
  </td>
</tr></table>
@if ($p['supplier'])<p>إلى المورد: <b>{{ $p['supplier'] }}</b>@if ($p['supplier_ref']) · مرجع: {{ $p['supplier_ref'] }}@endif</p>@endif
<table class="items">
  <thead><tr><th>#</th><th>المنتج</th><th>الباركود / SKU</th><th class="n">الكمية</th><th class="n">السعر</th><th class="n">الإجمالي</th></tr></thead>
  <tbody>
  @foreach ($p['items'] as $n => $i)
    <tr><td>{{ $n + 1 }}</td><td>{{ $i['name'] }}</td><td dir="ltr">{{ $i['barcode'] ?: $i['sku'] }}</td>
      <td class="n">{{ $i['qty'] }}</td><td class="n">{{ number_format($i['unit_cost'], 3) }}</td><td class="n">{{ number_format($i['line_total'], 3) }}</td></tr>
  @endforeach
  </tbody>
</table>
<table class="tot" align="left">
  <tr><td>عدد القطع</td><td class="n">{{ $p['units'] }}</td></tr>
  <tr><td>المجموع</td><td class="n">{{ number_format($p['subtotal'], 3) }}</td></tr>
  @if ($p['discount'] > 0)<tr><td>خصم</td><td class="n">- {{ number_format($p['discount'], 3) }}</td></tr>@endif
  <tr class="big"><td>الإجمالي (د.ك)</td><td class="n">{{ number_format($p['subtotal'] - $p['discount'], 3) }}</td></tr>
</table>
@if ($p['notes'])<p style="clear:both;margin-top:8mm">ملاحظات: {{ $p['notes'] }}</p>@endif
</body></html>
