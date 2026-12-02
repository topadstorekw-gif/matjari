<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Backup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['restore' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['restore' => 'تعذّرت الاستعادة: '.mb_substr($e->getMessage(), 0, 200).(isset($safety) ? " — توجد نسخة أمان من الوضع السابق: {$safety}" : '')]);
        }

        return response()->json([
            'message' => 'تمت استعادة النسخة بنجاح ('.number_format($info['rows'] ?? 0).' صف، '.$result['files'].' صورة). سجّل الدخول من جديد بحساب المدير الموجود في النسخة.',
            'safety' => $safety, 'relogin' => true,
        ]);
    }

    private function log(Request $request, string $action, array $details): void
    {
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'settings', 'entity_id' => null,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now()]);
    }
}
