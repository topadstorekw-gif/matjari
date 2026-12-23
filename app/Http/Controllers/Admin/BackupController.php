<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Backup;
use App\Services\BackupAuto;
use App\Services\BackupR2;
use App\Services\R2;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** لوحة التحكم ← النسخ الاحتياطي (للمالك فقط): إنشاء، تنزيل، حذف، واستعادة */
class BackupController extends Controller
{
    private function bytes(string $v): int
    {
        $n = (int) $v;

        return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
    }

    /** GET /api/admin/backups */
    public function index(): JsonResponse
    {
        return response()->json([
            'backups' => Backup::list(),
            'upload_limit' => min($this->bytes((string) ini_get('upload_max_filesize')), $this->bytes((string) ini_get('post_max_size'))),
            'free_space' => @disk_free_space(storage_path()) ?: null,
            'uploads_size' => $this->dirSize(public_path('uploads')),
            'folder' => 'matjari-app/storage/'.Backup::DIR,
            'auto' => app(BackupAuto::class)->present(),
        ]);
    }

    private function dirSize(string $dir): int
    {
        $s = 0;
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $s += $f->isFile() ? $f->getSize() : 0;
            }
        }

        return $s;
    }

    /** POST /api/admin/backups {password?} */
    public function store(Request $request, Backup $backup): JsonResponse
    {
        $d = $request->validate(['password' => ['nullable', 'string', 'min:6', 'max:100']], ['password.min' => 'كلمة مرور النسخة 6 أحرف على الأقل.']);
        try {
            $name = $backup->create($d['password'] ?? null);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['backup' => $e->getMessage()]);
        }
        $this->log($request, 'backup.create', ['name' => $name, 'encrypted' => ! empty($d['password'])]);

        return response()->json($this->index()->getData(true) + ['created' => $name, 'message' => 'تم إنشاء النسخة الاحتياطية. نزّلها واحفظها في مكان آمن.']);
    }

    /** PUT /api/admin/backups/auto {enabled, hour, keep_days, email_enabled, email?, password?} — إعدادات النسخ التلقائي */
    public function saveAuto(Request $request, BackupAuto $auto): JsonResponse
    {
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'keep_days' => ['required', 'integer', 'in:'.implode(',', BackupAuto::KEEP)],
            'email_enabled' => ['required', 'boolean'],
            'email' => ['nullable', 'email', 'max:190'],
        ], ['email.email' => 'اكتب بريداً صحيحاً.']);
        if ($d['email_enabled'] && ! ($d['email'] ?? null) && ! $auto->ownerEmail()) {
            throw ValidationException::withMessages(['email' => 'اكتب البريد الذي تصله النسخة.']);
        }
        $save = ['enabled' => $d['enabled'], 'hour' => $d['hour'], 'keep_days' => $d['keep_days'], 'email_enabled' => $d['email_enabled'], 'email' => trim((string) ($d['email'] ?? '')),
            'password' => ''];   // يمسح كلمة مرور نسخة البريد القديمة
        app(\App\Services\Settings::class)->set(BackupAuto::KEY, $save);
        \Illuminate\Support\Facades\Cache::forget('backup_auto.next_check');
        $this->log($request, 'backup.auto', ['enabled' => $d['enabled'], 'email' => $d['email_enabled']]);

        return response()->json(['auto' => $auto->present(), 'message' => 'تم حفظ إعدادات النسخ التلقائي.']);
    }

    /** PUT /api/admin/backups/r2 {enabled, endpoint, bucket, access_key, secret?, password?, password_confirmation?, keep_days} — الحفظ خارج السيرفر */
    public function saveR2(Request $request, BackupR2 $r2, BackupAuto $auto, Settings $settings): JsonResponse
    {
        // إيقاف: نغيّر المفتاح فقط، والبيانات المحفوظة تبقى (حقول مخفية فيها خطأ لا تمنع الإيقاف)
        if (! $request->validate(['enabled' => ['required', 'boolean']])['enabled']) {
            $settings->set(BackupR2::KEY, ['enabled' => false]);
            $this->log($request, 'backup.r2', ['enabled' => false]);

            return response()->json(['auto' => $auto->present(), 'message' => 'تم الحفظ. الرفع إلى R2 متوقف.']);
        }
        $d = $request->validate([
            'endpoint' => ['nullable', 'string', 'max:300'],
            'bucket' => ['nullable', 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/'],
            'access_key' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{16,128}$/'],
            'secret' => ['nullable', 'string', 'max:200'],
            'password' => ['nullable', 'string', 'min:8', 'max:100', 'confirmed'],
            'keep_days' => ['required', 'integer', 'in:'.implode(',', BackupR2::KEEP)],
        ], [
            'bucket.regex' => 'اكتب اسم الـ Bucket مثل ما هو في Cloudflare (حروف إنجليزية صغيرة وأرقام وشرطة).',
            'access_key.regex' => 'انسخ Access Key ID كاملاً من Cloudflare.',
            'password.min' => 'كلمة المرور 8 أحرف على الأقل.', 'password.confirmed' => 'كلمتا المرور غير متطابقتين.',
        ]);
        $cur = $r2->config();
        $was = $r2->present();
        $host = R2::host((string) ($d['endpoint'] ?? ''));
        $new = ['enabled' => true, 'host' => $host ?? '', 'bucket' => $d['bucket'] ?? '', 'access_key' => $d['access_key'] ?? '', 'keep_days' => $d['keep_days'],
            'secret' => ! empty($d['secret']) ? Crypt::encryptString($d['secret']) : $cur['secret'],
            'password' => ! empty($d['password']) ? Crypt::encryptString($d['password']) : $cur['password']];
        $miss = array_filter([
            'endpoint' => $host ? null : 'انسخ رابط الـ S3 API من Cloudflare (ينتهي بـ r2.cloudflarestorage.com).',
            'bucket' => $new['bucket'] !== '' ? null : 'اكتب اسم الـ Bucket.',
            'access_key' => $new['access_key'] !== '' ? null : 'اكتب Access Key ID.',
            'secret' => ! empty($d['secret']) || $was['has_secret'] ? null : 'اكتب Secret Access Key.',
            'password' => ! empty($d['password']) || $was['has_password'] ? null : 'اكتب كلمة مرور لتشفير النسخ.',
        ]);
        if ($miss) {
            throw ValidationException::withMessages($miss);
        }
        try {
            $r2->test($new);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['r2' => 'ما نجح الاتصال: '.$e->getMessage()]);
        }
        $settings->set(BackupR2::KEY, $new);
        $this->log($request, 'backup.r2', ['enabled' => true, 'bucket' => $new['bucket']]);

        return response()->json(['auto' => $auto->present(), 'message' => 'تم الاتصال بـ R2 وحفظ الإعدادات.']);
    }

    /** POST /api/admin/backups/auto/run — تشغيل النسخ التلقائي الآن (وتجربة البريد)؛ الرفع إلى R2 يكمل بعد الرد */
    public function runAuto(Request $request, BackupAuto $auto, BackupR2 $r2): JsonResponse
    {
        if (! \Illuminate\Support\Facades\Cache::add('backup_auto.lock', 1, 3600)) {
            throw ValidationException::withMessages(['auto' => 'يوجد نسخ يعمل الآن، انتظر قليلاً.']);
        }
        $cloud = false;
        try {
            $r = $auto->run(false);
            if ($cloud = $r2->enabled()) {
                $r2->markRunning();
                app()->terminating(function () use ($auto) {
                    try {
                        $auto->cloud();
                    } finally {
                        \Illuminate\Support\Facades\Cache::forget('backup_auto.lock');
                    }
                });
            }
        } finally {
            $cloud || \Illuminate\Support\Facades\Cache::forget('backup_auto.lock');
        }
        $this->log($request, 'backup.auto_run', ['status' => $r['last_status'], 'email' => $r['last_email']]);
        $msg = $r['last_status'] === 'ok'
            ? 'تمت النسخة على السيرفر'.($r['last_email'] === 'ok' ? ' وأُرسل رابط التحميل إلى بريدك.' : '.')
            : 'حدثت مشكلة: '.($r['last_error'] ?: $r['last_email_error']);
        $msg .= $cloud ? ' جارٍ الرفع إلى R2، تقدر تكمل شغلك.' : '';

        return response()->json($this->index()->getData(true) + ['message' => $msg, 'ok' => $r['last_status'] === 'ok']);
    }

    /** GET /api/admin/backups/{name}/download */
    public function download(Request $request, string $name): BinaryFileResponse
    {
        try {
            $path = Backup::path($name);
        } catch (RuntimeException $e) {
            abort(404, $e->getMessage());
        }
        $this->log($request, 'backup.download', ['name' => $name]);

        return response()->download($path, $name, ['Content-Type' => 'application/zip']);
    }

    /** DELETE /api/admin/backups/{name} */
    public function destroy(Request $request, string $name): JsonResponse
    {
        try {
            @unlink(Backup::path($name));
        } catch (RuntimeException $e) {
            abort(404, $e->getMessage());
        }
        $this->log($request, 'backup.delete', ['name' => $name]);

        return response()->json($this->index()->getData(true) + ['message' => 'تم حذف النسخة.']);
    }

    /** POST /api/admin/backups/restore {name | file, password?, confirm: "استعادة"} */
    public function restore(Request $request, Backup $backup): JsonResponse
    {
        $request->validate([
            'name' => ['nullable', 'string', 'max:130'],
            'file' => ['nullable', 'file', 'mimes:zip', 'max:2097152'],
            'password' => ['nullable', 'string', 'max:100'],
            'confirm' => ['required', 'in:استعادة'],
        ], ['confirm.*' => 'اكتب كلمة «استعادة» للتأكيد.', 'file.mimes' => 'الملف يجب أن يكون نسخة احتياطية ZIP.', 'file.uploaded' => 'تعذّر رفع الملف. قد يكون أكبر من الحد المسموح في السيرفر.']);
        try {
            if ($request->hasFile('file')) {
                $name = 'uploaded-'.date('Y-m-d-His').'.zip';
                $request->file('file')->move(Backup::dir(), $name);
                $path = Backup::path($name);
            } elseif ($request->filled('name')) {
                $path = Backup::path($request->input('name'));
            } else {
                throw new RuntimeException('اختر نسخة أو ارفع ملف النسخة.');
            }
            $info = Backup::inspect($path);
            if (! ($info['valid'] ?? false)) {
                throw new RuntimeException('هذا الملف ليس نسخة احتياطية من متجري.');
            }
            $key = Backup::appKey($path, $request->input('password'));
            // نسخة أمان تلقائية من الوضع الحالي قبل الاستعادة (للتراجع)
            $safety = $backup->create();
            $result = $backup->restore($path, $request->input('password'));
            if ($key !== config('app.key')) {
                Backup::writeAppKey($key);
            }
            // هذا الطلب ما زال على المفتاح القديم: النسخ التلقائي ينتظر طلباً جديداً يقرأ المفتاح المستعاد
            \Illuminate\Support\Facades\Cache::put('backup_auto.next_check', time() + 600, 700);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['restore' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['restore' => 'تعذّرت الاستعادة: '.mb_substr($e->getMessage(), 0, 200).(isset($safety) ? " — توجد نسخة أمان من الوضع السابق: {$safety}" : '')]);
        }

        return response()->json([
            'message' => 'تمت استعادة النسخة بنجاح ('.number_format($info['rows'] ?? 0).' صف، '.$result['files'].' صورة'.($result['attachments'] ? '، '.$result['attachments'].' مرفق فاتورة شراء' : '').'). سجّل الدخول من جديد بحساب المدير الموجود في النسخة.',
            'safety' => $safety, 'relogin' => true,
        ]);
    }

    private function log(Request $request, string $action, array $details): void
    {
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'settings', 'entity_id' => null,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now()]);
    }
}
