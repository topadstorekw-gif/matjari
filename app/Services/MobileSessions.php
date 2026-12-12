<?php

namespace App\Services;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * جلسات تطبيق الآيفون للمديرين: توكن Bearer عشوائي (64 حرفاً) يُحفظ منه sha256 فقط.
 * الصلاحية 60 يوماً وتتجدد تلقائياً مع الاستخدام. تُلغى عند الخروج، أو من قائمة الأجهزة، أو عند تغيير كلمة المرور.
 */
class MobileSessions
{
    public const DAYS = 60;

    public const EVENTS = ['order_new', 'order_status', 'order_updated', 'low_stock', 'review_new', 'pos_sale', 'pos_alert'];

    /** ينشئ جلسة ويرجع التوكن الصريح (يُعرض مرة واحدة للتطبيق) */
    public static function issue(Admin $admin, Request $request): array
    {
        $token = Str::random(64);
        $deviceId = mb_substr(trim((string) $request->input('device_id')), 0, 100) ?: null;
        // نفس الجهاز سجّل دخوله من جديد: نحذف جلسته القديمة
        if ($deviceId) {
            DB::table('admin_app_sessions')->where('admin_id', $admin->id)->where('device_id', $deviceId)->delete();
        }
        $id = DB::table('admin_app_sessions')->insertGetId([
            'admin_id' => $admin->id,
            'token_hash' => hash('sha256', $token),
            'device_id' => $deviceId,
            'device_name' => mb_substr(trim((string) $request->input('device_name')), 0, 120) ?: 'iPhone',
            'platform' => in_array($request->input('platform'), ['ios', 'android'], true) ? $request->input('platform') : 'ios',
            'app_version' => mb_substr((string) $request->input('app_version'), 0, 20) ?: null,
            'push_prefs' => json_encode(array_fill_keys(self::EVENTS, true)),
            'last_ip' => ClientIp::get($request),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_app_sessions')->where('expires_at', '<', now())->delete();

        return ['token' => $token, 'id' => $id, 'expires_at' => now()->addDays(self::DAYS)->toIso8601String()];
    }

    /** يبحث عن جلسة صالحة بالتوكن */
    public static function find(?string $token): ?object
    {
        if (! $token || strlen($token) !== 64) {
            return null;
        }
        $row = DB::table('admin_app_sessions')->where('token_hash', hash('sha256', $token))->first();
        if (! $row || now()->greaterThan($row->expires_at)) {
            return null;
        }

        return $row;
    }

    public static function touch(object $row, Request $request): void
    {
        // نحدّث مرة كل 5 دقائق على الأكثر حتى لا نكتب في قاعدة البيانات مع كل طلب
        if ($row->last_used_at && now()->diffInSeconds($row->last_used_at, true) < 300) {
            return;
        }
        DB::table('admin_app_sessions')->where('id', $row->id)->update([
            'last_used_at' => now(), 'last_ip' => ClientIp::get($request), 'expires_at' => now()->addDays(self::DAYS),
        ]);
    }

    /** يلغي كل جلسات المدير عدا الحالية (مثلاً بعد تغيير كلمة المرور) */
    public static function revokeOthers(int $adminId, ?int $exceptId = null): int
    {
        return DB::table('admin_app_sessions')->where('admin_id', $adminId)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->delete();
    }

    public static function prefs(object $row): array
    {
        $p = json_decode((string) $row->push_prefs, true) ?: [];

        return array_merge(array_fill_keys(self::EVENTS, true), array_intersect_key(array_map('boolval', $p), array_flip(self::EVENTS)));
    }
}
