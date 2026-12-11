<?php

namespace App\Http\Controllers;

use App\Services\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * أسئلة وأجوبة المنتج: العميل المسجّل يسأل، والسؤال يظهر للجميع بعد رد المتجر من لوحة التحكم
 * GET /api/products/{id}/questions · POST /api/products/{id}/questions {question}
 */
class ProductQuestionController extends Controller
{
    public static function enabled(): bool
    {
        return Schema::hasTable('product_questions') && (bool) (app(\App\Services\Settings::class)->get('features')['questions'] ?? true);
    }

    public function index(Request $request, int $id): JsonResponse
    {
        if (! self::enabled()) {
            return response()->json(['enabled' => false, 'questions' => [], 'total' => 0, 'mine' => []]);
        }
        $page = max(1, (int) $request->query('page', 1));
        $q = DB::table('product_questions')->where('product_id', $id)->where('status', 'published')->whereNotNull('answer');
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('answered_at')->orderByDesc('id')->forPage($page, 10)->get();
        $c = Auth::guard('customer')->user();
        $mine = $c ? DB::table('product_questions')->where('product_id', $id)->where('customer_id', $c->id)->where('status', 'pending')->orderByDesc('id')->get() : collect();

        return response()->json([
            'enabled' => true, 'total' => $total, 'pages' => max(1, (int) ceil($total / 10)), 'page' => $page,
            'questions' => $rows->map(fn ($r) => self::present($r))->all(),
            'mine' => $mine->map(fn ($r) => self::present($r))->all(),
        ]);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        if (! self::enabled()) {
            return response()->json(['error' => ['message' => 'الأسئلة متوقفة حالياً.']], 403);
        }
        $d = $request->validate(['question' => ['required', 'string', 'min:5', 'max:500']],
            ['question.required' => 'اكتب سؤالك.', 'question.min' => 'السؤال قصير جداً.', 'question.max' => 'السؤال طويل جداً (500 حرف).']);
        $p = DB::table('products')->where('id', $id)->where('is_visible', true)->first(['id', 'name_ar']);
        if (! $p) {
            return response()->json(['error' => ['message' => 'المنتج غير موجود.']], 404);
        }
        $c = Auth::guard('customer')->user();
        // حد بسيط ضد الإزعاج: 5 أسئلة بانتظار الرد لكل عميل
        if (DB::table('product_questions')->where('customer_id', $c->id)->where('status', 'pending')->count() >= 5) {
            return response()->json(['error' => ['message' => 'لديك أسئلة بانتظار الرد. انتظر رد المتجر ثم اسأل من جديد.']], 429);
        }
        $first = trim(explode(' ', trim((string) $c->full_name))[0] ?? '') ?: 'عميل';
        $qid = DB::table('product_questions')->insertGetId([
            'product_id' => $id, 'customer_id' => $c->id, 'name' => mb_substr($first, 0, 80),
            'question' => trim(preg_replace('/\s+/u', ' ', $d['question'])), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Activity::log('question_asked', 'سؤال عن «'.$p->name_ar.'»', 'product', $id, [], (int) $c->id);
        \App\Services\Apns::later('review_new', '❓ سؤال جديد عن منتج', $p->name_ar.': '.mb_substr($d['question'], 0, 120), ['product_id' => $id]);

        return response()->json(['message' => 'وصلنا سؤالك. يظهر هنا مع الرد بعد أن يجيب المتجر، ونرسل لك إشعاراً.',
            'question' => self::present(DB::table('product_questions')->find($qid))], 201);
    }

    public static function present(object $r): array
    {
        return [
            'id' => $r->id, 'name' => $r->name, 'question' => $r->question, 'answer' => $r->answer, 'status' => $r->status,
            'created_at' => CarbonImmutable::parse($r->created_at)->toIso8601String(),
            'answered_at' => $r->answered_at ? CarbonImmutable::parse($r->answered_at)->toIso8601String() : null,
        ];
    }
}
