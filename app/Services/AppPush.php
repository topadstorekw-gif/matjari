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
 * إشعارات تطبيق الجوال (أندرويد وآيفون) عبر Firebase Cloud Messaging (واجهة HTTP v1):
 * - الإعدادات من لوحة التحكم ← إشعارات التطبيق: ملف حساب الخدمة (مشفّر)، وملفات التطبيق
 *   google-services.json (أندرويد) و GoogleService-Info.plist (آيفون) التي يقرأ التطبيق منها إعداداته
 * - الإرسال لكل الأجهزة أو حسب النظام، فوراً أو في وقت محدد، وإشعار العميل عند تغيير حالة طلبه
 * - الأجهزة التي حُذف منها التطبيق (UNREGISTERED) تُحذف تلقائياً
 */
class AppPush
{
    public const TARGETS = ['all', 'android', 'ios'];

    private const BATCH = 100;

    public function __construct(private Settings $settings) {}

    public function cfg(): array
    {
        return $this->settings->get('app_push');
    }

    /** حساب الخدمة (للإرسال من الخادم) */
    public function serviceAccount(): ?array
    {
        $enc = $this->cfg()['service_account'] ?? '';
        if (! $enc) {
            return null;
        }
        try {
            $sa = json_decode(Crypt::decryptString($enc), true);
        } catch (Throwable) {
            return null;
        }

        return is_array($sa) && ! empty($sa['private_key']) && ! empty($sa['client_email']) && ! empty($sa['project_id']) ? $sa : null;
    }

    /** جاهز للإرسال: مفعّل وفيه حساب خدمة */
    public function ready(): bool
    {
        return ! empty($this->cfg()['enabled']) && $this->serviceAccount() !== null;
    }

    /** إعدادات Firebase التي يحتاجها التطبيق (ليست سرية: نفس ما يوجد داخل أي تطبيق منشور) */
    public function clientConfig(): array
    {
        $c = $this->cfg();
        $on = ! empty($c['enabled']);

        return [
            'enabled' => $on,
            'android' => $on && ! empty($c['android']['appId']) ? $c['android'] : null,
            'ios' => $on && ! empty($c['ios']['appId']) ? $c['ios'] : null,
        ];
    }

    // ===== قراءة ملفات Firebase المرفوعة من لوحة التحكم =====

    /** ملف حساب الخدمة JSON (Firebase ← إعدادات المشروع ← حسابات الخدمة ← إنشاء مفتاح خاص) */
    public static function parseServiceAccount(string $json): array
    {
        $sa = json_decode($json, true);
        if (! is_array($sa) || ($sa['type'] ?? '') !== 'service_account' || empty($sa['private_key']) || empty($sa['client_email']) || empty($sa['project_id'])) {
            throw new \InvalidArgumentException('هذا ليس ملف حساب خدمة صحيح. حمّله من Firebase ← إعدادات المشروع ← حسابات الخدمة ← «إنشاء مفتاح خاص جديد».');
        }
        if (! openssl_pkey_get_private($sa['private_key'])) {
            throw new \InvalidArgumentException('المفتاح الخاص داخل الملف غير صالح. حمّل ملفاً جديداً من Firebase.');
        }

        return $sa;
    }

    /** google-services.json لتطبيق أندرويد (يختار التطبيق الذي اسم حزمته com.topadstore.app إن وُجد) */
    public static function parseAndroid(string $json, string $package = ''): array
    {
        $g = json_decode($json, true);
        $clients = is_array($g) ? ($g['client'] ?? []) : [];
        if (! is_array($g) || empty($g['project_info']['project_id']) || ! $clients) {
            throw new \InvalidArgumentException('هذا ليس ملف google-services.json صحيح لتطبيق أندرويد.');
        }
        $pick = collect($clients)->first(fn ($c) => $package && ($c['client_info']['android_client_info']['package_name'] ?? '') === $package);
        if (! $pick && $package) {
            throw new \InvalidArgumentException("الملف لا يحتوي تطبيق أندرويد باسم الحزمة {$package}. أضف التطبيق في Firebase بهذا الاسم بالضبط ثم حمّل الملف من جديد.");
        }
        $pick ??= $clients[0];
        $out = [
            'apiKey' => $pick['api_key'][0]['current_key'] ?? '',
            'appId' => $pick['client_info']['mobilesdk_app_id'] ?? '',
            'messagingSenderId' => (string) ($g['project_info']['project_number'] ?? ''),
            'projectId' => $g['project_info']['project_id'],
            'storageBucket' => $g['project_info']['storage_bucket'] ?? '',
            'package' => $pick['client_info']['android_client_info']['package_name'] ?? '',
        ];
        if (! $out['apiKey'] || ! $out['appId'] || ! $out['messagingSenderId']) {
            throw new \InvalidArgumentException('ملف google-services.json ناقص (لا يحتوي مفتاح التطبيق). حمّله من جديد من Firebase.');
        }

        return $out;
    }

    /** GoogleService-Info.plist لتطبيق الآيفون */
    public static function parseIos(string $plist, string $bundle = ''): array
    {
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($plist, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($prev);
        if (! $xml || ! isset($xml->dict)) {
            throw new \InvalidArgumentException('هذا ليس ملف GoogleService-Info.plist صحيح لتطبيق الآيفون.');
        }
        $map = [];
        $nodes = $xml->dict->children();
        for ($i = 0; $i < count($nodes) - 1; $i++) {
            if ($nodes[$i]->getName() === 'key') {
                $map[(string) $nodes[$i]] = (string) $nodes[$i + 1];
            }
        }
        $out = [
            'apiKey' => $map['API_KEY'] ?? '',
            'appId' => $map['GOOGLE_APP_ID'] ?? '',
            'messagingSenderId' => $map['GCM_SENDER_ID'] ?? '',
            'projectId' => $map['PROJECT_ID'] ?? '',
            'storageBucket' => $map['STORAGE_BUCKET'] ?? '',
            'iosBundleId' => $map['BUNDLE_ID'] ?? '',
        ];
        if (! $out['apiKey'] || ! $out['appId'] || ! $out['projectId']) {
            throw new \InvalidArgumentException('ملف GoogleService-Info.plist ناقص. حمّله من جديد من Firebase.');
        }
        if ($bundle && $out['iosBundleId'] && $out['iosBundleId'] !== $bundle) {
            throw new \InvalidArgumentException("هذا الملف لتطبيق آيفون بالمعرّف {$out['iosBundleId']}، والمطلوب {$bundle}. أضف التطبيق في Firebase بهذا المعرّف ثم حمّل الملف.");
        }

        return $out;
    }

    // ===== الإرسال =====

    /** رمز الدخول لواجهة FCM (يُحفظ 50 دقيقة) */
    private function accessToken(array $sa): string
    {
        return Cache::remember($this->tokenKey($sa), 3000, function () use ($sa) {
            $b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $now = time();
            $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claim = $b64(json_encode([
                'iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            openssl_sign("{$head}.{$claim}", $sig, $sa['private_key'], OPENSSL_ALGO_SHA256) || throw new \RuntimeException('تعذّر توقيع الطلب بمفتاح حساب الخدمة.');
            $r = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => "{$head}.{$claim}.".$b64($sig),
            ]);
            if (! $r->ok() || ! $r->json('access_token')) {
                throw new \RuntimeException('رفضت Google ملف حساب الخدمة: '.($r->json('error_description') ?: $r->json('error') ?: 'HTTP '.$r->status()));
            }

            return $r->json('access_token');
        });
    }

    /** رسالة FCM لجهاز واحد */
    private function message(string $token, array $n): array
    {
        // inbox: رقمه في صفحة الإشعارات، حتى يصير مقروءاً إذا فتحه العميل من إشعار الجوال
        $inbox = $n['inbox'] ?? null;
        $data = ['link' => (string) ($n['link'] ?? ''), 'nid' => (string) ($n['id'] ?? ''), 'inbox' => (string) (is_array($inbox) ? ($inbox[$token] ?? '') : $inbox)];
        $notification = ['title' => $n['title'], 'body' => $n['body']] + (! empty($n['image']) ? ['image' => $n['image']] : []);

        return ['message' => [
            'token' => $token,
            'notification' => $notification,
            'data' => $data,
            'android' => ['priority' => 'high', 'notification' => ['sound' => 'default', 'default_vibrate_timings' => true]],
            'apns' => [
                'headers' => ['apns-priority' => '10'],
                'payload' => ['aps' => ['sound' => 'default', 'mutable-content' => 1]],
            ] + (! empty($n['image']) ? ['fcm_options' => ['image' => $n['image']]] : []),
        ]];
    }

    /**
     * يرسل لمجموعة رموز ويرجع [نجح، فشل، أول سبب فشل]
     * الرموز غير الصالحة تُحذف من الأجهزة
     * kind = يُسجّل في صفحة الإشعارات لكل جهاز (AppInbox)، وبدونه يُرسل فقط (مثل التجربة)
     *
     * @param  array<int,string>  $tokens
     */
    public function sendTo(array $tokens, array $n): array
    {
        $sa = $this->serviceAccount() ?? throw new \RuntimeException('ارفع ملف حساب الخدمة من Firebase أولاً.');
        $token = $this->accessToken($sa);
        if (isset($n['kind'])) {
            $n['inbox'] = AppInbox::forDevices($tokens, $n);
        }
        $url = "https://fcm.googleapis.com/v1/projects/{$sa['project_id']}/messages:send";
        $ok = 0;
        $fail = 0;
        $firstErr = null;
        $dead = [];
        foreach (array_chunk(array_values(array_unique($tokens)), self::BATCH) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($t) => $pool->as($t)->withToken($token)->timeout(20)->acceptJson()->post($url, $this->message($t, $n)),
                $chunk
            ));
            foreach ($chunk as $t) {
                $r = $responses[$t] ?? null;
                if ($r instanceof \Illuminate\Http\Client\Response && $r->successful()) {
                    $ok++;

                    continue;
                }
                $fail++;
                if (! $r instanceof \Illuminate\Http\Client\Response) {
                    $firstErr ??= 'تعذّر الاتصال بخادم Firebase.';

                    continue;
                }
                $code = collect($r->json('error.details') ?? [])->pluck('errorCode')->filter()->first() ?? $r->json('error.status');
                if (in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT', 'SENDER_ID_MISMATCH'], true) || $r->status() === 404) {
                    $dead[] = $t;   // التطبيق حُذف من الجهاز أو الرمز لا يخص هذا المشروع
                } else {
                    $firstErr ??= mb_substr((string) ($r->json('error.message') ?: 'HTTP '.$r->status()), 0, 250);
                }
                if ($r->status() === 401 || $r->status() === 403) {
                    Cache::forget($this->tokenKey($sa));
                }
            }
        }
        if ($dead) {
            DB::table('app_devices')->whereIn('token', $dead)->delete();
        }

        return [$ok, $fail, $firstErr];
    }

    /** يرسل إشعاراً محفوظاً في app_notifications لكل الأجهزة المستهدفة ويحدّث نتيجته */
    public function deliver(int $id): object
    {
        // «sending» مرة واحدة فقط حتى لا يُرسل الإشعار المجدول مرتين
        $claimed = DB::table('app_notifications')->where('id', $id)->whereIn('status', ['scheduled', 'pending'])
            ->update(['status' => 'sending', 'updated_at' => now()] + (AppInbox::ready() ? ['inbox' => true] : []));   // inbox: يظهر في صفحة الإشعارات من أول جهاز يصله
        $n = DB::table('app_notifications')->find($id);
        if (! $claimed) {
            return $n;
        }
        @set_time_limit(300);
        $ok = $fail = 0;
        $err = null;
        try {
            if (! $this->ready()) {
                throw new \RuntimeException('إشعارات التطبيق غير مفعّلة أو ملف حساب الخدمة غير مرفوع.');
            }
            $payload = ['id' => $n->id, 'inbox' => 'n'.$n->id, 'title' => $n->title, 'body' => $n->body, 'image' => $n->image ? self::absolute($n->image) : null, 'link' => $n->link];
            DB::table('app_devices')->when($n->target !== 'all', fn ($q) => $q->where('platform', $n->target))
                ->orderBy('id')->select(['id', 'token'])
                ->chunkById(500, function ($rows) use ($payload, &$ok, &$fail, &$err) {
                    [$o, $f, $e] = $this->sendTo($rows->pluck('token')->all(), $payload);
                    $ok += $o;
                    $fail += $f;
                    $err ??= $e;
                });
        } catch (Throwable $e) {
            $err = mb_substr($e->getMessage(), 0, 250);
            Log::warning('app push failed', ['id' => $id, 'error' => $e->getMessage()]);
        }
        DB::table('app_notifications')->where('id', $id)->update([
            'status' => $ok === 0 && $err ? 'failed' : 'sent', 'sent_at' => now(),
            'total' => $ok + $fail, 'success' => $ok, 'failed' => $fail, 'error' => $err, 'updated_at' => now(),
        ]);

        return DB::table('app_notifications')->find($id);
    }

    /** يرسل الإشعارات المجدولة التي حان وقتها (من cron، أو تلقائياً عند فتح التطبيق أو اللوحة) */
    public function runDue(): int
    {
        if (! \App\Support\Has::table('app_notifications')) {
            return 0;
        }
        $ids = DB::table('app_notifications')->where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->limit(5)->pluck('id');
        foreach ($ids as $id) {
            $this->deliver((int) $id);
        }
        try {
            AppInbox::prune();
        } catch (Throwable $e) {
            report($e);
        }
        try {
            $this->runCartReminders();
        } catch (Throwable $e) {
            report($e);
        }
        try {
            $this->runPriceDrops();
        } catch (Throwable $e) {
            report($e);
        }
        try {
            $this->runReviewRequests();
        } catch (Throwable $e) {
            report($e);
        }

        return $ids->count();
    }

    /**
     * تذكير السلة المتروكة: الأجهزة التي فيها سلة لم تتغير منذ cart_hours ساعات (وأقل من 3 أيام)،
     * ولم تُذكَّر منذ آخر تعديل. إشعار واحد لكل سلة، فقط من 10 ص إلى 10 م بتوقيت الكويت.
     */
    public function runCartReminders(?\Carbon\CarbonImmutable $now = null): int
    {
        $c = $this->cfg();
        if (empty($c['cart_reminder']) || ! $this->ready() || ! \App\Support\Has::column('app_devices', 'cart_count')) {
            return 0;
        }
        $now = $now ?? \Carbon\CarbonImmutable::now();
        $hour = (int) $now->setTimezone('Asia/Kuwait')->format('G');
        if ($hour < 10 || $hour >= 22) {
            return 0;
        }
        $hours = max(1, min(48, (int) ($c['cart_hours'] ?? 3)));
        $rows = DB::table('app_devices')->where('cart_count', '>', 0)
            ->where('cart_updated_at', '<=', $now->subHours($hours))
            ->where('cart_updated_at', '>=', $now->subDays(3))
            ->where(fn ($q) => $q->whereNull('cart_reminded_at')->orWhereColumn('cart_reminded_at', '<', 'cart_updated_at'))
            ->orderBy('cart_updated_at')->limit(100)->get(['id', 'token', 'cart_count', 'cart_names']);
        foreach ($rows as $r) {
            DB::table('app_devices')->where('id', $r->id)->update(['cart_reminded_at' => $now]);
            $count = (int) $r->cart_count;
            $vars = ['{count}' => $count === 1 ? 'منتج واحد' : ($count === 2 ? 'منتجان' : $count.' منتجات'), '{items}' => (string) $r->cart_names];
            $body = trim(str_replace(' ()', '', strtr((string) ($c['cart_body'] ?? ''), $vars)));
            $this->sendTo([$r->token], ['kind' => 'cart', 'title' => strtr((string) ($c['cart_title'] ?? ''), $vars), 'body' => $body, 'link' => '/cart']);
        }

        return $rows->count();
    }

    /**
     * تنبيه نزول السعر لمنتجات المفضلة: إذا صار سعر المنتج أقل بـ 1% أو أكثر من آخر سعر رآه العميل.
     * إشعار واحد لكل نزول (ثم يُحفظ السعر الجديد)، وارتفاع السعر يحدّث السعر المحفوظ فقط. 10 ص – 10 م بتوقيت الكويت.
     */
    public function runPriceDrops(?\Carbon\CarbonImmutable $now = null): int
    {
        if (! \App\Support\Has::table('app_favorites')) {
            return 0;
        }
        $cur = fn ($q) => $q->join('products as p', 'p.id', '=', 'f.product_id')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'));
        // ارتفع السعر: نحدّث المحفوظ حتى يُقاس النزول القادم من السعر الجديد
        $up = $cur(DB::table('app_favorites as f'))->whereColumn('v.price', '>', 'f.price_seen')->pluck('f.id', 'f.id');
        foreach (array_chunk($up->keys()->all(), 500) as $chunk) {
            DB::table('app_favorites as f')->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'f.product_id')->whereRaw('v.id = (select min(id) from product_variants where product_id = f.product_id)'))
                ->whereIn('f.id', $chunk)->update(['f.price_seen' => DB::raw('v.price')]);
        }
        $c = $this->cfg();
        if (empty($c['price_drop'] ?? true) || ! $this->ready()) {
            return 0;
        }
        $now = $now ?? \Carbon\CarbonImmutable::now();
        $hour = (int) $now->setTimezone('Asia/Kuwait')->format('G');
        if ($hour < 10 || $hour >= 22) {
            return 0;
        }
        $rows = $cur(DB::table('app_favorites as f'))->join('app_devices as d', 'd.id', '=', 'f.device_id')
            ->where('p.is_visible', true)->where('v.stock_qty', '>', 0)
            ->whereRaw('v.price <= f.price_seen * 0.99')
            ->limit(1000)->get(['f.id', 'f.price_seen', 'p.id as pid', 'p.slug', 'p.name_ar', 'v.price', 'd.token']);
        $sent = 0;
        foreach ($rows->groupBy('pid') as $list) {
            $first = $list->first();
            $img = DB::table('product_images')->where('product_id', $first->pid)->orderBy('sort_order')->orderBy('id')->value('url');
            // من آخر سعر رآه كل عميل إلى السعر الجديد
            foreach ($list->groupBy(fn ($r) => number_format((float) $r->price_seen, 3)) as $old => $group) {
                $pct = (int) round((1 - (float) $first->price / (float) $old) * 100);
                [$ok] = $this->sendTo($group->pluck('token')->all(), [
                    'kind' => 'price', 'title' => 'نزل السعر! 📉 '.($pct >= 1 ? "خصم {$pct}%" : ''),
                    'body' => $first->name_ar.' من مفضلتك صار بـ '.number_format((float) $first->price, 3).' د.ك بدل '.$old.' د.ك',
                    'link' => '/p/'.rawurlencode($first->slug), 'image' => $img ? self::absolute($img) : null,
                ]);
                $sent += $ok;
            }
            DB::table('app_favorites')->whereIn('id', $list->pluck('id'))->update(['price_seen' => $first->price]);
        }

        return $sent;
    }

    /**
     * «قيّم طلبك»: إشعار واحد لعميل التطبيق بعد review_hours ساعة من اكتمال طلبه (وقبل مرور 7 أيام)،
     * فقط إذا بقي في الطلب منتج لم يقيّمه. 10 ص – 10 م بتوقيت الكويت. الرابط يفتح تفاصيل الطلب (فيها «قيّم المنتج»).
     */
    public function runReviewRequests(?\Carbon\CarbonImmutable $now = null): int
    {
        $c = $this->cfg();
        if (empty($c['review_request'] ?? true) || ! $this->ready() || ! \App\Support\Has::column('orders', 'review_push_at')
            || ! \App\Support\Has::table('reviews') || ! Reviews::enabled()) {
            return 0;
        }
        $now = $now ?? \Carbon\CarbonImmutable::now();
        $hour = (int) $now->setTimezone('Asia/Kuwait')->format('G');
        if ($hour < 10 || $hour >= 22) {
            return 0;
        }
        $hours = max(1, min(168, (int) ($c['review_hours'] ?? 24)));
        $done = "COALESCE((select max(h.created_at) from order_status_history h where h.order_id = orders.id and h.to_status = 'completed'), orders.updated_at)";
        $rows = DB::table('orders')->whereIn('status', Reviews::ELIGIBLE_STATUSES)->whereNotNull('customer_id')->whereNull('review_push_at')
            ->whereExists(fn ($q) => $q->from('app_devices')->whereColumn('app_devices.customer_id', 'orders.customer_id'))
            ->whereRaw("$done <= ?", [$now->subHours($hours)->utc()->format('Y-m-d H:i:s')])
            ->whereRaw("$done >= ?", [$now->subDays(7)->utc()->format('Y-m-d H:i:s')])
            ->orderBy('id')->limit(100)->get(['id', 'order_number', 'customer_id', 'customer_name']);
        $sent = 0;
        foreach ($rows as $o) {
            DB::table('orders')->where('id', $o->id)->update(['review_push_at' => $now->utc()]);
            $left = DB::table('order_items as i')->where('i.order_id', $o->id)->whereNotNull('i.product_id')
                ->whereNotExists(fn ($q) => $q->from('reviews as r')->whereColumn('r.product_id', 'i.product_id')->where('r.customer_id', $o->customer_id))
                ->count();
            if ($left === 0) {
                continue;
            }
            $first = trim(explode(' ', trim((string) $o->customer_name))[0] ?? '');
            $sent += $this->toCustomer((int) $o->customer_id, "كيف كان طلبك {$o->order_number}؟ ⭐",
                ($first !== '' ? "{$first}، " : '').'قيّم المنتجات بضغطة وساعد غيرك يختار.', '/account/orders/'.rawurlencode((string) $o->order_number), 'review') > 0 ? 1 : 0;
        }

        return $sent;
    }

    /** «أعلمني عند التوفر» في التطبيق: إشعار واحد لكل جهاز ثم يُحذف التسجيل */
    public function stockAlerts(array $productIds): int
    {
        if (! \App\Support\Has::table('app_stock_alerts') || ! $this->ready() || empty($this->cfg()['stock_push'])) {
            return 0;
        }
        $products = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->whereIn('p.id', $productIds)->where('p.is_visible', true)->where('v.stock_qty', '>', 0)
            ->get(['p.id', 'p.slug', 'p.name_ar']);
        $sent = 0;
        foreach ($products as $p) {
            $alerts = DB::table('app_stock_alerts as s')->join('app_devices as d', 'd.id', '=', 's.device_id')
                ->where('s.product_id', $p->id)->limit(500)->get(['s.id', 'd.token']);
            if ($alerts->isEmpty()) {
                continue;
            }
            $img = DB::table('product_images')->where('product_id', $p->id)->orderBy('sort_order')->orderBy('id')->value('url');
            [$ok] = $this->sendTo($alerts->pluck('token')->all(), [
                'kind' => 'stock', 'title' => 'رجع متوفر! 🎉', 'body' => $p->name_ar.' متوفر الآن. اطلبه قبل ما ينفد.',
                'link' => '/p/'.rawurlencode($p->slug), 'image' => $img ? self::absolute($img) : null,
            ]);
            DB::table('app_stock_alerts')->whereIn('id', $alerts->pluck('id'))->delete();
            $sent += $ok;
        }

        return $sent;
    }

    /** يفحص المجدولة مرة كل دقيقة على الأكثر، بعد إرسال الرد (لا يؤخر من فتح التطبيق) */
    public function runDueLater(): void
    {
        if (Cache::add('app_push.due_check', 1, 60)) {
            app()->terminating(function () {
                try {
                    $this->runDue();
                } catch (Throwable $e) {
                    report($e);
                }
            });
        }
    }

    /** إشعار لأجهزة عميل واحد (حالة الطلب والردود) — يرجع عدد الأجهزة التي وصلها. يُسجّل في صفحة الإشعارات حتى لو أوقف إشعارات الجوال */
    public function toCustomer(int $customerId, string $title, string $body, ?string $link = null, string $kind = 'order'): int
    {
        if (! $this->ready()) {
            return 0;
        }
        $n = ['title' => $title, 'body' => $body, 'link' => $link];
        $inbox = AppInbox::forCustomer($customerId, $n + ['kind' => $kind]);
        $tokens = DB::table('app_devices')->where('customer_id', $customerId)->pluck('token')->all();
        if (! $tokens) {
            return 0;
        }
        [$ok] = $this->sendTo($tokens, $n + ['inbox' => $inbox]);

        return $ok;
    }

    private function tokenKey(array $sa): string
    {
        return 'app_push.token.'.md5($sa['client_email'].($sa['private_key_id'] ?? ''));
    }

    public static function absolute(string $path): string
    {
        return str_starts_with($path, 'http') ? $path : SiteUrl::to('/'.ltrim($path, '/'));
    }
}
