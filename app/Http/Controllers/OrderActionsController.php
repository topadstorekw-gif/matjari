<?php

namespace App\Http\Controllers;

use App\Services\OrderAccess;
use App\Services\OrderNumber;
use App\Services\OrderRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * العميل على طلبه (برابط الطلب الخاص n + k، مثل صفحة الطلب):
 * POST /api/orders/cancel  {n, k, reason, note?}
 * POST /api/orders/return  {n, k, type, reason, note?, items: [{id, qty}], images[]?} (multipart)
 * POST /api/orders/delivery-feedback {n, k, rating: 1|2|3, note?} — «كيف كانت تجربة التوصيل؟» بعد اكتمال الطلب
 */
class OrderActionsController extends Controller
{
    public function __construct(private OrderController $orders) {}

    public function cancel(Request $request): JsonResponse
    {
        $d = $request->validate([
            'reason' => ['required', Rule::in(array_keys(OrderRequests::CANCEL_REASONS))],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['reason.*' => 'اختر سبب الإلغاء.', 'note.max' => 'الملاحظة طويلة جداً.']);
        $o = $this->order($request);
        if ($o instanceof JsonResponse) {
            return $o;
        }
        try {
            OrderRequests::cancel((int) $o->id, $d['reason'], trim((string) ($d['note'] ?? '')) ?: null);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => ['code' => 'cannot_cancel', 'message' => $e->getMessage()]], 422);
        }
        // بريد للعميل بحالة «ملغي» (ونسخة واتساب إن كانت مفعّلة)
        app(\App\Services\OrderNotifier::class)->later((int) $o->id, 'status', 'تم إلغاء طلبك بناءً على طلبك.');

        return response()->json(['message' => 'تم إلغاء طلبك.', 'order' => $this->orders->present(DB::table('orders')->find($o->id))]);
    }

    public function return(Request $request): JsonResponse
    {
        $d = $request->validate([
            'type' => ['required', Rule::in(['return', 'exchange'])],
            'reason' => ['required', Rule::in(array_keys(OrderRequests::RETURN_REASONS))],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp,heic,heif', 'max:8192'],
        ], [
            'type.*' => 'اختر إرجاع أو استبدال.', 'reason.*' => 'اختر السبب.', 'items.*' => 'اختر المنتج الذي تريد إرجاعه أو استبداله.',
            'images.max' => 'ثلاث صور كحد أقصى.', 'images.*.image' => 'الملف المرفق ليس صورة.', 'images.*.mimes' => 'نوع الصورة غير مدعوم.',
            'images.*.max' => 'حجم الصورة كبير (الحد 8MB).', 'note.max' => 'الملاحظة طويلة جداً.',
        ]);
        $o = $this->order($request);
        if ($o instanceof JsonResponse) {
            return $o;
        }
        if ($d['reason'] === 'other' && trim((string) ($d['note'] ?? '')) === '') {
            return response()->json(['error' => ['message' => 'اكتب سبب الإرجاع في الملاحظات.', 'fields' => ['note' => 'اكتب سبب الإرجاع.']]], 422);
        }
        try {
            $r = OrderRequests::createReturn($o, $d['type'], $d['reason'], $d['note'] ?? null, $d['items'], $request->file('images') ?? []);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => ['code' => 'cannot_return', 'message' => $e->getMessage()]], 422);
        }

        return response()->json(['message' => 'وصلنا طلبك وسنراجعه ونتواصل معك قريباً.', 'request' => OrderRequests::presentReturn($r),
            'order' => $this->orders->present(DB::table('orders')->find($o->id))], 201);
    }

    public function deliveryFeedback(Request $request): JsonResponse
    {
        $d = $request->validate([
            'rating' => ['required', 'integer', Rule::in([1, 2, 3])],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['rating.*' => 'اختر تقييم التوصيل.', 'note.max' => 'الملاحظة طويلة جداً (300 حرف).']);
        $o = $this->order($request);
        if ($o instanceof JsonResponse) {
            return $o;
        }
        try {
            \App\Services\DeliveryFeedback::save($o, (int) $d['rating'], $d['note'] ?? null);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => ['code' => 'cannot_rate', 'message' => $e->getMessage()]], 422);
        }

        return response()->json(['message' => 'شكراً لك! وصلنا تقييمك.', 'order' => $this->orders->present(DB::table('orders')->find($o->id))]);
    }

    /** أسباب الإلغاء والإرجاع (للموقع والتطبيق) */
    public function reasons(): JsonResponse
    {
        $map = fn ($a) => collect($a)->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values();

        return response()->json(['cancel' => $map(OrderRequests::CANCEL_REASONS), 'return' => $map(OrderRequests::RETURN_REASONS)]);
    }

    private function order(Request $request): object
    {
        $o = OrderNumber::find(\App\Support\Input::str($request->input('n', '')));
        if (! $o || ! hash_equals(OrderController::key($o), \App\Support\Input::str($request->input('k', '')))) {
            return response()->json(['error' => ['message' => 'الطلب غير موجود أو الرابط غير صحيح.']], 404);
        }
        if (! OrderAccess::allowed($o)) {
            return response()->json(['error' => ['code' => 'order_link_expired', 'number' => OrderNumber::of($o),
                'message' => 'لحماية بياناتك، سجّل دخولك أو أدخل الجوال أو البريد المستخدم في الطلب.']], 403);
        }

        return $o;
    }
}
