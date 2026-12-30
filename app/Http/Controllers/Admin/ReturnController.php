<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\StoreEmail;
use App\Services\OrderNumber;
use App\Services\OrderRequests;
use App\Services\Settings;
use App\Services\SiteUrl;
use App\Services\StoreMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** لوحة التحكم ← طلبات الإرجاع والاستبدال */
class ReturnController extends Controller
{
    /** GET admin/returns?status=pending|approved|rejected|received|completed|all&page= */
    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'open');
        $q = DB::table('return_requests')
            ->when($status === 'open', fn ($w) => $w->whereIn('status', OrderRequests::ACTIVE))
            ->when(! in_array($status, ['open', 'all'], true), fn ($w) => $w->where('status', $status));
        $total = (clone $q)->count();
        $page = max(1, (int) $request->query('page', 1));
        $rows = $q->orderByRaw("status = 'pending' desc")->orderByDesc('id')->forPage($page, 30)->get();
        $counts = DB::table('return_requests')->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        return response()->json([
            'returns' => $rows->map(fn ($r) => OrderRequests::presentReturn($r, true)),
            'total' => $total, 'pages' => max(1, (int) ceil($total / 30)), 'page' => $page,
            'counts' => collect(array_keys(OrderRequests::RETURN_STATUS))->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]),
            'statuses' => OrderRequests::RETURN_STATUS,
            'settings' => app(Settings::class)->get('orders'),
        ]);
    }

    /** PUT admin/returns/{id} {status, admin_note?, notify} */
    public function update(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'status' => ['required', Rule::in(array_keys(OrderRequests::RETURN_STATUS))],
            'admin_note' => ['nullable', 'string', 'max:1000'],
            'notify' => ['boolean'],
        ], ['status.*' => 'اختر حالة صحيحة.', 'admin_note.max' => 'الملاحظة طويلة جداً.']);
        $r = DB::table('return_requests')->find($id) ?? abort(404, 'الطلب غير موجود.');
        DB::table('return_requests')->where('id', $id)->update([
            'status' => $d['status'], 'admin_note' => trim((string) ($d['admin_note'] ?? '')) ?: null,
            'admin_id' => $request->user('admin')->id, 'updated_at' => now(),
        ]);
        $r = DB::table('return_requests')->find($id);
        $msg = 'تم تحديث طلب الإرجاع.';
        if (! empty($d['notify'])) {
            $msg .= $this->notify($r);
        }

        return response()->json(['message' => $msg, 'request' => OrderRequests::presentReturn($r, true)]);
    }

    /** PUT admin/returns-settings {customer_cancel, returns_enabled, returns_days} */
    public function settings(Request $request, Settings $settings): JsonResponse
    {
        $d = $request->validate([
            'customer_cancel' => ['required', 'boolean'],
            'returns_enabled' => ['required', 'boolean'],
            'returns_days' => ['required', 'integer', 'min:1', 'max:365'],
        ], ['returns_days.*' => 'مدة الإرجاع من 1 إلى 365 يوماً.']);

        return response()->json(['settings' => $settings->set('orders', $d), 'message' => 'تم حفظ إعدادات الطلبات.']);
    }

    private function notify(object $r): string
    {
        $o = DB::table('orders')->find($r->order_id);
        if (! $o) {
            return '';
        }
        $num = OrderNumber::of($o);
        $kind = $r->type === 'exchange' ? 'الاستبدال' : 'الإرجاع';
        $state = OrderRequests::RETURN_STATUS[$r->status] ?? $r->status;
        $title = "طلب {$kind} للطلب {$num}: {$state}";
        $sent = [];
        if ($o->customer_id) {
            try {
                if (app(\App\Services\AppPush::class)->toCustomer((int) $o->customer_id, $title, $r->admin_note ?: 'اطّلع على التفاصيل في صفحة الطلب.', '/account/orders', 'return') > 0) {
                    $sent[] = 'إشعار التطبيق';
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        if ($o->customer_email && app(StoreMailer::class)->configured()) {
            $store = app(Settings::class)->get('store');
            $lines = ["حالة طلب {$kind} للطلب رقم {$num} الآن: «{$state}»."];
            if ($r->admin_note) {
                $lines[] = $r->admin_note;
            }
            $err = app(StoreMailer::class)->send($o->customer_email, new StoreEmail($title, $title, $lines, 'عرض الطلب',
                SiteUrl::to(app(\App\Http\Controllers\OrderController::class)->viewUrl($o)), [], $store['name_ar'] ?? 'متجري', SiteUrl::root(), app: true));
            if (! $err) {
                $sent[] = 'البريد';
            }
        }

        return $sent ? ' وأُرسل للعميل عبر '.implode(' و', $sent).'.' : ' (لم يُرسل إشعار: العميل بدون بريد أو تطبيق).';
    }
}
