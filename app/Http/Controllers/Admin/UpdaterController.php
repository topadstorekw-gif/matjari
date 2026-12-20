<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Settings;
use App\Services\Updater;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * زر «حدّث المتجر» (المالك فقط) — لوحة التحكم ← سجل التحديثات.
 * install ينزّل ويركّب الملفات، ثم finish (طلب جديد بالكود الجديد) يشغّل migrations ويمسح الكاش، وrollback يرجّع الملفات عند الخطأ.
 */
class UpdaterController extends Controller
{
    public function __construct(private Updater $updater, private Settings $settings) {}

    /** GET admin/updater */
    public function show(): JsonResponse
    {
        $s = $this->settings->get('updater');

        return response()->json(['token_set' => $this->updater->token() !== null, 'version' => Updater::localVersion(), 'supported' => Updater::supported(),
            'last_at' => $s['last_at'] ?? null, 'last_version' => $s['last_version'] ?? null]);
    }

    /** PUT admin/updater/token {token} — مفتاح GitHub (قراءة فقط). فارغ = حذف */
    public function token(Request $request): JsonResponse
    {
        $d = $request->validate(['token' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_]+$/']], ['token.regex' => 'المفتاح غير صحيح — انسخه كما هو من GitHub.']);
        $this->updater->saveToken($d['token'] ?? null);
        if (empty($d['token'])) {
            return response()->json(['message' => 'تم حذف المفتاح.']);
        }
        try {
            $check = $this->updater->check(true);
        } catch (Throwable $e) {
            return response()->json(['message' => 'تم حفظ المفتاح، لكن: '.$e->getMessage(), 'check' => null]);
        }

        return response()->json(['message' => 'تم حفظ المفتاح والاتصال بـ GitHub يعمل ✓', 'check' => $check]);
    }

    /** GET admin/updater/check?fresh=1 */
    public function check(Request $request): JsonResponse
    {
        if ($this->updater->token() === null) {
            return response()->json(['available' => false, 'token_set' => false]);
        }
        try {
            return response()->json($this->updater->check($request->boolean('fresh')) + ['token_set' => true]);
        } catch (Throwable $e) {
            return response()->json(['error' => ['message' => $e->getMessage()]], 422);
        }
    }

    /** POST admin/updater/install — تنزيل وتركيب الملفات */
    public function install(): JsonResponse
    {
        Updater::supported() || abort(422, 'التحديث من الزر يعمل على السيرفر فقط.');
        $lock = Cache::lock('updater.install', 900);
        $lock->get() || abort(409, 'يوجد تحديث يعمل الآن. انتظر قليلاً.');
        try {
            $zip = $this->updater->download();
            $r = $this->updater->install($zip);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => ['message' => $e->getMessage()]], 422);
        } finally {
            $lock->release();
        }

        return response()->json($r + ['message' => 'تم تركيب الملفات.']);
    }

    /** POST admin/updater/finish — بعد التركيب: «تحديث الآن» + مسح الكاش */
    public function finish(Request $request, Migrator $migrator): JsonResponse
    {
        $files = $migrator->getMigrationFiles([database_path('migrations')]);
        $ran = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        $pending = array_values(array_diff(array_keys($files), $ran));
        try {
            if ($pending && Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new \RuntimeException(trim(Artisan::output()));
            }
        } catch (Throwable $e) {
            report($e);
            $this->markRan($migrator, $pending);   // جزء منها اشتغل؟ لا رجوع للملفات القديمة

            return response()->json(['error' => ['message' => 'تعذّر تحديث قاعدة البيانات: '.$e->getMessage(), 'migrated' => ! $this->updater->canRollback()]], 500);
        }
        $this->markRan($migrator, $pending);
        try {
            Artisan::call('optimize:clear');
        } catch (Throwable $e) {
            report($e);
        }
        $this->dropStaticRobots();
        Cache::flush();
        Settings::flushMemo();
        $this->settings->set('updater', ['last_at' => now()->toIso8601String(), 'last_version' => Updater::localVersion()]);
        $this->updater->prune();
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => 'system.update', 'entity' => 'system',
            'details' => json_encode(['version' => Updater::localVersion(), 'migrations' => $pending]), 'ip' => $request->ip(), 'created_at' => now(),
        ]);

        return response()->json(['message' => 'تم تحديث المتجر ✓', 'version' => Updater::localVersion(), 'migrated' => $pending]);
    }

    /**
     * ملف robots.txt الثابت الفاضي على السيرفر (من لوحة الاستضافة: «User-agent: * / Disallow:» فقط) يغطّي على
     * ملف المتجر اللي يبنيه (StoreProductController::robots ويدل قوقل على خريطة الموقع) ← يُحذف. أي ملف فيه قواعد أخرى لا يُلمس.
     */
    private function dropStaticRobots(): void
    {
        $f = public_path('robots.txt');
        if (is_file($f) && filesize($f) < 200 && preg_replace('/\s+/', ' ', trim((string) file_get_contents($f))) === 'User-agent: * Disallow:') {
            @unlink($f);
        }
    }

    /** يسجّل تحديثات قاعدة البيانات اللي اشتغلت من هذا التحديث */
    private function markRan(Migrator $migrator, array $pending): void
    {
        try {
            $ran = array_values(array_intersect($pending, $migrator->getRepository()->getRan()));
            $this->updater->markMigrated($ran);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** POST admin/updater/rollback — ترجيع ملفات آخر تحديث (ممنوع بعد تحديث قاعدة البيانات) */
    public function rollback(): JsonResponse
    {
        if (! $this->updater->canRollback() && is_file(Updater::dir().'/last.json')) {
            return response()->json(['ok' => false, 'migrated' => true,
                'message' => 'ما رجعنا للنسخة السابقة لأن قاعدة البيانات تحدّثت (الملفات القديمة معها ممكن تعطّل صفحات).']);
        }
        $ok = $this->updater->rollback();
        try {
            Artisan::call('optimize:clear');
        } catch (Throwable) {
        }

        return response()->json(['message' => $ok ? 'تم الرجوع للنسخة السابقة.' : 'لا يوجد تحديث للرجوع عنه.', 'ok' => $ok]);
    }
}
