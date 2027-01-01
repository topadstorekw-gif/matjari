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

    /** «مربعات صغيرة» (strip-box): عدد الصفوف، والقياسات التي يرسمها الخادم */
    public function test_small_squares_rows(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $ids = array_map(fn ($i) => DB::table('categories')->insertGetId(['slug' => "c$i", 'name_ar' => "قسم $i", 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]), range(1, 20));
        $cards = array_map(fn ($c) => ['title' => 'x', 'category_ids' => $c], array_chunk($ids, 4));
        $id = DB::table('home_sections')->where('type', 'categories')->value('id');
        $home = fn () => collect($this->getJson('/api/home')->json('sections'))->firstWhere('type', 'categories');
        $save = fn (array $d) => $this->postJson("/api/admin/home-sections/$id", $d + ['cards' => $cards]);

        // الافتراضي صفين، والأشكال الثانية بدون rows
        $save(['style' => 'strip'])->assertOk();
        $this->assertArrayNotHasKey('rows', $home());
        $save(['style' => 'strip-box'])->assertOk()->assertJsonPath('section.rows', 2);
        $this->assertSame(2, $home()['rows']);
        $this->get('/')->assertSee('acr cst cst-strip-box', false)->assertSee('style="--r:2;--c:10;--t:8;--d:10"', false)->assertSee('cst-d d3 d6 d8"', false)->assertSee('عرض الكل', false)->assertDontSee(' x4', false);

        // الصندوق: «مربعات صغيرة» تصميمها بطاقة مدوّرة، فالمحفوظ «الحالي» من شكل سابق = round، والشكل السابق يبقى كما هو
        $save(['box' => 'classic'])->assertOk()->assertJsonPath('section.box', 'round');
        $this->assertSame('round', $home()['box']);
        $this->get('/')->assertSee('acr cst cst-strip-box cst-bx-round', false);
        $save(['box' => 'bar'])->assertOk();
        $this->assertSame('bar', $home()['box']);
        $save(['box' => 'wide'])->assertOk()->assertJsonPath('section.box', 'wide');
        $this->get('/')->assertSee('acr cst cst-strip-box cst-bx-round cst-bx-wide', false);
        $save(['style' => 'strip'])->assertOk();
        $this->assertSame('classic', $home()['box']);   // «بعرض الشاشة» لـ«مربعات صغيرة» فقط
        $save(['style' => 'strip', 'box' => 'classic'])->assertOk();
        $this->assertSame('classic', $home()['box']);
        $save(['style' => 'strip-box'])->assertOk();

        // متحرك: «كل الأقسام» ترجع صفين. ثابت: 0 = الكل، وما زاد عن الصفوف يختفي حسب المقاس
        $save(['rows' => 3])->assertOk();
        $save([])->assertOk();
        $this->assertSame(3, $home()['rows']);
        $save(['rows' => 0])->assertOk();
        $this->assertSame(2, $home()['rows']);
        $save(['view' => 'grid', 'rows' => 2])->assertOk();
        $html = $this->get('/')->assertDontSee('cst-d ', false)->getContent();
        foreach ([' x3' => 14, ' x4' => 12, ' x6' => 8, ' x8' => 4, ' x11' => 0] as $k => $n) {
            $this->assertSame($n, preg_match_all('/class="cst-i[^"]*'.$k.'\b/', $html), $k);
        }
        $save(['rows' => 0])->assertOk()->assertJsonPath('section.rows', 0);
        $this->get('/')->assertDontSee(' x3', false);
        $save(['view' => 'scroll'])->assertOk();
        $this->assertSame(2, $home()['rows']);
        foreach ([5, -1, 'x'] as $bad) {
            $save(['rows' => $bad])->assertStatus(422);
        }
    }
}
