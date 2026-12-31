<?php

namespace App\Services;

use App\Support\Has;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * حساب العميل على 3 جوالات في التطبيق بحد أقصى (طلب المالك 31 ديسمبر).
 * الجوال الرابع يدخل عادي، وأقدم جوال استخداماً يُسجَّل خروجه تلقائياً ولا تصله إشعارات الحساب.
 * - كل جوال له كوكي خاص (لا يعتمد على إذن الإشعارات)، والعدّ عند الدخول وعند فتح التطبيق وهو داخل.
 * - الجوال الزائد يخرج عند أول طلب منه (SessionFresh)، ولا يرجع بـ «تذكّرني» لأن الفحص مع كل طلب. دخوله من جديد يزيل المنع.
 * - الجوال يُحسب بعد ما يرجع الكوكي منه (last_seen_at): إذا ضاع رد الدخول وأعاد المحاولة لا يُحسب مرتين فيخرج جوال ثانٍ بالخطأ.
 * - الموقع (المتصفح) لا يُحسب ولا يتأثر.
 */
class CustomerDevices
{
    public const MAX = 3;

    private const COOKIE = 'mj_app';

    private const TOUCH = 300;   // ثانية بين كل تحديث لآخر استخدام

    public static function fromApp(Request $request): bool
    {
        return in_array(strtolower((string) $request->header('X-App-Platform')), ['android', 'ios'], true);
    }

    /** بعد دخول العميل، أو أول فتح لجوال كان داخلاً قبل هذه الميزة */
    public static function add(Request $request, int $customerId): void
    {
        if (! self::fromApp($request) || ! Has::table('customer_devices')) {
            return;
        }
        $known = self::key($request);
        $key = $known ?? Str::random(48);
        Cookie::queue(Cookie::forever(self::COOKIE, $key));
        $request->cookies->set(self::COOKIE, $key);
        DB::table('customer_devices')->upsert([[
            'key_hash' => self::hash($key), 'customer_id' => $customerId, 'platform' => strtolower((string) $request->header('X-App-Platform')),
            'created_at' => now(), 'last_seen_at' => $known ? now() : null, 'signed_out_at' => null, 'told' => false,
        ]], ['key_hash'], ['customer_id', 'platform', 'last_seen_at', 'signed_out_at', 'told']);
        if ($known) {
            self::signOutExtra($customerId, self::hash($key));
        }
    }

    /** مع كل طلب من عميل داخل: الجوال الذي سُجّل خروجه يخرج فعلاً */
    public static function check(Request $request): void
    {
        $guard = Auth::guard('customer');
        if (! self::key($request) || ! $guard->check() || ! ($row = self::row($request)) || (int) $row->customer_id !== (int) $guard->id()) {
            return;
        }
        if ($row->signed_out_at) {
            $guard->logoutCurrentDevice();   // هذا الجوال فقط، و«تذكّرني» يبقى للباقي
        } elseif (! $row->last_seen_at) {
            DB::table('customer_devices')->where('id', $row->id)->update(['last_seen_at' => now()]);
            self::signOutExtra((int) $row->customer_id, $row->key_hash);
        } elseif (Carbon::parse($row->last_seen_at)->lt(now()->subSeconds(self::TOUCH))) {
            DB::table('customer_devices')->where('id', $row->id)->update(['last_seen_at' => now()]);
        }
    }

    /** عند فتح التطبيق: يحسب الجوال الداخل إن لم يُحسب، ويجدد الكوكي حتى لا ينتهي قبل «تذكّرني» */
    public static function seen(Request $request, int $customerId): void
    {
        $row = self::row($request);
        if (! $row || (int) $row->customer_id !== $customerId) {
            self::add($request, $customerId);
        } else {
            Cookie::queue(Cookie::forever(self::COOKIE, self::key($request)));
        }
    }

    /**
     * فتح التطبيق وهو ضيف: يرجع true مرة واحدة إذا خرج لأنه زائد (حتى يعرض السبب).
     * وإذا خرج لسبب آخر (خروج بدون إنترنت، أو تغيّرت كلمة المرور) يفضى مكانه، حتى لا يخرج جوال ثانٍ بدله
     */
    public static function guest(Request $request): bool
    {
        if (! $row = self::row($request)) {
            return false;
        }
        if (! $row->signed_out_at) {
            self::remove($request, (int) $row->customer_id);

            return false;
        }

        return ! $row->told
            && DB::table('customer_devices')->where('id', $row->id)->where('told', false)->update(['told' => true]) > 0;
    }

    /** العميل سجّل خروجه بنفسه: مكانه يفضى، والإشعارات تقف حتى لو لم يصل طلب التطبيق بعدها */
    public static function remove(Request $request, int $customerId): void
    {
        $row = self::row($request);
        if ($row && (int) $row->customer_id === $customerId) {
            self::unlink($customerId, [$row->app_device_id]);
            DB::table('customer_devices')->where('id', $row->id)->delete();
        }
    }

    /** الجوال سجّل رمز إشعاراته: نربطه، والرموز القديمة الزائدة (تطبيق محذوف ومثبّت من جديد) لا تبقى على الحساب */
    public static function pushLinked(Request $request, int $customerId, string $token): void
    {
        if (! Has::table('customer_devices')) {
            return;
        }
        if (! $id = DB::table('app_devices')->where('token', $token)->value('id')) {
            return;   // انحذف الرمز في نفس اللحظة
        }
        if ($row = self::row($request)) {
            DB::table('customer_devices')->where('app_device_id', $id)->where('id', '!=', $row->id)->delete();   // نفس الجوال بكوكي سابق
            DB::table('customer_devices')->where('id', $row->id)->update(['app_device_id' => $id]);
        }
        $extra = DB::table('app_devices as d')->where('d.customer_id', $customerId)->where('d.id', '!=', $id)
            ->leftJoin('customer_devices as c', fn ($j) => $j->on('c.app_device_id', '=', 'd.id')->whereNull('c.signed_out_at'))
            ->orderByRaw('c.id IS NULL')->orderByDesc('d.last_seen_at')->orderByDesc('d.id')->pluck('d.id')->slice(self::MAX - 1)->all();
        self::unlink($customerId, $extra);
    }

    /** يبقى هذا الجوال وآخر جوالين استُخدما */
    private static function signOutExtra(int $customerId, string $hash): void
    {
        $extra = DB::table('customer_devices')->where('customer_id', $customerId)->whereNull('signed_out_at')->whereNotNull('last_seen_at')->where('key_hash', '!=', $hash)
            ->orderByDesc('last_seen_at')->orderByDesc('id')->get(['id', 'app_device_id'])->slice(self::MAX - 1);
        if ($extra->isNotEmpty()) {
            DB::table('customer_devices')->whereIn('id', $extra->pluck('id'))->update(['signed_out_at' => now(), 'told' => false]);
            self::unlink($customerId, $extra->pluck('app_device_id')->all());
        }
    }

    /** لا تصل إشعارات الحساب لهذه الجوالات (إشعارات العروض العامة تبقى) */
    private static function unlink(int $customerId, array $appDeviceIds): void
    {
        if ($ids = array_filter($appDeviceIds)) {
            DB::table('app_devices')->whereIn('id', $ids)->where('customer_id', $customerId)->update(['customer_id' => null]);
        }
    }

    private static function row(Request $request): ?object
    {
        $key = self::key($request);

        return $key && Has::table('customer_devices') ? DB::table('customer_devices')->where('key_hash', self::hash($key))->first() : null;
    }

    private static function key(Request $request): ?string
    {
        $k = $request->cookie(self::COOKIE);

        return is_string($k) && strlen($k) >= 40 ? $k : null;
    }

    private static function hash(string $key): string
    {
        return hash('sha256', $key);
    }
}
