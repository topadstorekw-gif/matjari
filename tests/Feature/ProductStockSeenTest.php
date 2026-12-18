<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** حفظ المنتج لا يرجّع كمية قديمة: stock_seen = الكمية الظاهرة عند فتح النافذة/المحرر */
class ProductStockSeenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
        $this->actingAs(Admin::create(['name' => 'A', 'email' => 'owner@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    /** منتج بكمية 10 ثم بيع قطعتين بعد «فتح النافذة» ← 8 */
    private function product(): array
    {
        $p = $this->postJson('/api/admin/systempos/products', ['name_ar' => 'سماعة', 'price' => 10, 'cost' => 4, 'stock_qty' => 10])->assertCreated()->json('product');
        $vid = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');
        DB::table('product_variants')->where('id', $vid)->update(['stock_qty' => 8]);

        return [(int) $p['id'], $vid];
    }

    public function test_quick_edit_keeps_real_stock_when_qty_untouched(): void
    {
        [$pid, $vid] = $this->product();
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 12, 'stock_qty' => 10, 'stock_seen' => 10])->assertOk()
            ->assertJsonPath('product.price', 12)->assertJsonPath('product.stock_qty', 8);
        $this->assertSame(8, (int) DB::table('product_variants')->where('id', $vid)->value('stock_qty'));
    }

    public function test_quick_edit_refuses_changed_qty_when_stock_moved(): void
    {
        [$pid, $vid] = $this->product();
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 12, 'stock_qty' => 15, 'stock_seen' => 10])->assertStatus(409)
            ->assertJsonPath('error.code', 'stock_changed');
        $this->assertSame(8, (int) DB::table('product_variants')->where('id', $vid)->value('stock_qty'));
        $this->assertEquals(10, DB::table('product_variants')->where('id', $vid)->value('price'));   // لا يُحفظ شيء
        // بعد التحديث (الكمية الظاهرة 8) يُحفظ التغيير
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 12, 'stock_qty' => 15, 'stock_seen' => 8])->assertOk()->assertJsonPath('product.stock_qty', 15);
        // بدون stock_seen (تطبيق الإدارة القديم) يبقى كما كان
        $this->patchJson("/api/admin/products/{$pid}/quick", ['price' => 12, 'stock_qty' => 4])->assertOk()->assertJsonPath('product.stock_qty', 4);
    }

    public function test_full_editor_same_rules(): void
    {
        [$pid, $vid] = $this->product();
        $data = $this->getJson("/api/admin/products/{$pid}")->assertOk()->json('product');
        $data['stock_qty'] = 10;   // المحرر فُتح والكمية 10
        $this->postJson("/api/admin/products/{$pid}", ['price' => 11, 'stock_seen' => 10] + $data)->assertOk()->assertJsonPath('product.stock_qty', 8);
        $this->postJson("/api/admin/products/{$pid}", ['stock_qty' => 20, 'stock_seen' => 10] + $data)->assertStatus(409)->assertJsonPath('error.code', 'stock_changed');
        $this->assertSame(8, (int) DB::table('product_variants')->where('id', $vid)->value('stock_qty'));
        $this->postJson("/api/admin/products/{$pid}", ['stock_qty' => 20, 'stock_seen' => 8] + $data)->assertOk()->assertJsonPath('product.stock_qty', 20);
    }
}
