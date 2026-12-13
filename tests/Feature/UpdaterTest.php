<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

/** زر «حدّث المتجر»: المفتاح (مشفّر)، الفحص من GitHub، التركيب فوق الملفات مع نسخة احتياطية، والرجوع */
class UpdaterTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/upd-'.bin2hex(random_bytes(3));
        @mkdir($this->root.'/app/app', 0755, true);
        @mkdir($this->root.'/app/storage', 0755, true);
        @mkdir($this->root.'/pub/uploads', 0755, true);
        file_put_contents($this->root.'/app/app/Old.php', 'old');
        file_put_contents($this->root.'/app/app/Same.php', 'same');
        file_put_contents($this->root.'/app/.env', 'SECRET=1');
        file_put_contents($this->root.'/app/storage/keep.txt', 'mine');
        file_put_contents($this->root.'/pub/index.php', 'old-index');
        file_put_contents($this->root.'/pub/uploads/photo.jpg', 'photo');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->root));
        parent::tearDown();
    }

    private function zip(): string
    {
        $z = new ZipArchive;
        $path = $this->root.'/u.zip';
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('matjari-app/app/Old.php', 'new');
        $z->addFromString('matjari-app/app/Same.php', 'same');
        $z->addFromString('matjari-app/app/Sub/New.php', 'brand-new');
        $z->addFromString('matjari-app/.env', 'HACK');
        $z->addFromString('matjari-app/storage/keep.txt', 'overwrite?');
        $z->addFromString('public_html/index.php', 'new-index');
        $z->addFromString('public_html/install.php', 'installer');
        $z->addFromString('public_html/uploads/photo.jpg', 'x');
        $z->addFromString('public_html/version.txt', '202701010000');
        $z->close();

        return $path;
    }

    public function test_install_copies_changed_files_only_skips_protected_and_rolls_back(): void
    {
        $u = app(Updater::class);
        $r = $u->install($this->zip(), $this->root.'/app', $this->root.'/pub');
        $this->assertSame(2, $r['changed']);   // Old.php + index.php
        $this->assertSame(2, $r['created']);   // Sub/New.php + version.txt
        $this->assertSame('new', file_get_contents($this->root.'/app/app/Old.php'));
        $this->assertSame('brand-new', file_get_contents($this->root.'/app/app/Sub/New.php'));
        $this->assertSame('SECRET=1', file_get_contents($this->root.'/app/.env'));
        $this->assertSame('mine', file_get_contents($this->root.'/app/storage/keep.txt'));
        $this->assertSame('photo', file_get_contents($this->root.'/pub/uploads/photo.jpg'));
        $this->assertFileDoesNotExist($this->root.'/pub/install.php');
        $this->assertFileDoesNotExist($this->root.'/u.zip');

        $this->assertTrue($u->rollback());
        $this->assertSame('old', file_get_contents($this->root.'/app/app/Old.php'));
        $this->assertSame('old-index', file_get_contents($this->root.'/pub/index.php'));
        $this->assertFileDoesNotExist($this->root.'/app/app/Sub/New.php');
        $this->assertDirectoryDoesNotExist($this->root.'/app/app/Sub');
        exec('rm -rf '.escapeshellarg(Updater::dir()));
    }

    public function test_token_encrypted_owner_only_and_check(): void
    {
        Http::fake([
            'api.github.com/repos/*/releases/tags/store-latest' => Http::response(['body' => '209901010000', 'published_at' => '2099-01-01T00:00:00Z',
                'assets' => [['name' => 'matjari.zip', 'url' => 'https://api.github.com/a/1'], ['name' => 'notes.json', 'url' => 'https://api.github.com/a/2']]]),
            'api.github.com/a/2' => Http::response([['id' => 'brand-new-entry', 'title' => 'ميزة جديدة', 'date' => '2099-01-01']]),
        ]);
        $this->actingAs(Admin::create(['name' => 'M', 'email' => 'm@x.com', 'password' => bcrypt('x12345678'), 'role' => 'manager', 'is_active' => true]), 'admin');
        $this->getJson('/api/admin/updater')->assertForbidden();
        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->getJson('/api/admin/updater')->assertOk()->assertJsonPath('token_set', false)->assertJsonPath('supported', false);
        $this->putJson('/api/admin/updater/token', ['token' => 'bad token!'])->assertStatus(422);
        $this->putJson('/api/admin/updater/token', ['token' => 'github_pat_ABC123'])->assertOk()->assertJsonPath('check.available', true)
            ->assertJsonPath('check.new.0.title', 'ميزة جديدة');
        $raw = \Illuminate\Support\Facades\DB::table('settings')->where('key', 'updater')->value('value');
        $this->assertStringNotContainsString('github_pat_ABC123', $raw);
        $this->getJson('/api/admin/updater/check')->assertOk()->assertJsonPath('latest', '209901010000');
        // على جهاز التطوير الزر لا يكتب فوق الملفات
        $this->postJson('/api/admin/updater/install')->assertStatus(422);
    }
}
