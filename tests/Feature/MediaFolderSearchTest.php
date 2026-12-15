<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** البحث في مكتبة الصور يشمل أسماء المجلدات في كل المستويات (GET admin/media?q=) */
class MediaFolderSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_folders_by_name(): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $now = now();
        $top = DB::table('media_folders')->insertGetId(['name' => 'ايفون', 'parent_id' => null, 'created_at' => $now, 'updated_at' => $now]);
        $sub = DB::table('media_folders')->insertGetId(['name' => 'ايفون 16 برو', 'parent_id' => $top, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('media_folders')->insert(['name' => 'سامسونج', 'parent_id' => null, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('media_folders')->insert(['name' => '100%', 'parent_id' => null, 'created_at' => $now, 'updated_at' => $now]);

        $r = $this->getJson('/api/admin/media?q='.urlencode('16 برو'))->assertOk();
        $this->assertSame([$sub], array_column($r->json('folders'), 'id'));
        $this->assertSame(['ايفون'], $r->json('folders.0.path'));

        $r = $this->getJson('/api/admin/media?q='.urlencode('ايفون'))->assertOk();
        $this->assertEqualsCanonicalizing([$top, $sub], array_column($r->json('folders'), 'id'));
        $this->assertSame([], collect($r->json('folders'))->firstWhere('id', $top)['path']);

        // % لا يطابق كل شيء
        $this->assertSame(['100%'], array_column($this->getJson('/api/admin/media?q='.urlencode('%'))->json('folders'), 'name'));

        // بدون بحث: مجلدات المستوى الحالي فقط وبدون path
        $r = $this->getJson('/api/admin/media')->assertOk();
        $this->assertCount(3, $r->json('folders'));
        $this->assertArrayNotHasKey('path', $r->json('folders.0'));
    }
}
