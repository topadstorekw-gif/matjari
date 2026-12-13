<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الرفع التلقائي: مفتاح المالك + POST /api/mobile/deploy/finish يشغّل «تحديث الآن» */
class DeployTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_token_owner_only_and_finish_needs_valid_token(): void
    {
        $this->postJson('/api/mobile/deploy/finish')->assertForbidden();   // لا يوجد مفتاح بعد
        $this->actingAs($this->admin('manager'), 'admin');
        $this->getJson('/api/admin/deploy')->assertForbidden();
        $this->actingAs($this->admin('owner'), 'admin');
        $this->getJson('/api/admin/deploy')->assertOk()->assertJsonPath('token', null);
        $tok = $this->postJson('/api/admin/deploy/token')->assertOk()->json('token');
        $this->assertSame(48, strlen($tok));
        $this->postJson('/api/mobile/deploy/finish', [], ['X-Deploy-Token' => 'wrong'])->assertForbidden();
        $this->postJson('/api/mobile/deploy/finish', [], ['X-Deploy-Token' => $tok])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('migrated', []);
        $this->assertNotNull($this->getJson('/api/admin/deploy')->json('last_at'));
    }
}
