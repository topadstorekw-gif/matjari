<?php

namespace App\Http\Controllers\Systempos;

use App\Services\Systempos\Money;
use Illuminate\Http\JsonResponse;

/** قائمة الحسابات (كاش/كي نت/بنك) لاختيار حساب الدفع في المصاريف والموردين — صفحة «الحسابات والفلوس» حُذفت بطلب المالك */
class MoneyController extends Base
{
    /** GET systempos/accounts */
    public function index(): JsonResponse
    {
        return response()->json(['accounts' => Money::balances(null, true), 'total' => Money::total(), 'kinds' => Money::KINDS]);
    }
}
