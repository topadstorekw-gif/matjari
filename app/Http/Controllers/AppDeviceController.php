<?php

namespace App\Http\Controllers;

use App\Services\AppInbox;
use App\Services\AppPush;
use App\Services\CustomerDevices;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * تطبيق الجوال:
 * GET  /api/app/config    إعدادات Firebase للتطبيق (يقرأها عند كل فتح)
 * POST /api/app/devices   تسجيل جهاز للإشعارات (ويربطه بالعميل إن كان مسجّلاً دخوله)
 * POST /api/app/cart      ملخص سلة الجهاز (لتذكير السلة المتروكة)
 * POST /api/app/stock-alert  «أعلمني عند التوفر» بإشعار على الجوال
 * POST /api/app/inbox   صفحة الإشعارات، و/api/app/inbox/read تجعلها مقروءة
 */
class AppDeviceController extends Controller
{
    public function config(AppPush $push): JsonResponse
    {
        $push->runDueLater();

        return response()->json(['push' => $push->clientConfig()])->header('Cache-Control', 'no-store');
    }

    public function register(Request $request, AppPush $push): JsonResponse
    {
        $d = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255', 'regex:/^[A-Za-z0-9_:\-.]+$/'],
            'platform' => ['required', 'in:android,ios'],
            'app_version' => ['nullable', 'string', 'max:20'],
            'old' => ['nullable', 'string', 'min:20', 'max:255'],   // رمز الجهاز السابق (1.0.22)
        ]);
        if (! \App\Support\Has::table('app_devices')) {
            return response()->json(['ok' => false]);
        }
        if (! empty($d['old'])) {
            try {
                AppInbox::moveDevice($d['old'], $d['token']);
                // نفس الجوال برمز جديد: الرمز القديم لا يأخذ مكان جهاز ثانٍ
                if ($d['old'] !== $d['token']) {
                    DB::table('app_devices')->where('token', $d['old'])->update(['customer_id' => null]);
                }
            } catch (\Throwable $e) {
                report($e);   // التسجيل نفسه أهم
            }
        }
        $c = Auth::guard('customer')->user();
        $linked = $c && $c->status === 'active' ? (int) $c->id : null;
        DB::table('app_devices')->upsert([[
            'token' => $d['token'], 'platform' => $d['platform'],
            'customer_id' => $linked,
            'app_version' => $d['app_version'] ?? null, 'last_seen_at' => now(), 'created_at' => now(),
        ]], ['token'], ['platform', 'customer_id', 'app_version', 'last_seen_at']);
        if ($linked) {
            CustomerDevices::pushLinked($request, $linked, $d['token']);
        }
        $push->runDueLater();

        // customer: من ربط المتجر هذا الجهاز به، حتى يتأكد التطبيق أنه نفس العميل الظاهر فيه
        return response()->json(['ok' => true, 'customer' => $linked]);
    }

    public function cart(Request $request): JsonResponse
    {
        $d = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'count' => ['required', 'integer', 'min:0', 'max:999'],
            'total' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'names' => ['nullable', 'array', 'max:20'],
            'names.*' => ['string', 'max:200'],
        ]);
        if (! \App\Support\Has::column('app_devices', 'cart_count')) {
            return response()->json(['ok' => false]);
        }
        $names = collect($d['names'] ?? [])->map(fn ($n) => trim(mb_substr($n, 0, 40)))->filter()->take(2)->implode('، ');
        if (count($d['names'] ?? []) > 2) {
            $names .= '…';
        }
        $updated = DB::table('app_devices')->where('token', $d['token'])->update($d['count'] > 0
            ? ['cart_count' => $d['count'], 'cart_total' => $d['total'] ?? null, 'cart_names' => mb_substr($names, 0, 300), 'cart_updated_at' => now()]
            : ['cart_count' => 0, 'cart_total' => null, 'cart_names' => null, 'cart_updated_at' => null]);

        return response()->json(['ok' => $updated > 0]);
    }

    public function stockAlert(Request $request, Settings $settings): JsonResponse
    {
        $d = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'product_id' => ['required', 'integer'],
        ]);
        if (empty($settings->get('features')['back_in_stock']) || ! \App\Support\Has::table('app_stock_alerts') || empty($settings->get('app_push')['stock_push'])) {
            return response()->json(['error' => ['message' => 'التنبيه على الجوال غير متاح حالياً.', 'code' => 'unavailable']], 403);
        }
        $device = DB::table('app_devices')->where('token', $d['token'])->value('id');
        if (! $device) {
            return response()->json(['error' => ['message' => 'فعّل الإشعارات في التطبيق أولاً.', 'code' => 'no_device']], 422);
        }
        $p = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
            ->where('p.id', $d['product_id'])->where('p.is_visible', true)->first(['p.id', 'p.name_ar', 'v.stock_qty']) ?? abort(404, 'المنتج غير موجود.');
        if ($p->stock_qty > 0) {
            return response()->json(['message' => 'المنتج متوفر الآن! تستطيع طلبه مباشرة.', 'available' => true]);
        }
        DB::table('app_stock_alerts')->insertOrIgnore(['device_id' => $device, 'product_id' => $p->id, 'created_at' => now()]);
        \App\Services\Activity::log('stock_alert', $p->name_ar, 'product', $p->id);

        return response()->json(['message' => 'تم! سيصلك إشعار على جوالك أول ما يتوفر المنتج.']);
    }

    /**
     * POST /api/app/favorites {token, ids: [product_id, ...]} — مفضلة الجهاز كاملة (تنبيه نزول السعر + الإحصاءات)
     * السعر الحالي يُحفظ عند الإضافة، والتنبيه يُرسل إذا نزل عنه
     */
    public function favorites(Request $request): JsonResponse
    {
        $d = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'ids' => ['present', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);
        if (! \App\Support\Has::table('app_favorites')) {
            return response()->json(['ok' => false]);
        }
        $device = DB::table('app_devices')->where('token', $d['token'])->value('id');
        if (! $device) {
            return response()->json(['error' => ['message' => 'الجهاز غير مسجّل.', 'code' => 'no_device']], 422);
        }
        $ids = array_values(array_unique(array_map('intval', $d['ids'])));
        DB::table('app_favorites')->where('device_id', $device)->when($ids, fn ($q) => $q->whereNotIn('product_id', $ids))->delete();
        if ($ids) {
            $have = DB::table('app_favorites')->where('device_id', $device)->pluck('product_id')->all();
            $new = array_diff($ids, $have);
            if ($new) {
                $prices = DB::table('products as p')
                    ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw(\App\Services\ProductOptions::pick()))
                    ->whereIn('p.id', $new)->selectRaw('p.id, '.\App\Services\ProductOptions::lowest().' as price')->pluck('price', 'id');
                DB::table('app_favorites')->insertOrIgnore(collect($new)->filter(fn ($id) => isset($prices[$id]))
                    ->map(fn ($id) => ['device_id' => $device, 'product_id' => $id, 'price_seen' => $prices[$id], 'created_at' => now()])->values()->all());
            }
        }

        return response()->json(['ok' => true, 'count' => count($ids)]);
    }

    /** صاحب الطلب: الجهاز من رمزه، والعميل من جلسته */
    private function reader(Request $request): array
    {
        $token = $request->validate(['token' => ['nullable', 'string', 'max:255']])['token'] ?? null;
        $c = Auth::guard('customer')->user();

        return [$token ? DB::table('app_devices')->where('token', $token)->first(['id', 'platform', 'created_at']) : null,
            $c && $c->status === 'active' ? (int) $c->id : null];
    }

    /** POST /api/app/inbox {token?} — إشعارات هذا العميل/الجهاز، الأحدث أولاً (POST حتى لا يظهر الرمز في الروابط) */
    public function inbox(Request $request): JsonResponse
    {
        return $this->inboxJson($this->reader($request));
    }

    /** POST /api/app/inbox/read {token?, ids?: ["i12","n5"], all?: true} */
    public function inboxRead(Request $request): JsonResponse
    {
        $who = $this->reader($request);
        $d = $request->validate([
            'all' => ['nullable', 'boolean'],
            'ids' => ['required_without:all', 'array', 'max:100'],
            'ids.*' => ['string', 'regex:/^[in][0-9]{1,18}$/'],
        ]);
        if (AppInbox::ready()) {
            AppInbox::markRead($who[0], $who[1], ! empty($d['all']) ? null : ($d['ids'] ?? []));
        }

        return $this->inboxJson($who);
    }

    private function inboxJson(array $who): JsonResponse
    {
        $items = AppInbox::ready() ? AppInbox::items(...$who) : collect();

        return response()->json(['items' => $items, 'unread' => $items->where('read', false)->count()])->header('Cache-Control', 'no-store');
    }

    /** POST /api/app/errors {platform, version?, model?, os?, message, stack?, fatal?} — تقرير عطل من التطبيق (بدون بيانات العميل) */
    public function error(Request $request): JsonResponse
    {
        $d = $request->validate([
            'platform' => ['required', 'in:android,ios'],
            'version' => ['nullable', 'string', 'max:20'],
            'model' => ['nullable', 'string', 'max:60'],
            'os' => ['nullable', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:2000'],
            'stack' => ['nullable', 'string', 'max:20000'],
            'fatal' => ['nullable', 'boolean'],
        ]);
        \App\Services\AppErrors::record($d);

        return response()->json(['ok' => true]);
    }
}
