<?php

namespace App\Services\Systempos;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** رمز QR بصيغة SVG (الإيصال 81، ملصقات الرف 97، بطاقة الصيانة) — بدون خدمات خارجية */
class Qr
{
    public static function svg(string $text): string
    {
        $o = new QROptions(['outputType' => 'svg', 'outputBase64' => false, 'addQuietzone' => true, 'quietzoneSize' => 1,
            'svgAddXmlHeader' => false, 'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M]);

        return (new QRCode($o))->render($text);
    }

    public static function dataUri(string $text): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($text));
    }
}
