<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OrderNumber;
use App\Services\Reviews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** تقييمات المنتجات في لوحة التحكم: المراجعة، الموافقة أو الرفض، رد المتجر، الحذف */
class ReviewController extends Controller
{
    /** GET /api/admin/reviews?status=pending|approved|rejected|all&rating=&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $status = in_array($request->query('status'), ['pending', 'approved', 'rejected', 'all'], true) ? $request->query('status') : 'pending';
        $rating = $request->integer('rating');
        $q = trim((string) $request->query('q', ''));
        $per = 20;
        $like = '%'.addcslashes($q, '%_\\').'%';
        $base = DB::table('reviews as r')
            ->join('products as p', 'p.id', '=', 'r.product_id')
            ->leftJoin('customers as c', 'c.id', '=', 'r.customer_id')
            ->when($status !== 'all', fn ($w) => $w->where('r.status', $status))
            ->when($rating >= 1 && $rating <= 5, fn ($w) => $w->where('r.rating', $rating))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('r.body', 'like', $like)->orWhere('r.title', 'like', $like)
                ->orWhere('p.name_ar', 'like', $like)->orWhere('c.full_name', 'like', $like)->orWhere('c.email', 'like', $like)));
        $total = (clone $base)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($request->integer('page', 1), $pages));
        $rows = $base->orderByDesc('r.created_at')->orderByDesc('r.id')->offset(($page - 1) * $per)->limit($per)
            ->get(['r.*', 'p.name_ar as product_name', 'p.slug as product_slug', 'c.full_name as customer_name', 'c.email as customer_email']);
        $images = DB::table('product_images')->whereIn('product_id', $rows->pluck('product_id')->unique())
            ->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url'])->groupBy('product_id');
        $orders = DB::table('orders')->whereIn('id', $rows->pluck('order_id')->filter()->unique())->get()->keyBy('id');
        $counts = DB::table('reviews')->groupBy('status')->pluck(DB::raw('COUNT(*)'), 'status');

        return response()->json([
            'reviews' => $rows->map(fn ($r) => [
                'id' => $r->id, 'rating' => (int) $r->rating, 'title' => $r->title, 'body' => $r->body,
                'status' => $r->status, 'reject_reason' => $r->reject_reason,
                'author' => $r->author_name, 'customer_id' => $r->customer_id,
                'customer_name' => $r->customer_name, 'customer_email' => $r->customer_email,
                'product' => ['id' => $r->product_id, 'name' => $r->product_name, 'slug' => $r->product_slug,
                    'image' => optional(($images[$r->product_id] ?? collect())->first())->url],
                'order' => $r->order_id && isset($orders[$r->order_id]) ? ['id' => $r->order_id, 'number' => OrderNumber::of($orders[$r->order_id])] : null,
                'reply' => $r->reply, 'replied_at' => $this->iso($r->replied_at),
                'created_at' => $this->iso($r->created_at), 'edited_at' => $this->iso($r->edited_at),
            ]),
            'total' => $total, 'page' => $page, 'pages' => $pages,
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0), 'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0), 'all' => (int) $counts->sum(),
            ],
            'enabled' => Reviews::enabled(),
        ]);
    }

    /** POST /api/admin/reviews/{id}/status {status: approved|rejected|pending, reason?} */
    public function status(Request $request, int $id): JsonResponse
    {
        $r = $this->find($id);
        $d = $request->validate([
            'status' => ['required', 'in:approved,rejected,pending'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['status.*' => 'حالة غير صحيحة.', 'reason.max' => 'سبب الرفض طويل (255 حرف كحد أقصى).']);
        $this->setStatus([$r->id], $d['status'], $d['reason'] ?? null);

        return response()->json(['message' => match ($d['status']) {
            'approved' => 'تم نشر التقييم.', 'rejected' => 'تم رفض التقييم.', default => 'أُعيد التقييم للمراجعة.',
        }, 'pending' => Reviews::pendingCount()]);
    }

    /** POST /api/admin/reviews/{id}/reply {reply} — فارغ يحذف الرد */
    public function reply(Request $request, int $id): JsonResponse
    {
        $r = $this->find($id);
        $request->merge(['reply' => Reviews::clean($request->input('reply'), 1000)]);
        $request->validate(['reply' => ['nullable', 'string', 'max:1000']], ['reply.max' => 'الرد طويل (1000 حرف كحد أقصى).']);
        $reply = $request->input('reply') ?: null;
        DB::table('reviews')->where('id', $r->id)->update([
            'reply' => $reply, 'replied_at' => $reply ? now() : null,
            'replied_by' => $reply ? $request->user('admin')->id : null, 'updated_at' => now(),
        ]);

        return response()->json(['message' => $reply ? 'تم حفظ رد المتجر.' : 'تم حذف الرد.', 'reply' => $reply, 'replied_at' => $reply ? now()->toIso8601String() : null]);
    }

    /** DELETE /api/admin/reviews/{id} */
    public function destroy(int $id): JsonResponse
    {
        $r = $this->find($id);
        DB::table('reviews')->where('id', $r->id)->delete();
        if ($r->status === 'approved') {
            Reviews::refresh($r->product_id);
        }

        return response()->json(['message' => 'تم حذف التقييم.', 'pending' => Reviews::pendingCount()]);
    }

    /** POST /api/admin/reviews/bulk {ids:[], action: approve|reject|delete} */
    public function bulk(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'],
            'action' => ['required', 'in:approve,reject,delete'],
        ], ['ids.required' => 'اختر تقييماً واحداً على الأقل.', 'action.*' => 'إجراء غير صحيح.']);
        $ids = DB::table('reviews')->whereIn('id', $d['ids'])->pluck('id')->all();
        if ($d['action'] === 'delete') {
            $products = DB::table('reviews')->whereIn('id', $ids)->where('status', 'approved')->pluck('product_id')->unique();
            DB::table('reviews')->whereIn('id', $ids)->delete();
            $products->each(fn ($p) => Reviews::refresh((int) $p));
        } else {
            $this->setStatus($ids, $d['action'] === 'approve' ? 'approved' : 'rejected', null);
        }

        return response()->json(['message' => 'تم تنفيذ الإجراء على '.count($ids).' تقييم.', 'pending' => Reviews::pendingCount()]);
    }

    private function setStatus(array $ids, string $status, ?string $reason): void
    {
        $products = DB::table('reviews')->whereIn('id', $ids)->pluck('product_id')->unique();
        DB::table('reviews')->whereIn('id', $ids)->update([
            'status' => $status,
            'reject_reason' => $status === 'rejected' ? (Reviews::clean($reason, 255) ?: null) : null,
            'updated_at' => now(),
        ]);
        if ($status === 'approved') {
            DB::table('reviews')->whereIn('id', $ids)->whereNull('approved_at')->update(['approved_at' => now()]);
        } else {
            DB::table('reviews')->whereIn('id', $ids)->update(['approved_at' => null]);
        }
        $products->each(fn ($p) => Reviews::refresh((int) $p));
    }

    private function find(int $id): object
    {
        return DB::table('reviews')->find($id) ?? abort(404, 'التقييم غير موجود.');
    }

    private function iso(?string $d): ?string
    {
        return $d ? Carbon::parse($d)->toIso8601String() : null;
    }
}
