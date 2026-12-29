<?php

namespace App\Services;

use App\Support\Has;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * صفحة الإشعارات في التطبيق (الجرس يسار الترحيب): كل إشعار يُرسل للعميل يُسجّل هنا حتى يرجع له ويصير مقروءاً.
 * رقم الإشعار: i12 (من app_inbox) أو n5 (إشعار من اللوحة للجميع، من app_notifications).
 * إشعارات الحساب تظهر لصاحب الجلسة فقط، وإشعارات الجهاز لمن يملك رمزه.
 */
class AppInbox
{
    public const DAYS = 60;

    public const LIMIT = 100;

    public static function ready(): bool
    {
        return Has::table('app_inbox') && Has::table('app_inbox_reads') && Has::column('app_notifications', 'inbox');
    }

    /** يسجّل إشعاراً لعميل ويرجع رقمه. التسجيل لا يوقف الإرسال أبداً */
    public static function forCustomer(int $customerId, array $n): ?string
    {
        return self::add(['customer_id' => $customerId], $n);
    }

    /**
     * يسجّل نفس الإشعار لكل جهاز ويرجع [رمز الجهاز => رقم الإشعار]
     *
     * @param  array<int,string>  $tokens
     */
    public static function forDevices(array $tokens, array $n): array
    {
        $out = [];
        try {
            if (self::ready()) {
                foreach (DB::table('app_devices')->whereIn('token', $tokens)->pluck('id', 'token') as $token => $id) {
                    $out[$token] = self::add(['device_id' => $id], $n);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return array_filter($out);
    }

    /** لم يصل الإشعار لأي جهاز وسيعاد إرساله: لا يبقى مرتين في الصفحة */
    public static function forget(string|array|null $ids): void
    {
        $ids = array_map(fn ($i) => (int) substr($i, 1), array_values(array_filter((array) $ids)));
        if ($ids) {
            DB::table('app_inbox')->whereIn('id', $ids)->delete();
        }
    }

    private static function add(array $owner, array $n): ?string
    {
        try {
            if (! self::ready()) {
                return null;
            }

            return 'i'.DB::table('app_inbox')->insertGetId($owner + [
                'kind' => $n['kind'], 'title' => mb_substr((string) $n['title'], 0, 200), 'body' => mb_substr((string) $n['body'], 0, 1000),
                'image' => self::short($n['image'] ?? null), 'link' => self::short($n['link'] ?? null), 'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** رابط أطول من العمود لا يُقص (يصير رابطاً خاطئاً) بل يُترك */
    private static function short(?string $v): ?string
    {
        return $v !== null && $v !== '' && mb_strlen($v) <= 500 ? $v : null;
    }

    // ===== القراءة =====

    private static function own(?object $device, ?int $customerId)
    {
        return DB::table('app_inbox')->where('created_at', '>=', now()->subDays(self::DAYS))
            ->where(fn ($q) => $q->where('customer_id', $customerId ?? 0)->orWhere('device_id', $device->id ?? 0));
    }

    /** إشعارات اللوحة التي أُرسلت لهذا الجهاز (بعد تسجيله) */
    private static function broadcasts(object $device)
    {
        return DB::table('app_notifications as n')
            ->leftJoin('app_inbox_reads as r', fn ($j) => $j->on('r.notification_id', '=', 'n.id')->where('r.device_id', $device->id))
            ->where('n.inbox', true)->whereIn('n.status', ['sending', 'sent'])->whereIn('n.target', ['all', $device->platform])
            ->whereRaw('COALESCE(n.sent_at, n.updated_at) >= ?', [max(now()->subDays(self::DAYS), Carbon::parse($device->created_at))]);
    }

    public static function items(?object $device, ?int $customerId): Collection
    {
        $row = fn ($id, $x, $kind, $at, $read, $image) => ['id' => $id, 'kind' => $kind, 'title' => $x->title, 'body' => $x->body,
            'image' => $image, 'link' => $x->link, 'at' => Carbon::parse($at)->toIso8601String(), 'read' => (bool) $read];
        $own = self::own($device, $customerId)->orderByDesc('id')->limit(self::LIMIT)->get()
            ->map(fn ($x) => $row('i'.$x->id, $x, $x->kind, $x->created_at, $x->read_at, $x->image));
        $all = ! $device ? collect() : self::broadcasts($device)->orderByDesc('n.id')->limit(self::LIMIT)
            ->get(['n.id', 'n.title', 'n.body', 'n.image', 'n.link', DB::raw('COALESCE(n.sent_at, n.updated_at) as sent_at'), 'r.device_id as seen'])
            ->map(fn ($x) => $row('n'.$x->id, $x, 'offer', $x->sent_at, $x->seen, $x->image ? AppPush::absolute($x->image) : null));

        return collect($own->all())->merge($all->all())->sortByDesc(fn ($x) => strtotime($x['at']))->take(self::LIMIT)->values();
    }

    /** @param  array<int,string>|null  $ids  null = الكل */
    public static function markRead(?object $device, ?int $customerId, ?array $ids): void
    {
        $pick = fn ($p) => collect($ids)->filter(fn ($i) => $i[0] === $p)->map(fn ($i) => (int) substr($i, 1))->all();
        self::own($device, $customerId)->whereNull('read_at')->when($ids !== null, fn ($q) => $q->whereIn('id', $pick('i')))->update(['read_at' => now()]);
        if ($device) {
            $new = self::broadcasts($device)->whereNull('r.device_id')->when($ids !== null, fn ($q) => $q->whereIn('n.id', $pick('n')))->pluck('n.id');
            DB::table('app_inbox_reads')->insertOrIgnore($new->map(fn ($id) => ['device_id' => $device->id, 'notification_id' => $id])->all());
        }
    }

    /** رمز الجهاز يتغيّر أحياناً (تحديث أو استعادة): سجله وسلته ومفضلته تنتقل للرمز الجديد */
    public static function moveDevice(string $old, string $new): void
    {
        $from = DB::table('app_devices')->where('token', $old)->value('id');
        if (! $from || $old === $new) {
            return;
        }
        $to = DB::table('app_devices')->where('token', $new)->value('id');
        if (! $to) {
            DB::table('app_devices')->where('id', $from)->update(['token' => $new]);
        } elseif (self::ready()) {
            DB::table('app_inbox')->where('device_id', $from)->update(['device_id' => $to]);
        }
    }

    /** يحذف الأقدم من 60 يوماً، مرة في اليوم */
    public static function prune(): void
    {
        if (self::ready() && Cache::add('app_inbox.prune', 1, 86400)) {
            DB::table('app_inbox')->where('created_at', '<', now()->subDays(self::DAYS))->limit(5000)->delete();
        }
    }
}
