<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * عنوان IP الحقيقي للزائر بطريقة آمنة:
 * - الافتراضي: عنوان الاتصال المباشر بالسيرفر (REMOTE_ADDR) — لا يمكن للزائر تزويره
 * - خلف Cloudflare: نقرأ CF-Connecting-IP فقط إذا كان الاتصال قادماً فعلاً من شبكة Cloudflare
 * - خلف Reverse Proxy خاص: نقرأ X-Forwarded-For فقط إذا كان الاتصال من عنوان مذكور في TRUSTED_PROXIES (.env)
 * أي رأس IP يرسله الزائر بنفسه يُتجاهل.
 */
class ClientIp
{
    /** نطاقات Cloudflare المنشورة: https://www.cloudflare.com/ips/ */
    public const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public static function get(Request $request): string
    {
        $cached = $request->attributes->get('_client_ip');
        if ($cached) {
            return $cached;
        }
        $remote = self::remote($request);
        $ip = $remote;

        if ($remote !== '' && IpUtils::checkIp($remote, self::CLOUDFLARE)) {
            $cf = trim((string) $request->header('CF-Connecting-IP'));
            if (filter_var($cf, FILTER_VALIDATE_IP)) {
                $ip = $cf;
            }
        } elseif ($remote !== '' && ($trusted = self::trustedProxies()) && IpUtils::checkIp($remote, $trusted)) {
            // نأخذ أول عنوان من اليمين ليس من البروكسيات الموثوقة
            $chain = array_reverse(array_map('trim', explode(',', (string) $request->header('X-Forwarded-For'))));
            foreach ($chain as $hop) {
                if (! filter_var($hop, FILTER_VALIDATE_IP)) {
                    break;
                }
                $ip = $hop;
                if (! IpUtils::checkIp($hop, $trusted)) {
                    break;
                }
            }
        }
        $ip = filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
        $request->attributes->set('_client_ip', $ip);

        return $ip;
    }

    /** دولة الزائر من Cloudflare (CF-IPCountry) — فقط إذا كان الاتصال فعلاً من شبكة Cloudflare */
    public static function country(Request $request): ?string
    {
        $remote = self::remote($request);
        $c = strtoupper(trim((string) $request->header('CF-IPCountry')));

        return $remote !== '' && IpUtils::checkIp($remote, self::CLOUDFLARE) && preg_match('/^[A-Z]{2}$/', $c) && ! in_array($c, ['XX', 'T1'], true) ? $c : null;
    }

    /** عنوان الاتصال المباشر (قبل أن يستبدله RealIp بعنوان الزائر) */
    private static function remote(Request $request): string
    {
        return (string) ($request->attributes->get('_remote_addr') ?? $request->server('REMOTE_ADDR', ''));
    }

    private static function trustedProxies(): array
    {
        $list = (string) config('app.trusted_proxies', '');

        return array_values(array_filter(array_map('trim', explode(',', $list)), fn ($x) => $x !== '' && $x !== '*'));
    }
}
