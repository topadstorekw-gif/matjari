<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * تنبيه «خارج أوقات عمل التوصيل» في السلة وصفحة الدفع.
 * المدير يحدد فترة ظهور التنبيه (من/إلى بتوقيت الكويت، وقد تعبر منتصف الليل مثل 23:00 ← 14:00) والنص والدول.
 */
class DeliveryHours
{
    public const TZ = 'Asia/Kuwait';

    public function __construct(private Settings $settings) {}

    public function config(): array
    {
        return $this->settings->get('delivery_hours');
    }

    private static function minutes(string $hm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hm.':0'));

        return ($h % 24) * 60 + ($m % 60);
    }

    /** هل الوقت المعطى داخل فترة التنبيه؟ (البداية داخلة، النهاية خارجة) */
    public static function inWindow(string $from, string $to, CarbonImmutable $at): bool
    {
        $f = self::minutes($from);
        $t = self::minutes($to);
        $n = $at->hour * 60 + $at->minute;
        if ($f === $t) {
            return false;
        }

        return $f < $t ? ($n >= $f && $n < $t) : ($n >= $f || $n < $t);
    }

    /** ثوانٍ حتى يتغير الظهور (لتحديث الصفحة المفتوحة) */
    public static function secondsToFlip(string $from, string $to, CarbonImmutable $at): int
    {
        $target = self::inWindow($from, $to, $at) ? $to : $from;
        [$h, $m] = array_map('intval', explode(':', $target.':0'));
        $next = $at->setTime($h % 24, $m % 60);
        if ($next->lessThanOrEqualTo($at)) {
            $next = $next->addDay();
        }

        return max(1, $next->getTimestamp() - $at->getTimestamp());
    }

    /** «2:00 م» */
    public static function label(string $hm): string
    {
        [$h, $m] = array_map('intval', explode(':', $hm.':0'));
        $h12 = $h % 12 ?: 12;

        return $h12.':'.str_pad((string) $m, 2, '0', STR_PAD_LEFT).' '.($h < 12 ? 'ص' : 'م');
    }

    /** ما تحتاجه الصفحة: هل التنبيه فعّال الآن، والنص، والدول */
    public function state(?CarbonImmutable $at = null): array
    {
        $c = $this->config();
        $at = ($at ?? CarbonImmutable::now())->setTimezone(self::TZ);
        $message = strtr((string) $c['message'], ['{from}' => self::label($c['from']), '{to}' => self::label($c['to'])]);

        return [
            'enabled' => (bool) $c['enabled'],
            'active' => (bool) $c['enabled'] && self::inWindow($c['from'], $c['to'], $at),
            'flip_in' => self::secondsToFlip($c['from'], $c['to'], $at),
            'message' => $message,
            'countries' => array_values($c['countries'] ?? []),
            'show_cart' => (bool) ($c['show_cart'] ?? true),
            'show_checkout' => (bool) ($c['show_checkout'] ?? true),
        ];
    }

    /** وسم التنبيه في أعلى السلة/الدفع — يُرسم من الخادم حتى لا يظهر ويختفي (أو العكس) بعد التحميل */
    public function banner(string $page): string
    {
        $s = $this->state();
        if (! $s['enabled'] || ! $s[$page === 'cart' ? 'show_cart' : 'show_checkout']) {
            return '';
        }
        // الدولة الافتراضية قبل اختيار العميل هي الكويت؛ الجافاسكربت يعدّل حسب الدولة المختارة
        $visible = $s['active'] && (! $s['countries'] || in_array('KW', $s['countries'], true));

        return '<div class="dh-notice" id="dhNotice" role="status" data-active="'.($s['active'] ? '1' : '0').'" data-flip="'.$s['flip_in'].'"'
            .' data-countries="'.e(implode(',', $s['countries'])).'"'.($visible ? '' : ' hidden').'>'
            .'<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>'
            .'<span>'.nl2br(e($s['message'])).'</span></div>';
    }
}
