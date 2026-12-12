<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقطة البيع — المرحلة 8: المرتجع والتالف (76)، البحث الشامل (178)، البحث بالصورة (44) */
class SystemposExtrasTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        $this->actingAs(Admin::create(['name' => 'المالك', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    private function variant(): int
    {
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'سماعة لاسلكية', 'price' => 10, 'cost' => 4, 'stock_qty' => 10, 'barcode' => '2009998887776'])->assertCreated()->json('product');

        return (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
    }

    public function test_partial_return_with_damaged_item_refund_and_profit(): void
    {
        $v = $this->variant();
        $s = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 3]], 'payments' => [['method' => 'cash', 'amount' => 30]]])->assertCreated()->json('sale');
        $item = $s['items'][0]['id'];
        $this->assertEquals(7, DB::table('product_variants')->where('id', $v)->value('stock_qty'));

        // قطعة سليمة + قطعة تالفة
        $r = $this->postJson(self::API."/sales/{$s['id']}/return", ['items' => [['item_id' => $item, 'qty' => 1], ['item_id' => $item, 'qty' => 1, 'damaged' => true]], 'reason' => 'لا تعمل'])
            ->assertOk()->assertJsonPath('amount', 20)->assertJsonPath('refund', 20)->assertJsonPath('damaged_loss', 4);
        $r->assertJsonPath('sale.refunded', 20)->assertJsonPath('sale.items.0.returned_qty', 2)->assertJsonPath('sale.due', 0);
        $this->assertEquals(8, DB::table('product_variants')->where('id', $v)->value('stock_qty'), 'السليمة ترجع، والتالفة لا');
        $this->assertTrue(DB::table('pos_stock_movements')->where('type', 'damaged')->where('qty_change', -1)->exists());
        $this->assertEquals(10, (float) DB::table('pos_ledger')->sum('amount'));
        $this->postJson(self::API."/sales/{$s['id']}/return", ['items' => [['item_id' => $item, 'qty' => 2]]])->assertStatus(422);
        $p = $this->getJson(self::API.'/reports/profit')->assertOk();
        $this->assertEquals(10, $p->json('revenue'));
        $this->assertEquals(6, $p->json('gross_profit'));
        $this->getJson(self::API.'/reports/control')->assertJsonPath('activity.0.label', 'مرتجع');
    }

    public function test_return_reduces_credit_first(): void
    {
        $v = $this->variant();
        $s = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'customer' => ['phone' => '55500011'], 'payments' => [['method' => 'cash', 'amount' => 5], ['method' => 'credit']]])
            ->assertCreated()->json('sale');
        $this->assertEquals(15, $s['due']);
        $this->postJson(self::API."/sales/{$s['id']}/return", ['items' => [['item_id' => $s['items'][0]['id'], 'qty' => 1]]])->assertOk()
            ->assertJsonPath('refund', 0)->assertJsonPath('from_due', 10)->assertJsonPath('sale.due', 5);
    }

    public function test_global_search_and_image_search(): void
    {
        $v = $this->variant();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'customer' => ['phone' => '55577788', 'name' => 'يوسف'], 'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated();
        $this->postJson(self::API.'/repairs', ['customer' => ['phone' => '55577788'], 'device' => 'سماعة قديمة', 'problem' => 'صوت'])->assertCreated();
        $keys = fn ($q) => array_column($this->getJson(self::API.'/search?q='.urlencode($q))->assertOk()->json('groups'), 'key');
        $this->assertContains('products', $keys('سماعة'));
        $this->assertContains('repairs', $keys('سماعة'));
        $this->assertEqualsCanonicalizing(['sales', 'customers', 'repairs'], $keys('77788'));
        $this->assertContains('products', $keys('2009998887776'));
        $this->assertSame([], $this->getJson(self::API.'/search?q=x')->json('groups'));
        $this->getJson(self::API.'/sell/lookup?variant_id='.$v)->assertOk()->assertJsonPath('product.variant_id', $v);

        // البحث بالصورة: صورة المنتج نفسها تأتي أولاً
        $pid = DB::table('product_variants')->where('id', $v)->value('product_id');
        @mkdir(public_path('uploads/test'), 0755, true);
        $im = imagecreatetruecolor(200, 200);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagefilledrectangle($im, 40, 40, 160, 160, imagecolorallocate($im, 200, 20, 20));
        imagepng($im, public_path('uploads/test/red.png'));
        DB::table('product_images')->insert(['product_id' => $pid, 'url' => 'uploads/test/red.png', 'sort_order' => 0]);
        $r = $this->post(self::API.'/search/image', ['image' => UploadedFile::fake()->createWithContent('q.png', (string) file_get_contents(public_path('uploads/test/red.png')))], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($v, $r->json('products.0.variant_id'));
        $this->assertGreaterThan(80, $r->json('products.0.score'));
        @unlink(public_path('uploads/test/red.png'));
        @rmdir(public_path('uploads/test'));
    }
}
