<?php

namespace App\Services;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * إرسال رسائل البريد من المتجر بإعدادات SMTP المحفوظة في لوحة التحكم
 * (كلمة مرور البريد محفوظة مشفّرة بمفتاح الموقع APP_KEY)
 */
class StoreMailer
{
    public function __construct(private Settings $settings) {}

    public function configured(): bool
    {
        $m = $this->settings->get('mail');

        return ! empty($m['host']) && ! empty($m['from_address']);
    }

    /** يطبّق إعدادات SMTP على Laravel قبل الإرسال */
    public function apply(): void
    {
        $m = $this->settings->get('mail');
        $password = '';
        if (! empty($m['password'])) {
            try {
                $password = Crypt::decryptString($m['password']);
            } catch (Throwable) {
                $password = '';
            }
        }
        $store = $this->settings->get('store');
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $m['host'],
            'mail.mailers.smtp.port' => (int) ($m['port'] ?: 587),
            'mail.mailers.smtp.username' => $m['username'] ?: null,
            'mail.mailers.smtp.password' => $password ?: null,
            'mail.mailers.smtp.scheme' => ($m['encryption'] ?? '') === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.timeout' => 15,
            'mail.from.address' => $m['from_address'],
            'mail.from.name' => $m['from_name'] ?: ($store['name_ar'] ?? 'متجري'),
        ]);
        Mail::purge('smtp');
    }

    /** يرسل الرسالة، ويرجع null عند النجاح أو رسالة الخطأ */
    public function send(string $to, Mailable $mail): ?string
    {
        if (! $this->configured()) {
            return 'إعدادات البريد غير مضبوطة.';
        }
        try {
            $this->apply();
            Mail::to($to)->send($mail);

            return null;
        } catch (Throwable $e) {
            report($e);

            return $e->getMessage();
        }
    }
}
