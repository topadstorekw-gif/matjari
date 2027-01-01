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

    public function test_old_images_are_dropped_only_when_nothing_uses_them(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $trash = storage_path('app/media-trash.json');
        $was = is_file($trash) ? file_get_contents($trash) : null;
        @unlink($trash);
        $m = [];
        try {
            foreach (['free', 'product', 'setting', 'category', 'order'] as $k) {
                $m[$k] = $this->postJson('/api/admin/media', ['file' => UploadedFile::fake()->image("$k.jpg", 40, 40)])->assertCreated()->json('file');
            }
            $cat = DB::table('categories')->insertGetId(['name_ar' => 'ق', 'slug' => 'q', 'media_id' => $m['category']['id'], 'image_url' => $m['category']['url'], 'created_at' => now(), 'updated_at' => now()]);
            $pid = DB::table('products')->insertGetId(['name_ar' => 'م', 'slug' => 'm', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('product_images')->insert(['product_id' => $pid, 'url' => $m['product']['url'], 'sort_order' => 0]);
            DB::table('settings')->insert(['key' => 'x_pic', 'value' => json_encode(['img' => $m['setting']['thumb']])]);
            DB::table('app_inbox')->insert(['kind' => 'news', 'title' => 't', 'body' => 'b', 'image' => $m['order']['url'], 'created_at' => now()]);

            $ids = array_column($m, 'id');
            $r = $this->postJson('/api/admin/media/drop-old', ['ids' => $ids])->assertOk();
            $this->assertEqualsCanonicalizing([$m['free']['id'], $m['order']['id']], $r->json('deleted'));
            $this->assertEqualsCanonicalizing([$m['product']['id'], $m['setting']['id'], $m['category']['id']], DB::table('media')->pluck('id')->all());
            $this->assertSame($m['category']['id'], (int) DB::table('categories')->where('id', $cat)->value('media_id'));
            $this->assertFileExists(public_path($m['free']['url']));   // الملف يبقى 30 يوماً

            $this->travel(31)->days();
            $this->postJson('/api/admin/media/drop-old', ['ids' => [0]])->assertOk();
            $this->assertFileDoesNotExist(public_path($m['free']['url']));
            $this->assertFileDoesNotExist(public_path($m['free']['thumb']));
            $this->assertFileExists(public_path($m['order']['url']));   // مستخدم في سجل سابق

            $this->actingAs(Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]), 'admin');
            $this->postJson('/api/admin/media/drop-old', ['ids' => $ids])->assertForbidden();
        } finally {
            foreach ($m as $p) {
                app(ImageUploader::class)->deleteMedia($p['url'], $p['thumb']);
            }
            @unlink($trash);
            if ($was !== null) {
                file_put_contents($trash, $was);
            }
        }
    }
}
