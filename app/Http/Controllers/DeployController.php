<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * الرفع التلقائي (GitHub Actions ← FTP): بعد رفع الملفات يستدعي GitHub
 * POST /api/mobile/deploy/finish برأس X-Deploy-Token فيشغّل «تحديث الآن» (migrations) ويمسح الكاش.
 * المفتاح يولّده المالك من لوحة التحكم ← سجل التحديثات، ويُحفظ في GitHub كـ DEPLOY_TOKEN.
 */
class DeployController extends Controller
{
    /** POST /api/mobile/deploy/finish */
    public function finish(Request $request, Settings $settings, Migrator $migrator): JsonResponse
    {
        $token = (string) ($settings->get('deploy')['token'] ?? '');
        $given = (string) $request->header('X-Deploy-Token', '');
        if ($token === '' || $given === '' || ! hash_equals($token, $given)) {
            abort(403, 'مفتاح الرفع غير صحيح.');
        }
        $files = $migrator->getMigrationFiles([database_path('migrations')]);
        $ran = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        $pending = array_values(array_diff(array_keys($files), $ran));
        try {
            if ($pending && Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new \RuntimeException(trim(Artisan::output()));
            }
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'error' => ['message' => 'تعذّر تحديث قاعدة البيانات: '.$e->getMessage()]], 500);
        }
        try {
            Artisan::call('optimize:clear');
        } catch (Throwable $e) {
            report($e);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        Settings::flushMemo();
        $version = trim((string) @file_get_contents(public_path('version.txt'))) ?: null;
        $settings->set('deploy', ['last_at' => now()->toIso8601String(), 'last_version' => $version, 'last_migrations' => $pending]);
        Log::info('deploy.finish', ['version' => $version, 'migrations' => $pending]);

        return response()->json(['ok' => true, 'version' => $version, 'migrated' => $pending]);
    }

    /** GET /api/admin/deploy — المالك */
    public function show(Settings $settings): JsonResponse
    {
        $d = $settings->get('deploy');

        return response()->json(['token' => $d['token'] ?: null, 'last_at' => $d['last_at'] ?? null, 'last_version' => $d['last_version'] ?? null,
            'version' => trim((string) @file_get_contents(public_path('version.txt'))) ?: null]);
    }

    /** POST /api/admin/deploy/token — المالك: مفتاح جديد (القديم يتوقف) */
    public function token(Settings $settings): JsonResponse
    {
        $settings->set('deploy', ['token' => bin2hex(random_bytes(24))]);

        return response()->json(['token' => $settings->get('deploy')['token'], 'message' => 'تم إنشاء مفتاح جديد. حدّثه في GitHub (DEPLOY_TOKEN).']);
    }
}
