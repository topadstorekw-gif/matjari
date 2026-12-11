<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * مصدر الطلب وتفاصيل جهاز العميل (للمدير فقط):
 * المنصة (الموقع / تطبيق أندرويد / تطبيق آيفون / لوحة التحكم)، القناة (جوجل، تيك توك، واتساب …)، IP ودولته،
 * الجهاز والنظام والمتصفح، لغة المتصفح، صفحة الدخول وحملة الإعلان (utm)، وعدد الزيارات قبل الطلب.
 * لا يُحفظ أي شيء حساس (لا كلمات مرور ولا بيانات دفع ولا كوكيز).
 */
class OrderOrigin
{
    public const PLATFORMS = ['web' => 'الموقع', 'android' => 'تطبيق أندرويد', 'ios' => 'تطبيق آيفون', 'admin' => 'لوحة التحكم'];

    public static function available(): bool
    {
        static $ok = null;

        return $ok ??= Schema::hasColumn('orders', 'client_meta');
    }

    /** الأعمدة التي تُحفظ مع الطلب الجديد من المتجر أو التطبيق */
    public static function capture(Request $request, string $platform, ?int $appDeviceId = null): array
    {
        if (! self::available()) {
            return [];
        }
        $ua = mb_substr((string) $request->userAgent(), 0, 400);
        $app = $platform === 'android' || $platform === 'ios';
        $meta = [
            'platform' => $platform,
            'ip_country' => ClientIp::country($request),
            'ua' => $ua,
            'lang' => mb_substr((string) $request->header('Accept-Language'), 0, 40) ?: null,
        ];
        if ($app) {
            $dev = $appDeviceId ? DB::table('app_devices')->where('id', $appDeviceId)->first(['app_version', 'created_at']) : null;
            $clean = fn ($h, $n = 40) => mb_substr(preg_replace('/[^\w .,()\/+-]/u', '', (string) $request->header($h)), 0, $n) ?: null;
            $meta['app'] = array_filter([
                'version' => $clean('X-App-Version', 20) ?? $dev?->app_version,
                'model' => $clean('X-Device-Model'),
                'os_version' => $clean('X-OS-Version', 20),
                'installed_at' => $dev?->created_at,
            ]);
            $channel = 'app';
        } else {
            $meta['device'] = UserAgent::parse($ua);
            $src = TrafficSource::fromCookie($request);
            if (! $src) {
                $src = TrafficSource::detect($request);   // صفحة الطلب نفسها فُتحت من رابط خارجي (نادر)
            }
            $meta['source'] = $src;
            $channel = $src['ch'] ?? 'direct';
            $vid = (string) $request->cookie(Activity::COOKIE);
            if (preg_match('/^[a-f0-9]{32}$/', $vid)) {
                $meta['visitor'] = $vid;
            }
        }

        return ['channel' => $channel, 'client_ip' => ClientIp::get($request), 'client_meta' => json_encode(array_filter($meta, fn ($v) => $v !== null && $v !== []), JSON_UNESCAPED_UNICODE)];
    }

    /** للوحة التحكم: تفاصيل مفهومة */
    public static function present(object $o): array
    {
        $meta = json_decode((string) ($o->client_meta ?? ''), true) ?: [];
        $platform = $o->source ?? ($meta['platform'] ?? null);
        if (! $platform) {
            $platform = DB::table('order_status_history')->where('order_id', $o->id)->orderBy('id')->value('admin_id') ? 'admin' : 'web';
        }
        $channel = $o->channel ?? ($platform === 'admin' ? 'admin' : null);
        $src = $meta['source'] ?? null;
        $dev = $meta['device'] ?? null;
        $out = [
            'platform' => $platform,
            'platform_label' => self::PLATFORMS[$platform] ?? $platform,
            'channel' => $channel,
            'channel_label' => $channel ? TrafficSource::label($channel) : null,
            'first_channel_label' => ! empty($src['first']) && $src['first'] !== $channel ? TrafficSource::label($src['first']) : null,
            'referrer' => $src['ref'] ?? null,
            'utm' => $src['utm'] ?? null,
            'click' => match ($src['click'] ?? null) { 'gclid' => 'إعلان جوجل', 'ttclid' => 'إعلان تيك توك', 'fbclid' => 'رابط من فيسبوك/إنستغرام', 'sccid' => 'إعلان سناب شات', default => null },
            'landing' => $src['land'] ?? null,
            'source_at' => $src['at'] ?? null,
            'ip' => $o->client_ip ?? null,
            'ip_country' => $meta['ip_country'] ?? null,
            'ip_blocked' => ! empty($o->client_ip) && Schema::hasTable('ip_blocks') ? DB::table('ip_blocks')->where('ip', $o->client_ip)->exists() : false,
            'device' => $dev ? UserAgent::describe($dev) : null,
            'device_type' => $dev['type'] ?? null,
            'model' => $dev['model'] ?? null,
            'in_app' => ! empty($dev['in_app']) ? TrafficSource::label($dev['in_app']) : null,
            'bot' => (bool) ($dev['bot'] ?? false),
            'app' => $meta['app'] ?? null,
            'lang' => $meta['lang'] ?? null,
            'ua' => $meta['ua'] ?? null,
            'other_orders_same_ip' => ! empty($o->client_ip) ? DB::table('orders')->where('client_ip', $o->client_ip)->where('id', '!=', $o->id)->count() : 0,
            'visits' => null,
        ];
        // من سجل النشاط: عدد الزيارات قبل الطلب، أول زيارة، والصفحات في زيارة الطلب
        if (! empty($meta['visitor']) && Schema::hasTable('activity_visits')) {
            $before = DB::table('activity_visits')->where('visitor_id', $meta['visitor'])->where('started_at', '<=', $o->created_at);
            $count = (clone $before)->count();
            if ($count) {
                $first = (clone $before)->min('started_at');
                $last = (clone $before)->orderByDesc('started_at')->first(['id', 'started_at']);
                $out['visits'] = [
                    'count' => $count,
                    'first_at' => CarbonImmutable::parse($first)->toIso8601String(),
                    'pages' => DB::table('activity_logs')->where('visit_id', $last->id)->where('created_at', '<=', $o->created_at)->count(),
                    'minutes' => (int) CarbonImmutable::parse($last->started_at)->diffInMinutes(CarbonImmutable::parse($o->created_at)),
                    'visitor' => $meta['visitor'],
                ];
            }
        }

        return $out;
    }
}
