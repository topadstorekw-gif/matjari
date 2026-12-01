<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * إشعارات فورية على جوال أو كمبيوتر المدير (إشعارات المتصفح — مجانية، بدون تطبيق):
 * تُفعّل من لوحة التحكم ← الإشعارات على كل جهاز، وتصل حتى لو كانت اللوحة مغلقة
 */
class AdminPush
{
    public function __construct(private Settings $settings) {}

    /** مفاتيح VAPID: تُنشأ مرة واحدة وتُحفظ (الخاص مشفّر) */
    public function keys(): array
    {
        $k = $this->settings->get('push');
        if (empty($k['public']) || empty($k['private'])) {
            $new = VAPID::createVapidKeys();
            $this->settings->set('push', ['public' => $new['publicKey'], 'private' => Crypt::encryptString($new['privateKey'])]);

            return ['public' => $new['publicKey'], 'private' => $new['privateKey']];
        }

        return ['public' => $k['public'], 'private' => Crypt::decryptString($k['private'])];
    }

    /** يرسل الإشعار لكل الأجهزة المفعّلة، ويرجع عدد الأجهزة التي وصلها */
    public function send(string $title, string $body, string $url, ?int $onlyAdmin = null): int
    {
        $subs = DB::table('push_subscriptions')->when($onlyAdmin, fn ($q) => $q->where('admin_id', $onlyAdmin))->get();
        if ($subs->isEmpty()) {
            return 0;
        }
        try {
            $keys = $this->keys();
            $push = new WebPush(['VAPID' => [
                'subject' => url('/'),
                'publicKey' => $keys['public'],
                'privateKey' => $keys['private'],
            ]], ['TTL' => 86400, 'urgency' => 'high'], logger: app('log'));
            $store = $this->settings->get('store');
            $payload = json_encode([
                'title' => $title, 'body' => $body, 'url' => $url,
                'icon' => app(Settings::class)->logoUrl(), 'tag' => 'order-'.md5($url),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ($subs as $s) {
                $push->queueNotification(Subscription::create([
                    'endpoint' => $s->endpoint, 'contentEncoding' => 'aes128gcm',
                    'keys' => ['p256dh' => $s->p256dh, 'auth' => $s->auth],
                ]), $payload);
            }
            $ok = 0;
            foreach ($push->flush() as $report) {
                $hash = hash('sha256', $report->getEndpoint());
                if ($report->isSuccess()) {
                    $ok++;
                    DB::table('push_subscriptions')->where('endpoint_hash', $hash)->update(['last_used_at' => now()]);
                } elseif ($report->isSubscriptionExpired()) {
                    DB::table('push_subscriptions')->where('endpoint_hash', $hash)->delete();   // جهاز ألغى الإشعارات
                }
            }

            return $ok;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
