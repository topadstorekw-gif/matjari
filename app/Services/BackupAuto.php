<?php

namespace App\Services;

use App\Mail\StoreEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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

    /** آخر تشغيل لأمر backup:auto من cron (كل ساعة) */
    public const HEARTBEAT = 'backup_auto.cron';

    /** يسجّله backup:auto في كل تشغيل: يوجد cron */
    public static function heartbeat(): void
    {
        Cache::put(self::HEARTBEAT, time(), 3 * 3600);
    }

    /** هل شغّل cron الأمر خلال آخر ساعتين؟ */
    public static function cronAlive(): bool
    {
        return (int) Cache::get(self::HEARTBEAT, 0) > time() - 2 * 3600;
    }

    /** يُستدعى بعد كل طلب (بعد إرسال الرد): فحص سريع من الكاش، والتشغيل فقط إذا حان الموعد ولم يوجد cron */
    public static function tick(): void
    {
        if (app()->runningUnitTests() || app()->runningInConsole()) {
            return;
        }
        self::check();
    }

    /** جسم tick (منفصل للاختبار) */
    public static function check(): void
    {
        // cron يشغّل النسخ كل ساعة: لا نشغّله داخل طلب زائر
        try {
            if (self::cronAlive()) {
                return;
            }
        } catch (Throwable) {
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

        // فشلت النسخة والبريد مفعّل ← رسالة تنبيه (كان ما يوصل شيء عند الفشل)
        if (! empty($c['email_enabled']) && ! $res['last_name']) {
            $err = $this->emailFailure($c, (string) $res['last_error']);
            $res['last_email'] = $err ? 'error' : 'ok';
            $res['last_email_error'] = $err;
        }

        // 2) رابط تحميل النسخة إلى البريد (إذا نجحت النسخة)
        if (! empty($c['email_enabled']) && $res['last_name']) {
            $err = $this->email($c, $res['last_name'], $res['last_size']);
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

    /** يرسل رابط تحميل نسخة السيرفر الكاملة (يفتح لوحة التحكم ← النسخ الاحتياطي ويحمّلها للمالك فقط). يرجع رسالة الخطأ أو null */
    public function email(array $c, string $name, ?int $size): ?string
    {
        $to = $this->recipient($c);
        if (! $to) {
            return 'لا يوجد بريد لإرسال الرابط.';
        }
        if (! $this->mailer->configured()) {
            return 'إعدادات البريد (SMTP) غير مضبوطة في لوحة التحكم ← الإعدادات.';
        }
        try {
            $info = Backup::inspect(Backup::dir().'/'.$name);
            $store = $this->settings->get('store');
            $date = now()->setTimezone(self::TZ)->format('Y-m-d H:i');
            $mb = $size ? max(0.1, round($size / 1048576, 1)).' MB' : '';
            $days = (int) ($c['keep_days'] ?? 7);

            return $this->mailer->send($to, new StoreEmail(
                subjectLine: 'نسخة احتياطية جاهزة — '.($store['name_ar'] ?? 'المتجر').' — '.$date,
                heading: 'نسخة اليوم جاهزة',
                lines: [
                    'انحفظت نسخة كاملة من المتجر على السيرفر بتاريخ '.$date.' (بتوقيت الكويت): قاعدة البيانات كاملة وكل الصور والإعدادات.',
                    'عدد السجلات: '.number_format((int) ($info['rows'] ?? 0)).' — عدد الصور: '.number_format((int) ($info['files'] ?? 0)).($mb ? ' — الحجم: '.$mb : '').'.',
                    'تقدر تحمّلها لجهازك من الزر تحت، أو تتجاهل هالرسالة وتبقى النسخة على السيرفر '.$days.' أيام.',
                ],
                buttonText: 'تحميل النسخة',
                buttonUrl: url('/dashboard').'#backups/'.rawurlencode($name),
                after: ['الرابط يفتح لوحة التحكم ويحمّل النسخة فقط إذا كنت داخل بحساب المالك.', 'حمّل نسخة لجهازك كل فترة: إذا تعطل السيرفر تبقى عندك.'],
                storeName: $store['name_ar'] ?? 'متجري',
                storeUrl: url('/'),
            ));
        } catch (Throwable $e) {
            report($e);

            return mb_substr($e->getMessage(), 0, 300);
        }
    }

    /** تنبيه بالبريد إذا فشلت النسخة التلقائية. يرجع رسالة الخطأ أو null */
    public function emailFailure(array $c, string $error): ?string
    {
        $to = $this->recipient($c);
        if (! $to) {
            return 'لا يوجد بريد لإرسال التنبيه.';
        }
        if (! $this->mailer->configured()) {
            return 'إعدادات البريد (SMTP) غير مضبوطة في لوحة التحكم ← الإعدادات.';
        }
        try {
            $store = $this->settings->get('store');
            $date = now()->setTimezone(self::TZ)->format('Y-m-d H:i');

            return $this->mailer->send($to, new StoreEmail(
                subjectLine: '⚠️ فشلت النسخة الاحتياطية — '.($store['name_ar'] ?? 'المتجر').' — '.$date,
                heading: 'ما انحفظت نسخة اليوم',
                lines: [
                    'النسخة الاحتياطية التلقائية بتاريخ '.$date.' (بتوقيت الكويت) ما اكتملت.',
                    'السبب: '.($error !== '' ? $error : 'غير معروف').'.',
                    'النسخ السابقة على السيرفر باقية. افتح لوحة التحكم ← النسخ الاحتياطي وجرّب «نسخة الآن».',
                ],
                buttonText: 'فتح النسخ الاحتياطي',
                buttonUrl: url('/dashboard').'#backups',
                after: [],
                storeName: $store['name_ar'] ?? 'متجري',
                storeUrl: url('/'),
            ));
        } catch (Throwable $e) {
            report($e);

            return mb_substr($e->getMessage(), 0, 300);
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

    /** للوحة التحكم */
    public function present(): array
    {
        $c = $this->config();
        unset($c['password']);   // حقل قديم (كانت نسخة البريد مشفّرة بكلمة مرور)
        $next = $this->slot()->addDay();

        return $c + [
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
