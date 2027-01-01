<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\ImageUploader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «تبييض وقص»: النسخة الجديدة (copy_of) تأخذ مجلد الأصلية ونصوصها، والأصلية لا تتغير */
class MediaCleanCopyTest extends TestCase
{
    use RefreshDatabase;

    public function test_copy_keeps_folder_and_texts_and_leaves_the_original(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $folder = DB::table('media_folders')->insertGetId(['name' => 'يونيك', 'parent_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $up = fn (array $more) => $this->postJson('/api/admin/media', ['file' => UploadedFile::fake()->image('uniq.jpg', 60, 60)] + $more)->assertCreated()->json('file');
        $paths = [];
        try {
            $a = $paths[] = $up(['folder_id' => $folder]);
            DB::table('media')->where('id', $a['id'])->update(['alt' => 'مسكة', 'title' => 'عنوان', 'description' => 'وصف']);
            $before = (array) DB::table('media')->find($a['id']);

            $b = $paths[] = $up(['copy_of' => $a['id']]);
            $this->assertSame([$folder, 'مسكة', 'عنوان', 'وصف'], [$b['folder_id'], $b['alt'], $b['title'], $b['description']]);
            $this->assertNotSame($a['url'], $b['url']);
            $this->assertSame($before, (array) DB::table('media')->find($a['id']));
            $this->assertFileExists(public_path($a['url']));

            // أصلية محذوفة أو رفع عادي: مثل قبل
            $c = $paths[] = $up(['copy_of' => 999999]);
            $this->assertSame([null, 'uniq', null], [$c['folder_id'], $c['alt'], $c['title']]);
        } finally {
            foreach ($paths as $p) {
                app(ImageUploader::class)->deleteMedia($p['url'], $p['thumb']);
            }
        }
    }
}
