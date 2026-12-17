<?php

namespace App\Services\Systempos;

use App\Services\Settings;

/**
 * إعدادات نقطة البيع (Settings «systempos») مع القيم الافتراضية.
 * تُعدَّل من /systempos ← الإعدادات (PUT systempos/settings، للمالك والمدير).
 */
class PosConfig
{
    public const DEFAULTS = [
        // عمولة كي نت والبطاقات (161): نسبة % + مبلغ ثابت لكل عملية
        'fees' => ['knet_pct' => 0, 'knet_fixed' => 0, 'card_pct' => 0, 'card_fixed' => 0, 'online_knet' => true],
        // تكلفة التوصيل الفعلية الافتراضية لطلب أونلاين بالتوصيل (160) — تُعدَّل لكل طلب
        // ألوان هامش الربح (114): أحمر أقل من low%، أصفر أقل من mid%، أخضر غير ذلك
        'margin' => ['low' => 10, 'mid' => 25],
        // الطلبات الأونلاين في الأرباح (159): all = كل الطلبات غير الملغية، completed = المكتملة فقط
        'online_profit' => 'all',
        // التقرير اليومي على واتساب (118)
        // التقريب (53): none | 0.005 | 0.010 | 0.050 | 0.100 ، nearest | down
        'rounding' => ['step' => 'none', 'mode' => 'nearest'],
        // البيع بأقل من التكلفة (64): block = ممنوع (المدير يتجاوز بسبب) | warn = تنبيه | allow
        'below_cost' => 'block',
        // الإيصال (77–82)
        'receipt' => [
            'paper' => '80',                 // 80 | 58 | a4
            'show_logo' => true, 'show_qr' => true, 'show_barcode' => true, 'show_cashier' => true, 'show_customer' => true,
            'header_ar' => '', 'header_en' => '', 'footer_ar' => 'شكراً لزيارتكم', 'footer_en' => 'Thank you for your visit',
            'phone' => '', 'address_ar' => '', 'address_en' => '', 'tax_no' => '',
            'policy_ar' => '', 'policy_en' => '',
            'lang' => 'ar',                  // ar | en | both
            'copies' => 1,
            'auto_print' => true,            // يطبع تلقائياً بعد الدفع (189 يحفظ اختيار الكاشير)
            'whatsapp_text' => "شكراً لتسوقك من {store}\nفاتورة رقم {number}\nالإجمالي: {total} د.ك\n{link}",
        ],
        // الكاشير والأمان (129–131، 167، 204، 205)
        'pin' => ['required' => false, 'idle_minutes' => 10],
        // تنبيه المالك (132) وإشعار لكل بيعة (144)
        'alerts' => ['discount_pct' => 20, 'void' => true, 'below_cost' => true, 'sale_push' => true, 'whatsapp' => false],
        // البيع (31–38)
        'sell' => ['big_touch' => false, 'show_images' => true, 'quick' => [], 'credit' => true, 'require_customer_credit' => true],
        // المحل: أسعار مختلفة عن الموقع (66)
        // «باقي 2 فقط» في المتجر (197)
        'few_left' => ['enabled' => true, 'max' => 3],
        // قفل الشهر (166): لا تعديل على العمليات قبل هذا التاريخ (Y-m-d) — يُقفل حتى نهاية الشهر
        'locked_until' => null,
        // المرتجع (76)
        'returns' => ['days' => 14],
        // شكل الصفحة الرئيسية للوحة التحكم: list = القائمة (الحالي) | tiles = المربعات
        'home_layout' => 'list',
        // واتساب
        'wa' => [
            'debt' => "مرحباً {name}\nنذكّرك بالمبلغ المستحق لدى {store}: {amount} د.ك\nشكراً لك",
            // بعد تحصيل المبلغ: {status} = «الفاتورة X مدفوعة بالكامل ✅» أو «المتبقي عليك: Y د.ك»
            'paid' => "مرحباً {name} 👋\nتم استلام مبلغ {amount} د.ك\n{status}\nشكراً لك على تعاملك مع {store} 🌹",
        ],
    ];

    public static function get(): array
    {
        return array_replace_recursive(self::DEFAULTS, app(Settings::class)->get('systempos'));
    }

    public static function set(array $value): array
    {
        $merged = array_replace_recursive(self::get(), $value);
        // القوائم تُستبدل كاملة (لا تُدمج بالفهرس)
        foreach ([['sell', 'quick']] as [$a, $b]) {
            if (isset($value[$a][$b])) {
                $merged[$a][$b] = array_values($value[$a][$b]);
            }
        }
        app(Settings::class)->set('systempos', $merged);

        return $merged;
    }

    /** يقرّب المبلغ حسب الإعداد (53) */
    public static function round(float $amount, ?array $cfg = null): float
    {
        $r = ($cfg ?? self::get())['rounding'];
        $step = (float) ($r['step'] === 'none' ? 0 : $r['step']);
        if ($step <= 0) {
            return round($amount, 3);
        }
        $n = $amount / $step;
        $n = $r['mode'] === 'down' ? floor($n + 1e-9) : round($n);

        return round($n * $step, 3);
    }

    /** عمولة طريقة الدفع (161) */
    public static function fee(string $method, float $amount, ?array $cfg = null): float
    {
        $f = ($cfg ?? self::get())['fees'];
        if ($amount <= 0 || ! in_array($method, ['knet', 'card'], true)) {
            return 0.0;
        }

        return round($amount * (float) $f[$method.'_pct'] / 100 + (float) $f[$method.'_fixed'], 3);
    }

    /** هل التاريخ داخل فترة مقفلة؟ (166) */
    public static function locked(?string $date): bool
    {
        $l = self::get()['locked_until'];

        return $l && $date && substr($date, 0, 10) <= $l;
    }
}
