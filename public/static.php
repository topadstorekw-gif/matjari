<?php

/**
 * ملفات css/js للمتجر مع رقم إصدار (?v=): تنحفظ في متصفح العميل 30 يوماً بدل ما تنطلب كل فتحة.
 * السبب: OpenLiteSpeed يتجاهل «Header set» في .htaccess، ولا يعطي text/javascript أي مدة حفظ.
 * يصل هنا من .htaccess فقط للملفات التي لها ?v=، وبدون Laravel (سريع).
 *
 * الحفظ الطويل بشرطين حتى لا ينحفظ ملف قديم برقم جديد أثناء تركيب التحديث:
 *  1) الرقم هو رقم النسخة الحالية (version.txt) أو وقت تعديل الملف نفسه.
 *  2) مرّت 10 دقائق على آخر تحديث.
 * غير ذلك: المتصفح يسأل كل مرة (304 بدون إعادة تحميل).
 */
const SETTLE = 600;

$name = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
$v = is_string($_GET['v'] ?? null) ? $_GET['v'] : '';
$file = __DIR__.'/'.$name;
if (! preg_match('#^(?:js|css)/[a-z0-9-]+\.(js|css)$#D', $name, $m) || ! is_file($file) || ($body = file_get_contents($file)) === false) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

$mtime = (int) filemtime($file);
$verFile = __DIR__.'/version.txt';
$ver = is_file($verFile) ? trim((string) file_get_contents($verFile)) : '';
$known = $v !== '' && ($v === $ver || $v === (string) $mtime);
$settled = time() - max($mtime, $ver !== '' ? (int) filemtime($verFile) : 0) > SETTLE;

ini_set('zlib.output_compression', '0');
header_remove('X-Powered-By');
header('Content-Type: '.($m[1] === 'js' ? 'text/javascript' : 'text/css').'; charset=utf-8');
header('Cache-Control: '.($known && $settled ? 'public, max-age=2592000, immutable' : 'no-cache'));
header('X-Content-Type-Options: nosniff');
header('Vary: Accept-Encoding');
$etag = 'W/"'.md5($body).'"';
header('ETag: '.$etag);
if (str_contains((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), $etag)) {
    http_response_code(304);
    exit;
}
if (function_exists('gzencode') && preg_match('/\bgzip\b(?!\s*;\s*q=0(?:\.0*)?\s*(?:,|$))/i', (string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''))) {
    $body = gzencode($body, 6);
    header('Content-Encoding: gzip');
}
header('Content-Length: '.strlen($body));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    echo $body;
}
