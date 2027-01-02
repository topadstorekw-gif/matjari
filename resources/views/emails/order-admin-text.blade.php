@php $o = $order; $a = $o['address'] ?? []; $d = $o['delivery'] ?? []; @endphp
🛒 لديك طلب جديد: {{ $o['number'] }}

العميل: {{ $o['customer']['name'] }}
الجوال: {{ $o['customer']['phone'] }}
البريد: {{ $o['customer']['email'] ?: '—' }}
طلبات سابقة: {{ $extra['previous_orders'] ?? 0 }}

الشحن: {{ implode('، ', array_filter([$a['country_name'] ?? null, $a['governorate'] ?? null, $a['city'] ?? null, $a['area'] ?? null, !empty($a['block']) ? 'قطعة '.$a['block'] : null, !empty($a['street']) ? 'شارع '.$a['street'] : null, !empty($a['avenue']) ? 'جادة '.$a['avenue'] : null, !empty($a['building']) ? 'منزل '.$a['building'] : null])) }}
التوصيل: {{ $d['label'] ?? '—' }} {{ !empty($d['eta']) ? '('.$d['eta'].')' : '' }} — المتوقع: {{ $delivery ?: '—' }}

المنتجات:
@foreach($o['items'] as $i => $it)
- {{ $it['name'] }}{{ empty($it['variant']) ? '' : ' — '.$it['variant'] }} (SKU {{ $it['sku'] }}) × {{ $it['qty'] }} = {{ number_format($it['total'], 3) }} د.ك @if(isset($extra['stock'][$i]['stock'])) — المتبقي: {{ $extra['stock'][$i]['stock'] }} @endif

@endforeach
المجموع الفرعي: {{ number_format($o['subtotal'], 3) }} د.ك
@if($o['discount'] > 0)
الخصم{{ $o['coupon'] ? ' ('.$o['coupon'].')' : '' }}: − {{ number_format($o['discount'], 3) }} د.ك
@endif
التوصيل: {{ $o['shipping_fee'] > 0 ? number_format($o['shipping_fee'], 3).' د.ك' : 'مجاني' }}
الإجمالي: {{ number_format($o['total'], 3) }} د.ك
الدفع: {{ $o['payment_label'] }} ({{ $o['payment_status_ar'] }})
@if(!empty($o['notes']))

ملاحظات العميل: {{ $o['notes'] }}
@endif

فتح الطلب: {{ $viewUrl }}
