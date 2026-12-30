<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * الكوبونات والعروض: نفس الحساب في السلة وصفحة الدفع وعند إنشاء الطلب (الخادم هو المرجع دائماً).
 * - الكود: يكتبه العميل في السلة. العرض التلقائي (is_auto): يُطبَّق بدون كود متى تحققت شروطه.
 * - خصم واحد فقط لكل طلب: الكود الذي أدخله العميل، وإلا أفضل عرض تلقائي.
 */
class Coupons
{
    public const TYPES = ['percent' => 'نسبة مئوية', 'fixed' => 'مبلغ ثابت', 'free_shipping' => 'شحن مجاني'];

    public const APPLIES = ['all' => 'كل المنتجات', 'products' => 'منتجات معينة', 'categories' => 'أقسام معينة', 'brands' => 'علامات تجارية معينة'];

    public const SCOPES = ['all' => 'كل العملاء', 'registered' => 'العملاء المسجلين فقط', 'new' => 'الطلب الأول فقط'];

    public static function settings(): array
    {
        return app(Settings::class)->get('coupons');
    }

    public static function codesEnabled(): bool
    {
        return (bool) (self::settings()['codes_enabled'] ?? true);
    }

    public static function offersEnabled(): bool
    {
        return (bool) (self::settings()['offers_enabled'] ?? true);
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public static function find(string $code, bool $lock = false): ?object
    {
        $q = DB::table('coupons')->where('code', self::normalize($code))->where('is_auto', false);

        return ($lock ? $q->lockForUpdate() : $q)->first();
    }

    /**
     * سطور السلة بأسعار قاعدة البيانات الحالية + القسم والعلامة لكل منتج
     *
     * @param  array  $items  [['id' => 'db-12', 'qty' => 2], ...]
     * @return array{lines: array, subtotal: float, count: int, bundle?: ?array} bundle = السعر الخاص لكماليات «كمّل جهازك» (Bundles)
     */
    public static function lines(array $items): array
    {
        $qty = [];
        foreach ($items as $i) {
            if ($m = ProductOptions::parse($i['id'] ?? '')) {
                $k = $m[1] === null ? $m[0] : $m[0].'-'.$m[1];   // كل خيار (لون…) سطر وحده
                $qty[$k] = min(99, ($qty[$k] ?? 0) + max(1, (int) ($i['qty'] ?? 1)));
            }
        }
        if (! $qty) {
            return ['lines' => [], 'subtotal' => 0.0, 'count' => 0];
        }
        $ids = array_values(array_unique(array_map('intval', array_keys($qty))));
        $products = DB::table('products')->whereIn('id', $ids)->where('is_visible', true)->get(['id', 'brand_id', 'category_id'])->keyBy('id');
        $variants = DB::table('product_variants')->whereIn('product_id', $ids)->where('is_active', true)->orderBy('id')->get()
            ->groupBy('product_id');
        $withOpts = ProductOptions::among($ids);
        $cats = DB::table('category_product')->whereIn('product_id', $ids)->get()->groupBy('product_id');

        $lines = [];
        $subtotal = 0.0;
        $count = 0;
        foreach ($qty as $k => $q) {
            [$pid, $vid] = ProductOptions::parse('db-'.$k);
            $p = $products[$pid] ?? null;
            $v = ProductOptions::pickLine($variants[$pid] ?? collect(), isset($withOpts[$pid]), $vid);
            if (! $p || ! $v) {
                continue;
            }
            $price = round((float) $v->price, 3);
            $old = $v->compare_at_price !== null ? (float) $v->compare_at_price : null;
            $catIds = ($cats[$pid] ?? collect())->pluck('category_id')->map(fn ($c) => (int) $c)->all();
            if ($p->category_id && ! in_array((int) $p->category_id, $catIds, true)) {
                $catIds[] = (int) $p->category_id;
            }
            $lines[] = ['key' => (string) $k, 'product_id' => $pid, 'qty' => $q, 'price' => $price, 'total' => round($price * $q, 3),
                'on_sale' => $old !== null && $old > $price, 'brand_id' => $p->brand_id ? (int) $p->brand_id : null, 'categories' => $catIds];
            $subtotal += $price * $q;
            $count += $q;
        }

        return ['lines' => $lines, 'subtotal' => round($subtotal, 3), 'count' => $count, 'bundle' => Bundles::forLines($lines)];
    }

    /** القسم وكل الأقسام الفرعية تحته */
    private static function withChildren(array $ids): array
    {
        $all = array_map('intval', $ids);
        $parents = DB::table('categories')->whereNotNull('parent_id')->pluck('parent_id', 'id');
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($parents as $id => $parent) {
                if (in_array((int) $parent, $all, true) && ! in_array((int) $id, $all, true)) {
                    $all[] = (int) $id;
                    $changed = true;
                }
            }
        }

        return $all;
    }

    /** السطور التي يشملها الكوبون */
    public static function eligible(object $c, array $lines): array
    {
        $targets = array_map('intval', json_decode((string) $c->target_ids, true) ?: []);
        $exclude = array_map('intval', json_decode((string) $c->exclude_ids, true) ?: []);
        if (($c->applies_to ?? 'all') === 'categories') {
            $targets = self::withChildren($targets);
        }

        return array_values(array_filter($lines, function ($l) use ($c, $targets, $exclude) {
            if (in_array($l['product_id'], $exclude, true) || (! empty($c->exclude_sale) && $l['on_sale'])) {
                return false;
            }

            return match ($c->applies_to ?? 'all') {
                'products' => in_array($l['product_id'], $targets, true),
                'categories' => (bool) array_intersect($l['categories'], $targets),
                'brands' => $l['brand_id'] !== null && in_array($l['brand_id'], $targets, true),
                default => true,
            };
        }));
    }

    /** طلبات هذا العميل السابقة (غير الملغاة) — بالحساب أو الجوال أو البريد */
    /** مرات الاستخدام الفعلية: used_count ناقص الطلبات الملغية بنفس الكود (الطلب الملغي لا يستهلك الكود) */
    public static function used(object $c): int
    {
        $cancelled = isset($c->id) ? DB::table('orders')->where('coupon_id', $c->id)->where('status', 'cancelled')->count() : 0;

        return max(0, (int) $c->used_count - $cancelled);
    }

    private static function ordersOf(array $who)
    {
        $id = $who['customer_id'] ?? null;
        $phone = trim((string) ($who['phone'] ?? ''));
        $email = mb_strtolower(trim((string) ($who['email'] ?? '')));
        if (! $id && $phone === '' && $email === '') {
            return null;
        }

        return DB::table('orders')->whereNotIn('status', ['cancelled'])->where(function ($q) use ($id, $phone, $email) {
            $q->whereRaw('1 = 0');
            if ($id) {
                $q->orWhere('customer_id', $id);
            }
            if ($phone !== '') {
                $q->orWhere('customer_phone', $phone);
            }
            if ($email !== '') {
                $q->orWhereRaw('LOWER(customer_email) = ?', [$email]);
            }
        });
    }

    /**
     * هل ينطبق الكوبون؟ وكم الخصم؟
     *
     * @param  array  $cart  نتيجة lines()
     * @param  ?string  $country  null في السلة (الدولة تُختار في صفحة الدفع)
     * @param  array  $who  customer_id / phone / email (المتاح منها)
     * @return array{ok: bool, error?: string, discount?: float, free_shipping?: bool}
     */
    public static function evaluate(object $c, array $cart, ?string $country, array $who): array
    {
        $fail = fn (string $m) => ['ok' => false, 'error' => $m];
        $now = CarbonImmutable::now();
        if (! $c->is_active) {
            return $fail('هذا الكود غير صحيح أو منتهي.');
        }
        if ($c->starts_at && $now->lt(CarbonImmutable::parse($c->starts_at))) {
            return $fail('هذا الكود لم يبدأ بعد.');
        }
        if ($c->ends_at && $now->gt(CarbonImmutable::parse($c->ends_at))) {
            return $fail('انتهت صلاحية هذا الكود.');
        }
        if ($c->usage_limit !== null && self::used($c) >= $c->usage_limit) {
            return $fail('انتهى عدد مرات استخدام هذا الكود.');
        }
        $countries = json_decode((string) $c->countries, true) ?: [];
        if ($country && $countries && ! in_array($country, $countries, true)) {
            return $fail('هذا الكود غير متاح للشحن إلى '.(Settings::COUNTRY_NAMES[$country] ?? $country).'.');
        }
        $scope = $c->customer_scope ?? 'all';
        if ($scope === 'registered' && empty($who['customer_id'])) {
            return $fail('هذا الكود للعملاء المسجلين فقط. سجّل دخولك لاستخدامه.');
        }
        $orders = self::ordersOf($who);
        if ($scope === 'new' && $orders && (clone $orders)->exists()) {
            return $fail('هذا الكود للطلب الأول فقط.');
        }
        if ((int) $c->per_customer_limit > 0 && $orders && (clone $orders)->where('coupon_id', $c->id)->count() >= (int) $c->per_customer_limit) {
            return $fail((int) $c->per_customer_limit === 1 ? 'استخدمت هذا الكود من قبل.' : 'وصلت للحد الأقصى لاستخدام هذا الكود.');
        }
        if ($cart['subtotal'] < (float) $c->min_order) {
            return $fail('هذا الكود يتطلب طلباً بقيمة '.number_format((float) $c->min_order, 3).' د.ك أو أكثر.');
        }
        if ((int) ($c->min_items ?? 0) > 0 && $cart['count'] < (int) $c->min_items) {
            return $fail('هذا الكود يتطلب '.(int) $c->min_items.' قطع أو أكثر في السلة.');
        }
        $lines = self::eligible($c, $cart['lines']);
        if (! $lines) {
            return $fail('هذا الكود لا ينطبق على المنتجات الموجودة في سلتك.');
        }
        $calc = function (array $lines) use ($c) {
            $base = array_sum(array_column($lines, 'total'));
            if ($c->type === 'percent') {
                $off = $base * (float) $c->value / 100;

                return round($c->max_discount !== null && (float) $c->max_discount > 0 ? min($off, (float) $c->max_discount) : $off, 3);
            }

            return $c->type === 'fixed' ? round(min((float) $c->value, $base), 3) : 0.0;
        };
        $discount = $calc($lines);
        // مع السعر الخاص لكماليات «كمّل جهازك»: القطعة الواحدة لا تأخذ خصمين — السعر الخاص لها والكوبون على الباقي،
        // أو الكوبون على الكل بدون السعر الخاص إذا كان أوفر للعميل
        $bundle = 0.0;
        if ($b = $cart['bundle'] ?? null) {
            $with = round($b['discount'] + $calc(self::eligible($c, Bundles::rest($cart['lines'], $b))), 3);
            if ($with >= $discount) {
                [$discount, $bundle] = [$with, $b['discount']];
            }
        }

        return ['ok' => true, 'discount' => $discount, 'bundle' => $bundle, 'free_shipping' => $c->type === 'free_shipping' || ! empty($c->free_shipping)];
    }

    /** أفضل عرض تلقائي ينطبق على السلة */
    public static function bestAuto(array $cart, ?string $country, array $who): ?array
    {
        if (! self::offersEnabled() || ! $cart['lines']) {
            return null;
        }
        $best = null;
        foreach (DB::table('coupons')->where('is_auto', true)->where('is_active', true)->get() as $c) {
            $r = self::evaluate($c, $cart, $country, $who);
            if (! $r['ok']) {
                continue;
            }
            $score = $r['discount'] + ($r['free_shipping'] ? 0.0005 : 0);
            if (! $best || $score > $best['score']) {
                $best = ['coupon' => $c, 'result' => $r, 'score' => $score];
            }
        }

        return $best;
    }

    /** نص قصير للخصم: «خصم 10%»، «خصم 5.000 د.ك»، «شحن مجاني» */
    public static function label(object $c): string
    {
        $t = match ($c->type) {
            'percent' => 'خصم '.rtrim(rtrim(number_format((float) $c->value, 2, '.', ''), '0'), '.').'%',
            'fixed' => 'خصم '.number_format((float) $c->value, 3).' د.ك',
            default => 'شحن مجاني',
        };

        return $c->type !== 'free_shipping' && ! empty($c->free_shipping) ? $t.' + شحن مجاني' : $t;
    }

    /** ما يُحفظ في الطلب (coupon_code): الكود، أو اسم العرض التلقائي */
    public static function orderLabel(object $c): string
    {
        return $c->is_auto ? mb_substr((string) ($c->title ?: self::label($c)), 0, 60) : $c->code;
    }

    public static function present(object $c, array $r): array
    {
        return [
            'code' => $c->is_auto ? null : $c->code,
            'auto' => (bool) $c->is_auto,
            'title' => $c->title ?: self::label($c),
            'label' => self::label($c),
            'bundle' => $r['bundle'] ?? 0.0,   // منه: السعر الخاص لكماليات «كمّل جهازك» (داخل discount)
            'discount' => $r['discount'],
            'free_shipping' => $r['free_shipping'],
        ];
    }
}
