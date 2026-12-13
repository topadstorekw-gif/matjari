<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «عرض المزيد» في بطاقة الأقسام: /h/{section}/{card} كـ JSON للتطبيق */
class CollectionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_collection_json_lists_card_categories_and_products(): void
    {
        $a = DB::table('categories')->insertGetId(['name_ar' => 'سماعات', 'slug' => 'headsets', 'is_active' => true]);
        $b = DB::table('categories')->insertGetId(['name_ar' => 'ماوس', 'slug' => 'mouse', 'is_active' => true]);
        $p = DB::table('products')->insertGetId(['name_ar' => 'سماعة X', 'slug' => 'x', 'category_id' => $a, 'is_visible' => true]);
        DB::table('product_variants')->insert(['product_id' => $p, 'sku' => 'X1', 'price' => 10, 'stock_qty' => 3]);
        $s = DB::table('home_sections')->insertGetId(['type' => 'categories', 'is_active' => true,
            'config' => json_encode(['cards' => [['title' => 'اكسسوارات جيمنج', 'category_ids' => [$a, $b]]]])]);

        $r = $this->getJson("/api/collections/$s/0")->assertOk();
        $this->assertSame('اكسسوارات جيمنج', $r->json('category.name'));
        $this->assertSame(['headsets', 'mouse'], array_column($r->json('children'), 'slug'));
        $this->assertSame([$a], $r->json('products.0.subs'));
        $this->getJson("/api/collections/$s/5")->assertNotFound();
    }
}
