<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/** static.php: ملفات المتجر تنحفظ في المتصفح 30 يوماً برقم النسخة الحالية فقط، ولا ينحفظ ملف قديم وقت التحديث */
class StaticFilesTest extends TestCase
{
    private string $dir;

    private ?Process $srv = null;

    private int $port;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/mj-static-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/js', 0777, true);
        copy(public_path('static.php'), $this->dir.'/static.php');
        file_put_contents($this->dir.'/js/main.js', str_repeat('var a=1;', 200));
        file_put_contents($this->dir.'/version.txt', "202612280000\n");
        file_put_contents($this->dir.'/secret.txt', 'x');
        $this->age(3600);
        $s = stream_socket_server('tcp://127.0.0.1:0');
        $this->port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
        fclose($s);
        $this->srv = new Process([PHP_BINARY, '-S', '127.0.0.1:'.$this->port, '-t', $this->dir]);
        $this->srv->start();
        for ($i = 0; $i < 60 && ! @fsockopen('127.0.0.1', $this->port); $i++) {
            usleep(50000);
        }
    }

    protected function tearDown(): void
    {
        $this->srv?->stop(1);
        foreach (['js/main.js', 'static.php', 'version.txt', 'secret.txt'] as $f) {
            @unlink($this->dir.'/'.$f);
        }
        @rmdir($this->dir.'/js');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function age(int $sec): void
    {
        touch($this->dir.'/js/main.js', time() - $sec);
        touch($this->dir.'/version.txt', time() - $sec);
    }

    /** [الحالة، الترويسات، المحتوى] */
    private function fetch(string $q, string $head = ''): array
    {
        $body = file_get_contents('http://127.0.0.1:'.$this->port.'/static.php?'.$q, false, stream_context_create(['http' => ['ignore_errors' => true, 'header' => $head]]));

        return [(int) explode(' ', $http_response_header[0])[1], strtolower(implode("\n", $http_response_header)), $body];
    }

    public function test_long_cache_only_for_current_settled_version(): void
    {
        $js = file_get_contents($this->dir.'/js/main.js');
        [$c, $h, $b] = $this->fetch('f=js/main.js&v=202612280000');
        $this->assertSame([200, $js], [$c, $b]);
        $this->assertStringContainsString('max-age=2592000, immutable', $h);
        $this->assertStringContainsString('content-type: text/javascript', $h);
        $this->assertStringContainsString('max-age=2592000', $this->fetch('f=js/main.js&v='.filemtime($this->dir.'/js/main.js'))[1]);

        [, $h, $b] = $this->fetch('f=js/main.js&v=202612280000', 'Accept-Encoding: gzip');
        $this->assertStringContainsString('content-encoding: gzip', $h);
        $this->assertSame($js, gzdecode($b));

        // رقم جديد لم يكتمل تركيبه، أو تحديث قبل دقيقة: لا حفظ
        foreach (['f=js/main.js&v=202612290000', 'f=js/main.js'] as $q) {
            [$c, $h] = $this->fetch($q);
            $this->assertSame(200, $c);
            $this->assertStringContainsString('cache-control: no-cache', $h);
        }
        $this->age(60);
        [, $h] = $this->fetch('f=js/main.js&v=202612280000');
        $this->assertStringContainsString('cache-control: no-cache', $h);
        preg_match('/etag: (\S+)/i', $h, $m);
        $this->assertSame(304, $this->fetch('f=js/main.js&v=202612280000', 'If-None-Match: '.str_replace('w/', 'W/', $m[1]))[0]);
    }

    public function test_only_store_css_and_js_files(): void
    {
        foreach (['f=secret.txt', 'f=js/../secret.txt', 'f=../static.php', 'f=static.php', 'f=js/none.js', 'f=', 'f[]=js/main.js', 'f=js/main.js%00.js', 'f=js/main.js%0A', ''] as $q) {
            [$c, $h, $b] = $this->fetch($q.'&v=202612280000');
            $this->assertSame([404, ''], [$c, $b], $q);
            $this->assertStringContainsString('no-store', $h, $q);
        }
        $ht = file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('RewriteCond %{QUERY_STRING} ^v=[0-9]+$', $ht);
        $this->assertStringContainsString('static.php?f=$1 [QSA,L]', $ht);
        $this->assertLessThan(strpos($ht, 'RewriteRule ^ index.php [L]'), strpos($ht, 'static.php?f='));
    }
}
