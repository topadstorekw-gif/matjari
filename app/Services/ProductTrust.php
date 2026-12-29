<?php

namespace App\Services;

/**
 * صف المزايا وبطاقة «اسأل عن المنتج على واتساب» تحت أزرار الشراء في صفحة المنتج بالمتجر — نفس تصميم التطبيق
 * (product_screen.dart: _Perks و_WhatsAppButton، ونفس نص الرسالة). يرسمها الخادم كاملة ولا يلمسها الجافاسكربت.
 */
class ProductTrust
{
    /** «الدفع عند الاستلام» يظهر فقط إذا مفعّل في بوابات الدفع */
    public static function perks(bool $cod): string
    {
        $items = array_filter([
            ['truck', 'توصيل سريع', 'M20 8h-3V4H3c-1.1 0-2 .9-2 2v11h2c0 1.66 1.34 3 3 3s3-1.34 3-3h6c0 1.66 1.34 3 3 3s3-1.34 3-3h2v-5l-3-4zM6 18.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zm13.5-9 1.96 2.5H17V9.5h2.5zm-1.5 9c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z'],
            $cod ? ['cod', 'الدفع عند الاستلام', 'M19 14V6c0-1.1-.9-2-2-2H3c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zm-9-1c-1.66 0-3-1.34-3-3s1.34-3 3-3 3 1.34 3 3-1.34 3-3 3zm13-6v11c0 1.1-.9 2-2 2H4v-2h17V7h2z'] : null,
            ['orig', 'أصلي 100%', 'M9.68 13.69 12 11.93l2.31 1.76-.88-2.85L15.75 9h-2.84L12 6.19 11.09 9H8.25l2.31 1.84-.88 2.85zM20 10c0-4.42-3.58-8-8-8s-8 3.58-8 8c0 2.03.76 3.87 2 5.28V23l6-2 6 2v-7.72c1.24-1.41 2-3.25 2-5.28zm-8-6c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6 2.69-6 6-6z'],
        ]);

        return '<ul class="pd-pk" id="pdPerks">'.implode('', array_map(fn ($i) => '<li class="pk-'.$i[0].'"><i><svg viewBox="0 0 24 24" aria-hidden="true"><path d="'.$i[2].'"/></svg></i>'.$i[1].'</li>', $items)).'</ul>';
    }

    /** بدون رقم واتساب في المتجر: لا بطاقة */
    public static function whatsapp(?string $number, string $name, string $url): string
    {
        if (! $number) {
            return '';
        }
        $href = 'https://wa.me/'.$number.'?text='.rawurlencode("مرحباً، أستفسر عن هذا المنتج:\n{$name}\n{$url}");
        $ic = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.6a9.3 9.3 0 0 0-8 14.1L2.7 21.3l4.7-1.2A9.3 9.3 0 1 0 12 2.6z"/>' .'<path class="pd-wa-f" d="M8.6 7.3c.2-.4.4-.4.7-.4h.5c.2 0 .4 0 .6.4l.8 1.9c.1.2 0 .5-.1.7l-.6.7c-.1.2-.1.4 0 .6a7 7 0 0 0 3.1 2.8c.2.1.4.1.6-.1l.7-.8c.2-.2.4-.2.6-.1l1.9.9c.3.1.4.3.4.5 0 .5-.1 1.1-.5 1.5-.5.5-1.4.9-2.2.8-3.6-.6-6.3-3.3-6.9-6.8-.1-.9.2-1.7.4-2.6z"/></svg>';

        return '<a class="pd-wa" id="pdWa" href="'.e($href).'" target="_blank" rel="noopener nofollow"><span class="pd-wa-i">'.$ic.'</span>'
            .'<span class="pd-wa-t"><b>اسأل عن المنتج على واتساب</b><small>فريقنا يرد عليك بأسرع وقت</small></span><span class="pd-wa-b">راسلنا</span></a>';
    }
}
