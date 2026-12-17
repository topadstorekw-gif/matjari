<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AppPush;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** لوحة التحكم ← إشعارات التطبيق: الإعداد (ملفات Firebase) وإرسال الإشعارات وجدولتها وسجلها */
class AppPushController extends Controller
{
    public function __construct(private Settings $settings, private AppPush $push) {}

    /** GET /api/admin/app-push */
    public function index(Request $request): JsonResponse
    {
        $this->push->runDue();
        $c = $this->push->cfg();
        $sa = $this->push->serviceAccount();
        $page = max(1, (int) $request->query('page', 1));
        $q = DB::table('app_notifications as n')->leftJoin('admins as a', 'a.id', '=', 'n.admin_id');
        $total = (clone $q)->count();
        $rows = $q->orderByRaw("CASE WHEN n.status = 'scheduled' THEN 0 ELSE 1 END")->orderByDesc('n.id')
            ->forPage($page, 20)->get(['n.*', 'a.name as admin']);
        $devices = DB::table('app_devices')->selectRaw('platform, COUNT(*) as n, SUM(CASE WHEN customer_id IS NULL THEN 0 ELSE 1 END) as customers')->groupBy('platform')->get()->keyBy('platform');

        return response()->json([
            'settings' => [
                'enabled' => (bool) $c['enabled'],
                'order_status' => (bool) $c['order_status'],
                'cart_reminder' => (bool) ($c['cart_reminder'] ?? true),
                'cart_hours' => (int) ($c['cart_hours'] ?? 3),
                'cart_title' => (string) ($c['cart_title'] ?? ''),
                'cart_body' => (string) ($c['cart_body'] ?? ''),
                'stock_push' => (bool) ($c['stock_push'] ?? true),
                'price_drop' => (bool) ($c['price_drop'] ?? true),
                'review_request' => (bool) ($c['review_request'] ?? true),
                'review_hours' => (int) ($c['review_hours'] ?? 24),
                'project_id' => $sa['project_id'] ?? null,
                'service_account_email' => $sa['client_email'] ?? null,
                'android' => ! empty($c['android']['appId']) ? ['project_id' => $c['android']['projectId'], 'package' => $c['android']['package'] ?? ''] : null,
                'ios' => ! empty($c['ios']['appId']) ? ['project_id' => $c['ios']['projectId'], 'bundle' => $c['ios']['iosBundleId'] ?? ''] : null,
            ],
            'ready' => $this->push->ready(),
            'devices' => [
                'android' => (int) ($devices['android']->n ?? 0), 'ios' => (int) ($devices['ios']->n ?? 0),
                'customers' => (int) (($devices['android']->customers ?? 0) + ($devices['ios']->customers ?? 0)),
            ],
            'notifications' => $rows,
            'page' => $page,
            'pages' => (int) max(1, ceil($total / 20)),
        ]);
    }

    /** PUT /api/admin/app-push/settings — التشغيل، وإشعار حالة الطلب، ورفع ملفات Firebase (كنص) */
    public function settings(Request $request): JsonResponse
    {
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'order_status' => ['required', 'boolean'],
            'service_account' => ['nullable', 'string', 'max:20000'],
            'google_services' => ['nullable', 'string', 'max:50000'],
            'ios_plist' => ['nullable', 'string', 'max:50000'],
            'remove' => ['nullable', Rule::in(['service_account', 'android', 'ios'])],
            // تذكير السلة المتروكة و«أعلمني عند التوفر» (اختيارية: تبقى كما هي إن لم تُرسل)
            'cart_reminder' => ['sometimes', 'boolean'],
            'cart_hours' => ['sometimes', 'integer', 'min:1', 'max:48'],
            'cart_title' => ['sometimes', 'string', 'max:80'],
            'cart_body' => ['sometimes', 'string', 'max:250'],
            'stock_push' => ['sometimes', 'boolean'],
            'price_drop' => ['sometimes', 'boolean'],
            'review_request' => ['sometimes', 'boolean'],
            'review_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
        ], ['cart_hours.*' => 'مدة التذكير من 1 إلى 48 ساعة.', 'cart_title.*' => 'عنوان التذكير مطلوب (80 حرفاً على الأكثر).', 'cart_body.*' => 'نص التذكير مطلوب (250 حرفاً على الأكثر).', 'review_hours.*' => 'مدة طلب التقييم من 1 إلى 168 ساعة.']);
        $c = $this->push->cfg();
        $new = ['enabled' => $d['enabled'], 'order_status' => $d['order_status']]
            + array_intersect_key($d, array_flip(['cart_reminder', 'cart_hours', 'cart_title', 'cart_body', 'stock_push', 'price_drop', 'review_request', 'review_hours']));
        try {
            if (! empty($d['service_account'])) {
                $sa = AppPush::parseServiceAccount($d['service_account']);
                $new['service_account'] = Crypt::encryptString(json_encode($sa));
            }
            if (! empty($d['google_services'])) {
                $new['android'] = AppPush::parseAndroid($d['google_services'], 'com.topadstore.app');
            }
            if (! empty($d['ios_plist'])) {
                $new['ios'] = AppPush::parseIos($d['ios_plist'], 'com.topadstore.topad');
            }
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        if (($d['remove'] ?? null) === 'service_account') {
            $new['service_account'] = '';
        } elseif (in_array($d['remove'] ?? null, ['android', 'ios'], true)) {
            $new[$d['remove']] = [];
        }
        // كل الملفات لازم تكون من نفس مشروع Firebase
        $projects = array_filter([
            isset($new['service_account']) ? ($sa['project_id'] ?? null) : ($this->push->serviceAccount()['project_id'] ?? null),
            ($new['android'] ?? $c['android'])['projectId'] ?? null,
            ($new['ios'] ?? $c['ios'])['projectId'] ?? null,
        ]);
        if (count(array_unique($projects)) > 1) {
            throw ValidationException::withMessages(['file' => 'الملفات من مشاريع Firebase مختلفة ('.implode('، ', array_unique($projects)).'). استخدم ملفات مشروع واحد.']);
        }
        $this->settings->set('app_push', $new);
        $this->audit($request, 'app_push.settings', 0, ['enabled' => $d['enabled']]);

        return response()->json(['message' => 'تم حفظ إعدادات إشعارات التطبيق.']);
    }

    /** POST /api/admin/app-push — إرسال الآن أو جدولة */
    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request, true);
        if (! $this->push->ready()) {
            throw ValidationException::withMessages(['title' => 'فعّل إشعارات التطبيق وارفع ملف حساب الخدمة أولاً.']);
        }
        $at = ! empty($d['send_at']) ? Carbon::parse($d['send_at'])->setTimezone(config('app.timezone')) : null;
        if ($at && $at->isPast()) {
            $at = null;   // وقت مضى = إرسال الآن
        }
        $id = DB::table('app_notifications')->insertGetId([
            'title' => $d['title'], 'body' => $d['body'], 'image' => $d['image'] ?? null, 'link' => $d['link'] ?? null,
            'target' => $d['target'], 'status' => $at ? 'scheduled' : 'pending', 'scheduled_at' => $at,
            'admin_id' => $request->user('admin')->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($request, $at ? 'app_push.schedule' : 'app_push.send', $id, ['title' => $d['title'], 'target' => $d['target']]);
        if ($at) {
            return response()->json(['message' => 'تمت جدولة الإشعار.', 'notification' => DB::table('app_notifications')->find($id)], 201);
        }
        $n = $this->push->deliver($id);
        $msg = $n->status === 'failed'
            ? 'لم يُرسل الإشعار: '.($n->error ?: 'خطأ غير معروف')
            : ($n->total ? "تم الإرسال إلى {$n->success} جهاز".($n->failed ? " (وتعذّر {$n->failed})" : '').'.' : 'لا توجد أجهزة مسجّلة بعد. يصل الإشعار للأجهزة بعد فتح التطبيق المحدّث والسماح بالإشعارات.');

        return response()->json(['message' => $msg, 'notification' => $n], $n->status === 'failed' ? 422 : 201);
    }

    /** POST /api/admin/app-push/test — تجربة الإرسال لأجهزة عميل واحد (بالبريد أو الجوال) */
    public function test(Request $request): JsonResponse
    {
        $d = $this->validated($request, false);
        $who = trim((string) $request->validate(['customer' => ['required', 'string', 'max:120']])['customer']);
        $digits = preg_replace('/\D/', '', $who);
        $c = DB::table('customers')->where('email', $who)
            ->when(strlen($digits) >= 7, fn ($q) => $q->orWhere('phone', ltrim($digits, '0'))->orWhere('phone', substr($digits, -8)))
            ->first(['id', 'full_name']);
        if (! $c) {
            throw ValidationException::withMessages(['customer' => 'لا يوجد عميل بهذا البريد أو الجوال.']);
        }
        if (! $this->push->ready()) {
            throw ValidationException::withMessages(['customer' => 'فعّل إشعارات التطبيق وارفع ملف حساب الخدمة أولاً.']);
        }
        if (! DB::table('app_devices')->where('customer_id', $c->id)->exists()) {
            throw ValidationException::withMessages(['customer' => "العميل {$c->full_name} ليس لديه جهاز مسجّل: افتح التطبيق المحدّث، واسمح بالإشعارات، وسجّل دخولك بحسابه."]);
        }
        try {
            [$ok, , $err] = $this->push->sendTo(DB::table('app_devices')->where('customer_id', $c->id)->pluck('token')->all(), [
                'title' => $d['title'], 'body' => $d['body'], 'image' => ! empty($d['image']) ? url('/'.ltrim($d['image'], '/')) : null, 'link' => $d['link'] ?? null,
            ]);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['customer' => $e->getMessage()]);
        }
        if (! $ok) {
            throw ValidationException::withMessages(['customer' => 'لم يصل الإشعار: '.($err ?: 'رمز الجهاز لم يعد صالحاً، افتح التطبيق من جديد.')]);
        }

        return response()->json(['message' => "تم إرسال التجربة إلى {$c->full_name} ({$ok} جهاز)."]);
    }

    /** POST /api/admin/app-push/{id}/cancel — إلغاء إشعار مجدول */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $n = DB::table('app_notifications')->where('id', $id)->where('status', 'scheduled')->update(['status' => 'cancelled', 'updated_at' => now()]);
        $n || abort(404, 'الإشعار غير موجود أو أُرسل بالفعل.');
        $this->audit($request, 'app_push.cancel', $id, []);

        return response()->json(['message' => 'تم إلغاء الإشعار المجدول.']);
    }

    /** DELETE /api/admin/app-push/{id} — حذف من السجل */
    public function destroy(Request $request, int $id): JsonResponse
    {
        DB::table('app_notifications')->where('id', $id)->where('status', '!=', 'sending')->delete() || abort(404, 'الإشعار غير موجود.');
        $this->audit($request, 'app_push.delete', $id, []);

        return response()->json(['message' => 'تم حذف الإشعار من السجل.']);
    }

    private function validated(Request $request, bool $full): array
    {
        $request->merge([
            'title' => trim((string) $request->input('title')),
            'body' => trim((string) $request->input('body')),
            'link' => trim((string) $request->input('link')) ?: null,
            'image' => trim((string) $request->input('image')) ?: null,
        ]);
        $d = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:500'],
            'image' => ['nullable', 'string', 'max:500', 'regex:#^(https://|/?[A-Za-z0-9_./-]+$)#'],
            'link' => ['nullable', 'string', 'max:500', 'regex:#^(https?://|/)#'],
        ] + ($full ? [
            'target' => ['required', Rule::in(AppPush::TARGETS)],
            'send_at' => ['nullable', 'date'],
        ] : []), [
            'title.required' => 'اكتب عنوان الإشعار.', 'title.max' => 'العنوان طويل (120 حرف كحد أقصى).',
            'body.required' => 'اكتب نص الإشعار.', 'body.max' => 'النص طويل (500 حرف كحد أقصى).',
            'link.regex' => 'الرابط يبدأ بـ / (مثل /deals) أو https://', 'image.regex' => 'رابط الصورة غير صالح.',
            'send_at.date' => 'وقت الإرسال غير صالح.',
        ]);
        // رابط من نفس المتجر يُحفظ كمسار (/p/...) حتى يفتح داخل التطبيق
        if (! empty($d['link'])) {
            $host = parse_url(url('/'), PHP_URL_HOST);
            $lh = parse_url($d['link'], PHP_URL_HOST);
            if ($lh && $host && preg_replace('/^www\./', '', $lh) === preg_replace('/^www\./', '', $host)) {
                $d['link'] = (parse_url($d['link'], PHP_URL_PATH) ?: '/').(($qs = parse_url($d['link'], PHP_URL_QUERY)) ? "?{$qs}" : '');
            }
        }

        return $d;
    }

    private function audit(Request $request, string $action, int $id, array $details): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'app_notification', 'entity_id' => $id ?: null,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
