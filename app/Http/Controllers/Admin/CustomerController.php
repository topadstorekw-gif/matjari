<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\CustomerAuthController;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** العملاء في لوحة التحكم: القائمة، التفاصيل، التعديل، التفعيل والتعطيل، والطلبات */
class CustomerController extends Controller
{
    /** GET /api/admin/customers?q=&status=all|active|unverified|blocked&page= */
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status', 'all');
        $per = 25;
        $digits = ltrim(preg_replace('/\D/', '', $q), '0');
        $like = '%'.addcslashes($q, '%_\\').'%';
        $base = DB::table('customers as c')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('c.full_name', 'like', $like)->orWhere('c.email', 'like', $like)
                ->when(strlen($digits) >= 3, fn ($y) => $y->orWhere('c.phone', 'like', "%$digits%"))))
            ->when($status === 'active', fn ($w) => $w->where('c.status', 'active')->whereNotNull('c.email_verified_at'))
            ->when($status === 'unverified', fn ($w) => $w->whereNull('c.email_verified_at'))
            ->when($status === 'blocked', fn ($w) => $w->where('c.status', 'blocked'));
        $total = (clone $base)->count();
        $page = max(1, min($request->integer('page', 1), max(1, (int) ceil($total / $per))));
        $rows = $base->orderByDesc('c.created_at')->orderByDesc('c.id')->offset(($page - 1) * $per)->limit($per)->get();
        $stats = DB::table('orders')->whereIn('customer_id', $rows->pluck('id'))->where('status', '!=', 'cancelled')
            ->groupBy('customer_id')->selectRaw('customer_id, COUNT(*) n, SUM(total) t')->get()->keyBy('customer_id');

        return response()->json([
            'customers' => $rows->map(fn ($c) => $this->row($c, $stats[$c->id] ?? null)),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)),
            'counts' => [
                'all' => DB::table('customers')->count(),
                'active' => DB::table('customers')->where('status', 'active')->whereNotNull('email_verified_at')->count(),
                'unverified' => DB::table('customers')->whereNull('email_verified_at')->count(),
                'blocked' => DB::table('customers')->where('status', 'blocked')->count(),
                'today' => DB::table('customers')->where('created_at', '>=', now()->subDay())->count(),
            ],
        ]);
    }

    /** GET /api/admin/customers/{id} */
    public function show(int $id): JsonResponse
    {
        $c = DB::table('customers')->find($id) ?? abort(404, 'العميل غير موجود.');
        $orders = DB::table('orders')->where('customer_id', $id)->orderByDesc('created_at')->get();
        $items = DB::table('order_items')->whereIn('order_id', $orders->pluck('id'))->get()->groupBy('order_id');
        $valid = $orders->where('status', '!=', 'cancelled');

        // تنبيه: بياناته مطابقة لحساب محذوف (الجوال/البريد/IP) — للمالك والمدير
        $fraud = in_array(auth('admin')->user()?->role, ['owner', 'manager'], true)
            ? \App\Services\DeletedAccounts::matches($c->phone_country, $c->phone, $c->email, array_merge(
                $orders->pluck('client_ip')->filter()->take(20)->all(),
                \App\Support\Has::table('activity_visits') ? DB::table('activity_visits')->where('customer_id', $id)->orderByDesc('last_seen_at')->limit(20)->pluck('ip')->all() : []
            ), null, $id) : [];

        return response()->json([
            'fraud' => $fraud,
            'customer' => $this->row($c, (object) ['n' => $valid->count(), 't' => $valid->sum('total')]),
            'addresses' => DB::table('customer_addresses')->where('customer_id', $id)->orderByDesc('is_default')->orderByDesc('updated_at')->get(),
            'orders' => $orders->map(fn ($o) => [
                'id' => $o->id, 'number' => \App\Services\OrderNumber::of($o),
                'status' => $o->status, 'status_ar' => CustomerAccountController::STATUS[$o->status] ?? $o->status,
                'payment_method' => $o->payment_method, 'payment_status' => $o->payment_status,
                'subtotal' => (float) $o->subtotal, 'discount' => (float) $o->discount, 'shipping_fee' => (float) $o->shipping_fee, 'total' => (float) $o->total,
                'created_at' => $o->created_at, 'address' => json_decode($o->shipping_address, true), 'notes' => $o->customer_notes,
                'items' => ($items[$o->id] ?? collect())->map(fn ($i) => ['name' => $i->name_ar, 'variant' => $i->variant_ar, 'image' => $i->image_url, 'qty' => (int) $i->qty, 'price' => (float) $i->unit_price, 'total' => (float) $i->line_total])->values(),
            ]),
        ]);
    }

    /** GET /api/admin/customers/{id}/info — «معلومات العميل»: من أين سجّل + IP والدولة والمتصفح (الموظف: من أين سجّل فقط) */
    public function info(int $id): JsonResponse
    {
        $c = DB::table('customers')->find($id) ?? abort(404, 'العميل غير موجود.');
        $info = ['id' => $c->id, 'name' => $c->full_name] + \App\Services\CustomerInfo::of($c);
        $logins = \App\Services\CustomerInfo::history(\App\Services\CustomerInfo::loginRows($c->id));
        $full = in_array(auth('admin')->user()?->role, ['owner', 'manager'], true);

        return response()->json($full ? ['info' => $info, 'logins' => $logins]
            : ['info' => \App\Services\CustomerInfo::limit($info), 'logins' => \App\Services\CustomerInfo::limitHistory($logins)]);
    }

    /** POST /api/admin/customers/{id} — تعديل بيانات العميل */
    public function update(Request $request, int $id): JsonResponse
    {
        $c = Customer::find($id) ?? abort(404, 'العميل غير موجود.');
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
            'phone' => ltrim(preg_replace('/\D/', '', (string) $request->input('phone')), '0'),
            'phone_country' => strtoupper((string) $request->input('phone_country', $c->phone_country)),
            'full_name' => trim(preg_replace('/\s+/u', ' ', (string) $request->input('full_name'))),
        ]);
        $d = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('customers', 'email')->ignore($id)],
            'phone_country' => ['required', Rule::exists('countries', 'code')],
            'phone' => ['required', 'digits_between:7,12'],
        ], [
            'full_name.required' => 'اكتب اسم العميل.',
            'email.required' => 'اكتب البريد الإلكتروني.',
            'email.email' => 'البريد الإلكتروني غير صحيح.',
            'email.unique' => 'هذا البريد مسجّل لعميل آخر.',
            'phone.required' => 'اكتب رقم الجوال.',
            'phone.digits_between' => 'رقم الجوال غير صحيح.',
        ]);
        $pattern = DB::table('countries')->where('code', $d['phone_country'])->value('phone_pattern');
        if ($pattern && ! preg_match('/'.trim($pattern, '/').'/', $d['phone'])) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال غير صحيح لهذه الدولة.']);
        }
        if (Customer::where('phone_country', $d['phone_country'])->where('phone', $d['phone'])->where('id', '!=', $id)->exists()) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال مسجّل لعميل آخر.']);
        }
        $before = $c->only(['full_name', 'email', 'phone_country', 'phone']);
        $c->fill($d);
        if ($c->isDirty(['phone', 'phone_country'])) {
            $c->phone_verified_at = null;   // رقم جديد: يتأكد عند أول دخول للعميل بكلمة مروره
        }
        $c->save();
        $this->log($request, 'customer.update', $id, ['before' => $before, 'after' => $d]);

        return response()->json($this->show($id)->getData(true) + ['message' => 'تم حفظ بيانات العميل.']);
    }

    /** POST /api/admin/customers/{id}/action  {action: activate|block|unblock|resend|reset} */
    public function action(Request $request, int $id, CustomerAuthController $auth): JsonResponse
    {
        $c = Customer::find($id) ?? abort(404, 'العميل غير موجود.');
        $action = $request->validate(['action' => ['required', 'in:activate,block,unblock,resend,reset']])['action'];
        $msg = match ($action) {
            // تفعيل الحساب يدوياً (بدون رابط البريد)
            'activate' => tap('تم تفعيل الحساب. يستطيع العميل تسجيل الدخول الآن.', fn () => $c->forceFill(['email_verified_at' => $c->email_verified_at ?? now()])->save()),
            'block' => tap('تم تعطيل الحساب. لن يستطيع العميل تسجيل الدخول.', fn () => $c->forceFill(['status' => 'blocked', 'remember_token' => Str::random(60)])->save()),
            'unblock' => tap('تم إعادة تفعيل الحساب.', fn () => $c->forceFill(['status' => 'active'])->save()),
            'resend' => $c->email_verified_at ? 'الحساب مفعّل بالفعل.' : ($auth->sendVerification($c) ? 'تعذّر إرسال الرسالة. تحقق من إعدادات البريد.' : 'تم إرسال رابط التفعيل إلى بريد العميل.'),
            'reset' => $this->sendReset($request, $c, $auth),
        };
        $this->log($request, 'customer.'.$action, $id, []);

        return response()->json(['customer' => $this->row(DB::table('customers')->find($id), null), 'message' => $msg]);
    }

    /** POST /api/admin/customers/{id}/addresses (إضافة) أو /addresses/{aid} (تعديل) */
    public function saveAddress(Request $request, int $id, ?int $aid = null): JsonResponse
    {
        DB::table('customers')->where('id', $id)->exists() || abort(404, 'العميل غير موجود.');
        CustomerAccountController::storeAddress($id, $request, $aid);
        $this->log($request, $aid ? 'customer.address_update' : 'customer.address_add', $id, []);

        return response()->json(['addresses' => CustomerAccountController::addressesOf($id), 'message' => $aid ? 'تم حفظ العنوان.' : 'تمت إضافة العنوان.'], $aid ? 200 : 201);
    }

    /** POST /api/admin/customers/{id}/addresses/{aid}/default */
    public function defaultAddress(Request $request, int $id, int $aid): JsonResponse
    {
        CustomerAccountController::makeDefault($id, $aid);
        $this->log($request, 'customer.address_default', $id, []);

        return response()->json(['addresses' => CustomerAccountController::addressesOf($id), 'message' => 'أصبح العنوان الافتراضي.']);
    }

    /** DELETE /api/admin/customers/{id}/addresses/{aid} */
    public function deleteAddress(Request $request, int $id, int $aid): JsonResponse
    {
        CustomerAccountController::removeAddress($id, $aid);
        $this->log($request, 'customer.address_delete', $id, []);

        return response()->json(['addresses' => CustomerAccountController::addressesOf($id), 'message' => 'تم حذف العنوان.']);
    }

    private function sendReset(Request $request, Customer $c, CustomerAuthController $auth): string
    {
        // نفس رسالة «نسيت كلمة المرور» للعميل ومرة كل دقيقة، لكن خارج حده اليومي (العميل قد يطلب مساعدة المتجر بعد أن يصله)
        $key = 'cust-forgot:'.Str::lower($c->email);
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return 'أُرسل رابط قبل قليل. انتظر دقيقة ثم حاول مرة أخرى.';
        }
        RateLimiter::hit($key, 60);
        if ($c->status === 'active') {
            $auth->sendResetLink($c);
        }

        return 'تم إرسال رابط اختيار كلمة مرور جديدة إلى بريد العميل.';
    }

    private function row(object $c, ?object $stats): array
    {
        return [
            'id' => $c->id, 'name' => $c->full_name, 'email' => $c->email,
            'phone_country' => $c->phone_country, 'phone' => $c->phone,
            'verified' => $c->email_verified_at !== null, 'verified_at' => $c->email_verified_at,
            'status' => $c->status, 'last_login_at' => $c->last_login_at, 'created_at' => $c->created_at,
            'orders' => (int) ($stats->n ?? 0), 'spent' => round((float) ($stats->t ?? 0), 3),
        ];
    }

    private function log(Request $request, string $action, int $id, array $details): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'customer', 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
