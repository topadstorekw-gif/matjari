<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * تحديث قاعدة البيانات من لوحة التحكم بدون Terminal:
 * بعد رفع نسخة جديدة من المتجر فيها جداول جديدة، يظهر للمالك زر «تحديث قاعدة البيانات»
 */
class SystemController extends Controller
{
    /** GET /api/admin/system/status */
    public function status(Migrator $migrator): JsonResponse
    {
        return response()->json(['pending' => $this->pending($migrator)]);
    }

    /** POST /api/admin/system/migrate — للمالك فقط */
    public function migrate(Request $request, Migrator $migrator): JsonResponse
    {
        $pending = $this->pending($migrator);
        if (! $pending) {
            return response()->json(['pending' => [], 'message' => 'قاعدة البيانات محدّثة.']);
        }
        try {
            $code = Artisan::call('migrate', ['--force' => true]);
            if ($code !== 0) {
                throw new \RuntimeException(trim(Artisan::output()));
            }
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => ['message' => 'تعذّر تحديث قاعدة البيانات: '.$e->getMessage()]], 500);
        }
        Cache::flush();
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => 'system.migrate', 'entity' => 'system',
            'details' => json_encode(['migrations' => $pending]), 'ip' => $request->ip(), 'created_at' => now(),
        ]);

        return response()->json(['pending' => [], 'message' => 'تم تحديث قاعدة البيانات بنجاح.']);
    }

    private function pending(Migrator $migrator): array
    {
        $files = $migrator->getMigrationFiles([database_path('migrations')]);
        $ran = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];

        return array_values(array_diff(array_keys($files), $ran));
    }
}
