<?php

namespace Tests\Feature;

use App\Mail\StoreEmail;
use App\Models\Admin;
use App\Services\MobileSessions;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** «نسيت كلمة المرور؟» في صفحة دخول لوحة التحكم: رابط على بريد المدير ثم كلمة مرور جديدة */
class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private Admin $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        app(Settings::class)->set('mail', ['host' => 'smtp.test', 'from_address' => 'shop@x.com']);
        $this->owner = Admin::create(['name' => 'المالك', 'email' => 'o@x.com', 'username' => 'boss', 'password' => 'Old-pass12', 'role' => 'owner', 'is_active' => true]);
    }

    private function forgot(string $email = 'o@x.com', string $gate = 'admin')
    {
        return $this->postJson('/api/admin/auth/forgot', ['email' => $email, 'gate' => $gate]);
    }

    private function link(): string
    {
        $url = '';
        Mail::assertSent(StoreEmail::class, function (StoreEmail $m) use (&$url) {
            $url = (string) $m->buttonUrl;

            return $m->hasTo('o@x.com');
        });

        return $url;
    }

    private function save(string $pass = 'New-pass34', ?string $confirm = null)
    {
        return $this->postJson('/api/admin/auth/reset', ['password' => $pass, 'password_confirmation' => $confirm ?? $pass]);
    }

    public function test_link_is_emailed_and_changes_the_password(): void
    {
        $this->forgot('O@X.com')->assertOk()->assertJsonPath('ok', true);
        $url = $this->link();
        $this->assertStringContainsString('/admin/reset/'.$this->owner->id.'?', $url);

        // بدون فتح الرابط لا يتغيّر شيء
        $this->save()->assertStatus(410);
        $this->assertTrue(Hash::check('Old-pass12', $this->owner->fresh()->password));

        $this->get($url)->assertRedirect('/admin?reset=1');
        $this->save('short1')->assertStatus(422);
        $this->save('12345678')->assertStatus(422);
        $this->save('New-pass34', 'New-pass35')->assertStatus(422)->assertJsonPath('error.message', 'تأكيد كلمة المرور غير مطابق.');
        $this->save()->assertOk();

        $this->assertTrue(Hash::check('New-pass34', $this->owner->fresh()->password));
        $this->assertGuest('admin');   // لا دخول تلقائي

        // الرابط يعمل مرة واحدة
        $this->save('Other-pass56')->assertStatus(410);
        $this->get($url)->assertRedirect('/admin?reset=invalid');

        $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'Old-pass12', 'gate' => 'admin'])->assertStatus(401);
        $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'New-pass34', 'gate' => 'admin'])->assertOk();
    }

    public function test_unknown_or_inactive_email_gets_same_answer_without_mail(): void
    {
        Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => 'Old-pass12', 'role' => 'staff', 'is_active' => false]);
        $known = $this->forgot()->assertOk()->json();
        Mail::assertSentCount(1);
        $this->assertSame($known, $this->forgot('nobody@x.com')->assertOk()->json());
        $this->assertSame($known, $this->forgot('s@x.com')->assertOk()->json());
        Mail::assertSentCount(1);

        $this->forgot('nobody@x.com')->assertStatus(429);   // رابط واحد في الدقيقة لكل بريد
        $this->forgot()->assertStatus(429);
        $this->forgot('not-an-email')->assertStatus(422);
        $this->postJson('/api/admin/auth/forgot', ['email' => ['x'], 'gate' => ['admin']])->assertStatus(422);
        Mail::assertSentCount(1);
    }

    public function test_link_expires_and_cannot_be_changed(): void
    {
        $this->forgot()->assertOk();
        $url = $this->link();
        $this->get(str_replace('signature=', 'signature=0', $url))->assertRedirect('/admin?reset=invalid');
        $this->get('/admin/reset/'.$this->owner->id)->assertRedirect('/admin?reset=invalid');
        $this->get('/admin/reset/99999999999999999999')->assertNotFound();

        $this->travel(61)->minutes();
        $this->get($url)->assertRedirect('/admin?reset=invalid');
        $this->save()->assertStatus(410);
        $this->travelBack();

        // فتح الرابط ثم التأخر أكثر من 20 دقيقة
        $this->get($url)->assertRedirect('/admin?reset=1');
        $this->travel(21)->minutes();
        $this->save()->assertStatus(410);
        $this->assertTrue(Hash::check('Old-pass12', $this->owner->fresh()->password));
    }

    public function test_opened_link_dies_when_password_changes_elsewhere(): void
    {
        $this->forgot()->assertOk();
        $this->get($this->link())->assertRedirect('/admin?reset=1');
        $this->owner->fresh()->update(['password' => 'Else-pass78']);
        $this->save()->assertStatus(410);
        $this->assertTrue(Hash::check('Else-pass78', $this->owner->fresh()->password));
    }

    public function test_normal_login_cancels_an_opened_link(): void
    {
        config(['app.admin_otp' => false]);
        $this->forgot()->assertOk();
        $this->get($this->link())->assertRedirect('/admin?reset=1');
        $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'Old-pass12', 'gate' => 'admin'])->assertOk()->assertJsonPath('twoFactor', false);
        $this->save()->assertStatus(410);
        $this->assertTrue(Hash::check('Old-pass12', $this->owner->fresh()->password));
    }

    public function test_secret_gate_is_required_and_never_revealed(): void
    {
        app(Settings::class)->set('security', ['admin_path' => 'manage-test1234']);
        $this->forgot('o@x.com', 'admin')->assertStatus(403);
        $this->postJson('/api/admin/auth/forgot', ['email' => 'o@x.com'])->assertStatus(403);
        Mail::assertNothingSent();
        $this->get('/admin/reset/'.$this->owner->id)->assertNotFound();

        $this->forgot('o@x.com', 'manage-test1234')->assertOk();
        $url = $this->link();
        $this->assertStringContainsString('/manage-test1234/reset/', $url);
        $this->get($url)->assertRedirect('/manage-test1234?reset=1');

        // تغيير الرابط السري يلغي الروابط القديمة ولا يكشف الجديد
        app(Settings::class)->set('security', ['admin_path' => 'manage-other567']);
        $this->get($url)->assertNotFound();
    }

    public function test_other_devices_are_signed_out_and_login_lock_is_cleared(): void
    {
        MobileSessions::issue($this->owner, Request::create('/', 'POST', ['device_id' => 'd1']));
        DB::table('admin_devices')->insert(['admin_id' => $this->owner->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'wrong', 'gate' => 'admin']);
        }
        $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'wrong', 'gate' => 'admin'])->assertStatus(429);

        $this->forgot()->assertOk();
        $this->get($this->link());
        $this->save()->assertOk();

        $this->assertSame(0, DB::table('admin_app_sessions')->where('admin_id', $this->owner->id)->count());
        $this->assertSame(0, DB::table('admin_devices')->where('admin_id', $this->owner->id)->count());
        $this->postJson('/api/admin/auth/login', ['login' => 'boss', 'password' => 'New-pass34', 'gate' => 'admin'])->assertOk();
    }

    public function test_clear_error_when_mail_is_not_set_up(): void
    {
        app(Settings::class)->set('mail', ['host' => '', 'from_address' => '']);
        $this->forgot()->assertStatus(503);
        $this->forgot('nobody@x.com')->assertStatus(503);
    }
}
