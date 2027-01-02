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
        $data['store']['url'] = SiteUrl::root();   // رابط المتجر وصور المنتجات داخل البريد
        if ($kind === 'admin_new') {
            $err = $this->merchantEmail($o, $data, $adminId);
        } else {
            $to = trim((string) $o->customer_email);
            if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $err = 'لا يوجد بريد إلكتروني لهذا العميل.';
            } elseif (! $this->mailer->configured()) {
                $err = 'إعدادات البريد (SMTP) غير مضبوطة في الإعدادات.';
            } else {
                $err = $this->mailer->send($to, new OrderEmail($data, $kind, SiteUrl::to($orders->viewUrl($o)), $note ?: null));
            }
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

    /** بريد «لديك طلب جديد» للتاجر بكل التفاصيل (للعناوين في الإشعارات، أو بريد المتجر) */
    private function merchantEmail(object $o, array $data, ?int $adminId): ?string
    {
        $cfg = $this->settings->get('notifications');
        if (empty($cfg['merchant_email'])) {
            return null;
        }
        $list = array_values(array_filter($cfg['merchant_emails'] ?? [], fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
        if (! $list && filter_var($store = trim((string) ($this->settings->get('store')['email'] ?? '')), FILTER_VALIDATE_EMAIL)) {
            $list = [$store];
        }
        if (! $list) {
            return 'لا يوجد بريد للتاجر (أضفه في الإشعارات أو بريد المتجر في الإعدادات).';
        }
        if (! $this->mailer->configured()) {
            return 'إعدادات البريد (SMTP) غير مضبوطة في الإعدادات.';
        }
        // تفاصيل إضافية للتاجر: المخزون المتبقي لكل منتج، وحساب العميل وطلباته السابقة
        $stock = DB::table('order_items as i')->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->leftJoin('products as p', 'p.id', '=', 'v.product_id')->where('i.order_id', $o->id)->orderBy('i.id')
            ->get(['i.sku', 'v.stock_qty', 'v.low_stock_threshold', External::col('p')])->map(fn ($r) => ['stock' => $r->stock_qty !== null && ! $r->is_external ? (int) $r->stock_qty : null, 'low' => (int) ($r->low_stock_threshold ?? 5)])->all();
        $account = $o->customer_id ? DB::table('customers')->find($o->customer_id, ['id', 'full_name', 'email', 'created_at']) : null;
        $prev = DB::table('orders')->where('id', '!=', $o->id)->where(fn ($q) => $q->where('customer_phone', $o->customer_phone)
            ->when($o->customer_email, fn ($w) => $w->orWhere('customer_email', $o->customer_email))
            ->when($o->customer_id, fn ($w) => $w->orWhere('customer_id', $o->customer_id)));
        $phone = WhatsApp::number((string) $o->customer_phone);
        $extra = [
            'stock' => $stock,
            'account' => $account ? ['id' => $account->id, 'since' => $account->created_at] : null,
            'previous_orders' => (clone $prev)->count(),
            'previous_total' => (float) (clone $prev)->whereNotIn('status', OrderStock::INACTIVE)->sum('total'),
            'tel' => 'tel:+'.$phone, 'wa' => 'https://wa.me/'.$phone,
            'source' => DB::table('order_status_history')->where('order_id', $o->id)->orderBy('id')->value('admin_id') ? 'لوحة التحكم' : 'المتجر',
        ];
        $url = SiteUrl::to('/dashboard#orders/'.$o->id);
        $errors = [];
        foreach (array_slice($list, 0, 5) as $to) {
            $err = $this->mailer->send($to, new OrderEmail($data, 'admin_new', $url, null, $extra));
            if ($err) {
                $errors[] = $err;
            }
            DB::table('audit_log')->insert([
                'admin_id' => $adminId, 'action' => 'order.email', 'entity' => 'order', 'entity_id' => $o->id,
                'details' => json_encode(['kind' => 'admin_new', 'to' => $to, 'status' => $o->status, 'ok' => ! $err, 'error' => $err ? mb_substr($err, 0, 200) : null], JSON_UNESCAPED_UNICODE),
                'ip' => request()?->ip(), 'created_at' => now(),
            ]);
        }

        return $errors[0] ?? null;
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
            'link' => SiteUrl::to($orders->viewUrl($o)), 'admin_link' => SiteUrl::to('/dashboard#orders/'.$o->id),
            'eta' => (new OrderEmail($data, 'placed', ''))->deliveryText() ?: '—',
            'items' => collect($data['items'])->take(15)->map(fn ($i) => '• '.$i['name'].(empty($i['variant']) ? '' : ' — '.$i['variant']).' × '.$i['qty'])->implode("\n"),
            'tracking' => ($t = Shipment::text($data['shipment'] ?? null)) ? $t."\n" : '',
        ];
        // عند الشحن: شركة الشحن ورقم التتبع ورابطه داخل رسالة تحديث الحالة (تعمل مع القوالب المحفوظة بدون {tracking})
        if ($kind === 'status' && $o->status === 'shipped' && $vars['tracking'] !== '') {
            $vars['note'] = $vars['tracking'].$vars['note'];
        }
        $log = function (string $action, array $d) use ($o, $adminId) {
            DB::table('audit_log')->insert(['admin_id' => $adminId, 'action' => $action, 'entity' => 'order', 'entity_id' => $o->id,
                'details' => json_encode($d + ['status' => $o->status], JSON_UNESCAPED_UNICODE), 'ip' => request()?->ip(), 'created_at' => now()]);
        };

        if ($kind === 'admin_new') {
            // تطبيق الإدارة على الآيفون (APNs): يفتح الطلب عند الضغط على الإشعار
            app(Apns::class)->event('order_new', "🛒 طلب جديد {$data['number']} — ".$kwd($data['total']),
                $data['customer']['name'].' · '.count($data['items']).' منتج · '.$vars['country'], ['order_id' => $o->id, 'number' => $data['number']]);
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
        // للعميل: إشعار في تطبيق الجوال عند تغيير حالة طلبه
        if ($kind === 'status' && $o->customer_id && ! empty(app(AppPush::class)->cfg()['order_status'])) {
            $n = app(AppPush::class)->toCustomer((int) $o->customer_id,
                "طلبك {$data['number']}: {$data['status_ar']}",
                ($first ? "مرحباً {$first}، " : '').'تم تحديث حالة طلبك إلى «'.$data['status_ar'].'».'
                    .($o->status === 'shipped' && ! empty($data['shipment']) ? ' '.($data['shipment']['is_courier'] ? 'مع مندوب المتجر.' : 'عبر '.$data['shipment']['carrier_name'].($data['shipment']['tracking_number'] ? ' — رقم التتبع '.$data['shipment']['tracking_number'] : '').'.') : '')
                    .($note ? " {$note}" : ''),
                '/account/orders/'.$data['number']);
            if ($n) {
                $log('order.app_push', ['kind' => $kind, 'ok' => true, 'devices' => $n]);
            }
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
        // فاتورة PDF كملف بعد رسالة تأكيد الطلب (Evolution / UltraMsg)
        if (! $err && $kind === 'placed' && ! empty($cfg['customer_invoice']) && $wa->canSendDocuments()) {
            try {
                $pdf = \App\Services\InvoicePdf::render($data);
                $e2 = $wa->sendDocument($data['customer']['phone'], $pdf, \App\Services\InvoicePdf::filename($data), "فاتورة طلبك رقم {$data['number']} 🧾");
            } catch (\Throwable $e) {
                report($e);
                $e2 = 'تعذّر إنشاء الفاتورة PDF.';
            }
            $log('order.whatsapp', ['kind' => 'invoice', 'to' => $data['customer']['phone'], 'ok' => ! $e2, 'error' => $e2]);
        }
    }

    /** بعد إرسال الرد للمتصفح (لا ينتظر العميل اتصال البريد) */
    public function later(int $orderId, string $kind, ?string $note = null, ?int $adminId = null): void
    {
        dispatch(fn () => app(self::class)->send($orderId, $kind, $note, $adminId))->afterResponse();
    }
}
