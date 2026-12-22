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
}
