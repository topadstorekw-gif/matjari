<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** شكل الرئيسية «المربعات»: الاختيار من إعدادات نقطة البيع (home_layout) + فترة from/to في admin/overview */
class HomeTilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        DB::table('currencies')->insertOrIgnore(['code' => 'KWD', 'name_ar' => 'دينار', 'rate_per_kwd' => 1, 'symbol' => 'د.ك', 'decimals' => 3]);
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A '.$role, 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_layout_is_chosen_from_pos_settings(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->getJson('/api/admin/overview')->assertOk()->assertJsonPath('layout', 'list');
        $this->getJson('/api/admin/systempos/settings')->assertOk()->assertJsonPath('settings.home_layout', 'list');

        $this->putJson('/api/admin/systempos/settings', ['home_layout' => 'grid'])->assertStatus(422);
        $this->putJson('/api/admin/systempos/settings', ['home_layout' => 'tiles'])->assertOk()->assertJsonPath('settings.home_layout', 'tiles');
        $this->getJson('/api/admin/overview?days=7')->assertOk()->assertJsonPath('layout', 'tiles')->assertJsonPath('days', 7);

        // حفظ باقي الإعدادات بدون الحقل لا يغيّره
        $this->putJson('/api/admin/systempos/settings', ['returns' => ['days' => 10]])->assertOk()->assertJsonPath('settings.home_layout', 'tiles');
        $this->putJson('/api/admin/systempos/settings', ['home_layout' => 'list'])->assertOk();
        $this->getJson('/api/admin/overview')->assertJsonPath('layout', 'list');
    }

    public function test_overview_accepts_from_to_range(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $today = CarbonImmutable::now('Asia/Kuwait')->startOfDay();
        DB::table('countries')->insertOrIgnore(['code' => 'KW', 'name_ar' => 'الكويت', 'name_en' => 'KW', 'dial_code' => '965', 'phone_length' => 8, 'phone_pattern' => '^\\d+$', 'currency_code' => 'KWD']);
        $at = fn (CarbonImmutable $d) => $d->addHours(12)->utc()->toDateTimeString();
        DB::table('customers')->insert([
            ['full_name' => 'اليوم', 'email' => 'a@x.com', 'phone_country' => 'KW', 'phone' => '50000001', 'password' => 'x', 'created_at' => $at($today), 'updated_at' => $at($today)],
            ['full_name' => 'أمس', 'email' => 'b@x.com', 'phone_country' => 'KW', 'phone' => '50000002', 'password' => 'x', 'created_at' => $at($today->subDay()), 'updated_at' => $at($today->subDay())],
            ['full_name' => 'قبله', 'email' => 'c@x.com', 'phone_country' => 'KW', 'phone' => '50000003', 'password' => 'x', 'created_at' => $at($today->subDays(2)), 'updated_at' => $at($today->subDays(2))],
        ]);
        $y = $today->subDay()->toDateString();

        $r = $this->getJson("/api/admin/overview?from=$y&to=$y")->assertOk();
        $r->assertJsonPath('days', 1)->assertJsonPath('from', $y)->assertJsonPath('to', $y)
            ->assertJsonPath('customers', 1)->assertJsonPath('customers_prev', 1);
        $this->assertCount(1, $r->json('series'));
        $this->assertArrayHasKey('pos_customers', $r->json());

        $this->getJson('/api/admin/overview?from='.$today->toDateString().'&to='.$today->toDateString())->assertJsonPath('customers', 1);
        // نهاية في المستقبل تُقص لليوم، وفترة مقلوبة أو تاريخ خاطئ = الافتراضي (14 يوم)
        $this->getJson('/api/admin/overview?from='.$today->subDays(2)->toDateString().'&to='.$today->addDays(5)->toDateString())
            ->assertJsonPath('days', 3)->assertJsonPath('customers', 3);
        $this->getJson("/api/admin/overview?from={$today->toDateString()}&to=$y")->assertJsonPath('days', 14);
        $this->getJson('/api/admin/overview?from=2026-02-30&to=2026-03-01')->assertJsonPath('days', 14);
    }
}
