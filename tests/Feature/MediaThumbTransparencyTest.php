<?php

namespace Tests\Feature;

use App\Services\ImageUploader;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** صورة PNG بخلفية شفافة (ألوان محدودة) — النسخة الصغيرة تبقى شفافة (كانت تطلع سوداء)، و repairThumb يصلح القديمة */
class MediaThumbTransparencyTest extends TestCase
{
    private function palettePng(): string
    {
        $im = imagecreate(600, 600);
        imagecolortransparent($im, imagecolorallocate($im, 0, 0, 0));
        imagefilledrectangle($im, 200, 100, 400, 500, imagecolorallocate($im, 30, 80, 200));
        $f = tempnam(sys_get_temp_dir(), 'pal').'.png';
        imagepng($im, $f);

        return $f;
    }

    private function cornerAlpha(string $path): int
    {
        $im = imagecreatefromstring(file_get_contents(public_path($path)));

        return (imagecolorat($im, 2, 2) >> 24) & 0x7F;
    }

    public function test_thumb_keeps_transparency_and_old_black_thumbs_are_repaired(): void
    {
        if (! function_exists('imagecreatefromstring')) {
            $this->markTestSkipped('GD');
        }
        $u = app(ImageUploader::class);
        $r = $u->storeMedia(new UploadedFile($this->palettePng(), 'phone.png', 'image/png', null, true));
        try {
            $this->assertSame(127, $this->cornerAlpha($r['path']));
            $this->assertSame(127, $this->cornerAlpha($r['thumb_path']));
            $this->assertFalse($u->repairThumb($r['path'], $r['thumb_path']));   // سليمة: لا تُلمس

            // نسخة صغيرة قديمة سوداء
            $black = imagecreatetruecolor(400, 400);
            imagewebp($black, public_path($r['thumb_path']));
            $this->assertSame(0, $this->cornerAlpha($r['thumb_path']));
            $this->assertTrue($u->repairThumb($r['path'], $r['thumb_path']));
            $this->assertSame(127, $this->cornerAlpha($r['thumb_path']));
            $this->assertFalse($u->repairThumb($r['path'], $r['thumb_path']));
        } finally {
            $u->deleteMedia($r['path'], $r['thumb_path']);
        }
    }
}
