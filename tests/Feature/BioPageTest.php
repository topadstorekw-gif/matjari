<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** صفحة Bio (/links) + إعداداتها في لوحة التحكم ← الإعدادات ← صفحة Bio */
class BioPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    /** بيانات الصفحة كما وضعها الخادم في window.LINKS_CONFIG */
    private function config(string $html): array
    {
        $this->assertSame(1, preg_match('#window\.LINKS_CONFIG=(.+?);</script>#s', $html, $m));

        return json_decode($m[1], true);
    }

    /** أخطاء التحقق بصيغة المشروع: error.fields */
    private function assertErrors($r, array $keys): void
    {
        $r->assertStatus(422);
        foreach ($keys as $k) {
            $this->assertArrayHasKey($k, $r->json('error.fields') ?? [], "لا يوجد خطأ للحقل {$k}");
        }
    }

    private function body(array $over = []): array
    {
        return array_replace(Settings::DEFAULTS['bio'], $over);
    }

    public function test_default_page_uses_store_name_and_hides_links_without_value(): void
    {
        app(Settings::class)->set('store', ['name_ar' => 'توب اد', 'phone' => '+96551234567']);
        $r = $this->get('/links')->assertOk();
        $this->assertStringContainsString('<title>توب اد | روابطنا</title>', $r->getContent());
        $this->assertStringNotContainsString('links-config.js', $r->getContent());
        $c = $this->config($r->getContent());
        $this->assertSame('توب اد', $c['store']['name']['ar']);
        $this->assertSame('/images/store-logo.png', $c['store']['logo']);
        $this->assertCount(4, $c['store']['showcase']);
        // واتساب والاتصال من رقم المتجر، والموقع وإنستغرام بدون قيمة فلا يظهران
        $types = array_column($c['contact']['items'], 'type');
        $this->assertSame(['whatsapp', 'phone'], $types);
        $this->assertSame('https://wa.me/96551234567', $c['contact']['items'][0]['url']);
        $this->assertSame('tel:+96551234567', $c['contact']['items'][1]['url']);
        $this->assertSame('+96551234567', $c['contact']['items'][1]['sub']['ar']);
        $this->assertTrue($c['contact']['items'][1]['ltrSub']);
        // التطبيق بدون روابط لا يظهر
        $this->assertNull($c['apps']);
    }

    public function test_owner_saves_everything_and_page_follows(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $r = $this->getJson('/api/admin/bio')->assertOk();
        $this->assertArrayHasKey('whatsapp', $r->json('types'));
        $this->assertSame(url('/links'), $r->json('url'));

        $body = $this->body([
            'name' => 'متجر <b>التجربة</b>', 'name_en' => 'Test Store', 'tagline' => 'وصف جديد', 'logo' => 'uploads/media/logo.png',
            'verified' => false, 'lang_switch' => false,
            'perks' => [['icon' => 'gift', 'text' => 'هدية مع كل طلب', 'text_en' => '']],
            'shop_label' => 'اطلب الآن', 'shop_url' => '/deals', 'showcase' => ['uploads/media/a.webp'],
            'contact_title' => 'كلمنا',
            'links' => [
                ['type' => 'instagram', 'enabled' => true, 'value' => 'https://instagram.com/topad/', 'label' => 'إنستغرام', 'label_en' => '', 'sub' => '', 'sub_en' => ''],
                ['type' => 'location', 'enabled' => true, 'value' => 'https://maps.app.goo.gl/abc', 'label' => 'المحل', 'label_en' => 'Shop', 'sub' => 'الري', 'sub_en' => ''],
                ['type' => 'tiktok', 'enabled' => false, 'value' => 'topad', 'label' => 'تيك توك', 'label_en' => '', 'sub' => '', 'sub_en' => ''],
            ],
            'apps_title' => 'تطبيقنا', 'ios_url' => 'https://apps.apple.com/app/id1', 'android_url' => '', 'apps_icon' => 'uploads/media/icon.png',
            'footer_text' => 'شكراً لزيارتك',
        ]);
        $this->putJson('/api/admin/bio', $body)->assertOk()->assertJsonPath('bio.shop_url', '/deals')->assertJsonPath('message', 'تم حفظ صفحة Bio.');
        $this->assertDatabaseHas('audit_log', ['action' => 'settings.bio']);

        $c = $this->config($this->get('/links')->assertOk()->getContent());
        $this->assertSame('متجر <b>التجربة</b>', $c['store']['name']['ar']);
        $this->assertSame('Test Store', $c['store']['name']['en']);
        $this->assertSame('/uploads/media/logo.png', $c['store']['logo']);
        $this->assertFalse($c['store']['verified']);
        $this->assertFalse($c['showLangSwitch']);
        $this->assertSame([['icon' => 'gift', 'ar' => 'هدية مع كل طلب', 'en' => 'هدية مع كل طلب']], $c['store']['perks']);
        $this->assertSame(['/uploads/media/a.webp'], $c['store']['showcase']);
        $this->assertSame('/deals', $c['shop']['url']);
        $this->assertSame('اطلب الآن', $c['shop']['label']['ar']);
        $this->assertSame('كلمنا', $c['contact']['title']['ar']);
        // الترتيب محفوظ، والمتوقف لا يظهر
        $this->assertSame(['instagram', 'location'], array_column($c['contact']['items'], 'type'));
        $this->assertSame('https://instagram.com/topad/', $c['contact']['items'][0]['url']);
        $this->assertSame('@topad', $c['contact']['items'][0]['sub']['ar']);
        $this->assertSame('Shop', $c['contact']['items'][1]['label']['en']);
        $this->assertSame('/uploads/media/icon.png', $c['apps']['icon']);
        $this->assertNotNull($c['apps']['ios']);
        $this->assertNull($c['apps']['android']);
        $this->assertSame('شكراً لزيارتك', $c['ui']['rights']['ar']);
        // HTML في الاسم لا يكسر الصفحة (يُرسل كنص داخل JSON)
        $this->assertStringNotContainsString('<b>التجربة', $this->get('/links')->getContent());
    }

    public function test_validation_messages(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $link = fn ($type, $value, $enabled = true) => ['type' => $type, 'enabled' => $enabled, 'value' => $value, 'label' => 'زر', 'label_en' => '', 'sub' => '', 'sub_en' => ''];
        $this->assertErrors($this->putJson('/api/admin/bio', $this->body(['links' => [$link('whatsapp', '12'), $link('location', 'javascript:alert(1)'), $link('email', 'not-mail')]])),
            ['links.0.value', 'links.1.value', 'links.2.value']);
        // زر مفعّل بدون قيمة ولا يوجد رقم في إعدادات المتجر: يُحفظ لكنه لا يظهر في الصفحة
        $this->putJson('/api/admin/bio', $this->body(['links' => [$link('phone', ''), $link('email', 'a@b.co')]]))->assertOk();
        $c = $this->config($this->get('/links')->getContent());
        $this->assertSame(['email'], array_column($c['contact']['items'], 'type'));
        $this->assertSame('mailto:a@b.co', $c['contact']['items'][0]['url']);
        $this->assertErrors($this->putJson('/api/admin/bio', $this->body(['ios_url' => 'http://x.com', 'shop_url' => 'javascript:x', 'logo' => '../../.env'])), ['ios_url', 'shop_url', 'logo']);
        $perk = ['icon' => 'star', 'text' => 'x', 'text_en' => ''];
        $this->assertErrors($this->putJson('/api/admin/bio', $this->body(['perks' => array_fill(0, 5, $perk)])), ['perks']);
        $this->assertErrors($this->putJson('/api/admin/bio', $this->body(['links' => [['type' => 'bad'] + $link('link', '/x')]])), ['links.0.type']);
    }

    public function test_disabled_page_redirects_but_admin_can_preview(): void
    {
        $this->actingAs($this->admin(), 'admin')->putJson('/api/admin/bio', $this->body(['enabled' => false]))->assertOk();
        $this->get('/links?preview=1')->assertOk();
        auth('admin')->logout();
        $this->get('/links')->assertRedirect('/');
        $this->get('/links?preview=1')->assertRedirect('/');
    }

    public function test_preview_returns_config_without_saving(): void
    {
        $this->actingAs($this->admin('staff'), 'admin');
        $r = $this->postJson('/api/admin/bio/preview', ['name' => 'معاينة', 'shop_enabled' => false, 'shop_url' => 'javascript:x', 'showcase' => ['../secret', 'images/a.webp'], 'links' => 'bad'])->assertOk();
        $this->assertSame('معاينة', $r->json('config.store.name.ar'));
        $this->assertNull($r->json('config.shop'));
        $this->assertSame(['/images/a.webp'], $r->json('config.store.showcase'));
        $this->assertNull($r->json('config.contact'));
        $this->assertSame('', app(Settings::class)->get('bio')['name']);
    }

    public function test_staff_can_view_but_not_save_and_guests_are_blocked(): void
    {
        $this->getJson('/api/admin/bio')->assertUnauthorized();
        $this->postJson('/api/admin/bio/preview', [])->assertUnauthorized();
        $this->actingAs($this->admin('staff'), 'admin');
        $this->getJson('/api/admin/bio')->assertOk();
        $this->putJson('/api/admin/bio', $this->body())->assertForbidden();
    }
}
