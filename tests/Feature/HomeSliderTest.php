<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** سلايدر الصفحة الرئيسية: الحفظ من اللوحة والرسم من الخادم */
class HomeSliderTest extends TestCase
{
    use RefreshDatabase;

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        @mkdir(public_path('uploads/media/test'), 0777, true);
        foreach (['d' => [1600, 500], 't' => [1200, 450], 'm' => [800, 400], 'x' => [1600, 500]] as $k => [$w, $h]) {
            $path = "uploads/media/test/slide-$k.webp";
            $im = imagecreatetruecolor($w, $h);
            imagewebp($im, public_path($path), 50);
            $this->files[$k] = $path;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink(public_path($f));
        }
        @rmdir(public_path('uploads/media/test'));
        parent::tearDown();
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    private function img(string $k): array
    {
        return ['url' => $this->files[$k]];
    }

    public function test_save_validate_and_render(): void
    {
        $this->assertStringNotContainsString('homeSlider', $this->get('/')->getContent());

        $cat = DB::table('categories')->insertGetId(['slug' => 'gaming', 'name_ar' => 'ألعاب', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $hidden = DB::table('categories')->insertGetId(['slug' => 'old', 'name_ar' => 'قديم', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin(), 'admin');
        $this->getJson('/api/admin/slider')->assertOk()->assertJsonPath('sizes.desktop.w', 1600)->assertJsonPath('sizes.mobile.h', 400);

        $body = fn (array $slides, array $over = []) => $over + ['enabled' => true, 'autoplay' => true, 'interval' => 5, 'slides' => $slides];
        $s1 = ['active' => true, 'alt' => 'عرض الألعاب', 'image' => ['desktop' => $this->img('d'), 'tablet' => $this->img('t'), 'mobile' => $this->img('m')], 'link_type' => 'category', 'link_id' => $cat];
        $s2 = ['active' => true, 'alt' => '', 'image' => ['desktop' => $this->img('x')], 'link_type' => 'category', 'link_id' => $hidden];
        $s3 = ['active' => true, 'alt' => 'خارجي', 'image' => ['desktop' => $this->img('x')], 'link_type' => 'url', 'link_url' => 'https://example.com/a', 'new_tab' => true];
        $off = ['active' => false, 'alt' => 'متوقفة', 'image' => ['desktop' => $this->img('x')], 'link_type' => 'none'];

        // أخطاء
        $this->putJson('/api/admin/slider', $body([['image' => [], 'link_type' => 'none']]))->assertStatus(422);
        $this->putJson('/api/admin/slider', $body([['image' => ['desktop' => ['url' => '../.env']], 'link_type' => 'none']]))->assertStatus(422);
        $this->putJson('/api/admin/slider', $body([['image' => ['desktop' => ['url' => 'uploads/media/test/missing.webp']], 'link_type' => 'none']]))->assertStatus(422);
        $this->putJson('/api/admin/slider', $body([['image' => ['desktop' => $this->img('d')], 'link_type' => 'product', 'link_id' => 999]]))->assertStatus(422);
        $this->putJson('/api/admin/slider', $body([['image' => ['desktop' => $this->img('d')], 'link_type' => 'url', 'link_url' => 'javascript:alert(1)']]))->assertStatus(422);
        $this->putJson('/api/admin/slider', $body([], ['interval' => 1]))->assertStatus(422);

        $saved = $this->putJson('/api/admin/slider', $body([$s1, $s2, $s3, $off]))->assertOk()->json('slider');
        $this->assertCount(4, $saved['slides']);
        $this->assertSame(1600, $saved['slides'][0]['image']['desktop']['w']);   // الأبعاد تُقرأ من الصورة
        $this->assertNotEmpty($saved['slides'][0]['id']);

        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('id="homeSlider"', $html);
        $this->assertSame(3, substr_count($html, 'class="hs-slide"'));                  // المتوقفة لا تظهر
        $this->assertStringContainsString('href="/c/gaming"', $html);
        $this->assertStringContainsString('<div class="hs-slide" role="group"', $html);  // قسم مخفي = بدون رابط
        $this->assertStringContainsString('href="https://example.com/a" target="_blank" rel="noopener"', $html);
        $this->assertSame(1, substr_count($html, 'fetchpriority="high" draggable'));     // أول صورة فقط
        $this->assertSame(2, substr_count($html, 'loading="lazy" draggable'));
        $this->assertStringContainsString('srcset="/'.$this->files['m'].'"', $html);
        // preload بعد viewport، لكل شاشة صورتها
        $this->assertMatchesRegularExpression('~name="viewport"[^>]*>\s*<link rel="preload" as="image" href="/'.preg_quote($this->files['d'], '~').'" media="\(min-width: 1024px\)"~', $html);
        $this->assertStringContainsString('data-autoplay="5"', $html);
        $this->assertStringContainsString('data-fit-t data-fit-m', $html);   // بدون صورة جوال: تُعرض كاملة

        $this->getJson('/api/home')->assertOk()->assertJsonPath('slider.slides.0.link', '/c/gaming')->assertJsonCount(3, 'slider.slides')
            ->assertJsonPath('slider.slides.0.fit', fn ($f) => is_array($f) && array_key_exists('mobile', $f));

        // صورة محذوفة من الوسائط: الشريحة تختفي بدل صورة مكسورة
        unlink(public_path($this->files['x']));
        $this->assertSame(1, substr_count($this->get('/')->getContent(), 'class="hs-slide"'));

        // الحركة والظل
        $this->assertStringContainsString('data-effect="slide"', $html);
        $this->putJson('/api/admin/slider', $body([$s1], ['effect' => 'spin']))->assertStatus(422);
        $this->putJson('/api/admin/slider', $body([$s1], ['shadow' => ['enabled' => true, 'strength' => 50, 'color' => 'red;x']]))->assertStatus(422);
        $this->putJson('/api/admin/slider', $body([$s1], ['shadow' => ['enabled' => true, 'strength' => 150, 'color' => '#000000']]))->assertStatus(422);
        $this->putJson('/api/admin/slider', $body([$s1], ['effect' => 'cube', 'shadow' => ['enabled' => true, 'strength' => 100, 'color' => '#FF9900']]))
            ->assertOk()->assertJsonPath('slider.effect', 'cube')->assertJsonPath('slider.shadow.color', '#ff9900');
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('data-effect="cube" style="--hs-sh: 0 16px 36px -5px rgba(255,153,0,0.63)"', $html);
        $this->getJson('/api/home')->assertJsonPath('slider.effect', 'cube')
            ->assertJsonPath('slider.shadow', ['enabled' => true, 'strength' => 100, 'color' => '#ff9900']);   // نفس ظل الموقع في التطبيق
        // حفظ بدون الحقلين (نسخة قديمة من اللوحة/التطبيق) يبقي القيم
        $this->putJson('/api/admin/slider', $body([$s1]))->assertOk()->assertJsonPath('slider.effect', 'cube');
        $this->putJson('/api/admin/slider', $body([$s1], ['shadow' => ['enabled' => false, 'strength' => 10, 'color' => '#000000']]))->assertOk();
        $this->assertStringContainsString('style="--hs-sh: none"', $this->get('/')->getContent());

        $this->putJson('/api/admin/slider', $body([$s1], ['enabled' => false]))->assertOk();
        $this->assertStringNotContainsString('homeSlider', $this->get('/')->getContent());
    }

    public function test_staff_can_view_only(): void
    {
        $this->getJson('/api/admin/slider')->assertUnauthorized();
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/slider')->assertOk();
        $this->putJson('/api/admin/slider', ['enabled' => true, 'autoplay' => true, 'interval' => 5, 'slides' => []])->assertForbidden();
    }
}
