<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** صفحة حساب العميل: معلوماته، كلمة المرور، حذف الحساب، العناوين، والطلبات */
class CustomerAccountController extends Controller
{
    private function me(): Customer
    {
        return Auth::guard('customer')->user();
    }

    /** PUT /api/account/profile */
    public function profile(Request $request): JsonResponse
    {
        $c = $this->me();
        $request->merge([
            'full_name' => trim(preg_replace('/\s+/u', ' ', \App\Support\Input::str($request->input('full_name')))),
            'phone' => ltrim(preg_replace('/\D/', '', \App\Support\Input::str($request->input('phone'))), '0'),
            'phone_country' => strtoupper(\App\Support\Input::str($request->input('phone_country', $c->phone_country))),
        ]);
        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:80'],
            'phone_country' => ['required', Rule::exists('countries', 'code')],
            'phone' => ['required', 'digits_between:7,12'],
        ], [
            'full_name.required' => 'اكتب اسمك.',
            'full_name.min' => 'الاسم قصير جداً.',
            'phone.required' => 'اكتب رقم الجوال.',
            'phone.digits_between' => 'رقم الجوال غير صحيح.',
        ]);
        $pattern = DB::table('countries')->where('code', $data['phone_country'])->value('phone_pattern');
        if ($pattern && ! preg_match('/'.trim($pattern, '/').'/', $data['phone'])) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال غير صحيح لهذه الدولة.']);
        }
        if (Customer::where('phone_country', $data['phone_country'])->where('phone', $data['phone'])->where('id', '!=', $c->id)->exists()) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال مسجّل في حساب آخر.']);
        }
        $changed = array_keys(array_diff_assoc($data, $c->only(array_keys($data))));
        $newPhone = (bool) array_intersect(['phone', 'phone_country'], $changed);
        $c->fill($data);
        if ($newPhone) {
            $c->phone_verified_at = null;   // رقم جديد: الدخول برمز واتساب يحتاج كلمة المرور أول مرة
        }
        $c->save();
        \App\Services\Activity::log('profile_update', $changed ? implode('، ', array_map(fn ($k) => ['full_name' => 'الاسم', 'phone' => 'الجوال', 'phone_country' => 'دولة الجوال'][$k] ?? $k, $changed)) : null);

        return response()->json(['customer' => $c->toPublic(), 'message' => 'تم حفظ معلوماتك.'.($newPhone ? ' أول دخول بواتساب على الرقم الجديد يحتاج كلمة المرور.' : '')]);
    }

    /** PUT /api/account/password */
    public function password(Request $request): JsonResponse
    {
        $c = $this->me();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.required' => 'اكتب كلمة المرور الحالية.',
            'password.required' => 'اكتب كلمة المرور الجديدة.',
            'password.confirmed' => 'كلمتا المرور غير متطابقتين.',
            'password.different' => 'اختر كلمة مرور مختلفة عن الحالية.',
            'password.min' => 'كلمة المرور 8 أحرف على الأقل.',
            'password.letters' => 'كلمة المرور يجب أن تحتوي على حرف واحد على الأقل.',
            'password.numbers' => 'كلمة المرور يجب أن تحتوي على رقم واحد على الأقل.',
        ]);
        $this->checkPassword($c, $data['current_password'], 'current_password', 'كلمة المرور الحالية غير صحيحة.');
        $c->forceFill(['password' => $data['password']])->save();
        // تسجيل الخروج من الأجهزة الأخرى
        Auth::guard('customer')->logoutOtherDevices($data['password']);
        \App\Http\Middleware\SessionFresh::refresh($request, 'customer');   // هذا الجهاز يبقى داخلاً، والباقي يخرج
        \App\Services\Activity::log('password_change');

        return response()->json(['message' => 'تم تغيير كلمة المرور.']);
    }

    /** كلمة المرور داخل الحساب: نفس عدّاد المحاولات الخاطئة لتسجيل الدخول */
    private function checkPassword(Customer $c, string $password, string $field, string $wrong): void
    {
        $key = CustomerAuthController::loginKey($c);
        if (RateLimiter::tooManyAttempts($key, CustomerAuthController::LOGIN_HOURLY)) {
            throw ValidationException::withMessages([$field => 'محاولات كثيرة. حاول بعد قليل، أو استخدم «نسيت كلمة المرور؟».']);
        }
        if (! Hash::check($password, $c->password)) {
            RateLimiter::hit($key, 3600);

            throw ValidationException::withMessages([$field => $wrong]);
        }
    }

    /** DELETE /api/account — حذف الحساب نهائياً (الطلبات السابقة تبقى في سجلات المتجر) */
    public function destroy(Request $request): JsonResponse
    {
        $c = $this->me();
        $data = $request->validate(['password' => ['required', 'string'], 'confirm' => ['required', 'in:حذف'], 'reason' => ['nullable', 'string', 'max:300']], [
            'password.required' => 'اكتب كلمة المرور لتأكيد الحذف.',
            'confirm.*' => 'اكتب كلمة «حذف» للتأكيد.',
        ]);
        $this->checkPassword($c, $data['password'], 'password', 'كلمة المرور غير صحيحة.');
        \App\Services\Activity::log('account_delete', $c->full_name, null, null, [], $c->id);
        $reviewed = \App\Support\Has::table('reviews')
            ? DB::table('reviews')->where('customer_id', $c->id)->where('status', 'approved')->pluck('product_id') : collect();
        Auth::guard('customer')->logout();
        $request->session()->regenerateToken();
        DB::transaction(function () use ($c, $request, $data) {
            // نسخة كاملة في «الحسابات المحذوفة» قبل الحذف (البيانات، الطلبات، الدفع، IP، الأجهزة) — حماية للمتجر
            \App\Services\DeletedAccounts::archive($c, $request, $data['reason'] ?? null);
            DB::table('customer_addresses')->where('customer_id', $c->id)->delete();
            $c->delete();   // الطلبات: customer_id يصبح فارغاً وتبقى بياناتها المحفوظة وقت الطلب (وتقييماته تُحذف معه)
        });
        $reviewed->each(fn ($p) => \App\Services\Reviews::refresh((int) $p));

        return response()->json(['message' => 'تم حذف حسابك. نتمنى أن نراك مرة أخرى.']);
    }

    // ===== تقييماتي وأسئلتي =====

    /** GET /api/account/reviews — تقييمات العميل وحالتها ورد المتجر */
    public function reviews(): JsonResponse
    {
        if (! \App\Support\Has::table('reviews')) {
            return response()->json(['reviews' => []]);
        }
        $rows = DB::table('reviews as r')->join('products as p', 'p.id', '=', 'r.product_id')->where('r.customer_id', $this->me()->id)
            ->orderByDesc('r.created_at')->orderByDesc('r.id')->limit(200)
            ->get(['r.id', 'r.product_id', 'r.rating', 'r.title', 'r.body', 'r.status', 'r.reject_reason', 'r.reply', 'r.replied_at', 'r.created_at', 'r.edited_at',
                'p.slug', 'p.name_ar', 'p.name_en']);
        $imgs = $this->productImages($rows->pluck('product_id')->all());
        $st = ['pending' => 'بانتظار المراجعة', 'approved' => 'منشور', 'rejected' => 'مرفوض'];

        return response()->json(['reviews' => $rows->map(fn ($r) => [
            'id' => $r->id, 'rating' => (int) $r->rating, 'title' => $r->title, 'body' => $r->body,
            'status' => $r->status, 'status_ar' => $st[$r->status] ?? $r->status, 'reject_reason' => $r->status === 'rejected' ? $r->reject_reason : null,
            'reply' => $r->status === 'approved' ? $r->reply : null, 'replied_at' => $r->status === 'approved' ? $r->replied_at : null,
            'created_at' => $r->created_at, 'edited_at' => $r->edited_at,
            'product' => ['id' => $r->product_id, 'slug' => $r->slug, 'name' => $r->name_ar, 'name_en' => $r->name_en, 'image' => $imgs[$r->product_id] ?? null],
        ])->values()]);
    }

    /** GET /api/account/questions — أسئلة العميل عن المنتجات وإجابات المتجر */
    public function questions(): JsonResponse
    {
        if (! \App\Support\Has::table('product_questions')) {
            return response()->json(['questions' => []]);
        }
        $rows = DB::table('product_questions as q')->join('products as p', 'p.id', '=', 'q.product_id')->where('q.customer_id', $this->me()->id)
            ->orderByDesc('q.created_at')->orderByDesc('q.id')->limit(200)
            ->get(['q.id', 'q.product_id', 'q.question', 'q.answer', 'q.status', 'q.answered_at', 'q.created_at', 'p.slug', 'p.name_ar', 'p.name_en']);
        $imgs = $this->productImages($rows->pluck('product_id')->all());

        return response()->json(['questions' => $rows->map(function ($q) use ($imgs) {
            $answered = trim((string) $q->answer) !== '';

            return [
                'id' => $q->id, 'question' => $q->question, 'answer' => $answered ? $q->answer : null, 'answered_at' => $answered ? $q->answered_at : null,
                'status' => $q->status, 'status_ar' => $answered ? 'تمت الإجابة' : ($q->status === 'hidden' ? 'لن يُنشر' : 'بانتظار الإجابة'),
                'created_at' => $q->created_at,
                'product' => ['id' => $q->product_id, 'slug' => $q->slug, 'name' => $q->name_ar, 'name_en' => $q->name_en, 'image' => $imgs[$q->product_id] ?? null],
            ];
        })->values()]);
    }

    /** أول صورة لكل منتج (رابط كامل) */
    private function productImages(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $out = [];
        foreach (DB::table('product_images')->whereIn('product_id', array_unique($ids))->orderBy('sort_order')->orderBy('id')->get(['product_id', 'url']) as $i) {
            $out[$i->product_id] ??= str_starts_with((string) $i->url, 'http') ? $i->url : url('/'.ltrim((string) $i->url, '/'));
        }

        return $out;
    }

    // ===== العناوين =====

    /** GET /api/account/addresses */
    public function addresses(): JsonResponse
    {
        return response()->json(['addresses' => $this->addressList()]);
    }

    /** POST /api/account/addresses  و  PUT /api/account/addresses/{id} */
    public function saveAddress(Request $request, ?int $id = null): JsonResponse
    {
        $c = $this->me();
        $id2 = self::storeAddress($c->id, $request, $id);
        \App\Services\Activity::log($id ? 'address_update' : 'address_add', self::addressLabel($id2), 'address', $id2);

        return response()->json(['addresses' => self::addressesOf($c->id), 'id' => $id2, 'message' => $id ? 'تم حفظ العنوان.' : 'تمت إضافة العنوان.'], $id ? 200 : 201);
    }

    /** POST /api/account/addresses/{id}/default */
    public function defaultAddress(int $id): JsonResponse
    {
        $c = $this->me();
        self::makeDefault($c->id, $id);
        \App\Services\Activity::log('address_default', self::addressLabel($id), 'address', $id);

        return response()->json(['addresses' => self::addressesOf($c->id), 'message' => 'أصبح هذا عنوانك الافتراضي.']);
    }

    /** DELETE /api/account/addresses/{id} */
    public function deleteAddress(int $id): JsonResponse
    {
        $c = $this->me();
        $label = self::addressLabel($id);
        self::removeAddress($c->id, $id);
        \App\Services\Activity::log('address_delete', $label, 'address', $id);

        return response()->json(['addresses' => self::addressesOf($c->id), 'message' => 'تم حذف العنوان.']);
    }

    private function addressList(): array
    {
        return self::addressesOf($this->me()->id);
    }

    // ===== العناوين: مشتركة بين حساب العميل ولوحة التحكم (العملاء) =====

    public static function addressesOf(int $customerId): array
    {
        return DB::table('customer_addresses')->where('customer_id', $customerId)
            ->orderByDesc('is_default')->orderByDesc('updated_at')->get()
            ->map(fn ($a) => ['is_default' => (bool) $a->is_default] + (array) $a)->all();
    }

    /** يتحقق من بيانات العنوان ويحفظه (إضافة أو تعديل)، ويرجع رقم العنوان */
    public static function storeAddress(int $customerId, Request $request, ?int $id = null): int
    {
        if ($id && ! DB::table('customer_addresses')->where('id', $id)->where('customer_id', $customerId)->exists()) {
            abort(404, 'العنوان غير موجود.');
        }
        if (! $id && DB::table('customer_addresses')->where('customer_id', $customerId)->count() >= 10) {
            throw ValidationException::withMessages(['label' => 'الحد الأقصى 10 عناوين.']);
        }
        $request->merge(['phone' => ltrim(preg_replace('/\D/', '', \App\Support\Input::str($request->input('phone'))), '0'), 'country_code' => strtoupper(\App\Support\Input::str($request->input('country_code', 'KW')))]);
        $d = $request->validate([
            'label' => ['nullable', 'string', 'max:40'],
            'recipient' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'digits_between:7,12'],
            'country_code' => ['required', Rule::exists('countries', 'code')],
            'city' => ['required', 'string', 'max:80'],
            'area' => ['required', 'string', 'max:80'],
            'block' => [Rule::requiredIf($request->input('country_code') === 'KW'), 'nullable', 'string', 'max:20'],
            'street' => ['required', 'string', 'max:120'],
            'building' => ['required', 'string', 'max:40'],
            'floor' => ['nullable', 'string', 'max:20'],
            'apartment' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:300'],
            'is_default' => ['nullable', 'boolean'],
        ], [
            'recipient.required' => 'اكتب اسم المستلم.',
            'phone.required' => 'اكتب رقم جوال المستلم.',
            'phone.digits_between' => 'رقم الجوال غير صحيح.',
            'city.required' => 'اختر المحافظة.',
            'area.required' => 'اكتب المنطقة.',
            'block.required' => 'اكتب رقم القطعة.',
            'street.required' => 'اكتب الشارع.',
            'building.required' => 'اكتب رقم المنزل أو المبنى.',
            '*.max' => 'النص طويل جداً.',
        ]);
        $isFirst = ! DB::table('customer_addresses')->where('customer_id', $customerId)->where('id', '!=', $id ?? 0)->exists();
        $default = $isFirst || ! empty($d['is_default']);
        $row = array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_diff_key($d, ['is_default' => 1])) + ['is_default' => $default, 'updated_at' => now()];

        return DB::transaction(function () use ($customerId, $id, $row, $default) {
            if ($default) {
                DB::table('customer_addresses')->where('customer_id', $customerId)->update(['is_default' => false]);
            }
            if ($id) {
                DB::table('customer_addresses')->where('id', $id)->update($row);

                return $id;
            }

            return DB::table('customer_addresses')->insertGetId($row + ['customer_id' => $customerId, 'created_at' => now()]);
        });
    }

    public static function makeDefault(int $customerId, int $id): void
    {
        DB::table('customer_addresses')->where('id', $id)->where('customer_id', $customerId)->exists() || abort(404, 'العنوان غير موجود.');
        DB::transaction(function () use ($customerId, $id) {
            DB::table('customer_addresses')->where('customer_id', $customerId)->update(['is_default' => false]);
            DB::table('customer_addresses')->where('id', $id)->update(['is_default' => true]);
        });
    }

    public static function removeAddress(int $customerId, int $id): void
    {
        $a = DB::table('customer_addresses')->where('id', $id)->where('customer_id', $customerId)->first() ?? abort(404, 'العنوان غير موجود.');
        DB::table('customer_addresses')->where('id', $id)->delete();
        if ($a->is_default) {
            $next = DB::table('customer_addresses')->where('customer_id', $customerId)->orderByDesc('updated_at')->value('id');
            if ($next) {
                DB::table('customer_addresses')->where('id', $next)->update(['is_default' => true]);
            }
        }
    }

    // ===== الطلبات =====

    public const STATUS = ['new' => 'تم الطلب', 'processing' => 'جاري التجهيز', 'on_hold' => 'معلّق', 'shipped' => 'تم الشحن', 'completed' => 'مكتمل', 'cancelled' => 'ملغي', 'refunded' => 'مسترجع'];

    /** GET /api/account/orders */
    public function orders(): JsonResponse
    {
        $orders = DB::table('orders')->where('customer_id', $this->me()->id)->orderByDesc('created_at')->limit(100)->get();
        $items = DB::table('order_items as i')->leftJoin('products as p', 'p.id', '=', 'i.product_id')->whereIn('i.order_id', $orders->pluck('id'))->orderBy('i.id')
            ->get(['i.order_id', 'i.name_ar', 'i.variant_ar', 'i.image_url', 'i.unit_price', 'i.qty', 'i.line_total', 'p.slug'])->groupBy('order_id');
        $history = DB::table('order_status_history')->whereIn('order_id', $orders->pluck('id'))->orderBy('created_at')->orderBy('id')->get(['order_id', 'to_status', 'created_at'])->groupBy('order_id');

        return response()->json(['orders' => $orders->map(fn ($o) => [
            'number' => \App\Services\OrderNumber::of($o),
            'status' => $o->status, 'status_ar' => self::STATUS[$o->status] ?? $o->status,
            'total' => (float) $o->total, 'created_at' => $o->created_at,
            'count' => (int) ($items[$o->id] ?? collect())->sum('qty'),
            'images' => ($items[$o->id] ?? collect())->pluck('image_url')->filter()->take(4)->values(),
            'shipment' => in_array($o->status, ['cancelled', 'refunded'], true) ? null : \App\Services\Shipment::present($o),
            // أشكال «حسابي» في التطبيق (1.0.29): الدفع، ومتى تغيّرت الحالة، والمنتجات
            'payment_method' => $o->payment_method, 'payment_label' => OrderController::PAYMENT_LABELS[$o->payment_method] ?? $o->payment_method,
            'payment_status' => $o->payment_status, 'payment_status_ar' => OrderController::PAYMENT_STATUS[$o->payment_status] ?? $o->payment_status,
            'pickup' => ! empty((json_decode((string) $o->shipping_address, true) ?: [])['pickup']),
            'history' => ($history[$o->id] ?? collect())->map(fn ($h) => ['status' => $h->to_status, 'status_ar' => self::STATUS[$h->to_status] ?? $h->to_status, 'at' => \Carbon\CarbonImmutable::parse($h->created_at)->toIso8601String()])->values(),
            'lines' => ($items[$o->id] ?? collect())->map(fn ($i) => ['name' => $i->name_ar, 'variant' => $i->variant_ar, 'image' => $i->image_url, 'slug' => $i->slug, 'qty' => (int) $i->qty, 'price' => (float) $i->unit_price, 'total' => (float) $i->line_total])->values(),
        ])]);
    }

    /** GET /api/account/orders/{number} */
    public function order(string $number): JsonResponse
    {
        $o = \App\Services\OrderNumber::find($number);
        if (! $o || (int) $o->customer_id !== $this->me()->id) {
            abort(404, 'الطلب غير موجود.');
        }
        $history = DB::table('order_status_history')->where('order_id', $o->id)->orderBy('created_at')->get(['to_status', 'created_at']);

        return response()->json(['order' => [
            'number' => \App\Services\OrderNumber::of($o),
            'status' => $o->status, 'status_ar' => self::STATUS[$o->status] ?? $o->status,
            'payment_method' => $o->payment_method, 'payment_status' => $o->payment_status,
            'subtotal' => (float) $o->subtotal, 'discount' => (float) $o->discount, 'shipping_fee' => (float) $o->shipping_fee, 'total' => (float) $o->total,
            'address' => json_decode($o->shipping_address, true), 'country' => $o->shipping_country,
            'notes' => $o->customer_notes, 'created_at' => $o->created_at, 'shipped_at' => $o->shipped_at,
            'shipment' => \App\Services\Shipment::present($o),
            'invoice_url' => app(OrderController::class)->viewUrl($o),
            'invoice_pdf_url' => app(OrderController::class)->pdfUrl($o),
            'items' => $this->itemsWithReviews($o),
            'history' => $history->map(fn ($h) => ['status' => $h->to_status, 'status_ar' => self::STATUS[$h->to_status] ?? $h->to_status, 'at' => $h->created_at]),
        ]]);
    }

    /** منتجات الطلب، ومع الطلب المكتمل: رابط المنتج وحالة تقييم العميل له (قيّم المنتج / تقييمك قيد المراجعة …) */
    private function itemsWithReviews(object $o): \Illuminate\Support\Collection
    {
        $items = DB::table('order_items')->where('order_id', $o->id)->get(['name_ar', 'variant_ar', 'image_url', 'unit_price', 'qty', 'line_total', 'product_id']);
        if (! in_array($o->status, \App\Services\Reviews::ELIGIBLE_STATUSES, true) || ! \App\Services\Reviews::enabled()) {
            return $items;
        }
        $ids = $items->pluck('product_id')->filter()->unique();
        $slugs = DB::table('products')->whereIn('id', $ids)->where('is_visible', true)->pluck('slug', 'id');
        $mine = DB::table('reviews')->where('customer_id', $this->me()->id)->whereIn('product_id', $ids)->pluck('status', 'product_id');

        return $items->map(function ($i) use ($slugs, $mine) {
            if ($i->product_id && isset($slugs[$i->product_id])) {
                $i->product_slug = $slugs[$i->product_id];
                $i->review = $mine[$i->product_id] ?? 'can';
            }

            return $i;
        });
    }

    /** وصف مختصر للعنوان في سجل النشاط: «البيت · الكويت، حولي، السالمية» (بدون رقم المنزل والهاتف) */
    private static function addressLabel(?int $id): ?string
    {
        $a = $id ? DB::table('customer_addresses')->find($id) : null;
        if (! $a) {
            return null;
        }
        $place = implode('، ', array_filter([\App\Services\Settings::COUNTRY_NAMES[$a->country_code ?? ''] ?? ($a->country_code ?? null), $a->city ?? null, $a->area ?? null]));

        return trim(($a->label ? $a->label.' · ' : '').$place) ?: null;
    }
}
