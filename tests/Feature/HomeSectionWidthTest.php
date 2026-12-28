<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** عرض القسم Box / Full من نافذة إضافة وتعديل القسم (config.width) */
class HomeSectionWidthTest extends TestCase
{
    use RefreshDatabase;

    private int $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cat = DB::table('categories')->insertGetId(['name_ar' => 'شواحن', 'slug' => 'chargers', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['a', 'b'] as $s) {
            $id = DB::table('products')->insertGetId(['slug' => $s, 'name_ar' => $s, 'is_visible' => true, 'category_id' => $this->cat, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $s, 'price' => 5, 'compare_at_price' => 9, 'stock_qty' => 9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'owner@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    /** الحمولة لكل نوع يُضاف من لوحة التحكم */
    private function payloads(): array
    {
        [$a, $b] = DB::table('products')->orderBy('id')->pluck('id')->all();

        return [
            'products' => ['source' => 'category', 'category_ids' => [$this->cat], 'title' => 'منتجات', 'layout' => 'grid', 'item_limit' => 8, 'style' => 'dark', 'sort' => 'best'],
            'deals' => ['type' => 'deals', 'title' => 'عروض', 'bg' => '#c7253e'],
            'tabs' => ['type' => 'tabs', 'category_ids' => [$this->cat], 'view' => 'list', 'bar' => 'folder'],
            'bundle' => ['type' => 'bundle', 'main_id' => $a, 'items' => [['id' => $b, 'mode' => 'price', 'value' => 3.5]]],
        ];
    }

    private function home(int $id): array
    {
        return collect($this->getJson('/api/home')->assertOk()->json('sections'))->firstWhere('id', $id);
    }

    public function test_every_section_type_is_box_until_full_is_chosen(): void
    {
        foreach ($this->payloads() as $type => $p) {
            $id = $this->postJson('/api/admin/home-sections', $p)->assertCreated()->assertJsonPath('section.width', 'box')->json('section.id');
            $box = $this->home($id);
            $this->assertArrayNotHasKey('width', $box, $type);

            $this->postJson("/api/admin/home-sections/$id", $p + ['width' => 'full'])->assertOk()->assertJsonPath('section.width', 'full');
            // باقي بيانات القسم كما هي (التطبيق يقرأ نفس الرد)
            $this->assertEquals($box + ['width' => 'full'], $this->home($id), $type);

            // تعديل بدون width (نسخة قديمة من الصفحة) لا يغيّر العرض
            $this->postJson("/api/admin/home-sections/$id", $p)->assertOk()->assertJsonPath('section.width', 'full');
            $this->postJson("/api/admin/home-sections/$id", $p + ['width' => 'box'])->assertOk()->assertJsonPath('section.width', 'box');
            $this->assertEquals($box, $this->home($id), $type);

            $this->postJson('/api/admin/home-sections', $p + ['width' => 'full'])->assertCreated()->assertJsonPath('section.width', 'full');
            $this->postJson("/api/admin/home-sections/$id", $p + ['width' => 'wide'])->assertStatus(422);
        }
    }

    public function test_cards_and_brands_keep_their_settings_and_reach_the_page(): void
    {
        $cards = DB::table('home_sections')->where('type', 'categories')->value('id');
        $brands = DB::table('home_sections')->where('type', 'brands')->value('id');
        $title = DB::table('home_sections')->where('id', $brands)->value('title');
        $data = ['cards' => [['title' => 'بطاقة', 'category_ids' => [$this->cat], 'subs' => [$this->cat => 'جملة']]], 'style' => 'tiles'];

        $this->postJson("/api/admin/home-sections/$cards", $data + ['width' => 'full'])->assertOk()
            ->assertJsonPath('section.width', 'full')->assertJsonPath('section.style', 'tiles')->assertJsonPath("section.cards.0.subs.{$this->cat}", 'جملة');
        $this->postJson("/api/admin/home-sections/$brands", ['width' => 'full'])->assertOk()->assertJsonPath('section.width', 'full')->assertJsonPath('section.title', $title);

        // الصفحة تصل من الخادم بعرضها، والمنتجات (box) كما هي
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="acr-wrap w-full/', $html);
        $this->assertStringContainsString('class="prow w-full brands', $html);
        $this->assertStringNotContainsString('data-full', $html);

        $this->postJson("/api/admin/home-sections/$brands", ['width' => 'box'])->assertOk();
        $this->assertNull(DB::table('home_sections')->where('id', $brands)->value('config'));
        $this->postJson("/api/admin/home-sections/$cards", $data + ['width' => 'box'])->assertOk();
        $this->assertStringNotContainsString('w-full', $this->get('/')->getContent());
    }

    public function test_full_width_is_for_phones_and_tablets_only(): void
    {
        $css = file_get_contents(public_path('css/style.css'));
        $at = strpos($css, ':is(.rows-wrap, .pd-rows) > .w-full');
        $this->assertNotFalse($at);
        $this->assertStringContainsString('@media (max-width: 1024px), (pointer: coarse) and (max-width: 1400px)', substr($css, $at - 200, 200));
    }
}
