<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** «شنو جهازك؟» أعلى صفحة القسم: أنواع الأجهزة وربطها بالمنتجات */
class FitDevicesTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $role = 'owner'): void
    {
        $this->actingAs(Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]), 'admin');
    }

    private function product(string $slug, int $cat, array $devices = [], bool $visible = true): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => $slug, 'is_visible' => $visible, 'category_id' => $cat, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => $slug, 'price' => 5, 'stock_qty' => 9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fit_device_product')->insert(array_map(fn ($d) => ['fit_device_id' => $d, 'product_id' => $id], $devices));

        return $id;
    }

    private function cat(string $slug): int
    {
        return DB::table('categories')->insertGetId(['slug' => $slug, 'name_ar' => $slug, 'is_active' => true]);
    }

    private function media(): int
    {
        return DB::table('media')->insertGetId(['path' => 'uploads/media/t/d.webp', 'original_name' => 'd.webp', 'mime' => 'image/webp', 'size' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function device(string $name, array $more = []): int
    {
        return $this->postJson('/api/admin/fit-devices', ['name' => $name] + $more)->assertCreated()->json('device.id');
    }

    public function test_devices_crud(): void
    {
        $this->login();
        $media = $this->media();
        $a = $this->device(' آيفون دو ', ['name_en' => 'iPhone Duo', 'media_id' => $media]);
        $b = $this->device('آيفون 18 برو ماكس');
        $this->postJson('/api/admin/fit-devices', ['name' => 'آيفون دو'])->assertStatus(422)->assertJsonPath('error.fields.name.0', 'هذا الجهاز مضاف من قبل.');
        $this->postJson('/api/admin/fit-devices', ['name' => ' '])->assertStatus(422);
        $this->getJson('/api/admin/fit-devices')->assertOk()->assertJsonPath('devices.0.name', 'آيفون دو')->assertJsonPath('devices.0.image', 'uploads/media/t/d.webp')->assertJsonPath('devices.1.image', null);

        // التعديل بدون صورة يبقي الصورة، و remove_image يحذفها، وبدون name_en يبقى
        $this->postJson("/api/admin/fit-devices/{$a}", ['name' => 'آيفون دو'])->assertOk()->assertJsonPath('device.media_id', $media)->assertJsonPath('device.name_en', 'iPhone Duo')->assertJsonPath('device.is_active', true);
        $this->postJson("/api/admin/fit-devices/{$a}", ['name' => 'آيفون دو', 'name_en' => '', 'remove_image' => true])->assertOk()->assertJsonPath('device.image', null)->assertJsonPath('device.name_en', null);
        $this->postJson("/api/admin/fit-devices/{$b}/move", ['dir' => 'up'])->assertOk()->assertJsonPath('devices.0.id', $b);
        $this->patchJson("/api/admin/fit-devices/{$b}/active", ['is_active' => false])->assertOk()->assertJsonPath('device.is_active', false);

        // الحذف لا يحذف المنتج
        $p = $this->product('case', $this->cat('c'), [$a, $b]);
        $this->deleteJson("/api/admin/fit-devices/{$a}")->assertOk();
        $this->assertSame([$b], DB::table('fit_device_product')->where('product_id', $p)->pluck('fit_device_id')->map(fn ($v) => (int) $v)->all());
        $this->deleteJson("/api/admin/fit-devices/{$a}")->assertNotFound();
    }

    public function test_staff_reads_only(): void
    {
        $this->login('staff');
        $this->getJson('/api/admin/fit-devices')->assertOk()->assertJsonPath('devices', []);
        $this->postJson('/api/admin/fit-devices', ['name' => 'x'])->assertForbidden();
    }

    public function test_deleting_media_clears_device_image(): void
    {
        $this->login();
        $media = $this->media();
        $a = $this->device('جهاز', ['media_id' => $media]);
        $this->deleteJson("/api/admin/media/{$media}")->assertSuccessful();
        $this->assertNull(DB::table('fit_devices')->where('id', $a)->value('image_url'));
    }

    public function test_product_form_keeps_devices_unless_sent(): void
    {
        $this->login();
        [$a, $b] = [$this->device('A'), $this->device('B')];
        $base = ['name_ar' => 'كفر', 'slug' => 'kfr', 'price' => 5, 'stock_qty' => 3];
        $id = $this->postJson('/api/admin/products', $base + ['device_ids' => [$a, $b, 9999]])->assertCreated()->json('product.id');
        $ids = fn () => collect($this->getJson("/api/admin/products/{$id}")->assertOk()->json('product.device_ids'))->sort()->values()->all();
        $this->assertSame([$a, $b], $ids());
        // تطبيق الإدارة القديم لا يرسل الحقل: تبقى
        $this->postJson("/api/admin/products/{$id}", $base)->assertOk();
        $this->assertSame([$a, $b], $ids());
        $copy = $this->postJson("/api/admin/products/{$id}/duplicate")->assertCreated()->json('product.device_ids');
        $this->assertEqualsCanonicalizing([$a, $b], $copy);
        $this->postJson("/api/admin/products/{$id}", $base + ['device_ids' => [$b]])->assertOk();
        $this->assertSame([$b], $ids());
        $this->postJson("/api/admin/products/{$id}", $base + ['device_ids' => []])->assertOk();
        $this->assertSame([], $ids());
    }

    public function test_category_shows_devices_of_its_products_only(): void
    {
        $this->login();
        [$a, $b, $hidden, $other] = [$this->device('A <b>'), $this->device('B', ['name_en' => 'Bee']), $this->device('H', ['is_active' => false]), $this->device('O')];
        $cat = $this->cat('cases');
        $sub = DB::table('categories')->insertGetId(['slug' => 'sub', 'name_ar' => 'sub', 'parent_id' => $cat, 'is_active' => true]);
        $p1 = $this->product('p1', $cat, [$a, $b, $hidden]);
        $p2 = $this->product('p2', $sub, [$b]);
        $p3 = $this->product('p3', $cat);
        $this->product('p4', $cat, [$other], false);
        $this->product('p5', $this->cat('else'), [$other]);
        $this->postJson("/api/admin/fit-devices/{$b}/move", ['dir' => 'up'])->assertOk();

        $r = $this->getJson('/api/categories/cases')->assertOk()->json();
        $this->assertSame([[$b, 'B', 'Bee', 2], [$a, 'A <b>', null, 1]], array_map(fn ($d) => [$d['id'], $d['name'], $d['name_en'], $d['count']], $r['devices']));
        $of = array_column($r['products'], 'devices', 'id');
        $this->assertSame([$b, $a], $of[$p1]);
        $this->assertSame([$b], $of[$p2]);
        $this->assertSame([], $of[$p3]);

        // الصفحة نفسها من الخادم
        $html = $this->get('/c/cases')->assertOk()->getContent();
        $this->assertStringContainsString('data-dev="'.$b.'"', $html);
        $this->assertStringContainsString('A &lt;b&gt;</span>', $html);
        $this->assertDoesNotMatchRegularExpression('#<section class="cg-dev"[^>]* hidden>#', $html);
        // بدون أجهزة: القسم مخفي
        DB::table('fit_device_product')->delete();
        $this->assertSame([], $this->getJson('/api/categories/cases')->json('devices'));
        $this->assertMatchesRegularExpression('#<section class="cg-dev"[^>]* hidden>#', $this->get('/c/cases')->getContent());
    }

    public function test_before_migration_nothing_breaks(): void
    {
        $this->login();
        $this->product('p1', $this->cat('cases'));
        Schema::drop('fit_device_product');
        Schema::drop('fit_devices');
        \App\Support\Has::flush();
        $r = $this->getJson('/api/categories/cases')->assertOk()->json();
        $this->assertArrayNotHasKey('devices', $r);
        $this->get('/c/cases')->assertOk();
        $this->getJson('/api/admin/fit-devices')->assertNotFound();
        $id = $this->postJson('/api/admin/products', ['name_ar' => 'كفر', 'slug' => 'kfr', 'price' => 5, 'stock_qty' => 3, 'device_ids' => [1]])->assertCreated()->json('product.id');
        $this->assertArrayNotHasKey('device_ids', $this->getJson("/api/admin/products/{$id}")->json('product'));
        (require database_path('migrations/2027_01_21_000001_fit_devices.php'))->up();
        \App\Support\Has::flush();
        $this->assertSame([], $this->getJson('/api/admin/fit-devices')->assertOk()->json('devices'));
    }
}
