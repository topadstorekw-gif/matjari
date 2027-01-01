<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * رابط صفحة دخول لوحة التحكم: /admin افتراضياً، أو رابط سري يختاره المالك (مثل /manage-k7x9q2m4)
 * مع الرابط السري: /admin تعطي «الصفحة غير موجودة»، وطلب الدخول لا يُقبل إلا من الرابط السري.
 * للطوارئ (نسيت الرابط): ADMIN_PATH=رابط-جديد في ملف .env يتقدّم على المحفوظ في لوحة التحكم.
 */
class AdminGate
{
    public const DEFAULT = 'admin';

    /** مسارات المتجر التي لا يجوز استخدامها كرابط سري */
    public const RESERVED = ['admin', 'api', 'account', 'cart', 'checkout', 'dashboard', 'order', 'track', 'search', 'brands', 'deals', 'products',
        'p', 'c', 'b', 'h', 'page', 'item', 'css', 'js', 'images', 'uploads', 'vendor', 'storage', 'install', 'index', 'sitemap', 'robots', 'up', 'links', 'systempos', 'SYSTEMPOS', 'r', 'po'];

    public static function path(): string
    {
        $env = trim((string) config('app.admin_path'), '/ ');
        if ($env !== '') {
            return $env;
        }
        $saved = (string) (app(Settings::class)->get('security')['admin_path'] ?? '');

        return $saved !== '' ? $saved : self::DEFAULT;
    }

    public static function isSecret(): bool
    {
        return self::path() !== self::DEFAULT;
    }

    /** هل الطلب جاء من صفحة الدخول الصحيحة؟ */
    public static function check(?string $gate): bool
    {
        return hash_equals(self::path(), trim((string) $gate, '/ '));
    }

    /** رابط عشوائي صعب التخمين */
    public static function random(): string
    {
        return 'manage-'.Str::lower(Str::random(12));
    }

    /** يرجع رسالة خطأ إذا كان الرابط غير صالح */
    public static function invalid(string $path): ?string
    {
        if (! preg_match('/^[a-z0-9][a-z0-9_-]{7,63}$/', $path)) {
            return 'الرابط من 8 إلى 64 حرفاً: أحرف إنجليزية صغيرة وأرقام و - فقط.';
        }
        if (in_array($path, self::RESERVED, true)) {
            return 'هذا الرابط محجوز للمتجر، اختر غيره.';
        }

        return null;
    }
}
