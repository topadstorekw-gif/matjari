<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «شريط الأقسام» (strip / strip-photo / strip-color): العنوان، والرد للمتجر والتطبيق، ومربعات التحميل من الخادم */
class HomeStripTest extends TestCase
{
    use RefreshDatabase;

    public function test_strip_styles_title_and_server_skeleton(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $cat = DB::table('categories')->insertGetId(['slug' => 'fans', 'name_ar' => 'مراوح <b>تبريد</b>', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('home_sections')->where('type', 'categories')->value('id');
        $cards = [['title' => 'x', 'category_ids' => [$cat]]];
        $home = fn () => collect($this->getJson('/api/home')->json('sections'))->firstWhere('type', 'categories');

        foreach (['strip', 'strip-photo', 'strip-color'] as $st) {
            $this->postJson("/api/admin/home-sections/$id", ['style' => $st, 'cards' => $cards])->assertOk()
                ->assertJsonPath('section.style', $st)->assertJsonPath('section.head', 'تسوّق حسب القسم');
            $this->assertSame([$st, 'تسوّق حسب القسم'], [$home()['style'], $home()['head']]);
            $this->get('/')->assertOk()->assertSee('acr cst cst-'.$st, false)->assertSee('مراوح &lt;b&gt;تبريد', false);
        }

        // عنوان خاص، ثم بدون عنوان، وحفظ لا يرسل head يبقي السابق
        $this->postJson("/api/admin/home-sections/$id", ['style' => 'strip', 'head' => '  أقسامنا ', 'cards' => $cards])->assertOk();
        $this->assertSame('أقسامنا', $home()['head']);
        $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards])->assertOk();
        $this->assertSame('أقسامنا', $home()['head']);
        $this->postJson("/api/admin/home-sections/$id", ['head' => '', 'cards' => $cards])->assertOk();
        $this->assertSame('', $home()['head']);
        $this->get('/')->assertOk()->assertDontSee('<h2><span class="skel-box">', false);
        $this->postJson("/api/admin/home-sections/$id", ['head' => str_repeat('ب', 61), 'cards' => $cards])->assertStatus(422);

        // ثابت (شبكة): يُحفظ، ومربعات التحميل بنفس الشكل، وبدون إرساله يبقى السابق
        $this->assertSame('scroll', $home()['view']);
        $this->postJson("/api/admin/home-sections/$id", ['view' => 'grid', 'cards' => $cards])->assertOk()->assertJsonPath('section.view', 'grid');
        $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards])->assertOk();
        $this->assertSame('grid', $home()['view']);
        $this->get('/')->assertSee('acr cst cst-strip cst-grid', false);
        $this->postJson("/api/admin/home-sections/$id", ['view' => 'x', 'cards' => $cards])->assertStatus(422);

        // الصندوق الخارجي
        $this->assertSame('classic', $home()['box']);
        foreach (['plain', 'round', 'tint', 'bar'] as $box) {
            $this->postJson("/api/admin/home-sections/$id", ['box' => $box, 'cards' => $cards])->assertOk()->assertJsonPath('section.box', $box);
            $this->postJson("/api/admin/home-sections/$id", ['cards' => $cards])->assertOk();
            $this->assertSame($box, $home()['box']);
            $this->get('/')->assertSee('acr cst cst-strip cst-grid cst-bx-'.$box, false);
        }
        $this->postJson("/api/admin/home-sections/$id", ['box' => 'x', 'cards' => $cards])->assertStatus(422);

        // باقي الأشكال كما هي: بدون head
        $this->postJson("/api/admin/home-sections/$id", ['style' => 'classic', 'cards' => $cards])->assertOk();
        $this->assertArrayNotHasKey('head', $home());
        $this->get('/')->assertDontSee('acr cst', false);
    }
}
