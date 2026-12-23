<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

/**
 * الحفظ خارج السيرفر (لوحة التحكم ← النسخ الاحتياطي ← «حفظ خارج السيرفر»): بعد كل نسخة تلقائية
 * نسخة كاملة مشفّرة بكلمة مرور (ZIP بتشفير AES-256، تُستعاد مثل أي نسخة) تُرفع إلى Cloudflare R2.
 * المفتاح السري وكلمة المرور محفوظان مشفّرين ولا يخرجان للمتصفح أبداً.
 */
class BackupR2
{
    public const KEY = 'backup_r2';
    public const STATUS = 'backup_r2_status';
    public const PREFIX = 'matjari-cloud';
    public const KEEP = [7, 14, 30];
    /** رفع بقي «جارٍ» أكثر من هذه المدة = توقف (إعادة تشغيل السيرفر مثلاً) */
    private const STUCK = 2 * 3600;

    public function __construct(private Settings $settings, private Backup $backup) {}

    public function config(): array
    {
        return $this->settings->get(self::KEY);
    }

    public function status(): array
    {
        return $this->settings->get(self::STATUS);
    }

    /** بداية أسماء نسخ هذا المتجر: متجر آخر (أو تركيب جديد قبل الاستعادة) على نفس الـ Bucket لا يحذف نسخنا */
    public static function prefix(): string
    {
        return self::PREFIX.'-'.substr(hash('sha256', 'r2|'.config('app.key')), 0, 8);
    }

    public function enabled(): bool
    {
        return ! empty($this->config()['enabled']);
    }

    private function client(array $c): R2
    {
        return new R2((string) $c['host'], (string) $c['bucket'], (string) $c['access_key'], self::plain($c['secret']));
    }

    private static function plain(?string $v): string
    {
        try {
            return $v ? Crypt::decryptString($v) : '';
        } catch (Throwable) {
            return '';   // تغيّر APP_KEY
        }
    }

    /** يجرّب الكتابة الفعلية قبل حفظ الإعدادات. اسم جديد كل مرة: قفل الحذف في R2 يمنع الكتابة فوق ملف موجود */
    public function test(array $c): void
    {
        $r2 = $this->client($c);
        $name = self::prefix().'-test-'.date('YmdHis').'.txt';
        $r2->put($name, 'ok');
        $r2->list(self::prefix().'-');
        try {
            $r2->delete($name);
        } catch (Throwable) {
            // قفل الحذف مفعّل: يُحذف لاحقاً مع النسخ القديمة
        }
    }

    public function markRunning(): void
    {
        $this->settings->set(self::STATUS, ['last_run' => now()->toIso8601String(), 'last_status' => 'running', 'last_error' => null]);
    }

    /** ينشئ النسخة المشفّرة ويرفعها ويحذف القديمة. يرجع رسالة الخطأ أو null */
    public function run(): ?string
    {
        @set_time_limit(0);
        @ignore_user_abort(true);
        $this->markRunning();
        $file = null;
        try {
            $c = $this->config();
            $password = self::plain($c['password']);
            if ($password === '' || self::plain($c['secret']) === '') {
                throw new RuntimeException('أعد كتابة المفتاح السري وكلمة المرور في إعدادات R2 واحفظ.');
            }
            $dir = $this->tmp();
            $free = @disk_free_space($dir);
            if ($free !== false && $free < Backup::filesSize() + 50 * 1024 * 1024) {
                throw new RuntimeException('المساحة الفاضية في السيرفر لا تكفي لتجهيز نسخة R2.');
            }
            $name = $this->backup->create($password, true, self::prefix(), $dir);
            $file = $dir.'/'.$name;
            $size = filesize($file);
            $r2 = $this->client($c);
            $r2->upload($file, $name);
            $save = ['last_status' => 'ok', 'last_ok' => now()->toIso8601String(), 'last_name' => $name, 'last_size' => $size];
            // النسخة وصلت: فشل الحذف أو العدّ لا يعني فشلها
            try {
                Settings::flushMemo();   // مدة الاحتفاظ الحالية لو تغيّرت أثناء الرفع
                $save += $this->prune($r2, (int) $this->config()['keep_days']);
            } catch (Throwable $e) {
                report($e);
            }
            $this->settings->set(self::STATUS, $save);

            return null;
        } catch (Throwable $e) {
            report($e);
            $err = $e instanceof RuntimeException ? mb_substr($e->getMessage(), 0, 300) : 'خطأ غير متوقع أثناء الرفع.';
            $this->settings->set(self::STATUS, ['last_status' => 'error', 'last_error' => $err]);

            return $err;
        } finally {
            $file && @unlink($file);
        }
    }

    /** يحذف نسخنا الأقدم من المدة (أحدث نسخة تبقى دائماً، والمقفلة تُحذف بعد انتهاء قفلها) ويرجع عدد وحجم الباقي */
    private function prune(R2 $r2, int $days): array
    {
        $all = $r2->list(self::prefix().'-');
        usort($all, fn ($a, $b) => $b['at'] <=> $a['at']);
        $newest = collect($all)->first(fn ($o) => str_ends_with($o['name'], '.zip'));
        $limit = time() - max(1, $days) * 86400 + 3600;
        $left = [];
        foreach ($all as $o) {
            if ($o['at'] < $limit && $o['name'] !== ($newest['name'] ?? null)) {
                try {
                    $r2->delete($o['name']);

                    continue;
                } catch (Throwable) {
                }
            }
            $left[] = $o;
        }
        $zips = array_filter($left, fn ($o) => str_ends_with($o['name'], '.zip'));

        return ['total_count' => count($zips), 'total_size' => array_sum(array_column($left, 'size'))];
    }

    /** مجلد مؤقت خارج قائمة النسخ، ويحذف بقايا رفع سابق توقف في نصفه */
    private function tmp(): string
    {
        $d = storage_path('app/backup-upload');
        is_dir($d) || mkdir($d, 0750, true);
        foreach (glob($d.'/*') ?: [] as $f) {
            filemtime($f) < time() - self::STUCK && @unlink($f);
        }

        return $d;
    }

    private const STUCK_MSG = 'توقف الرفع قبل ما يكتمل.';

    private function stuck(): bool
    {
        $s = $this->status();

        return $s['last_status'] === 'running' && strtotime((string) $s['last_run']) < time() - self::STUCK;
    }

    /** رفع انقطع (إعادة تشغيل السيرفر مثلاً): نسجّله فشلاً مرة واحدة ويرجع الرسالة للتنبيه، أو null */
    public function failStuck(): ?string
    {
        if (! $this->stuck()) {
            return null;
        }
        $this->settings->set(self::STATUS, ['last_status' => 'error', 'last_error' => self::STUCK_MSG]);

        return self::STUCK_MSG;
    }

    /** للوحة التحكم: بدون المفتاح السري وكلمة المرور */
    public function present(): array
    {
        $c = $this->config();
        $s = $this->stuck() ? ['last_status' => 'error', 'last_error' => self::STUCK_MSG] + $this->status() : $this->status();

        return ['has_secret' => self::plain($c['secret']) !== '', 'has_password' => self::plain($c['password']) !== '']
            + array_diff_key($c, ['secret' => 1, 'password' => 1]) + $s;
    }
}
