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
            ->when($request->filled('type'), fn ($w) => $w->where('m.type', $request->query('type')))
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
        $ref = match ($m->ref_type) {
            'purchase' => DB::table('pos_purchases')->where('id', $m->ref_id)->value('number'),
            'count' => DB::table('pos_stock_counts')->where('id', $m->ref_id)->value('number'),
            'order' => DB::table('orders')->where('id', $m->ref_id)->value('order_number'),
            default => null,
        };

        return [
            'id' => (int) $m->id, 'product_id' => $m->product_id, 'product' => $m->product ?? null,
            'type' => $m->type, 'type_label' => Inventory::TYPES[$m->type] ?? $m->type,
            'change' => (int) $m->qty_change, 'after' => (int) $m->qty_after,
            'ref_type' => $m->ref_type, 'ref_id' => $m->ref_id, 'ref' => $ref,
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
