<?php

namespace App\Http\Controllers;

use App\Services\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/track — أحداث السلة (السلة محفوظة في متصفح الزائر، فيرسلها المتصفح للخادم)
 * الخادم يقبل أنواعاً محددة فقط، ويأخذ اسم المنتج من قاعدة البيانات (لا يثق بأي نص يرسله المتصفح).
 */
class TrackController extends Controller
{
    private const EVENTS = ['cart_add', 'cart_remove', 'cart_qty'];

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'event' => ['required', 'in:'.implode(',', self::EVENTS)],
            'product_id' => ['required', 'integer', 'min:1'],
            'qty' => ['nullable', 'integer', 'min:0', 'max:999'],
            'from' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $name = DB::table('products')->where('id', $d['product_id'])->value('name_ar');
        if ($name !== null) {
            $meta = array_filter(['qty' => $d['qty'] ?? null, 'from' => $d['from'] ?? null], fn ($v) => $v !== null);
            Activity::log($d['event'], $name, 'product', (int) $d['product_id'], $meta);
        }

        return response()->json(['ok' => true]);
    }
}
