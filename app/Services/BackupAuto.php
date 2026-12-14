<?php

namespace App\Services;

use App\Mail\BackupEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * النسخ الاحتياطي التلقائي (لوحة التحكم ← النسخ الاحتياطي ← «النسخ التلقائي»):
 * - كل يوم في الساعة المختارة (بتوقيت الكويت): نسخة كاملة بالصور على السيرفر باسم matjari-auto-*،
 *   وتُحذف النسخ التلقائية الأقدم من keep_days (النسخ اليدوية لا تُلمس).
 * - إن فُعّل البريد: نسخة البيانات فقط (بدون الصور) مشفّرة بكلمة مرور تُرسل مرفقاً إلى البريد.
 * - التشغيل: cron (backup:auto كل ساعة) أو تلقائياً بعد أي طلب للموقع إذا حان وقتها (tick بعد إرسال الرد).
 */
class BackupAuto
{
    public const KEY = 'backup_auto';
    public const TZ = 'Asia/Kuwait';
    public const PREFIX = 'matjari-auto';
    public const MAX_EMAIL = 20 * 1024 * 1024;   // أكبر مرفق نرسله بالبريد
    public const KEEP = [7, 14, 30];

    public function __construct(private Settings $settings, private Backup $backup, private StoreMailer $mailer) {}

    public function config(): array
    {
        return $this->settings->get(self::KEY);
    }

    /** بداية آخر موعد مستحق (الساعة المختارة اليوم، أو أمس إن لم تحن بعد) */
    public function slot(?Carbon $now = null): Carbon
    {
        $now = ($now ?? now())->copy()->setTimezone(self::TZ);
        $s = $now->copy()->setTime((int) ($this->config()['hour'] ?? 3), 0);

        return $s->greaterThan($now) ? $s->subDay() : $s;
    }

    public function due(?Carbon $now = null): bool
    {
        $c = $this->config();
        if (empty($c['enabled'])) {
            return false;
        }
        $last = ! empty($c['last_run']) ? Carbon::parse($c['last_run']) : null;

        return ! $last || $last->lessThan($this->slot($now));
    }

    /** يُستدعى بعد كل طلب (بعد إرسال الرد): فحص سريع من الكاش، والتشغيل فقط إذا حان الموعد */
    public static function tick(): void
    {
        if (app()->runningUnitTests() || app()->runningInConsole()) {
            return;
        }
        $next = Cache::get('backup_auto.next_check');
        if ($next && $next > time()) {
            return;
        }
        Cache::put('backup_auto.next_check', time() + 600, 700);   // لا نعيد الفحص قبل 10 دقائق
        try {
            $self = app(self::class);
            if ($self->due() && Cache::add('backup_auto.lock', 1, 3600)) {
                try {
                    $self->run();
                } finally {
                    Cache::forget('backup_auto.lock');
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** ينفّذ النسخ الآن: نسخة السيرفر + الحذف القديم + البريد. يرجع الحالة المحفوظة */
    public function run(): array
    {
        @set_time_limit(0);
        $c = $this->config();
        $res = ['last_run' => now()->toIso8601String(), 'last_status' => 'ok', 'last_error' => null, 'last_name' => null, 'last_size' => null,
            'last_email' => null, 'last_email_error' => null];

        // 1) نسخة كاملة بالصور على السيرفر
        try {
            $need = $this->uploadsSize() + 50 * 1024 * 1024;
            $free = @disk_free_space(storage_path());
            if ($free !== false && $free < $need) {
                throw new \RuntimeException('المساحة الفاضية في السيرفر لا تكفي لنسخة جديدة.');
            }
            $name = $this->backup->create(null, true, self::PREFIX);
            $res['last_name'] = $name;
            $res['last_size'] = @filesize(Backup::dir().'/'.$name) ?: null;
            $this->prune((int) ($c['keep_days'] ?? 7));
        } catch (Throwable $e) {
            report($e);
            $res['last_status'] = 'error';
            $res['last_error'] = mb_substr($e->getMessage(), 0, 300);
        }

        // 2) نسخة البيانات المشفّرة إلى البريد
        if (! empty($c['email_enabled'])) {
            $err = $this->email($c);
            $res['last_email'] = $err ? 'error' : 'ok';
            $res['last_email_error'] = $err;
            if ($err) {
                $res['last_status'] = 'error';
            }
        }
        $this->settings->set(self::KEY, $res);
        Cache::forget('backup_auto.next_check');

        return $this->settings->get(self::KEY);
    }

    /** يرسل نسخة البيانات فقط مشفّرة. يرجع رسالة الخطأ أو null */
    public function email(array $c): ?string
    {
        $to = $this->recipient($c);
        $pass = $this->password($c);
        if (! $to) {
            return 'لا يوجد بريد لإرسال النسخة.';
        }
        if (! $pass) {
            return 'ضع كلمة مرور لنسخة البريد.';
        }
        if (! $this->mailer->configured()) {
            return 'إعدادات البريد (SMTP) غير مضبوطة في لوحة التحكم ← الإعدادات.';
        }
        $tmp = sys_get_temp_dir().'/mjbk-'.bin2hex(random_bytes(6));
        @mkdir($tmp, 0700, true);
        try {
            $name = $this->backup->create($pass, false, 'matjari-data', $tmp);
            $file = $tmp.'/'.$name;
            $size = filesize($file);
            if ($size > self::MAX_EMAIL) {
                return 'نسخة البيانات أكبر من '.round(self::MAX_EMAIL / 1048576).'MB ولا يمكن إرسالها بالبريد.';
            }
            $info = Backup::inspect($file);
            $store = $this->settings->get('store');
            $date = now()->setTimezone(self::TZ)->format('Y-m-d H:i');

            return $this->mailer->send($to, new BackupEmail(
                $file, $name,
                subjectLine: 'نسخة احتياطية — '.($store['name_ar'] ?? 'المتجر').' — '.$date,
                heading: 'النسخة الاحتياطية اليومية',
                lines: [
                    'مرفق نسخة من بيانات المتجر بتاريخ '.$date.' (بتوقيت الكويت): الطلبات، المبيعات، المنتجات، العملاء، المخزون، الموردين والإعدادات.',
                    'عدد السجلات: '.number_format((int) ($info['rows'] ?? 0)).' — حجم الملف: '.max(1, round($size / 1024)).' KB.',
                    'الملف مشفّر بكلمة مرور النسخ التلقائي التي وضعتها في لوحة التحكم. بدونها لا يمكن فتحه.',
                    'الصور غير موجودة في هذا الملف (حجمها كبير على البريد)، وتبقى نسخة كاملة بالصور على السيرفر.',
                ],
                after: ['للاستعادة: لوحة التحكم ← النسخ الاحتياطي ← استعادة ← «رفع ملف نسخة من جهازي» ثم اكتب كلمة المرور.', 'احتفظ بهذه الرسائل ولا تعيد إرسالها لأحد.'],
                storeName: $store['name_ar'] ?? 'متجري',
                storeUrl: url('/'),
            ));
        } catch (Throwable $e) {
            report($e);

            return mb_substr($e->getMessage(), 0, 300);
        } finally {
            foreach (glob($tmp.'/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }
    }

    /** يحذف النسخ التلقائية الأقدم من المدة (ويبقي أحدث نسخة دائماً) */
    public function prune(int $days): int
    {
        $files = glob(Backup::dir().'/'.self::PREFIX.'-*.zip') ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $limit = time() - max(1, $days) * 86400 + 3600;   // ساعة سماح حتى لا تُحذف نسخة اليوم السابع
        $n = 0;
        foreach (array_slice($files, 1) as $f) {
            if (filemtime($f) < $limit && @unlink($f)) {
                $n++;
            }
        }

        return $n;
    }

    public function recipient(?array $c = null): ?string
    {
        $c ??= $this->config();
        $e = trim((string) ($c['email'] ?? ''));

        return $e !== '' ? $e : $this->ownerEmail();
    }

    public function ownerEmail(): ?string
    {
        return DB::table('admins')->where('role', 'owner')->where('is_active', true)->orderBy('id')->value('email') ?: null;
    }

    public function password(?array $c = null): ?string
    {
        $c ??= $this->config();
        if (empty($c['password'])) {
            return null;
        }
        try {
            return Crypt::decryptString($c['password']);
        } catch (Throwable) {
            return null;
        }
    }

    /** للوحة التحكم (بدون كلمة المرور) */
    public function present(): array
    {
        $c = $this->config();
        unset($c['password']);
        $next = $this->slot()->addDay();

        return $c + [
            'has_password' => (bool) $this->password(),
            'default_email' => $this->ownerEmail(),
            'mail_ready' => $this->mailer->configured(),
            'next_run' => ! empty($c['enabled']) ? ($this->due() ? now()->toIso8601String() : $next->toIso8601String()) : null,
            'auto_count' => count(glob(Backup::dir().'/'.self::PREFIX.'-*.zip') ?: []),
        ];
    }

    private function uploadsSize(): int
    {
        $s = 0;
        $dir = public_path('uploads');
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $s += $f->isFile() ? $f->getSize() : 0;
            }
        }

        return $s;
    }
}
