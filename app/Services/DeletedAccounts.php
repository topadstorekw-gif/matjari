<?php

namespace App\Services;

use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\OrderController;
use App\Models\Customer;
use App\Support\Has;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * الحسابات المحذوفة: نسخة كاملة من حساب العميل قبل حذفه (حماية المتجر من التلاعب والشكاوي والاحتيال)
 * + حظر بيانات الحساب المحذوف من فتح حساب جديد أو الطلب + تنبيه «مطابق لحساب محذوف» في العملاء والطلبات
 */
class DeletedAccounts
{
    public static function ready(): bool
    {
        return Has::table('deleted_customers');
    }

    /** يحفظ نسخة الحساب قبل حذفه — يُستدعى قبل حذف صف العميل (الروابط ما زالت موجودة) */
    public static function archive(Customer $c, ?Request $request = null, ?string $reason = null): ?int
    {
        if (! self::ready()) {
            return null;
        }
        $id = (int) $c->id;
        $dial = (string) DB::table('countries')->where('code', $c->phone_country)->value('dial_code');
        $orders = DB::table('orders')->where('customer_id', $id)->orderByDesc('created_at')->get();
        $valid = $orders->whereNotIn('status', ['cancelled', 'refunded']);
        $open = $orders->whereNotIn('status', ['cancelled', 'refunded', 'completed'])->count();
        $items = DB::table('order_items')->whereIn('order_id', $orders->pluck('id'))->get(['order_id', 'name_ar', 'variant_ar', 'qty', 'line_total'])->groupBy('order_id');
        $payments = DB::table('payments')->whereIn('order_id', $orders->pluck('id'))->orderBy('id')
            ->get(['order_id', 'provider', 'provider_ref', 'method', 'amount', 'currency_code', 'status', 'created_at']);

        // عناوين IP: من الطلبات وسجل النشاط والزيارات
        $ips = [];
        $add = function (?string $ip, $at, int $n = 1) use (&$ips) {
            $ip = trim((string) $ip);
            if ($ip === '' || $ip === '0.0.0.0') {
                return;
            }
            $ips[$ip] ??= ['ip' => $ip, 'n' => 0, 'last' => null];
            $ips[$ip]['n'] += $n;
            if ($at && (! $ips[$ip]['last'] || (string) $at > $ips[$ip]['last'])) {
                $ips[$ip]['last'] = (string) $at;
            }
        };
        foreach ($orders as $o) {
            $add($o->client_ip ?? null, $o->created_at);
        }
        $visitors = [];
        if (Has::table('activity_visits')) {
            foreach (DB::table('activity_visits')->where('customer_id', $id)->orderByDesc('last_seen_at')->limit(500)->get(['visitor_id', 'ip', 'device', 'last_seen_at']) as $v) {
                $add($v->ip, $v->last_seen_at);
                $visitors[$v->visitor_id] ??= ['visitor' => $v->visitor_id, 'device' => $v->device, 'last' => $v->last_seen_at];
            }
        }
        $activity = Has::table('activity_logs')
            ? DB::table('activity_logs')->where('customer_id', $id)->orderByDesc('id')->limit(300)->get(['type', 'label', 'ip', 'ref_type', 'ref_id', 'created_at']) : collect();
        foreach ($activity as $a) {
            $add($a->ip, $a->created_at, 0);
        }
        $ip = $request ? ClientIp::get($request) : null;
        $add($ip, now());
        $ipList = collect($ips)->sortByDesc('last')->values()->take(100)->all();

        $ua = $request ? (string) $request->userAgent() : '';
        $platform = strtolower((string) $request?->header('X-App-Platform'));
        $data = [
            'customer' => collect($c->getAttributes())->except(['password', 'remember_token'])->all(),
            'addresses' => DB::table('customer_addresses')->where('customer_id', $id)->get()->map(fn ($a) => (array) $a)->all(),
            'orders' => $orders->map(fn ($o) => [
                'id' => $o->id, 'number' => OrderNumber::of($o), 'status' => $o->status,
                'status_ar' => CustomerAccountController::STATUS[$o->status] ?? $o->status,
                'total' => (float) $o->total, 'payment_method' => $o->payment_method,
                'payment_label' => OrderController::PAYMENT_LABELS[$o->payment_method] ?? $o->payment_method,
                'payment_status' => $o->payment_status, 'name' => $o->customer_name, 'phone' => $o->customer_phone, 'email' => $o->customer_email,
                'address' => json_decode((string) $o->shipping_address, true), 'ip' => $o->client_ip ?? null, 'source' => $o->source ?? null,
                'created_at' => $o->created_at,
                'items' => ($items[$o->id] ?? collect())->map(fn ($i) => ['name' => $i->name_ar, 'variant' => $i->variant_ar, 'qty' => (int) $i->qty, 'total' => (float) $i->line_total])->values()->all(),
            ])->values()->all(),
            'payment_methods' => $orders->groupBy('payment_method')->map(fn ($g, $m) => [
                'method' => $m, 'label' => OrderController::PAYMENT_LABELS[$m] ?? $m, 'orders' => $g->count(), 'total' => round((float) $g->sum('total'), 3),
            ])->values()->all(),
            'payments' => $payments->map(fn ($p) => (array) $p)->all(),
            'devices' => Has::table('app_devices')
                ? DB::table('app_devices')->where('customer_id', $id)->get(['id', 'platform', 'app_version', 'created_at', 'last_seen_at'])->map(fn ($d) => (array) $d)->all() : [],
            'visitors' => array_values(array_slice($visitors, 0, 50)),
            'reviews' => Has::table('reviews')
                ? DB::table('reviews as r')->leftJoin('products as p', 'p.id', '=', 'r.product_id')->where('r.customer_id', $id)
                    ->get(['r.product_id', 'p.name_ar as product', 'r.rating', 'r.title', 'r.body', 'r.status', 'r.reply', 'r.ip', 'r.created_at'])->map(fn ($r) => (array) $r)->all() : [],
            'questions' => Has::table('product_questions')
                ? DB::table('product_questions as q')->leftJoin('products as p', 'p.id', '=', 'q.product_id')->where('q.customer_id', $id)
                    ->get(['q.product_id', 'p.name_ar as product', 'q.question', 'q.answer', 'q.status', 'q.created_at'])->map(fn ($q) => (array) $q)->all() : [],
            'returns' => Has::table('return_requests')
                ? DB::table('return_requests')->where('customer_id', $id)->get(['order_id', 'type', 'reason', 'note', 'status', 'created_at'])->map(fn ($r) => (array) $r)->all() : [],
            'activity' => $activity->map(fn ($a) => (array) $a)->all(),
            'signup' => CustomerInfo::of($c->getAttributes() + ['id' => $id]),   // «معلومات العميل»: من أين سجّل + IP والمتصفح والدولة
            'logins' => CustomerInfo::loginRows($id),   // سجل الدخول (الموقع / أندرويد / آيفون)
            'deleted' => ['ip' => $ip, 'user_agent' => mb_substr($ua, 0, 400), 'platform' => $platform ?: 'web', 'country' => $request ? ClientIp::country($request) : null],
        ];

        return DB::table('deleted_customers')->insertGetId([
            'customer_id' => $id, 'full_name' => (string) $c->full_name, 'email' => Str::lower((string) $c->email),
            'phone_country' => $c->phone_country, 'phone' => $c->phone, 'phone_full' => $dial !== '' ? '+'.$dial.$c->phone : null,
            'registered_at' => $c->created_at, 'last_login_at' => $c->last_login_at, 'email_verified_at' => $c->email_verified_at,
            'status_before' => $c->status, 'deleted_at' => now(), 'deleted_ip' => $ip,
            'deleted_device' => $ua !== '' ? mb_substr(UserAgent::describe(UserAgent::parse($ua)), 0, 190) : null,
            'deleted_via' => in_array($platform, ['android', 'ios'], true) ? $platform : 'web',
            'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 300) : null,
            'orders_count' => $valid->count(), 'orders_total' => round((float) $valid->sum('total'), 3), 'open_orders' => $open,
            'ips' => json_encode($ipList), 'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'blocked' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** حساب محذوف «محظور» بنفس الجوال أو البريد — يمنع فتح حساب جديد أو الطلب */
    public static function blockedFor(?string $country, ?string $phone, ?string $email, ?string $phoneFull = null): ?object
    {
        if (! self::ready()) {
            return null;
        }
        $email = Str::lower(trim((string) $email));
        $phone = trim((string) $phone);
        if ($email === '' && $phone === '' && ! $phoneFull) {
            return null;
        }

        return DB::table('deleted_customers')->where('blocked', true)->where(function ($w) use ($country, $phone, $email, $phoneFull) {
            $w->whereRaw('1 = 0')
                ->when($email !== '', fn ($x) => $x->orWhere('email', $email))
                ->when($phone !== '' && $country, fn ($x) => $x->orWhere(fn ($y) => $y->where('phone_country', strtoupper($country))->where('phone', $phone)))
                ->when($phoneFull, fn ($x) => $x->orWhere('phone_full', $phoneFull));
        })->orderByDesc('id')->first(['id', 'full_name']);
    }

    /**
     * الحسابات المحذوفة المطابقة (الجوال، البريد، IP) — لتنبيه المدير في صفحة العميل والطلب
     *
     * @return array<int, array>
     */
    public static function matches(?string $country, ?string $phone, ?string $email, array $ips = [], ?string $phoneFull = null, ?int $exceptCustomer = null): array
    {
        if (! self::ready()) {
            return [];
        }
        $email = Str::lower(trim((string) $email));
        $phone = trim((string) $phone);
        $ips = array_values(array_unique(array_filter(array_map(fn ($i) => trim((string) $i), $ips))));
        $rows = DB::table('deleted_customers')->where(function ($w) use ($country, $phone, $email, $phoneFull, $ips) {
            $w->whereRaw('1 = 0')
                ->when($email !== '', fn ($x) => $x->orWhere('email', $email))
                ->when($phone !== '' && $country, fn ($x) => $x->orWhere(fn ($y) => $y->where('phone_country', strtoupper($country))->where('phone', $phone)))
                ->when($phoneFull, fn ($x) => $x->orWhere('phone_full', $phoneFull));
            foreach (array_slice($ips, 0, 20) as $ip) {
                $w->orWhere('ips', 'like', '%"ip":"'.addcslashes($ip, '%_\\').'"%')->orWhere('deleted_ip', $ip);
            }
        })->when($exceptCustomer, fn ($w) => $w->where('customer_id', '!=', $exceptCustomer))
            ->orderByDesc('blocked')->orderByDesc('deleted_at')->limit(5)
            ->get(['id', 'customer_id', 'full_name', 'email', 'phone_country', 'phone', 'phone_full', 'deleted_at', 'blocked', 'ips', 'deleted_ip', 'orders_count']);

        return $rows->map(function ($r) use ($country, $phone, $email, $phoneFull, $ips) {
            $by = [];
            if ($email !== '' && $r->email === $email) {
                $by[] = 'البريد';
            }
            if (($phone !== '' && $country && $r->phone_country === strtoupper($country) && $r->phone === $phone) || ($phoneFull && $r->phone_full === $phoneFull)) {
                $by[] = 'الجوال';
            }
            $known = array_merge(array_column(json_decode((string) $r->ips, true) ?: [], 'ip'), [$r->deleted_ip]);
            if (array_intersect($ips, $known)) {
                $by[] = 'عنوان IP';
            }

            return ['id' => $r->id, 'name' => $r->full_name, 'deleted_at' => $r->deleted_at, 'blocked' => (bool) $r->blocked,
                'orders' => (int) $r->orders_count, 'by' => $by];
        })->filter(fn ($m) => $m['by'])->values()->all();
    }
}
