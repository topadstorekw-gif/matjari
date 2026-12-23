<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * عميل صغير لـ Cloudflare R2 (واجهة S3 بتوقيع AWS SigV4) بدون مكتبات: رفع، فحص، قائمة، حذف.
 * الملفات الأكبر من PART تُرفع أجزاء متساوية (شرط R2)، وكل جزء يُعاد عند انقطاع الاتصال.
 */
class R2
{
    public const PART = 16 * 1024 * 1024;
    private const TRIES = 4;

    /** للاختبار المحلي فقط: عنوان سيرفر S3 بديل */
    public static ?string $testBase = null;

    private string $base;

    public function __construct(string $host, private string $bucket, private string $key, private string $secret)
    {
        $this->base = self::$testBase ?? 'https://'.$host;
    }

    /**
     * يقبل Account ID أو رابط الـ endpoint كاملاً (حتى مع اسم الـ bucket)، ويرجع اسم السيرفر أو null.
     * عناوين R2 فقط: لا نرسل النسخة لأي سيرفر آخر.
     */
    public static function host(string $v): ?string
    {
        $v = strtolower(trim($v));
        if (preg_match('/^[a-f0-9]{32}$/', $v)) {
            return $v.'.r2.cloudflarestorage.com';
        }

        return preg_match('#^(?:https://)?([a-f0-9]{32}(?:\.[a-z]{2,10})?\.r2\.cloudflarestorage\.com)(?:/.*)?$#', $v, $m) ? $m[1] : null;
    }

    /** يرفع ملفاً ويتأكد أن حجمه في R2 يساوي حجمه هنا */
    public function upload(string $file, string $name): void
    {
        $size = filesize($file);
        $in = fopen($file, 'rb');
        if (! $in || ! $size) {
            throw new RuntimeException('تعذّرت قراءة ملف النسخة.');
        }
        $there = fn () => (int) $this->send('HEAD', $name)->header('Content-Length');
        try {
            $size <= self::PART ? $this->put($name, (string) stream_get_contents($in)) : $this->multipart($in, $name);
        } catch (RuntimeException $e) {
            // اكتمل الرفع وضاع الرد: إعادة الطلب تفشل مع أن الملف وصل كاملاً (الاسم جديد كل مرة)
            try {
                if ($there() === $size) {
                    return;
                }
            } catch (RuntimeException) {
            }
            throw $e;
        } finally {
            fclose($in);
        }
        if ($there() !== $size) {
            throw new RuntimeException('الملف وصل ناقصاً إلى R2.');
        }
    }

    public function put(string $name, string $body): void
    {
        $this->send('PUT', $name, [], $body, 'application/octet-stream');
    }

    private function multipart($in, string $name): void
    {
        $id = $this->tag($this->send('POST', $name, ['uploads' => ''], '', 'application/zip')->body(), 'UploadId');
        if (! $id) {
            throw new RuntimeException('رد غير متوقع من R2.');
        }
        try {
            $xml = '';
            for ($n = 1; ($chunk = (string) stream_get_contents($in, self::PART)) !== ''; $n++) {
                $etag = $this->send('PUT', $name, ['partNumber' => $n, 'uploadId' => $id], $chunk)->header('ETag');
                $xml .= "<Part><PartNumber>{$n}</PartNumber><ETag>".htmlspecialchars($etag, ENT_XML1).'</ETag></Part>';
            }
            $r = $this->send('POST', $name, ['uploadId' => $id], "<CompleteMultipartUpload>{$xml}</CompleteMultipartUpload>", 'application/xml');
            // S3 قد يرجع 200 وفي داخله خطأ
            if (str_contains($r->body(), '<Error>')) {
                throw new RuntimeException($this->message($r));
            }
        } catch (\Throwable $e) {
            try {
                $this->send('DELETE', $name, ['uploadId' => $id]);
            } catch (\Throwable) {
            }
            throw $e;
        }
    }

    /** @return array<int, array{name: string, size: int, at: int}> */
    public function list(string $prefix): array
    {
        $out = [];
        $token = null;
        do {
            $xml = $this->send('GET', '', ['list-type' => '2', 'prefix' => $prefix] + ($token ? ['continuation-token' => $token] : []))->body();
            preg_match_all('#<Contents>(.*?)</Contents>#s', $xml, $m);
            foreach ($m[1] as $c) {
                $out[] = ['name' => (string) $this->tag($c, 'Key'), 'size' => (int) $this->tag($c, 'Size'), 'at' => (int) strtotime((string) $this->tag($c, 'LastModified'))];
            }
            $token = $this->tag($xml, 'IsTruncated') === 'true' ? $this->tag($xml, 'NextContinuationToken') : null;
        } while ($token);

        return $out;
    }

    public function delete(string $name): void
    {
        $this->send('DELETE', $name);
    }

    private function tag(string $xml, string $tag): ?string
    {
        return preg_match("#<{$tag}>(.*?)</{$tag}>#s", $xml, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8') : null;
    }

    private function send(string $method, string $name, array $query = [], string $body = '', ?string $type = null): Response
    {
        $path = '/'.rawurlencode($this->bucket).($name !== '' ? '/'.implode('/', array_map('rawurlencode', explode('/', $name))) : '');
        ksort($query, SORT_STRING);
        $qs = implode('&', array_map(fn ($k, $v) => rawurlencode((string) $k).'='.rawurlencode((string) $v), array_keys($query), $query));
        $hash = hash('sha256', $body);
        for ($try = 1; ; $try++) {
            $err = null;
            try {
                $r = Http::withHeaders($this->sign($method, $path, $qs, $hash))->connectTimeout(20)->timeout(600)->withOptions(['allow_redirects' => false])
                    ->when($body !== '' || in_array($method, ['PUT', 'POST'], true), fn ($h) => $h->withBody($body, $type ?? 'application/octet-stream'))
                    ->send($method, $this->base.$path.($qs !== '' ? '?'.$qs : ''));
                if ($r->successful()) {
                    return $r;
                }
                $err = $this->message($r);
                $again = $r->status() >= 500 || in_array($r->status(), [408, 429], true);
            } catch (ConnectionException) {
                $err = 'انقطع الاتصال مع R2.';
                $again = true;
            }
            if (! $again || $try >= self::TRIES) {
                throw new RuntimeException($err);
            }
            app()->runningUnitTests() || sleep(2 ** $try);
        }
    }

    private function sign(string $method, string $path, string $qs, string $hash): array
    {
        $time = gmdate('Ymd\THis\Z');
        $day = substr($time, 0, 8);
        $u = parse_url($this->base);
        $host = $u['host'].(isset($u['port']) ? ':'.$u['port'] : '');
        $names = 'host;x-amz-content-sha256;x-amz-date';
        $canonical = "{$method}\n{$path}\n{$qs}\nhost:{$host}\nx-amz-content-sha256:{$hash}\nx-amz-date:{$time}\n\n{$names}\n{$hash}";
        $scope = "{$day}/auto/s3/aws4_request";
        $k = 'AWS4'.$this->secret;
        foreach ([$day, 'auto', 's3', 'aws4_request'] as $p) {
            $k = hash_hmac('sha256', $p, $k, true);
        }
        $sig = hash_hmac('sha256', "AWS4-HMAC-SHA256\n{$time}\n{$scope}\n".hash('sha256', $canonical), $k);

        return ['Host' => $host, 'x-amz-date' => $time, 'x-amz-content-sha256' => $hash,
            'Authorization' => "AWS4-HMAC-SHA256 Credential={$this->key}/{$scope}, SignedHeaders={$names}, Signature={$sig}"];
    }

    /** رسالة مفهومة بدل رمز S3 */
    private function message(Response $r): string
    {
        $code = $this->tag($r->body(), 'Code') ?? '';

        return match (true) {
            in_array($code, ['NoSuchBucket', 'InvalidBucketName'], true) => 'اسم الـ Bucket غير موجود في حسابك.',
            in_array($code, ['InvalidAccessKeyId', 'SignatureDoesNotMatch', 'Unauthorized'], true) || $r->status() === 401 => 'المفتاح أو المفتاح السري غير صحيح.',
            $code === 'AccessDenied' || $r->status() === 403 => 'المفتاح ما له صلاحية الكتابة على هذا الـ Bucket (اختر Object Read & Write).',
            $r->status() === 404 => 'اسم الـ Bucket أو رابط الحساب غير صحيح.',
            default => 'خطأ من R2 ('.$r->status().($code !== '' ? ' '.preg_replace('/[^A-Za-z]/', '', $code) : '').').',
        };
    }
}
