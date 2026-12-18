<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تقليب صور المنتج داخل البطاقة في الموقع: نفس مفتاح التطبيق card_gallery ← data-cg على <html> (products.js) */
class CardGalleryWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_pages_follow_the_app_card_gallery_switch(): void
    {
        // الافتراضي: مفعّل
        $this->assertMatchesRegularExpression('/<html[^>]* data-cg>/', $this->get('/')->getContent());
        $this->assertStringContainsString(' data-cg>', $this->get('/search')->getContent());

        $this->actingAs(Admin::create(['name' => 'O', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
        $this->putJson('/api/admin/app-manage/look', ['card_gallery' => false])->assertOk();
        \App\Services\Settings::flushMemo();
        $this->assertStringNotContainsString('data-cg', $this->get('/')->getContent());

        $this->putJson('/api/admin/app-manage/look', ['card_gallery' => true])->assertOk();
        \App\Services\Settings::flushMemo();
        $this->assertStringContainsString(' data-cg>', $this->get('/')->getContent());
    }
}
