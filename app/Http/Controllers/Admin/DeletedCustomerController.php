<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\IpBlocks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** لوحة التحكم ← الحسابات المحذوفة (المالك والمدير): نسخة كاملة من كل حساب حذفه صاحبه + الحظر */
class DeletedCustomerController extends Controller
{
    /** GET /api/admin/deleted-customers?q=&filter=all|blocked|open&page= */
    public function index(Request $request): JsonResponse
    {
        if (! \App\Services\DeletedAccounts::ready()) {
            return response()->json(['customers' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'counts' => ['all' => 0, 'blocked' => 0, 'open' => 0], 'ready' => false]);
        }
        $q = trim((string) $request->query('q', ''));
        $filter = $request->query('filter', 'all');
        $per = 25;
        $digits = ltrim(preg_replace('/\D/', '', $q), '0');
        $like = '%'.addcslashes($q, '%_\\').'%';
        $base = DB::table('deleted_customers')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('full_name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhere('deleted_ip', $q)->orWhere('ips', 'like', '%"'.addcslashes($q, '%_\\').'"%')
                ->when(strlen($digits) >= 3, fn ($y) => $y->orWhere('phone', 'like', "%$digits%"))))
            ->when($filter === 'blocked', fn ($w) => $w->where('blocked', true))
            ->when($filter === 'open', fn ($w) => $w->where('open_orders', '>', 0));
        $total = (clone $base)->count();
        $page = max(1, min($request->integer('page', 1), max(1, (int) ceil($total / $per))));
        $rows = $base->orderByDesc('deleted_at')->orderByDesc('id')->offset(($page - 1) * $per)->limit($per)->get();

        return response()->json([
            'customers' => $rows->map(fn ($r) => $this->row($r)),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'ready' => true,
            'counts' => [
                'all' => DB::table('deleted_customers')->count(),
                'blocked' => DB::table('deleted_customers')->where('blocked', true)->count(),
                'open' => DB::table('deleted_customers')->where('open_orders', '>', 0)->count(),
            ],
        ]);
    }

    /** GET /api/admin/deleted-customers/{id} */
    public function show(int $id): JsonResponse
    {
        $r = DB::table('deleted_customers')->find($id) ?? abort(404, 'الحساب غير موجود في الأرشيف.');
        $data = json_decode((string) $r->data, true) ?: [];
        $ips = json_decode((string) $r->ips, true) ?: [];
        $blocks = DB::table('ip_blocks')->pluck('ip')->all();
        $ids = array_column($data['orders'] ?? [], 'id');
        $exists = $ids ? DB::table('orders')->whereIn('id', $ids)->pluck('id')->all() : [];
        // حساب جديد فتحه بنفس البيانات بعد الحذف
        $now = DB::table('customers')->where(fn ($w) => $w->where('email', $r->email)
            ->orWhere(fn ($x) => $x->where('phone_country', $r->phone_country)->where('phone', $r->phone)))->first(['id', 'full_name', 'created_at']);
        $by = $r->blocked_by ? DB::table('admins')->where('id', $r->blocked_by)->value('name') : null;

        return response()->json(['account' => $this->row($r) + [
            'email_verified_at' => $r->email_verified_at, 'deleted_device' => $r->deleted_device, 'reason' => $r->reason,
            'block_note' => $r->block_note, 'blocked_at' => $r->blocked_at, 'blocked_by' => $by, 'admin_notes' => $r->admin_notes,
            'user_agent' => $data['deleted']['user_agent'] ?? null, 'deleted_country' => $data['deleted']['country'] ?? null,
            'ips' => array_map(fn ($i) => $i + ['blocked' => IpBlocks::match((string) $i['ip']) !== null || in_array($i['ip'], $blocks, true)], $ips),
            'addresses' => $data['addresses'] ?? [],
            'order_list' => array_map(fn ($o) => $o + ['exists' => in_array($o['id'], $exists, true)], $data['orders'] ?? []),
            'payment_methods' => $data['payment_methods'] ?? [], 'payments' => $data['payments'] ?? [],
            'devices' => $data['devices'] ?? [], 'visitors' => $data['visitors'] ?? [],
            'reviews' => $data['reviews'] ?? [], 'questions' => $data['questions'] ?? [], 'returns' => $data['returns'] ?? [],
            'activity' => array_map(fn ($a) => $a + ['type_ar' => \App\Services\Activity::label((string) ($a['type'] ?? ''))], array_slice($data['activity'] ?? [], 0, 150)),
            'signup' => \App\Services\CustomerInfo::fromArchive($data, $r->registered_at),
            'logins' => \App\Services\CustomerInfo::history($data['logins'] ?? []),
            'new_account' => $now ? ['id' => $now->id, 'name' => $now->full_name, 'created_at' => $now->created_at] : null,
        ]]);
    }

    /** PUT /api/admin/deleted-customers/{id}  {blocked?, block_note?, admin_notes?} */
    public function update(Request $request, int $id): JsonResponse
    {
        $r = DB::table('deleted_customers')->find($id) ?? abort(404, 'الحساب غير موجود في الأرشيف.');
        $d = $request->validate([
            'blocked' => ['sometimes', 'boolean'],
            'block_note' => ['nullable', 'string', 'max:300'],
            'admin_notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $set = ['updated_at' => now()];
        if (array_key_exists('blocked', $d)) {
            $set += $d['blocked']
                ? ['blocked' => true, 'blocked_at' => now(), 'blocked_by' => $request->user('admin')->id, 'block_note' => $d['block_note'] ?? $r->block_note]
                : ['blocked' => false, 'blocked_at' => null, 'blocked_by' => null];
        }
        if (array_key_exists('admin_notes', $d)) {
            $set['admin_notes'] = $d['admin_notes'];
        }
        DB::table('deleted_customers')->where('id', $id)->update($set);
        $this->log($request, 'deleted_customer.'.(array_key_exists('blocked', $d) ? ($d['blocked'] ? 'block' : 'unblock') : 'notes'), $id);
        $msg = array_key_exists('blocked', $d)
            ? ($d['blocked'] ? 'تم الحظر: لن يستطيع فتح حساب جديد أو الطلب بنفس الجوال أو البريد.' : 'تم إلغاء الحظر.')
            : 'تم حفظ الملاحظات.';

        return response()->json($this->show($id)->getData(true) + ['message' => $msg]);
    }

    /** POST /api/admin/deleted-customers/{id}/block-ips  {ips: []} — حظر عناوين IP الخاصة بالحساب من دخول المتجر */
    public function blockIps(Request $request, int $id): JsonResponse
    {
        $r = DB::table('deleted_customers')->find($id) ?? abort(404, 'الحساب غير موجود في الأرشيف.');
        $known = array_merge(array_column(json_decode((string) $r->ips, true) ?: [], 'ip'), [$r->deleted_ip]);
        $ips = array_values(array_intersect(array_filter((array) $request->input('ips', [])), $known));
        if (! $ips) {
            return response()->json(['error' => ['message' => 'اختر عنوان IP واحداً على الأقل.']], 422);
        }
        $n = 0;
        foreach (array_slice($ips, 0, 50) as $ip) {
            $ip = IpBlocks::normalize((string) $ip);
            if (! $ip || $ip === $request->ip() || DB::table('ip_blocks')->where('ip', $ip)->exists()) {
                continue;   // لا تحظر نفسك
            }
            DB::table('ip_blocks')->insert(['ip' => $ip, 'reason' => 'حساب محذوف: '.mb_substr($r->full_name, 0, 120), 'notes' => 'من «الحسابات المحذوفة» #'.$id,
                'blocked_by' => $request->user('admin')->id, 'created_at' => now(), 'updated_at' => now()]);
            $n++;
        }
        IpBlocks::forget();
        $this->log($request, 'deleted_customer.block_ips', $id, ['ips' => $ips]);

        return response()->json($this->show($id)->getData(true) + ['message' => $n ? "تم حظر {$n} عنوان IP من دخول المتجر." : 'العناوين المختارة محظورة من قبل.']);
    }

    /** DELETE /api/admin/deleted-customers/{id} — حذف النسخة نهائياً من الأرشيف (المالك فقط) */
    public function destroy(Request $request, int $id): JsonResponse
    {
        DB::table('deleted_customers')->where('id', $id)->exists() || abort(404, 'الحساب غير موجود في الأرشيف.');
        DB::table('deleted_customers')->where('id', $id)->delete();
        $this->log($request, 'deleted_customer.purge', $id);

        return response()->json(['message' => 'تم حذف النسخة من الأرشيف نهائياً.']);
    }

    private function row(object $r): array
    {
        return [
            'id' => $r->id, 'customer_id' => $r->customer_id, 'name' => $r->full_name, 'email' => $r->email,
            'phone_country' => $r->phone_country, 'phone' => $r->phone, 'phone_full' => $r->phone_full,
            'registered_at' => $r->registered_at, 'last_login_at' => $r->last_login_at, 'deleted_at' => $r->deleted_at,
            'deleted_ip' => $r->deleted_ip, 'deleted_via' => $r->deleted_via, 'status_before' => $r->status_before,
            'orders' => (int) $r->orders_count, 'spent' => (float) $r->orders_total, 'open_orders' => (int) $r->open_orders,
            'ip_count' => count(json_decode((string) $r->ips, true) ?: []), 'blocked' => (bool) $r->blocked,
        ];
    }

    private function log(Request $request, string $action, int $id, array $details = []): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'deleted_customer', 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
