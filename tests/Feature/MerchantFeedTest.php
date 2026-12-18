<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Merchant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Google Merchant Center: ملف المنتجات + الشحن والاسترجاع في Schema المنتج + إعدادات اللوحة */
class MerchantFeedTest extends TestCase
{
    use RefreshDatabase;

    private int $pid;

    protected function setUp(): void
    {
        parent::setUp();
        $cat = DB::table('categories')->insertGetId(['name_ar' => 'سماعات', 'slug' => 'headphones', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $brand = DB::table('brands')->insertGetId(['name' => 'Sony', 'slug' => 'sony', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $mk = function (string $slug, bool $visible = true, bool $img = true, float $price = 12.5, ?float $old = 15, int $stock = 4) use ($cat, $brand) {
            $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => "سماعة <b>{$slug}</b> & ستيريو", 'description_ar' => '<p>وصف <strong>رائع</strong></p><ul><li>بلوتوث</li></ul>',
                'category_id' => $cat, 'brand_id' => $brand, 'is_visible' => $visible, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('product_variants')->insert(['product_id' => $id, 'sku' => "SKU-{$slug}", 'price' => $price, 'compare_at_price' => $old, 'stock_qty' => $stock, 'weight_grams' => 300, 'created_at' => now(), 'updated_at' => now()]);
            if ($img) {
                DB::table('product_images')->insert([['product_id' => $id, 'url' => "uploads/{$slug}-1.webp", 'sort_order' => 0], ['product_id' => $id, 'url' => "uploads/{$slug}-2.webp", 'sort_order' => 1]]);
            }

            return $id;
        };
        $this->pid = $mk('wh-1000');
        $mk('no-img', true, false);
        $mk('hidden', false);
        $mk('out', true, true, 5, null, 0);
    }

    /** صور المنتج الإضافية في قوائم المنتجات (تقليب الصور داخل بطاقة التطبيق) */
    public function test_listing_products_include_gallery_images(): void
    {
        $by = fn ($res) => collect($res->assertOk()->json('products'))->keyBy('slug');
        $cat = $by($this->getJson('/api/categories/headphones'));
        $this->assertSame(['uploads/wh-1000-1.webp', 'uploads/wh-1000-2.webp'], $cat['wh-1000']['images']);
        $this->assertSame([], $cat['no-img']['images']);
        $this->assertSame('uploads/wh-1000-1.webp', $cat['wh-1000']['image']);
        DB::table('product_images')->insert(['product_id' => $this->pid, 'url' => 'uploads/wh-1000-1.webp', 'sort_order' => 2]);
        $this->assertCount(2, $by($this->getJson('/api/categories/headphones'))['wh-1000']['images']);
        $this->assertCount(2, $by($this->getJson('/api/brands/sony'))['wh-1000']['images']);
        $this->assertCount(2, $by($this->getJson('/api/deals'))['wh-1000']['images']);
        // الرئيسية وصفوف صفحة المنتج و«الأكثر مبيعاً» في السلة الفارغة (ProductBlocks::cards)
        $home = collect(\App\Http\Controllers\Admin\HomeSectionController::products((object) ['type' => 'products', 'source' => 'latest', 'item_limit' => 12]))->keyBy('slug');
        $this->assertSame(['uploads/wh-1000-1.webp', 'uploads/wh-1000-2.webp'], $home['wh-1000']['images']);
        $this->assertSame([], $home['no-img']['images']);
        $cards = collect(\App\Services\ProductBlocks::cards([$this->pid]))->keyBy('slug');
        $this->assertSame(['uploads/wh-1000-1.webp', 'uploads/wh-1000-2.webp'], $cards['wh-1000']['images']);
        $this->assertCount(2, $by($this->getJson('/api/recommend?limit=12'))['wh-1000']['images']);
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A', 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_eta_parsing(): void
    {
        $this->assertSame([1, 1], Merchant::etaDays('خلال 24 ساعة', [9, 9]));
        $this->assertSame([0, 1], Merchant::etaDays('خلال 3-4 ساعات', [9, 9]));
        $this->assertSame([3, 5], Merchant::etaDays('خلال 3-5 أيام عمل', [9, 9]));
        $this->assertSame([2, 4], Merchant::etaDays('٢-٤ أيام', [9, 9]));
        $this->assertSame([7, 14], Merchant::etaDays('1-2 أسبوع', [9, 9]));
        $this->assertSame([9, 9], Merchant::etaDays('قريباً', [9, 9]));
    }

    public function test_feed_lists_valid_products_with_sale_price_and_kuwait_shipping(): void
    {
        $r = $this->get('/feeds/google.xml')->assertOk();
        $this->assertStringStartsWith('application/xml', $r->headers->get('Content-Type'));
        $xml = simplexml_load_string($r->getContent());
        $this->assertNotFalse($xml);
        $items = $xml->channel->item;
        $this->assertCount(2, $items);   // بدون المخفي وبدون الذي لا صورة له
        $g = $items[0]->children('http://base.google.com/ns/1.0');
        $this->assertSame((string) $this->pid, (string) $g->id);
        $this->assertSame('سماعة wh-1000 & ستيريو', (string) $g->title);
        $this->assertSame('وصف رائع بلوتوث', (string) $g->description);
        $this->assertSame(url('/p/wh-1000'), (string) $g->link);
        $this->assertSame(url('/uploads/wh-1000-1.webp'), (string) $g->image_link);
        $this->assertSame(url('/uploads/wh-1000-2.webp'), (string) $g->additional_image_link);
        $this->assertSame('15.000 KWD', (string) $g->price);
        $this->assertSame('12.500 KWD', (string) $g->sale_price);
        $this->assertSame('in_stock', (string) $g->availability);
        $this->assertSame('Sony', (string) $g->brand);
        $this->assertSame('سماعات', (string) $g->product_type);
        $this->assertSame('KW', (string) $g->shipping->country);
        $this->assertSame('2.000 KWD', (string) $g->shipping->price);   // أرخص طريقة (عادي)
        $this->assertSame('1', (string) $g->shipping->max_transit_time);
        $g2 = $items[1]->children('http://base.google.com/ns/1.0');
        $this->assertSame('out_of_stock', (string) $g2->availability);
        $this->assertSame('5.000 KWD', (string) $g2->price);
        $this->assertSame(0, $g2->sale_price->count());
    }

    public function test_free_shipping_over_threshold(): void
    {
        $sh = app(\App\Services\Settings::class)->get('shipping');
        $sh['kw']['free_over'] = 10;
        app(\App\Services\Settings::class)->set('shipping', $sh);
        $g = simplexml_load_string($this->get('/feeds/google.xml')->getContent())->channel->item[0]->children('http://base.google.com/ns/1.0');
        $this->assertSame('0.000 KWD', (string) $g->shipping->price);
    }

    public function test_product_schema_has_shipping_returns_and_strikethrough(): void
    {
        $html = $this->get('/p/wh-1000')->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $p = collect($m[1])->map(fn ($j) => json_decode($j, true))->firstWhere('@type', 'Product');
        $o = $p['offers'];
        $this->assertSame('15.000', $o['priceSpecification']['price']);
        $this->assertSame('https://schema.org/StrikethroughPrice', $o['priceSpecification']['priceType']);
        $kw = collect($o['shippingDetails'])->firstWhere('shippingDestination.addressCountry', 'KW');
        $this->assertSame('2.000', $kw['shippingRate']['value']);
        $this->assertSame(1, $kw['deliveryTime']['transitTime']['maxValue']);
        $this->assertSame(0, $kw['deliveryTime']['handlingTime']['minValue']);
        $sa = collect($o['shippingDetails'])->firstWhere('shippingDestination.addressCountry', 'SA');
        $this->assertSame('4.000', $sa['shippingRate']['value']);   // أول كيلو
        $this->assertSame(5, $sa['deliveryTime']['transitTime']['maxValue']);
        $ret = $o['hasMerchantReturnPolicy'];
        $this->assertSame('https://schema.org/MerchantReturnFiniteReturnWindow', $ret['returnPolicyCategory']);
        $this->assertSame(7, $ret['merchantReturnDays']);
        $this->assertSame('https://schema.org/ReturnFeesCustomerResponsibility', $ret['returnFees']);
        $this->assertContains('KW', (array) $ret['applicableCountry']);
    }

    public function test_admin_settings_control_feed_and_returns(): void
    {
        $owner = $this->admin();
        $r = $this->actingAs($owner, 'admin')->getJson('/api/admin/seo')->assertOk();
        $this->assertSame(2, $r->json('merchant.stats.included'));
        $this->assertSame(1, $r->json('merchant.stats.skipped.no_image'));
        $this->assertSame(1, $r->json('merchant.stats.out_of_stock'));
        $this->assertSame(url('/feeds/google.xml'), $r->json('merchant.feed_url'));

        $body = ['feed_enabled' => true, 'returns_enabled' => true, 'return_days' => 14, 'return_fees' => 'free', 'return_method' => 'mail', 'handling_min' => 2, 'handling_max' => 1];
        $this->putJson('/api/admin/seo/merchant', $body)->assertStatus(422);
        $this->putJson('/api/admin/seo/merchant', array_merge($body, ['handling_max' => 3]))->assertOk();
        $html = $this->get('/p/wh-1000')->getContent();
        $this->assertStringContainsString('"merchantReturnDays":14', $html);
        $this->assertStringContainsString('FreeReturn', $html);
        $this->assertStringContainsString('<g:max_handling_time>3</g:max_handling_time>', $this->get('/feeds/google.xml')->getContent());

        $this->putJson('/api/admin/seo/merchant', array_merge($body, ['handling_max' => 3, 'returns_enabled' => false, 'return_days' => null, 'feed_enabled' => false]))->assertOk();
        $this->assertStringContainsString('MerchantReturnNotPermitted', $this->get('/p/wh-1000')->getContent());
        $this->get('/feeds/google.xml')->assertNotFound();

        $staff = $this->admin('staff');
        $this->actingAs($staff, 'admin')->putJson('/api/admin/seo/merchant', array_merge($body, ['handling_max' => 3]))->assertForbidden();
    }
}
