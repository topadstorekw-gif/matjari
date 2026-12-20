<?php

namespace App\Support;

/** قيمة نصية من الطلب: مصفوفة مثل ?q[]=x تصير نصاً فارغاً بدل خطأ في السيرفر (500) */
class Input
{
    public static function str(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }
}
