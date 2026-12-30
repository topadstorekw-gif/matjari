المنتج الذي طلبته عاد للمخزون!

{{ $product['name'] }}
السعر: {{ number_format($product['price'], 3) }} د.ك

اطلبه الآن: {{ $product['url'] }}

هذا إشعار لمرة واحدة. إذا نفد المنتج مرة أخرى، اطلب إشعاراً جديداً من صفحة المنتج.
{{ $storeName }} — {{ $storeUrl }}
@include('emails.partials.app-text', ['name' => $storeName])
