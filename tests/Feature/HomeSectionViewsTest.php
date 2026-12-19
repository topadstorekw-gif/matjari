<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** طرق عرض أقسام الرئيسية الجديدة: تُختار من نموذج القسم (home_layout) أو نافذة قسم المنتجات (layout) */
class HomeSectionViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_form_views_reach_store_and_app_keeps_old_layout(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $cid = $this->postJson('/api/admin/categories', ['name_ar' => 'سماعات', 'home_layout' => 'bento'])->assertCreated()->json('category.id');
        $pid = DB::table('products')->insertGetId(['slug' => 'p1', 'name_ar' => 'سماعة', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $pid, 'sku' => 'p1', 'price' => 5, 'stock_qty' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('category_product')->insert(['product_id' => $pid, 'category_id' => $cid]);

        $block = DB::table('home_sections')->where('category_id', $cid)->first();
        $this->assertSame('bento', $block->layout);
        $this->assertSame(6, (int) $block->item_limit);
        $this->assertSame('bento', collect($this->getJson('/api/admin/categories')->json('categories'))->firstWhere('id', $cid)['home_layout']);

        $row = function () use ($block) {
            \Illuminate\Support\Facades\Cache::flush();

            return collect($this->getJson('/api/home')->json('sections'))->firstWhere('id', $block->id);
        };
        // المتجر يقرأ view، وتطبيق الجوال يبقى على carousel/grid
        $this->assertSame(['grid', 'bento'], [$row()['layout'], $row()['view']]);
        foreach (['featured' => 'grid', 'list' => 'grid', 'spot' => 'carousel', 'circles' => 'carousel', 'band' => 'carousel', 'carousel' => 'carousel', 'grid' => 'grid'] as $v => $app) {
            $this->postJson("/api/admin/categories/$cid", ['name_ar' => 'سماعات', 'home_layout' => $v])->assertOk();
            $this->assertSame([$app, $v], [$row()['layout'], $row()['view']]);
        }
        $this->postJson("/api/admin/categories/$cid", ['name_ar' => 'سماعات', 'home_layout' => 'zigzag'])->assertStatus(422);
        $this->assertSame('grid', DB::table('home_sections')->where('id', $block->id)->value('layout'));
    }

    public function test_home_section_dialog_accepts_views(): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $base = ['source' => 'latest', 'title' => 'وصل حديثاً', 'item_limit' => 8];
        $sid = $this->postJson('/api/admin/home-sections', $base + ['layout' => 'spot'])->assertCreated()->assertJsonPath('section.layout', 'spot')->json('section.id');
        $this->postJson("/api/admin/home-sections/$sid", $base + ['layout' => 'circles'])->assertOk()->assertJsonPath('section.layout', 'circles');
        $this->postJson("/api/admin/home-sections/$sid", $base + ['layout' => 'wave'])->assertStatus(422)
            ->assertJsonPath('error.fields.layout.0', 'طريقة العرض غير معروفة.');
    }
}
