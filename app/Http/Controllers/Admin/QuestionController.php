<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProductQuestionController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** لوحة التحكم ← أسئلة المنتجات: الرد، الإخفاء، الحذف */
class QuestionController extends Controller
{
    /** GET admin/questions?status=pending|published|hidden|all&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'pending');
        $q = DB::table('product_questions as q')->join('products as p', 'p.id', '=', 'q.product_id')
            ->leftJoin('customers as c', 'c.id', '=', 'q.customer_id')
            ->when($status !== 'all', fn ($w) => $w->where('q.status', $status));
        if ($s = trim((string) $request->query('q', ''))) {
            $q->where(fn ($w) => $w->where('q.question', 'like', "%{$s}%")->orWhere('p.name_ar', 'like', "%{$s}%"));
        }
        $total = (clone $q)->count();
        $page = max(1, (int) $request->query('page', 1));
        $rows = $q->orderByRaw("q.status = 'pending' desc")->orderByDesc('q.id')->forPage($page, 30)
            ->get(['q.*', 'p.name_ar as product', 'p.slug', 'c.full_name as customer', 'c.email as customer_email']);
        $counts = DB::table('product_questions')->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        return response()->json([
            'questions' => $rows->map(fn ($r) => ProductQuestionController::present($r) + [
                'product' => $r->product, 'slug' => $r->slug, 'customer' => $r->customer, 'customer_email' => $r->customer_email, 'product_id' => $r->product_id,
            ]),
            'total' => $total, 'pages' => max(1, (int) ceil($total / 30)), 'page' => $page,
            'counts' => ['pending' => (int) ($counts['pending'] ?? 0), 'published' => (int) ($counts['published'] ?? 0), 'hidden' => (int) ($counts['hidden'] ?? 0)],
            'enabled' => ProductQuestionController::enabled(),
        ]);
    }

    /** PUT admin/questions/{id} {answer?, status?} — الرد ينشر السؤال */
    public function update(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'answer' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(['pending', 'published', 'hidden'])],
            'question' => ['nullable', 'string', 'min:3', 'max:500'],
        ], ['answer.max' => 'الرد طويل جداً.']);
        $q = DB::table('product_questions')->find($id) ?? abort(404, 'السؤال غير موجود.');
        $upd = ['updated_at' => now()];
        $answer = array_key_exists('answer', $d) ? trim((string) $d['answer']) : null;
        $firstAnswer = $answer && ! $q->answer;
        if ($answer !== null) {
            $upd['answer'] = $answer ?: null;
            if ($answer) {
                $upd['answered_at'] = $q->answered_at ?? now();
                $upd['admin_id'] = $request->user('admin')->id;
                $upd['status'] = 'published';
            }
        }
        if (! empty($d['question'])) {
            $upd['question'] = trim($d['question']);
        }
        if (! empty($d['status'])) {
            if ($d['status'] === 'published' && ! ($upd['answer'] ?? $q->answer)) {
                return response()->json(['error' => ['message' => 'اكتب الرد أولاً حتى يُنشر السؤال.', 'fields' => ['answer' => 'اكتب الرد.']]], 422);
            }
            $upd['status'] = $d['status'];
        }
        DB::table('product_questions')->where('id', $id)->update($upd);
        $r = DB::table('product_questions')->find($id);
        // إشعار العميل بالرد (التطبيق)
        if ($firstAnswer && $r->customer_id && $r->status === 'published') {
            $p = DB::table('products')->find($r->product_id, ['name_ar', 'slug']);
            try {
                app(\App\Services\AppPush::class)->toCustomer((int) $r->customer_id, 'رد المتجر على سؤالك 💬',
                    'عن «'.($p->name_ar ?? 'المنتج').'»: '.mb_substr($r->answer, 0, 120), $p ? '/p/'.rawurlencode($p->slug) : null, 'question');
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['message' => $firstAnswer ? 'تم نشر الرد.' : 'تم الحفظ.', 'question' => ProductQuestionController::present($r)]);
    }

    public function destroy(int $id): JsonResponse
    {
        DB::table('product_questions')->where('id', $id)->delete();

        return response()->json(['message' => 'تم حذف السؤال.']);
    }
}
