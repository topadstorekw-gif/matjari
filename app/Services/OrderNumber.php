<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * أرقام الطلبات: 6 أرقام عشوائية بدون أحرف أو شرطات (مثل 482915)
 * عشوائية حتى لا يُعرف عدد الطلبات من الرقم، وفريدة لكل طلب.
 */
class OrderNumber
{
    /** رقم جديد غير مستخدم */
    public static function generate(): string
    {
        for ($i = 0; $i < 50; $i++) {
            $n = (string) random_int(100000, 999999);
            if (! DB::table('orders')->where('order_number', $n)->exists()) {
                return $n;
            }
        }

        // احتياط نادر جداً (امتلاء الأرقام): رقم أطول
        return (string) random_int(1000000, 9999999);
    }

    /** يضع رقماً جديداً للطلب (مع إعادة المحاولة لو تعارض مع طلب حُفظ بنفس اللحظة) */
    public static function assign(int $orderId): string
    {
        for ($i = 0; $i < 5; $i++) {
            $n = self::generate();
            try {
                DB::table('orders')->where('id', $orderId)->update(['order_number' => $n]);

                return $n;
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                continue;
            }
        }
        throw new \RuntimeException('تعذّر إنشاء رقم للطلب');
    }

    /** رقم الطلب للعرض */
    public static function of(object $o): string
    {
        return (string) ($o->order_number ?: $o->id);
    }

    /** رقم قديم من النوع M-1001 */
    public static function isOld(string $number): bool
    {
        return (bool) preg_match('/^M-?\d+$/i', trim($number));
    }

    /**
     * يبحث عن طلب برقمه. الأرقام القديمة M-1001 تبقى للروابط المرسلة سابقاً فقط (معها مفتاح الرابط أو حساب صاحب الطلب)؛
     * أي صفحة تفتح الطلب بالرقم وحده ترفضها بـ isOld أولاً.
     */
    public static function find(string $number): ?object
    {
        $number = trim($number);
        if (preg_match('/^M-?(\d{4,})$/i', $number, $m)) {
            return DB::table('orders')->where('order_number', 'M-'.$m[1])->first()
                ?? DB::table('orders')->find((int) $m[1] - 1000);
        }

        return $number !== '' ? DB::table('orders')->where('order_number', $number)->first() : null;
    }
}
