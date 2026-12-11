<?php

namespace App\Services;

/**
 * قراءة نص المتصفح (User-Agent) إلى معلومات مفهومة: نوع الجهاز، النظام وإصداره، المتصفح وإصداره، طراز الجوال،
 * والتطبيق الذي فُتح منه الرابط (متصفح إنستغرام/تيك توك/سناب … الداخلي).
 */
class UserAgent
{
    public static function parse(string $ua): array
    {
        $m = [];
        $os = null;
        $osv = null;
        $type = 'desktop';
        if (preg_match('/iPad|Macintosh.*Mobile/', $ua)) {
            [$os, $type] = ['iPadOS', 'tablet'];
            $osv = preg_match('/OS (\d+[_.]\d+(?:[_.]\d+)?)/', $ua, $m) ? str_replace('_', '.', $m[1]) : null;
        } elseif (preg_match('/iPhone|iPod/', $ua)) {
            [$os, $type] = ['iOS', 'mobile'];
            $osv = preg_match('/OS (\d+[_.]\d+(?:[_.]\d+)?)/', $ua, $m) ? str_replace('_', '.', $m[1]) : null;
        } elseif (str_contains($ua, 'Android')) {
            $os = 'Android';
            $type = str_contains($ua, 'Mobile') ? 'mobile' : 'tablet';
            $osv = preg_match('/Android (\d+(?:\.\d+)?)/', $ua, $m) ? $m[1] : null;
        } elseif (str_contains($ua, 'Windows')) {
            $os = 'Windows';
            $osv = preg_match('/Windows NT (\d+\.\d+)/', $ua, $m) ? (['10.0' => '10/11', '6.3' => '8.1', '6.2' => '8', '6.1' => '7'][$m[1]] ?? $m[1]) : null;
        } elseif (str_contains($ua, 'Mac OS X')) {
            $os = 'macOS';
            $osv = preg_match('/Mac OS X (\d+[_.]\d+)/', $ua, $m) ? str_replace('_', '.', $m[1]) : null;
        } elseif (str_contains($ua, 'CrOS')) {
            $os = 'ChromeOS';
        } elseif (str_contains($ua, 'Linux')) {
            $os = 'Linux';
        }

        // طراز جوال أندرويد: «Android 14; SM-S918B Build/…»
        $model = null;
        if ($os === 'Android' && preg_match('/Android [\d.]+;(?:\s*[a-z]{2}[-_][a-z]{2};)?\s*([^;)]+?)(?:\s+Build\/|\)|;)/i', $ua, $m)) {
            $model = trim($m[1]) !== 'K' ? trim($m[1]) : null;   // Chrome الحديث يخفي الطراز بحرف K
        }
        if ($os === 'iOS') {
            $model = 'iPhone';
        }

        $browsers = [
            ['Edge', '/Edg(?:e|A|iOS)?\/([\d.]+)/'], ['Opera', '/(?:OPR|OPT)\/([\d.]+)/'], ['Samsung Internet', '/SamsungBrowser\/([\d.]+)/'],
            ['Huawei', '/HuaweiBrowser\/([\d.]+)/'], ['Firefox', '/(?:Firefox|FxiOS)\/([\d.]+)/'], ['Chrome', '/(?:CriOS|Chrome)\/([\d.]+)/'],
            ['Safari', '/Version\/([\d.]+).*Safari/'],
        ];
        $browser = null;
        $bv = null;
        foreach ($browsers as [$name, $re]) {
            if (preg_match($re, $ua, $m)) {
                [$browser, $bv] = [$name, explode('.', $m[1])[0]];
                break;
            }
        }

        $inApp = self::inApp($ua);
        if ($inApp) {
            $browser = null;
            $bv = null;
        }

        return [
            'type' => $type,
            'os' => $os, 'os_version' => $osv,
            'browser' => $browser, 'browser_version' => $bv,
            'model' => $model,
            'in_app' => $inApp,
            'bot' => Activity::isBot($ua),
        ];
    }

    /** التطبيق الذي فتح الرابط بمتصفحه الداخلي */
    public static function inApp(string $ua): ?string
    {
        return match (true) {
            str_contains($ua, 'Instagram') => 'instagram',
            (bool) preg_match('/FBAN|FBAV|FB_IAB|FBIOS/', $ua) => 'facebook',
            str_contains($ua, 'Snapchat') => 'snapchat',
            (bool) preg_match('/musical_ly|BytedanceWebview|TikTok|trill_/i', $ua) => 'tiktok',
            str_contains($ua, 'WhatsApp') => 'whatsapp',
            (bool) preg_match('/Twitter|TwitterAndroid/', $ua) => 'x',
            (bool) preg_match('/\bLine\//', $ua) => 'line',
            (bool) preg_match('/Telegram/i', $ua) => 'telegram',
            default => null,
        };
    }

    /** وصف عربي قصير: «آيفون · iOS 17.2 · Safari 17» */
    public static function describe(array $p): string
    {
        $dev = match ($p['os']) {
            'iOS' => 'آيفون', 'iPadOS' => 'آيباد', 'Android' => $p['type'] === 'tablet' ? 'تابلت أندرويد' : 'جوال أندرويد',
            'Windows', 'macOS', 'Linux', 'ChromeOS' => 'كمبيوتر', default => 'جهاز',
        };
        $parts = [$dev];
        if ($p['os']) {
            $parts[] = trim($p['os'].' '.($p['os_version'] ?? ''));
        }
        if (! empty($p['in_app'])) {
            $parts[] = 'متصفح '.(TrafficSource::CHANNELS[$p['in_app']] ?? $p['in_app']).' الداخلي';
        } elseif ($p['browser']) {
            $parts[] = trim($p['browser'].' '.($p['browser_version'] ?? ''));
        }

        return implode(' · ', $parts);
    }
}
