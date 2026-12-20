<?php

namespace Tests\Feature;

use App\Services\Catalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** SEO: نص الصور البديل من اسم المنتج بدل اسم الملف، وحالة المنتج الفعلية فقط في HTML صفحة المنتج */
class ProductAltStockStateTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, int $stock, bool $preorder = false, array $alts = []): int
    {
        $id = DB::table('products')->insertGetId(['slug' => $slug, 'name_ar' => 'سماعة ألعاب', 'is_visible' => true, 'preorder' => $preorder, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('product_variants')->insert(['product_id' => $id, 'sku' => 'SK-'.$slug, 'price' => 10, 'stock_qty' => $stock, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($alts as $i => $alt) {
            DB::table('product_images')->insert(['product_id' => $id, 'url' => "images/x{$i}.webp", 'alt_ar' => $alt, 'sort_order' => $i]);
        }

        return $id;
    }

    public function test_alt_uses_product_name_instead_of_file_names(): void
    {
        $this->assertSame('سماعة', Catalog::alt('Hf02f272d240741f581109fedd6c72996T', 'سماعة'));
        $this->assertSame('سماعة - صورة 3', Catalog::alt('Silver 05 6f2bfcb2 9143 4198 872a 2000x', 'سماعة', 3));
        $this->assertSame('سماعة - صورة 2', Catalog::alt('وصله ادابتر G71 من بيفا 800x800.png', 'سماعة', 2));
        $this->assertSame('سماعة - صورة 2', Catalog::alt(null, 'سماعة', 2));
        $this->assertSame('قفازات أصابع بيفا للألعاب', Catalog::alt('قفازات أصابع بيفا للألعاب', 'سماعة', 4));
        $this->assertSame('سماعة - صورة 2', Catalog::alt('صورة واتساب بتاريخ 2024 05 01 في 10.22.33 5f3c2a1b', 'سماعة', 2));
        $this->assertSame('سماعة', Catalog::alt('لقطة شاشة 2024-05-01 101530', 'سماعة'));
        $this->assertSame('سماعة', Catalog::alt('سماعة H9c17256097414d3fa06f58b748f86a7ei', 'سماعة'));
        $this->assertSame('سماعة', Catalog::alt('وصله بيفا 2000x', 'سماعة'));
        // وصف عربي حقيقي فيه مقاس أو دقة يبقى
        $this->assertSame('شاشة جيمنج 27 بوصة دقة 2560x1440 من الأمام', Catalog::alt('شاشة جيمنج 27 بوصة دقة 2560x1440 من الأمام', 'سماعة', 2));
        $this->assertSame('لوحة 50 x 70 سم', Catalog::alt('لوحة 50 x 70 سم', 'سماعة', 2));
        $this->assertSame('وصله بيفا GS20 PRO 60W', Catalog::alt('وصله بيفا GS20 PRO 60W', 'سماعة'));
        $this->assertSame('بلاك شحن ريد ماجيك 80 واط EU', Catalog::alt('بلاك شحن ريد ماجيك 80 واط EU', 'سماعة'));

        $this->product('alt-p', 5, false, ['H9c17256097414d3fa06f58b748f86a7ei', 'hyperx cloud ii red 2 main mixer', 'سماعة حمراء من الجانب']);
        $alts = array_column($this->getJson('/api/products/alt-p')->assertOk()->json('product.images'), 'alt');
        $this->assertSame(['سماعة ألعاب', 'سماعة ألعاب - صورة 2', 'سماعة حمراء من الجانب'], $alts);
        $this->getJson('/api/search?q=سماعة')->assertOk()->assertJsonPath('products.0.alt', 'سماعة ألعاب');
    }

    public function test_product_html_has_only_the_real_state(): void
    {
        $this->product('in-p', 5);
        $this->product('out-p', 0);
        $this->product('pre-p', 0, true);

        $in = $this->get('/p/in-p')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="pdNotFound"', $in);
        $this->assertStringNotContainsString('id="pdNotify"', $in);
        $this->assertStringNotContainsString('المنتج غير موجود', $in);
        $this->assertStringContainsString('<button type="button" class="pd-add" id="pdAdd">', $in);

        $out = $this->get('/p/out-p')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="pdNotFound"', $out);
        $this->assertStringContainsString('id="pdNotify"', $out);
        $this->assertStringContainsString('id="pdAdd" disabled>غير متوفر</button>', $out);
        $this->assertStringContainsString('id="pdNow" disabled>', $out);

        $pre = $this->get('/p/pre-p')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="pdNotify"', $pre);
        $this->assertStringContainsString('id="pdAdd">احجز الآن</button>', $pre);

        // المنتج غير الموجود: 404 حقيقي وفيه رسالة «المنتج غير موجود»
        $this->assertStringContainsString('id="pdNotFound"', $this->get('/p/nope-xyz')->assertNotFound()->getContent());
    }
}
