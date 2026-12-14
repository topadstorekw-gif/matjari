<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\SuperProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «المنتج الخارق»: تنظيف البلوكات، الحفظ من محرر المنتج، العرض في المتجر، FAQPage، النسخ من منتج آخر */
class SuperProductTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function base(array $over = []): array
    {
        return $over + ['name_ar' => 'جوال خارق', 'price' => 100, 'stock_qty' => 5, 'is_visible' => true];
    }

    private function blocks(): array
    {
        return [
            ['type' => 'hero', 'theme' => 'dark', 'image' => '/uploads/media/a.jpg', 'title' => 'قوة', 'text' => "سطر\nسطر"],
            ['type' => 'icons', 'items' => [['icon' => 'cpu', 'title' => 'معالج'], ['icon' => 'nope', 'title' => 'x']]],
            ['type' => 'faq', 'title' => 'الأسئلة', 'items' => [['q' => 'كم الكفالة؟', 'a' => 'سنتين'], ['q' => 'بدون جواب', 'a' => '']]],
            ['type' => 'specs', 'hidden' => true, 'rows' => [['k' => 'الرام', 'v' => '16GB']]],
            ['type' => 'video', 'url' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ'],
            ['type' => 'stats', 'items' => []],   // فارغ ← لا يظهر في المتجر
        ];
    }

    public function test_clean_sanitizes_blocks(): void
    {
        $c = SuperProduct::clean(['enabled' => 1, 'blocks' => [
            ['type' => 'evil', 'title' => 'x'],
            ['type' => 'hero', 'id' => 'BAD ID', 'theme' => 'neon', 'color' => 'red', 'image' => 'javascript:alert(1)', 'layout' => 'zzz', 'title' => str_repeat('ا', 300), 'extra' => 'x'],
            ['type' => 'split', 'image' => 'uploads/media/b.jpg', 'points' => ['أ', '', 'ب'], 'side' => 'left'],
            ['type' => 'hotspots', 'image' => 'https://cdn.x.com/a.png', 'points' => [['x' => 150, 'y' => -5, 'title' => 'نقطة']]],
            ['type' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ?t=3'],
            ['type' => 'video', 'url' => 'https://evil.com/a.exe'],
            ['type' => 'icons', 'theme' => 'brand', 'color' => '#FF9900', 'items' => [['icon' => 'cpu', 'title' => '<b>x</b>']]],
        ]]);

        $this->assertTrue($c['enabled']);
        $this->assertTrue($c['animate']);
        $this->assertCount(6, $c['blocks']);   // النوع المجهول يُحذف
        [$hero, $split, $hs, $yt, $bad, $icons] = $c['blocks'];
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $hero['id']);
        $this->assertSame('light', $hero['theme']);
        $this->assertNull($hero['color']);
        $this->assertNull($hero['image']);
        $this->assertSame('over', $hero['layout']);
        $this->assertSame(160, mb_strlen($hero['title']));
        $this->assertArrayNotHasKey('extra', $hero);
        $this->assertSame('uploads/media/b.jpg', $split['image']);
        $this->assertSame(['أ', 'ب'], $split['points']);
        $this->assertSame('left', $split['side']);
        $this->assertEquals(['x' => 100, 'y' => 0], array_intersect_key($hs['points'][0], ['x' => 1, 'y' => 1]));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $yt['url']);
        $this->assertNull($bad['url']);
        $this->assertSame('#ff9900', $icons['color']);
        $this->assertSame('<b>x</b>', $icons['items'][0]['title']);   // نص فقط: المتجر يهرّبه عند العرض
    }

    public function test_save_show_store_and_faq_schema(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $id = $this->postJson('/api/admin/products', $this->base(['super' => ['enabled' => true, 'sticky' => false, 'blocks' => $this->blocks()]]))
            ->assertCreated()->json('product.id');

        $p = $this->getJson("/api/admin/products/$id")->assertOk()->json('product');
        $this->assertTrue($p['super']['enabled']);
        $this->assertFalse($p['super']['sticky']);
        $this->assertCount(6, $p['super']['blocks']);   // اللوحة ترى كل شيء حتى المخفي والفارغ
        $this->assertSame('check', $p['super']['blocks'][1]['items'][1]['icon']);

        // المتجر: بدون المخفي والفارغ
        $store = \App\Http\Controllers\StoreProductController::data(DB::table('products')->where('id', $id)->value('slug'));
        $this->assertSame(['hero', 'icons', 'faq', 'video'], array_column($store['super']['blocks'], 'type'));
        $this->assertArrayNotHasKey('hidden', $store['super']['blocks'][0]);
        $this->assertFalse($store['super']['sticky']);

        $html = $this->get('/p/'.DB::table('products')->where('id', $id)->value('slug'))->assertOk()->getContent();
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('كم الكفالة؟', $html);
        $this->assertStringNotContainsString('بدون جواب","acceptedAnswer', $html);
        $this->assertStringContainsString('js/super-product.js', $html);

        // الإيقاف: يبقى محفوظاً للوحة لكن لا يظهر في المتجر
        $this->postJson("/api/admin/products/$id", $this->base(['super' => ['enabled' => false, 'blocks' => $this->blocks()]]))->assertOk();
        $this->assertFalse($this->getJson("/api/admin/products/$id")->json('product.super.enabled'));
        $slug = DB::table('products')->where('id', $id)->value('slug');
        $this->assertNull(\App\Http\Controllers\StoreProductController::data($slug)['super']);
        $this->assertStringNotContainsString('FAQPage', $this->get("/p/$slug")->getContent());

        // بدون بلوكات = يُمسح، وطلب بدون حقل super لا يلمسه
        $this->postJson("/api/admin/products/$id", $this->base(['super' => ['enabled' => true, 'blocks' => $this->blocks()]]))->assertOk();
        $this->patchJson("/api/admin/products/$id/quick", ['price' => 90, 'stock_qty' => 5])->assertOk();
        $this->postJson("/api/admin/products/$id", $this->base())->assertOk();
        $this->assertNotNull(DB::table('products')->where('id', $id)->value('super_content'));
        $this->postJson("/api/admin/products/$id", $this->base(['super' => ['enabled' => true, 'blocks' => []]]))->assertOk();
        $this->assertNull(DB::table('products')->where('id', $id)->value('super_content'));
    }

    public function test_sources_and_duplicate_copy_blocks(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $a = $this->postJson('/api/admin/products', $this->base(['name_ar' => 'منتج أ', 'super' => ['enabled' => true, 'blocks' => $this->blocks()]]))->json('product.id');
        $this->postJson('/api/admin/products', $this->base(['name_ar' => 'منتج ب']))->assertCreated();

        $src = $this->getJson('/api/admin/products/super-sources')->assertOk()->json('products');
        $this->assertSame([$a], array_column($src, 'id'));
        $this->assertSame(6, $src[0]['blocks']);
        $this->assertSame([], $this->getJson('/api/admin/products/super-sources?q=zzz')->json('products'));

        $dup = $this->postJson("/api/admin/products/$a/duplicate")->assertCreated()->json('product');
        $this->assertCount(6, $dup['super']['blocks']);

        // الموظف يقرأ فقط
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/products/super-sources')->assertOk();
        $this->postJson("/api/admin/products/$a", $this->base(['super' => ['enabled' => true, 'blocks' => []]]))->assertForbidden();
    }
}
