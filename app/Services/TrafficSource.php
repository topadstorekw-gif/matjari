<?php

namespace App\Services;

use Illuminate\Http\Request;

/**
 * من أين جاء العميل (جوجل، تيك توك، إنستغرام، واتساب …).
 * عند دخول الزائر من مصدر خارجي (رابط من موقع آخر، أو رابط فيه utm_source/gclid/fbclid/ttclid، أو متصفح تطبيق داخلي)
 * نحفظه في كوكي mj_src مشفّرة 30 يوماً (آخر مصدر غير مباشر)، ثم يُنسخ مع الطلب.
 */
class TrafficSource
{
    public const COOKIE = 'mj_src';

    public const CHANNELS = [
        'google' => 'جوجل', 'google_ads' => 'إعلان جوجل', 'bing' => 'بينغ', 'yahoo' => 'ياهو', 'duckduckgo' => 'DuckDuckGo',
        'tiktok' => 'تيك توك', 'instagram' => 'إنستغرام', 'facebook' => 'فيسبوك', 'snapchat' => 'سناب شات',
        'whatsapp' => 'واتساب', 'x' => 'إكس (تويتر)', 'youtube' => 'يوتيوب', 'telegram' => 'تيليجرام', 'line' => 'لاين',
        'email' => 'البريد', 'bio' => 'صفحة الروابط (Bio)', 'app' => 'تطبيق المتجر', 'admin' => 'لوحة التحكم',
        'referral' => 'موقع آخر', 'direct' => 'دخول مباشر',
    ];

    /** نطاقات المواقع → القناة */
    private const HOSTS = [
        'google' => '/(^|\.)google\.[a-z.]+$|googleusercontent|^com\.google\.android/',
        'bing' => '/(^|\.)bing\.com$/', 'yahoo' => '/(^|\.)yahoo\.[a-z.]+$/', 'duckduckgo' => '/duckduckgo\.com$/',
        'tiktok' => '/(^|\.)tiktok\.com$|tiktokv\.com$/',
        'instagram' => '/(^|\.)instagram\.com$/',
        'facebook' => '/(^|\.)facebook\.com$|(^|\.)fb\.(me|com)$|messenger\.com$/',
        'snapchat' => '/snapchat\.com$|sc-static\.net$/',
        'whatsapp' => '/(^|\.)whatsapp\.(com|net)$|^wa\.me$/',
        'x' => '/^t\.co$|(^|\.)(twitter|x)\.com$/',
        'youtube' => '/(^|\.)youtube\.com$|^youtu\.be$/',
        'telegram' => '/^t\.me$|telegram\.(org|me)$/',
        'email' => '/mail\.google\.com$|outlook\.(live|office)\.com$|mail\.yahoo\.com$/',
    ];

    /** utm_source المكتوب في الرابط → القناة */
    private const UTM = [
        'google' => 'google', 'adwords' => 'google_ads', 'tiktok' => 'tiktok', 'tt' => 'tiktok', 'ig' => 'instagram', 'instagram' => 'instagram',
        'fb' => 'facebook', 'facebook' => 'facebook', 'meta' => 'facebook', 'snapchat' => 'snapchat', 'snap' => 'snapchat', 'sc' => 'snapchat',
        'whatsapp' => 'whatsapp', 'wa' => 'whatsapp', 'twitter' => 'x', 'x' => 'x', 'youtube' => 'youtube', 'yt' => 'youtube',
        'telegram' => 'telegram', 'email' => 'email', 'newsletter' => 'email', 'bing' => 'bing', 'bio' => 'bio',
    ];

    public static function label(?string $ch): string
    {
        return self::CHANNELS[$ch ?? 'direct'] ?? (string) $ch;
    }

    public static function channelOfHost(string $host): string
    {
        $host = strtolower(preg_replace('/^www\./', '', $host));
        foreach (self::HOSTS as $ch => $re) {
            if (preg_match($re, $host)) {
                return $ch;
            }
        }

        return 'referral';
    }

    /** مصدر خارجي في هذا الطلب للصفحة (null = دخول داخلي أو مباشر بدون معلومات) */
    public static function detect(Request $request): ?array
    {
        $q = fn ($k) => mb_substr(trim((string) $request->query($k, '')), 0, 80) ?: null;
        $utm = array_filter(['source' => $q('utm_source'), 'medium' => $q('utm_medium'), 'campaign' => $q('utm_campaign'), 'content' => $q('utm_content'), 'term' => $q('utm_term')]);
        $refHost = strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));
        $self = strtolower($request->getHost());
        $external = $refHost !== '' && $refHost !== $self && preg_replace('/^www\./', '', $refHost) !== preg_replace('/^www\./', '', $self);
        $click = match (true) {
            $request->query->has('gclid') || $request->query->has('gbraid') || $request->query->has('wbraid') => 'gclid',
            $request->query->has('ttclid') => 'ttclid', $request->query->has('fbclid') => 'fbclid',
            $request->query->has('ScCid') || $request->query->has('sccid') => 'sccid', default => null,
        };
        $inApp = UserAgent::inApp((string) $request->userAgent());

        $ch = null;
        if ($click === 'gclid') {
            $ch = 'google_ads';
        } elseif (! empty($utm['source'])) {
            $s = strtolower($utm['source']);
            $ch = self::UTM[$s] ?? (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $s) ? self::channelOfHost($s) : 'referral');
            if (($utm['medium'] ?? '') === 'email') {
                $ch = 'email';
            }
        } elseif ($click === 'ttclid') {
            $ch = 'tiktok';
        } elseif ($click === 'sccid') {
            $ch = 'snapchat';
        } elseif ($external) {
            $ch = self::channelOfHost($refHost);
            // إنستغرام وفيسبوك يرسلان نفس fbclid: المتصفح الداخلي يحدد أيهما
            if ($ch === 'facebook' && $inApp === 'instagram') {
                $ch = 'instagram';
            }
        } elseif ($click === 'fbclid') {
            $ch = $inApp === 'instagram' ? 'instagram' : 'facebook';
        } elseif ($inApp) {
            $ch = $inApp;
        }
        if (! $ch) {
            return null;
        }

        return array_filter([
            'ch' => $ch,
            'ref' => $external ? mb_substr($refHost, 0, 100) : null,
            'utm' => $utm ?: null,
            'click' => $click,
            'land' => mb_substr('/'.ltrim($request->path(), '/'), 0, 150),
            'at' => now()->toIso8601String(),
        ]);
    }

    public static function fromCookie(Request $request): ?array
    {
        $v = json_decode((string) $request->cookie(self::COOKIE), true);

        return is_array($v) && isset($v['ch'], self::CHANNELS[$v['ch']]) ? $v : null;
    }
}
