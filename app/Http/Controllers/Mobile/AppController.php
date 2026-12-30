<?php

namespace App\Http\Controllers\Mobile;

use App\Services\External;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Controller;
use App\Services\Apns;
use App\Services\MobileSessions;
use App\Services\Reviews;
use App\Services\Settings;
use App\Services\Site;
use App\Services\StockAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * واجهات خاصة بتطبيق الآيفون (إضافة إلى كل واجهات لوحة التحكم المتاحة على /api/mobile/admin/*):
 * الرئيسية المختصرة، المزامنة، تسجيل جهاز الإشعارات وتفضيلاته، إعداد APNs، تعديل المخزون السريع، فتح وإغلاق المتجر.
 */
class AppController extends Controller
{
    public function __construct(private Settings $settings, private Apns $apns) {}

    /** GET /api/mobile/dashboard?days=7|14|30 — إحصائيات الرئيسية + حالة المتجر + العدادات */
    public function dashboard(Request $request): JsonResponse
    {
        $overview = app(OverviewController::class)->index($request)->getData(true);

        return response()->json($overview + $this->counters() + [
            'store_status' => $this->settings->get('store_status'),
            'store' => ['name_ar' => $this->settings->get('store')['name_ar'], 'name_en' => $this->settings->get('store')['name_en'], 'url' => url('/')],
            'today' => $this->today(),
        ]);
    }

    /** GET /api/mobile/sync?since=ISO — هل تغيّر شيء منذ آخر مزامنة؟ (للتحديث التلقائي في التطبيق) */
    public function sync(Request $request): JsonResponse
    {
        $since = $request->date('since') ?? now()->subMinutes(5);

        return response()->json($this->counters() + [
            'server_time' => now()->toIso8601String(),
            'orders_changed' => DB::table('orders')->where('updated_at', '>', $since)->count(),
            'new_orders_since' => DB::table('orders')->where('created_at', '>', $since)->count(),
            'reviews_since' => DB::table('reviews')->where('created_at', '>', $since)->count(),
            'products_changed' => DB::table('products')->where('updated_at', '>', $since)->count(),
            'latest_order_id' => (int) DB::table('orders')->max('id'),
            'store_status' => $this->settings->get('store_status'),
        ]);
    }

    /** POST /api/mobile/device {apns_token, apns_env, prefs?} — تسجيل رمز APNs لهذا الجهاز */
    public function device(Request $request): JsonResponse
    {
        $d = $request->validate([
            'apns_token' => ['nullable', 'string', 'regex:/^[A-Fa-f0-9]{32,200}$/'],
            'apns_env' => ['nullable', Rule::in(['production', 'sandbox'])],
            'app_version' => ['nullable', 'string', 'max:20'],
            'prefs' => ['nullable', 'array'],
            'prefs.*' => ['boolean'],
        ], ['apns_token.regex' => 'رمز الجهاز غير صحيح.']);
        $row = $request->attributes->get('mobile_session');
        $upd = ['updated_at' => now()];
        if (array_key_exists('apns_token', $d)) {
            $token = $d['apns_token'] ? strtolower($d['apns_token']) : null;
            if ($token) {
                // نفس الجهاز مسجّل في جلسة أخرى (مدير آخر أو دخول قديم): الرمز لجلسة واحدة فقط
                DB::table('admin_app_sessions')->where('apns_token', $token)->where('id', '!=', $row->id)->update(['apns_token' => null]);
            }
            $upd['apns_token'] = $token;
            $upd['apns_env'] = $d['apns_env'] ?? 'production';
        }
        if (! empty($d['app_version'])) {
            $upd['app_version'] = $d['app_version'];
        }
        if (isset($d['prefs'])) {
            $upd['push_prefs'] = json_encode(array_merge(MobileSessions::prefs($row), array_intersect_key($d['prefs'], array_flip(MobileSessions::EVENTS))));
        }
        DB::table('admin_app_sessions')->where('id', $row->id)->update($upd);
        $row = DB::table('admin_app_sessions')->find($row->id);

        return response()->json(['prefs' => MobileSessions::prefs($row), 'registered' => (bool) $row->apns_token, 'server_ready' => $this->apns->ready(), 'message' => 'تم حفظ إعدادات الإشعارات.']);
    }

    /** POST /api/mobile/push/test — إشعار تجريبي لهذا الجهاز */
    public function testPush(Request $request): JsonResponse
    {
        $row = DB::table('admin_app_sessions')->find($request->attributes->get('mobile_session')->id);
        if (! $this->apns->ready()) {
            return response()->json(['error' => ['message' => 'إشعارات الآيفون غير مضبوطة على السيرفر بعد. اضبط مفتاح APNs من الإعدادات ← إشعارات الآيفون.', 'code' => 'apns_not_ready']], 422);
        }
        if (! $row->apns_token) {
            return response()->json(['error' => ['message' => 'هذا الجهاز لم يسجّل للإشعارات بعد. اسمح بالإشعارات من إعدادات الآيفون.', 'code' => 'no_token']], 422);
        }
        $n = $this->apns->send([$row], '🔔 إشعار تجريبي', 'هكذا تصلك إشعارات المتجر على الآيفون حتى لو كان التطبيق مغلقاً.', ['type' => 'test']);

        return $n ? response()->json(['message' => 'تم إرسال إشعار تجريبي إلى هذا الجهاز.'])
            : response()->json(['error' => ['message' => 'تعذّر الإرسال. تأكد من Key ID و Team ID ومعرّف التطبيق (Bundle ID) وبيئة APNs.']], 422);
    }

    /** GET /api/mobile/apns — إعداد مفتاح APNs (المالك) */
    public function apnsShow(): JsonResponse
    {
        return response()->json($this->apnsPublic());
    }

    /** PUT /api/mobile/apns {enabled, key_id, team_id, bundle_id, key?} */
    public function apnsUpdate(Request $request): JsonResponse
    {
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'key_id' => ['nullable', 'string', 'regex:/^[A-Z0-9]{10}$/'],
            'team_id' => ['nullable', 'string', 'regex:/^[A-Z0-9]{10}$/'],
            'bundle_id' => ['required', 'string', 'max:150', 'regex:/^[A-Za-z0-9.-]+$/'],
            'key' => ['nullable', 'string', 'max:5000'],
        ], [
            'key_id.regex' => 'Key ID من 10 أحرف إنجليزية كبيرة وأرقام.',
            'team_id.regex' => 'Team ID من 10 أحرف إنجليزية كبيرة وأرقام.',
            'bundle_id.*' => 'معرّف التطبيق (Bundle ID) غير صحيح.',
        ]);
        $new = ['enabled' => $d['enabled'], 'key_id' => (string) ($d['key_id'] ?? ''), 'team_id' => (string) ($d['team_id'] ?? ''), 'bundle_id' => $d['bundle_id']];
        if (! empty($d['key'])) {
            $pem = trim($d['key']);
            if ($err = Apns::invalidKey($pem)) {
                throw ValidationException::withMessages(['key' => $err]);
            }
            $new['key'] = Crypt::encryptString($pem);
        }
        $this->settings->set('apns', $new);
        Cache::forget('apns.jwt.'.md5($new['key_id'].$new['team_id']));
        if ($d['enabled'] && ! $this->apns->ready()) {
            throw ValidationException::withMessages(['key' => 'أكمل Key ID و Team ID وارفع ملف المفتاح .p8 لتفعيل الإشعارات.']);
        }
        $this->audit($request, 'apns.update', ['enabled' => $d['enabled']]);

        return response()->json($this->apnsPublic() + ['message' => 'تم حفظ إعدادات إشعارات الآيفون.']);
    }

    /** POST /api/mobile/products/{id}/stock {mode: add|subtract|set, qty, low_stock_threshold?} — إضافة كميات للمخزون */
    public function stock(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'mode' => ['required', Rule::in(['add', 'subtract', 'set'])],
            'qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], ['qty.*' => 'اكتب كمية صحيحة.', 'mode.*' => 'إجراء غير صحيح.']);
        \App\Services\ProductOptions::refuse($id, 'qty');
        [$before, $after, $name] = DB::transaction(function () use ($id, $d) {
            $v = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.product_id', $id)
                ->orderBy('v.id')->lockForUpdate()->first(['v.id', 'v.stock_qty', 'p.name_ar']) ?? abort(404, 'المنتج غير موجود.');
            $after = match ($d['mode']) {
                'add' => $v->stock_qty + $d['qty'],
                'subtract' => $v->stock_qty - $d['qty'],
                default => $d['qty'],
            };
            if ($after < 0) {
                throw ValidationException::withMessages(['qty' => "لا يمكن أن يصبح المخزون سالباً (المتوفر {$v->stock_qty})."]);
            }
            $upd = ['stock_qty' => External::is($id) ? External::qty($after) : min($after, 1000000), 'updated_at' => now()];
            if (isset($d['low_stock_threshold'])) {
                $upd['low_stock_threshold'] = $d['low_stock_threshold'];
            }
            DB::table('product_variants')->where('id', $v->id)->update($upd);
            External::setAvailable($id, $upd['stock_qty']);
            DB::table('products')->where('id', $id)->update(['updated_at' => now()]);
            \App\Services\Systempos\Inventory::log((int) $v->id, (int) $upd['stock_qty'] - (int) $v->stock_qty, 'app');

            return [(int) $v->stock_qty, (int) $upd['stock_qty'], $v->name_ar];
        });
        if ($before === 0 && $after > 0) {
            StockAlerts::later([$id]);   // «أعلمني عند التوفر»
        }
        Cache::forget(\App\Http\Controllers\Admin\HomeSectionController::CACHE_KEY);
        Cache::forget(\App\Http\Controllers\StoreSearchController::CACHE_KEY);
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => 'product.stock', 'entity' => 'product', 'entity_id' => $id,
            'details' => json_encode(['mode' => $d['mode'], 'qty' => $d['qty'], 'before' => $before, 'after' => $after, 'app' => true]),
            'ip' => $request->ip(), 'created_at' => now(),
        ]);

        return response()->json(['stock' => $after, 'before' => $before, 'message' => External::is($id) ? "«{$name}» منتج خارجي: ".($after > 0 ? 'متوفر للبيع.' : 'متوقف عن البيع.')
            : "تم تحديث مخزون «{$name}»: {$before} ← {$after}."]);
    }

    /** PUT /api/mobile/store-status {site_enabled, site_message?, purchase_enabled, purchase_message?} — فتح وإغلاق المتجر ووضع الصيانة */
    public function storeStatus(Request $request): JsonResponse
    {
        $d = $request->validate([
            'site_enabled' => ['required', 'boolean'],
            'site_message' => ['nullable', 'string', 'max:300'],
            'purchase_enabled' => ['required', 'boolean'],
            'purchase_message' => ['nullable', 'string', 'max:300'],
        ], ['*.max' => 'الرسالة طويلة جداً (300 حرف كحد أقصى).']);
        $before = $this->settings->get('store_status');
        $status = $this->settings->set('store_status', [
            'site_enabled' => $d['site_enabled'],
            'site_message' => trim((string) ($d['site_message'] ?? '')) ?: ($before['site_message'] ?: Settings::DEFAULTS['store_status']['site_message']),
            'purchase_enabled' => $d['purchase_enabled'],
            'purchase_message' => trim((string) ($d['purchase_message'] ?? '')) ?: ($before['purchase_message'] ?: Settings::DEFAULTS['store_status']['purchase_message']),
        ]);
        Site::flush();
        $this->audit($request, 'store_status.update', ['before' => $before, 'after' => $status]);

        return response()->json(['store_status' => $status, 'message' => ! $status['site_enabled'] ? 'المتجر مغلق الآن للزوار (وضع الصيانة).'
            : (! $status['purchase_enabled'] ? 'المتجر مفتوح للتصفح والشراء متوقف.' : 'المتجر مفتوح للزوار والشراء.')]);
    }

    private function counters(): array
    {
        return [
            'counts' => [
                'new_orders' => DB::table('orders')->where('status', 'new')->count(),
                'processing_orders' => DB::table('orders')->where('status', 'processing')->count(),
                'pending_reviews' => Reviews::pendingCount(),
                'low_stock' => External::ownVariants(DB::table('product_variants'))->where('is_active', true)->where('stock_qty', '>', 0)->whereColumn('stock_qty', '<=', 'low_stock_threshold')->count(),
                'out_of_stock' => External::ownVariants(DB::table('product_variants'))->where('is_active', true)->where('stock_qty', 0)->count(),
                'products' => DB::table('products')->count(),
                'customers' => DB::table('customers')->count(),
            ],
        ];
    }

    private function today(): array
    {
        $from = now('Asia/Kuwait')->startOfDay()->utc();
        $r = External::joinOrders(DB::table('orders as o'))->where('o.created_at', '>=', $from)->whereNotIn('o.status', \App\Services\OrderStock::INACTIVE)
            ->selectRaw('COALESCE(SUM('.External::orderCounts().'),0) as n, COALESCE(SUM(o.total - '.External::orderAmount().'),0) as t')->first();

        return ['orders' => (int) $r->n, 'sales' => round((float) $r->t, 3)];
    }

    private function apnsPublic(): array
    {
        $c = $this->apns->cfg();

        return ['enabled' => $c['enabled'], 'key_id' => $c['key_id'], 'team_id' => $c['team_id'], 'bundle_id' => $c['bundle_id'],
            'has_key' => (bool) $c['key'], 'from_env' => $c['from_env'], 'ready' => $this->apns->ready(),
            'devices' => DB::table('admin_app_sessions')->whereNotNull('apns_token')->where('expires_at', '>', now())->count()];
    }

    private function audit(Request $request, string $action, array $details): void
    {
        DB::table('audit_log')->insert([
            'admin_id' => $request->user('admin')->id, 'action' => $action, 'entity' => 'settings', 'entity_id' => null,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
