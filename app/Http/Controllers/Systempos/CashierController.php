<?php

namespace App\Http\Controllers\Systempos;

use App\Http\Middleware\PosRemember;
use App\Services\Systempos\PinGuard;
use App\Services\Systempos\PosConfig;
use App\Services\Systempos\Sales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** الكاشيرية: دور كاشير (129)، دخول PIN (130)، سجل العمليات (131)، تبديل الكاشير (204)، قفل الشاشة (205) */
class CashierController extends Base
{
    public const ROLES = ['cashier' => 'كاشير (بيع فقط)', 'supervisor' => 'مشرف (إلغاء وخصم وتجاوز)', 'manager' => 'مدير (كل الصلاحيات)'];

    /** GET systempos/cashiers */
    public function index(): JsonResponse
    {
        $rows = DB::table('pos_users as u')->leftJoin('admins as a', 'a.id', '=', 'u.admin_id')->orderBy('u.name')->get(['u.*', 'a.name as admin'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role, 'role_label' => self::ROLES[$u->role] ?? $u->role,
                'is_active' => (bool) $u->is_active, 'admin_id' => $u->admin_id, 'admin' => $u->admin, 'last_login_at' => $u->last_login_at]);

        return response()->json(['cashiers' => $rows, 'roles' => self::ROLES, 'pin' => PosConfig::get()['pin'],
            'admins' => DB::table('admins')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role'])]);
    }

    /** POST systempos/cashiers {id?, name, pin?, role, is_active, admin_id?} */
    public function save(Request $request): JsonResponse
    {
        $d = $request->validate([
            'id' => ['nullable', 'integer', 'exists:pos_users,id'],
            'name' => ['required', 'string', 'max:100'],
            'pin' => [$request->filled('id') ? 'nullable' : 'required', 'regex:/^\d{4,6}$/'],
            'role' => ['required', 'in:'.implode(',', array_keys(self::ROLES))],
            'is_active' => ['nullable', 'boolean'],
            'admin_id' => ['nullable', 'integer', 'exists:admins,id'],
        ], ['name.*' => 'اكتب اسم الكاشير.', 'pin.*' => 'الرمز من 4 إلى 6 أرقام.', 'role.*' => 'اختر الدور.']);
        // المدير بالـ PIN يحتاج حساب المالك/المدير (حتى لا يرفع موظف صلاحياته)
        if ($d['role'] === 'manager' && $request->user('admin')->role !== 'owner') {
            throw ValidationException::withMessages(['role' => 'دور «مدير» يضيفه المالك فقط.']);
        }
        // المشرف والمدير يفتحان أكثر من البيع: رمزهما 6 أرقام، ورفع الصلاحية يحتاج رمزاً جديداً (الرموز القديمة تبقى تعمل)
        $rank = array_flip(array_keys(self::ROLES));
        $was = empty($d['id']) ? null : DB::table('pos_users')->where('id', $d['id'])->value('role');
        if (in_array($d['role'], PinGuard::STRONG, true)) {
            if (! empty($d['pin']) && strlen($d['pin']) !== 6) {
                throw ValidationException::withMessages(['pin' => 'رمز المشرف والمدير 6 أرقام.']);
            }
            if (empty($d['pin']) && $rank[$d['role']] > ($rank[$was] ?? 0)) {
                throw ValidationException::withMessages(['pin' => 'اكتب رمزاً جديداً من 6 أرقام لهذه الصلاحية.']);
            }
        }
        if (! empty($d['pin'])) {
            foreach (DB::table('pos_users')->when($d['id'] ?? null, fn ($q, $id) => $q->where('id', '!=', $id))->pluck('pin_hash') as $h) {
                if (Hash::check($d['pin'], $h)) {
                    throw ValidationException::withMessages(['pin' => 'هذا الرمز مستخدم لكاشير آخر. اختر رمزاً مختلفاً.']);
                }
            }
        }
        $row = ['name' => $d['name'], 'role' => $d['role'], 'is_active' => (bool) ($d['is_active'] ?? true), 'admin_id' => $d['admin_id'] ?? null, 'updated_at' => now()];
        if (! empty($d['pin'])) {
            $row += ['pin_hash' => Hash::make($d['pin']), 'failed' => 0, 'locked_until' => null];
        }
        if (! empty($d['id'])) {
            DB::table('pos_users')->where('id', $d['id'])->update($row);
            if (! $row['is_active'] || ! empty($d['pin'])) {
                DB::table('pos_sessions')->where('pos_user_id', $d['id'])->delete();
            }
            $id = (int) $d['id'];
        } else {
            $id = DB::table('pos_users')->insertGetId($row + ['created_at' => now()]);
        }
        $this->audit($request, 'cashier.save', 'pos_user', $id, ['name' => $d['name'], 'role' => $d['role']]);

        return response()->json(['message' => 'تم حفظ الكاشير.', 'id' => $id]);
    }

    /** POST systempos/pin/login {pin, device?} — دخول أو تبديل الكاشير */
    public function login(Request $request): JsonResponse
    {
        $request->validate(['pin' => ['required', 'regex:/^\d{4,6}$/']], ['pin.*' => 'الرمز من 4 إلى 6 أرقام.']);
        $pin = (string) $request->input('pin');
        // 5 رموز خاطئة من نفس حساب اللوحة ← انتظار 15 دقيقة (لا تخمين لرمز المشرف)
        $tries = 'pos-pin-fail:'.$this->adminId($request);
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($tries, 5)) {
            $mins = max(1, (int) ceil(\Illuminate\Support\Facades\RateLimiter::availableIn($tries) / 60));
            throw ValidationException::withMessages(['pin' => "محاولات خاطئة كثيرة. حاول بعد {$mins} دقيقة."]);
        }
        $found = null;
        foreach (DB::table('pos_users')->where('is_active', true)->get() as $u) {
            if (Hash::check($pin, $u->pin_hash)) {
                $found = $u;
                break;
            }
        }
        // بعد رموز خاطئة كثيرة في اليوم يتوقف رمز المشرف والمدير (PinGuard) بنفس رد الرمز الخاطئ
        if (! $found || PinGuard::blocked($this->adminId($request), $found->role)) {
            \Illuminate\Support\Facades\RateLimiter::hit($tries, 15 * 60);
            Sales::activity('pin.failed', null, null, [], $this->ctx($request), false);
            PinGuard::fail($this->adminId($request), $this->ctx($request));

            throw ValidationException::withMessages(['pin' => 'رمز غير صحيح.']);
        }
        if ($found->locked_until && now()->lt($found->locked_until)) {
            throw ValidationException::withMessages(['pin' => 'الحساب مقفل مؤقتاً.']);
        }
        \Illuminate\Support\Facades\RateLimiter::clear($tries);
        $token = Str::random(48);
        DB::table('pos_sessions')->where('pos_user_id', $found->id)->where('last_seen_at', '<', now()->subDays(2))->delete();
        DB::table('pos_sessions')->insert(['pos_user_id' => $found->id, 'token_hash' => hash('sha256', $token), 'admin_id' => $this->adminId($request),
            'device' => mb_substr((string) $request->input('device', $request->userAgent()), 0, 120), 'last_seen_at' => now(), 'created_at' => now()]);
        DB::table('pos_users')->where('id', $found->id)->update(['last_login_at' => now(), 'failed' => 0]);
        // إنهاء جلسة الكاشير السابق على نفس الجهاز (التبديل)
        if ($old = (string) $request->header('X-POS-User')) {
            DB::table('pos_sessions')->where('token_hash', hash('sha256', $old))->delete();
        }
        Sales::activity('pin.login', 'pos_user', $found->id, ['name' => $found->name], ['pos_user_id' => $found->id] + $this->ctx($request));
        // جهاز الكاشير: الكاشير/المشرف يقفل باقي لوحة التحكم لهذه الجلسة، والمدير برمزه يفتحها
        if ($request->hasSession()) {
            if (in_array($found->role, ['cashier', 'supervisor'], true)) {
                $request->session()->put(\App\Http\Middleware\PosDeviceLock::KEY, $found->role);
                PosRemember::hold($request);   // والقفل يبقى حتى بعد انتهاء الجلسة
            } else {
                $request->session()->forget(\App\Http\Middleware\PosDeviceLock::KEY);
                PosRemember::release($request);
            }
        }

        return response()->json(['token' => $token, 'user' => ['id' => $found->id, 'name' => $found->name, 'role' => $found->role, 'role_label' => self::ROLES[$found->role]],
            'idle_minutes' => (int) PosConfig::get()['pin']['idle_minutes'], 'pos_device' => \App\Http\Middleware\PosDeviceLock::on($request)]);
    }

    /** POST systempos/pin/logout */
    public function logout(Request $request): JsonResponse
    {
        if ($t = (string) $request->header('X-POS-User')) {
            DB::table('pos_sessions')->where('token_hash', hash('sha256', $t))->delete();
        }

        return response()->json(['message' => 'تم الخروج.']);
    }

    /** POST systempos/pin/reset { password } — المالك نسي رموز الكاشير: يوقف «PIN إلزامي» بكلمة مرور لوحة التحكم ثم يضبط رموزاً جديدة */
    public function reset(Request $request): JsonResponse
    {
        $admin = $request->user('admin');
        if (! $admin || $admin->role !== 'owner') {
            return response()->json(['error' => ['message' => 'هذا للمالك فقط. اطلب منه يفتح نقطة البيع.']], 403);
        }
        if (! Hash::check((string) $request->input('password'), $admin->password)) {
            throw ValidationException::withMessages(['password' => 'كلمة المرور غير صحيحة.']);
        }
        PosConfig::set(['pin' => ['required' => false]]);
        PinGuard::clear();
        if ($request->hasSession()) {
            $request->session()->forget(\App\Http\Middleware\PosDeviceLock::KEY);
            PosRemember::release($request);
        }
        Sales::activity('pin.reset', null, null, [], $this->ctx($request));
        \Illuminate\Support\Facades\Log::warning('[أمان] إيقاف رمز الكاشير الإلزامي من شاشة القفل (نسيان الرمز)', ['admin' => $admin->id, 'ip' => $request->ip()]);

        return response()->json(['message' => 'تم إيقاف رمز الكاشير الإلزامي. اضبط رموزاً جديدة من الإعدادات ← الكاشير والأمان.']);
    }

    /** GET systempos/pin/status */
    public function status(Request $request): JsonResponse
    {
        $u = $this->posUser($request);
        $cfg = PosConfig::get()['pin'];

        $has = DB::table('pos_users')->where('is_active', true)->exists();

        return response()->json(['required' => (bool) $cfg['required'] && $has, 'idle_minutes' => (int) $cfg['idle_minutes'],
            'has_cashiers' => $has,
            'user' => $u ? ['id' => $u->id, 'name' => $u->name, 'role' => $u->role, 'role_label' => self::ROLES[$u->role] ?? $u->role] : null]);
    }

    /** GET systempos/activity?action=&pos_user_id=&alerts=1&from=&to=&page= — سجل العمليات (131) */
    public function activity(Request $request): JsonResponse
    {
        $q = DB::table('pos_activity as x')->leftJoin('pos_users as u', 'u.id', '=', 'x.pos_user_id')->leftJoin('admins as a', 'a.id', '=', 'x.admin_id')
            ->when($request->query('action'), fn ($w, $v) => $w->where('x.action', 'like', $v.'%'))
            ->when($request->integer('pos_user_id'), fn ($w, $v) => $w->where('x.pos_user_id', $v))
            ->when($request->boolean('alerts'), fn ($w) => $w->where('x.alert', true))
            ->when($request->query('from'), fn ($w, $v) => $w->where('x.created_at', '>=', MovementController::kwt($v)))
            ->when($request->query('to'), fn ($w, $v) => $w->where('x.created_at', '<', MovementController::kwt($v, true)));
        $total = (clone $q)->count();
        $page = max(1, $request->integer('page', 1));
        $labels = ['sale' => 'بيع', 'void' => 'إلغاء فاتورة', 'debt_payment' => 'تحصيل آجل', 'hold' => 'تعليق فاتورة', 'held.delete' => 'حذف معلّقة', 'delete' => 'حذف فاتورة نهائياً',
            'pin.login' => 'دخول كاشير', 'pin.failed' => 'رمز خاطئ', 'return' => 'مرتجع'];
        $rows = $q->orderByDesc('x.id')->forPage($page, 60)->get(['x.*', 'u.name as cashier', 'a.name as admin'])->map(function ($r) use ($labels) {
            $d = json_decode((string) $r->details, true) ?: [];

            return ['id' => $r->id, 'action' => $r->action, 'label' => $labels[$r->action] ?? (str_starts_with($r->action, 'alert.') ? '⚠️ '.($d['title'] ?? 'تنبيه') : $r->action),
                'who' => $r->cashier ?: $r->admin, 'ref_type' => $r->ref_type, 'ref_id' => $r->ref_id, 'details' => $d, 'alert' => (bool) $r->alert, 'at' => $r->created_at];
        });

        return response()->json(['activity' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / 60))]);
    }
}
