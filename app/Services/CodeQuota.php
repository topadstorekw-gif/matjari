<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * سقف رسائل الرموز والروابط (الدخول، استعادة كلمة المرور، تتبع الطلب) فوق حد «مرة كل دقيقة» وحد الـ IP:
 * - لكل رقم أو بريد في اليوم، مهما تغيّر الجهاز أو الشبكة.
 * - لرموز واتساب في المتجر كله في الساعة (حماية رقم المتجر من الحظر)، مع تنبيه المالك.
 * يُحسب قبل البحث عن الحساب، فلا يكشف الرد هل الرقم أو البريد مسجّل.
 */
class CodeQuota
{
    public const WHATSAPP_DAILY = 8;

    public const EMAIL_DAILY = 10;

    public const WHATSAPP_HOURLY = 100;

    private const HOUR_KEY = 'code-hour:whatsapp';

    /** null = مسموح (ويُحسب)، وإلا سبب الرفض للعميل */
    public static function whatsapp(string $phone): ?string
    {
        $key = self::phoneKey($phone);
        if (RateLimiter::tooManyAttempts($key, self::WHATSAPP_DAILY)) {
            return 'وصلت الحد اليومي لرموز واتساب على هذا الرقم. حاول غداً، أو استخدم البريد الإلكتروني.';
        }
        if (RateLimiter::tooManyAttempts(self::HOUR_KEY, self::WHATSAPP_HOURLY)) {
            return 'رموز واتساب متوقفة مؤقتاً لكثرة الطلبات. حاول بعد قليل، أو استخدم البريد الإلكتروني.';
        }
        RateLimiter::hit($key, 24 * 3600);

        return null;
    }

    /** تعذّر الإرسال: لا يُحسب على العميل (فقط حيث الإرسال لأي رقم، حتى لا يكشف العدّ هل الرقم مسجّل) */
    public static function whatsappFailed(string $phone): void
    {
        RateLimiter::decrement(self::phoneKey($phone), 24 * 3600);
    }

    private static function phoneKey(string $phone): string
    {
        return 'code-day:wa:'.sha1(substr(preg_replace('/\D/', '', $phone), -8));
    }

    public static function email(string $email): ?string
    {
        $key = 'code-day:mail:'.sha1(mb_strtolower(trim($email)));
        if (RateLimiter::tooManyAttempts($key, self::EMAIL_DAILY)) {
            return 'وصلت الحد اليومي للرسائل على هذا البريد. حاول غداً أو تواصل معنا.';
        }
        RateLimiter::hit($key, 24 * 3600);

        return null;
    }

    /** بعد إرسال رمز فعلاً على واتساب: يُحسب في سقف المتجر، وعند الوصول له ننبّه المالك مرة واحدة */
    public static function whatsappSent(): void
    {
        if (RateLimiter::hit(self::HOUR_KEY, 3600) !== self::WHATSAPP_HOURLY) {
            return;
        }
        Log::warning('[أمان] توقفت رموز واتساب مؤقتاً: وصل المتجر '.self::WHATSAPP_HOURLY.' رمز خلال ساعة');
        Apns::later('pos_alert', '⚠️ رموز واتساب كثيرة', 'أُرسل '.self::WHATSAPP_HOURLY.' رمز خلال ساعة، فتوقف إرسال الرموز مؤقتاً لحماية رقم المتجر. يرجع تلقائياً خلال ساعة.', ['kind' => 'codes'], null, ['owner']);
    }
}
