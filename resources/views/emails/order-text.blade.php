@php $d = $delivery; @endphp
{{ $title }}

{{ $intro }}

رقم الطلب: {{ $order['number'] }}
الحالة: {{ $order['status_ar'] }}
@if($note)
رسالة من المتجر: {{ $note }}
@endif
@if(!empty($order['shipment']) && !in_array($order['status'], ['cancelled', 'refunded'], true))
{{ \App\Services\Shipment::text($order['shipment']) }}
@endif
@if($d)
التوصيل المتوقع: {{ $d }}
@endif

المنتجات:
@foreach($order['items'] as $it)
- {{ $it['name'] }}{{ empty($it['variant']) ? '' : ' — '.$it['variant'] }} × {{ $it['qty'] }} = {{ number_format($it['total'], 3) }} د.ك
@endforeach

المجموع الفرعي: {{ number_format($order['subtotal'], 3) }} د.ك
@if($order['discount'] > 0)
الخصم: − {{ number_format($order['discount'], 3) }} د.ك
@endif
التوصيل: {{ $order['shipping_fee'] > 0 ? number_format($order['shipping_fee'], 3).' د.ك' : 'مجاني' }}
الإجمالي: {{ number_format($order['total'], 3) }} د.ك
الدفع: {{ $order['payment_label'] }} ({{ $order['payment_status_ar'] }})

عرض الطلب والفاتورة: {{ $viewUrl }}

{{ $order['store']['name'] }} — {{ $order['store']['url'] }}
@include('emails.partials.app-text', ['name' => $order['store']['name']])
