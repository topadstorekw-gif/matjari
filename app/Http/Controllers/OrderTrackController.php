<?php

namespace App\Http\Controllers;

use App\Mail\StoreEmail;
use App\Services\Activity;
use App\Services\CodeQuota;
use App\Services\OrderAccess;
use App\Services\OrderNumber;
use App\Services\Settings;
use App\Services\SiteUrl;
use App\Services\StoreMailer;
use App\Services\WhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * صفحة «تتبع طلبك» (/track):
 * 1) رقم الطلب + الجوال أو البريد المستخدم في الطلب ← يظهر الطلب مباشرة.
 * 2) الجوال أو البريد فقط ← رمز من 6 أرقام (واتساب للجوال، بريد للبريد) ← تظهر كل طلباته.
 * عند النجاح نعطي المتصفح إذناً مؤقتاً لفتح روابط هذه الطلبات (OrderAccess::grant).
 * الردود عامة ولا تكشف إن كان الرقم أو البريد له طلبات لدينا.
 */
class OrderTrackController extends Controller
{
    private const NOT_FOUND = 'لم نجد طلباً بهذه البيانات. تأكد من رقم الطلب والجوال أو البريد المستخدم في الطلب.';

    /** أقصى محاولات خاطئة لرقم الطلب مع نفس الجوال أو البريد خلال 24 ساعة */
    public const LOOKUP_DAILY = 20;

    public function __construct(private Settings $settings) {}

    /** POST /api/track-order/lookup {order, contact} */
    public function lookup(Request $request): JsonResponse
    {
        $d = $request->validate([
            'order' => ['required', 'string', 'max:30'],
            'contact' => ['required', 'string', 'max:150'],
        ], ['order.*' => 'اكتب رقم الطلب.', 'contact.*' => 'اكتب رقم الجوال أو البريد الإلكتروني المستخدم في الطلب.']);

        // المحاولات الخاطئة فقط تُحسب: 10 كل 15 دقيقة لكل IP، و20 في اليوم لنفس الجوال أو البريد من أي مكان
        $ipKey = 'track-lookup:'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 10)) {
            return $this->fail('محاولات كثيرة. حاول بعد '.ceil(RateLimiter::availableIn($ipKey) / 60).' دقيقة.', 429);
        }
        $contact = $this->contact($d['contact']);
        if (! $contact) {
            return $this->fail('اكتب رقم جوال صحيح (8 أرقام على الأقل) أو بريداً إلكترونياً صحيحاً.', 422);
        }
        $contactKey = 'track-lookup-to:'.sha1($contact['type'] === 'phone' ? substr($contact['value'], -8) : $contact['value']);
        if (RateLimiter::tooManyAttempts($contactKey, self::LOOKUP_DAILY)) {
            return $this->fail('محاولات كثيرة بهذه البيانات اليوم. استخدم خيار رمز التحقق على الجوال أو البريد، أو تواصل معنا.', 429);
        }

        $number = trim(ltrim(trim($d['order']), '#'));
        $o = OrderNumber::find($number);
        // الرقم القديم فقط لمن فتح رابط الطلب نفسه في هذه الجلسة، ونفس الرد سواء وُجد الطلب أو لا
        if (OrderNumber::isOld($number) && (! $o || ! OrderAccess::hasOldLink((int) $o->id))) {
            return $this->fail('هذا رقم قديم. اكتب رقم الطلب الجديد المكوّن من 6 أرقام، أو استخدم خيار رمز التحقق على الجوال أو البريد.', 422);
        }
        if (! $o || ! $this->matches($o, $contact)) {
            RateLimiter::hit($ipKey, 15 * 60);
            RateLimiter::hit($contactKey, 24 * 3600);

            return $this->fail(self::NOT_FOUND, 404);
        }
        OrderAccess::grant([$o->id]);
        Activity::log('order_track', 'تتبع الطلب '.OrderNumber::of($o), null, null, ['via' => 'order_number'], $o->customer_id);

        return response()->json(['orders' => [$this->summary($o)]]);
    }

    /** POST /api/track-order/send {contact}: رمز تحقق على واتساب أو البريد */
    public function send(Request $request, WhatsApp $wa, StoreMailer $mailer): JsonResponse
    {
        $d = $request->validate(['contact' => ['required', 'string', 'max:150']], ['contact.*' => 'اكتب رقم الجوال أو البريد الإلكتروني.']);
        $contact = $this->contact($d['contact']);
        if (! $contact) {
            return $this->fail('اكتب رقم جوال صحيح (8 أرقام على الأقل) أو بريداً إلكترونياً صحيحاً.', 422);
        }
        $phone = $contact['type'] === 'phone';
        if ($phone && ! $wa->codeReady()) {
            return $this->fail('التتبع برقم الجوال وحده غير متاح حالياً. استخدم بريدك الإلكتروني، أو رقم الطلب مع الجوال.', 422);
        }
        if (! $phone && ! $mailer->configured()) {
            return $this->fail('التتبع بالبريد وحده غير متاح حالياً. استخدم رقم الطلب مع البريد أو الجوال.', 422);
        }

        $key = 'track-send:'.$contact['type'].':'.$contact['value'];
        $ipKey = 'track-send-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return $this->fail('انتظر '.RateLimiter::availableIn($key).' ثانية قبل طلب رمز جديد.', 429);
        }
        if (RateLimiter::tooManyAttempts($ipKey, 5)) {
            return $this->fail('طلبات كثيرة. حاول بعد '.ceil(RateLimiter::availableIn($ipKey) / 60).' دقيقة.', 429);
        }
        if ($full = $phone ? CodeQuota::whatsapp($contact['value']) : CodeQuota::email($contact['value'])) {
            return $this->fail($full, 429);
        }
        RateLimiter::hit($key, 60);
        RateLimiter::hit($ipKey, 30 * 60);

        $orders = $this->ordersFor($contact);
        if ($orders->isNotEmpty()) {
            $code = (string) random_int(100000, 999999);
            Cache::put($this->codeKey($contact), ['ids' => $orders->pluck('id')->all(), 'hash' => Hash::make($code), 'tries' => 0, 'exp' => now()->addMinutes(10)->timestamp], now()->addMinutes(10));
            $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
            if ($phone) {
                // الرمز يذهب لرقم الجوال المحفوظ في الطلب نفسه
                $c = $wa->cfg();
                $event = ($c['provider'] ?? '') === 'meta' ? 'otp' : 'track';
                $err = $wa->send((string) $orders->first()->customer_phone, $event, ['code' => $code, 'store' => $store], [$code]);
            } else {
                $err = $mailer->send($contact['value'], new StoreEmail(
                    subjectLine: "رمز تتبع طلباتك | {$store}",
                    heading: 'رمز تتبع طلباتك',
                    lines: ['استخدم هذا الرمز في صفحة «تتبع طلبك» لعرض طلباتك وفواتيرها:'],
                    after: ['الرمز صالح لمدة 10 دقائق.', 'لا تشارك هذا الرمز مع أي أحد. إذا لم تطلبه تجاهل هذه الرسالة.'],
                    storeName: $store, storeUrl: SiteUrl::to('/'), preheader: "رمز التحقق: {$code}", code: $code, app: true,
                ));
            }
            if ($err) {
                Log::warning('[track] تعذّر إرسال رمز التتبع ('.$contact['type'].'): '.$err);
            } elseif ($phone) {
                CodeQuota::whatsappSent();
            }
        }

        return response()->json([
            'channel' => $phone ? 'whatsapp' : 'email',
            'message' => $phone
                ? 'إذا كان لهذا الرقم طلبات لدينا، سيصلك رمز من 6 أرقام على واتساب خلال لحظات.'
                : 'إذا كان لهذا البريد طلبات لدينا، ستصلك رسالة فيها رمز من 6 أرقام خلال لحظات.',
        ]);
    }

    /** POST /api/track-order/verify {contact, code} */
    public function verify(Request $request): JsonResponse
    {
        $d = $request->validate([
            'contact' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:10'],
        ], ['code.*' => 'اكتب الرمز المكوّن من 6 أرقام.']);
        $contact = $this->contact($d['contact']);
        $code = preg_replace('/\D/', '', strtr($d['code'], ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        // بقفل: 5 محاولات فعلاً حتى مع الطلبات المتزامنة
        [$st, $row, $left] = $contact ? \App\Services\CachedCode::check($this->codeKey($contact), $code) : ['missing', null, 0];
        if ($st === 'missing') {
            return $this->fail('الرمز غير صحيح أو انتهت صلاحيته. اطلب رمزاً جديداً.', 422);
        }
        if ($st === 'busy') {
            return $this->fail('حاول مرة أخرى بعد لحظات.', 429);
        }
        if ($st === 'locked') {
            return $this->fail('محاولات خاطئة كثيرة. اطلب رمزاً جديداً.', 422);
        }
        if ($st === 'wrong') {
            return $this->fail('الرمز غير صحيح. تبقّى '.$left.' محاولات.', 422);
        }
        OrderAccess::grant($row['ids']);
        $orders = DB::table('orders')->whereIn('id', $row['ids'])->orderByDesc('id')->get();
        Activity::log('order_track', 'تتبع الطلبات بـ'.($contact['type'] === 'phone' ? 'الجوال' : 'البريد'), null, null, ['via' => $contact['type'], 'count' => $orders->count()], $orders->first()?->customer_id);

        return response()->json(['orders' => $orders->map(fn ($o) => $this->summary($o))->values()]);
    }

    /** تحويل المدخل إلى جوال (أرقام فقط) أو بريد (أحرف صغيرة) */
    private function contact(string $raw): ?array
    {
        $raw = trim(strtr($raw, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        if (str_contains($raw, '@')) {
            $email = mb_strtolower($raw);

            return filter_var($email, FILTER_VALIDATE_EMAIL) ? ['type' => 'email', 'value' => $email] : null;
        }
        // 00965… أو +965… أو 0 في أول الرقم المحلي: نقارن بآخر الأرقام
        $digits = ltrim(preg_replace('/\D/', '', $raw), '0');
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }

        return ['type' => 'phone', 'value' => $digits];
    }

    /** الجوال: آخر الأرقام تطابق رقم الطلب (يقبل بدون مفتاح الدولة). البريد: بريد الطلب أو بريد حساب صاحبه */
    private function matches(object $o, array $c): bool
    {
        if ($c['type'] === 'phone') {
            $p = preg_replace('/\D/', '', (string) $o->customer_phone);

            return $p !== '' && str_ends_with($p, $c['value']);
        }
        if ($o->customer_email && mb_strtolower(trim($o->customer_email)) === $c['value']) {
            return true;
        }

        return $o->customer_id && mb_strtolower((string) DB::table('customers')->where('id', $o->customer_id)->value('email')) === $c['value'];
    }

    /** طلبات هذا الجوال أو البريد (آخر 30) */
    private function ordersFor(array $c)
    {
        $q = DB::table('orders')->orderByDesc('id')->limit(30);
        if ($c['type'] === 'phone') {
            $tail = $c['value'];
            $rows = $q->where('customer_phone', 'like', '%'.$tail)->get()
                ->filter(fn ($o) => str_ends_with(preg_replace('/\D/', '', (string) $o->customer_phone), $tail));
            // الرمز يُرسل لرقم واحد: نكتفي بطلبات نفس رقم أحدث طلب
            $first = $rows->first();

            return $first ? $rows->filter(fn ($o) => $o->customer_phone === $first->customer_phone)->values() : $rows;
        }
        $ids = DB::table('customers')->whereRaw('LOWER(email) = ?', [$c['value']])->pluck('id');

        return $q->where(fn ($w) => $w->whereRaw('LOWER(customer_email) = ?', [$c['value']])->when($ids->isNotEmpty(), fn ($w) => $w->orWhereIn('customer_id', $ids)))->get();
    }

    private function summary(object $o): array
    {
        return [
            'number' => OrderNumber::of($o),
            'status' => $o->status,
            'status_ar' => CustomerAccountController::STATUS[$o->status] ?? $o->status,
            'total' => (float) $o->total,
            'currency' => $o->currency_code,
            'items' => (int) DB::table('order_items')->where('order_id', $o->id)->sum('qty'),
            'created_at' => CarbonImmutable::parse($o->created_at)->toIso8601String(),
            'url' => app(OrderController::class)->viewUrl($o),
            'pickup' => ! empty((json_decode((string) $o->shipping_address, true) ?: [])['pickup']),
            'shipment' => in_array($o->status, ['cancelled', 'refunded'], true) ? null : \App\Services\Shipment::present($o),
        ];
    }

    private function codeKey(array $c): string
    {
        return 'track-code:'.hash('sha256', $c['type'].':'.$c['value']);
    }

    private function fail(string $msg, int $status): JsonResponse
    {
        return response()->json(['error' => ['message' => $msg]], $status);
    }
}
