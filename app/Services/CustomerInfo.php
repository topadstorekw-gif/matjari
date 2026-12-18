<?php

namespace App\Services;

use App\Support\Has;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * «معلومات العميل» في لوحة التحكم (صفحة الطلب، صفحة العميل، الحسابات المحذوفة):
 * من أين سجّل حسابه (الموقع / تطبيق أندرويد / تطبيق آيفون) ومتى، و IP ودولته، والمتصفح/الجهاز.
 * + سجل الدخول customer_logins (كل دخول من الموقع/التطبيق).
 * يُحفظ وقت التسجيل في customers.signup_*؛ الحسابات القديمة (قبل هذه الميزة) تُقدَّر من أول زيارة أو أول طلب أو أول جهاز تطبيق.
 */
class CustomerInfo
{
    public const SOURCES = ['web' => 'الموقع', 'android' => 'تطبيق أندرويد', 'ios' => 'تطبيق آيفون'];

    public static function available(): bool
    {
        return Has::column('customers', 'signup_source');
    }

    /** المصدر (الموقع / أندرويد / آيفون) و IP والدولة والجهاز لهذا الطلب */
    private static function snapshot(Request $request): array
    {
        $platform = strtolower((string) $request->header('X-App-Platform'));
        $source = in_array($platform, ['android', 'ios'], true) ? $platform : 'web';
        $ua = mb_substr((string) $request->userAgent(), 0, 400);

        return [
            'source' => $source, 'ip' => ClientIp::get($request), 'ua' => $ua ?: null,
            'device' => $source === 'web' && $ua !== '' ? UserAgent::parse($ua) : null,
            'ip_country' => ClientIp::country($request),
            'lang' => mb_substr((string) $request->header('Accept-Language'), 0, 40) ?: null,
        ];
    }

    /** الأعمدة التي تُحفظ مع الحساب الجديد */
    public static function capture(Request $request): array
    {
        if (! self::available()) {
            return [];
        }
        $s = self::snapshot($request);
        $meta = array_filter(['ua' => $s['ua'], 'device' => $s['device'], 'ip_country' => $s['ip_country'], 'lang' => $s['lang']], fn ($v) => $v !== null);

        return ['signup_source' => $s['source'], 'signup_ip' => $s['ip'], 'signup_meta' => json_encode($meta, JSON_UNESCAPED_UNICODE)];
    }

    public const EVENTS = ['register' => 'فتح الحساب', 'login' => 'تسجيل دخول'];
    public const VIA = ['password' => 'بكلمة المرور', 'whatsapp' => 'عن طريق واتساب', 'email' => 'من رابط تفعيل البريد'];

    /** سجل الدخول: كل تسجيل/دخول للعميل من الموقع أو التطبيق (لا يوقف الدخول لو فشل) */
    public static function logEvent(Request $request, int $customerId, string $event, ?string $via = null): void
    {
        try {
            if (! Has::table('customer_logins')) {
                return;
            }
            $s = self::snapshot($request);
            DB::table('customer_logins')->insert([
                'customer_id' => $customerId, 'event' => $event, 'via' => $via, 'source' => $s['source'],
                'ip' => $s['ip'], 'country' => $s['ip_country'],
                'device' => $s['device'] ? mb_substr(UserAgent::describe($s['device']), 0, 190) : null,
                'ua' => $s['ua'], 'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[customer-logins] '.$e->getMessage());
        }
    }

    /** صفوف سجل الدخول الخام (للأرشيف عند حذف الحساب) */
    public static function loginRows(int $customerId, int $limit = 500): array
    {
        return $customerId && Has::table('customer_logins')
            ? DB::table('customer_logins')->where('customer_id', $customerId)->orderByDesc('created_at')->orderByDesc('id')->limit($limit)
                ->get(['event', 'via', 'source', 'ip', 'country', 'device', 'ua', 'created_at'])->map(fn ($r) => (array) $r)->all()
            : [];
    }

    /** السجل للعرض (الأحدث أولاً): مع «تغيّر المكان» عن الدخول الذي قبله و «IP جديد» أول مرة يظهر */
    public static function history(array $rows): array
    {
        $rows = array_values($rows);
        $seen = [];
        $out = [];
        for ($i = count($rows) - 1; $i >= 0; $i--) {   // من الأقدم للأحدث لمعرفة التغيّر
            $r = (array) $rows[$i];
            $prev = $i < count($rows) - 1 ? (array) $rows[$i + 1] : null;
            $ip = $r['ip'] ?? null;
            $out[] = [
                'event' => $r['event'], 'event_label' => self::EVENTS[$r['event']] ?? $r['event'],
                'via' => $r['via'] ?? null, 'via_label' => isset($r['via']) ? (self::VIA[$r['via']] ?? $r['via']) : null,
                'source' => $r['source'], 'source_label' => self::SOURCES[$r['source']] ?? $r['source'],
                'at' => $r['created_at'] ? CarbonImmutable::parse($r['created_at'])->toIso8601String() : null,
                'ip' => $ip, 'country' => $r['country'] ?? null, 'country_name' => self::countryName($r['country'] ?? null),
                'device' => $r['device'] ?? null, 'ua' => $r['ua'] ?? null,
                'changed_from' => $prev && $prev['source'] !== $r['source'] ? (self::SOURCES[$prev['source']] ?? $prev['source']) : null,
                'new_ip' => $prev && $ip && ! isset($seen[$ip]),
            ];
            if ($ip) {
                $seen[$ip] = true;
            }
        }

        return array_reverse($out);
    }

    /** الموظف: من أين ومتى فقط */
    public static function limitHistory(array $h): array
    {
        return array_map(fn ($e) => array_intersect_key($e, array_flip(['event', 'event_label', 'via', 'via_label', 'source', 'source_label', 'at', 'changed_from'])), $h);
    }

    /** معلومات حساب عميل (صف من customers أو بيانات الحساب المحفوظة في أرشيف المحذوفين) */
    public static function of(object|array $c, ?int $customerId = null): array
    {
        $c = (object) $c;
        $id = $customerId ?? (int) ($c->id ?? 0);
        $meta = is_array($c->signup_meta ?? null) ? $c->signup_meta : (json_decode((string) ($c->signup_meta ?? ''), true) ?: []);
        if (! empty($c->signup_source)) {
            return self::shape($c->signup_source, $c->created_at ?? null, $c->signup_ip ?? null, $meta['ip_country'] ?? null,
                $meta['device'] ?? null, $meta['ua'] ?? null, $meta['lang'] ?? null, null);
        }

        return self::guess($id, $c->created_at ?? null);
    }

    /** حساب قديم بدون بيانات تسجيل: أقرب شيء لوقت التسجيل (أول زيارة / أول طلب / أول جهاز تطبيق) */
    private static function guess(int $id, $createdAt): array
    {
        $visit = $id && Has::table('activity_visits')
            ? DB::table('activity_visits')->where('customer_id', $id)->orderBy('started_at')->first(['ip', 'device', 'started_at']) : null;
        $order = $id ? DB::table('orders')->where('customer_id', $id)->orderBy('created_at')
            ->first(array_merge(['created_at'], OrderOrigin::available() ? ['client_ip', 'client_meta'] : [], Has::column('orders', 'source') ? ['source'] : []))
            : null;
        $app = $id && Has::table('app_devices') ? DB::table('app_devices')->where('customer_id', $id)->orderBy('created_at')->first(['platform', 'created_at']) : null;

        $ts = fn ($v) => $v ? CarbonImmutable::parse($v)->getTimestamp() : PHP_INT_MAX;
        $from = collect(['visit' => $ts($visit?->started_at), 'order' => $ts($order?->created_at), 'app' => $ts($app?->created_at)])
            ->filter(fn ($t) => $t < PHP_INT_MAX)->sort()->keys()->first();
        $om = $order ? (json_decode((string) ($order->client_meta ?? ''), true) ?: []) : [];
        $orderSrc = $order->source ?? ($om['platform'] ?? null);

        $source = match ($from) {
            'app' => $app->platform,
            'order' => in_array($orderSrc, ['android', 'ios'], true) ? $orderSrc : 'web',
            'visit' => 'web',
            default => null,
        };
        // IP والجهاز: من أول زيارة، وإلا من أول طلب
        $ip = $visit->ip ?? ($order->client_ip ?? null);
        $device = $visit ? null : ($om['device'] ?? null);
        $out = self::shape($source, $createdAt, $ip, $om['ip_country'] ?? null, $device, $visit ? null : ($om['ua'] ?? null), $om['lang'] ?? null,
            $from ? ['visit' => 'أول زيارة مسجّلة', 'order' => 'أول طلب', 'app' => 'أول تشغيل للتطبيق'][$from] : 'none');
        if ($visit && $visit->device) {
            $out['device'] = $visit->device;   // «آيفون · Safari» محفوظ نصاً في الزيارة
        }

        return $out;
    }

    private static function shape(?string $source, $at, ?string $ip, ?string $country, ?array $device, ?string $ua, ?string $lang, ?string $approx): array
    {
        return [
            'source' => $source,
            'source_label' => $source ? (self::SOURCES[$source] ?? $source) : null,
            'registered_at' => $at ? CarbonImmutable::parse($at)->toIso8601String() : null,
            'ip' => $ip,
            'country' => $country,
            'country_name' => self::countryName($country),
            'device' => $device ? UserAgent::describe($device) : (in_array($source, ['android', 'ios'], true) && ! $approx ? self::SOURCES[$source] : null),
            'ua' => $ua,
            'lang' => $lang,
            'approx' => $approx,   // null = محفوظ وقت التسجيل، وإلا مصدر التقدير
        ];
    }

    /** معلومات صاحب الطلب: حسابه إن وُجد، وإلا الطلب نفسه (ضيف بدون حساب) */
    public static function forOrder(object $o): array
    {
        $c = $o->customer_id ? DB::table('customers')->find($o->customer_id) : null;
        $origin = OrderOrigin::present($o);
        $order = [
            'source' => $origin['platform'], 'source_label' => $origin['platform_label'],
            'at' => $o->created_at ? CarbonImmutable::parse($o->created_at)->toIso8601String() : null,
            'ip' => $origin['ip'] ?? null, 'country' => $origin['ip_country'] ?? null, 'country_name' => self::countryName($origin['ip_country'] ?? null),
            'device' => $origin['device'] ?? ($origin['app']['model'] ?? null), 'ua' => $origin['ua'] ?? null,
        ];

        return ['account' => $c ? ['id' => $c->id, 'name' => $c->full_name] + self::of($c) : null, 'order' => $order];
    }

    /** الحسابات المحذوفة: المحفوظ في الأرشيف، أو تقدير من طلباته وأجهزته المؤرشفة (أرشيف قبل هذه الميزة) */
    public static function fromArchive(array $data, $registeredAt): array
    {
        if (! empty($data['signup'])) {
            return $data['signup'];
        }
        $c = $data['customer'] ?? [];
        if (! empty($c['signup_source'])) {
            return self::of($c, 0);
        }
        $order = collect($data['orders'] ?? [])->sortBy('created_at')->first();
        $device = collect($data['devices'] ?? [])->sortBy('created_at')->first();
        $useApp = $device && (! $order || (string) $device['created_at'] < (string) $order['created_at']);
        $source = $useApp ? $device['platform'] : ($order ? (in_array($order['source'] ?? null, ['android', 'ios'], true) ? $order['source'] : 'web') : null);
        $ip = collect($data['orders'] ?? [])->sortBy('created_at')->pluck('ip')->filter()->first();

        return self::shape($source, $registeredAt, $ip, null, null, null, null, $useApp ? 'أول تشغيل للتطبيق' : ($order ? 'أول طلب' : 'none'));
    }

    /** الموظف: من أين سجّل فقط (بدون IP والمتصفح) — مثل «مصدر الطلب» */
    public static function limit(array $info): array
    {
        return array_intersect_key($info, array_flip(['id', 'name', 'source', 'source_label', 'registered_at', 'at', 'approx']));
    }

    public static function countryName(?string $code): ?string
    {
        if (! $code) {
            return null;
        }
        $name = Has::table('countries') ? DB::table('countries')->where('code', $code)->value('name_ar') : null;
        if (! $name && class_exists(\Locale::class)) {
            $n = \Locale::getDisplayRegion('-'.$code, 'ar');
            $name = $n && $n !== $code ? $n : null;
        }

        return $name;
    }
}
