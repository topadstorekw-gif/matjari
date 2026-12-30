<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** رسالة بريد بتصميم المتجر: عنوان، فقرات، زر، وملاحظة */
class StoreEmail extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $heading,
        public array $lines,
        public ?string $buttonText = null,
        public ?string $buttonUrl = null,
        public array $after = [],
        public string $storeName = 'متجري',
        public string $storeUrl = '/',
        public ?string $preheader = null,
        public ?string $code = null,       // رمز تحقق يظهر بخط كبير
        public bool $app = false,          // «حمّل تطبيق المتجر» فوق التذييل: رسائل العملاء فقط
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(html: 'emails.action', text: 'emails.action-text');
    }
}
