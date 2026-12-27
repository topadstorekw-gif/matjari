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

    /** اللوحة تعرض آخر 5 فقط، والملف يبقى كاملاً (السجل في GitHub) */
    public function test_only_the_latest_five_of_each_type_are_sent(): void
    {
        $admin = Admin::create(['name' => 'A', 'email' => 'staff@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $r = $this->actingAs($admin, 'admin')->getJson('/api/admin/changelog')->assertOk()->assertJsonPath('show', 5);
        $all = collect(json_decode(file_get_contents(resource_path('changelog.json')), true)['entries']);
        $this->assertGreaterThan(200, $all->count());
        $got = collect($r->json('entries'));
        foreach (['store', 'app'] as $type) {
            $this->assertSame($all->where('type', $type)->take(5)->pluck('id')->all(), $got->where('type', $type)->pluck('id')->all());
        }
        $this->assertSame($all->take(5)->pluck('id')->all(), $got->take(5)->pluck('id')->all());
    }
}
