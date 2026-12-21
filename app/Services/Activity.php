<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * تتبع نشاط العملاء والزوار داخل المتجر (من جهة الخادم)
 * - كل نشاط مربوط بالزيارة، والعميل المسجّل (إن وُجد)، ومعرّف الزائر العشوائي (كوكي)، وعنوان IP
 * - الزيارة تنتهي بعد 30 دقيقة بدون نشاط، ويُسجَّل «خرج من الموقع» بوقت آخر نشاط
 * - أي خطأ في التتبع لا يؤثر على المتجر أبداً (يُتجاهل بصمت)
 * - لا تُحفظ كلمات مرور أو رموز جلسات أو بيانات دفع
 */
class Activity
{
    public const COOKIE = 'mj_vid';

    public const IDLE_MINUTES = 30;     // انتهاء الزيارة بعد هذه المدة بدون نشاط

    public const ACTIVE_MINUTES = 5;    // «نشط الآن»

    /** أنواع النشاط: [الاسم بالعربي، المجموعة] */
    public const TYPES = [
        'visit_start' => ['دخل الموقع', 'visit'],
        'visit_end' => ['خرج من الموقع', 'visit'],
        'page_view' => ['فتح صفحة', 'browse'],
        'view_category' => ['فتح قسم', 'browse'],
        'view_brand' => ['فتح علامة تجارية', 'browse'],
        'view_collection' => ['فتح مجموعة منتجات', 'browse'],
        'view_product' => ['شاهد منتج', 'browse'],
        'search' => ['بحث', 'browse'],
        'view_cart' => ['فتح السلة', 'cart'],
        'cart_add' => ['أضاف للسلة', 'cart'],
        'cart_remove' => ['حذف من السلة', 'cart'],
        'cart_qty' => ['عدّل الكمية في السلة', 'cart'],
        'checkout' => ['انتقل لإتمام الطلب', 'order'],
        'order_placed' => ['أتم عملية الشراء', 'order'],
        'view_order' => ['فتح صفحة الطلب', 'order'],
        'order_track' => ['تتبع طلباته', 'order'],
        'register' => ['أنشأ حساباً جديداً', 'account'],
        'email_verified' => ['فعّل بريده', 'account'],
        'login' => ['سجّل الدخول', 'auth'],
        'logout' => ['سجّل الخروج', 'auth'],
        'login_failed' => ['محاولة دخول فاشلة', 'auth'],
        'password_reset_request' => ['طلب استعادة كلمة المرور', 'auth'],
        'password_reset' => ['غيّر كلمة المرور (استعادة)', 'auth'],
        'view_account' => ['فتح حسابه', 'account'],
        'profile_update' => ['عدّل بيانات الحساب', 'account'],
        'password_change' => ['غيّر كلمة المرور', 'account'],
        'account_delete' => ['حذف حسابه', 'account'],
        'address_add' => ['أضاف عنوان شحن', 'account'],
        'address_update' => ['عدّل عنوان شحن', 'account'],
        'address_delete' => ['حذف عنوان شحن', 'account'],
        'address_default' => ['غيّر العنوان الافتراضي', 'account'],
        'review_add' => ['كتب تقييماً', 'account'],
        'review_update' => ['عدّل تقييمه', 'account'],
        'review_delete' => ['حذف تقييمه', 'account'],
        'stock_alert' => ['طلب إشعار عند التوفر', 'browse'],
        'admin_login_failed' => ['محاولة دخول فاشلة للوحة التحكم', 'security'],
        'blocked_attempt' => ['محاولة وصول من IP محظور', 'security'],
        'register_blocked' => ['محاولة فتح حساب ببيانات حساب محذوف محظور', 'security'],
        'order_blocked' => ['محاولة طلب ببيانات حساب محذوف محظور', 'security'],
    ];

    public const GROUPS = [
        'visit' => 'الدخول والخروج', 'browse' => 'التصفح والبحث', 'cart' => 'السلة', 'order' => 'الطلبات',
        'auth' => 'تسجيل الدخول', 'account' => 'الحساب والعناوين', 'security' => 'الأمان',
    ];

    public static function settings(): array
    {
        try {
            $t = app(Settings::class)->get('tracking');
        } catch (\Throwable) {
            $t = [];
        }

        return ['enabled' => (bool) ($t['enabled'] ?? true), 'retention_days' => max(7, min(730, (int) ($t['retention_days'] ?? 90)))];
    }

    public static function enabled(): bool
    {
        return self::settings()['enabled'];
    }

    public static function isBot(?string $ua): bool
    {
        return $ua === null || $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|headless|lighthouse|pingdom|uptime|curl|wget|python|httpclient|java\/|go-http|monitor/i', $ua);
    }

    /** معرّف الزائر العشوائي (يُنشأ ويُحفظ في كوكي عند أول زيارة) */
    public static function visitorId(Request $request): string
    {
        if ($v = $request->attributes->get('_visitor_id')) {
            return $v;
        }
        $v = (string) $request->cookie(self::COOKIE);
        if (! preg_match('/^[a-f0-9]{32}$/', $v)) {
            $v = bin2hex(random_bytes(16));
            Cookie::queue(Cookie::make(self::COOKIE, $v, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'Lax'));
        }
        $request->attributes->set('_visitor_id', $v);

        return $v;
    }

    /**
     * يسجّل نشاطاً. $customerId: إن لم يُمرَّر نأخذ العميل المسجّل دخوله حالياً.
     */
    public static function log(string $type, ?string $label = null, ?string $refType = null, ?int $refId = null, array $meta = [], ?int $customerId = null, ?Request $request = null): ?int
    {
        try {
            if (! isset(self::TYPES[$type]) || ! self::enabled()) {
                return null;
            }
            $request ??= request();
            if (self::isBot($request->userAgent()) && ! in_array(self::TYPES[$type][1], ['security', 'auth'], true)) {
                return null;
            }
            $customerId ??= self::customerId();
            $ip = ClientIp::get($request);
            $vid = self::visitorId($request);
            $visit = $type === 'blocked_attempt' ? null : self::touch($request, $vid, $ip, $type === 'login_failed' ? null : $customerId);

            $id = DB::table('activity_logs')->insertGetId([
                'visit_id' => $visit, 'visitor_id' => $vid, 'customer_id' => $customerId, 'ip' => $ip, 'type' => $type,
                'label' => $label !== null ? Str::limit(trim(preg_replace('/\s+/u', ' ', $label)), 185, '…') : null,
                'path' => self::path($request),
                'ref_type' => $refType, 'ref_id' => $refId,
                'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                'created_at' => now(),
            ]);
            // دخل حسابه أثناء الزيارة: ما تصفّحه قبل الدخول في نفس الزيارة يُنسب له أيضاً
            if ($visit && $customerId && in_array($type, ['login', 'register'], true)) {
                DB::table('activity_logs')->where('visit_id', $visit)->whereNull('customer_id')->update(['customer_id' => $customerId]);
            }

            return $id;
        } catch (\Throwable $e) {
            Log::warning('[activity] '.$e->getMessage());

            return null;
        }
    }

    /**
     * البحث الفوري يُرسل طلباً مع كل حرف: نحدّث آخر بحث للزائر (خلال دقيقة) بدل إنشاء سجل لكل حرف
     */
    public static function logSearch(string $q, int $results): void
    {
        try {
            $q = trim(preg_replace('/\s+/u', ' ', $q));
            if (mb_strlen($q) < 2 || ! self::enabled()) {
                return;
            }
            $request = request();
            if (self::isBot($request->userAgent())) {
                return;
            }
            $vid = self::visitorId($request);
            $last = DB::table('activity_logs')->where('visitor_id', $vid)->where('type', 'search')
                ->where('created_at', '>=', now()->subMinute())->orderByDesc('id')->first(['id', 'label']);
            if ($last && $last->label !== null) {
                $a = mb_strtolower($last->label);
                $b = mb_strtolower($q);
                if ($a === $b || str_starts_with($b, $a) || str_starts_with($a, $b)) {
                    if ($a !== $b && mb_strlen($b) >= mb_strlen($a)) {
                        DB::table('activity_logs')->where('id', $last->id)->update(['label' => mb_substr($q, 0, 185), 'meta' => json_encode(['results' => $results])]);
                    }

                    return;
                }
            }
            self::log('search', $q, null, null, ['results' => $results]);
        } catch (\Throwable) {
            // التتبع لا يؤثر على البحث
        }
    }

    /** يبدأ زيارة جديدة أو يحدّث الحالية، ويعيد رقمها */
    private static function touch(Request $request, string $vid, string $ip, ?int $customerId): ?int
    {
        $memo = $request->attributes->get('_visit_id');
        if ($memo) {
            if ($customerId) {
                DB::table('activity_visits')->where('id', $memo)->whereNull('customer_id')->update(['customer_id' => $customerId]);
            }

            return $memo;
        }
        $now = now();
        $visit = DB::table('activity_visits')->where('visitor_id', $vid)->whereNull('ended_at')
            ->where('last_seen_at', '>=', $now->copy()->subMinutes(self::IDLE_MINUTES))->orderByDesc('id')->first(['id', 'customer_id']);
        if ($visit) {
            DB::table('activity_visits')->where('id', $visit->id)->update(array_filter([
                'last_seen_at' => $now, 'ip' => $ip, 'hits' => DB::raw('hits + 1'),
                'customer_id' => $customerId && ! $visit->customer_id ? $customerId : null,
            ], fn ($v) => $v !== null));
            $request->attributes->set('_visit_id', $visit->id);

            return $visit->id;
        }
        // الزيارة السابقة لهذا الزائر انتهت: نسجّل خروجه بوقت آخر نشاط
        self::closeIdle($vid);
        $ref = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        $id = DB::table('activity_visits')->insertGetId([
            'visitor_id' => $vid, 'customer_id' => $customerId, 'ip' => $ip,
            'device' => AdminDevices::describe((string) $request->userAgent()),
            'referrer' => $ref && $ref !== $request->getHost() ? mb_substr($ref, 0, 120) : null,
            'landing' => self::path($request), 'hits' => 1,
            'started_at' => $now, 'last_seen_at' => $now,
        ]);
        $request->attributes->set('_visit_id', $id);
        DB::table('activity_logs')->insert([
            'visit_id' => $id, 'visitor_id' => $vid, 'customer_id' => $customerId, 'ip' => $ip, 'type' => 'visit_start',
            'label' => $ref && $ref !== $request->getHost() ? 'قادم من '.mb_substr($ref, 0, 100) : null,
            'path' => self::path($request), 'created_at' => $now,
        ]);

        return $id;
    }

    /** ينهي الزيارات الخاملة (أكثر من 30 دقيقة) ويسجّل «خرج من الموقع» بوقت آخر نشاط */
    public static function closeIdle(?string $visitorId = null, int $limit = 300): int
    {
        try {
            $rows = DB::table('activity_visits')->whereNull('ended_at')
                ->where('last_seen_at', '<', now()->subMinutes(self::IDLE_MINUTES))
                ->when($visitorId, fn ($q) => $q->where('visitor_id', $visitorId))
                ->orderBy('id')->limit($limit)->get();
            $on = self::enabled();
            foreach ($rows as $v) {
                if (! $on) {   // التتبع متوقف: نغلق الزيارة فقط بدون تسجيل أي نشاط جديد
                    DB::table('activity_visits')->where('id', $v->id)->update(['ended_at' => $v->last_seen_at]);

                    continue;
                }
                DB::table('activity_logs')->insert([
                    'visit_id' => $v->id, 'visitor_id' => $v->visitor_id, 'customer_id' => $v->customer_id, 'ip' => $v->ip,
                    'type' => 'visit_end', 'label' => 'انتهت الزيارة · '.self::duration($v->started_at, $v->last_seen_at),
                    'meta' => json_encode(['pages' => (int) $v->hits]), 'created_at' => $v->last_seen_at,
                ]);
                DB::table('activity_visits')->where('id', $v->id)->update(['ended_at' => $v->last_seen_at]);
            }

            return $rows->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /** يحذف السجلات الأقدم من مدة الاحتفاظ (دفعات صغيرة حتى لا يُثقل السيرفر) */
    /**
     * حذف السجلات الأقدم من $days يوماً (الافتراضي: مدة الاحتفاظ)، و $days = 0 يحذف كل السجلات
     */
    public static function prune(int $batches = 10, ?int $days = null): int
    {
        $days ??= self::settings()['retention_days'];
        $before = $days > 0 ? now()->subDays($days) : null;
        $n = 0;
        for ($i = 0; $i < $batches; $i++) {
            $d = DB::table('activity_logs')->when($before, fn ($q) => $q->where('created_at', '<', $before))->orderBy('id')->limit(5000)->delete();
            $n += $d;
            if ($d < 5000) {
                break;
            }
        }
        if ($before) {
            DB::table('activity_visits')->where('last_seen_at', '<', $before)->limit(20000)->delete();
        } else {
            DB::table('activity_visits')->delete();
        }
        Cache::forget('activity:live-blocks');

        return $n;
    }

    /** صيانة خفيفة تلقائية (من لوحة التحكم): إنهاء الزيارات الخاملة كل دقيقة، والحذف القديم كل 6 ساعات */
    public static function housekeeping(): void
    {
        if (Cache::add('activity:close', 1, 60)) {
            self::closeIdle();
        }
        if (Cache::add('activity:prune', 1, 6 * 3600)) {
            try {
                self::prune();
            } catch (\Throwable) {
                // تُعاد المحاولة لاحقاً
            }
        }
        // للسيرفر بدون cron: حذف الكاش المنتهي مرة واحدة في اليوم (cache:prune-expired كل ساعة مع cron)
        if (config('cache.default') === 'database' && Cache::add('cache:prune-expired', 1, 86400)) {
            try {
                self::pruneCache();
            } catch (\Throwable) {
                // تُعاد المحاولة غداً
            }
        }
    }

    /** يحذف صفوف الكاش المنتهية من جدول cache (عدّادات المحاولات throttle وغيرها) على دفعات — فقط إذا كان الكاش في قاعدة البيانات */
    public static function pruneCache(int $batches = 20): int
    {
        if (config('cache.default') !== 'database') {
            return 0;
        }
        $store = (array) config('cache.stores.database');
        $table = DB::connection($store['connection'] ?? null)->table($store['table'] ?? 'cache');
        $n = 0;
        for ($i = 0; $i < $batches; $i++) {
            $d = (clone $table)->where('expiration', '<', time())->limit(5000)->delete();
            $n += $d;
            if ($d < 5000) {
                break;
            }
        }

        return $n;
    }

    public static function label(string $type): string
    {
        return self::TYPES[$type][0] ?? $type;
    }

    public static function maskEmail(string $email): string
    {
        [$u, $d] = array_pad(explode('@', $email, 2), 2, '');

        return $d === '' ? mb_substr($email, 0, 2).'***' : mb_substr($u, 0, 2).'***@'.$d;
    }

    private static function customerId(): ?int
    {
        try {
            $c = Auth::guard('customer')->user();

            return $c ? (int) $c->id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function path(Request $request): string
    {
        // مسار صفحة المتجر فقط (طلبات الـ API تأخذ مسار الصفحة التي أرسلتها)
        if ($request->is('api/*')) {
            $ref = (string) $request->headers->get('referer');
            $host = parse_url($ref, PHP_URL_HOST);
            if ($host && $host === $request->getHost()) {
                $p = (string) parse_url($ref, PHP_URL_PATH);
                $q = parse_url($ref, PHP_URL_QUERY);
                parse_str((string) $q, $qs);

                return mb_substr($p.(isset($qs['q']) && is_string($qs['q']) && $p === '/search' ? '?q='.rawurlencode($qs['q']) : ''), 0, 190);
            }

            return '';
        }
        $p = '/'.ltrim($request->path(), '/');

        $q = $request->query('q');

        return mb_substr($p === '/search' && is_string($q) && $q !== '' ? $p.'?q='.rawurlencode($q) : $p, 0, 190);
    }

    public static function duration(string $from, string $to): string
    {
        $s = max(0, strtotime($to) - strtotime($from));
        if ($s < 60) {
            return 'أقل من دقيقة';
        }
        $m = intdiv($s, 60);
        if ($m < 60) {
            return $m === 1 ? 'دقيقة' : ($m === 2 ? 'دقيقتان' : "{$m} دقيقة");
        }
        $h = intdiv($m, 60);

        return $h.' ساعة'.($m % 60 ? ' و'.($m % 60).' دقيقة' : '');
    }
}
