<?php

namespace App\Services;

use App\Http\Controllers\OrderController;
use App\Mail\OrderEmail;
use Illuminate\Support\Facades\DB;

/**
 * إشعارات الطلب بالبريد:
 * - placed: للعميل عند الطلب الجديد (مع الفاتورة) + نسخة للمتجر (admin_new)
 * - status: للعميل عند تغيير الحالة (مع رسالة اختيارية من المتجر)
 * - updated: للعميل عند تعديل منتجات الطلب أو بياناته
 * كل رسالة تُسجّل في سجل الطلب (نجحت أو فشلت ولماذا)
 */
class OrderNotifier
{
    public function __construct(private StoreMailer $mailer, private Settings $settings) {}

    /** يرسل الرسالة ويرجع null عند النجاح أو سبب الفشل */
    public function send(int $orderId, string $kind, ?string $note = null, ?int $adminId = null): ?string
    {
        $o = DB::table('orders')->find($orderId);
        if (! $o) {
            return 'الطلب غير موجود.';
        }
        $orders = app(OrderController::class);
        $data = $orders->present($o);
        $to = trim((string) $o->customer_email);
        if ($kind === 'admin_new') {
            $to = trim((string) ($this->settings->get('store')['email'] ?? ''));
        }
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $err = $kind === 'admin_new' ? 'لا يوجد بريد للمتجر في الإعدادات.' : 'لا يوجد بريد إلكتروني لهذا العميل.';
        } elseif (! $this->mailer->configured()) {
            $err = 'إعدادات البريد (SMTP) غير مضبوطة في الإعدادات.';
        } else {
            $url = $kind === 'admin_new' ? url('/dashboard.html#orders/'.$o->id) : url('/'.$orders->viewUrl($o));
            $err = $this->mailer->send($to, new OrderEmail($data, $kind, $url, $note ?: null));
        }
        if ($kind !== 'admin_new' || ! $err) {
            DB::table('audit_log')->insert([
                'admin_id' => $adminId, 'action' => 'order.email', 'entity' => 'order', 'entity_id' => $orderId,
                'details' => json_encode(['kind' => $kind, 'to' => $to, 'status' => $o->status, 'ok' => ! $err, 'error' => $err ? mb_substr($err, 0, 200) : null], JSON_UNESCAPED_UNICODE),
                'ip' => request()?->ip(), 'created_at' => now(),
            ]);
        }

        // واتساب وإشعارات الجوال (حسب الإعدادات في لوحة التحكم ← الإشعارات)
        $this->lastWhatsApp = null;
        try {
            $this->channels($o, $data, $kind, $note, $adminId);
        } catch (\Throwable $e) {
            report($e);
        }

        return $err;
    }

    /** نتيجة آخر رسالة واتساب للعميل: null = لم تُرسل (غير مفعّل)، true = نجحت، نص = سبب الفشل */
    public bool|string|null $lastWhatsApp = null;

    private function channels(object $o, array $data, string $kind, ?string $note, ?int $adminId): void
    {
        $cfg = $this->settings->get('notifications');
        $wa = app(WhatsApp::class);
        $orders = app(OrderController::class);
        $kwd = fn ($n) => number_format((float) $n, 3).' د.ك';
        $first = trim(explode(' ', trim($data['customer']['name']))[0] ?? '');
        $vars = [
            'name' => $first ?: $data['customer']['name'], 'full_name' => $data['customer']['name'], 'number' => $data['number'],
            'total' => $kwd($data['total']), 'payment' => $data['payment_label'], 'status' => $data['status_ar'],
            'note' => $note ? "رسالة من المتجر: {$note}\n" : '', 'phone' => $data['customer']['phone'],
            'country' => $data['address']['country_name'] ?? $o->shipping_country, 'store' => $data['store']['name'],
            'link' => url('/'.$orders->viewUrl($o)), 'admin_link' => url('/dashboard.html#orders/'.$o->id),
            'eta' => (new OrderEmail($data, 'placed', ''))->deliveryText() ?: '—',
            'items' => collect($data['items'])->take(15)->map(fn ($i) => '• '.$i['name'].' × '.$i['qty'])->implode("\n"),
        ];
        $log = function (string $action, array $d) use ($o, $adminId) {
            DB::table('audit_log')->insert(['admin_id' => $adminId, 'action' => $action, 'entity' => 'order', 'entity_id' => $o->id,
                'details' => json_encode($d + ['status' => $o->status], JSON_UNESCAPED_UNICODE), 'ip' => request()?->ip(), 'created_at' => now()]);
        };

        if ($kind === 'admin_new') {
            // للتاجر: إشعار على الجوال + واتساب للأرقام المحددة
            if (! empty($cfg['merchant_push'])) {
                $n = app(AdminPush::class)->send("🛒 طلب جديد {$data['number']} — ".$kwd($data['total']),
                    $data['customer']['name'].' · '.count($data['items']).' منتج · '.$vars['country'], $vars['admin_link']);
                if ($n) {
                    $log('order.push', ['kind' => 'admin_new', 'ok' => true, 'devices' => $n]);
                }
            }
            if (! empty($cfg['merchant_whatsapp']) && $wa->configured()) {
                foreach (array_slice($cfg['merchant_numbers'] ?? [], 0, 5) as $num) {
                    $err = $wa->send($num, 'merchant', $vars, [$vars['number'], $vars['full_name'], $vars['phone'], $vars['total'], $vars['admin_link']]);
                    $log('order.whatsapp', ['kind' => 'merchant', 'to' => $num, 'ok' => ! $err, 'error' => $err]);
                }
            }

            return;
        }
        // للعميل: تأكيد الطلب، أو تحديث الحالة / تعديل الطلب
        $event = $kind === 'placed' ? 'placed' : 'status';
        if (! $wa->configured() || empty($cfg[$event === 'placed' ? 'customer_placed' : 'customer_status'])) {
            return;
        }
        if ($kind === 'updated') {
            $vars['note'] = 'تم تعديل تفاصيل طلبك.'.($note ? " {$note}" : '')."\n";
        }
        $params = $event === 'placed' ? [$vars['name'], $vars['number'], $vars['total'], $vars['link']] : [$vars['name'], $vars['number'], $vars['status'], $vars['link']];
        $err = $wa->send($data['customer']['phone'], $event, $vars, $params);
        $this->lastWhatsApp = $err ?: true;
        $log('order.whatsapp', ['kind' => $kind, 'to' => $data['customer']['phone'], 'ok' => ! $err, 'error' => $err]);
    }

    /** بعد إرسال الرد للمتصفح (لا ينتظر العميل اتصال البريد) */
    public function later(int $orderId, string $kind, ?string $note = null, ?int $adminId = null): void
    {
        dispatch(fn () => app(self::class)->send($orderId, $kind, $note, $adminId))->afterResponse();
    }
}
