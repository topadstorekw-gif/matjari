<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * تقييمات ومراجعات المنتجات
 * - يقيّم فقط العميل الذي اشترى المنتج فعلاً في طلب «مكتمل» (تم التوصيل) — والتقييم مربوط بذلك الطلب
 * - تقييم واحد لكل عميل على كل منتج (قيد فريد في قاعدة البيانات)
 * - لا يُنشر إلا بعد موافقة الإدارة، وتعديله يعيده للمراجعة
 */
class Reviews
{
    public const PER_PAGE = 10;

    /** حالات الطلب التي تسمح بالتقييم: تم التوصيل */
    public const ELIGIBLE_STATUSES = ['completed'];

    public static function enabled(): bool
    {
        try {
            return (bool) (app(Settings::class)->get('features')['reviews'] ?? true);
        } catch (\Throwable) {
            return false;
        }
    }

    /** الاسم المعروض للعموم: الاسم الأول + أول حرف من اسم العائلة («سارة ع.») */
    public static function displayName(string $full): string
    {
        $parts = preg_split('/\s+/u', trim($full)) ?: [];
        $first = $parts[0] ?? 'عميل';
        $family = count($parts) > 1 ? (string) end($parts) : '';
        if (mb_strlen($family) > 3 && mb_substr($family, 0, 2) === 'ال') {
            $family = mb_substr($family, 2);   // «العتيبي» ← «ع.»
        }
        $last = $family !== '' ? mb_substr($family, 0, 1).'.' : '';

        return mb_substr(trim("{$first} {$last}"), 0, 60);
    }

    /**
     * طلب الشراء الموثّق: أحدث طلب مكتمل للعميل فيه هذا المنتج
     * (طلباته من حسابه، أو طلبات بنفس بريده المؤكَّد قبل إنشاء الحساب)
     */
    public static function purchaseOrder(Customer $c, int $productId): ?object
    {
        return DB::table('orders as o')
            ->join('order_items as i', 'i.order_id', '=', 'o.id')
            ->where('i.product_id', $productId)
            ->whereIn('o.status', self::ELIGIBLE_STATUSES)
            ->where(fn ($w) => $w->where('o.customer_id', $c->id)
                ->when($c->email_verified_at, fn ($x) => $x->orWhere(fn ($y) => $y->whereNull('o.customer_id')->where('o.customer_email', $c->email))))
            ->orderByDesc('o.id')
            ->first(['o.id', 'o.order_number', 'o.created_at']);
    }

    /** هل اشترى المنتج في طلب لم يكتمل بعد؟ (لنقول له: تستطيع التقييم بعد استلام الطلب) */
    public static function hasPendingPurchase(Customer $c, int $productId): bool
    {
        return DB::table('orders as o')->join('order_items as i', 'i.order_id', '=', 'o.id')
            ->where('i.product_id', $productId)->where('o.customer_id', $c->id)
            ->whereIn('o.status', ['new', 'processing', 'on_hold', 'shipped'])->exists();
    }

    /** يعيد حساب متوسط التقييم وعدده للمنتج (التقييمات المنشورة فقط) */
    public static function refresh(int $productId): void
    {
        $r = DB::table('reviews')->where('product_id', $productId)->where('status', 'approved')
            ->selectRaw('COUNT(*) as n, AVG(rating) as avg')->first();
        DB::table('products')->where('id', $productId)->update([
            'rating_count' => (int) $r->n,
            'rating_avg' => $r->n ? round((float) $r->avg, 1) : 0,
        ]);
        Cache::forget('sitemap.xml');
    }

    /** ملخص التقييمات: المتوسط والعدد وتوزيع النجوم */
    public static function summary(int $productId): array
    {
        $rows = DB::table('reviews')->where('product_id', $productId)->where('status', 'approved')
            ->groupBy('rating')->pluck(DB::raw('COUNT(*)'), 'rating');
        $count = (int) $rows->sum();
        $avg = $count ? round($rows->map(fn ($n, $r) => $n * $r)->sum() / $count, 1) : 0;
        $dist = [];
        for ($s = 5; $s >= 1; $s--) {
            $dist[$s] = (int) ($rows[$s] ?? 0);
        }

        return ['average' => $avg, 'count' => $count, 'distribution' => $dist];
    }

    /** التقييمات المنشورة لصفحة المنتج */
    public static function list(int $productId, string $sort = 'new', int $page = 1, int $per = self::PER_PAGE): array
    {
        $q = DB::table('reviews')->where('product_id', $productId)->where('status', 'approved');
        $total = (clone $q)->count();
        match ($sort) {
            'top' => $q->orderByDesc('rating')->orderByDesc('created_at'),
            'low' => $q->orderBy('rating')->orderByDesc('created_at'),
            default => $q->orderByDesc('created_at'),
        };
        $q->orderByDesc('id');
        $rows = $q->forPage(max(1, $page), $per)->get();

        return [
            'reviews' => $rows->map(fn ($r) => self::present($r))->all(),
            'total' => $total,
            'page' => max(1, $page),
            'pages' => (int) max(1, ceil($total / $per)),
        ];
    }

    /** بيانات تقييم للعرض في المتجر (بدون أي بيانات خاصة بالعميل) */
    public static function present(object $r, bool $mine = false): array
    {
        $out = [
            'id' => $r->id,
            'rating' => (int) $r->rating,
            'title' => $r->title,
            'body' => $r->body,
            'author' => $r->author_name,
            'verified' => (bool) $r->order_id,
            'date' => Carbon::parse($r->created_at)->toIso8601String(),
            'edited' => (bool) $r->edited_at,
            'reply' => $r->reply,
            'reply_date' => $r->replied_at ? Carbon::parse($r->replied_at)->toIso8601String() : null,
        ];
        if ($mine) {
            $out['status'] = $r->status;
            $out['reject_reason'] = $r->reject_reason;
        }

        return $out;
    }

    /** ينظّف نص التقييم: بدون HTML، ومسافات وأسطر معقولة */
    public static function clean(?string $s, int $max): string
    {
        $s = strip_tags((string) $s);
        $s = preg_replace("/\r\n?/", "\n", $s);
        $s = preg_replace("/[ \t]+/u", ' ', $s);
        $s = preg_replace("/\n{3,}/", "\n\n", $s);

        return mb_substr(trim($s), 0, $max);
    }

    /** عدد التقييمات بانتظار الموافقة (للوحة التحكم) */
    public static function pendingCount(): int
    {
        return DB::table('reviews')->where('status', 'pending')->count();
    }
}
