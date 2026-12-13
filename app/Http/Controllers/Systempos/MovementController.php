<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** حركة المخزون (14) وقيمة المخزون (17) */
class MovementController extends Base
{
    /** GET systempos/movements?type=&product=&from=&to=&page= */
    public function index(Request $request): JsonResponse
    {
        $per = 50;
        $q = DB::table('pos_stock_movements as m')
            ->leftJoin('products as p', 'p.id', '=', 'm.product_id')
            ->leftJoin('admins as a', 'a.id', '=', 'm.admin_id')
            ->when($request->filled('type'), fn ($w) => $w->whereIn('m.type', explode(',', (string) $request->query('type'))))
            ->when($request->filled('product'), fn ($w) => $w->where('m.product_id', $request->integer('product')))
            ->when($request->filled('from'), fn ($w) => $w->where('m.created_at', '>=', self::kwt($request->query('from'))))
            ->when($request->filled('to'), fn ($w) => $w->where('m.created_at', '<', self::kwt($request->query('to'), true)));
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($request->integer('page', 1), $pages));
        $rows = $q->orderByDesc('m.id')->offset(($page - 1) * $per)->limit($per)->get(['m.*', 'p.name_ar as product', 'a.name as admin']);
        $seesCost = $this->seesCost($request);

        return response()->json([
            'movements' => $rows->map(fn ($m) => self::row($m, $seesCost)),
            'types' => collect(Inventory::TYPES)->map(fn ($l, $k) => ['id' => $k, 'label' => $l])->values(),
            'total' => $total, 'page' => $page, 'pages' => $pages,
        ]);
    }

    /** GET systempos/inventory/value */
    public function value(): JsonResponse
    {
        return response()->json(['value' => Inventory::value()]);
    }

    public static function row(object $m, bool $seesCost): array
    {
        // الرقم المرجعي + العميل/المورد (للجدول)
        $ref = null; $party = null;
        if ($m->ref_type === 'purchase' && $m->ref_id) {
            $pu = DB::table('pos_purchases as u')->leftJoin('pos_suppliers as s', 's.id', '=', 'u.supplier_id')->where('u.id', $m->ref_id)->first(['u.number', 's.name']);
            [$ref, $party] = [$pu->number ?? null, $pu->name ?? null];
        } elseif ($m->ref_type === 'sale' && $m->ref_id) {
            $sa = DB::table('pos_sales')->where('id', $m->ref_id)->first(['number', 'customer_name', 'customer_phone']);
            [$ref, $party] = [$sa->number ?? null, $sa ? ($sa->customer_name ?: $sa->customer_phone ?: 'عميل نقدي') : null];
        } elseif ($m->ref_type === 'order' && $m->ref_id) {
            $o = DB::table('orders')->where('id', $m->ref_id)->first(['order_number', 'customer_name']);
            [$ref, $party] = [$o->order_number ?? null, $o->customer_name ?? null];
        }

        return [
            'id' => (int) $m->id, 'product_id' => $m->product_id, 'product' => ($m->product ?? null) ?: ($m->product_id ? null : (($m->product_name ?? null) ?: ($m->type === 'deleted' ? $m->note : null))),
            'type' => $m->type, 'type_label' => Inventory::TYPES[$m->type] ?? $m->type,
            'change' => (int) $m->qty_change, 'after' => (int) $m->qty_after,
            'ref_type' => $m->ref_type, 'ref_id' => $m->ref_id, 'ref' => $ref, 'party' => $party ?? ($m->admin ?? null),
            'note' => $m->note, 'admin' => $m->admin ?? null, 'at' => $m->created_at,
        ] + ($seesCost ? ['unit_cost' => $m->unit_cost !== null ? (float) $m->unit_cost : null] : []);
    }

    /** تاريخ بتوقيت الكويت ← UTC */
    public static function kwt(string $date, bool $endExclusive = false): string
    {
        try {
            $d = \Carbon\Carbon::parse($date, 'Asia/Kuwait')->startOfDay();
        } catch (\Throwable) {
            $d = now('Asia/Kuwait')->startOfDay();
        }
        if ($endExclusive) {
            $d->addDay();
        }

        return $d->utc()->toDateTimeString();
    }
}
