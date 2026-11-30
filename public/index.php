<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// مكان ملفات Laravel:
// - على السيرفر: مجلد matjari-app بجانب public_html (أكثر أماناً، لا يمكن فتحه من المتصفح)
// - أثناء التطوير: المجلد الأب
$base = is_dir(__DIR__.'/../matjari-app') ? __DIR__.'/../matjari-app' : __DIR__.'/..';

// الموقع غير مركّب بعد: افتح معالج التركيب
if (! file_exists($base.'/.env') && file_exists(__DIR__.'/install.php')) {
    header('Location: /install.php');
    exit;
}

if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
