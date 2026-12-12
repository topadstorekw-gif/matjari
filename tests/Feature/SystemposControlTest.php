<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقطة البيع — المرحلة 6: تقارير الرقابة (الكاشيرية، الملغاة، أقل من السعر والتكلفة) */
class SystemposControlTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
    }

    public function test_control_report_cashiers_voids_discounts_below_cost(): void
    {
        $owner = Admin::create(['name' => 'المالك', 'email' => 'o@x.com', 'password' => bcrypt('x12345678'), 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($owner, 'admin');
        $p = $this->postJson(self::API.'/products', ['name_ar' => 'شاحن', 'price' => 10, 'cost' => 4, 'stock_qty' => 20])->assertCreated()->json('product');
        $v = (int) DB::table('product_variants')->where('product_id', $p['id'])->value('id');

        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1, 'price' => 8]], 'discount_reason' => 'عميل دائم', 'payments' => [['method' => 'cash', 'amount' => 8]]])->assertCreated();
        $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1, 'price' => 3]], 'discount_reason' => 'تالف', 'override' => true, 'payments' => [['method' => 'cash', 'amount' => 3]]])->assertCreated();
        $s = $this->postJson(self::API.'/sales', ['items' => [['variant_id' => $v, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10]]])->assertCreated()->json('sale');
        $this->postJson(self::API."/sales/{$s['id']}/void", ['reason' => 'خطأ'])->assertOk();

        $d = $this->getJson(self::API.'/reports/control')->assertOk();
        $c = $d->json('cashiers.0');
        $this->assertSame('المالك', $c['name']);
        $this->assertSame(3, $c['count']);
        $this->assertEquals(31, $c['total']);
        $this->assertSame(1, $c['voids']);
        $this->assertEquals(9, $c['off_total']);
        $d->assertJsonPath('totals.voids', 1)->assertJsonPath('voids.0.void_reason', 'خطأ')
            ->assertJsonPath('totals.discounts', 2)->assertJsonPath('totals.below', 1)->assertJsonPath('below.0.reason', 'تالف');
        $this->assertEquals(1, $d->json('totals.below_loss'));
        $this->assertEquals(9, $d->json('totals.off'));

        foreach (['cashiers', 'voids', 'discounts', 'below'] as $tab) {
            $this->get(self::API."/reports/control?format=csv&tab={$tab}")->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        }
        $this->get(self::API.'/reports/control?format=pdf&tab=voids')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // الموظف لا يرى التقرير
        $staff = Admin::create(['name' => 'موظف', 'email' => 's@x.com', 'password' => bcrypt('x12345678'), 'role' => 'staff', 'is_active' => true]);
        $this->actingAs($staff, 'admin')->getJson(self::API.'/reports/control')->assertStatus(403);
    }
}
