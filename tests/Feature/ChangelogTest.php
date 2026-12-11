<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** لوحة التحكم ← سجل التحديثات (resources/changelog.json) */
class ChangelogTest extends TestCase
{
    use RefreshDatabase;

    public function test_changelog_for_admins_only(): void
    {
        $this->getJson('/api/admin/changelog')->assertStatus(401);

        $admin = Admin::create(['name' => 'A', 'email' => 'staff@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $r = $this->actingAs($admin, 'admin')->getJson('/api/admin/changelog')->assertOk();

        $entries = $r->json('entries');
        $this->assertNotEmpty($entries);
        foreach ($entries as $e) {
            $this->assertContains($e['type'], ['store', 'app']);
            $this->assertNotSame('', $e['title']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $e['date']);
            $this->assertNotEmpty($e['items']);
        }
        // الأحدث أولاً
        $dates = array_column($entries, 'date');
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates);
    }
}
