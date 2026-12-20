<?php

namespace Tests\Feature;

use App\Mail\StoreEmail;
use App\Models\Admin;
use App\Services\Backup;
use App\Services\BackupAuto;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

class BackupAutoTest extends TestCase
{
    use RefreshDatabase;

    private array $made = [];

    protected function tearDown(): void
    {
        foreach (glob(Backup::dir().'/'.BackupAuto::PREFIX.'-*.zip') ?: [] as $f) {
            @unlink($f);
        }
        foreach ($this->made as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A '.$role, 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_settings_and_permissions(): void
    {
        // كلمة مرور قديمة (من نسخة البريد المشفّرة السابقة) تنمسح عند الحفظ ولا تظهر
        app(Settings::class)->set('backup_auto', ['password' => 'old-encrypted']);
        $this->actingAs($this->admin(), 'admin');
        $a = $this->getJson('/api/admin/backups')->assertOk()->json('auto');
        $this->assertTrue($a['enabled']);
        $this->assertSame(3, $a['hour']);
        $this->assertSame(7, $a['keep_days']);
        $this->assertSame('owner@x.com', $a['default_email']);
        $this->assertArrayNotHasKey('password', $a);

        $body = ['enabled' => true, 'hour' => 2, 'keep_days' => 7, 'email_enabled' => true];
        $this->putJson('/api/admin/backups/auto', $body + ['email' => 'bad'])->assertStatus(422);
        $r = $this->putJson('/api/admin/backups/auto', $body)->assertOk();   // بدون كلمة مرور
        $this->assertSame(2, $r->json('auto.hour'));
        $this->assertTrue($r->json('auto.email_enabled'));
        $this->assertSame('', app(Settings::class)->get('backup_auto')['password'] ?? '');

        foreach (['manager', 'staff'] as $role) {
            $this->actingAs($this->admin($role), 'admin');
            $this->putJson('/api/admin/backups/auto', $body)->assertForbidden();
            $this->postJson('/api/admin/backups/auto/run')->assertForbidden();
        }
    }

    public function test_due_follows_hour_in_kuwait(): void
    {
        $auto = app(BackupAuto::class);
        app(Settings::class)->set('backup_auto', ['hour' => 3, 'last_run' => null]);
        $this->assertTrue($auto->due());
        // آخر نسخة اليوم 3:30 صباحاً بتوقيت الكويت ← غير مستحقة حتى 3 فجر الغد
        $now = Carbon::parse('2026-12-14 10:00', BackupAuto::TZ);
        app(Settings::class)->set('backup_auto', ['last_run' => Carbon::parse('2026-12-14 03:30', BackupAuto::TZ)->toIso8601String()]);
        $this->assertFalse($auto->due($now));
        $this->assertTrue($auto->due(Carbon::parse('2026-12-15 03:05', BackupAuto::TZ)));
        $this->assertFalse($auto->due(Carbon::parse('2026-12-15 02:55', BackupAuto::TZ)));
        app(Settings::class)->set('backup_auto', ['enabled' => false, 'last_run' => null]);
        $this->assertFalse($auto->due());
    }

    public function test_run_saves_full_server_copy_and_emails_download_link(): void
    {
        Mail::fake();
        app(Settings::class)->set('mail', ['host' => 'smtp.example.com', 'from_address' => 'shop@example.com']);
        $this->actingAs($this->admin(), 'admin');
        $this->putJson('/api/admin/backups/auto', ['enabled' => true, 'hour' => 3, 'keep_days' => 7, 'email_enabled' => true, 'email' => 'me@example.com'])->assertOk();

        Mail::assertNothingSent();
        $r = $this->postJson('/api/admin/backups/auto/run')->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('ok', $r->json('auto.last_status'));
        $this->assertSame('ok', $r->json('auto.last_email'));
        $this->assertFalse(app(BackupAuto::class)->due());

        // نسخة واحدة كاملة على السيرفر وتظهر «تلقائية»
        $name = $r->json('auto.last_name');
        $this->assertStringStartsWith('matjari-auto-', $name);
        $row = collect($r->json('backups'))->firstWhere('name', $name);
        $this->assertTrue($row['auto']);
        $this->assertSame('full', $row['kind']);
        $this->assertCount(1, glob(Backup::dir().'/matjari-auto-*.zip'));
        $this->assertEmpty(glob(Backup::dir().'/matjari-data-*.zip'));

        // البريد: رابط تحميل (بدون مرفق) يفتح النسخة في لوحة التحكم
        Mail::assertSent(StoreEmail::class, function (StoreEmail $m) use ($name) {
            return $m->hasTo('me@example.com') && $m->buttonUrl === url('/dashboard').'#backups/'.rawurlencode($name)
                && get_class($m) === StoreEmail::class;   // رسالة عادية بدون مرفق
        });
        // الرابط يحمّل للمالك فقط
        $this->get('/api/admin/backups/'.$name.'/download')->assertOk();
        $this->actingAs($this->admin('manager'), 'admin');
        $this->get('/api/admin/backups/'.$name.'/download')->assertForbidden();
    }

    public function test_failure_email_when_server_copy_fails(): void
    {
        Mail::fake();
        app(Settings::class)->set('mail', ['host' => 'smtp.example.com', 'from_address' => 'shop@example.com']);
        app(Settings::class)->set('backup_auto', ['email_enabled' => true, 'email' => 'me@example.com']);
        $this->mock(Backup::class, fn ($m) => $m->shouldReceive('create')->andThrow(new \RuntimeException('disk')));
        $r = app(BackupAuto::class)->run();
        $this->assertSame('error', $r['last_status']);
        $this->assertSame('ok', $r['last_email']);   // تنبيه الفشل وصل (فحص 20 ديسمبر: كان ما يوصل شيء)
        Mail::assertSent(\App\Mail\StoreEmail::class, fn ($m) => str_contains($m->subjectLine, 'فشلت') && str_contains(implode(' ', $m->lines), 'disk') && $m->buttonText === 'فتح النسخ الاحتياطي');
    }

    public function test_data_only_copy_is_encrypted_without_images(): void
    {
        $dir = sys_get_temp_dir();
        $up = public_path('uploads/bk-auto-test.txt');
        @mkdir(dirname($up), 0755, true);
        file_put_contents($up, 'x');
        $this->made[] = $up;
        $name = app(Backup::class)->create('secret-pass-1', false, 'matjari-data', $dir);
        $this->made[] = $file = $dir.'/'.$name;
        $info = Backup::inspect($file);
        $this->assertSame('data', $info['kind']);
        $this->assertTrue($info['encrypted']);
        $this->assertSame(0, $info['files']);
        $zip = new ZipArchive;
        $zip->open($file);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $this->assertContains('database.sql', $names);
        $this->assertEmpty(array_filter($names, fn ($n) => str_starts_with($n, 'uploads/')));
        $this->assertFalse($zip->getFromName('database.sql'));   // مشفّرة: لا تُقرأ بدون كلمة مرور
        $zip->setPassword('secret-pass-1');
        $this->assertStringContainsString('CREATE TABLE', (string) $zip->getFromName('database.sql'));
        $zip->close();
    }

    public function test_prune_keeps_recent_and_manual_backups(): void
    {
        $d = Backup::dir();
        $old = $d.'/matjari-auto-2026-01-01-000000-aaaaaa.zip';
        $new = $d.'/matjari-auto-2026-12-13-000000-bbbbbb.zip';
        $manual = $d.'/matjari-backup-2026-01-01-000000-cccccc.zip';
        foreach ([$old, $new, $manual] as $f) {
            file_put_contents($f, 'x');
        }
        $this->made[] = $manual;
        touch($old, time() - 20 * 86400);
        touch($manual, time() - 20 * 86400);
        touch($new, time() - 2 * 86400);
        $this->assertSame(1, app(BackupAuto::class)->prune(7));
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($new);
        $this->assertFileExists($manual);
        // أحدث نسخة تبقى دائماً حتى لو أقدم من المدة
        touch($new, time() - 40 * 86400);
        $this->assertSame(0, app(BackupAuto::class)->prune(7));
        $this->assertFileExists($new);
    }
}
