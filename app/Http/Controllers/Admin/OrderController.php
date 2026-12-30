<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\OrderController as StoreOrders;
use App\Services\OrderNotifier;
use App\Services\External;
use App\Services\OrderStock;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Exceptions\StockException;

/**
 * الطلبات في لوحة التحكم: القائمة والبحث، التفاصيل، إضافة طلب، تعديل الطلب ومنتجاته،
 * تغيير الحالة (مع إشعار العميل بالبريد)، حذف الطلب، وإعادة إرسال البريد.
 * المخزون يتعدّل تلقائياً مع كل تغيير (OrderStock).
 */
class OrderController extends Controller
{
    public const STATUSES = ['new', 'processing', 'on_hold', 'shipped', 'completed', 'cancelled', 'refunded'];

    public function __construct(private StoreOrders $orders, private OrderNotifier $notifier) {}

    /** GET /api/admin/orders?q=&status=&country=&page= */
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $country = strtoupper((string) $request->query('country', ''));
        $channel = (string) $request->query('channel', '');
        $hasOrigin = \App\Services\OrderOrigin::available();
        $per = 25;
        // طلبات المتجر + فواتير نقطة البيع في قائمة واحدة (?with_pos=1 من لوحة التحكم؛ تطبيق الإدارة يبقى على طلبات المتجر فقط)
        $withPos = $request->boolean('with_pos') && \App\Services\Systempos\Inventory::ready();
        $posOn = $withPos && in_array($channel, ['', 'pos'], true) && strlen($country) !== 2;
        $storeOn = ! ($withPos && $channel === 'pos');
        $digits = preg_replace('/\D/', '', $q);
        $like = '%'.addcslashes($q, '%_\\').'%';
        $base = DB::table('orders as o')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('o.order_number', 'like', $like)->orWhere('o.customer_name', 'like', $like)
                ->orWhere('o.customer_email', 'like', $like)
                ->when(strlen($digits) >= 3, fn ($y) => $y->orWhere('o.customer_phone', 'like', "%$digits%"))
                ->when($hasOrigin && filter_var($q, FILTER_VALIDATE_IP), fn ($y) => $y->orWhere('o.client_ip', $q))
                ->when((bool) preg_match('/^M-?\d{4,}$/i', $q), fn ($y) => $y->orWhere('o.id', (int) $digits - 1000))))
            ->when(in_array($status, self::STATUSES, true), fn ($w) => $w->where('o.status', $status))
            ->when(strlen($country) === 2, fn ($w) => $w->where('o.shipping_country', $country))
            // مصدر الطلب: android / ios / web أو قناة (google, tiktok, whatsapp …)
            ->when($hasOrigin && in_array($channel, ['android', 'ios'], true), fn ($w) => $w->where('o.source', $channel))
            ->when($hasOrigin && isset(\App\Services\TrafficSource::CHANNELS[$channel]) && ! in_array($channel, ['app', 'admin'], true), fn ($w) => $w->where('o.channel', $channel))
            ->when(! $storeOn, fn ($w) => $w->whereRaw('1 = 0'));
        $counts = DB::table('orders')->groupBy('status')->pluck(DB::raw('COUNT(*)'), 'status');
        if ($posOn) {
            $pos = \App\Services\Systempos\PosOrders::query($q, $status);
            $total = (clone $base)->count() + (clone $pos)->count();
            $pages = max(1, (int) ceil($total / $per));
            $page = max(1, min($request->integer('page', 1), $pages));
            $keys = DB::query()->fromSub((clone $base)->select([DB::raw("'store' as src"), 'o.id', 'o.created_at as at'])
                ->unionAll((clone $pos)->select([DB::raw("'pos' as src"), 's.id', DB::raw('COALESCE(s.completed_at, s.created_at) as at')])), 'u')
                ->orderByDesc('at')->orderByDesc('id')->offset(($page - 1) * $per)->limit($per)->get();
            $storeRows = DB::table('orders')->whereIn('id', $keys->where('src', 'store')->pluck('id'))->get()->keyBy('id');
            $posRows = \App\Services\Systempos\PosOrders::rows($keys->where('src', 'pos')->pluck('id')->all());
            $rows = $keys->map(fn ($k) => $k->src === 'pos' ? ($posRows[$k->id] ?? null) : ($storeRows[$k->id] ?? null))->filter()->values();
            foreach (\App\Services\Systempos\PosOrders::counts() as $st => $n) {
                $counts[$st] = ($counts[$st] ?? 0) + $n;
            }
        } else {
            $total = (clone $base)->count();
            $pages = max(1, (int) ceil($total / $per));
            $page = max(1, min($request->integer('page', 1), $pages));
            $rows = $base->orderByDesc('o.created_at')->orderByDesc('o.id')->offset(($page - 1) * $per)->limit($per)->get();
        }
        $items = DB::table('order_items')->whereIn('order_id', $rows->filter(fn ($o) => ! is_array($o))->pluck('id'))->orderBy('id')->get(['order_id', 'name_ar', 'image_url', 'qty'])->groupBy('order_id');

        return response()->json([
            'orders' => $rows->map(function ($o) use ($items) {
                if (is_array($o)) {
                    return $o;   // فاتورة نقطة البيع (جاهزة من PosOrders::rows)
                }
                $its = $items[$o->id] ?? collect();

                return [
                    'id' => $o->id, 'number' => \App\Services\OrderNumber::of($o),
                    'customer' => $o->customer_name, 'phone' => $o->customer_phone, 'email' => $o->customer_email, 'customer_id' => $o->customer_id,
                    'country' => $o->shipping_country, 'status' => $o->status, 'status_ar' => CustomerAccountController::STATUS[$o->status] ?? $o->status,
                    'payment_method' => $o->payment_method, 'payment_status' => $o->payment_status,
                    'total' => (float) $o->total, 'created_at' => $o->created_at,
                    'count' => (int) $its->sum('qty'), 'first' => $its->first()->name_ar ?? '', 'image' => $its->first()->image_url ?? null, 'more' => max(0, $its->count() - 1),
                    'source' => $o->source ?? null, 'channel' => $o->channel ?? null,
                    'delivery_rating' => isset($o->delivery_rating) ? (int) $o->delivery_rating : null,
                    'channel_label' => ! empty($o->channel) && ! in_array($o->channel, ['app', 'direct'], true) ? \App\Services\TrafficSource::label($o->channel) : null,
                ];
            }),
            'total' => $total, 'page' => $page, 'pages' => $pages,
            // مصادر الطلبات آخر 30 يوماً (للفلتر)
            'channels' => $hasOrigin ? DB::table('orders')->where('created_at', '>=', now()->subDays(30))->whereNotNull('channel')
                ->groupBy('channel')->orderByRaw('COUNT(*) DESC')->pluck(DB::raw('COUNT(*)'), 'channel')
                ->map(fn ($n, $k) => ['code' => $k, 'label' => \App\Services\TrafficSource::label($k), 'count' => (int) $n])->values() : [],
            'with_pos' => $withPos,
            // «كيف كانت تجربة التوصيل؟» آخر 30 يوماً
            'delivery_feedback' => \App\Services\DeliveryFeedback::summary(30),
            'counts' => ['all' => (int) $counts->sum()] + collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
            'statuses' => CustomerAccountController::STATUS,
        ]);
    }

    /** GET /api/admin/orders/{id} */
        /** GET /api/admin/orders/{id}/customer-info — «معلومات العميل»: حسابه (من أين سجّل + IP والدولة والمتصفح) والطلب نفسه؛ الموظف: المصدر فقط */
    public function customerInfo(int $id): JsonResponse
    {
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');
        $info = \App\Services\CustomerInfo::forOrder($o);
        $logins = $info['account'] ? \App\Services\CustomerInfo::history(\App\Services\CustomerInfo::loginRows((int) $o->customer_id)) : [];
        if (! in_array(auth('admin')->user()?->role, ['owner', 'manager'], true)) {
            $info = ['account' => $info['account'] ? \App\Services\CustomerInfo::limit($info['account']) : null, 'order' => \App\Services\CustomerInfo::limit($info['order'])];
            $logins = \App\Services\CustomerInfo::limitHistory($logins);
        }

        return response()->json(['info' => $info + ['number' => \App\Services\OrderNumber::of($o)], 'logins' => $logins]);
    }

/** GET /api/admin/orders/{id}/invoice.pdf[?download=1] — طباعة الفاتورة من لوحة التحكم (وتطبيق الآيفون) */
    public function invoicePdf(Request $request, int $id)
    {
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');

        return \App\Http\Controllers\OrderController::pdfResponse($this->orders->present($o), $request->boolean('download'), true);
    }

    public function show(int $id): JsonResponse
    {
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');
        $data = $this->orders->present($o);
        $items = DB::table('order_items as i')->leftJoin('product_variants as v', 'v.id', '=', 'i.variant_id')->leftJoin('products as p', 'p.id', '=', 'v.product_id')
            ->where('i.order_id', $id)->orderBy('i.id')
            ->get([External::enabled() ? 'p.is_external as ext_now' : DB::raw('0 as ext_now'), 'i.id', 'i.product_id', 'i.variant_id', 'i.name_ar', 'i.variant_ar', 'i.sku', 'i.image_url', 'i.unit_price', 'i.qty', 'i.line_total', 'v.stock_qty', External::col('i')]);
        $history = DB::table('order_status_history as h')->leftJoin('admins as a', 'a.id', '=', 'h.admin_id')->where('h.order_id', $id)
            ->orderBy('h.created_at')->orderBy('h.id')->get(['h.from_status', 'h.to_status', 'h.note', 'h.created_at', 'a.name as admin']);
        $emails = DB::table('audit_log')->where('entity', 'order')->where('entity_id', $id)->whereIn('action', ['order.email', 'order.whatsapp', 'order.push'])
            ->orderByDesc('id')->limit(40)->get(['action', 'details', 'created_at']);
        $customer = $o->customer_id ? DB::table('customers')->find($o->customer_id, ['id', 'full_name', 'email', 'status']) : null;

        return response()->json(['order' => $data + [
            'id' => $o->id,
            'invoice_warnings' => \App\Services\InvoicePdf::problems(),
            'admin_notes' => $o->admin_notes,
            'customer_id' => $o->customer_id,
            'account' => $customer ? ['id' => $customer->id, 'name' => $customer->full_name, 'email' => $customer->email, 'status' => $customer->status] : null,
            'country' => $o->shipping_country,
            'view_url' => url($this->orders->viewUrl($o)),
            'edit_items' => $items->map(fn ($i) => ['id' => $i->id, 'product_id' => $i->product_id, 'variant_id' => $i->variant_id, 'name' => $i->name_ar, 'variant' => $i->variant_ar,
                'sku' => $i->sku, 'image' => $i->image_url, 'price' => (float) $i->unit_price, 'qty' => (int) $i->qty, 'total' => (float) $i->line_total,
                'stock' => $i->stock_qty !== null && ! $i->ext_now ? (int) $i->stock_qty : null, 'external' => (bool) $i->is_external]),
            'timeline' => $history->map(fn ($h) => ['from' => $h->from_status, 'to' => $h->to_status, 'to_ar' => CustomerAccountController::STATUS[$h->to_status] ?? $h->to_status,
                'note' => $h->note, 'admin' => $h->admin, 'at' => $h->created_at]),
            'emails' => $emails->map(fn ($e) => json_decode($e->details, true) + ['at' => $e->created_at, 'channel' => substr($e->action, 6)]),
            'carriers' => \App\Services\Shipment::options(),
            // أجرة التوصيل على المتجر (المالك والمدير فقط) — لا تظهر للعميل، ولا في طلب كله منتجات خارجية (لا يدخل الحساب)
            'delivery_cost' => in_array(auth('admin')->user()?->role, ['owner', 'manager'], true) && property_exists($o, 'delivery_cost') && ! ($items->isNotEmpty() && $items->every(fn ($i) => (bool) $i->is_external))
                ? ['value' => $o->delivery_cost !== null ? (float) $o->delivery_cost : null, 'fee' => (float) $o->shipping_fee,
                    'net' => $o->delivery_cost !== null ? round((float) $o->shipping_fee - (float) $o->delivery_cost, 3) : null,
                    'default' => \App\Services\DeliveryCost::forOrder((string) $o->shipping_country, ! empty((json_decode((string) $o->shipping_address, true) ?: [])['pickup']))]
                : null,
            // IP والجهاز وسجل الزيارات للمالك والمدير فقط (مثل صفحة تتبع النشاط)؛ الموظف يرى المنصة والقناة فقط
            'origin' => in_array(auth('admin')->user()?->role, ['owner', 'manager'], true) ? \App\Services\OrderOrigin::present($o)
                : array_intersect_key(\App\Services\OrderOrigin::present($o), array_flip(['platform', 'platform_label', 'channel', 'channel_label'])),
            'channels' => ['email' => app(\App\Services\StoreMailer::class)->configured(), 'whatsapp' => app(\App\Services\WhatsApp::class)->configured()],
            'courier_out' => $this->courierState($o),
            // تنبيه: الطلب مطابق لحساب محذوف (الجوال/البريد/IP) — للمالك والمدير
            'fraud' => in_array(auth('admin')->user()?->role, ['owner', 'manager'], true)
                ? \App\Services\DeletedAccounts::matches(null, null, $o->customer_email, [$o->client_ip ?? null], $o->customer_phone) : [],
        ]]);
    }

    /** أجهزة التطبيق التي يصلها إشعار هذا الطلب: أجهزة حساب العميل، أو جهاز الطلب نفسه للزائر */
    private function orderTokens(object $o): array
    {
        if (! \App\Support\Has::table('app_devices')) {
            return [];
        }
        if ($o->customer_id) {
            $t = DB::table('app_devices')->where('customer_id', $o->customer_id)->pluck('token')->all();
            if ($t) {
                return $t;
            }
        }
        $dev = property_exists($o, 'app_device_id') ? $o->app_device_id : null;

        return $dev ? DB::table('app_devices')->where('id', $dev)->pluck('token')->all() : [];
    }

    private function courierState(object $o): array
    {
        $last = DB::table('audit_log')->where('entity', 'order')->where('entity_id', $o->id)->where('action', 'order.push')
            ->where('details', 'like', '%"courier_out"%')->orderByDesc('id')->value('created_at');

        return ['ready' => app(\App\Services\AppPush::class)->ready(), 'devices' => count($this->orderTokens($o)), 'sent_at' => $last,
            'pickup' => ! empty((json_decode((string) $o->shipping_address, true) ?: [])['pickup'])];
    }

    /** POST /api/admin/orders/{id}/courier-out — إشعار «المندوب طالع لك» لتطبيق العميل */
    public function courierOut(Request $request, int $id): JsonResponse
    {
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');
        if (in_array($o->status, ['cancelled', 'refunded', 'completed'], true)) {
            return response()->json(['error' => ['message' => 'لا يمكن الإرسال لطلب '.(CustomerAccountController::STATUS[$o->status] ?? $o->status).'.']], 422);
        }
        $push = app(\App\Services\AppPush::class);
        if (! $push->ready()) {
            return response()->json(['error' => ['message' => 'إشعارات التطبيق غير مفعّلة. فعّلها من «إشعارات التطبيق».']], 422);
        }
        $tokens = $this->orderTokens($o);
        if (! $tokens) {
            return response()->json(['error' => ['message' => 'العميل لا يستخدم التطبيق (أو أوقف الإشعارات)، فلا يمكن إرسال الإشعار له.']], 422);
        }
        $last = $this->courierState($o)['sent_at'];
        if ($last && now()->diffInSeconds(\Carbon\Carbon::parse($last), true) < 120) {
            return response()->json(['error' => ['message' => 'أُرسل الإشعار قبل لحظات. انتظر دقيقتين قبل إعادة الإرسال.']], 429);
        }
        $first = trim(explode(' ', trim((string) $o->customer_name))[0] ?? '');
        $link = $o->customer_id ? '/account/orders/'.rawurlencode((string) $o->order_number) : $this->orders->viewUrl($o);
        try {
            $n = [
                'title' => '🛵 المندوب طالع لك!',
                'body' => ($first !== '' ? "{$first}، " : '')."طلبك {$o->order_number} في الطريق إليك الآن. خلّك قريب من جوالك 👋",
                'link' => $link,
            ];
            // صفحة الإشعارات في التطبيق: لحساب العميل، أو لجهاز الطلب إذا كان زائراً
            $n['inbox'] = $o->customer_id ? \App\Services\AppInbox::forCustomer((int) $o->customer_id, $n + ['kind' => 'order'])
                : \App\Services\AppInbox::forDevices($tokens, $n + ['kind' => 'order']);
            [$ok, , $err] = $push->sendTo($tokens, $n);
        } catch (\Throwable $e) {
            [$ok, $err] = [0, $e->getMessage()];
        }
        if (! $ok) {
            \App\Services\AppInbox::forget($n['inbox'] ?? null);
        }
        $this->log($request, 'order.push', $id, ['kind' => 'courier_out', 'ok' => $ok > 0, 'devices' => $ok, 'error' => $ok ? null : $err]);

        return response()->json($this->show($id)->getData(true) + ['ok' => $ok > 0,
            'message' => $ok > 0 ? 'وصل إشعار «المندوب طالع لك» إلى جوال العميل.' : 'لم يُرسل الإشعار: '.($err ?: 'تعذّر الوصول لجهاز العميل.')]);
    }

    /** POST /api/admin/orders — إضافة طلب من لوحة التحكم */
    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request, true);
        $id = $this->save(null, $d, $request);
        \App\Services\OrderSerials::sync($id);
        $msg = 'تم إنشاء الطلب.';
        if (! empty($d['notify'])) {
            $err = $this->notifier->send($id, 'placed', null, $request->user('admin')->id);
            $msg .= $err ? ' لم يُرسل البريد: '.$err : ' وأُرسل تأكيد الطلب والفاتورة إلى بريد العميل.';
            $msg .= $this->waNote();
        }

        return response()->json($this->show($id)->getData(true) + ['message' => $msg], 201);
    }

    /** POST /api/admin/orders/{id} — تعديل الطلب (العميل، العنوان، المنتجات، المبالغ، الملاحظات) */
    public function update(Request $request, int $id): JsonResponse
    {
        DB::table('orders')->where('id', $id)->exists() || abort(404, 'الطلب غير موجود.');
        $d = $this->validated($request, false);
        $this->save($id, $d, $request);
        \App\Services\OrderSerials::sync($id);   // منتج محذوف من الطلب ← أرقامه ترجع للمخزون
        $msg = 'تم حفظ تعديلات الطلب.';
        $num = \App\Services\OrderNumber::of(DB::table('orders')->find($id));
        \App\Services\Apns::later('order_updated', "✏️ تعديل الطلب {$num}", 'عدّل '.$request->user('admin')->name.' تفاصيل الطلب.', ['order_id' => $id, 'number' => $num], $request->user('admin')->id);
        if (! empty($d['notify'])) {
            $err = $this->notifier->send($id, 'updated', $d['customer_message'] ?? null, $request->user('admin')->id);
            $msg .= $err ? ' لم يُرسل البريد: '.$err : ' وأُرسلت الفاتورة المعدّلة إلى بريد العميل.';
            $msg .= $this->waNote();
        }

        return response()->json($this->show($id)->getData(true) + ['message' => $msg]);
    }

    /** POST /api/admin/orders/{id}/status  {status, note, notify} */
    public function status(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'note' => ['nullable', 'string', 'max:1000'],
            'notify' => ['boolean'],
        ] + $this->shipmentRules(), ['status.*' => 'اختر حالة صحيحة.', 'note.max' => 'الرسالة طويلة جداً.'] + $this->shipmentMessages());
        $ship = isset($d['shipment']) && $d['status'] === 'shipped' ? $this->shipmentRow($d['shipment']) : null;
        $adminId = $request->user('admin')->id;
        try {
            DB::transaction(function () use ($id, $d, $adminId, $ship) {
                $o = DB::table('orders')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الطلب غير موجود.');
                if ($o->status === $d['status']) {
                    throw ValidationException::withMessages(['status' => 'الطلب بهذه الحالة بالفعل. اختر حالة أخرى.']);
                }
                // المخزون: الإلغاء/الاسترجاع يُرجع الكمية، وإعادة تفعيل طلب ملغي يخصمها من جديد
                $items = OrderStock::ofOrder($id);
                $was = OrderStock::holds($o->status);
                $will = OrderStock::holds($d['status']);
                if ($was !== $will) {
                    OrderStock::$orderId = $id;
                    $was ? OrderStock::apply($items, []) : OrderStock::apply([], $items);
                }
                $upd = ['status' => $d['status'], 'updated_at' => now()];
                if ($d['status'] === 'shipped' && ! $o->shipped_at) {
                    $upd['shipped_at'] = now();
                }
                if ($ship) {
                    $upd += $ship;
                }
                // الدفع عند الاستلام: اكتمال الطلب يعني أن المبلغ استُلم
                if ($d['status'] === 'completed' && $o->payment_method === 'cod' && $o->payment_status === 'pending') {
                    $upd['payment_status'] = 'paid';
                    $upd['paid_at'] = now();
                }
                if ($d['status'] === 'refunded' && $o->payment_status === 'paid') {
                    $upd['payment_status'] = 'refunded';
                }
                DB::table('orders')->where('id', $id)->update($upd);
                DB::table('order_status_history')->insert(['order_id' => $id, 'from_status' => $o->status, 'to_status' => $d['status'],
                    'note' => trim((string) ($d['note'] ?? '')) ?: null, 'admin_id' => $adminId, 'created_at' => now()]);
                \App\Services\OrderSerials::sync($id);   // ملغي/مسترجع ← IMEI يرجع «في المخزون»
            });
        } catch (StockException $e) {
            throw ValidationException::withMessages(['status' => 'لا يمكن إعادة تفعيل الطلب. '.$e->getMessage()]);
        }
        $this->log($request, 'order.status', $id, ['status' => $d['status']]);
        $num = \App\Services\OrderNumber::of(DB::table('orders')->find($id));
        \App\Services\Apns::later('order_status', "🔄 الطلب {$num}: ".CustomerAccountController::STATUS[$d['status']],
            'غيّر '.$request->user('admin')->name.' حالة الطلب إلى «'.CustomerAccountController::STATUS[$d['status']].'».', ['order_id' => $id, 'number' => $num], $adminId);
        $msg = 'تم تحديث حالة الطلب إلى «'.CustomerAccountController::STATUS[$d['status']].'».';
        if (! empty($d['notify'])) {
            $err = $this->notifier->send($id, 'status', $d['note'] ?? null, $adminId);
            $msg .= $err ? ' لم يُرسل البريد: '.$err : ' وأُرسل إشعار إلى بريد العميل.';
            $msg .= $this->waNote();
        }

        return response()->json($this->show($id)->getData(true) + ['message' => $msg]);
    }

    /** PUT /api/admin/orders/{id}/shipment  {shipment: {carrier, name?, number?, url?} | null, notify} — معلومات الشحن ورقم التتبع */
    public function shipment(Request $request, int $id): JsonResponse
    {
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');
        $d = $request->validate(['notify' => ['boolean']] + $this->shipmentRules(), $this->shipmentMessages());
        $row = isset($d['shipment']) ? $this->shipmentRow($d['shipment'])
            : ['shipping_carrier' => null, 'shipping_carrier_name' => null, 'tracking_number' => null, 'tracking_url' => null];
        DB::table('orders')->where('id', $id)->update($row + ['updated_at' => now()]);
        $this->log($request, 'order.shipment', $id, ['carrier' => $row['shipping_carrier'], 'number' => $row['tracking_number']]);
        $msg = $row['shipping_carrier'] ? 'تم حفظ معلومات الشحن.' : 'تم حذف معلومات الشحن.';
        if (! empty($d['notify']) && $row['shipping_carrier']) {
            $err = $this->notifier->send($id, 'status', null, $request->user('admin')->id);
            $msg .= $err ? ' لم يُرسل البريد: '.$err : ' وأُرسلت معلومات التتبع إلى العميل.';
            $msg .= $this->waNote();
        }

        return response()->json($this->show($id)->getData(true) + ['message' => $msg]);
    }

    /**
     * PUT admin/orders/{id}/serials {items: [{id, serials: string[]|نص سطر لكل رقم}]} — IMEI / السيريال لمنتجات الطلب
     * (عددها ≤ الكمية). تظهر للعميل في صفحة الطلب والفاتورة PDF مع الضمان.
     */
    public function serials(Request $request, int $id): JsonResponse
    {
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');
        abort_unless(\App\Support\Has::column('order_items', 'serials'), 422, 'حدّث المتجر أولاً («تحديث الآن»).');
        $d = $request->validate(['items' => ['required', 'array', 'max:100'], 'items.*.id' => ['required', 'integer'], 'items.*.serials' => ['nullable']]);
        $rows = DB::table('order_items as i')->leftJoin('products as p', 'p.id', '=', 'i.product_id')->where('i.order_id', $id)
            ->get(['i.id', 'i.qty', 'i.name_ar', 'i.warranty_months', 'p.warranty_months as product_warranty'])->keyBy('id');
        $save = [];
        foreach ($d['items'] as $k => $it) {
            $r = $rows[(int) $it['id']] ?? null;
            if (! $r) {
                throw ValidationException::withMessages(["items.$k" => 'المنتج غير موجود في هذا الطلب.']);
            }
            $raw = is_array($it['serials'] ?? null) ? implode("\n", $it['serials']) : (string) ($it['serials'] ?? '');
            $sn = array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, 80), preg_split('/[\n,،]+/u', $raw)), fn ($x) => $x !== '')));
            if (count($sn) > (int) $r->qty) {
                throw ValidationException::withMessages(["items.$k.serials" => "عدد أرقام IMEI / السيريال أكبر من الكمية ({$r->qty}): {$r->name_ar}"]);
            }
            $save[$r->id] = ['serials' => $sn ? json_encode($sn, JSON_UNESCAPED_UNICODE) : null]
                // طلب قديم بدون مدة ضمان محفوظة ← مدة ضمان المنتج الحالية
                + ($sn && $r->warranty_months === null && (int) $r->product_warranty > 0 ? ['warranty_months' => (int) $r->product_warranty] : []);
        }
        DB::transaction(function () use ($save, $id) {
            foreach ($save as $iid => $row) {
                DB::table('order_items')->where('id', $iid)->update($row);
            }
            \App\Services\OrderSerials::sync($id);   // «مباع ← طلب» في فاتورة الشراء
        });
        $this->log($request, 'order.serials', $id, ['count' => array_sum(array_map(fn ($r) => count(json_decode($r['serials'] ?? '[]', true) ?: []), $save))]);

        return response()->json($this->show($id)->getData(true) + ['message' => 'تم حفظ أرقام IMEI / السيريال.']);
    }

    /** PUT admin/orders/{id}/delivery-cost {delivery_cost|null} — أجرة المندوب/شركة الشحن لهذا الطلب فقط (المالك والمدير) */
    public function deliveryCost(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['delivery_cost' => ['present', 'nullable', 'numeric', 'min:0', 'max:10000']], ['delivery_cost.*' => 'أجرة التوصيل غير صحيحة.']);
        $o = DB::table('orders')->find($id) ?? abort(404, 'الطلب غير موجود.');
        $v = $d['delivery_cost'] === null || $d['delivery_cost'] === '' ? null : round((float) $d['delivery_cost'], 3);
        DB::table('orders')->where('id', $id)->update(['delivery_cost' => $v, 'updated_at' => now()]);
        $this->log($request, 'order.delivery_cost', $id, ['from' => $o->delivery_cost, 'to' => $v]);

        return response()->json(['message' => 'تم حفظ أجرة التوصيل.', 'delivery_cost' => ['value' => $v, 'fee' => (float) $o->shipping_fee,
            'net' => $v !== null ? round((float) $o->shipping_fee - $v, 3) : null]]);
    }

    private function shipmentRules(): array
    {
        return [
            'shipment' => ['nullable', 'array'],
            'shipment.carrier' => ['required_with:shipment', Rule::in(array_keys(\App\Services\Shipment::CARRIERS))],
            'shipment.name' => ['nullable', 'string', 'max:60', 'required_if:shipment.carrier,other'],
            'shipment.number' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\/_-]*$/'],
            'shipment.url' => ['nullable', 'string', 'max:500', 'regex:#^https?://[^\s<>"]+$#i'],
        ];
    }

    private function shipmentMessages(): array
    {
        return [
            'shipment.carrier.*' => 'اختر طريقة الشحن.',
            'shipment.name.required_if' => 'اكتب اسم شركة الشحن.',
            'shipment.name.*' => 'اسم شركة الشحن طويل جداً.',
            'shipment.number.regex' => 'رقم التتبع: أحرف إنجليزية وأرقام فقط.',
            'shipment.number.*' => 'رقم التتبع طويل جداً.',
            'shipment.url.*' => 'رابط التتبع يجب أن يبدأ بـ https://',
        ];
    }

    private function shipmentRow(array $s): array
    {
        $carrier = $s['carrier'];
        $number = trim((string) ($s['number'] ?? '')) ?: null;
        if ($carrier !== 'courier' && ! $number && empty($s['url'])) {
            throw ValidationException::withMessages(['shipment.number' => 'اكتب رقم التتبع (أو رابط التتبع).']);
        }

        return [
            'shipping_carrier' => $carrier,
            'shipping_carrier_name' => $carrier === 'other' ? trim((string) $s['name']) : null,
            'tracking_number' => $number,
            'tracking_url' => trim((string) ($s['url'] ?? '')) ?: null,
        ];
    }

    /** POST /api/admin/orders/{id}/email  {kind: placed|status} — إعادة إرسال البريد للعميل */
    public function email(Request $request, int $id): JsonResponse
    {
        DB::table('orders')->where('id', $id)->exists() || abort(404, 'الطلب غير موجود.');
        $kind = $request->validate(['kind' => ['required', 'in:placed,status'], 'note' => ['nullable', 'string', 'max:1000']])['kind'];
        $err = $this->notifier->send($id, $kind, $request->input('note'), $request->user('admin')->id);

        return response()->json($this->show($id)->getData(true) + ['message' => ($err ? 'لم يُرسل البريد: '.$err : 'تم إرسال البريد إلى العميل.').$this->waNote(), 'email_ok' => ! $err]);
    }

    /** DELETE /api/admin/orders/{id}  {restock: bool} */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $restock = $request->boolean('restock', true);
        $number = DB::transaction(function () use ($id, $restock) {
            $o = DB::table('orders')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'الطلب غير موجود.');
            if ($restock && OrderStock::holds($o->status)) {
                OrderStock::$orderId = $id;
                OrderStock::apply(OrderStock::ofOrder($id), []);
            }
            \App\Services\OrderSerials::release($id);
            DB::table('orders')->where('id', $id)->delete();   // المنتجات والسجل تُحذف معه

            return \App\Services\OrderNumber::of($o);
        });
        $this->log($request, 'order.delete', $id, ['number' => $number, 'restock' => $restock]);

        return response()->json(['message' => "تم حذف الطلب {$number}.".($restock ? ' وأُرجعت الكميات إلى المخزون.' : '')]);
    }

    /** GET /api/admin/orders/products?q= — البحث عن منتج لإضافته للطلب */
    public function products(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';
        $rows = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->where(fn ($w) => $w->whereRaw(\App\Services\ProductOptions::pick())
                // منتج له خيارات: كل خيار سطر وحده
                ->when(\App\Services\ProductOptions::enabled(), fn ($x) => $x->orWhere(fn ($y) => $y->whereNotNull('p.options')->where('v.is_active', true)->whereNotNull('v.option_key')))))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('p.name_ar', 'like', $like)->orWhere('p.name_en', 'like', $like)->orWhere('v.sku', 'like', $like)))
            ->orderByDesc('p.is_visible')->orderBy('p.name_ar')->orderBy('p.id')->orderBy('v.sort_order')->orderBy('v.id')->limit(\App\Services\ProductOptions::enabled() ? 30 : 12)
            ->get(['p.id', 'p.name_ar', 'p.is_visible', 'v.id as variant_id', 'v.sku', 'v.price', 'v.stock_qty', 'v.name_ar as variant', External::col(), ...(\App\Services\ProductOptions::enabled() ? ['v.option_key'] : [])]);
        $images = DB::table('product_images')->whereIn('product_id', $rows->pluck('id'))->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');

        return response()->json(['products' => $rows->map(fn ($r) => [
            'product_id' => $r->id, 'variant_id' => $r->variant_id, 'name' => $r->name_ar, 'variant' => $r->variant, 'sku' => $r->sku,
            'price' => (float) $r->price, 'stock' => (int) $r->stock_qty, 'external' => (bool) $r->is_external, 'visible' => (bool) $r->is_visible,
            'image' => \App\Services\ProductOptions::imageOf($images[$r->id] ?? null, $r->option_key ?? null),
        ])]);
    }

    // ===== مساعدات =====

    private function validated(Request $request, bool $create): array
    {
        $request->merge(['phone' => preg_replace('/[^\d+]/', '', (string) $request->input('phone'))]);
        $kw = strtoupper((string) $request->input('country')) === 'KW';

        return $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'regex:/^\+?\d{8,15}$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'country' => ['required', Rule::in(array_keys(Settings::COUNTRY_NAMES))],
            'governorate' => ['nullable', 'string', 'max:60'],
            'city' => ['nullable', 'string', 'max:60'],
            'area' => ['required', 'string', 'max:80'],
            'block' => [$kw ? 'required' : 'nullable', 'string', 'max:20'],
            'street' => ['nullable', 'string', 'max:80'],
            'avenue' => ['nullable', 'string', 'max:40'],
            'building' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'shipping_fee' => ['required', 'numeric', 'min:0', 'max:10000'],
            'delivery_cost' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10000'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'delivery_label' => ['nullable', 'string', 'max:60'],
            'delivery_eta' => ['nullable', 'string', 'max:60'],
            'payment_status' => ['required', Rule::in(['pending', 'paid', 'failed', 'refunded'])],
            'status' => [$create ? 'required' : 'nullable', Rule::in(self::STATUSES)],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
            'customer_message' => ['nullable', 'string', 'max:1000'],
            'notify' => ['boolean'],
        ], [
            'name.*' => 'اكتب اسم العميل.',
            'phone.*' => 'رقم الجوال غير صحيح (مثال: +96551234567).',
            'email.*' => 'البريد الإلكتروني غير صحيح.',
            'area.*' => 'اكتب المنطقة.',
            'block.*' => 'اكتب رقم القطعة.',
            'items.required' => 'أضف منتجاً واحداً على الأقل.',
            'items.*.qty.*' => 'الكمية غير صحيحة.',
            'items.*.price.*' => 'السعر غير صحيح.',
            'shipping_fee.*' => 'رسوم التوصيل غير صحيحة.',
            'delivery_cost.*' => 'أجرة التوصيل غير صحيحة.',
            'discount.*' => 'الخصم غير صحيح.',
        ]);
    }

    /** تكلفة القطعة عند تعديل سطر موجود: القديمة كما هي، والزيادة في الكمية بالتكلفة الحالية (NULL = تُحسب لاحقاً) */
    private static function keptCost(?object $prev, int $qty, ?object $v): ?float
    {
        if (! $prev || $prev->unit_cost === null) {
            return null;
        }
        $old = (float) $prev->unit_cost;
        $prevQty = (int) $prev->qty;
        if ($qty <= $prevQty || $v === null || $v->cost === null || $qty <= 0) {
            return round($old, 3);
        }

        return round(($old * $prevQty + (float) $v->cost * ($qty - $prevQty)) / $qty, 3);
    }

    /** حفظ الطلب (جديد أو تعديل) مع تعديل المخزون حسب الفرق في الكميات */
    private function save(?int $id, array $d, Request $request): int
    {
        $adminId = $request->user('admin')->id;
        $country = strtoupper($d['country']);
        $phone = str_starts_with($d['phone'], '+') ? $d['phone'] : '+'.$d['phone'];

        try {
            return DB::transaction(function () use ($id, $d, $country, $phone, $adminId, $request) {
                $old = $id ? DB::table('orders')->where('id', $id)->lockForUpdate()->first() : null;
                $oldAddr = $old ? (json_decode($old->shipping_address, true) ?: []) : [];

                // المنتجات: من قاعدة البيانات (السعر قابل للتعديل)، أو منتج يدوي بدون مخزون
                $vids = collect($d['items'])->pluck('variant_id')->filter()->unique();
                $hasWr = \App\Support\Has::column('order_items', 'warranty_months') && \App\Support\Has::column('products', 'warranty_months');
                $variants = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->whereIn('v.id', $vids)
                    ->get(array_merge(['v.id', 'v.product_id', 'v.sku', 'v.name_ar as variant', 'p.name_ar', 'v.cost', 'v.stock_qty', External::col(), ...(\App\Services\ProductOptions::enabled() ? ['v.option_key'] : [])], $hasWr ? ['p.warranty_months'] : []))->keyBy('id');
                $images = DB::table('product_images')->whereIn('product_id', $variants->pluck('product_id'))->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');
                $oldItems = $id ? DB::table('order_items')->where('order_id', $id)->get()->keyBy('variant_id') : collect();
                $hasPre = \App\Support\Has::column('order_items', 'preorder');
                $hasCost = \App\Support\Has::column('order_items', 'unit_cost');
                $hasExt = External::enabled();
                // منتجات خارجية حُذفت من المتجر وبقيت في الطلب: تبقى خارجية عند تعديله (بدون خيار، تُعرف برقم السطر، وبالاسم إذا لم يُرسل)
                $goneExt = $id && $hasExt ? DB::table('order_items')->where('order_id', $id)->whereNull('variant_id')->where('is_external', true)->pluck('name_ar', 'id')->all() : [];
                $items = [];
                foreach ($d['items'] as $i) {
                    $v = ! empty($i['variant_id']) ? ($variants[(int) $i['variant_id']] ?? null) : null;
                    $prev = $v ? ($oldItems[$v->id] ?? null) : null;
                    $price = round((float) $i['price'], 3);
                    // منتج خارجي: المنتج الجديد يأخذ حالته الآن، والمحفوظ في الطلب يبقى كما كان وقت الطلب
                    $ext = $prev && $hasExt ? (bool) $prev->is_external : (bool) ($v->is_external ?? false);
                    if (! $v && ! empty($i['id'])) {
                        $ext = isset($goneExt[(int) $i['id']]);
                    } elseif (! $v && ($k = array_search(trim($i['name']), $goneExt, true)) !== false) {
                        $ext = true;
                        unset($goneExt[$k]);
                    }
                    if ($v && $ext && ! $prev && (int) $v->stock_qty <= 0 && OrderStock::holds($id ? $old->status : $d['status'])) {
                        throw new StockException('غير متوفر للبيع: '.$v->name_ar);
                    }
                    // خيارات المنتج أُوقفت بعد الطلب: اللون وصورته يبقيان كما اشتراهما العميل
                    $gone = $prev && $prev->variant_ar !== null && ($v->option_key ?? null) === null && ($v->variant ?? null) === null;
                    $stay = $gone || ($prev && $prev->variant_ar !== null && ($v->option_key ?? null) === null && $prev->image_url);
                    $items[] = [
                        'product_id' => $v->product_id ?? null, 'variant_id' => $v->id ?? null,
                        'name_ar' => $v ? $v->name_ar : trim($i['name']), 'variant_ar' => $gone ? $prev->variant_ar : ($v->variant ?? null),
                        'sku' => $v->sku ?? ($prev->sku ?? 'MANUAL'),
                        'image_url' => $stay && $prev->image_url ? $prev->image_url : ($v ? (\App\Services\ProductOptions::imageOf($images[$v->product_id] ?? null, $v->option_key ?? null) ?? ($prev->image_url ?? null)) : null),
                        'unit_price' => $price, 'qty' => (int) $i['qty'], 'line_total' => round($price * (int) $i['qty'], 3),
                    ] + ($hasExt ? ['is_external' => $ext] : []) + ($hasPre ? ['preorder' => ! empty($prev->preorder)] : [])   // منتج حجز مسبق يبقى كما هو (لا يُخصم من المخزون)
                      // IMEI والضمان يبقيان مع المنتج عند تعديل الطلب؛ المنتج الجديد يأخذ مدة ضمانه الحالية
                      + ($hasWr ? ['serials' => $prev->serials ?? null, 'warranty_months' => $prev ? $prev->warranty_months : ((int) ($v->warranty_months ?? 0) ?: null)] : [])
                      // تكلفة القطعة وقت البيع تبقى عند تعديل الطلب (حتى لا يتغير ربح الطلب القديم في التقارير)؛
                      // القطع الزائدة فقط تأخذ التكلفة الحالية (متوسط مرجّح)، والمنتج الجديد يأخذها من snapshotOrderCost
                      + ($hasCost ? ['unit_cost' => self::keptCost($prev, (int) $i['qty'], $v)] : []);
                }
                $subtotal = round(array_sum(array_column($items, 'line_total')), 3);
                $discount = min(round((float) ($d['discount'] ?? 0), 3), $subtotal);
                $fee = round((float) $d['shipping_fee'], 3);
                $total = round($subtotal - $discount + $fee, 3);
                $status = $id ? $old->status : $d['status'];

                // المخزون: الفرق بين الكميات القديمة والجديدة (فقط إذا كان الطلب يحجز مخزوناً)
                $before = $old && OrderStock::holds($old->status) ? OrderStock::ofOrder($id) : [];
                $after = OrderStock::holds($status) ? OrderStock::qtyByVariant($items) : [];
                OrderStock::$orderId = $id ?: null;
                OrderStock::apply($before, $after);

                $delivery = $oldAddr['delivery'] ?? [];
                if (! empty($d['delivery_label'])) {
                    $delivery['label'] = trim($d['delivery_label']);
                }
                if (array_key_exists('delivery_eta', $d) && ($d['delivery_eta'] ?? '') !== ($delivery['eta'] ?? '')) {
                    $delivery = array_merge(array_diff_key($delivery, array_flip(['date_from', 'date_to', 'by'])), ['eta' => trim((string) $d['delivery_eta'])],
                        StoreOrders::estimate((string) $d['delivery_eta']));
                }
                if (! $id && empty($delivery['label'])) {
                    $delivery['label'] = 'توصيل';
                }
                $address = array_filter([
                    'recipient' => trim($d['name']), 'phone' => $phone, 'country' => $country, 'country_name' => Settings::COUNTRY_NAMES[$country] ?? $country,
                    'governorate' => trim((string) ($d['governorate'] ?? '')), 'city' => trim((string) ($d['city'] ?? '')), 'area' => trim($d['area']),
                    'block' => trim((string) ($d['block'] ?? '')), 'street' => trim((string) ($d['street'] ?? '')), 'avenue' => trim((string) ($d['avenue'] ?? '')),
                    'building' => trim((string) ($d['building'] ?? '')),
                ], fn ($v) => $v !== '') + ['delivery' => $delivery];

                $row = [
                    'customer_id' => $d['customer_id'] ?? ($old->customer_id ?? null),
                    'customer_name' => trim($d['name']), 'customer_email' => trim((string) ($d['email'] ?? '')), 'customer_phone' => $phone,
                    'shipping_country' => $country, 'shipping_address' => json_encode($address, JSON_UNESCAPED_UNICODE),
                    'subtotal' => $subtotal, 'discount' => $discount, 'shipping_fee' => $fee, 'total' => $total,
                    'payment_status' => $d['payment_status'],
                    'paid_at' => $d['payment_status'] === 'paid' ? ($old->paid_at ?? now()) : null,
                    'customer_notes' => trim((string) ($d['customer_notes'] ?? '')) ?: null,
                    'admin_notes' => trim((string) ($d['admin_notes'] ?? '')) ?: null,
                    'updated_at' => now(),
                ];
                // أجرة المندوب/شركة الشحن: تُرسل من نموذج الطلب، وإلا تبقى القديمة (أو من الإعدادات للطلب الجديد)
                if (\App\Support\Has::column('orders', 'delivery_cost')) {
                    if (array_key_exists('delivery_cost', $d)) {
                        $row['delivery_cost'] = $d['delivery_cost'] === null || $d['delivery_cost'] === '' ? null : round((float) $d['delivery_cost'], 3);
                    } elseif (! $id) {
                        $row['delivery_cost'] = \App\Services\DeliveryCost::forOrder($country);
                    }
                }
                if ($id) {
                    DB::table('orders')->where('id', $id)->update($row);
                    DB::table('order_items')->where('order_id', $id)->delete();
                } else {
                    $id = DB::table('orders')->insertGetId($row + ['status' => $status, 'payment_method' => 'cod', 'currency_code' => 'KWD', 'exchange_rate' => 1,
                        'shipped_at' => $status === 'shipped' ? now() : null, 'created_at' => now()]);
                    \App\Services\OrderNumber::assign($id);
                    DB::table('order_status_history')->insert(['order_id' => $id, 'from_status' => null, 'to_status' => $status, 'note' => 'طلب أُضيف من لوحة التحكم', 'admin_id' => $adminId, 'created_at' => now()]);
                }
                DB::table('order_items')->insert(array_map(fn ($i) => $i + ['order_id' => $id], $items));
                \App\Services\Systempos\Inventory::snapshotOrderCost((int) $id);
                $this->log($request, $old ? 'order.update' : 'order.create', $id, ['total' => $total, 'items' => count($items)]);

                return $id;
            });
        } catch (StockException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        }
    }

    /** نتيجة واتساب للعميل لإضافتها لرسالة النجاح */
    private function waNote(): string
    {
        $r = $this->notifier->lastWhatsApp;

        return $r === null ? '' : ($r === true ? ' ✓ وأُرسل واتساب للعميل.' : ' (لم يُرسل واتساب: '.$r.')');
    }

    private function log(Request $request, string $action, int $id, array $details): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'order', 'entity_id' => $id,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
