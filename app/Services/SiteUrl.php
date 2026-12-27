<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * عنوان المتجر داخل الرسائل المرسلة (بريد، واتساب، إشعارات): يبقى عنوان المتجر الحقيقي مهما كان العنوان
 * الذي وصل به الطلب إلى السيرفر. نتعلمه من المالك نفسه: كل مرة يفتح لوحة التحكم نحفظ العنوان الذي فتحها منه.
 * - قبل أن يُعرف (أول تشغيل): نفس url('/').
 * - الطلب جاء من نفس العنوان (بـ www أو بدونها): نفس url('/') بدون أي تغيير.
 * صفحات الموقع نفسها تبقى على url() كما هي.
 */
class SiteUrl
{
    /** يحفظ العنوان من جلسة المالك في المتصفح (لا يكتب شيئاً إذا لم يتغيّر) */
    public static function learn(Request $request): void
    {
        try {
            $root = rtrim($request->root(), '/');
            $new = ['root' => $root, 'app' => self::app()];
            if (! self::usable($root) || app(Settings::class)->get('site_url') == $new) {
                return;
            }
            app(Settings::class)->set('site_url', $new);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** عنوان المتجر بدون / في آخره */
    public static function root(): string
    {
        $now = rtrim(url('/'), '/');
        $saved = self::saved();

        return $saved === '' || self::host($saved) === self::host($now) ? $now : $saved;
    }

    /** بديل url() داخل الرسائل */
    public static function to(string $path = '/'): string
    {
        return $path === '/' || $path === '' ? self::root() : self::root().'/'.ltrim($path, '/');
    }

    /** رابط جاهز من url() (مثل receipt_url) على عنوان المتجر */
    public static function of(?string $url): ?string
    {
        return $url ? self::to((string) parse_url($url, PHP_URL_PATH)) : null;
    }

    /** بديل URL::temporarySignedRoute داخل الرسائل (نفس التوقيع الذي تتحقق منه الصفحة) */
    public static function signed(string $route, \DateTimeInterface $until, array $params): string
    {
        $root = self::root();
        if ($root === rtrim(url('/'), '/')) {
            return URL::temporarySignedRoute($route, $until, $params);
        }
        URL::forceRootUrl($root);
        URL::forceScheme(parse_url($root, PHP_URL_SCHEME));
        try {
            return URL::temporarySignedRoute($route, $until, $params);
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
    }

    private static function saved(): string
    {
        $s = app(Settings::class)->get('site_url');
        // انتقل المتجر لدومين آخر (APP_URL تغيّر، مثل استعادة نسخة على سيرفر جديد): العنوان المحفوظ قديم
        $r = ($s['app'] ?? self::app()) === self::app() ? ($s['root'] ?? '') : self::app();

        return is_string($r) && self::usable($r) ? $r : '';
    }

    private static function app(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** المضيف والمنفذ بدون www */
    private static function host(string $url): string
    {
        $p = parse_url($url) ?: [];

        return preg_replace('/^www\./', '', strtolower((string) ($p['host'] ?? ''))).':'.($p['port'] ?? '');
    }

    /** دومين حقيقي فقط: ليس localhost ولا رقم IP */
    private static function usable(string $root): bool
    {
        $host = (string) parse_url($root, PHP_URL_HOST);

        return preg_match('#^https?://#i', $root) === 1 && str_contains($host, '.')
            && ! filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) && ! preg_match('/\.(test|local|localhost|internal)$/i', $host);
    }
}
