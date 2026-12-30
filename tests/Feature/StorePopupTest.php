<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Settings;
use App\Services\Site;
use App\Services\StorePopup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «إعلانات popup»: نافذة أول زيارة (App\Services\StorePopup) ولوحة التحكم api/admin/popup ورابط /app */
class StorePopupTest extends TestCase
{
    use RefreshDatabase;

    private const IOS = 'https://apps.apple.com/app/id1';
    private const AND = 'https://play.google.com/store/apps/details?id=x';

    private function links(array $footer): void
    {
        app(Settings::class)->set('footer', $footer);
        Site::flush();
    }

    private function admin(string $role): void
    {
        $this->actingAs(Admin::create(['name' => 'O', 'email' => $role.'@x.com', 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]), 'admin');
    }

    private function conf(string $url = '/'): ?array
    {
        return preg_match('#id="storePopup">(.*?)</script>#s', $this->get($url)->getContent(), $m) ? json_decode($m[1], true) : null;
    }

    private function body(array $over = []): array
    {
        return $over + ['enabled' => true, 'style_m' => 'chat', 'style_d' => 'list', 'apps' => true, 'shot' => '', 'nets' => ['instagram', 'x'], 'texts' => []];
    }

    public function test_off_by_default_and_try_link(): void
    {
        $this->links(['ios_url' => self::IOS]);
        $this->assertStringNotContainsString('store-popup', $this->get('/')->getContent());
        // التجربة من اللوحة تعمل وهي مطفية، وشكل غير معروف لا يفتح شيئاً
        $this->assertSame(self::IOS, $this->conf('/?popup=photo')['ios']);
        $this->assertNull($this->conf('/?popup=zzz'));
        $this->assertNull($this->conf('/?popup[]=photo'));
    }

    public function test_save_and_show_in_store(): void
    {
        $this->links(['ios_url' => self::IOS, 'android_url' => self::AND, 'instagram' => 'shop', 'tiktok' => 'shop']);
        app(Settings::class)->set('store', ['name_ar' => 'ملك </script> المستقبل']);
        $this->admin('manager');
        $this->getJson('/api/admin/popup')->assertOk()->assertJsonPath('popup.enabled', false)->assertJsonPath('popup.style_m', 'card')
            ->assertJsonPath('popup.style_d', 'photo')->assertJsonPath('apps.ios', self::IOS)->assertJsonPath('accounts.0.url', 'https://instagram.com/shop')
            ->assertJsonPath('accounts.1.url', null);
        $this->putJson('/api/admin/popup', $this->body(['texts' => ['chat' => ['title' => ' هلا والله ']]]))->assertOk()
            ->assertJsonPath('popup.texts.chat.title', 'هلا والله')->assertJsonPath('empty', false);

        $c = $this->conf();
        $this->assertSame(['chat', 'list', true, self::AND], [$c['m'], $c['d'], $c['home'], $c['android']]);
        $this->assertSame([['instagram', 'إنستغرام', 'https://instagram.com/shop', 'صور وعروض المتجر']], $c['nets']);   // إكس بدون رابط، وتيك توك غير مفعّل
        $this->assertSame('هلا والله', $c['texts']['chat']['title']);
        $this->assertSame('خلك قريب من ملك </script> المستقبل', $c['texts']['list']['title']);
        $this->assertFalse($this->conf('/search')['home']);
        // السلة وإتمام الطلب وصفحة الروابط بدون نافذة
        foreach (['/cart', '/checkout', '/links', '/cart?popup=photo'] as $u) {
            $this->assertStringNotContainsString('storePopup', $this->get($u)->getContent(), $u);
        }
        $this->putJson('/api/admin/popup', $this->body(['enabled' => false]))->assertOk();
        $this->assertNull($this->conf());
    }

    public function test_nothing_to_show_and_bad_input(): void
    {
        $this->admin('owner');
        $this->putJson('/api/admin/popup', $this->body())->assertOk()->assertJsonPath('empty', true);
        $this->assertNull($this->conf());
        foreach ([['style_m' => 'zz'], ['nets' => ['myspace']], ['shot' => 'https://evil.test/a.png'], ['shot' => 'uploads/../../.env"'], ['texts' => ['card' => ['title' => str_repeat('ا', 61)]]]] as $bad) {
            $this->putJson('/api/admin/popup', $this->body($bad))->assertStatus(422);
        }
        // روابط Bio تُستخدم إذا روابط الفوتر فارغة
        app(Settings::class)->set('bio', ['ios_url' => self::IOS, 'links' => [['type' => 'instagram', 'enabled' => true, 'value' => 'bioshop'], ['type' => 'x', 'enabled' => false, 'value' => 'off'],
            ['type' => 'whatsapp', 'enabled' => true, 'value' => '96555555555']]]);
        app(Settings::class)->set('store', ['phone' => '+96599999999']);
        $this->assertStringContainsString('96555555555', StorePopup::accounts()['whatsapp']);   // رقم Bio قبل رقم المتجر
        $c = StorePopup::config();
        $this->assertSame(self::IOS, $c['ios']);
        $this->assertSame(['https://instagram.com/bioshop'], array_column($c['nets'], 2));
    }

    public function test_staff_cannot_save(): void
    {
        $this->admin('staff');
        $this->getJson('/api/admin/popup')->assertOk();
        $this->putJson('/api/admin/popup', $this->body())->assertForbidden();
    }

    public function test_app_link_by_device(): void
    {
        $this->links(['ios_url' => self::IOS]);
        $go = fn (string $ua) => $this->get('/app', ['User-Agent' => $ua]);
        $go('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)')->assertRedirect(self::IOS);
        $go('Mozilla/5.0 (Linux; Android 15)')->assertRedirect(url('/links'));
        $go('Mozilla/5.0 (Windows NT 10.0)')->assertRedirect(url('/links'));
        $r = $this->get('/app/qr')->assertOk();
        $this->assertStringContainsString('image/svg+xml', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('<svg', $r->getContent());
    }
}
