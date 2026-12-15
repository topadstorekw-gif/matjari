<?php
/**
 * معالج تركيب متجري
 * يفحص السيرفر، ينشئ ملف الإعدادات، ينشئ الجداول والمدير الأول، ثم يحذف نفسه.
 * يعمل مرة واحدة فقط: بعد التركيب يرفض التشغيل مرة أخرى.
 */

declare(strict_types=1);

const MIN_PHP = '8.3.0';
$base = is_dir(__DIR__.'/../matjari-app') ? realpath(__DIR__.'/../matjari-app') : realpath(__DIR__.'/..');
$envFile = $base.'/.env';
$lockFile = $base.'/storage/installed.lock';

session_start();
if (empty($_SESSION['install_token'])) {
    $_SESSION['install_token'] = bin2hex(random_bytes(16));
}

function h(?string $v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function envValue(string $v): string
{
    // كل القيم بين علامتي تنصيص، مع حماية الرموز الخاصة في كلمات المرور
    return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $v).'"';
}

$isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$siteUrl = ($isHttps ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'localhost');

// ===== فحص السيرفر =====
$checks = [
    ['PHP '.MIN_PHP.' أو أحدث (الموجود '.PHP_VERSION.')', version_compare(PHP_VERSION, MIN_PHP, '>=')],
];
foreach (['pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'fileinfo', 'curl'] as $ext) {
    $checks[] = ["إضافة PHP: {$ext}", extension_loaded($ext)];
}
$checks[] = [
    function_exists('putenv')
        ? 'دالة putenv مفعّلة'
        : 'دالة putenv معطّلة. احذفها من disable_functions في الملف: '.(php_ini_loaded_file() ?: 'php.ini').' ثم أعد تشغيل السيرفر',
    function_exists('putenv'),
];
$checks[] = ['ملفات Laravel موجودة (vendor)', is_file($base.'/vendor/autoload.php')];
$checks[] = ['صلاحية الكتابة على مجلد الموقع (لإنشاء .env)', is_writable($base)];
$checks[] = ['صلاحية الكتابة على storage', is_writable($base.'/storage')];
$checks[] = ['صلاحية الكتابة على bootstrap/cache', is_writable($base.'/bootstrap/cache')];
// مجلد صور الأقسام والمنتجات المرفوعة من لوحة التحكم
$uploads = __DIR__.'/uploads';
if (! is_dir($uploads)) {
    @mkdir($uploads, 0755, true);
}
$checks[] = ['صلاحية الكتابة على public_html/uploads (صور الأقسام والمنتجات)', is_dir($uploads) && is_writable($uploads)];
$allOk = ! in_array(false, array_column($checks, 1), true);

$installed = is_file($lockFile) || is_file($envFile);
$errors = [];
$done = false;
$selfDeleted = false;
$old = $_POST + [
    'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_pass' => '',
    'admin_name' => 'مدير المتجر', 'admin_username' => 'admin', 'admin_email' => '', 'admin_password' => 'admin',
];
// استعادة من نسخة احتياطية (نقل المتجر من سيرفر آخر)
$mode = ($_POST['mode'] ?? 'fresh') === 'restore' ? 'restore' : 'fresh';
$backupDir = $base.'/storage/app/backups';
$serverBackups = array_map('basename', glob($backupDir.'/*.zip') ?: []);
rsort($serverBackups);
$restored = null;

// ===== التركيب =====
if (! $installed && $allOk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (! hash_equals($_SESSION['install_token'], (string) ($_POST['token'] ?? ''))) {
        $errors[] = 'انتهت صلاحية الصفحة. حدّثها وحاول مرة أخرى.';
    }
    $required = ['db_host' => 'خادم قاعدة البيانات', 'db_name' => 'اسم قاعدة البيانات', 'db_user' => 'مستخدم قاعدة البيانات'];
    if ($mode === 'fresh') {
        $required += ['admin_name' => 'اسم المدير', 'admin_username' => 'اسم المستخدم', 'admin_password' => 'كلمة مرور المدير'];
    }
    foreach ($required as $k => $label) {
        if (trim((string) $old[$k]) === '') {
            $errors[] = "اكتب {$label}.";
        }
    }
    if ($mode === 'fresh' && ! filter_var($old['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'اكتب بريداً إلكترونياً صحيحاً للمدير.';
    }

    // ملف النسخة: مرفوع من الجهاز، أو موجود في مجلد النسخ على السيرفر
    $backupPath = null;
    $backupKey = null;
    if ($mode === 'restore' && ! $errors) {
        if (! class_exists('ZipArchive')) {
            $errors[] = 'إضافة PHP «zip» غير مثبتة. ثبّتها من App Store ← PHP-8.3 ← Setting ← Install extensions.';
        } elseif (! empty($_FILES['backup']['name'])) {
            if (($_FILES['backup']['error'] ?? 1) !== UPLOAD_ERR_OK) {
                $errors[] = 'تعذّر رفع ملف النسخة. غالباً حجمه أكبر من حد الرفع في السيرفر ('.ini_get('upload_max_filesize').'). ارفعه بمدير الملفات إلى المجلد matjari-app/storage/app/backups ثم اختره من القائمة.';
            } else {
                @mkdir($backupDir, 0750, true);
                $backupPath = $backupDir.'/restore-'.date('Y-m-d-His').'.zip';
                if (! move_uploaded_file($_FILES['backup']['tmp_name'], $backupPath)) {
                    $errors[] = 'تعذّر حفظ ملف النسخة على السيرفر.';
                    $backupPath = null;
                }
            }
        } elseif (in_array($_POST['backup_name'] ?? '', $serverBackups, true)) {
            $backupPath = $backupDir.'/'.$_POST['backup_name'];
        } else {
            $errors[] = 'اختر ملف النسخة الاحتياطية.';
        }
        if ($backupPath && ! $errors) {
            $zip = new ZipArchive;
            $info = $zip->open($backupPath) === true ? json_decode((string) $zip->getFromName('info.json'), true) : null;
            if (($info['app'] ?? '') !== 'matjari') {
                $errors[] = 'هذا الملف ليس نسخة احتياطية من متجري.';
            } else {
                if (($_POST['backup_password'] ?? '') !== '') {
                    $zip->setPassword((string) $_POST['backup_password']);
                }
                $secrets = json_decode((string) $zip->getFromName('secrets.json'), true);
                $backupKey = $secrets['app_key'] ?? null;
                if ($backupKey && ! preg_match('#^base64:[A-Za-z0-9+/]{43}=$#', (string) $backupKey)) {
                    $backupKey = null;   // مفتاح غير صالح: لا يُكتب في .env
                    $errors[] = 'مفتاح التشفير في النسخة غير صالح.';
                } elseif (! $backupKey) {
                    $errors[] = ! empty($info['encrypted']) ? 'كلمة مرور النسخة غير صحيحة.' : 'ملف النسخة تالف.';
                }
            }
            $zip->close();
        }
    }

    // تجربة الاتصال بقاعدة البيانات
    if (! $errors) {
        try {
            $pdo = new PDO(
                "mysql:host={$old['db_host']};port=".(int) $old['db_port'].";dbname={$old['db_name']};charset=utf8mb4",
                $old['db_user'], $old['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
            );
            if ($pdo->query('SHOW TABLES')->fetchColumn() !== false) {
                $errors[] = 'قاعدة البيانات ليست فارغة. أنشئ قاعدة بيانات جديدة فارغة.';
            }
        } catch (Throwable $e) {
            $errors[] = 'تعذّر الاتصال بقاعدة البيانات. تأكد من الاسم والمستخدم وكلمة المرور. ('.$e->getMessage().')';
        }
    }

    if (! $errors) {
        $env = implode("\n", [
            '# أُنشئ بواسطة معالج التركيب - لا تشارك هذا الملف مع أحد',
            'APP_NAME=Matjari',
            'APP_ENV=production',
            'APP_KEY='.($backupKey ?: 'base64:'.base64_encode(random_bytes(32))),
            'APP_DEBUG=false',
            'APP_URL='.$siteUrl,
            'APP_LOCALE=ar',
            'APP_FALLBACK_LOCALE=ar',
            '',
            'LOG_CHANNEL=daily',
            'LOG_LEVEL=info',
            '',
            'DB_CONNECTION=mysql',
            'DB_HOST='.envValue($old['db_host']),
            'DB_PORT='.(int) $old['db_port'],
            'DB_DATABASE='.envValue($old['db_name']),
            'DB_USERNAME='.envValue($old['db_user']),
            'DB_PASSWORD='.envValue($old['db_pass']),
            '',
            'SESSION_DRIVER=database',
            'SESSION_LIFETIME=720',
            'SESSION_ENCRYPT=true',
            'SESSION_SECURE_COOKIE='.($isHttps ? 'true' : 'false'),
            'SESSION_SAME_SITE=lax',
            '',
            'CACHE_STORE=database',
            'QUEUE_CONNECTION=database',
            '',
        ]);

        if (file_put_contents($envFile, $env) === false) {
            $errors[] = 'تعذّر إنشاء ملف الإعدادات .env. تأكد من صلاحية الكتابة.';
        } else {
            @chmod($envFile, 0600);
            try {
                require $base.'/vendor/autoload.php';
                $app = require $base.'/bootstrap/app.php';
                $app->usePublicPath(__DIR__);   // مجلد public_html (الصور المرفوعة)
                $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
                $kernel->bootstrap();
                if ($mode === 'restore') {
                    // استعادة: قاعدة البيانات والصور من النسخة، ثم تحديثات قاعدة البيانات
                    $restored = $app->make(App\Services\Backup::class)->restore($backupPath, (string) ($_POST['backup_password'] ?? ''));
                    file_put_contents($lockFile, date('c'));
                    $done = true;
                    $selfDeleted = @unlink(__FILE__);
                    goto finished;
                }
                config(['install.admin' => [
                    'name' => trim($old['admin_name']),
                    'username' => trim($old['admin_username']),
                    'email' => trim($old['admin_email']),
                    'password' => $old['admin_password'],
                ]]);
                if ($kernel->call('migrate', ['--force' => true]) !== 0) {
                    throw new RuntimeException(trim($kernel->output()));
                }
                if ($kernel->call('db:seed', ['--force' => true]) !== 0) {
                    throw new RuntimeException(trim($kernel->output()));
                }
                file_put_contents($lockFile, date('c'));
                $done = true;
                $selfDeleted = @unlink(__FILE__);
            } catch (Throwable $e) {
                @unlink($envFile);   // نحذف الإعدادات حتى تستطيع المحاولة مرة أخرى
                // نفرّغ قاعدة البيانات حتى تقبل المحاولة التالية
                try {
                    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
                    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
                        $pdo->exec('DROP TABLE IF EXISTS `'.str_replace('`', '``', $t).'`');
                    }
                } catch (Throwable) {
                }
                $errors[] = ($mode === 'restore' ? 'حدث خطأ أثناء الاستعادة: ' : 'حدث خطأ أثناء إنشاء الجداول: ').$e->getMessage();
            }
            finished:
        }
    }
}

// موقع مركّب من قبل: نحاول حذف المعالج
if ($installed && ! $done) {
    $selfDeleted = @unlink(__FILE__);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>تركيب متجري</title>
<style>
  :root { --bg: #eaeded; --card: #fff; --fg: #0f1111; --mut: #565959; --line: #d5d9d9; --navy: #131921; --org: #ff9900;
          --btn: #ffd814; --ok: #067d62; --okbg: #e3f5ef; --err: #b12704; --errbg: #fde8e2; }
  * { box-sizing: border-box; }
  body { margin: 0; background: var(--bg); color: var(--fg); font: 15px/1.6 system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; }
  header { background: var(--navy); color: #fff; padding: 18px 16px; }
  header .in { max-width: 680px; margin: 0 auto; display: flex; align-items: center; gap: 12px; font-weight: 800; font-size: 20px; }
  .mk { width: 38px; height: 38px; border-radius: 9px; background: var(--org); color: var(--navy); display: grid; place-items: center; font-weight: 900; }
  main { max-width: 680px; margin: 24px auto 48px; padding: 0 16px; display: grid; gap: 16px; }
  .card { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 22px; }
  h1 { font-size: 22px; margin: 0 0 4px; } h2 { font-size: 17px; margin: 0 0 12px; }
  .sub { color: var(--mut); margin: 0; }
  .checks { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
  .checks li { display: flex; gap: 10px; align-items: center; font-size: 14px; }
  .checks i { width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center; font-style: normal; font-weight: 800; font-size: 12px; flex: none; }
  .y i { background: var(--okbg); color: var(--ok); } .n i { background: var(--errbg); color: var(--err); } .n { color: var(--err); font-weight: 600; }
  .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .full { grid-column: 1 / -1; }
  label { display: block; font-weight: 700; font-size: 13px; margin-bottom: 5px; }
  input { width: 100%; height: 44px; border: 1px solid #a6a6a6; border-radius: 8px; padding: 0 12px; font: inherit; font-size: 16px; }
  input:focus { outline: 0; border-color: #e77600; box-shadow: 0 0 0 3px rgba(231,118,0,.25); }
  .ltr { direction: ltr; text-align: left; }
  .hint { color: var(--mut); font-size: 12px; margin-top: 4px; }
  .btn { display: inline-flex; align-items: center; justify-content: center; height: 46px; padding: 0 24px; border-radius: 23px;
         border: 1px solid #fcd200; background: var(--btn); color: var(--fg); font: inherit; font-weight: 700; cursor: pointer; text-decoration: none; }
  .btn:hover { background: #f7ca00; }
  .msg { border-radius: 8px; padding: 12px 14px; font-size: 14px; }
  .msg.err { background: var(--errbg); color: var(--err); border: 1px solid #f3b8a8; }
  .msg.ok { background: var(--okbg); color: var(--ok); border: 1px solid #a8d5b9; }
  .msg ul { margin: 0; padding-inline-start: 18px; }
  .warn { background: #fff1db; color: #7a4100; border: 1px solid #f5d199; }
  .actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 16px; }
  .modes { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 20px; }
  .mode { display: flex; gap: 10px; align-items: flex-start; padding: 12px; border: 1px solid var(--line); border-radius: 10px; cursor: pointer; margin: 0; }
  .mode:has(input:checked) { border-color: #e77600; background: #fff8ef; }
  .mode input { width: 18px; height: 18px; margin-top: 2px; accent-color: #e77600; flex: none; }
  .mode b { display: block; font-size: 15px; } .mode small { display: block; color: var(--mut); font-weight: 400; font-size: 12.5px; }
  [hidden] { display: none !important; }
  @media (max-width: 560px) { .modes { grid-template-columns: 1fr; } }
  @media (max-width: 560px) { .grid { grid-template-columns: 1fr; } .card { padding: 16px; } }
</style>
</head>
<body>
<header><div class="in"><span class="mk">م</span>تركيب متجري</div></header>
<main>

<?php if ($done): ?>
  <div class="card">
  <?php if ($restored): ?>
    <h1>تمت استعادة المتجر بنجاح ✓</h1>
    <p class="sub">نُقلت كل البيانات من النسخة الاحتياطية<?= ! empty($restored['info']['store']) ? ' ('.h($restored['info']['store']).')' : '' ?>: <?= (int) ($restored['info']['rows'] ?? 0) ?> صف و<?= (int) $restored['files'] ?> صورة.</p>
    <div class="msg ok" style="margin-top:14px">ادخل لوحة التحكم بنفس اسم المستخدم وكلمة المرور اللذين كانا في المتجر القديم.</div>
    <div class="msg warn" style="margin-top:10px">بعد الدخول: فعّل إشعارات الجوال من جديد على أجهزتك، وتأكد من إعدادات البريد (SMTP) إذا تغيّر الدومين.</div>
    <?php if (! $selfDeleted): ?><div class="msg warn" style="margin-top:10px">⚠ احذف الملف <b>install.php</b> من مجلد public_html الآن من قسم Files.</div><?php endif; ?>
    <div class="actions"><a class="btn" href="/admin">دخول لوحة التحكم</a><a class="btn" style="background:#fff;border-color:var(--line)" href="/">عرض المتجر</a></div>
  <?php else: ?>
    <h1>تم التركيب بنجاح ✓</h1>
    <p class="sub">أُنشئت قاعدة البيانات والمدير الأول. تستطيع الآن الدخول إلى لوحة التحكم.</p>
    <div class="msg ok" style="margin-top:14px">اسم المستخدم: <b class="ltr"><?= h($old['admin_username']) ?></b></div>
    <?php if (! $selfDeleted): ?>
      <div class="msg warn" style="margin-top:10px">⚠ احذف الملف <b>install.php</b> من مجلد public_html الآن من قسم Files.</div>
    <?php endif; ?>
    <?php if (strlen($old['admin_password']) < 10): ?>
      <div class="msg warn" style="margin-top:10px">⚠ كلمة مرور المدير ضعيفة. مناسبة للتجربة فقط، غيّرها قبل فتح المتجر للعملاء.</div>
    <?php endif; ?>
    <div class="actions"><a class="btn" href="/admin">دخول لوحة التحكم</a><a class="btn" style="background:#fff;border-color:var(--line)" href="/">عرض المتجر</a></div>
  <?php endif; ?>
  </div>

<?php elseif ($installed): ?>
  <div class="card">
    <h1>المتجر مركّب بالفعل</h1>
    <p class="sub">لا يمكن تشغيل معالج التركيب مرة أخرى حمايةً لبياناتك.</p>
    <?php if (! $selfDeleted): ?><div class="msg warn" style="margin-top:12px">⚠ احذف الملف <b>install.php</b> من مجلد public_html.</div><?php endif; ?>
    <div class="actions"><a class="btn" href="/admin">دخول لوحة التحكم</a></div>
  </div>

<?php else: ?>
  <div class="card">
    <h1>مرحباً بك</h1>
    <p class="sub">ثلاث خطوات: نفحص السيرفر، تكتب بيانات قاعدة البيانات والمدير، ثم نركّب المتجر.</p>
  </div>

  <div class="card">
    <h2>1) فحص السيرفر</h2>
    <ul class="checks">
      <?php foreach ($checks as [$label, $ok]): ?>
        <li class="<?= $ok ? 'y' : 'n' ?>"><i><?= $ok ? '✓' : '✕' ?></i><?= h($label) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if (! $allOk): ?>
      <div class="msg err" style="margin-top:14px">
        أصلح البنود المعلّمة بـ ✕ ثم حدّث الصفحة:
        <ul style="margin:8px 0 0">
          <li><b>إصدار PHP:</b> في aaPanel افتح <b>Website</b> ← اضغط على الموقع ← <b>PHP version</b> ← اختر 8.3.</li>
          <li><b>إضافة PHP ناقصة:</b> <b>App Store ← PHP-8.3 ← Setting ← Install extensions</b> ← ثبّت الإضافة.</li>
          <li><b>putenv:</b> <b>App Store ← PHP-8.3 ← Setting ← Disabled functions</b> ← احذف <b>putenv</b>.</li>
          <li><b>صلاحية الكتابة:</b> في <b>Files</b> اضغط على مجلد الموقع ← <b>Permission</b> ← المالك <b>www</b> والصلاحية 755 مع تطبيقها على المجلدات الداخلية.</li>
        </ul>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($allOk): ?>
  <form class="card" method="post" autocomplete="off" enctype="multipart/form-data">
    <input type="hidden" name="token" value="<?= h($_SESSION['install_token']) ?>">
    <div class="modes" role="radiogroup" aria-label="طريقة التركيب">
      <label class="mode"><input type="radio" name="mode" value="fresh"<?= $mode === 'fresh' ? ' checked' : '' ?>><span><b>تركيب جديد</b><small>متجر جديد فارغ ببيانات تجريبية</small></span></label>
      <label class="mode"><input type="radio" name="mode" value="restore"<?= $mode === 'restore' ? ' checked' : '' ?>><span><b>استعادة من نسخة احتياطية</b><small>نقل متجرك من سيرفر أو دومين آخر بكل بياناته</small></span></label>
    </div>
    <?php if ($errors): ?>
      <div class="msg err" style="margin-bottom:16px"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <h2>2) قاعدة البيانات</h2>
    <p class="sub" style="margin:-6px 0 14px;font-size:13px">أنشئها من aaPanel: <b>Databases ← Add database</b>، ثم انسخ الاسم والمستخدم وكلمة المرور هنا.</p>
    <div class="grid">
      <div><label for="db_name">اسم قاعدة البيانات</label><input class="ltr" id="db_name" name="db_name" value="<?= h($old['db_name']) ?>" required></div>
      <div><label for="db_user">مستخدم قاعدة البيانات</label><input class="ltr" id="db_user" name="db_user" value="<?= h($old['db_user']) ?>" required></div>
      <div class="full"><label for="db_pass">كلمة مرور قاعدة البيانات</label><input class="ltr" type="password" id="db_pass" name="db_pass" value="<?= h($old['db_pass']) ?>"></div>
      <div><label for="db_host">الخادم</label><input class="ltr" id="db_host" name="db_host" value="<?= h($old['db_host']) ?>"><div class="hint">اتركه localhost</div></div>
      <div><label for="db_port">المنفذ</label><input class="ltr" id="db_port" name="db_port" value="<?= h($old['db_port']) ?>"><div class="hint">اتركه 3306</div></div>
    </div>

    <div id="restoreBox"<?= $mode === 'restore' ? '' : ' hidden' ?>>
      <h2 style="margin-top:22px">3) ملف النسخة الاحتياطية</h2>
      <p class="sub" style="margin:-6px 0 14px;font-size:13px">أنشئ النسخة من المتجر القديم: <b>لوحة التحكم ← النسخ الاحتياطي</b> ثم نزّلها.</p>
      <div class="grid">
        <div class="full"><label for="backup">رفع ملف النسخة (ZIP)</label><input type="file" id="backup" name="backup" accept=".zip,application/zip" style="padding:9px 12px;height:auto">
          <div class="hint">الحد الأقصى للرفع في هذا السيرفر: <?= h((string) ini_get('upload_max_filesize')) ?>. للملفات الأكبر: ارفعها بمدير الملفات إلى <b class="ltr">matjari-app/storage/app/backups</b> ثم حدّث الصفحة واخترها بالأسفل.</div></div>
        <?php $serverBackups = array_map('basename', glob($backupDir.'/*.zip') ?: []); rsort($serverBackups); ?>
        <?php if ($serverBackups): ?>
        <div class="full"><label for="backup_name">أو اختر نسخة موجودة على السيرفر</label>
          <select id="backup_name" name="backup_name" class="ltr" style="width:100%;height:44px;border:1px solid #a6a6a6;border-radius:8px;padding:0 10px;font:inherit">
            <option value="">—</option>
            <?php foreach ($serverBackups as $b): ?><option value="<?= h($b) ?>"<?= ($_POST['backup_name'] ?? '') === $b ? ' selected' : '' ?>><?= h($b) ?></option><?php endforeach; ?>
          </select></div>
        <?php endif; ?>
        <div class="full"><label for="backup_password">كلمة مرور النسخة <span style="font-weight:400;color:var(--mut)">(إذا وضعت لها كلمة مرور)</span></label><input class="ltr" type="password" id="backup_password" name="backup_password"></div>
      </div>
    </div>

    <div id="adminBox"<?= $mode === 'restore' ? ' hidden' : '' ?>>
    <h2 style="margin-top:22px">3) حساب المدير</h2>
    <div class="grid">
      <div><label for="admin_name">الاسم</label><input id="admin_name" name="admin_name" value="<?= h($old['admin_name']) ?>" required></div>
      <div><label for="admin_email">البريد الإلكتروني</label><input class="ltr" type="email" id="admin_email" name="admin_email" value="<?= h($old['admin_email']) ?>" placeholder="you@example.com" required></div>
      <div><label for="admin_username">اسم المستخدم</label><input class="ltr" id="admin_username" name="admin_username" value="<?= h($old['admin_username']) ?>" required></div>
      <div><label for="admin_password">كلمة المرور</label><input class="ltr" id="admin_password" name="admin_password" value="<?= h($old['admin_password']) ?>" required><div class="hint">للتجربة: admin. غيّرها قبل فتح المتجر للعملاء</div></div>
    </div>

    </div>

    <div class="actions"><button class="btn" type="submit" id="goBtn"><?= $mode === 'restore' ? 'استعادة المتجر' : 'تركيب المتجر' ?></button></div>
  </form>
  <script>
    // التبديل بين التركيب الجديد والاستعادة
    document.querySelectorAll('input[name=mode]').forEach(function (r) {
      r.addEventListener('change', function () {
        var rest = document.querySelector('input[name=mode]:checked').value === 'restore';
        document.getElementById('restoreBox').hidden = !rest;
        document.getElementById('adminBox').hidden = rest;
        document.querySelectorAll('#adminBox input').forEach(function (i) { i.required = !rest; });
        document.getElementById('goBtn').textContent = rest ? 'استعادة المتجر' : 'تركيب المتجر';
      });
    });
    document.querySelector('form').addEventListener('submit', function () { var b = document.getElementById('goBtn'); b.disabled = true; b.textContent = 'جارٍ العمل… لا تغلق الصفحة'; });
  </script>
  <?php endif; ?>
<?php endif; ?>

</main>
</body>
</html>
