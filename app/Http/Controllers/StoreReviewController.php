<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Reviews;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * تقييمات المنتج في المتجر:
 * GET  /api/products/{id}/reviews   الملخص والتقييمات المنشورة + حالة العميل الحالي (هل يستطيع التقييم؟ تقييمه)
 * POST /api/products/{id}/reviews   إضافة تقييم (للمشتري فقط)
 * PUT|DELETE /api/reviews/{id}      تعديل أو حذف العميل لتقييمه
 */
class StoreReviewController extends Controller
{
    public function index(Request $request, int $id): JsonResponse
    {
        if (! Reviews::enabled()) {
            return response()->json(['enabled' => false]);
        }
        $product = DB::table('products')->where('id', $id)->where('is_visible', true)->first(['id', 'slug']) ?? abort(404, 'المنتج غير موجود.');
        $sort = in_array($request->query('sort'), ['new', 'top', 'low'], true) ? $request->query('sort') : 'new';

        return response()->json([
            'enabled' => true,
            'summary' => Reviews::summary($id),
            'me' => $this->me($product->id),
        ] + Reviews::list($id, $sort, (int) $request->query('page', 1)))->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, int $id): JsonResponse
    {
        $c = $this->customer();
        DB::table('products')->where('id', $id)->where('is_visible', true)->exists() || abort(404, 'المنتج غير موجود.');
        if (! Reviews::enabled()) {
            return $this->fail('التقييمات متوقفة حالياً.', 403);
        }
        $d = $this->validated($request);
        $order = Reviews::purchaseOrder($c, $id);
        if (! $order) {
            return $this->fail(Reviews::hasPendingPurchase($c, $id)
                ? 'تستطيع تقييم المنتج بعد استلام طلبك.'
                : 'التقييم متاح فقط للعملاء الذين اشتروا هذا المنتج.', 403);
        }
        try {
            $rid = DB::table('reviews')->insertGetId($d + [
                'product_id' => $id, 'customer_id' => $c->id, 'order_id' => $order->id,
                'author_name' => Reviews::displayName($c->full_name), 'status' => 'pending',
                'ip' => $request->ip(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->fail('لقد قيّمت هذا المنتج من قبل. تستطيع تعديل تقييمك.', 409);
        }

        \App\Services\Apns::later('review_new', '⭐ تقييم جديد '.str_repeat('★', (int) $d['rating']),
            mb_substr(DB::table('products')->where('id', $id)->value('name_ar') ?? '', 0, 80).' — بانتظار موافقتك.', ['review_id' => $rid, 'product_id' => $id]);
        \App\Services\Activity::log('review_add', DB::table('products')->where('id', $id)->value('name_ar'), 'product', $id, ['rating' => $d['rating']]);

        return response()->json([
            'review' => Reviews::present(DB::table('reviews')->find($rid), true),
            'message' => 'شكراً لك! استلمنا تقييمك وسيظهر بعد مراجعته.',
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $r = $this->mine($id);
        $d = $this->validated($request);
        DB::table('reviews')->where('id', $r->id)->update($d + [
            'status' => 'pending', 'reject_reason' => null, 'approved_at' => null,
            'edited_at' => now(), 'updated_at' => now(),
        ]);
        if ($r->status === 'approved') {
            Reviews::refresh($r->product_id);   // يختفي من المتجر حتى تتم الموافقة على التعديل
        }
        \App\Services\Activity::log('review_update', DB::table('products')->where('id', $r->product_id)->value('name_ar'), 'product', (int) $r->product_id, ['rating' => $d['rating']]);

        return response()->json([
            'review' => Reviews::present(DB::table('reviews')->find($r->id), true),
            'message' => 'تم حفظ التعديل، وسيظهر تقييمك بعد مراجعته.',
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $r = $this->mine($id);
        DB::table('reviews')->where('id', $r->id)->delete();
        if ($r->status === 'approved') {
            Reviews::refresh($r->product_id);
        }
        \App\Services\Activity::log('review_delete', DB::table('products')->where('id', $r->product_id)->value('name_ar'), 'product', (int) $r->product_id);

        return response()->json(['message' => 'تم حذف تقييمك.']);
    }

    /** حالة العميل الحالي مع تقييم هذا المنتج */
    private function me(int $productId): array
    {
        /** @var ?Customer $c */
        $c = Auth::guard('customer')->user();
        if (! $c || $c->status !== 'active') {
            return ['logged_in' => false, 'can_review' => false, 'reason' => 'login'];
        }
        $mine = DB::table('reviews')->where('product_id', $productId)->where('customer_id', $c->id)->first();
        if ($mine) {
            return ['logged_in' => true, 'can_review' => false, 'reason' => 'reviewed', 'review' => Reviews::present($mine, true)];
        }
        if (Reviews::purchaseOrder($c, $productId)) {
            return ['logged_in' => true, 'can_review' => true, 'reason' => null, 'name' => Reviews::displayName($c->full_name)];
        }

        return ['logged_in' => true, 'can_review' => false, 'reason' => Reviews::hasPendingPurchase($c, $productId) ? 'not_delivered' : 'not_purchased'];
    }

    private function validated(Request $request): array
    {
        $request->merge([
            'title' => Reviews::clean($request->input('title'), 100) ?: null,
            'body' => Reviews::clean($request->input('body'), 2000),
        ]);
        $d = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:100'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'rating.required' => 'اختر عدد النجوم.', 'rating.between' => 'اختر من 1 إلى 5 نجوم.', 'rating.integer' => 'اختر عدد النجوم.',
            'title.max' => 'العنوان طويل (100 حرف كحد أقصى).',
            'body.required' => 'اكتب رأيك في المنتج.', 'body.min' => 'اكتب رأيك بتفصيل أكثر (10 أحرف على الأقل).', 'body.max' => 'المراجعة طويلة (2000 حرف كحد أقصى).',
        ]);

        return ['rating' => (int) $d['rating'], 'title' => $d['title'] ?? null, 'body' => $d['body']];
    }

    private function customer(): Customer
    {
        /** @var Customer $c */
        $c = Auth::guard('customer')->user();

        return $c;
    }

    private function mine(int $id): object
    {
        return DB::table('reviews')->where('id', $id)->where('customer_id', $this->customer()->id)->first() ?? abort(404, 'التقييم غير موجود.');
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['message' => $message]], $status);
    }
}
