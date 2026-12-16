<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Systempos\Inventory;
use App\Services\Systempos\StocktakePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «جرد المخزون» PDF من تبويب رأس المال: GET systempos/reports/stocktake.pdf (A4 طولي/عرضي، المالك والمدير) */
class SystemposStocktakeTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/admin/systempos';

    protected function setUp(): void
    {
        parent::setUp();
        Inventory::resetReady();
    }

    private function admin(string $role = 'owner'): Admin
    {
        return Admin::create(['name' => 'A '.$role, 'email' => "{$role}@x.com", 'password' => bcrypt('x12345678'), 'role' => $role, 'is_active' => true]);
    }

    public function test_stocktake_pdf_rows_and_access(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->postJson(self::API.'/products', ['name_ar' => 'شاحن سريع', 'price' => 10, 'cost' => 4, 'stock_qty' => 5, 'is_visible' => false, 'in_dashboard' => false])->assertCreated();
        $this->postJson(self::API.'/products', ['name_ar' => 'كيبل', 'price' => 3, 'stock_qty' => 2, 'is_visible' => false, 'in_dashboard' => false])->assertCreated();
        $this->postJson(self::API.'/products', ['name_ar' => 'نفد', 'price' => 3, 'cost' => 1, 'stock_qty' => 0, 'is_visible' => false, 'in_dashboard' => false])->assertCreated();

        // نفس بضاعة رأس المال: الكمية > 0 فقط، بالاسم
        $rows = StocktakePdf::rows();
        $this->assertSame(['شاحن سريع', 'كيبل'], array_column($rows, 'name'));
        $this->assertNotEmpty($rows[0]->sku);
        $this->assertSame(['كيبل'], array_column(StocktakePdf::rows('all', 'كيب'), 'name'));
        $this->assertSame([], StocktakePdf::rows('used'));

        foreach (['portrait', 'landscape'] as $o) {
            $r = $this->get(self::API.'/reports/stocktake.pdf?orientation='.$o.'&kind=new')->assertOk();
            $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
        $this->getJson(self::API.'/reports/stocktake.pdf?orientation=a3')->assertStatus(422);

        // الموظف لا (مثل باقي تقارير الشركة)
        $this->actingAs($this->admin('staff'), 'admin');
        $this->get(self::API.'/reports/stocktake.pdf')->assertForbidden();
    }
}
