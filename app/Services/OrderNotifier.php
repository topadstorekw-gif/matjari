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

        return $err;
    }

    /** بعد إرسال الرد للمتصفح (لا ينتظر العميل اتصال البريد) */
    public function later(int $orderId, string $kind, ?string $note = null, ?int $adminId = null): void
    {
        dispatch(fn () => app(self::class)->send($orderId, $kind, $note, $adminId))->afterResponse();
    }
}
