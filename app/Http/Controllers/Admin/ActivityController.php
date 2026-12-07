<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Activity;
use App\Services\ClientIp;
use App\Services\IpBlocks;
use App\Services\OrderNumber;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * لوحة التحكم ← تتبع نشاط العملاء (للمالك والمدير فقط):
 * المباشر، سجل الأنشطة، عناوين IP، تفاصيل عميل/IP/زائر، الحظر، التصدير، الإعدادات
 */
class ActivityController extends Controller
{
    private const TZ = 'Asia/Kuwait';

    /** GET /api/admin/activity/live?after=ID — قسم «تتبع نشاط العملاء» في الرئيسية (يتحدث تلقائياً) */
    public function live(Request $request): JsonResponse
    {
        Activity::housekeeping();
        $after = $request->integer('after');
        $active = now()->subMinutes(Activity::ACTIVE_MINUTES);
        $today = now(self::TZ)->startOfDay()->utc();

        $feed = DB::table('activity_logs')->when($after > 0, fn ($q) => $q->where('id', '>', $after))
            ->orderByDesc('id')->limit($after > 0 ? 50 : 25)->get();

        // الأجزاء الأثقل تُحسب مرة كل 30 ثانية
        $blocks = Cache::remember('activity:live-blocks', 30, function () {
            $week = now()->subDays(7);
            $top = fn (string $type, string $table, string $col) => DB::table('activity_logs as l')
                ->join($table.' as t', 't.id', '=', 'l.ref_id')
                ->where('l.type', $type)->where('l.created_at', '>=', $week)
                ->groupBy('l.ref_id', 't.slug')->orderByDesc('n')->limit(6)
                ->get([DB::raw('l.ref_id as id'), 't.slug', DB::raw("MAX(t.{$col}) as name"), DB::raw('COUNT(*) as n'), DB::raw('COUNT(DISTINCT l.visitor_id) as visitors')]);

            return [
                'top_products' => $top('view_product', 'products', 'name_ar'),
                'top_categories' => $top('view_category', 'categories', 'name_ar'),
                'alerts' => $this->suspicious(),
            ];
        });

        return response()->json([
            'kpis' => [
                'active_visitors' => DB::table('activity_visits')->whereNull('ended_at')->where('last_seen_at', '>=', $active)->count(),
                'active_customers' => DB::table('activity_visits')->whereNull('ended_at')->where('last_seen_at', '>=', $active)->whereNotNull('customer_id')->distinct()->count('customer_id'),
                'visits_today' => DB::table('activity_visits')->where('started_at', '>=', $today)->count(),
                'views_today' => DB::table('activity_logs')->where('created_at', '>=', $today)->whereIn('type', ['page_view', 'view_product', 'view_category', 'view_brand', 'view_collection'])->count(),
                'cart_today' => DB::table('activity_logs')->where('created_at', '>=', $today)->where('type', 'cart_add')->count(),
                'blocked_today' => DB::table('activity_logs')->where('created_at', '>=', $today)->where('type', 'blocked_attempt')->count(),
            ],
            'feed' => $this->present($feed),
            'recent_ips' => $this->recentIps(),
            'recent_cart' => $this->present(DB::table('activity_logs')->where('type', 'cart_add')->orderByDesc('id')->limit(8)->get()),
            'recent_auth' => $this->present(DB::table('activity_logs')->whereIn('type', ['login', 'logout', 'login_failed', 'register', 'admin_login_failed'])->orderByDesc('id')->limit(8)->get()),
            'enabled' => Activity::enabled(),
        ] + $blocks);
    }

    /** GET /api/admin/activity — سجل كل الأنشطة مع البحث والفلاتر */
    public function index(Request $request): JsonResponse
    {
        Activity::housekeeping();
        $per = 50;
        $q = $this->filtered($request);
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($request->integer('page', 1), $pages));
        $rows = $q->orderByDesc('l.id')->offset(($page - 1) * $per)->limit($per)->get(['l.*']);

        return response()->json([
            'activities' => $this->present($rows),
            'total' => $total, 'page' => $page, 'pages' => $pages,
            'types' => collect(Activity::TYPES)->map(fn ($t, $k) => ['key' => $k, 'name' => $t[0], 'group' => $t[1]])->values(),
            'groups' => Activity::GROUPS,
        ]);
    }

    /** GET /api/admin/activity/export — تصدير السجل (بنفس الفلاتر) إلى ملف CSV يفتح في Excel */
    public function export(Request $request): StreamedResponse
    {
        $q = $this->filtered($request)->leftJoin('customers as c', 'c.id', '=', 'l.customer_id')
            ->leftJoin('activity_visits as v', 'v.id', '=', 'l.visit_id')
            ->orderByDesc('l.id')->limit(100000)
            ->select(['l.id', 'l.created_at', 'l.type', 'l.label', 'l.ip', 'l.path', 'l.meta', 'c.full_name', 'c.email', 'v.device']);

        return response()->streamDownload(function () use ($q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // ليقرأ Excel العربية بشكل صحيح
            fputcsv($out, ['التاريخ والوقت (الكويت)', 'النشاط', 'التفاصيل', 'العميل', 'البريد', 'IP', 'الجهاز', 'الصفحة']);
            foreach ($q->lazyById(2000, 'l.id', 'id') as $r) {
                fputcsv($out, [
                    Carbon::parse($r->created_at)->timezone(self::TZ)->format('Y-m-d H:i:s'),
                    Activity::label($r->type), $this->csvSafe($r->label), $this->csvSafe($r->full_name ?: 'زائر'), $r->email, $r->ip, $r->device, $this->csvSafe($r->path),
                ]);
            }
            fclose($out);
        }, 'activity-'.now(self::TZ)->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** GET /api/admin/activity/ips — عناوين IP: الزيارات، الصفحات، آخر نشاط، العملاء، الحالة */
    public function ips(Request $request): JsonResponse
    {
        Activity::housekeeping();
        $per = 30;
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $blocked = DB::table('ip_blocks')->pluck('ip')->all();
        $exact = array_values(array_filter($blocked, fn ($b) => ! str_contains($b, '/')));

        $base = DB::table('activity_visits')
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $w->where(fn ($x) => $x->where('ip', 'like', addcslashes($q, '%_\\').'%')
                    ->orWhereIn('customer_id', DB::table('customers')->where('full_name', 'like', $like)->orWhere('email', 'like', $like)->select('id')));
            })
            ->when($status === 'blocked', fn ($w) => $w->whereIn('ip', $exact ?: ['-']))
            ->when($status === 'allowed', fn ($w) => $w->whereNotIn('ip', $exact ?: ['-']));
        $total = (clone $base)->distinct()->count('ip');
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($request->integer('page', 1), $pages));
        $rows = $base->groupBy('ip')->orderByDesc('last')->offset(($page - 1) * $per)->limit($per)
            ->get(['ip', DB::raw('COUNT(*) as visits'), DB::raw('SUM(hits) as pages'), DB::raw('MIN(started_at) as first'), DB::raw('MAX(last_seen_at) as last'),
                DB::raw('COUNT(DISTINCT customer_id) as customers'), DB::raw('COUNT(DISTINCT visitor_id) as visitors'), DB::raw('MAX(device) as device')]);
        $ipList = $rows->pluck('ip')->all();
        $acts = DB::table('activity_logs')->whereIn('ip', $ipList)->groupBy('ip')->pluck(DB::raw('COUNT(*)'), 'ip');
        $fails = DB::table('activity_logs')->whereIn('ip', $ipList)->whereIn('type', ['login_failed', 'admin_login_failed'])->where('created_at', '>=', now()->subDays(7))->groupBy('ip')->pluck(DB::raw('COUNT(*)'), 'ip');
        $names = DB::table('activity_visits as v')->join('customers as c', 'c.id', '=', 'v.customer_id')->whereIn('v.ip', $ipList)
            ->distinct()->get(['v.ip', 'c.id', 'c.full_name'])->groupBy('ip');
        $activeSince = now()->subMinutes(Activity::ACTIVE_MINUTES);

        return response()->json([
            'ips' => $rows->map(fn ($r) => [
                'ip' => $r->ip, 'visits' => (int) $r->visits, 'pages' => (int) $r->pages, 'activities' => (int) ($acts[$r->ip] ?? 0),
                'failed_logins' => (int) ($fails[$r->ip] ?? 0), 'visitors' => (int) $r->visitors,
                'customers' => ($names[$r->ip] ?? collect())->take(3)->map(fn ($c) => ['id' => $c->id, 'name' => $c->full_name])->values(),
                'customers_count' => (int) $r->customers, 'device' => $r->device,
                'first' => $this->iso($r->first), 'last' => $this->iso($r->last), 'active' => Carbon::parse($r->last)->gte($activeSince),
                'blocked' => IpBlocks::isBlocked($r->ip),
            ]),
            'total' => $total, 'page' => $page, 'pages' => $pages,
        ]);
    }

    /** GET /api/admin/activity/subject?kind=customer|ip|visitor&id=… — الملف الكامل والسجل الزمني */
    public function subject(Request $request): JsonResponse
    {
        Activity::housekeeping();
        $kind = (string) $request->query('kind');
        $id = trim((string) $request->query('id'));
        abort_unless(in_array($kind, ['customer', 'ip', 'visitor'], true) && $id !== '', 404, 'غير موجود.');
        $col = ['customer' => 'customer_id', 'ip' => 'ip', 'visitor' => 'visitor_id'][$kind];
        if ($kind === 'customer') {
            $id = (string) (int) $id;
        }

        $per = 60;
        $q = DB::table('activity_logs as l')->where('l.'.$col, $id);
        $this->applyTypeDate($q, $request);
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($request->integer('page', 1), $pages));
        $asc = $request->query('order') === 'asc';
        $rows = $q->orderBy('l.id', $asc ? 'asc' : 'desc')->offset(($page - 1) * $per)->limit($per)->get(['l.*']);

        $visits = DB::table('activity_visits')->where($col, $id);
        $summary = [
            'visits' => (clone $visits)->count(),
            'first' => $this->iso((clone $visits)->min('started_at') ?? DB::table('activity_logs')->where($col, $id)->min('created_at')),
            'last' => $this->iso((clone $visits)->max('last_seen_at') ?? DB::table('activity_logs')->where($col, $id)->max('created_at')),
            'active' => (clone $visits)->whereNull('ended_at')->where('last_seen_at', '>=', now()->subMinutes(Activity::ACTIVE_MINUTES))->exists(),
            'devices' => (clone $visits)->whereNotNull('device')->groupBy('device')->orderByDesc(DB::raw('COUNT(*)'))->limit(5)->pluck('device'),
            'counts' => DB::table('activity_logs')->where($col, $id)->groupBy('type')->pluck(DB::raw('COUNT(*)'), 'type'),
            'top_products' => DB::table('activity_logs as l')->join('products as p', 'p.id', '=', 'l.ref_id')
                ->where('l.'.$col, $id)->where('l.type', 'view_product')->groupBy('l.ref_id', 'p.slug')->orderByDesc('n')->limit(5)
                ->get([DB::raw('l.ref_id as id'), 'p.slug', DB::raw('MAX(p.name_ar) as name'), DB::raw('COUNT(*) as n')]),
        ];
        if ($kind !== 'ip') {
            $summary['ips'] = DB::table('activity_logs')->where($col, $id)->groupBy('ip')->orderByDesc('last')
                ->limit(20)->get(['ip', DB::raw('COUNT(*) as n'), DB::raw('MAX(created_at) as last')])
                ->map(fn ($r) => ['ip' => $r->ip, 'n' => (int) $r->n, 'last' => $this->iso($r->last), 'blocked' => IpBlocks::isBlocked($r->ip)]);
        }
        if ($kind !== 'customer') {
            $summary['customers'] = DB::table('activity_logs as l')->join('customers as c', 'c.id', '=', 'l.customer_id')
                ->where('l.'.$col, $id)->distinct()->limit(20)->get(['c.id', 'c.full_name as name', 'c.email']);
        }
        if ($kind === 'customer') {
            $c = DB::table('customers')->find((int) $id);
            $summary['customer'] = $c ? ['id' => $c->id, 'name' => $c->full_name, 'email' => $c->email, 'phone' => trim(($c->phone_country ?? '').' '.$c->phone),
                'status' => $c->status, 'created_at' => $this->iso($c->created_at), 'last_login_at' => $this->iso($c->last_login_at),
                'orders' => DB::table('orders')->where('customer_id', $c->id)->count()] : null;
        }
        if ($kind === 'ip') {
            $entry = IpBlocks::match($id);
            $b = $entry ? DB::table('ip_blocks as b')->leftJoin('admins as a', 'a.id', '=', 'b.blocked_by')->where('b.ip', $entry)->first(['b.*', 'a.name as admin']) : null;
            $summary['block'] = $b ? $this->block($b) : null;
            $summary['visitors'] = DB::table('activity_logs')->where('ip', $id)->distinct()->count('visitor_id');
        }

        return response()->json([
            'kind' => $kind, 'id' => $id, 'summary' => $summary,
            'activities' => $this->present($rows), 'total' => $total, 'page' => $page, 'pages' => $pages,
        ]);
    }

    // ===================== الحظر =====================

    /** GET /api/admin/ip-blocks */
    public function blocks(): JsonResponse
    {
        $rows = DB::table('ip_blocks as b')->leftJoin('admins as a', 'a.id', '=', 'b.blocked_by')->orderByDesc('b.created_at')->get(['b.*', 'a.name as admin']);

        return response()->json(['blocks' => $rows->map(fn ($b) => $this->block($b)), 'my_ip' => ClientIp::get(request())]);
    }

    /** POST /api/admin/ip-blocks {ip, reason?, notes?} */
    public function storeBlock(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ip' => ['required', 'string', 'max:50'],
            'reason' => ['nullable', 'string', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['ip.required' => 'اكتب عنوان IP.']);
        $ip = IpBlocks::normalize($d['ip']);
        if (! $ip) {
            return $this->fail(['ip' => 'عنوان IP غير صحيح. مثال: 185.23.10.4 أو نطاق 185.23.10.0/24'], 'عنوان IP غير صحيح.');
        }
        $mine = ClientIp::get($request);
        if (IpUtils::checkIp($mine, $ip)) {
            return $this->fail(['ip' => 'هذا عنوانك الحالي — لا يمكنك حظر نفسك.'], 'هذا عنوانك الحالي — لا يمكنك حظر نفسك.');
        }
        if (DB::table('ip_blocks')->where('ip', $ip)->exists()) {
            return $this->fail(['ip' => 'هذا العنوان محظور من قبل.'], 'هذا العنوان محظور من قبل.');
        }
        DB::table('ip_blocks')->insert([
            'ip' => $ip, 'reason' => $this->clean($d['reason'] ?? null, 190), 'notes' => $this->clean($d['notes'] ?? null, 2000),
            'blocked_by' => $request->user('admin')->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        IpBlocks::forget();
        Cache::forget('activity:live-blocks');

        return response()->json(['message' => "تم حظر {$ip}. لن يستطيع الوصول للمتجر."], 201);
    }

    /** PUT /api/admin/ip-blocks/{id} {reason?, notes?} */
    public function updateBlock(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:190'], 'notes' => ['nullable', 'string', 'max:2000']]);
        DB::table('ip_blocks')->where('id', $id)->exists() || abort(404, 'غير موجود.');
        DB::table('ip_blocks')->where('id', $id)->update(['reason' => $this->clean($d['reason'] ?? null, 190), 'notes' => $this->clean($d['notes'] ?? null, 2000), 'updated_at' => now()]);

        return response()->json(['message' => 'تم حفظ السبب والملاحظات.']);
    }

    /** DELETE /api/admin/ip-blocks/{id} */
    public function destroyBlock(int $id): JsonResponse
    {
        $ip = DB::table('ip_blocks')->where('id', $id)->value('ip') ?? abort(404, 'غير موجود.');
        DB::table('ip_blocks')->where('id', $id)->delete();
        IpBlocks::forget();
        Cache::forget('activity:live-blocks');

        return response()->json(['message' => "تم إلغاء حظر {$ip}."]);
    }

    // ===================== الإعدادات =====================

    /** GET /api/admin/activity/settings */
    public function settings(): JsonResponse
    {
        $c = fn ($d) => DB::table('activity_logs')->where('created_at', '<', now()->subDays($d))->count();

        return response()->json(Activity::settings() + [
            'rows' => DB::table('activity_logs')->count(),
            'older' => ['1' => $c(1), '7' => $c(7), '30' => $c(30), '90' => $c(90)],
            'oldest' => $this->iso(DB::table('activity_logs')->min('created_at')),
        ]);
    }

    /** PUT /api/admin/activity/settings {enabled, retention_days} */
    public function updateSettings(Request $request, Settings $settings): JsonResponse
    {
        $d = $request->validate(['enabled' => ['required', 'boolean'], 'retention_days' => ['required', 'integer', 'between:7,730']],
            ['retention_days.between' => 'مدة الاحتفاظ من 7 إلى 730 يوماً.']);
        $settings->set('tracking', ['enabled' => (bool) $d['enabled'], 'retention_days' => (int) $d['retention_days']]);
        Cache::forget('activity:prune');

        return response()->json(['message' => 'تم حفظ إعدادات التتبع.'] + Activity::settings());
    }

    /** POST /api/admin/activity/prune {days} — حذف السجلات الأقدم من عدد أيام (0 = حذف كل السجلات) */
    public function prune(Request $request): JsonResponse
    {
        $v = $request->validate(['days' => ['nullable', 'integer', 'in:0,1,7,30,90']]);
        $days = isset($v['days']) ? (int) $v['days'] : null;
        $n = Activity::prune(500, $days);
        $left = DB::table('activity_logs')->count();
        $what = $days === 0 ? 'كل السجلات' : 'السجلات الأقدم من '.($days ?? Activity::settings()['retention_days']).' يوماً';
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => 'activity.prune', 'entity' => 'activity_logs', 'entity_id' => null,
            'details' => json_encode(['days' => $days, 'deleted' => $n]), 'ip' => $request->ip(), 'created_at' => now()]);

        return response()->json([
            'message' => $n ? 'تم حذف '.number_format($n)." سجل ({$what})." : "لا توجد سجلات للحذف ({$what}).",
            'deleted' => $n, 'rows' => $left,
        ]);
    }

    // ===================== مساعدات =====================

    /** الأنشطة المشبوهة خلال الساعة الأخيرة (لكل IP) */
    private function suspicious(): array
    {
        $rules = [
            'blocked_attempt' => [1, 'IP محظور يحاول الوصول للمتجر', 'high'],
            'admin_login_failed' => [3, 'محاولات دخول فاشلة للوحة التحكم', 'high'],
            'login_failed' => [5, 'محاولات دخول فاشلة متكررة لحسابات العملاء', 'high'],
            'register' => [3, 'إنشاء حسابات كثيرة من نفس العنوان', 'mid'],
            'password_reset_request' => [5, 'طلبات استعادة كلمة مرور متكررة', 'mid'],
            'order_placed' => [4, 'طلبات كثيرة من نفس العنوان خلال ساعة', 'mid'],
        ];
        $out = [];
        $rows = DB::table('activity_logs')->where('created_at', '>=', now()->subHour())->whereIn('type', array_keys($rules))
            ->groupBy('ip', 'type')->get(['ip', 'type', DB::raw('COUNT(*) as n'), DB::raw('MAX(created_at) as last')]);
        foreach ($rows as $r) {
            [$min, $text, $level] = $rules[$r->type];
            if ($r->n >= $min) {
                $out[] = ['ip' => $r->ip, 'type' => $r->type, 'text' => $text, 'count' => (int) $r->n, 'last' => $this->iso($r->last), 'level' => $level, 'blocked' => IpBlocks::isBlocked($r->ip)];
            }
        }
        // تصفح سريع جداً: أكثر من 120 صفحة خلال 10 دقائق (غالباً برنامج آلي ينسخ المتجر)
        $flood = DB::table('activity_logs')->where('created_at', '>=', now()->subMinutes(10))
            ->whereIn('type', ['page_view', 'view_product', 'view_category', 'view_brand', 'view_collection', 'search'])
            ->groupBy('ip')->havingRaw('COUNT(*) >= 120')->get(['ip', DB::raw('COUNT(*) as n'), DB::raw('MAX(created_at) as last')]);
        foreach ($flood as $r) {
            $out[] = ['ip' => $r->ip, 'type' => 'flood', 'text' => 'تصفح سريع جداً (قد يكون برنامجاً آلياً)', 'count' => (int) $r->n, 'last' => $this->iso($r->last), 'level' => 'mid', 'blocked' => IpBlocks::isBlocked($r->ip)];
        }
        usort($out, fn ($a, $b) => strcmp($b['last'], $a['last']));

        return array_slice($out, 0, 20);
    }

    private function recentIps(): Collection
    {
        $rows = DB::table('activity_visits')->groupBy('ip')->orderByDesc('last')->limit(10)
            ->get(['ip', DB::raw('MAX(last_seen_at) as last'), DB::raw('COUNT(*) as visits'), DB::raw('MAX(customer_id) as customer_id'), DB::raw('MAX(device) as device')]);
        $names = DB::table('customers')->whereIn('id', $rows->pluck('customer_id')->filter())->pluck('full_name', 'id');
        $since = now()->subMinutes(Activity::ACTIVE_MINUTES);

        return $rows->map(fn ($r) => [
            'ip' => $r->ip, 'last' => $this->iso($r->last), 'visits' => (int) $r->visits, 'device' => $r->device,
            'customer' => $r->customer_id ? ['id' => (int) $r->customer_id, 'name' => $names[$r->customer_id] ?? null] : null,
            'active' => Carbon::parse($r->last)->gte($since), 'blocked' => IpBlocks::isBlocked($r->ip),
        ]);
    }

    /** الاستعلام مع فلاتر صفحة السجل */
    private function filtered(Request $request)
    {
        $q = DB::table('activity_logs as l');
        $s = trim((string) $request->query('q', ''));
        if ($s !== '') {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(function ($w) use ($s, $like) {
                if (preg_match('/^[0-9a-f.:]+$/i', $s)) {
                    $w->orWhere('l.ip', 'like', addcslashes($s, '%_\\').'%');
                }
                $w->orWhereIn('l.customer_id', DB::table('customers')->where('full_name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->select('id'))
                    ->orWhere('l.label', 'like', $like);
            });
        }
        foreach (['customer_id' => 'customer_id', 'ip' => 'ip', 'visitor' => 'visitor_id'] as $param => $col) {
            if ($v = trim((string) $request->query($param, ''))) {
                $q->where('l.'.$col, $v);
            }
        }
        $this->applyTypeDate($q, $request);
        $st = (string) $request->query('ip_status', '');
        if (in_array($st, ['blocked', 'allowed'], true)) {
            $exact = DB::table('ip_blocks')->where('ip', 'not like', '%/%')->pluck('ip')->all() ?: ['-'];
            $st === 'blocked' ? $q->whereIn('l.ip', $exact) : $q->whereNotIn('l.ip', $exact);
        }
        if ($request->query('who') === 'customers') {
            $q->whereNotNull('l.customer_id');
        } elseif ($request->query('who') === 'guests') {
            $q->whereNull('l.customer_id');
        }

        return $q;
    }

    private function applyTypeDate($q, Request $request): void
    {
        $type = (string) $request->query('type', '');
        if (str_starts_with($type, 'group:')) {
            $g = substr($type, 6);
            $q->whereIn('l.type', array_keys(array_filter(Activity::TYPES, fn ($t) => $t[1] === $g)) ?: ['-']);
        } elseif ($type !== '' && isset(Activity::TYPES[$type])) {
            $q->where('l.type', $type);
        }
        foreach (['from' => 'startOfDay', 'to' => 'endOfDay'] as $p => $fn) {
            $v = (string) $request->query($p, '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $q->where('l.created_at', $p === 'from' ? '>=' : '<=', Carbon::parse($v, self::TZ)->{$fn}()->utc());
            }
        }
    }

    /** صفوف السجل للوحة: اسم النشاط، العميل، رابط المنتج/القسم، حالة الـ IP */
    private function present(Collection $rows): array
    {
        $customers = DB::table('customers')->whereIn('id', $rows->pluck('customer_id')->filter()->unique())->get(['id', 'full_name', 'email'])->keyBy('id');
        $slugs = [];
        foreach (['product' => 'products', 'category' => 'categories', 'brand' => 'brands'] as $t => $table) {
            $ids = $rows->where('ref_type', $t)->pluck('ref_id')->filter()->unique();
            $slugs[$t] = $ids->isEmpty() ? collect() : DB::table($table)->whereIn('id', $ids)->pluck('slug', 'id');
        }
        $orders = $rows->where('ref_type', 'order')->pluck('ref_id')->filter()->unique();
        $orderNums = $orders->isEmpty() ? collect() : DB::table('orders')->whereIn('id', $orders)->get()->keyBy('id')->map(fn ($o) => OrderNumber::of($o));
        $devices = DB::table('activity_visits')->whereIn('id', $rows->pluck('visit_id')->filter()->unique())->pluck('device', 'id');

        return $rows->map(function ($r) use ($customers, $slugs, $orderNums, $devices) {
            $c = $r->customer_id ? ($customers[$r->customer_id] ?? null) : null;
            $link = match ($r->ref_type) {
                'product' => isset($slugs['product'][$r->ref_id]) ? '/p/'.rawurlencode($slugs['product'][$r->ref_id]) : null,
                'category' => isset($slugs['category'][$r->ref_id]) ? '/c/'.rawurlencode($slugs['category'][$r->ref_id]) : null,
                'brand' => isset($slugs['brand'][$r->ref_id]) ? '/b/'.rawurlencode($slugs['brand'][$r->ref_id]) : null,
                default => null,
            };

            return [
                'id' => $r->id, 'type' => $r->type, 'type_ar' => Activity::label($r->type), 'group' => Activity::TYPES[$r->type][1] ?? 'browse',
                'label' => $r->label, 'path' => $r->path ?: null, 'link' => $link,
                'order' => $r->ref_type === 'order' && isset($orderNums[$r->ref_id]) ? ['id' => (int) $r->ref_id, 'number' => $orderNums[$r->ref_id]] : null,
                'meta' => $r->meta ? json_decode($r->meta, true) : null,
                'ip' => $r->ip, 'blocked' => IpBlocks::isBlocked($r->ip), 'visitor' => $r->visitor_id,
                'device' => $r->visit_id ? ($devices[$r->visit_id] ?? null) : null,
                'customer' => $c ? ['id' => $c->id, 'name' => $c->full_name, 'email' => $c->email] : null,
                'at' => $this->iso($r->created_at),
            ];
        })->values()->all();
    }

    private function block(object $b): array
    {
        return [
            'id' => $b->id, 'ip' => $b->ip, 'reason' => $b->reason, 'notes' => $b->notes, 'admin' => $b->admin ?? null,
            'attempts' => (int) $b->attempts, 'last_attempt_at' => $this->iso($b->last_attempt_at), 'created_at' => $this->iso($b->created_at),
        ];
    }

    private function iso(?string $d): ?string
    {
        return $d ? Carbon::parse($d)->toIso8601String() : null;
    }

    private function clean(?string $s, int $max): ?string
    {
        $s = trim(strip_tags((string) $s));

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    /** يمنع تنفيذ صيغ Excel من نص أدخله زائر (CSV injection) */
    private function csvSafe(?string $s): ?string
    {
        return $s !== null && preg_match('/^[=+\-@\t\r]/', $s) ? "'".$s : $s;
    }

    private function fail(array $fields, string $message): JsonResponse
    {
        return response()->json(['error' => ['message' => $message, 'fields' => $fields]], 422);
    }
}
