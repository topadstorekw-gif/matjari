<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** شكل «بطاقات عريضة» (tiles): جملة تحت اسم كل قسم (cards[].subs) تصل للمتجر في /api/home items[].sub */
class HomeCardTilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_tiles_style_and_subtitles(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $mk = fn ($slug, $name) => DB::table('categories')->insertGetId(['slug' => $slug, 'name_ar' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $a = $mk('fans', 'مراوح تبريد');
        $b = $mk('cables', 'كيابل شحن');
        $other = $mk('other', 'قسم آخر');
        $id = $this->postJson('/api/admin/home-sections', ['type' => 'categories', 'title' => 'عريضة'])->assertCreated()->json('section.id');

        // الجملة الطويلة جداً مرفوضة
        $this->postJson("/api/admin/home-sections/$id", ['cards' => [['title' => 'x', 'category_ids' => [$a], 'subs' => [$a => str_repeat('ب', 61)]]], 'style' => 'tiles'])
            ->assertStatus(422);

        $this->postJson("/api/admin/home-sections/$id", ['style' => 'tiles', 'cards' => [
            ['title' => 'إكسسوارات', 'category_ids' => [$a, $b], 'subs' => [$a => '  تبريد مثالي  ', $b => '', $other => 'لا يُحفظ']],
        ]])->assertOk()->assertJsonPath('section.style', 'tiles');

        $cfg = json_decode(DB::table('home_sections')->where('id', $id)->value('config'), true);
        $this->assertSame([(string) $a => 'تبريد مثالي'], $cfg['cards'][0]['subs']);   // الفارغة وأقسام خارج البطاقة لا تُحفظ

        $home = collect($this->getJson('/api/home')->json('sections'))->firstWhere('title', 'عريضة');
        $this->assertSame('tiles', $home['style']);
        $this->assertSame('تبريد مثالي', $home['cards'][0]['items'][0]['sub']);
        $this->assertSame('', $home['cards'][0]['items'][1]['sub']);

        // بدون subs: لا جمل
        $this->postJson("/api/admin/home-sections/$id", ['cards' => [['title' => 'إكسسوارات', 'category_ids' => [$a]]]])->assertOk()->assertJsonPath('section.style', 'tiles');
        $home = collect($this->getJson('/api/home')->json('sections'))->firstWhere('title', 'عريضة');
        $this->assertSame('', $home['cards'][0]['items'][0]['sub']);
    }
}
