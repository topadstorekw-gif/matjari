<?php

namespace App\Http\Controllers;

use App\Services\Activity;
use App\Services\InvoicePdf;
use App\Services\OrderAccess;
use App\Services\OrderNotifier;
use App\Services\OrderNumber;
use App\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * الطلبات من المتجر:
 * - إنشاء الطلب بعد تحقق كامل في الخادم (المنتج موجود وظاهر، المخزون يكفي، السعر لم يتغير،
 *   الشحن متاح للدولة، طريقة الدفع متاحة للدولة، الكوبون صالح) داخل معاملة تقفل المخزون
 * - صفحة «تم الطلب بنجاح» والفاتورة برابط خاص بالطلب
 */
class OrderController extends Controller
{
    public const PAYMENT_LABELS = ['cod' => 'الدفع عند الاستلام', 'knet' => 'كي نت', 'card' => 'بطاقة ائتمان'];

    public const PAYMENT_STATUS = ['pending' => 'لم يُدفع بعد', 'paid' => 'مدفوع', 'failed' => 'فشل الدفع', 'refunded' => 'مسترجع'];

    public function __construct(private Settings $settings) {}

    /** POST /api/orders */
    public function store(Request $request, ShippingController $shipping): JsonResponse
    {
        $status = $this->settings->get('store_status');
        if (empty($status['site_enabled']) || empty($status['purchase_enabled'])) {
            return $this->fail('purchase_off', $status['purchase_message'] ?: 'الطلبات متوقفة مؤقتاً.', [], 503);
        }

        $country = strtoupper(\App\Support\Input::str($request->input('country')));
        // الاستلام من المحل: لا حاجة لعنوان التوصيل
        $pickup = $request->input('delivery') === 'pickup';
        $kw = $country === 'KW' && ! $pickup;
        $addr = $pickup ? 'nullable' : 'required';
        $d = $request->validate([
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'string', 'max:40'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'country' => ['required', 'string', 'size:2'],
            'delivery' => ['required', 'string', 'max:20'],
            'payment' => ['required', 'string', 'max:20'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'expected_total' => ['required', 'numeric', 'min:0'],
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'phone' => ['required', 'regex:/^\+\d{8,15}$/'],
            'email' => [Auth::guard('customer')->check() ? 'nullable' : 'required', 'email:rfc', 'max:150'],
            'governorate' => [$addr, 'string', 'max:60'],
            'city' => [$kw || $pickup ? 'nullable' : 'required', 'string', 'max:60'],
            'area' => [$addr, 'string', 'min:2', 'max:80'],
            'block' => [$kw ? 'required' : 'nullable', 'string', 'max:20'],
            'street' => [$addr, 'string', 'max:80'],
            'avenue' => ['nullable', 'string', 'max:40'],
            'house' => [$addr, 'string', 'max:40'],
            'device_token' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'items.required' => 'السلة فارغة.',
            'name.*' => 'اكتب الاسم الكامل.',
            'phone.*' => 'رقم الجوال غير صحيح.',
            'email.required' => 'اكتب بريدك الإلكتروني لنرسل لك تأكيد الطلب والفاتورة.',
            'email.*' => 'البريد الإلكتروني غير صحيح.',
            'governorate.*' => 'اختر المحافظة.',
            'city.*' => 'اكتب المدينة.',
            'area.*' => 'اكتب المنطقة.',
            'block.*' => 'اكتب رقم القطعة.',
            'street.*' => 'اكتب الشارع.',
            'house.*' => 'اكتب رقم المنزل.',
            'notes.max' => 'الملاحظات طويلة جداً.',
        ]);

        // الضغط مرتين على «تأكيد الطلب» لا ينشئ طلبين
        $tokenKey = 'order-token:'.$d['token'];
        if ($existing = Cache::get($tokenKey)) {
            $o = DB::table('orders')->find($existing);
            if ($o) {
                return response()->json(['order' => $this->present($o), 'view_url' => $this->viewUrl($o)]);
            }
        }

        // الدولة والدفع
        $countries = $this->settings->public()['shipping_countries'];
        if (! in_array($country, $countries, true)) {
            return $this->fail('shipping', 'الشحن إلى هذه الدولة غير متاح حالياً. اختر دولة أخرى.');
        }
        $method = collect($this->settings->paymentMethods())->firstWhere('code', $d['payment']);
        if (! $method || ! in_array($country, $method['countries'], true)) {
            return $this->fail('payment', 'طريقة الدفع المختارة غير متاحة لهذه الدولة.');
        }

        // دمج نفس المنتج إن تكرر
        $lines = [];
        foreach ($d['items'] as $i) {
            $lines[$i['id']] = ['id' => $i['id'], 'qty' => min(99, ($lines[$i['id']]['qty'] ?? 0) + (int) $i['qty']), 'price' => (float) $i['price']];
        }

        $customer = Auth::guard('customer')->user();
        // مصدر الطلب: التطبيق يرسل X-App-Platform (android | ios) ورمز جهازه (لإحصاءات التطبيق)
        $platform = strtolower((string) $request->header('X-App-Platform'));
        $source = in_array($platform, ['android', 'ios'], true) ? $platform : 'web';
        $deviceId = $source !== 'web' && ! empty($d['device_token']) && \App\Support\Has::table('app_devices')
            ? DB::table('app_devices')->where('token', $d['device_token'])->value('id') : null;
        $origin = \App\Services\OrderOrigin::capture($request, $source, $deviceId);   // IP والجهاز ومن أين جاء العميل (للمدير فقط)
        // حماية من الطلبات الوهمية (الدفع عند الاستلام يحجز المخزون): بدون حساب، الرقم أو الجهاز الواحد
        // لا يتجاوز 3 طلبات لم تتأكد بعد خلال 24 ساعة (و10 لنفس الـ IP لأن شبكات الجوال تشترك بعنوان واحد)
        // والعميل المسجّل لا يتجاوز 5
        if ($why = $customer ? $this->customerTooManyOpen($customer->id) : $this->tooManyOpen($d['phone'], $deviceId, $origin['client_ip'] ?? null)) {
            return $this->fail('too_many_orders', $why, [], 429);
        }
        // بيانات حساب محذوف حظره المدير (الحسابات المحذوفة): الجوال أو البريد
        if ($blocked = \App\Services\DeletedAccounts::blockedFor(null, null, $customer ? null : ($d['email'] ?? null), $d['phone'])) {
            \App\Services\Activity::log('order_blocked', '***'.substr($d['phone'], -3), null, null, ['deleted_id' => $blocked->id], $customer?->id);

            return $this->fail('blocked', 'لا يمكن إتمام الطلب بهذه البيانات. تواصل مع المتجر.', [], 403);
        }
        $minOrder = $this->settings->minOrder($country);
        $cod = ($this->settings->get('payments')['cod'] ?? []) + Settings::DEFAULTS['payments']['cod'];

        // READ COMMITTED لهذه المعاملة فقط: بعد قفل الكوبون نقرأ آخر الطلبات المحفوظة فعلاً،
        // فلا يمر طلبان متزامنان بكوبون «مرة لكل عميل» أو «أول طلب»
        if (DB::transactionLevel() === 0 && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }
        try {
            $result = DB::transaction(function () use ($lines, $d, $country, $kw, $shipping, $customer, $cod, $pickup, $source, $deviceId, $minOrder, $origin) {
                $issues = [];
                $ids = [];
                foreach ($lines as $l) {
                    if ($m = \App\Services\ProductOptions::parse($l['id'])) {
                        $ids[] = $m[0];
                    } else {
                        $issues[] = ['id' => $l['id'], 'type' => 'unavailable', 'message' => 'هذا المنتج لم يعد متوفراً في المتجر.'];
                    }
                }
                $hasPre = \App\Support\Has::column('products', 'preorder');
                $hasWr = \App\Support\Has::column('order_items', 'warranty_months') && \App\Support\Has::column('products', 'warranty_months');
                $hasExt = \App\Services\External::enabled();
                $products = DB::table('products')->whereIn('id', $ids)->get(array_merge(['id', 'slug', 'name_ar', 'is_visible'], $hasPre ? ['preorder'] : [], $hasWr ? ['warranty_months'] : [], $hasExt ? ['is_external'] : []))->keyBy('id');
                // نسخ كل منتج (الأولى للعادي، والمختارة لمنتج الخيارات)، مع قفلها حتى ينتهي الطلب (لا يشتري عميلان نفس القطعة الأخيرة)
                $variants = DB::table('product_variants')->whereIn('product_id', $ids)->orderBy('id')->lockForUpdate()->get()
                    ->groupBy('product_id');
                $withOpts = \App\Services\ProductOptions::among($ids);
                $images = DB::table('product_images')->whereIn('product_id', $ids)->orderBy('sort_order')->orderBy('id')->get()->groupBy('product_id');

                $items = [];
                $subtotal = 0.0;
                foreach ($lines as $l) {
                    if (! $m = \App\Services\ProductOptions::parse($l['id'])) {
                        continue;
                    }
                    [$pid, $vid] = $m;
                    $p = $products[$pid] ?? null;
                    $has = isset($withOpts[$pid]);
                    $v = \App\Services\ProductOptions::pickLine($variants[$pid] ?? collect(), $has, $vid);
                    $name = $p->name_ar ?? 'منتج';
                    if ($p && $p->is_visible && ! $v && ($has || $vid !== null)) {
                        // منتج له خيارات بدون اختيار (أو خيار انحذف): العميل يختار من صفحة المنتج
                        $issues[] = ['id' => $l['id'], 'name' => $name, 'type' => 'unavailable', 'message' => $vid !== null ? 'هذا الخيار لم يعد متوفراً. افتح صفحة المنتج واختر من جديد.'
                            : 'اختر اللون أو النوع من صفحة المنتج أولاً ثم أضفه للسلة.'.($source === 'web' ? '' : ' حدّث التطبيق إذا لا تظهر لك الخيارات.')];

                        continue;
                    }
                    $name .= $has && $v ? ' — '.$v->name_ar : '';
                    if (! $p || ! $p->is_visible || ! $v || ! $v->is_active) {
                        $issues[] = ['id' => $l['id'], 'name' => $name, 'type' => 'unavailable', 'message' => 'هذا المنتج لم يعد متوفراً.'];

                        continue;
                    }
                    $stock = (int) $v->stock_qty;
                    // الحجز المسبق: المنتج النافد المفعّل له الحجز يُطلب بدون خصم من المخزون
                    $pre = $stock <= 0 && ! empty($p->preorder) && empty($p->is_external);
                    if ($stock <= 0 && ! $pre) {
                        $issues[] = ['id' => $l['id'], 'name' => $name, 'type' => 'out_of_stock', 'available' => 0, 'message' => ! empty($p->is_external) ? 'هذا المنتج غير متوفر حالياً.' : 'نفدت الكمية من المخزون.'];

                        continue;
                    }
                    if (! $pre && $stock < $l['qty']) {
                        $issues[] = ['id' => $l['id'], 'name' => $name, 'type' => 'low_stock', 'available' => $stock,
                            'message' => $stock === 1 ? 'متبقي قطعة واحدة فقط.' : "المتوفر {$stock} قطع فقط."];
                    }
                    $price = round((float) $v->price, 3);
                    if (abs($price - $l['price']) > 0.0005) {
                        $issues[] = ['id' => $l['id'], 'name' => $name, 'type' => 'price_changed', 'price' => $price, 'old' => $v->compare_at_price !== null ? (float) $v->compare_at_price : null,
                            'message' => 'تغيّر السعر إلى '.number_format($price, 3).' د.ك'];
                    }
                    $items[] = ['product_id' => $pid, 'variant_id' => $v->id, 'name_ar' => $p->name_ar, 'variant_ar' => $v->name_ar, 'sku' => $v->sku,
                        'image_url' => \App\Services\ProductOptions::imageOf($images[$pid] ?? null, $has ? $v->option_key : null), 'unit_price' => $price, 'qty' => $l['qty'], 'line_total' => round($price * $l['qty'], 3)]
                        + ($hasPre ? ['preorder' => $pre] : [])
                        + ($hasExt ? ['is_external' => (bool) $p->is_external] : [])   // منتج خارجي وقت الطلب (لا يدخل التقارير)
                        + ($hasWr ? ['warranty_months' => (int) ($p->warranty_months ?? 0) ?: null] : []);   // مدة الضمان وقت الطلب
                    $subtotal += $price * $l['qty'];
                }
                if ($issues) {
                    return ['issues' => $issues];
                }
                $subtotal = round($subtotal, 3);
                if ($minOrder !== null && $subtotal + 0.0005 < $minOrder) {
                    return ['fail' => ['min_order', 'الحد الأدنى للطلب '.number_format($minOrder, 3).' د.ك. أضف منتجات بقيمة '.number_format($minOrder - $subtotal, 3).' د.ك لإكمال الطلب.']];
                }

                // الكوبون أو العرض التلقائي (App\Services\Coupons — نفس حساب السلة)
                $coupon = null;
                $discount = 0.0;
                $freeShip = false;
                $bundle = null;
                $cart = \App\Services\Coupons::lines(array_values(array_map(fn ($l) => ['id' => $l['id'], 'qty' => $l['qty']], $lines)));
                $who = ['customer_id' => $customer?->id, 'phone' => $d['phone'], 'email' => trim((string) ($d['email'] ?? '')) ?: ($customer->email ?? '')];
                if (! empty($d['coupon'])) {
                    if (! \App\Services\Coupons::codesEnabled()) {
                        return ['fail' => ['coupon', 'أكواد الخصم متوقفة حالياً. أزل الكود من السلة ثم أعد المحاولة.']];
                    }
                    $coupon = \App\Services\Coupons::find($d['coupon'], true);
                    $r = $coupon ? \App\Services\Coupons::evaluate($coupon, $cart, $country, $who) : ['ok' => false, 'error' => 'هذا الكود غير صحيح أو منتهي.'];
                    if (! $r['ok']) {
                        return ['fail' => ['coupon', 'كود الخصم «'.$d['coupon'].'»: '.$r['error']]];
                    }
                } elseif ($best = \App\Services\Coupons::bestAuto($cart, $country, $who)) {
                    // نعيد الحساب بعد القفل (حد الاستخدام ومرة لكل عميل بآخر البيانات)
                    $coupon = DB::table('coupons')->where('id', $best['coupon']->id)->lockForUpdate()->first();
                    $r = $coupon ? \App\Services\Coupons::evaluate($coupon, $cart, $country, $who) : ['ok' => false];
                    if (! $r['ok']) {
                        $coupon = null;
                    }
                }
                if ($coupon) {
                    $discount = min($r['discount'], $subtotal);
                    $freeShip = $r['free_shipping'];
                } elseif ($bundle = $cart['bundle'] ?? null) {
                    // السعر الخاص لكماليات «كمّل جهازك» (مع كوبون أو عرض: محسوب داخل خصمه)
                    $discount = min($bundle['discount'], $subtotal);
                }

                // التوصيل: يُحسب من جديد في الخادم
                $quote = $shipping->calculate($country, array_values(array_map(fn ($l) => ['id' => $l['id'], 'qty' => $l['qty']], $lines)), $subtotal);
                $opt = collect($quote['options'] ?? [])->firstWhere('id', $d['delivery']);
                if (empty($quote['available']) || ! $opt) {
                    return ['fail' => ['delivery', $quote['message'] ?? 'طريقة التوصيل المختارة غير متاحة. اختر طريقة أخرى.']];
                }
                $fee = $freeShip ? 0.0 : round((float) $opt['price'], 3);
                $total = round($subtotal - $discount + $fee, 3);
                // واجهة لا تعرف العروض التلقائية (مثل نسخة قديمة من التطبيق) ترسل الإجمالي بدون العرض:
                // نقبل الطلب ونطبّق العرض — العميل يدفع أقل مما رآه، ولا يدفع أكثر أبداً
                $withoutOffer = ($coupon && $coupon->is_auto) || $bundle ? round($subtotal + round((float) $opt['price'], 3), 3) : null;
                if (abs($total - (float) $d['expected_total']) > 0.0015 && ($withoutOffer === null || abs($withoutOffer - (float) $d['expected_total']) > 0.0015)) {
                    return ['fail' => ['total_changed', 'تغيّر إجمالي الطلب إلى '.number_format($total, 3).' د.ك. راجع الملخص ثم أكّد الطلب مرة أخرى.']];
                }

                // حالة الطلب حسب إعداد «الدفع عند الاستلام» في لوحة التحكم
                $status = in_array($cod['order_status'] ?? 'new', Admin\PaymentController::COD_STATUSES, true) ? $cod['order_status'] : 'new';
                $delivery = ['id' => $opt['id'], 'label' => $opt['label'], 'eta' => $opt['eta'] ?? '', 'detail' => $opt['detail'] ?? null] + self::estimate($opt['eta'] ?? '', null, $pickup ? null : $country);
                if ($pickup) {
                    $delivery += ['pickup' => true, 'address' => $opt['detail'] ?? '', 'map_url' => $opt['map_url'] ?? ''];
                }
                $address = array_filter($pickup ? [
                    'recipient' => trim($d['name']), 'phone' => $d['phone'], 'country' => $country, 'country_name' => Settings::COUNTRY_NAMES[$country] ?? $country,
                    'pickup' => true,
                ] : [
                    'recipient' => trim($d['name']), 'phone' => $d['phone'], 'country' => $country, 'country_name' => Settings::COUNTRY_NAMES[$country] ?? $country,
                    'governorate' => trim((string) $d['governorate']), 'city' => $kw ? null : trim((string) $d['city']), 'area' => trim((string) $d['area']),
                    'block' => $kw ? trim((string) $d['block']) : null, 'street' => trim((string) $d['street']), 'avenue' => trim((string) ($d['avenue'] ?? '')) ?: null,
                    'building' => trim((string) $d['house']),
                ], fn ($v) => $v !== null && $v !== '') + ['delivery' => $delivery];
                $now = now();
                $orderId = DB::table('orders')->insertGetId([
                    'customer_id' => $customer?->id,
                    'status' => $status,
                    'payment_status' => $status === 'completed' ? 'paid' : 'pending',
                    'payment_method' => 'cod',
                    'currency_code' => 'KWD', 'exchange_rate' => 1,
                    'subtotal' => $subtotal, 'discount' => $discount, 'shipping_fee' => $fee, 'total' => $total,
                    'coupon_id' => $coupon?->id, 'coupon_code' => $coupon ? \App\Services\Coupons::orderLabel($coupon) : ($bundle ? mb_substr($bundle['title'], 0, 60) : null),
                    'customer_name' => trim($d['name']),
                    'customer_email' => trim((string) ($d['email'] ?? '')) ?: ($customer->email ?? ''),
                    'customer_phone' => $d['phone'],
                    'shipping_country' => $country,
                    'shipping_address' => json_encode($address, JSON_UNESCAPED_UNICODE),
                    'customer_notes' => trim((string) ($d['notes'] ?? '')) ?: null,
                    'paid_at' => $status === 'completed' ? $now : null,
                    'created_at' => $now, 'updated_at' => $now,
                ] + (\App\Support\Has::column('orders', 'source') ? ['source' => $source, 'app_device_id' => $deviceId] : []) + $origin
                    // أجرة المندوب/شركة الشحن على المتجر من الإعدادات الحالية (تبقى ثابتة على هذا الطلب)
                    + (\App\Support\Has::column('orders', 'delivery_cost') ? ['delivery_cost' => \App\Services\DeliveryCost::forOrder($country, $pickup)] : []));
                OrderNumber::assign($orderId);
                DB::table('order_items')->insert(array_map(fn ($i) => $i + ['order_id' => $orderId], $items));
                \App\Services\Systempos\Inventory::snapshotOrderCost($orderId);
                DB::table('order_status_history')->insert(['order_id' => $orderId, 'from_status' => null, 'to_status' => $status, 'note' => 'طلب جديد من المتجر', 'created_at' => $now]);
                // خصم الكمية من المخزون (الطلب الملغي لا يحجز المخزون)
                if ($status !== 'cancelled') {
                    foreach ($items as $i) {
                        if (! empty($i['preorder']) || ! empty($i['is_external'])) {
                            continue;
                        }
                        $ok = DB::table('product_variants')->where('id', $i['variant_id'])->where('stock_qty', '>=', $i['qty'])->decrement('stock_qty', $i['qty']);
                        if (! $ok) {
                            throw new \RuntimeException('stock');
                        }
                        \App\Services\Systempos\Inventory::log((int) $i['variant_id'], -(int) $i['qty'], 'online_order', 'order', $orderId);
                    }
                }
                if ($coupon) {
                    DB::table('coupons')->where('id', $coupon->id)->increment('used_count');
                }

                return ['order_id' => $orderId];
            }, 3);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'stock') {
                throw $e;
            }

            return $this->fail('stock', 'نفدت كمية أحد المنتجات أثناء تأكيد طلبك. حدّث السلة وحاول مرة أخرى.', [], 409);
        }

        if (isset($result['issues'])) {
            return $this->fail('cart_issues', count($result['issues']) === 1
                ? 'منتج في سلتك تغيّر قبل إتمام الطلب.' : 'بعض المنتجات في سلتك تغيّرت قبل إتمام الطلب.', $result['issues'], 409);
        }
        if (isset($result['fail'])) {
            return $this->fail($result['fail'][0], $result['fail'][1]);
        }
        Cache::put($tokenKey, $result['order_id'], now()->addHour());
        // بريد تأكيد الطلب والفاتورة للعميل، ونسخة للمتجر (بعد إرسال الرد)
        $notifier = app(OrderNotifier::class);
        $notifier->later($result['order_id'], 'placed');
        $notifier->later($result['order_id'], 'admin_new');
        $o = DB::table('orders')->find($result['order_id']);
        Activity::log('order_placed', 'طلب #'.OrderNumber::of($o).' · '.number_format((float) $o->total, 3).' د.ك', 'order', (int) $o->id,
            ['items' => (int) DB::table('order_items')->where('order_id', $o->id)->sum('qty'), 'payment' => $o->payment_method], $o->customer_id ? (int) $o->customer_id : null);

        return response()->json(['order' => $this->present($o), 'view_url' => $this->viewUrl($o)], 201);
    }

    /** GET /api/orders/view?n=482915&k=... — بيانات صفحة «تم الطلب» والفاتورة */
    public function view(Request $request): JsonResponse
    {
        $n = \App\Support\Input::str($request->query('n', ''));
        $o = OrderNumber::find($n);
        if (! $o || ! hash_equals(self::key($o), \App\Support\Input::str($request->query('k', '')))) {
            return response()->json(['error' => ['message' => 'الطلب غير موجود أو الرابط غير صحيح.']], 404);
        }
        if (! OrderAccess::allowed($o)) {
            if (OrderNumber::isOld($n)) {
                OrderAccess::openedOldLink((int) $o->id);
            }

            return response()->json(['error' => ['code' => 'order_link_expired', 'number' => OrderNumber::of($o),
                'message' => 'لحماية بياناتك، رابط الطلب يعمل 24 ساعة فقط. سجّل دخولك أو أدخل الجوال أو البريد المستخدم في الطلب.']], 403);
        }

        return response()->json(['order' => $this->present($o)]);
    }

    /** رابط صفحة الطلب (يعمل للزائر بدون حساب، ولا يمكن تخمينه) */
    /** GET /api/orders/invoice.pdf?n=482915&k=...[&download=1] — فاتورة PDF بنفس رابط الطلب الخاص */
    public function invoicePdf(Request $request)
    {
        $o = OrderNumber::find(\App\Support\Input::str($request->query('n', '')));
        if (! $o || ! hash_equals(self::key($o), \App\Support\Input::str($request->query('k', '')))) {
            abort(404, 'الطلب غير موجود أو الرابط غير صحيح.');
        }
        if (! OrderAccess::allowed($o)) {
            // رابط قديم: صفحة الطلب تعرض خيارات الدخول أو التحقق
            return redirect($this->viewUrl($o));
        }

        return self::pdfResponse($this->present($o), $request->boolean('download'));
    }

    /** رد PDF (عرض في المتصفح أو تحميل) */
    public static function pdfResponse(array $order, bool $download = false, bool $admin = false)
    {
        $name = InvoicePdf::filename($order);
        try {
            $pdf = InvoicePdf::render($order);
        } catch (\Throwable $e) {
            report($e);
            // للمدير: سبب المشكلة وطريقة حلها. للعميل: رسالة عامة
            $why = $admin ? array_merge(InvoicePdf::problems(), ['التفاصيل التقنية: '.class_basename($e).': '.$e->getMessage()]) : [];

            return response()->view('invoice-error', ['admin' => $admin, 'why' => $why], 500);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function pdfUrl(object $o): string
    {
        return '/api/orders/invoice.pdf?n='.rawurlencode(OrderNumber::of($o)).'&k='.self::key($o);
    }

    public function viewUrl(object $o): string
    {
        return '/order?n='.rawurlencode(OrderNumber::of($o)).'&k='.self::key($o);
    }

    public static function key(object $o): string
    {
        return substr(hash_hmac('sha256', 'order:'.$o->id.':'.$o->created_at, (string) config('app.key')), 0, 32);
    }

    public function present(object $o): array
    {
        $store = $this->settings->get('store');
        $addr = json_decode($o->shipping_address, true) ?: [];
        $history = DB::table('order_status_history')->where('order_id', $o->id)->orderBy('created_at')->orderBy('id')->get(['to_status', 'created_at']);

        return [
            'number' => OrderNumber::of($o),
            'status' => $o->status, 'status_ar' => CustomerAccountController::STATUS[$o->status] ?? $o->status,
            'payment_method' => $o->payment_method, 'payment_label' => self::PAYMENT_LABELS[$o->payment_method] ?? $o->payment_method,
            'payment_status' => $o->payment_status, 'payment_status_ar' => self::PAYMENT_STATUS[$o->payment_status] ?? $o->payment_status,
            'subtotal' => (float) $o->subtotal, 'discount' => (float) $o->discount, 'shipping_fee' => (float) $o->shipping_fee, 'total' => (float) $o->total,
            'coupon' => $o->coupon_code, 'currency' => $o->currency_code,
            'customer' => ['name' => $o->customer_name, 'phone' => $o->customer_phone, 'email' => $o->customer_email],
            'address' => $addr, 'delivery' => $addr['delivery'] ?? null, 'notes' => $o->customer_notes,
            'shipment' => \App\Services\Shipment::present($o),
            'created_at' => CarbonImmutable::parse($o->created_at)->toIso8601String(),
            'items' => DB::table('order_items as i')->leftJoin('products as p', 'p.id', '=', 'i.product_id')->where('i.order_id', $o->id)->orderBy('i.id')
                ->get(array_merge(['i.id', 'i.name_ar', 'i.variant_ar', 'i.sku', 'i.image_url', 'i.unit_price', 'i.qty', 'i.line_total', 'p.slug'],
                    \App\Support\Has::column('order_items', 'preorder') ? ['i.preorder'] : [],
                    \App\Support\Has::column('order_items', 'serials') ? ['i.serials', 'i.warranty_months'] : []))
                ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name_ar, 'variant' => $i->variant_ar, 'sku' => $i->sku, 'image' => $i->image_url, 'slug' => $i->slug,
                    'price' => (float) $i->unit_price, 'qty' => (int) $i->qty, 'total' => (float) $i->line_total, 'preorder' => (bool) ($i->preorder ?? false)]
                    + self::itemWarranty($o, $i)),
            'history' => $history->map(fn ($h) => ['status' => $h->to_status, 'status_ar' => CustomerAccountController::STATUS[$h->to_status] ?? $h->to_status,
                'at' => CarbonImmutable::parse($h->created_at)->toIso8601String()]),
            'source' => $o->source ?? null,
            'cancel_reason' => $o->cancel_reason ?? null,
            'delivery_feedback' => \App\Services\DeliveryFeedback::forOrder($o),
        ] + \App\Services\OrderRequests::forOrder($o) + [
            'store' => ['name' => $store['name_ar'] ?? 'متجري', 'name_en' => $store['name_en'] ?? '', 'email' => $store['email'] ?? '', 'phone' => $store['phone'] ?? '', 'url' => url('/'), 'logo' => $this->settings->logoUrl(false)],
        ];
    }

    /**
     * IMEI / السيريال والضمان لمنتج في الطلب: الضمان من يوم الطلب (بتوقيت الكويت) لمدة ضمان المنتج وقت الطلب.
     *
     * @return array{serials: string[], warranty_months: ?int, warranty_start: ?string, warranty_until: ?string}
     */
    public static function itemWarranty(object $o, object $i): array
    {
        $m = (int) ($i->warranty_months ?? 0);
        $start = CarbonImmutable::parse($o->created_at)->setTimezone('Asia/Kuwait')->startOfDay();

        return [
            'serials' => array_values(array_filter((array) (json_decode((string) ($i->serials ?? ''), true) ?: []), 'is_string')),
            'warranty_months' => $m ?: null,
            'warranty_start' => $m ? $start->toDateString() : null,
            'warranty_until' => $m ? $start->addMonthsNoOverflow($m)->toDateString() : null,
        ];
    }

    /**
     * تاريخ التوصيل المتوقع من نص المدة في إعدادات الشحن، مثل:
     * «خلال 3-4 ساعات» · «خلال 24 ساعة» · «خلال 3-5 أيام عمل» (أيام العمل لا تشمل الجمعة)
     * مع $country (طلب توصيل): المدة بالساعات تُحسب داخل أوقات عمل التوصيل فقط (خارج فترة تنبيه delivery_hours)
     */
    public static function estimate(string $eta, ?CarbonImmutable $from = null, ?string $country = null): array
    {
        $now = $from ?? CarbonImmutable::now('Asia/Kuwait');
        $text = strtr($eta, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        preg_match_all('/\d+/', $text, $m);
        $nums = array_map('intval', $m[0]);
        if (! $nums) {
            return [];
        }
        $min = min($nums);
        $max = max($nums);
        if (preg_match('/ساع/u', $text)) {
            $at = fn (int $h) => self::workHours($now, $h, $country);

            return ['date_from' => $at($min)->toDateString(), 'date_to' => $at($max)->toDateString(), 'by' => $at($max)->toIso8601String()];
        }
        $mult = preg_match('/أسبوع|اسبوع|أسابيع/u', $text) ? 7 : 1;
        $work = preg_match('/عمل/u', $text);
        $add = function (int $days) use ($now, $work) {
            $d = $now;
            for ($i = 0; $i < $days;) {
                $d = $d->addDay();
                if (! $work || $d->dayOfWeek !== CarbonImmutable::FRIDAY) {
                    $i++;
                }
            }

            return $d->toDateString();
        };

        return ['date_from' => $add($min * $mult), 'date_to' => $add($max * $mult)];
    }

    /**
     * يضيف ساعات التوصيل داخل أوقات العمل فقط: الطلب خارج أوقات التوصيل يبدأ عدّه من وقت فتح التوصيل،
     * واللي يتعدى وقت الإغلاق يكمل في اليوم التالي. بدون دولة أو مع إيقاف delivery_hours = إضافة عادية.
     */
    private static function workHours(CarbonImmutable $now, int $hours, ?string $country): CarbonImmutable
    {
        $c = app(\App\Services\Settings::class)->get('delivery_hours');
        $countries = array_values($c['countries'] ?? []);
        $off = fn (CarbonImmutable $t) => \App\Services\DeliveryHours::inWindow($c['from'], $c['to'], $t);
        if ($country === null || empty($c['enabled']) || ($countries && ! in_array($country, $countries, true))
            || $c['from'] === $c['to']) {
            return $now->addHours($hours);
        }
        $cur = $now->setTimezone(\App\Services\DeliveryHours::TZ);
        $left = $hours * 60;
        for ($i = 0; $i < 60; $i++) {
            if ($off($cur)) {
                $cur = $cur->addSeconds(\App\Services\DeliveryHours::secondsToFlip($c['from'], $c['to'], $cur))->startOfMinute();

                continue;
            }
            $open = intdiv(\App\Services\DeliveryHours::secondsToFlip($c['from'], $c['to'], $cur), 60);
            if ($left <= $open) {
                return $cur->addMinutes($left);
            }
            $left -= $open;
            $cur = $cur->addMinutes($open);
        }

        return $now->addHours($hours);
    }

    public const OPEN_LIMIT = 3;

    public const OPEN_LIMIT_IP = 10;

    public const OPEN_LIMIT_CUSTOMER = 5;

    /** نفس حد الضيف للعميل المسجّل، بحسابه */
    private function customerTooManyOpen(int $customerId): ?string
    {
        $n = DB::table('orders')->where('customer_id', $customerId)->whereIn('status', ['new', 'on_hold'])->where('created_at', '>=', now()->subDay())->count();

        return $n >= self::OPEN_LIMIT_CUSTOMER ? 'عندك '.self::OPEN_LIMIT_CUSTOMER.' طلبات للحين ما تأكدت. انتظر تأكيدها أو تواصل معنا.' : null;
    }

    /** سبب الرفض إن كان للضيف طلبات كثيرة لم تتأكد بعد (new / on_hold) خلال آخر 24 ساعة، وإلا null */
    private function tooManyOpen(string $phone, ?int $deviceId, ?string $ip): ?string
    {
        $open = fn () => DB::table('orders')->whereNull('customer_id')->whereIn('status', ['new', 'on_hold'])->where('created_at', '>=', now()->subDay());
        $msg = 'عندك '.self::OPEN_LIMIT.' طلبات للحين ما تأكدت. انتظر تأكيدها أو تواصل معنا، أو سجّل دخولك ثم أكمل الطلب.';
        if ($open()->where('customer_phone', $phone)->count() >= self::OPEN_LIMIT) {
            return $msg;
        }
        if ($deviceId && \App\Support\Has::column('orders', 'app_device_id') && $open()->where('app_device_id', $deviceId)->count() >= self::OPEN_LIMIT) {
            return $msg;
        }
        if ($ip && $ip !== '0.0.0.0' && \App\Support\Has::column('orders', 'client_ip') && $open()->where('client_ip', $ip)->count() >= self::OPEN_LIMIT_IP) {
            return 'طلبات كثيرة من نفس الشبكة لم تتأكد بعد. حاول لاحقاً أو تواصل معنا، أو سجّل دخولك ثم أكمل الطلب.';
        }

        return null;
    }

    private function fail(string $code, string $message, array $issues = [], int $status = 422): JsonResponse
    {
        return response()->json(['error' => ['message' => $message, 'code' => $code, 'issues' => $issues]], $status);
    }
}
