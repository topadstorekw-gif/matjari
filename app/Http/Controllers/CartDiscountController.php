<?php

namespace App\Http\Controllers;

use App\Services\Coupons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/cart/discount — حساب الخصم في السلة وصفحة الدفع (نفس حساب الخادم عند الطلب)
 * {items: [{id, qty}], code?, country?, phone?, email?}
 * الجوال والبريد من صفحة الدفع فقط (لشرط «الطلب الأول» والحد لكل عميل)، والتحقق النهائي عند تأكيد الطلب
 * ← {codes_enabled, coupon|null, error|null, offer|null}
 */
class CartDiscountController extends Controller
{
    public function check(Request $request): JsonResponse
    {
        $d = $request->validate([
            'items' => ['present', 'array', 'max:100'],
            'items.*.id' => ['required', 'string', 'max:40'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'code' => ['nullable', 'string', 'max:40'],
            'country' => ['nullable', 'string', 'size:2'],
            'phone' => ['nullable', 'regex:/^\+\d{8,15}$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
        ]);
        $cart = Coupons::lines($d['items']);
        $country = isset($d['country']) ? strtoupper($d['country']) : null;
        $customer = Auth::guard('customer')->user();
        $who = ['customer_id' => $customer?->id, 'phone' => $d['phone'] ?? null, 'email' => ($d['email'] ?? null) ?: $customer?->email];
        $codes = Coupons::codesEnabled();

        $coupon = null;
        $error = null;
        $code = trim((string) ($d['code'] ?? ''));
        if ($code !== '') {
            // تخمين الأكواد: 15 كوداً خاطئاً كل 10 دقائق لكل IP
            $key = 'coupon-bad:'.$request->ip();
            if (! $codes) {
                $error = 'أكواد الخصم متوقفة حالياً.';
            } elseif (RateLimiter::tooManyAttempts($key, 15)) {
                $error = 'محاولات كثيرة. حاول بعد '.ceil(RateLimiter::availableIn($key) / 60).' دقيقة.';
            } elseif (! $c = Coupons::find($code)) {
                RateLimiter::hit($key, 600);
                $error = 'هذا الكود غير صحيح أو منتهي.';
            } else {
                $r = Coupons::evaluate($c, $cart, $country, $who);
                $r['ok'] ? $coupon = Coupons::present($c, $r) : $error = $r['error'];
            }
        }
        $offer = null;
        if (! $coupon && ($best = Coupons::bestAuto($cart, $country, $who))) {
            $offer = Coupons::present($best['coupon'], $best['result']);
        } elseif (! $coupon && ! empty($cart['bundle'])) {
            $offer = \App\Services\Bundles::offer($cart['bundle']);   // السعر الخاص لكماليات «كمّل جهازك»
        }

        return response()->json(['codes_enabled' => $codes, 'subtotal' => $cart['subtotal'], 'coupon' => $coupon, 'error' => $error, 'offer' => $offer]);
    }
}
