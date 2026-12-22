<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تحديد العلامات التجارية في الرئيسية وترتيبها (واجهة المتجر ← العلامات التجارية): home في /api/brands والترتيب نفسه للموقع والتطبيق */
class HomeBrandsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => $role.'@x.com', 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_pick_and_order_home_brands(): void
    {
        DB::table('brands')->delete();
        $id = [];
        foreach (range(1, 10) as $i) {
            $id[$i] = DB::table('brands')->insertGetId(['slug' => "b$i", 'name' => "B$i", 'name_ar' => "ع$i", 'is_active' => $i !== 2, 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }
        $public = fn () => collect($this->getJson('/api/brands')->assertOk()->json('brands'));
        $home = fn () => $public()->where('home', true)->pluck('slug')->all();

        // قبل أي تحديد: أول 8 ظاهرة كما كانت (b2 مخفية)
        $this->assertSame(['b1', 'b3', 'b4', 'b5', 'b6', 'b7', 'b8', 'b9'], $home());
        $this->putJson('/api/admin/brands/home', ['ids' => [$id[1]]])->assertUnauthorized();

        $this->actingAs($this->admin(), 'admin');
        $this->assertSame(8, collect($this->getJson('/api/admin/brands')->json('brands'))->where('home', true)->count());

        // المحددة أولاً بترتيبها، ثم الباقي بترتيبه القديم
        $r = $this->putJson('/api/admin/brands/home', ['ids' => [$id[10], $id[4], $id[2], 999999]])->assertOk()->json('brands');
        $this->assertSame(['b10', 'b4', 'b2', 'b1', 'b3', 'b5', 'b6', 'b7', 'b8', 'b9'], array_column($r, 'slug'));
        $this->assertSame(['b10', 'b4'], $home());   // المخفية لا تظهر للعميل
        $this->assertSame(['b10', 'b4', 'b1', 'b3', 'b5', 'b6', 'b7', 'b8', 'b9'], $public()->pluck('slug')->all());
        $this->patchJson("/api/admin/brands/{$id[2]}/active", ['is_active' => true])->assertOk();
        $this->assertSame(['b10', 'b4', 'b2'], $home());

        // علامة جديدة لا تظهر حتى تُحدد، والسهم في صفحة العلامات يغيّر نفس الترتيب
        $new = $this->postJson('/api/admin/brands', ['name' => 'New', 'name_ar' => 'جديدة'])->assertCreated()->json('brand.id');
        $this->assertSame(['b10', 'b4', 'b2'], $home());
        $this->postJson("/api/admin/brands/{$id[4]}/move", ['dir' => 'up'])->assertOk();
        $this->assertSame(['b4', 'b10', 'b2'], $home());

        // أكثر من 8
        $this->putJson('/api/admin/brands/home', ['ids' => [$new, ...array_values($id)]])->assertOk();
        $this->assertCount(11, $home());
        $this->assertSame('new', $home()[0]);
        $this->deleteJson("/api/admin/brands/$new")->assertOk();
        $this->assertCount(10, $home());

        // بدون تحديد
        $this->putJson('/api/admin/brands/home', ['ids' => []])->assertOk();
        $this->assertSame([], $home());
        $this->putJson('/api/admin/brands/home', [])->assertStatus(422);

        $this->actingAs($this->admin('staff'), 'admin');
        $this->putJson('/api/admin/brands/home', ['ids' => [$id[1]]])->assertForbidden();
        $this->assertSame([], $home());
    }

    /** شكل قسم العلامات: اختيار واحد يغيّر الموقع (كلاس من الخادم) والتطبيق (/api/home) */
    public function test_home_brands_style(): void
    {
        DB::table('home_sections')->delete();
        DB::table('home_sections')->insert(['type' => 'brands', 'title' => 'العلامات', 'is_active' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('brands')->insertGetId(['slug' => 'z1', 'name' => 'Z1', 'name_ar' => 'ز1', 'is_active' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $app = fn () => collect($this->getJson('/api/home')->assertOk()->json('sections'))->firstWhere('type', 'brands')['style'];

        // قبل الاختيار: الشكل الحالي بدون أي تغيير
        $this->assertSame('classic', $app());
        $this->get('/')->assertOk()->assertSee('<section class="prow brands" ', false);
        $this->putJson('/api/admin/brands/home-style', ['style' => 'wide'])->assertUnauthorized();

        $this->actingAs($this->admin(), 'admin');
        $this->getJson('/api/admin/brands')->assertJsonPath('home_style', 'classic');
        $this->putJson('/api/admin/brands/home', ['ids' => [$id]])->assertOk();
        foreach (['posters', 'mosaic', 'wide'] as $style) {
            $this->putJson('/api/admin/brands/home-style', ['style' => $style])->assertOk()->assertJsonPath('home_style', $style);
            $this->assertSame($style, $app());
            $this->get('/')->assertOk()->assertSee('<section class="prow brands brs brs-'.$style.'" ', false);
        }

        // الشكل والتحديد لا يمسح أحدهما الآخر
        $this->assertSame(['z1'], collect($this->getJson('/api/brands')->json('brands'))->where('home', true)->pluck('slug')->values()->all());
        $this->putJson('/api/admin/brands/home', ['ids' => []])->assertOk()->assertJsonPath('home_style', 'wide');
        $this->assertSame('wide', $app());

        $this->putJson('/api/admin/brands/home-style', ['style' => 'x'])->assertStatus(422);
        $this->putJson('/api/admin/brands/home-style', [])->assertStatus(422);
        $this->putJson('/api/admin/brands/home-style', ['style' => 'classic'])->assertOk();
        $this->get('/')->assertSee('<section class="prow brands" ', false);

        $this->actingAs($this->admin('staff'), 'admin');
        $this->putJson('/api/admin/brands/home-style', ['style' => 'mosaic'])->assertForbidden();
        $this->assertSame('classic', $app());
    }
}
