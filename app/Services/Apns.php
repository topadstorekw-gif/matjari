<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * إشعارات فورية لتطبيق إدارة المتجر على الآيفون عبر Apple Push Notification Service مباشرة (HTTP/2 + JWT ES256)
 * بدون مكتبات أو Firebase: مفتاح .p8 من حساب Apple Developer (Key ID + Team ID).
 * يصل الإشعار حتى لو كان التطبيق مغلقاً، وعند الضغط عليه يفتح التطبيق القسم المرتبط (type + id).
 *
 * المفتاح يُضبط من التطبيق (الإعدادات ← إشعارات الآيفون، للمالك) أو من .env:
 * APNS_KEY_ID, APNS_TEAM_ID, APNS_BUNDLE_ID, APNS_KEY_PATH (مسار ملف .p8 على السيرفر)
 */
class Apns
{
    public const HOSTS = ['production' => 'https://api.push.apple.com', 'sandbox' => 'https://api.sandbox.push.apple.com'];

    public function __construct(private Settings $settings) {}

    /** الإعدادات الفعّالة (.env يتقدّم على المحفوظ) */
    public function cfg(): array
    {
        $c = $this->settings->get('apns');
        $key = '';
        if ($path = env('APNS_KEY_PATH')) {
            $key = is_readable($path) ? (string) file_get_contents($path) : '';
        } elseif (! empty($c['key'])) {
            try {
                $key = Crypt::decryptString($c['key']);
            } catch (Throwable) {
                $key = '';
            }
        }

        return [
            'enabled' => env('APNS_KEY_ID') ? true : (bool) $c['enabled'],
            'key_id' => env('APNS_KEY_ID') ?: $c['key_id'],
            'team_id' => env('APNS_TEAM_ID') ?: $c['team_id'],
            'bundle_id' => env('APNS_BUNDLE_ID') ?: ($c['bundle_id'] ?: 'com.topadstore.admin'),
            'key' => $key,
            'from_env' => (bool) env('APNS_KEY_ID'),
        ];
    }

    public function ready(): bool
    {
        $c = $this->cfg();

        return $c['enabled'] && $c['key_id'] && $c['team_id'] && $c['bundle_id'] && $c['key'];
    }

    /** يتحقق من ملف .p8 ويرجع رسالة خطأ أو null */
    public static function invalidKey(string $pem): ?string
    {
        $k = @openssl_pkey_get_private($pem);
        if (! $k) {
            return 'ملف المفتاح غير صحيح. ارفع ملف AuthKey_XXXXXXXXXX.p8 كما نزّلته من Apple Developer.';
        }
        $d = openssl_pkey_get_details($k);
        if (($d['type'] ?? null) !== OPENSSL_KEYTYPE_EC) {
            return 'المفتاح يجب أن يكون مفتاح APNs (EC P-256) بصيغة .p8.';
        }

        return null;
    }

    /** JWT للمصادقة مع Apple، صالح ساعة (نجدده كل 50 دقيقة) */
    public function jwt(): string
    {
        $c = $this->cfg();

        return Cache::remember('apns.jwt.'.md5($c['key_id'].$c['team_id']), 3000, function () use ($c) {
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $head = $b64(json_encode(['alg' => 'ES256', 'kid' => $c['key_id']]));
            $claims = $b64(json_encode(['iss' => $c['team_id'], 'iat' => time()]));
            if (! openssl_sign("$head.$claims", $der, $c['key'], OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException('تعذّر توقيع JWT لـ APNs.');
            }

            return "$head.$claims.".$b64(self::derToRaw($der));
        });
    }

    /** توقيع ECDSA من صيغة DER إلى R||S (64 بايت) كما يطلب JWT */
    public static function derToRaw(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7F;
        }
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $int = substr($der, $pos + 2, $len);
            $pos += 2 + $len;
            $int = ltrim($int, "\x00");
            $out .= str_pad($int, 32, "\x00", STR_PAD_LEFT);
        }

        return $out;
    }

    /**
     * حدث في المتجر ← إشعار لأجهزة المديرين المفعّل لها هذا النوع
     *
     * @param  string  $event  order_new | order_status | order_updated | low_stock | review_new
     * @param  array  $data  بيانات تُرسل مع الإشعار ليفتح التطبيق القسم المرتبط (مثل ['order_id' => 5])
     * @param  ?int  $exceptAdmin  لا نرسل للمدير الذي قام بالإجراء
     */
    public function event(string $event, string $title, string $body, array $data = [], ?int $exceptAdmin = null, ?array $roles = null): int
    {
        if (! $this->ready()) {
            return 0;
        }
        try {
            $rows = DB::table('admin_app_sessions as s')->join('admins as a', 'a.id', '=', 's.admin_id')
                ->whereNotNull('s.apns_token')->where('s.expires_at', '>', now())->where('a.is_active', true)
                ->when($exceptAdmin, fn ($q) => $q->where('s.admin_id', '!=', $exceptAdmin))
                ->when($roles, fn ($q) => $q->whereIn('a.role', $roles))
                ->get(['s.id', 's.apns_token', 's.apns_env', 's.push_prefs']);
            $targets = $rows->filter(fn ($r) => MobileSessions::prefs($r)[$event] ?? true);

            return $this->send($targets->all(), $title, $body, ['type' => $event] + $data);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** يرسل لقائمة أجهزة (كل عنصر فيه apns_token و apns_env و id) ويرجع عدد الأجهزة التي وصلها */
    public function send(array $targets, string $title, string $body, array $data = []): int
    {
        if (! $targets || ! $this->ready()) {
            return 0;
        }
        $c = $this->cfg();
        $jwt = $this->jwt();
        $type = (string) ($data['type'] ?? 'general');
        $payload = json_encode([
            'aps' => [
                'alert' => ['title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 400)],
                'sound' => 'default',
                'thread-id' => $type,
                'mutable-content' => 1,
            ],
        ] + array_map(fn ($v) => is_scalar($v) ? $v : json_encode($v), $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ok = 0;
        foreach (array_chunk($targets, 50) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(fn ($t) => $pool->as((string) $t->id)
                ->withOptions(['version' => 2.0])
                ->withHeaders([
                    'authorization' => 'bearer '.$jwt,
                    'apns-topic' => $c['bundle_id'],
                    'apns-push-type' => 'alert',
                    'apns-priority' => '10',
                    'apns-expiration' => (string) (time() + 86400),
                    'apns-collapse-id' => substr($type.'-'.($data['order_id'] ?? $data['product_id'] ?? $data['review_id'] ?? uniqid()), 0, 64),
                ])
                ->timeout(15)
                ->withBody($payload, 'application/json')
                ->post((self::HOSTS[$t->apns_env] ?? self::HOSTS['production']).'/3/device/'.$t->apns_token), $chunk));
            foreach ($chunk as $t) {
                $res = $responses[(string) $t->id] ?? null;
                if ($res instanceof \Illuminate\Http\Client\Response && $res->successful()) {
                    $ok++;

                    continue;
                }
                $reason = $res instanceof \Illuminate\Http\Client\Response ? ($res->json('reason') ?? $res->status()) : 'network';
                // الجهاز ألغى التطبيق أو الرمز غير صالح: نحذف الرمز فقط (الجلسة تبقى)
                if (in_array($reason, ['Unregistered', 'BadDeviceToken', 'DeviceTokenNotForTopic'], true)) {
                    DB::table('admin_app_sessions')->where('id', $t->id)->update(['apns_token' => null]);
                } else {
                    Log::warning('[APNs] تعذّر الإرسال', ['session' => $t->id, 'reason' => $reason]);
                }
                if (in_array($reason, ['ExpiredProviderToken', 'InvalidProviderToken'], true)) {
                    Cache::forget('apns.jwt.'.md5($c['key_id'].$c['team_id']));
                }
            }
        }

        return $ok;
    }

    /** يرسل بعد انتهاء الطلب (لا ينتظر العميل أو المدير اتصال Apple) */
    public static function later(string $event, string $title, string $body, array $data = [], ?int $exceptAdmin = null, ?array $roles = null): void
    {
        dispatch(fn () => app(self::class)->event($event, $title, $body, $data, $exceptAdmin, $roles))->afterResponse();
    }
}
