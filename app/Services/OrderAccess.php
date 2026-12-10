<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

/**
 * من يستطيع فتح رابط الطلب (/order?n=&k=) وفاتورته PDF:
 * - أول 24 ساعة من وقت الطلب: أي شخص معه الرابط (صفحة «تم الطلب بنجاح»).
 * - بعدها: صاحب الطلب المسجّل دخوله، أو المدير، أو من تحقق من الطلب في صفحة «تتبع طلبك» (إذن في الجلسة لساعات).
 */
class OrderAccess
{
    public const OPEN_HOURS = 24;     // مدة عمل الرابط بدون تسجيل دخول

    public const GRANT_HOURS = 12;    // مدة الإذن بعد التحقق في صفحة التتبع

    private const KEY = 'order_access';

    public static function allowed(object $o): bool
    {
        if (CarbonImmutable::parse($o->created_at)->addHours(self::OPEN_HOURS)->isFuture()) {
            return true;
        }
        $c = Auth::guard('customer')->user();
        if ($c && $o->customer_id && (int) $o->customer_id === (int) $c->id) {
            return true;
        }
        if (Auth::guard('admin')->check()) {
            return true;
        }

        return self::granted((int) $o->id);
    }

    public static function granted(int $id): bool
    {
        $grants = session(self::KEY, []);

        return isset($grants[$id]) && $grants[$id] > time();
    }

    /** إذن مؤقت لهذه الطلبات في جلسة المتصفح (بعد التحقق بالجوال أو البريد) */
    public static function grant(array $ids): void
    {
        $now = time();
        $grants = array_filter(session(self::KEY, []), fn ($t) => $t > $now);
        foreach ($ids as $id) {
            $grants[(int) $id] = $now + self::GRANT_HOURS * 3600;
        }
        // حد أعلى حتى لا تكبر الجلسة
        arsort($grants);
        session([self::KEY => array_slice($grants, 0, 100, true)]);
    }
}
