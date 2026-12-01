<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * إرسال رسائل واتساب من المتجر عن طريق مزود (الإعدادات في لوحة التحكم ← الإشعارات):
 * - UltraMsg: رسالة نصية عادية (النص قابل للتعديل من لوحة التحكم)
 * - Meta WhatsApp Cloud API (الرسمي): رسائل قوالب معتمدة من Meta بالمتغيرات بالترتيب
 */
class WhatsApp
{
    public function __construct(private Settings $settings) {}

    public function cfg(): array
    {
        return $this->settings->get('notifications');
    }

    public function configured(): bool
    {
        $c = $this->cfg();
        if (empty($c['whatsapp_enabled'])) {
            return false;
        }

        return $c['provider'] === 'meta'
            ? ! empty($c['meta_phone_id']) && ! empty($c['meta_token'])
            : ! empty($c['ultramsg_instance']) && ! empty($c['ultramsg_token']);
    }

    /** رقم دولي بدون + أو أصفار في البداية: 96551234567 */
    public static function number(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone);

        return ltrim(str_starts_with($d, '00') ? substr($d, 2) : $d, '0');
    }

    private function secret(string $v): string
    {
        try {
            return $v !== '' ? Crypt::decryptString($v) : '';
        } catch (Throwable) {
            return '';
        }
    }

    /** يملأ المتغيرات في النص: {name} {number} ... */
    public static function fill(string $tpl, array $vars): string
    {
        $out = strtr($tpl, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());

        return trim(preg_replace("/\n{3,}/", "\n\n", $out));
    }

    /**
     * يرسل رسالة. $event: merchant | placed | status — و$vars المتغيرات، و$params متغيرات قالب Meta بالترتيب
     * يرجع null عند النجاح أو سبب الفشل
     */
    public function send(string $to, string $event, array $vars, array $params = []): ?string
    {
        $c = $this->cfg();
        if (! $this->configured()) {
            return 'واتساب غير مفعّل أو غير مضبوط.';
        }
        $num = self::number($to);
        if (strlen($num) < 8) {
            return 'رقم الجوال غير صحيح.';
        }
        try {
            if ($c['provider'] === 'meta') {
                $tpl = trim((string) ($c['meta_tpl_'.$event] ?? ''));
                if ($tpl === '') {
                    return 'اسم قالب Meta لهذه الرسالة غير مضبوط.';
                }
                $r = Http::timeout(15)->withToken($this->secret($c['meta_token']))
                    ->post('https://graph.facebook.com/v21.0/'.rawurlencode($c['meta_phone_id']).'/messages', [
                        'messaging_product' => 'whatsapp', 'to' => $num, 'type' => 'template',
                        'template' => ['name' => $tpl, 'language' => ['code' => $c['meta_lang'] ?: 'ar'],
                            'components' => $params ? [['type' => 'body', 'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => mb_substr((string) $p, 0, 900)], $params)]] : []],
                    ]);
                if ($r->failed()) {
                    return 'Meta: '.mb_substr((string) ($r->json('error.message') ?? $r->body()), 0, 200);
                }

                return null;
            }
            $body = self::fill((string) ($c['tpl_'.$event] ?? ''), $vars);
            $r = Http::timeout(15)->asForm()->post('https://api.ultramsg.com/'.rawurlencode($c['ultramsg_instance']).'/messages/chat', [
                'token' => $this->secret($c['ultramsg_token']), 'to' => '+'.$num, 'body' => $body,
            ]);
            if ($r->failed() || $r->json('error') || ($r->json('sent') !== null && ! in_array($r->json('sent'), [true, 'true'], true))) {
                $err = $r->json('error');

                return 'UltraMsg: '.mb_substr(is_array($err) ? json_encode($err, JSON_UNESCAPED_UNICODE) : (string) ($err ?: $r->body()), 0, 200);
            }

            return null;
        } catch (Throwable $e) {
            return 'تعذّر الاتصال بمزود واتساب: '.mb_substr($e->getMessage(), 0, 150);
        }
    }
}
