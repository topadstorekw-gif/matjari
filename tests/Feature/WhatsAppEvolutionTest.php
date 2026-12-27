<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\WhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** واتساب عبر Evolution API (مجاني على سيرفر المتجر): الحفظ والربط بـ QR والإرسال والفصل */
class WhatsAppEvolutionTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): Admin
    {
        return Admin::create(['name' => 'Owner', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
    }

    private function save(Admin $a, array $over = []): TestResponse
    {
        $cfg = $this->actingAs($a, 'admin')->getJson('/api/admin/notifications')->json('notifications');

        return $this->putJson('/api/admin/notifications', array_merge($cfg, [
            'whatsapp_enabled' => true, 'provider' => 'evolution',
            'evo_url' => 'http://127.0.0.1:8080/', 'evo_key' => 'k-123', 'evo_instance' => '', 'current_password' => 'x12345678',
        ], $over));
    }

    public function test_settings_key_is_encrypted_and_never_returned(): void
    {
        $a = $this->owner();
        $r = $this->save($a)->assertOk();
        $this->assertSame('http://127.0.0.1:8080', $r->json('notifications.evo_url'));
        $this->assertSame('topad', $r->json('notifications.evo_instance'));
        $this->assertTrue($r->json('notifications.has_evo_key'));
        $this->assertArrayNotHasKey('evo_key', $r->json('notifications'));
        $this->assertStringNotContainsString('k-123', $r->getContent());
        $this->assertTrue($r->json('whatsapp_ready'));
        $this->assertNotEmpty($this->save($a, ['evo_url' => 'not a url'])->assertStatus(422)->json('error.fields.evo_url'));
    }

    public function test_connect_creates_instance_and_returns_qr_then_sends_and_logs_out(): void
    {
        $a = $this->owner();
        $this->save($a)->assertOk();
        $state = 'missing';
        $sent = [];
        Http::fake(function ($req) use (&$state, &$sent) {
            $this->assertSame('k-123', $req->header('apikey')[0] ?? null);
            $u = $req->url();
            if (str_contains($u, '/instance/connectionState/topad')) {
                return $state === 'missing' ? Http::response(['response' => ['message' => ['not exist']]], 404) : Http::response(['instance' => ['state' => $state]]);
            }
            if (str_ends_with($u, '/instance/create')) {
                $this->assertSame(['instanceName' => 'topad', 'integration' => 'WHATSAPP-BAILEYS', 'qrcode' => true], $req->data());
                $state = 'connecting';

                return Http::response(['qrcode' => ['base64' => 'data:image/png;base64,AAA']], 201);
            }
            if (str_contains($u, '/message/sendText/topad')) {
                if ($state !== 'open') {
                    return Http::response(['response' => ['message' => ['Connection Closed']]], 400);
                }
                $sent[] = $req->data();

                return Http::response(['key' => ['id' => '1']], 201);
            }
            if (str_contains($u, '/instance/logout/topad')) {
                $state = 'close';

                return Http::response(['status' => 'SUCCESS']);
            }

            return Http::response([], 404);
        });

        $this->getJson('/api/admin/notifications/evolution')->assertOk()->assertJson(['state' => 'missing']);
        $this->postJson('/api/admin/notifications/evolution/connect', ['current_password' => 'x12345678'])->assertOk()->assertJson(['qr' => 'data:image/png;base64,AAA', 'state' => 'connecting']);
        $this->assertStringContainsString('غير مربوط', (string) app(WhatsApp::class)->send('+96551234567', 'merchant', ['number' => '123456']));

        $state = 'open';   // مسح الرمز من الجوال
        $this->getJson('/api/admin/notifications/evolution')->assertJson(['state' => 'open']);
        $this->assertNull(app(WhatsApp::class)->send('+965 5123 4567', 'merchant', ['number' => '123456']));
        $this->assertSame('96551234567', $sent[0]['number']);
        $this->assertStringContainsString('123456', $sent[0]['text']);

        $this->postJson('/api/admin/notifications/evolution/logout', ['current_password' => 'x12345678'])->assertOk();
        $this->getJson('/api/admin/notifications/evolution')->assertJson(['state' => 'close']);
    }

    public function test_wrong_key_and_staff_denied(): void
    {
        $a = $this->owner();
        $this->save($a)->assertOk();
        Http::fake(['*' => Http::response(['response' => ['message' => 'Unauthorized']], 401)]);
        $this->postJson('/api/admin/notifications/evolution/connect', ['current_password' => 'x12345678'])->assertStatus(422)->assertJsonPath('error.message', 'مفتاح Evolution API غير صحيح.');

        $staff = Admin::create(['name' => 'S', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $this->actingAs($staff, 'admin')->postJson('/api/admin/notifications/evolution/connect')->assertForbidden();
    }

    public function test_refuses_when_whatsapp_resolves_number_to_another(): void
    {
        $a = $this->owner();
        $this->save($a)->assertOk();
        $jid = '96551234576@s.whatsapp.net';
        $sent = 0;
        Http::fake(function ($req) use (&$jid, &$sent) {
            $u = $req->url();
            if (str_contains($u, '/chat/whatsappNumbers/topad')) {
                $this->assertSame(['numbers' => ['96551234567']], $req->data());

                return Http::response([['exists' => $jid !== '', 'jid' => $jid, 'number' => '96551234567']]);
            }
            if (str_contains($u, '/message/')) {
                $sent++;

                return Http::response(['key' => ['id' => '1']], 201);
            }

            return Http::response([], 404);
        });
        $e = (string) app(WhatsApp::class)->sendText('+96551234567', 'hi');
        $this->assertStringContainsString('96551234576', $e);
        $this->assertStringContainsString('رقم مختلف', $e);
        $this->assertSame(0, $sent);

        $jid = '';
        $this->assertStringContainsString('ليس عليه واتساب', (string) app(WhatsApp::class)->sendText('+96551234567', 'hi'));

        $jid = '96551234567@s.whatsapp.net';
        $this->assertNull(app(WhatsApp::class)->sendText('+96551234567', 'hi'));
        $jid = '123456789@lid';
        $this->assertNull(app(WhatsApp::class)->sendText('+96551234567', 'hi'));
        $this->assertSame(2, $sent);
    }
}
