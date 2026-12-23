<?php

namespace Tests\Feature;

use App\Http\Controllers\Systempos\PurchaseFileController;
use App\Mail\StoreEmail;
use App\Models\Admin;
use App\Services\Backup;
use App\Services\BackupAuto;
use App\Services\BackupR2;
use App\Services\R2;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

class BackupR2Test extends TestCase
{
    use RefreshDatabase;

    private const HOST = '0123456789abcdef0123456789abcdef.r2.cloudflarestorage.com';

    private array $made = [];

    protected function tearDown(): void
    {
        foreach (array_merge($this->made, glob(Backup::dir().'/'.BackupAuto::PREFIX.'-*.zip') ?: [], glob(storage_path('app/backup-upload').'/*') ?: []) as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A '.$role, 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function body(array $o = []): array
    {
        return $o + ['enabled' => true, 'endpoint' => 'https://'.self::HOST.'/my-backups', 'bucket' => 'my-backups', 'access_key' => 'AKEY0123456789ABCDEF',
            'secret' => 'super-secret', 'password' => 'zip-pass-123', 'password_confirmation' => 'zip-pass-123', 'keep_days' => 7];
    }

    /** R2 وهمي في الذاكرة. $locked: أسماء مقفلة لا تُحذف */
    private function fakeR2(array &$store, array $locked = []): void
    {
        Http::fake(function ($req) use (&$store, $locked) {
            $u = parse_url($req->url());
            $this->assertSame(self::HOST, $u['host']);
            $this->assertStringContainsString('Credential=AKEY0123456789ABCDEF/', $req->header('Authorization')[0]);
            $name = ltrim(substr($u['path'], strlen('/my-backups')), '/');
            parse_str($u['query'] ?? '', $q);
            if ($req->method() === 'PUT') {
                $store[$name] = ['body' => $req->body(), 'at' => time()];
            } elseif ($req->method() === 'HEAD') {
                return Http::response('', 200, ['Content-Length' => strlen($store[$name]['body'])]);
            } elseif ($req->method() === 'DELETE') {
                if (in_array($name, $locked, true)) {
                    return Http::response('<Error><Code>ObjectLockedByBucketPolicy</Code></Error>', 409);
                }
                unset($store[$name]);
            } else {
                $xml = '';
                foreach ($store as $k => $o) {
                    $xml .= str_starts_with($k, $q['prefix']) ? "<Contents><Key>{$k}</Key><Size>".strlen($o['body']).'</Size><LastModified>'.gmdate('Y-m-d\TH:i:s\Z', $o['at']).'</LastModified></Contents>' : '';
                }

                return Http::response("<ListBucketResult><IsTruncated>false</IsTruncated>{$xml}</ListBucketResult>");
            }

            return Http::response('');
        });
    }

    public function test_settings_are_checked_and_secrets_never_returned(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->getJson('/api/admin/backups')->assertOk()->assertJsonPath('auto.r2.enabled', false);
        // سيرفر غير R2 مرفوض، وكلمتا مرور مختلفتان، والحقول الناقصة
        Http::fake();
        $this->putJson('/api/admin/backups/r2', $this->body(['endpoint' => 'https://evil.example.com']))->assertStatus(422)->assertJsonValidationErrors('endpoint', 'error.fields');
        $this->putJson('/api/admin/backups/r2', $this->body(['endpoint' => 'https://evil.com/'.self::HOST]))->assertStatus(422);
        $this->putJson('/api/admin/backups/r2', $this->body(['password_confirmation' => 'other-pass']))->assertStatus(422)->assertJsonValidationErrors('password', 'error.fields');
        $this->putJson('/api/admin/backups/r2', $this->body(['secret' => null, 'password' => null, 'password_confirmation' => null]))->assertStatus(422)->assertJsonValidationErrors(['secret', 'password'], 'error.fields');
        Http::assertNothingSent();

        $store = [];
        $this->fakeR2($store);
        $r = $this->putJson('/api/admin/backups/r2', $this->body())->assertOk()->assertJsonPath('auto.r2.has_secret', true)->assertJsonPath('auto.r2.has_password', true);
        $this->assertStringNotContainsString('super-secret', $r->getContent());
        $this->assertArrayNotHasKey('secret', $r->json('auto.r2'));
        $this->assertArrayNotHasKey('password', $r->json('auto.r2'));
        $this->assertSame([], $store);   // ملف التجربة انحذف
        $c = app(BackupR2::class)->config();
        $this->assertSame('super-secret', Crypt::decryptString($c['secret']));
        $this->assertStringNotContainsString('zip-pass-123', json_encode($c));
        // تعديل بدون إعادة كتابة السر وكلمة المرور يبقيهما
        $this->putJson('/api/admin/backups/r2', $this->body(['secret' => null, 'password' => null, 'password_confirmation' => null, 'keep_days' => 30]))->assertOk();
        $this->assertSame($c['secret'], app(BackupR2::class)->config()['secret']);

        $this->actingAs($this->admin('manager'), 'admin');
        $this->putJson('/api/admin/backups/r2', $this->body())->assertForbidden();
    }

    public function test_wrong_key_is_not_saved(): void
    {
        $this->actingAs($this->admin(), 'admin');
        Http::fake(['*' => Http::response('<Error><Code>SignatureDoesNotMatch</Code></Error>', 403)]);
        $this->putJson('/api/admin/backups/r2', $this->body())->assertStatus(422)->assertJsonValidationErrors('r2', 'error.fields');
        $this->assertFalse(app(BackupR2::class)->enabled());
    }

    public function test_run_uploads_encrypted_copy_with_purchase_files_and_prunes(): void
    {
        Mail::fake();
        is_dir(PurchaseFileController::dir()) || mkdir(PurchaseFileController::dir(), 0755, true);
        $this->made[] = $pdf = PurchaseFileController::dir().'/'.str_repeat('a', 32).'.pdf';
        file_put_contents($pdf, '%PDF supplier');
        $old = ['body' => 'x', 'at' => time() - 20 * 86400];
        $p = BackupR2::prefix();
        $other = BackupR2::PREFIX.'-ffffffff-old.zip';   // متجر آخر على نفس الـ Bucket
        $store = ["{$p}-old.zip" => $old, "{$p}-locked.zip" => $old, $other => $old, 'other-file.zip' => $old];
        $this->fakeR2($store, ["{$p}-locked.zip"]);
        $this->actingAs($this->admin(), 'admin');
        $this->putJson('/api/admin/backups/r2', $this->body())->assertOk();
        $this->postJson('/api/admin/backups/auto/run')->assertOk()->assertJsonPath('ok', true)->assertJsonPath('auto.r2.last_status', 'running');

        // بعد الرد: وصلت، والقديمة انحذفت، والمقفلة وملفات غيرنا باقية، والملف المؤقت انحذف
        $c = app(BackupR2::class)->present();
        $this->assertSame('ok', $c['last_status'], (string) $c['last_error']);
        $this->assertSame(2, $c['total_count']);
        $this->assertEqualsCanonicalizing(["{$p}-locked.zip", $other, 'other-file.zip', $c['last_name']], array_keys($store));
        $this->assertEmpty(glob(storage_path('app/backup-upload').'/*'));
        $this->assertTrue(\Illuminate\Support\Facades\Cache::add('backup_auto.lock', 1, 5));   // القفل انفك

        $this->made[] = $f = tempnam(sys_get_temp_dir(), 'r2t');
        file_put_contents($f, $store[$c['last_name']]['body']);
        $info = Backup::inspect($f);
        $this->assertTrue($info['encrypted']);
        $this->assertGreaterThanOrEqual(1, $info['attachments']);
        $zip = new ZipArchive;
        $zip->open($f);
        $this->assertFalse($zip->getFromName('purchase-files/'.basename($pdf)));   // مشفّر
        $zip->setPassword('zip-pass-123');
        $this->assertSame('%PDF supplier', $zip->getFromName('purchase-files/'.basename($pdf)));
        $this->assertStringContainsString('CREATE TABLE', (string) $zip->getFromName('database.sql'));
        $zip->close();
        Mail::assertNothingSent();
    }

    public function test_failed_upload_keeps_server_copy_and_sends_alert(): void
    {
        Mail::fake();
        $this->admin();
        app(Settings::class)->set('mail', ['host' => 'smtp.example.com', 'from_address' => 'shop@example.com']);
        app(Settings::class)->set(BackupR2::KEY, ['enabled' => true, 'host' => self::HOST, 'bucket' => 'my-backups', 'access_key' => 'AKEY0123456789ABCDEF',
            'secret' => Crypt::encryptString('s'), 'password' => Crypt::encryptString('zip-pass-123')]);
        Http::fake(['*' => Http::response('', 503)]);
        $r = app(BackupAuto::class)->run();
        $this->assertSame('ok', $r['last_status']);
        $this->assertFalse(app(BackupAuto::class)->due());
        $this->assertSame('error', app(BackupR2::class)->present()['last_status']);
        $this->assertCount(1, glob(Backup::dir().'/matjari-auto-*.zip'));
        $this->assertEmpty(glob(storage_path('app/backup-upload').'/*'));
        Http::assertSentCount(8);   // 4 محاولات رفع + 4 للتأكد أنه لم يصل
        Mail::assertSent(StoreEmail::class, fn ($m) => $m->hasTo('owner@x.com') && str_contains($m->subjectLine, 'R2'));
    }

    public function test_settings_saved_during_upload_are_kept(): void
    {
        $set = app(Settings::class);
        $set->set(BackupR2::KEY, ['enabled' => true, 'host' => self::HOST, 'bucket' => 'my-backups', 'access_key' => 'AKEY0123456789ABCDEF',
            'secret' => Crypt::encryptString('s'), 'password' => Crypt::encryptString('zip-pass-123')]);
        Http::fake(function ($req) use (&$len) {
            if ($req->method() === 'PUT') {
                $len = strlen($req->body());
                // طلب آخر (المالك) يوقف الرفع ويغيّر كلمة المرور أثناء الرفع
                $row = \Illuminate\Support\Facades\DB::table('settings')->where('key', BackupR2::KEY);
                $row->update(['value' => json_encode(['enabled' => false, 'password' => 'NEW'] + json_decode($row->value('value'), true))]);
                \Illuminate\Support\Facades\Cache::forget('settings.'.BackupR2::KEY);
            }

            return Http::response('<R></R>', 200, ['Content-Length' => $len]);
        });
        $this->assertNull(app(BackupR2::class)->run());
        Settings::flushMemo();
        $this->assertFalse($set->get(BackupR2::KEY)['enabled']);
        $this->assertSame('NEW', $set->get(BackupR2::KEY)['password']);
        $this->assertSame('ok', $set->get(BackupR2::STATUS)['last_status']);
    }

    public function test_turning_off_ignores_other_fields_and_keeps_data(): void
    {
        $this->actingAs($this->admin(), 'admin');
        app(Settings::class)->set(BackupR2::KEY, ['enabled' => true, 'bucket' => 'my-backups', 'password' => 'enc']);
        $this->putJson('/api/admin/backups/r2', ['enabled' => false, 'bucket' => 'BAD NAME', 'password' => 'x'])->assertOk()->assertJsonPath('auto.r2.enabled', false);
        $c = app(BackupR2::class)->config();
        $this->assertSame(['my-backups', 'enc'], [$c['bucket'], $c['password']]);
    }

    public function test_interrupted_upload_alerts_once(): void
    {
        Mail::fake();
        $this->admin();
        app(Settings::class)->set('mail', ['host' => 'smtp.example.com', 'from_address' => 'shop@example.com']);
        app(Settings::class)->set('backup_auto', ['last_run' => now()->toIso8601String()]);
        app(Settings::class)->set(BackupR2::STATUS, ['last_status' => 'running', 'last_run' => now()->subHour()->toIso8601String()]);
        $this->artisan('backup:auto');
        Mail::assertNothingSent();
        app(Settings::class)->set(BackupR2::STATUS, ['last_run' => now()->subHours(3)->toIso8601String()]);
        $this->artisan('backup:auto');
        $this->artisan('backup:auto');
        Mail::assertSentCount(1);
        $this->assertSame('error', app(BackupR2::class)->status()['last_status']);
    }

    public function test_auto_backup_waits_for_new_request_after_restore(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $name = app(Backup::class)->create(null, false);
        $this->made[] = Backup::dir().'/'.$name;
        $this->partialMock(Backup::class, function ($m) {
            $m->shouldReceive('create')->once()->andReturn('safety.zip');   // نسخة الأمان فقط
            $m->shouldReceive('restore')->andReturn(['statements' => 1, 'files' => 0, 'attachments' => 2, 'info' => []]);
        });
        \Illuminate\Support\Facades\Cache::forget('backup_auto.next_check');
        $r = $this->postJson('/api/admin/backups/restore', ['name' => $name, 'confirm' => 'استعادة'])->assertOk();
        $this->assertStringContainsString('2 مرفق فاتورة شراء', $r->json('message'));
        $this->assertTrue(app(BackupAuto::class)->due());
        BackupAuto::check();   // نفس الطلب: لا يشغّل النسخ مع أن موعده حان
        $this->assertNull(app(Settings::class)->get('backup_auto')['last_run']);
    }

    public function test_lost_reply_after_complete_upload_is_success(): void
    {
        $this->made[] = $f = tempnam(sys_get_temp_dir(), 'r2t');
        file_put_contents($f, 'data');
        Http::fake(fn ($req) => $req->method() === 'HEAD' ? Http::response('', 200, ['Content-Length' => 4]) : Http::response('<Error><Code>ObjectLocked</Code></Error>', 409));
        (new R2(self::HOST, 'b', 'k', 's'))->upload($f, 'a.zip');
        Http::assertSentCount(2);
    }

    public function test_big_file_goes_in_equal_parts(): void
    {
        $this->made[] = $f = tempnam(sys_get_temp_dir(), 'r2t');
        $h = fopen($f, 'wb');
        ftruncate($h, R2::PART * 2 + 123);
        fclose($h);
        $sizes = [];
        $done = '';
        Http::fake(function ($req) use (&$sizes, &$done) {
            if ($req->method() === 'HEAD') {
                return Http::response('', 200, ['Content-Length' => array_sum($sizes)]);
            }
            if ($req->method() === 'PUT') {
                $sizes[] = strlen($req->body());

                return Http::response('', 200, ['ETag' => '"e'.count($sizes).'"']);
            }
            if (str_contains($req->url(), 'uploadId=')) {
                $done = $req->body();
            }

            return Http::response('<R><UploadId>up/1+x</UploadId></R>');
        });
        (new R2(self::HOST, 'b', 'k', 's'))->upload($f, 'a.zip');
        $this->assertSame([R2::PART, R2::PART, 123], $sizes);
        $this->assertStringContainsString('<PartNumber>3</PartNumber><ETag>"e3"</ETag>', $done);
    }
}
