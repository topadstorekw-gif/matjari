<?php

namespace Tests\Feature;

use Tests\TestCase;

/** ملف أبل الذي يجعل روابط المتجر تفتح في تطبيق الآيفون (Universal Links) */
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
}
