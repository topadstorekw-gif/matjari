<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** بطاقات الأقسام: اختيار شكل البطاقات من لوحة التحكم (config.style) ويصل للمتجر في /api/home */
class HomeCardStylesTest extends TestCase
{
    use RefreshDatabase;

    public function test_card_style(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $cat = DB::table('categories')->insertGetId(['slug' => 'phones', 'name_ar' => 'هواتف', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->postJson('/api/admin/home-sections', ['type' => 'categories', 'title' => 'بطاقات'])->assertCreated()
            ->assertJsonPath('section.style', 'classic')->json('section.id');
        $cards = [['title' => 'الهواتف', 'category_ids' => [$cat]]];

        $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards, 'style' => 'neon'])->assertStatus(422)
            ->assertJsonPath('error.fields.style.0', 'شكل البطاقات غير معروف.');
        $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards, 'style' => 'circles'])->assertOk()->assertJsonPath('section.style', 'circles');
        $home = collect($this->getJson('/api/home')->json('sections'))->where('type', 'categories')->firstWhere('title', 'بطاقات');
        $this->assertSame('circles', $home['style']);
        $this->assertSame('الهواتف', $home['cards'][0]['title']);

        // حفظ البطاقات بدون style يبقي الشكل السابق
        $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards])->assertOk()->assertJsonPath('section.style', 'circles');
    }
}
