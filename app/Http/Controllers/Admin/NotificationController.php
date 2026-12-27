<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminPush;
use App\Services\OwnerConfirm;
use App\Services\Settings;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** لوحة التحكم ← الإشعارات: واتساب (للتاجر وللعميل) وإشعارات الجوال للتاجر */
class NotificationController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** الإعدادات بدون التوكنات (نرسل فقط هل هي محفوظة) */
    private function publicCfg(Request $request): array
    {
        $c = $this->settings->get('notifications');
        $c['has_ultramsg_token'] = ! empty($c['ultramsg_token']);
        $c['has_meta_token'] = ! empty($c['meta_token']);
        $c['has_evo_key'] = ! empty($c['evo_key']);
        unset($c['ultramsg_token'], $c['meta_token'], $c['evo_key']);

        return [
            'notifications' => $c,
            'whatsapp_ready' => app(WhatsApp::class)->configured(),
            'store_email' => $this->settings->get('store')['email'] ?? '',
            'push_key' => app(AdminPush::class)->keys()['public'],
            'devices' => DB::table('push_subscriptions as s')->leftJoin('admins as a', 'a.id', '=', 's.admin_id')->orderByDesc('s.id')
                ->get(['s.id', 's.device', 's.created_at', 's.last_used_at', 's.admin_id', 'a.name as admin'])
                ->map(fn ($d) => (array) $d + ['mine' => $d->admin_id === $request->user('admin')->id]),
        ];
    }

    /** GET /api/admin/notifications */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->publicCfg($request));
    }

    /** PUT /api/admin/notifications */
    public function update(Request $request): JsonResponse
    {
        $d = $request->validate([
            'whatsapp_enabled' => ['required', 'boolean'],
            'provider' => ['required', Rule::in(['ultramsg', 'meta', 'evolution'])],
            'evo_url' => ['nullable', 'string', 'max:200', 'regex:#^https?://[^\s/?\#]+(:\d+)?(/[^\s?\#]*)?$#i'],
            'evo_key' => ['nullable', 'string', 'max:200'],
            'evo_instance' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]*$/'],
            'ultramsg_instance' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]*$/'],
            'ultramsg_token' => ['nullable', 'string', 'max:200'],
            'meta_phone_id' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'],
            'meta_token' => ['nullable', 'string', 'max:600'],
            'meta_lang' => ['nullable', 'string', 'max:10', 'regex:/^[a-zA-Z_]*$/'],
            'meta_tpl_merchant' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_]*$/'],
            'meta_tpl_placed' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_]*$/'],
            'meta_tpl_status' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_]*$/'],
            'meta_tpl_otp' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_]*$/'],
            'merchant_whatsapp' => ['required', 'boolean'],
            'merchant_numbers' => ['present', 'array', 'max:5'],
            'merchant_numbers.*' => ['string', 'regex:/^\+?\d{8,15}$/'],
            'merchant_push' => ['required', 'boolean'],
            'merchant_email' => ['required', 'boolean'],
            'merchant_emails' => ['present', 'array', 'max:5'],
            'merchant_emails.*' => ['email:rfc', 'max:150'],
            'customer_placed' => ['required', 'boolean'],
            'customer_invoice' => ['sometimes', 'boolean'],
            'customer_status' => ['required', 'boolean'],
            'tpl_merchant' => ['required', 'string', 'max:1500'],
            'tpl_placed' => ['required', 'string', 'max:1500'],
            'tpl_status' => ['required', 'string', 'max:1500'],
        ], [
            'ultramsg_instance.regex' => 'رقم الـ Instance غير صحيح (مثل instance12345).',
            'meta_phone_id.regex' => 'Phone Number ID أرقام فقط.',
            'evo_url.regex' => 'اكتب الرابط كاملاً، مثل http://127.0.0.1:8080 أو https://wa.example.com',
            'evo_instance.regex' => 'اسم الربط: حروف إنجليزية وأرقام و - و _ فقط.',
            'meta_tpl_merchant.regex' => 'اسم القالب: حروف إنجليزية صغيرة وأرقام و _ فقط.',
            'meta_tpl_placed.regex' => 'اسم القالب: حروف إنجليزية صغيرة وأرقام و _ فقط.',
            'meta_tpl_status.regex' => 'اسم القالب: حروف إنجليزية صغيرة وأرقام و _ فقط.',
            'meta_tpl_otp.regex' => 'اسم القالب: حروف إنجليزية صغيرة وأرقام و _ فقط.',
            'merchant_numbers.max' => 'الحد الأقصى 5 أرقام.',
            'merchant_emails.max' => 'الحد الأقصى 5 عناوين.',
            'merchant_emails.*.email' => 'بريد إلكتروني غير صحيح.',
            'merchant_numbers.*.regex' => 'رقم واتساب غير صحيح. اكتبه مع رمز الدولة، مثل +96551234567',
            'tpl_merchant.required' => 'اكتب نص الرسالة.', 'tpl_placed.required' => 'اكتب نص الرسالة.', 'tpl_status.required' => 'اكتب نص الرسالة.',
        ]);
        $cur = $this->settings->get('notifications');
        // ربط واتساب (المزود والرابط والحساب والمفاتيح): يغيّره المالك فقط وبكلمة مروره. باقي الإشعارات كما هي
        if ($this->linkChanged($d, $cur) && ($no = OwnerConfirm::check($request, 'إعدادات ربط واتساب'))) {
            return $no;
        }
        // التوكن: فارغ = بدون تغيير
        foreach (['ultramsg_token', 'meta_token', 'evo_key'] as $k) {
            $d[$k] = ($d[$k] ?? '') !== '' ? Crypt::encryptString(trim($d[$k])) : $cur[$k];
        }
        $d['merchant_numbers'] = array_values(array_unique(array_map(fn ($n) => '+'.WhatsApp::number($n), $d['merchant_numbers'])));
        $d['merchant_emails'] = array_values(array_unique(array_map(fn ($e) => strtolower(trim($e)), $d['merchant_emails'])));
        foreach (['ultramsg_instance', 'meta_phone_id', 'meta_lang', 'meta_tpl_merchant', 'meta_tpl_placed', 'meta_tpl_status', 'meta_tpl_otp', 'evo_url', 'evo_instance'] as $k) {
            $d[$k] = trim((string) ($d[$k] ?? ''));
        }
        $d['evo_url'] = rtrim($d['evo_url'], '/');
        $d['evo_instance'] = $d['evo_instance'] ?: 'topad';
        $this->settings->set('notifications', $d);
        if ($d['whatsapp_enabled'] && ! app(WhatsApp::class)->configured()) {
            throw ValidationException::withMessages(['whatsapp' => match ($d['provider']) {
                'meta' => 'أكمل Phone Number ID والتوكن لتفعيل واتساب.',
                'evolution' => 'أكمل رابط Evolution API والمفتاح لتفعيل واتساب.',
                default => 'أكمل Instance ID والتوكن لتفعيل واتساب.',
            }]);
        }
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => 'notifications.update', 'entity' => 'settings', 'entity_id' => null,
            'details' => json_encode(['whatsapp' => $d['whatsapp_enabled'], 'provider' => $d['provider']]), 'ip' => $request->ip(), 'created_at' => now()]);

        return response()->json($this->publicCfg($request) + ['message' => 'تم حفظ إعدادات الإشعارات.']);
    }

    private function linkChanged(array $d, array $cur): bool
    {
        foreach (['ultramsg_token', 'meta_token', 'evo_key'] as $k) {
            if (($d[$k] ?? '') !== '') {
                return true;
            }
        }
        $norm = fn (array $x) => [
            (string) $x['provider'], rtrim(trim((string) ($x['evo_url'] ?? '')), '/'), trim((string) ($x['evo_instance'] ?? '')) ?: 'topad',
            trim((string) ($x['ultramsg_instance'] ?? '')), trim((string) ($x['meta_phone_id'] ?? '')),
        ];

        return $norm($d) !== $norm($cur);
    }

    /** GET /api/admin/notifications/evolution — حالة ربط رقم واتساب في Evolution API */
    public function evoStatus(): JsonResponse
    {
        if (! $this->evoReady()) {
            return response()->json(['state' => 'unset']);
        }

        return response()->json(app(WhatsApp::class)->evoState());
    }

    /** POST /api/admin/notifications/evolution/connect — رمز QR لربط الرقم */
    public function evoConnect(Request $request): JsonResponse
    {
        if (! $this->evoReady()) {
            return response()->json(['error' => ['message' => 'احفظ رابط Evolution API والمفتاح أولاً.']], 422);
        }
        // رسائل المتجر كلها تخرج من الرقم المربوط: للمالك فقط وبكلمة مروره
        if ($no = OwnerConfirm::check($request, 'ربط رقم واتساب')) {
            return $no;
        }
        $r = app(WhatsApp::class)->evoConnect();
        if (isset($r['error'])) {
            return response()->json(['error' => ['message' => $r['error']]], 422);
        }

        return response()->json($r);
    }

    /** POST /api/admin/notifications/evolution/logout — فصل الرقم */
    public function evoLogout(Request $request): JsonResponse
    {
        if (! $this->evoReady()) {
            return response()->json(['error' => ['message' => 'Evolution API غير مضبوط.']], 422);
        }
        if ($no = OwnerConfirm::check($request, 'فصل رقم واتساب')) {
            return $no;
        }
        if ($err = app(WhatsApp::class)->evoLogout()) {
            return response()->json(['error' => ['message' => $err]], 422);
        }
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => 'notifications.whatsapp_logout', 'entity' => 'settings', 'entity_id' => null,
            'details' => null, 'ip' => $request->ip(), 'created_at' => now()]);

        return response()->json(['message' => 'تم فصل رقم واتساب عن المتجر.', 'state' => 'close']);
    }

    private function evoReady(): bool
    {
        $c = $this->settings->get('notifications');

        return ! empty($c['evo_url']) && ! empty($c['evo_key']);
    }

    /** POST /api/admin/notifications/test-whatsapp {to} */
    public function testWhatsApp(Request $request): JsonResponse
    {
        $to = $request->validate(['to' => ['required', 'regex:/^\+?\d{8,15}$/']], ['to.*' => 'اكتب رقم واتساب صحيح مع رمز الدولة.'])['to'];
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $vars = ['name' => 'تجربة', 'full_name' => 'عميل تجريبي', 'number' => '000000', 'total' => '0.000 د.ك', 'payment' => 'الدفع عند الاستلام',
            'status' => 'جاري التجهيز', 'note' => '', 'phone' => $to, 'country' => 'الكويت', 'store' => $store, 'link' => url('/'),
            'admin_link' => url('/dashboard#orders'), 'eta' => 'غداً', 'items' => '• منتج تجريبي × 1'];
        $err = app(WhatsApp::class)->send($to, 'merchant', $vars, ['000000', 'عميل تجريبي', $to, '0.000 د.ك', url('/dashboard#orders')]);

        return $err ? response()->json(['error' => ['message' => $err]], 422)
            : response()->json(['message' => "تم إرسال رسالة تجريبية إلى {$to}. تحقق من واتساب."]);
    }

    /** POST /api/admin/push/subscribe {endpoint, keys: {p256dh, auth}, device} */
    public function subscribe(Request $request): JsonResponse
    {
        $d = $request->validate([
            'endpoint' => ['required', 'url', 'max:600', 'starts_with:https://'],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
            'device' => ['nullable', 'string', 'max:120'],
        ]);
        DB::table('push_subscriptions')->updateOrInsert(['endpoint_hash' => hash('sha256', $d['endpoint'])], [
            'admin_id' => $request->user('admin')->id, 'endpoint' => $d['endpoint'],
            'p256dh' => $d['keys']['p256dh'], 'auth' => $d['keys']['auth'],
            'device' => mb_substr((string) ($d['device'] ?? ''), 0, 120) ?: null, 'created_at' => now(),
        ]);

        return response()->json($this->publicCfg($request) + ['message' => 'تم تفعيل الإشعارات على هذا الجهاز.']);
    }

    /** DELETE /api/admin/push/subscribe {endpoint} أو {id} */
    public function unsubscribe(Request $request): JsonResponse
    {
        $q = DB::table('push_subscriptions');
        if ($request->filled('id')) {
            $q->where('id', $request->integer('id'));
            // بالرقم: الموظف يحذف أجهزته فقط، والمالك والمدير أي جهاز (نفس زر الحذف في اللوحة)
            if ($request->user('admin')->role === 'staff') {
                $q->where('admin_id', $request->user('admin')->id);
            }
        } else {
            $q->where('endpoint_hash', hash('sha256', (string) $request->input('endpoint')));
        }
        $q->delete();

        return response()->json($this->publicCfg($request) + ['message' => 'تم إيقاف الإشعارات على الجهاز.']);
    }

    /** POST /api/admin/push/test */
    public function testPush(Request $request): JsonResponse
    {
        $n = app(AdminPush::class)->send('🔔 إشعار تجريبي', 'هكذا تصلك إشعارات الطلبات الجديدة على هذا الجهاز.', url('/dashboard#orders'), $request->user('admin')->id);

        return $n ? response()->json(['message' => $n === 1 ? 'أُرسل إشعار تجريبي إلى جهازك.' : "أُرسل إشعار تجريبي إلى {$n} أجهزة."])
            : response()->json(['error' => ['message' => 'لم يصل الإشعار. فعّل الإشعارات على هذا الجهاز أولاً.']], 422);
    }
}
