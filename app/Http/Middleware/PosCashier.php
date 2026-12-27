<?php

namespace App\Http\Middleware;

use App\Services\Systempos\Inventory;
use App\Services\Systempos\PosConfig;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * الكاشير بالرمز PIN (129، 130، 167، 204):
 * - الرأس X-POS-User = توكن جلسة الكاشير (من POST systempos/pin/login)
 * - الجلسة تنتهي بعد عدم الاستخدام (pin.idle_minutes) — الخروج التلقائي
 * - إذا كان «PIN إلزامي» مفعّلاً: كل الواجهات تحتاج كاشير (إلا boot و pin/*)
 * - دور «كاشير» يقتصر على البيع والعملاء والورديات وفحص السعر
 * - دور «مشرف» لا يصل للكاشيرية ورموزهم ولا يحفظ إعدادات نقطة البيع
 */
class PosCashier
{
    private const OPEN = ['boot', 'pin/login', 'pin/status', 'pin/logout'];

    private const CASHIER = ['sell', 'sales', 'customers', 'pin', 'boot', 'products/lookup', 'search'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Inventory::complete()) {
            return $next($request);
        }
        $path = preg_replace('#^.*?systempos/#', '', $request->decodedPath());   // نفس المسار الذي يطابقه Laravel (بعد فك %xx)
        $user = null;
        $token = (string) $request->header('X-POS-User', '');
        $cfg = PosConfig::get();
        if ($token !== '') {
            $s = DB::table('pos_sessions as s')->join('pos_users as u', 'u.id', '=', 's.pos_user_id')
                ->where('s.token_hash', hash('sha256', $token))->where('u.is_active', true)->first(['s.id as sid', 's.last_seen_at', 'u.*']);
            $idle = (int) $cfg['pin']['idle_minutes'];
            if ($s && $idle > 0 && $s->last_seen_at && now()->diffInMinutes($s->last_seen_at, true) >= $idle) {
                DB::table('pos_sessions')->where('id', $s->sid)->delete();
                $s = null;
            }
            if ($s) {
                if (! $s->last_seen_at || now()->diffInSeconds($s->last_seen_at, true) > 30) {
                    DB::table('pos_sessions')->where('id', $s->sid)->update(['last_seen_at' => now()]);
                }
                $user = $s;
            }
        }
        $request->attributes->set('pos_user', $user);
        $open = in_array($path, self::OPEN, true);
        // «PIN إلزامي» بدون أي كاشير نشط = لا قفل (وإلا لا أحد يقدر يدخل نقطة البيع)
        if (! $user && $cfg['pin']['required'] && ! $open && ! str_starts_with($path, 'pin/') && DB::table('pos_users')->where('is_active', true)->exists()) {
            return response()->json(['error' => ['message' => 'أدخل رمز الكاشير (PIN).', 'code' => 'pin_required']], 423);
        }
        // الحذف ممنوع للكاشير والمشرف الفاتحين برمزهم (حتى لو الجهاز داخل بحساب المالك) — إلا حذف الفاتورة المعلّقة
        if ($user && in_array($user->role, ['cashier', 'supervisor'], true) && self::deletes($request, $path)) {
            return response()->json(['error' => ['message' => 'الحذف للمالك فقط.', 'code' => 'pin_no_delete']], 403);
        }
        // الكاشيرية ورموزهم وحفظ إعدادات نقطة البيع: للمدير والمالك
        if ($user && $user->role === 'supervisor' && ($path === 'cashiers' || str_starts_with($path, 'cashiers/') || ($path === 'settings' && ! $request->isMethodSafe()))) {
            return response()->json(['error' => ['message' => 'هذه الصفحة للمدير والمالك فقط.', 'code' => 'supervisor_forbidden']], 403);
        }
        if ($user && $user->role === 'cashier') {
            $ok = false;
            foreach (self::CASHIER as $p) {
                if ($path === $p || str_starts_with($path, $p.'/')) {
                    $ok = true;
                    break;
                }
            }
            if (! $ok) {
                return response()->json(['error' => ['message' => 'هذه الصفحة غير متاحة للكاشير.', 'code' => 'cashier_forbidden']], 403);
            }
        }

        return $next($request);
    }

    /** طلبات الحذف: DELETE (عدا sales/held) و bulk-delete و purge */
    private static function deletes(Request $request, string $path): bool
    {
        if ($request->isMethod('DELETE')) {
            return ! str_starts_with($path, 'sales/held/');
        }

        return str_ends_with($path, 'bulk-delete') || str_ends_with($path, '/purge');
    }
}
