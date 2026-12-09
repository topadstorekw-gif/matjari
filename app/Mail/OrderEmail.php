<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * رسائل الطلب للعميل (والمتجر): طلب جديد مع الفاتورة، تحديث الحالة، تعديل الطلب
 * $order بنفس شكل OrderController::present()
 */
class OrderEmail extends Mailable
{
    public function __construct(
        public array $order,
        public string $kind,            // placed | status | updated | admin_new
        public string $viewUrl,
        public ?string $note = null,
        public array $extra = [],        // للتاجر: المخزون المتبقي، بيانات حساب العميل، روابط التواصل
    ) {}

    public function envelope(): Envelope
    {
        $n = $this->order['number'];
        $store = $this->order['store']['name'];

        return new Envelope(subject: match ($this->kind) {
            'placed' => "تم استلام طلبك {$n} — {$store}",
            'status' => "تحديث طلبك {$n}: {$this->order['status_ar']}",
            'updated' => "تم تعديل طلبك {$n} — {$store}",
            'admin_new' => "🛒 طلب جديد {$n} — ".number_format($this->order['total'], 3).' د.ك — '.$this->order['customer']['name'],
            default => "طلبك {$n} — {$store}",
        });
    }

    /** عنوان الرسالة والسطر الأول حسب نوعها وحالة الطلب */
    public function heading(): array
    {
        $first = trim(explode(' ', trim($this->order['customer']['name'] ?? ''))[0] ?? '');
        $hi = $first ? "مرحباً {$first}،" : 'مرحباً،';
        if ($this->kind === 'placed') {
            return ["شكراً لك! تم استلام طلبك", "{$hi} استلمنا طلبك بنجاح وسنتواصل معك لتأكيد التوصيل. تجد تفاصيل الطلب والفاتورة أدناه."];
        }
        if ($this->kind === 'updated') {
            return ['تم تعديل طلبك', "{$hi} قمنا بتحديث تفاصيل طلبك. هذه التفاصيل والفاتورة بعد التعديل."];
        }
        if ($this->kind === 'admin_new') {
            return ['طلب جديد في المتجر', 'وصل طلب جديد من '.($this->order['customer']['name'] ?? 'عميل').'. التفاصيل أدناه.'];
        }

        return match ($this->order['status']) {
            'new' => ['تم استلام طلبك', "{$hi} طلبك مسجّل لدينا وسنبدأ تجهيزه قريباً."],
            'processing' => ['طلبك قيد التجهيز', "{$hi} بدأنا تجهيز طلبك، وسنخبرك عند شحنه."],
            'on_hold' => ['طلبك معلّق مؤقتاً', "{$hi} طلبك معلّق حالياً، وسنتواصل معك لاستكماله."],
            'shipped' => ['تم شحن طلبك 🚚', "{$hi} طلبك في الطريق إليك. جهّز المبلغ عند الاستلام إن كان الدفع عند الاستلام."],
            'completed' => ['تم توصيل طلبك ✓', "{$hi} اكتمل طلبك. شكراً لتسوقك معنا، نتمنى أن ينال إعجابك!"],
            'cancelled' => ['تم إلغاء طلبك', "{$hi} تم إلغاء طلبك. إذا كان لديك أي استفسار تواصل معنا."],
            'refunded' => ['تم استرجاع مبلغ طلبك', "{$hi} تم استرجاع مبلغ طلبك."],
            default => ['تحديث على طلبك', "{$hi} تم تحديث حالة طلبك إلى «{$this->order['status_ar']}»."],
        };
    }

    /** التوصيل المتوقع بالعربي */
    public function deliveryText(): ?string
    {
        $d = $this->order['delivery'] ?? null;
        if (! $d || in_array($this->order['status'], ['completed', 'cancelled', 'refunded'], true)) {
            return null;
        }
        if (empty($d['date_to'])) {
            return $d['eta'] ?? null;
        }
        $f = fn ($x) => \Carbon\Carbon::parse($x)->locale('ar')->translatedFormat('l j F');
        $today = now('Asia/Kuwait')->toDateString();
        $tomorrow = now('Asia/Kuwait')->addDay()->toDateString();
        $name = fn ($x) => $x === $today ? 'اليوم' : ($x === $tomorrow ? 'غداً' : $f($x));

        return ! empty($d['date_from']) && $d['date_from'] !== $d['date_to'] ? 'بين '.$name($d['date_from']).' و'.$name($d['date_to']) : $name($d['date_to']);
    }

    /** فاتورة PDF مرفقة مع تأكيد الطلب وتعديله ونسخة المتجر (إن تعذّر إنشاؤها تُرسل الرسالة بدونها) */
    public function attachments(): array
    {
        if (! in_array($this->kind, ['placed', 'updated', 'admin_new'], true)) {
            return [];
        }
        try {
            $pdf = \App\Services\InvoicePdf::render($this->order);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }

        return [\Illuminate\Mail\Mailables\Attachment::fromData(fn () => $pdf, \App\Services\InvoicePdf::filename($this->order))->withMime('application/pdf')];
    }

    public function content(): Content
    {
        [$title, $intro] = $this->heading();

        $with = ['title' => $title, 'intro' => $intro, 'delivery' => $this->deliveryText()];

        return $this->kind === 'admin_new'
            ? new Content(html: 'emails.order-admin', text: 'emails.order-admin-text', with: $with)
            : new Content(html: 'emails.order', text: 'emails.order-text', with: $with);
    }
}
