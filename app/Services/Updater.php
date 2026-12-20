<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/**
 * زر «حدّث المتجر»: GitHub Actions (release.yml) يبني matjari.zip ويضعه في Release بالوسم store-latest،
 * والمتجر ينزّله بمفتاح GitHub (قراءة فقط، محفوظ مشفّراً في Settings updater.token) ويركّبه فوق نفسه:
 * - matjari-app/* ← base_path() (عدا .env و storage/)، public_html/* ← public_path() (عدا uploads/ و install.php)
 * - يُنسخ فقط الملف المختلف، وتُحفظ نسخة من القديم في storage/app/updates/backup-* للرجوع عند الخطأ (rollback)
 * - بعدها طلب منفصل (finish) يشغّل migrations ويمسح الكاش بالكود الجديد
 */
class Updater
{
    public const TAG = 'store-latest';

    public const REPO = 'topadstorekw-gif/matjari';

    private const APP_SKIP = ['.env', 'storage/'];

    private const PUBLIC_SKIP = ['uploads/', 'install.php'];

    public function __construct(private Settings $settings) {}

    public static function dir(): string
    {
        return storage_path('app/updates');
    }

    /** على السيرفر فقط (matjari-app بجانب public_html) — حتى لا يكتب فوق ملفات التطوير */
    public static function supported(): bool
    {
        return is_dir(public_path('../matjari-app')) && realpath(base_path()) === realpath(public_path('../matjari-app'));
    }

    public function token(): ?string
    {
        $t = (string) ($this->settings->get('updater')['token'] ?? '');
        if ($t === '') {
            return null;
        }
        try {
            return Crypt::decryptString($t);
        } catch (\Throwable) {
            return null;
        }
    }

    public function saveToken(?string $token): void
    {
        $this->settings->set('updater', ['token' => $token ? Crypt::encryptString($token) : '']);
        Cache::forget('updater.check');
    }

    public static function localVersion(): ?string
    {
        return trim((string) @file_get_contents(public_path('version.txt'))) ?: null;
    }

    private function gh(string $accept = 'application/vnd.github+json')
    {
        $token = $this->token() ?? throw new RuntimeException('أضف مفتاح GitHub أولاً.');

        return Http::withToken($token)->withHeaders(['Accept' => $accept, 'X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'matjari-updater'])->timeout(30);
    }

    /** آخر نسخة جاهزة في GitHub: {version, published_at, assets: {name: api_url}} */
    public function release(): array
    {
        $r = $this->gh()->get('https://api.github.com/repos/'.self::REPO.'/releases/tags/'.self::TAG);
        if ($r->status() === 401) {
            throw new RuntimeException('مفتاح GitHub غير صحيح أو انتهت صلاحيته. أنشئ مفتاحاً جديداً.');
        }
        if ($r->status() === 404) {
            throw new RuntimeException('لا توجد نسخة جاهزة بعد في GitHub (أو المفتاح ما عنده صلاحية على مستودع matjari).');
        }
        if (! $r->ok()) {
            throw new RuntimeException('تعذّر الاتصال بـ GitHub ('.$r->status().').');
        }
        $assets = [];
        foreach ($r->json('assets') ?? [] as $a) {
            $assets[$a['name']] = $a['url'];
        }

        return ['version' => trim((string) ($r->json('body') ?: $r->json('name'))), 'published_at' => $r->json('published_at'), 'assets' => $assets];
    }

    /** فحص التحديث (كاش 5 دقائق): {current, latest, available, new: [{id,title,date}]} */
    public function check(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('updater.check');
        }

        return Cache::remember('updater.check', 300, function () {
            $rel = $this->release();
            $cur = self::localVersion();
            $new = [];
            if (isset($rel['assets']['notes.json'])) {
                $n = $this->gh('application/octet-stream')->get($rel['assets']['notes.json']);
                $have = collect(json_decode((string) @file_get_contents(resource_path('changelog.json')), true)['entries'] ?? [])->pluck('id')->all();
                $new = collect($n->ok() ? ($n->json() ?? []) : [])->filter(fn ($e) => is_array($e) && ! in_array($e['id'] ?? null, $have, true))
                    ->map(fn ($e) => ['id' => $e['id'] ?? '', 'title' => $e['title'] ?? '', 'date' => $e['date'] ?? ''])->values()->all();
            }

            return ['current' => $cur, 'latest' => $rel['version'], 'available' => $rel['version'] !== '' && $rel['version'] !== $cur,
                'published_at' => $rel['published_at'], 'new' => $new];
        });
    }

    /** ينزّل matjari.zip من GitHub إلى storage/app/updates */
    public function download(): string
    {
        $rel = $this->release();
        $url = $rel['assets']['matjari.zip'] ?? throw new RuntimeException('ملف التحديث غير موجود في GitHub.');
        is_dir(self::dir()) || mkdir(self::dir(), 0755, true);
        $zip = self::dir().'/matjari-'.preg_replace('/\D/', '', $rel['version']).'.zip';
        $r = $this->gh('application/octet-stream')->timeout(600)->withOptions(['sink' => $zip])->get($url);
        if (! $r->ok() || ! is_file($zip) || filesize($zip) < 1024) {
            @unlink($zip);
            throw new RuntimeException('تعذّر تنزيل ملف التحديث ('.$r->status().').');
        }

        return $zip;
    }

    /**
     * يركّب الـ zip فوق الملفات الحالية. يرجع {changed, created, backup}.
     * عند أي خطأ أثناء النسخ يرجّع ما نسخه تلقائياً.
     */
    public function install(string $zipPath, ?string $appRoot = null, ?string $publicRoot = null): array
    {
        $appRoot = rtrim($appRoot ?? base_path(), '/');
        $publicRoot = rtrim($publicRoot ?? public_path(), '/');
        @set_time_limit(600);
        $tmp = self::dir().'/new-'.bin2hex(random_bytes(4));
        $z = new ZipArchive;
        $z->open($zipPath) === true || throw new RuntimeException('ملف التحديث تالف.');
        $z->extractTo($tmp) || throw new RuntimeException('تعذّر فك ملف التحديث (مساحة السيرفر؟).');
        $z->close();
        try {
            (is_dir("$tmp/matjari-app/app") && is_file("$tmp/public_html/index.php")) || throw new RuntimeException('ملف التحديث غير صحيح.');
            $plan = array_merge($this->plan("$tmp/matjari-app", $appRoot, self::APP_SKIP), $this->plan("$tmp/public_html", $publicRoot, self::PUBLIC_SKIP));
            // تأكد من صلاحية الكتابة قبل البدء (حتى لا يصير تحديث نصفي)
            $blocked = [];
            foreach ($plan as [$src, $dst]) {
                $probe = file_exists($dst) ? $dst : $this->existingParent(dirname($dst));
                if (! is_writable($probe)) {
                    $blocked[] = $probe;
                    if (count($blocked) >= 3) {
                        break;
                    }
                }
            }
            if ($blocked) {
                throw new RuntimeException('السيرفر ما يسمح بالكتابة على ملفات المتجر. من aaPanel ← Files ← مجلد topadstore.com ← Permission: المالك www وطبّقها على المجلدات الفرعية. ('.implode('، ', array_map('basename', $blocked)).')');
            }
            $backup = self::dir().'/backup-'.date('YmdHis');
            $done = ['backup' => $backup, 'replaced' => [], 'created' => [], 'dirs' => []];
            try {
                foreach ($plan as [$src, $dst]) {
                    if (file_exists($dst)) {
                        $b = $backup.'/'.md5($dst);
                        is_dir(dirname($b)) || mkdir(dirname($b), 0755, true);
                        copy($dst, $b) || throw new RuntimeException('تعذّر حفظ نسخة احتياطية من '.basename($dst));
                        $done['replaced'][$dst] = $b;
                    } else {
                        $this->mkdirs(dirname($dst), $done['dirs']);
                        $done['created'][] = $dst;
                    }
                    (copy($src, $dst.'.upd') && rename($dst.'.upd', $dst)) || throw new RuntimeException('تعذّر نسخ '.basename($dst));
                }
            } catch (\Throwable $e) {
                $this->restore($done);
                throw $e;
            }
            file_put_contents(self::dir().'/last.json', json_encode($done, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            return ['changed' => count($done['replaced']), 'created' => count($done['created']), 'backup' => $backup];
        } finally {
            $this->rmdir($tmp);
            @unlink($zipPath);
        }
    }

    /** بعد «finish»: تحديثات قاعدة البيانات التي اشتغلت لآخر تحديث (تمنع الرجوع للملفات القديمة) */
    public function markMigrated(array $names): void
    {
        $f = self::dir().'/last.json';
        $done = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        if ($done && $names) {
            $done['migrated'] = array_values(array_unique(array_merge($done['migrated'] ?? [], $names)));
            file_put_contents($f, json_encode($done, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }

    /** هل يمكن الرجوع عن آخر تحديث؟ لا، إذا تحدّثت قاعدة البيانات (الملفات القديمة مع قاعدة بيانات جديدة قد تعطّل صفحات) */
    public function canRollback(): bool
    {
        $f = self::dir().'/last.json';
        $done = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;

        return $done && empty($done['migrated']);
    }

    /** يرجّع آخر تحديث (الملفات فقط) — فقط إذا لم تشتغل تحديثات قاعدة البيانات */
    public function rollback(): bool
    {
        $f = self::dir().'/last.json';
        $done = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        if (! $done || ! empty($done['migrated'])) {
            return false;
        }
        $this->restore($done);
        @unlink($f);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        return true;
    }

    /** يحذف النسخ الاحتياطية القديمة (يبقي آخر 2) */
    public function prune(): void
    {
        $dirs = glob(self::dir().'/backup-*', GLOB_ONLYDIR) ?: [];
        sort($dirs);
        foreach (array_slice($dirs, 0, max(0, count($dirs) - 2)) as $d) {
            $this->rmdir($d);
        }
    }

    // ===== أدوات داخلية =====

    /** [[src, dst]] للملفات المختلفة فقط */
    private function plan(string $from, string $to, array $skip): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (! $f->isFile()) {
                continue;
            }
            $rel = ltrim(substr($f->getPathname(), strlen($from)), '/');
            foreach ($skip as $s) {
                if ($rel === rtrim($s, '/') || (str_ends_with($s, '/') && str_starts_with($rel, $s))) {
                    continue 2;
                }
            }
            $dst = $to.'/'.$rel;
            if (is_file($dst) && filesize($dst) === $f->getSize() && md5_file($dst) === md5_file($f->getPathname())) {
                continue;
            }
            $out[] = [$f->getPathname(), $dst];
        }

        return $out;
    }

    private function restore(array $done): void
    {
        foreach ($done['replaced'] ?? [] as $dst => $b) {
            @copy($b, $dst);
        }
        foreach ($done['created'] ?? [] as $dst) {
            @unlink($dst);
        }
        foreach (array_reverse($done['dirs'] ?? []) as $d) {
            @rmdir($d);
        }
    }

    private function existingParent(string $dir): string
    {
        while (! is_dir($dir) && $dir !== dirname($dir)) {
            $dir = dirname($dir);
        }

        return $dir;
    }

    private function mkdirs(string $dir, array &$made): void
    {
        $need = [];
        while (! is_dir($dir)) {
            $need[] = $dir;
            $dir = dirname($dir);
        }
        foreach (array_reverse($need) as $d) {
            mkdir($d, 0755) || throw new RuntimeException('تعذّر إنشاء مجلد '.basename($d));
            $made[] = $d;
        }
    }

    private function rmdir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
