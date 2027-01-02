<?php

namespace Tests\Feature;

use Tests\TestCase;

/** ملفا أبل وقوقل اللذان يجعلان روابط المتجر تفتح في التطبيق (Universal Links و App Links) */
class AppLinksTest extends TestCase
{
    public function test_apple_app_site_association(): void
    {
        $r = $this->get('/.well-known/apple-app-site-association')->assertOk();

        $this->assertStringStartsWith('application/json', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('"/p/*"', $r->getContent());
        $r->assertExactJson(['applinks' => ['details' => [[
            'appIDs' => ['9FXY974VSP.com.topadstore.topad'],
            'components' => [['/' => '/p/*'], ['/' => '/c/*'], ['/' => '/b/*']],
        ]]]]);
    }

    public function test_android_assetlinks(): void
    {
        $r = $this->get('/.well-known/assetlinks.json')->assertOk();

        $this->assertStringStartsWith('application/json', $r->headers->get('Content-Type'));
        $r->assertJsonCount(1)->assertJsonPath('0.relation', ['delegate_permission/common.handle_all_urls'])
            ->assertJsonPath('0.target.namespace', 'android_app')->assertJsonPath('0.target.package_name', 'com.topadstore.app');
        $prints = $r->json('0.target.sha256_cert_fingerprints');
        $this->assertCount(4, array_unique($prints));
        foreach ($prints as $f) {
            $this->assertMatchesRegularExpression('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $f);
        }
    }
}
