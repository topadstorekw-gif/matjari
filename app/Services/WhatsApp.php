<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * إرسال رسائل واتساب من المتجر عن طريق مزود (الإعدادات في لوحة التحكم ← الإشعارات):
 * - UltraMsg: رسالة نصية عادية (النص قابل للتعديل من لوحة التحكم)
 * - Meta WhatsApp Cloud API (الرسمي): رسائل قوالب معتمدة من Meta بالمتغيرات بالترتيب
 * - Evolution API (مجاني، يُركّب على سيرفر المتجر بـ Docker): رسالة نصية، والربط بمسح QR من لوحة التحكم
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

        return match ($c['provider']) {
            'meta' => ! empty($c['meta_phone_id']) && ! empty($c['meta_token']),
            'evolution' => ! empty($c['evo_url']) && ! empty($c['evo_key']) && ! empty($c['evo_instance']),
            default => ! empty($c['ultramsg_instance']) && ! empty($c['ultramsg_token']),
        };
    }

    /** استعادة كلمة المرور برمز على واتساب: مفعّلة من الإعدادات وواتساب مضبوط (Meta يحتاج قالب الرمز) */
    public function otpReady(): bool
    {
        if (empty($this->settings->get('customer_accounts')['reset_whatsapp'] ?? true) || ! $this->configured()) {
            return false;
        }
        $c = $this->cfg();

        return $c['provider'] !== 'meta' || trim((string) ($c['meta_tpl_otp'] ?? '')) !== '';
    }

    /** الدخول برمز على واتساب: الدخول مفعّل + الخيار مفعّل + واتساب مضبوط (Meta يحتاج قالب الرمز) */
    public function loginReady(): bool
    {
        $acc = $this->settings->get('customer_accounts');

        return ! empty($acc['login_enabled']) && ! empty($acc['login_whatsapp'] ?? true) && $this->codeReady();
    }

    /** إرسال رمز تحقق عام (تتبع الطلبات): واتساب مضبوط، و Meta يحتاج قالب الرمز */
    public function codeReady(): bool
    {
        if (! $this->configured()) {
            return false;
        }
        $c = $this->cfg();

        return $c['provider'] !== 'meta' || trim((string) ($c['meta_tpl_otp'] ?? '')) !== '';
    }

    // ===== Evolution API =====

    /** طلب إلى Evolution API (المفتاح العام في رأس apikey) */
    private function evo(string $method, string $path, array $body = []): Response
    {
        $c = $this->cfg();
        $req = Http::timeout(20)->acceptJson()->withHeaders(['apikey' => $this->secret((string) ($c['evo_key'] ?? ''))]);
        $url = rtrim((string) $c['evo_url'], '/').'/'.ltrim($path, '/');

        return $method === 'get' ? $req->get($url) : $req->{$method}($url, $body);
    }

    private function evoName(): string
    {
        return rawurlencode((string) ($this->cfg()['evo_instance'] ?: 'topad'));
    }

    /**
     * فحص الرقم قبل الإرسال: واتساب قد يحوّل الرقم إلى رقم آخر (كاش أرقام Evolution).
     * null = آمن للإرسال (أو تعذّر الفحص)، وإلا سبب المنع.
     */
    private array $checked = [];

    private function evoCheck(string $num): ?string
    {
        return $this->checked[$num] ??= $this->evoLookup($num) ?? '';
    }

    private function evoLookup(string $num): ?string
    {
        try {
            $r = $this->evo('post', 'chat/whatsappNumbers/'.$this->evoName(), ['numbers' => [$num]]);
        } catch (\Throwable) {
            return null;
        }
        $row = $r->successful() ? ($r->json('0') ?? $r->json('numbers.0')) : null;
        if (! is_array($row)) {
            return null;
        }
        if (($row['exists'] ?? null) === false) {
            return 'هذا الرقم ليس عليه واتساب: +'.$num;
        }
        $jid = (string) ($row['jid'] ?? '');
        if (str_ends_with($jid, '@s.whatsapp.net')) {
            $got = preg_replace('/\D/', '', strstr($jid, '@', true));
            if ($got !== '' && $got !== $num) {
                return 'لم تُرسل الرسالة: واتساب حوّل الرقم +'.$num.' إلى رقم مختلف +'.$got.' (راجع كاش أرقام Evolution).';
            }
        }

        return null;
    }

    private static function evoError(Response $r): string
    {
        $m = $r->json('response.message') ?? $r->json('message') ?? $r->json('error') ?? $r->body();
        if (is_array($m)) {
            $m = implode(' ', array_map(fn ($x) => is_array($x) ? json_encode($x, JSON_UNESCAPED_UNICODE) : (string) $x, $m));
        }
        if ($r->status() === 401 || $r->status() === 403) {
            return 'مفتاح Evolution API غير صحيح.';
        }

        return 'Evolution API: '.mb_substr((string) $m, 0, 200);
    }

    /**
     * حالة ربط رقم واتساب: ['state' => open|connecting|close|missing|error, 'message' => ?]
     */
    public function evoState(): array
    {
        try {
            $r = $this->evo('get', 'instance/connectionState/'.$this->evoName());
            if ($r->status() === 404) {
                return ['state' => 'missing'];
            }
            if ($r->failed()) {
                return ['state' => 'error', 'message' => self::evoError($r)];
            }

            return ['state' => (string) ($r->json('instance.state') ?? $r->json('state') ?? 'close')];
        } catch (Throwable $e) {
            return ['state' => 'error', 'message' => 'تعذّر الاتصال بـ Evolution API: تأكد من الرابط وأن البرنامج يعمل على السيرفر.'];
        }
    }

    /**
     * يبدأ الربط ويرجع رمز QR (صورة base64) لمسحه من واتساب، ويُنشئ الـ instance إن لم يكن موجوداً
     * يرجع ['qr' => ?, 'pairing' => ?, 'state' => ?] أو ['error' => '...']
     */
    public function evoConnect(): array
    {
        try {
            if ($this->evoState()['state'] === 'missing') {
                $r = $this->evo('post', 'instance/create', [
                    'instanceName' => (string) ($this->cfg()['evo_instance'] ?: 'topad'),
                    'integration' => 'WHATSAPP-BAILEYS', 'qrcode' => true,
                ]);
                if ($r->failed()) {
                    return ['error' => self::evoError($r)];
                }
                if ($qr = $r->json('qrcode.base64')) {
                    return ['qr' => $qr, 'pairing' => $r->json('qrcode.pairingCode'), 'state' => 'connecting'];
                }
            }
            $r = $this->evo('get', 'instance/connect/'.$this->evoName());
            if ($r->failed()) {
                return ['error' => self::evoError($r)];
            }
            if ($r->json('instance.state') === 'open') {
                return ['state' => 'open'];
            }

            return ['qr' => $r->json('base64'), 'pairing' => $r->json('pairingCode'), 'state' => 'connecting'];
        } catch (Throwable $e) {
            return ['error' => 'تعذّر الاتصال بـ Evolution API: تأكد من الرابط وأن البرنامج يعمل على السيرفر.'];
        }
    }

    /** فصل رقم واتساب عن المتجر */
    public function evoLogout(): ?string
    {
        try {
            $r = $this->evo('delete', 'instance/logout/'.$this->evoName());

            return $r->failed() && $r->status() !== 404 ? self::evoError($r) : null;
        } catch (Throwable $e) {
            return 'تعذّر الاتصال بـ Evolution API.';
        }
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
    /** هل يدعم المزود إرسال ملف (فاتورة PDF)؟ Meta يحتاج قالباً خاصاً، فلا يُرسل عبره */
    public function canSendDocuments(): bool
    {
        return $this->configured() && in_array($this->cfg()['provider'], ['evolution', 'ultramsg'], true);
    }

    /** إرسال ملف PDF (الفاتورة) مع نص قصير. null = نجح، أو سبب الفشل */
    public function sendDocument(string $to, string $pdf, string $filename, string $caption = ''): ?string
    {
        if (! $this->canSendDocuments()) {
            return 'مزود واتساب الحالي لا يدعم إرسال الملفات.';
        }
        $c = $this->cfg();
        $num = self::number($to);
        if (strlen($num) < 8) {
            return 'رقم الجوال غير صحيح.';
        }
        try {
            if ($c['provider'] === 'evolution') {
                if ($bad = $this->evoCheck($num)) {
                    return $bad;
                }
                $r = $this->evo('post', 'message/sendMedia/'.$this->evoName(), [
                    'number' => $num, 'mediatype' => 'document', 'mimetype' => 'application/pdf',
                    'media' => base64_encode($pdf), 'fileName' => $filename, 'caption' => $caption,
                ]);

                return $r->failed() ? self::evoError($r) : null;
            }
            $r = Http::timeout(30)->asForm()->post('https://api.ultramsg.com/'.rawurlencode($c['ultramsg_instance']).'/messages/document', [
                'token' => $this->secret($c['ultramsg_token']), 'to' => '+'.$num, 'filename' => $filename,
                'document' => base64_encode($pdf), 'caption' => $caption,
            ]);
            if ($r->failed() || $r->json('error')) {
                $err = $r->json('error');

                return 'UltraMsg: '.mb_substr(is_array($err) ? json_encode($err, JSON_UNESCAPED_UNICODE) : (string) ($err ?: $r->body()), 0, 200);
            }

            return null;
        } catch (Throwable $e) {
            return 'تعذّر إرسال الملف عبر واتساب: '.mb_substr($e->getMessage(), 0, 150);
        }
    }

    /** نص حر (تقارير نقطة البيع، تذكير الآجل، الصيانة…) — Evolution و UltraMsg فقط؛ Meta يحتاج قوالب معتمدة */
    public function sendText(string $to, string $body): ?string
    {
        if (! $this->configured()) {
            return 'واتساب غير مفعّل أو غير مضبوط.';
        }
        $c = $this->cfg();
        if ($c['provider'] === 'meta') {
            return 'مزود Meta لا يرسل نصاً حراً بدون قالب معتمد.';
        }
        $num = self::number($to);
        if (strlen($num) < 8) {
            return 'رقم الجوال غير صحيح.';
        }
        try {
            if ($c['provider'] === 'evolution') {
                if ($bad = $this->evoCheck($num)) {
                    return $bad;
                }
                $r = $this->evo('post', 'message/sendText/'.$this->evoName(), ['number' => $num, 'text' => $body]);

                return $r->failed() ? self::evoError($r) : null;
            }
            $r = Http::timeout(15)->asForm()->post('https://api.ultramsg.com/'.rawurlencode($c['ultramsg_instance']).'/messages/chat', [
                'token' => $this->secret($c['ultramsg_token']), 'to' => '+'.$num, 'body' => $body,
            ]);

            return $r->failed() || $r->json('error') ? 'UltraMsg: '.mb_substr((string) json_encode($r->json('error') ?: $r->body(), JSON_UNESCAPED_UNICODE), 0, 200) : null;
        } catch (Throwable $e) {
            return 'تعذّر الاتصال بمزود واتساب: '.mb_substr($e->getMessage(), 0, 150);
        }
    }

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
            if ($c['provider'] === 'evolution') {
                if ($bad = $this->evoCheck($num)) {
                    return $bad;
                }
                $r = $this->evo('post', 'message/sendText/'.$this->evoName(), ['number' => $num, 'text' => $body]);
                if ($r->failed()) {
                    if ($r->status() === 404) {
                        return 'رقم واتساب المتجر غير مربوط بعد: اضغط «ربط رقم واتساب» في الإعدادات وامسح الرمز.';
                    }
                    $e = self::evoError($r);
                    if (stripos($e, 'Connection Closed') !== false || stripos($e, 'not connected') !== false) {
                        return 'رقم واتساب المتجر غير مربوط: اضغط «ربط رقم واتساب» في الإعدادات وامسح الرمز.';
                    }

                    return str_contains($e, 'exists') || str_contains($e, '"exists":false') ? 'هذا الرقم ليس عليه واتساب.' : $e;
                }

                return null;
            }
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
