<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

/** عناوين IP المحظورة (عنوان واحد أو نطاق CIDR) — القائمة محفوظة في الكاش لسرعة الفحص مع كل طلب */
class IpBlocks
{
    private const CACHE = 'ip_blocks:list';

    /** @return string[] */
    public static function list(): array
    {
        try {
            return Cache::rememberForever(self::CACHE, fn () => DB::table('ip_blocks')->pluck('ip')->all());
        } catch (\Throwable) {
            return [];   // قبل تشغيل التحديث (الجدول غير موجود)
        }
    }

    /** المدخل المطابق لهذا العنوان (أو null) */
    public static function match(string $ip): ?string
    {
        $list = self::list();
        if (! $list || $ip === '') {
            return null;
        }
        foreach ($list as $entry) {
            if (IpUtils::checkIp($ip, $entry)) {
                return $entry;
            }
        }

        return null;
    }

    public static function isBlocked(string $ip): bool
    {
        return self::match($ip) !== null;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /** صيغة صحيحة: IPv4 أو IPv6، أو نطاق CIDR (/8 على الأقل لـ IPv4 و /32 لـ IPv6 حتى لا يُحظر الإنترنت كله بالخطأ) */
    public static function normalize(string $v): ?string
    {
        $v = strtolower(trim($v));
        if (filter_var($v, FILTER_VALIDATE_IP)) {
            return $v;
        }
        if (preg_match('#^([0-9a-f:.]+)/(\d{1,3})$#', $v, $m) && filter_var($m[1], FILTER_VALIDATE_IP)) {
            $v6 = str_contains($m[1], ':');
            $bits = (int) $m[2];
            if ($v6 ? ($bits >= 32 && $bits <= 128) : ($bits >= 8 && $bits <= 32)) {
                return $m[1].'/'.$bits;
            }
        }

        return null;
    }
}
