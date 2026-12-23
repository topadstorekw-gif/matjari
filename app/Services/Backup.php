<?php

namespace App\Services;

use App\Http\Controllers\Systempos\PurchaseFileController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * النسخ الاحتياطي والاستعادة: ملف ZIP واحد فيه
 * - database.sql: كل جداول قاعدة البيانات (بدون الجلسات والكاش)
 * - uploads/: كل الصور المرفوعة (المنتجات، الأقسام، الشعار…)
 * - purchase-files/: مرفقات فواتير الشراء (صورة ورقة المورد أو PDF)
 * - manifest.json: معلومات النسخة ومفتاح التشفير APP_KEY (لتعمل كلمات المرور المحفوظة وروابط الفواتير بعد النقل)
 * يُستخدم من لوحة التحكم، ومن صفحة التركيب على سيرفر جديد (استعادة من نسخة)
 */
class Backup
{
    public const DIR = 'app/backups';

    /** جداول لا نحفظ بياناتها (تُنشأ فارغة): الجلسات والكاش وطوابير المهام */
    public const SKIP_DATA = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    private const STMT = "\n/*--matjari-stmt--*/\n";

    public static function dir(): string
    {
        $d = storage_path(self::DIR);
        if (! is_dir($d)) {
            mkdir($d, 0750, true);
            file_put_contents($d.'/.htaccess', "Require all denied\n");
        }

        return $d;
    }

    /** حجم الملفات التي تدخل النسخة: الصور ومرفقات فواتير الشراء */
    public static function filesSize(): int
    {
        $s = array_sum(array_map('filesize', PurchaseFileController::files()));
        $dir = public_path('uploads');
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $s += $f->isFile() ? $f->getSize() : 0;
            }
        }

        return $s;
    }

    /** النسخ الموجودة على السيرفر (الأحدث أولاً) */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir().'/*.zip') ?: [] as $f) {
            $info = self::inspect($f);
            $out[] = ['name' => basename($f), 'size' => filesize($f), 'created_at' => $info['created_at'] ?? date('c', filemtime($f)),
                'encrypted' => $info['encrypted'] ?? false, 'valid' => $info['valid'] ?? false, 'rows' => $info['rows'] ?? null,
                'files' => $info['files'] ?? null, 'attachments' => $info['attachments'] ?? null, 'app_url' => $info['app_url'] ?? null, 'kind' => $info['kind'] ?? 'full',
            'auto' => str_starts_with(basename($f), 'matjari-auto-')];
        }
        usort($out, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));

        return $out;
    }

    public static function path(string $name): string
    {
        if (! preg_match('/^[A-Za-z0-9._-]{1,120}\.zip$/', $name) || ! is_file($p = self::dir().'/'.$name)) {
            throw new RuntimeException('النسخة غير موجودة.');
        }

        return $p;
    }

    /** يقرأ معلومات النسخة بدون فك تشفير (manifest غير مشفّر) */
    public static function inspect(string $file): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            return ['valid' => false];
        }
        $m = json_decode((string) $zip->getFromName('info.json'), true) ?: [];
        $zip->close();

        return ($m['app'] ?? '') === 'matjari' ? $m + ['valid' => true] : ['valid' => false];
    }

    /** ينشئ نسخة احتياطية كاملة، ويرجع اسم الملف */
    /**
     * $uploads=false: نسخة البيانات فقط (بدون الصور) — لنسخة البريد التلقائية؛ الاستعادة منها لا تمس الصور الموجودة.
     * $prefix: بداية اسم الملف (matjari-auto للنسخ التلقائية). $dir: مجلد آخر غير مجلد النسخ (ملف مؤقت).
     */
    public function create(?string $password = null, bool $uploads = true, string $prefix = 'matjari-backup', ?string $dir = null): string
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');
        $name = $prefix.'-'.date('Y-m-d-His').'-'.Str::lower(Str::random(6)).'.zip';
        $file = ($dir ?? self::dir()).'/'.$name;
        $sql = tempnam(sys_get_temp_dir(), 'mjsql');
        [$tables, $rows] = $this->dumpSql($sql);

        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('تعذّر إنشاء ملف النسخة. تأكد من صلاحية الكتابة على storage.');
        }
        $secure = function (string $entry) use ($zip, $password) {
            if ($password !== null && $password !== '') {
                $zip->setEncryptionName($entry, ZipArchive::EM_AES_256, $password);
            }
        };
        $zip->addFile($sql, 'database.sql');
        $secure('database.sql');

        // الصور المرفوعة
        $files = 0;
        $withUploads = $uploads;
        $uploads = public_path('uploads');
        if ($withUploads && is_dir($uploads)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uploads, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $rel = 'uploads/'.str_replace('\\', '/', substr($f->getPathname(), strlen($uploads) + 1));
                    $zip->addFile($f->getPathname(), $rel);
                    $zip->setCompressionName($rel, ZipArchive::CM_STORE);   // الصور مضغوطة أصلاً
                    $secure($rel);
                    $files++;
                }
            }
        }
        // مرفقات فواتير الشراء (خارج مجلد الموقع العام)
        $attachments = 0;
        foreach ($withUploads ? PurchaseFileController::files() : [] as $f) {
            $rel = 'purchase-files/'.basename($f);
            $zip->addFile($f, $rel);
            $zip->setCompressionName($rel, ZipArchive::CM_STORE);
            $secure($rel);
            $attachments++;
        }
        // مفتاح التشفير (مشفّر داخل النسخة إذا وضعت كلمة مرور)
        $zip->addFromString('secrets.json', json_encode(['app_key' => config('app.key')]));
        $secure('secrets.json');
        $info = [
            'app' => 'matjari', 'format' => 1, 'created_at' => now()->toIso8601String(),
            'app_url' => config('app.url'), 'version' => trim((string) @file_get_contents(public_path('version.txt'))) ?: null,
            'tables' => $tables, 'rows' => $rows, 'files' => $files, 'attachments' => $attachments, 'encrypted' => $password !== null && $password !== '', 'kind' => $withUploads ? 'full' : 'data',
            'store' => app(Settings::class)->get('store')['name_ar'] ?? null,
        ];
        $zip->addFromString('info.json', json_encode($info, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        if (! $zip->close()) {
            @unlink($file);
            throw new RuntimeException('تعذّر حفظ ملف النسخة.');
        }
        @unlink($sql);
        @chmod($file, 0640);

        return $name;
    }

    /** يكتب كل الجداول إلى ملف SQL: [عدد الجداول، عدد الصفوف] */
    private function dumpSql(string $path): array
    {
        $pdo = DB::connection()->getPdo();
        $out = fopen($path, 'wb');
        fwrite($out, "-- متجري: نسخة احتياطية لقاعدة البيانات ".date('c').self::STMT);
        fwrite($out, 'SET FOREIGN_KEY_CHECKS=0'.self::STMT);
        fwrite($out, "SET NAMES utf8mb4".self::STMT);
        $tables = array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'));
        $rows = 0;
        // قراءة الصفوف واحداً واحداً بدون تحميل الجدول كله في الذاكرة (الجداول الكبيرة مثل سجل النشاط كانت توقف النسخة)
        $mysql = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql';
        $buffered = $mysql ? $pdo->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY) : null;
        foreach ($tables as $t) {
            $q = '`'.str_replace('`', '``', $t).'`';
            $create = (array) DB::selectOne("SHOW CREATE TABLE {$q}");
            fwrite($out, "DROP TABLE IF EXISTS {$q}".self::STMT);
            fwrite($out, ($create['Create Table'] ?? array_values($create)[1]).self::STMT);
            if (in_array($t, self::SKIP_DATA, true)) {
                continue;
            }
            $mysql && $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            $stmt = $pdo->query("SELECT * FROM {$q}", \PDO::FETCH_ASSOC);
            $batch = [];
            $cols = null;
            while ($r = $stmt->fetch()) {
                $cols ??= '('.implode(',', array_map(fn ($c) => '`'.str_replace('`', '``', $c).'`', array_keys($r))).')';
                $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $r)).')';
                $rows++;
                if (count($batch) >= 200) {
                    fwrite($out, "INSERT INTO {$q} {$cols} VALUES ".implode(',', $batch).self::STMT);
                    $batch = [];
                }
            }
            $stmt->closeCursor();
            $mysql && $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
            if ($batch) {
                fwrite($out, "INSERT INTO {$q} {$cols} VALUES ".implode(',', $batch).self::STMT);
            }
        }
        fwrite($out, 'SET FOREIGN_KEY_CHECKS=1'.self::STMT);
        fclose($out);

        return [count($tables), $rows];
    }

    /** يقرأ مفتاح التشفير من النسخة (يحتاج كلمة المرور إذا كانت مشفّرة) */
    public static function appKey(string $file, ?string $password): string
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw new RuntimeException('ملف النسخة تالف أو ليس ملف ZIP.');
        }
        if ($password !== null && $password !== '') {
            $zip->setPassword($password);
        }
        $s = json_decode((string) $zip->getFromName('secrets.json'), true);
        $zip->close();
        if (empty($s['app_key'])) {
            throw new RuntimeException('كلمة مرور النسخة غير صحيحة.');
        }
        if (! self::validKey((string) $s['app_key'])) {
            throw new RuntimeException('مفتاح التشفير في النسخة غير صالح.');
        }

        return $s['app_key'];
    }

    /**
     * يستعيد النسخة: يحذف كل الجداول الحالية، يستورد قاعدة البيانات، يستبدل الصور، ثم يشغّل تحديثات قاعدة البيانات
     * (لا يغيّر APP_KEY — صفحة التركيب ولوحة التحكم تضبطانه)
     */
    public function restore(string $file, ?string $password = null): array
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');
        $info = self::inspect($file);
        if (! ($info['valid'] ?? false)) {
            throw new RuntimeException('هذا الملف ليس نسخة احتياطية من متجري.');
        }
        $zip = new ZipArchive;
        $zip->open($file);
        if ($password !== null && $password !== '') {
            $zip->setPassword($password);
        }
        $sqlStream = $zip->getStream('database.sql');
        $first = $sqlStream ? fread($sqlStream, 64) : false;
        if ($first === false || $first === '' || ! str_starts_with($first, '--')) {
            $zip->close();
            throw new RuntimeException(($info['encrypted'] ?? false) ? 'كلمة مرور النسخة غير صحيحة.' : 'ملف قاعدة البيانات داخل النسخة تالف.');
        }

        $pdo = DB::connection()->getPdo();
        // 1) حذف كل الجداول الحالية
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $r) {
            $t = array_values((array) $r)[0];
            $pdo->exec('DROP TABLE IF EXISTS `'.str_replace('`', '``', $t).'`');
        }
        // 2) استيراد قاعدة البيانات جملة جملة
        $buf = $first;
        $count = 0;
        while (! feof($sqlStream)) {
            $buf .= fread($sqlStream, 1 << 20);
            while (($pos = strpos($buf, self::STMT)) !== false) {
                $stmt = trim(substr($buf, 0, $pos));
                $buf = substr($buf, $pos + strlen(self::STMT));
                if ($stmt !== '' && ! str_starts_with($stmt, '--')) {
                    $pdo->exec($stmt);
                    $count++;
                }
            }
        }
        if (trim($buf) !== '' && ! str_starts_with(trim($buf), '--')) {
            $pdo->exec(trim($buf));
        }
        fclose($sqlStream);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        // 3) الصور: نستبدل مجلد uploads بمحتوى النسخة
        $uploads = public_path('uploads');
        $files = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            // الصور فقط داخل uploads/ (لا ملفات php أو .htaccess أو غيرها من نسخة غير موثوقة)
            if (! preg_match('#^uploads/[\p{L}\p{N}/_. -]+\.(webp|png|jpe?g|gif|avif|ico)$#iu', $entry) || str_contains($entry, '..') || str_contains($entry, '/.')) {
                continue;
            }
            $target = public_path($entry);
            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            $in = $zip->getStream($entry);
            if ($in) {
                $outF = fopen($target, 'wb');
                stream_copy_to_stream($in, $outF);
                fclose($outF);
                fclose($in);
                $files++;
            }
        }
        // مرفقات فواتير الشراء: أسماء ملفاتنا فقط (صورة أو PDF)
        $attachments = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            $base = substr($entry, strlen('purchase-files/'));
            if (! str_starts_with($entry, 'purchase-files/') || ! preg_match(PurchaseFileController::PATTERN, $base) || ! ($in = $zip->getStream($entry))) {
                continue;
            }
            is_dir(PurchaseFileController::dir()) || mkdir(PurchaseFileController::dir(), 0755, true);
            $attachments += file_put_contents(PurchaseFileController::dir().'/'.$base, $in) !== false ? 1 : 0;
            fclose($in);
        }
        $zip->close();

        // 4) تحديثات قاعدة البيانات (إذا كانت النسخة من إصدار أقدم)، وتنظيف الكاش
        Artisan::call('migrate', ['--force' => true]);
        // إشعارات الجوال مرتبطة بالدومين القديم
        if (($info['app_url'] ?? null) && rtrim($info['app_url'], '/') !== rtrim((string) config('app.url'), '/')) {
            DB::table('push_subscriptions')->delete();
        }
        try {
            Artisan::call('cache:clear');
        } catch (\Throwable) {
        }
        // نسخة R2 تُؤخذ وحالتها «جارٍ الرفع»: لا تبقى كذلك بعد الاستعادة
        Settings::flushMemo();
        $settings = app(Settings::class);
        if ($settings->get(BackupR2::STATUS)['last_status'] === 'running') {
            $settings->set(BackupR2::STATUS, ['last_status' => null]);
        }

        return ['statements' => $count, 'files' => $files, 'attachments' => $attachments, 'info' => $info];
    }

    /** مفتاح Laravel صحيح فقط (base64: + 32 بايت) — لا أسطر جديدة ولا رموز تُحقن في .env */
    public static function validKey(string $key): bool
    {
        return (bool) preg_match('#^base64:[A-Za-z0-9+/]{43}=$#', $key);
    }

    /** يكتب APP_KEY في ملف .env */
    public static function writeAppKey(string $key): void
    {
        if (! self::validKey($key)) {
            throw new RuntimeException('مفتاح التشفير غير صالح.');
        }
        $env = base_path('.env');
        $c = (string) file_get_contents($env);
        $c = preg_match('/^APP_KEY=.*$/m', $c) ? preg_replace_callback('/^APP_KEY=.*$/m', fn () => 'APP_KEY='.$key, $c, 1) : "APP_KEY={$key}\n".$c;
        file_put_contents($env, $c);
    }
}
