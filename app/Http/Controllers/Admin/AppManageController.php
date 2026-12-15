<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Settings;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * لوحة التحكم ← إشعارات التطبيق: إعدادات التطبيق (التحديث الإجباري، الصيانة، النافذة الإعلانية) والإحصاءات
 */
class AppManageController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** GET admin/app-manage */
    public function show(): JsonResponse
    {
        $p = $this->settings->get('app_popup');

        return response()->json([
            'control' => $this->settings->get('app_control'),
            'popup' => $p + ['image_url' => $p['image'] ? url('/'.ltrim($p['image'], '/')) : null],
            'store_links' => ['android_url' => $this->settings->get('footer')['android_url'] ?? '', 'ios_url' => $this->settings->get('footer')['ios_url'] ?? ''],
        ]);
    }

    /** PUT admin/app-manage/card-style {card_style: 0–12} — شكل بطاقة المنتج في التطبيق (يُحفظ فوراً) */
    public function cardStyle(Request $request): JsonResponse
    {
        $d = $request->validate(['card_style' => ['required', 'integer', 'between:0,12']], ['card_style.*' => 'اختر شكلاً من القائمة.']);

        return response()->json(['control' => $this->settings->set('app_control', ['card_style' => (int) $d['card_style']]), 'message' => 'تم تغيير شكل البطاقات في التطبيق.']);
    }

    /** PUT admin/app-manage/font-style {font_style: 0–2} — خط التطبيق (يُحفظ فوراً، من الإصدار 0.11.23) */
    public function fontStyle(Request $request): JsonResponse
    {
        $d = $request->validate(['font_style' => ['required', 'integer', 'between:0,2']], ['font_style.*' => 'اختر خطاً من القائمة.']);

        return response()->json(['control' => $this->settings->set('app_control', ['font_style' => (int) $d['font_style']]), 'message' => 'تم تغيير خط التطبيق.']);
    }

    /** PUT admin/app-manage/look {nav_style?: 0–6, cats_style?: 0–6} — شكل الشريط السفلي وصفحة الأقسام في التطبيق (يُحفظ فوراً، من الإصدار 0.11.24) */
    public function look(Request $request): JsonResponse
    {
        $d = $request->validate([
            'nav_style' => ['required_without:cats_style', 'integer', 'between:0,6'],
            'cats_style' => ['required_without:nav_style', 'integer', 'between:0,6'],
        ], ['*.between' => 'اختر شكلاً من القائمة.', '*.integer' => 'اختر شكلاً من القائمة.', '*.required_without' => 'اختر شكلاً من القائمة.']);
        $set = array_map('intval', array_intersect_key($d, array_flip(['nav_style', 'cats_style'])));
        $msg = isset($set['nav_style']) ? 'تم تغيير شكل الشريط السفلي في التطبيق.' : 'تم تغيير شكل صفحة الأقسام في التطبيق.';

        return response()->json(['control' => $this->settings->set('app_control', $set), 'message' => $msg]);
    }

    /** PUT admin/app-manage/control */
    public function control(Request $request): JsonResponse
    {
        $ver = ['nullable', 'string', 'max:20', 'regex:/^\d+(\.\d+){0,2}$/'];
        $d = $request->validate([
            'min_version' => $ver, 'latest_version' => $ver,
            'update_message' => ['required', 'string', 'max:300'],
            'maintenance' => ['required', 'boolean'],
            'maintenance_message' => ['required', 'string', 'max:300'],
        ], [
            'min_version.regex' => 'اكتب الإصدار بالأرقام مثل 0.11.0', 'latest_version.regex' => 'اكتب الإصدار بالأرقام مثل 0.11.0',
            'update_message.*' => 'اكتب رسالة التحديث.', 'maintenance_message.*' => 'اكتب رسالة الصيانة.',
        ]);
        $d['min_version'] = (string) ($d['min_version'] ?? '');
        $d['latest_version'] = (string) ($d['latest_version'] ?? '');

        return response()->json(['control' => $this->settings->set('app_control', $d), 'message' => 'تم حفظ إعدادات التطبيق.']);
    }

    /** PUT admin/app-manage/popup */
    public function popup(Request $request): JsonResponse
    {
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'image' => ['nullable', 'string', 'max:500', 'regex:#^(uploads/|images/|https?://)#'],
            'link' => ['nullable', 'string', 'max:500'],
            'button' => ['nullable', 'string', 'max:40'],
            'frequency' => ['required', Rule::in(['once', 'daily', 'always'])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ], ['image.regex' => 'اختر الصورة من مكتبة الوسائط.', 'frequency.*' => 'اختر عدد مرات الظهور.']);
        if ($d['enabled'] && empty($d['image'])) {
            return response()->json(['error' => ['message' => 'اختر صورة الإعلان أولاً.', 'fields' => ['image' => 'اختر صورة.']]], 422);
        }
        // التواريخ من اللوحة بتوقيت الكويت ← UTC
        foreach (['starts_at', 'ends_at'] as $k) {
            $d[$k] = ! empty($d[$k]) ? Carbon::parse($d[$k], 'Asia/Kuwait')->utc()->toIso8601String() : null;
        }
        if ($d['starts_at'] && $d['ends_at'] && $d['ends_at'] <= $d['starts_at']) {
            return response()->json(['error' => ['message' => 'وقت الانتهاء يجب أن يكون بعد وقت البداية.', 'fields' => ['ends_at' => 'بعد البداية.']]], 422);
        }
        $old = $this->settings->get('app_popup');
        $changed = ($old['image'] ?? '') !== ($d['image'] ?? '') || ($old['link'] ?? '') !== ($d['link'] ?? '') || (! $old['enabled'] && $d['enabled']);
        $d['version'] = (int) ($old['version'] ?? 1) + ($changed ? 1 : 0);
        $d['image'] = (string) ($d['image'] ?? '');
        $d['link'] = trim((string) ($d['link'] ?? ''));
        $d['button'] = trim((string) ($d['button'] ?? '')) ?: 'تسوّق الآن';

        return response()->json(['popup' => $this->settings->set('app_popup', $d), 'message' => $d['enabled'] ? 'تم حفظ الإعلان، ويظهر عند فتح التطبيق.' : 'تم إيقاف الإعلان.']);
    }

    /** GET admin/app-manage/stats — إحصاءات تطبيق الجوال (آخر 30 يوماً) */
    public function stats(): JsonResponse
    {
        $now = now();
        $d30 = $now->copy()->subDays(30);
        $dev = DB::table('app_devices');
        $devices = [
            'total' => (clone $dev)->count(),
            'android' => (clone $dev)->where('platform', 'android')->count(),
            'ios' => (clone $dev)->where('platform', 'ios')->count(),
            'active_7' => (clone $dev)->where('last_seen_at', '>=', $now->copy()->subDays(7))->count(),
            'active_30' => (clone $dev)->where('last_seen_at', '>=', $d30)->count(),
            'new_30' => (clone $dev)->where('created_at', '>=', $d30)->count(),
            'logged_in' => (clone $dev)->whereNotNull('customer_id')->count(),
        ];
        $versions = DB::table('app_devices')->where('last_seen_at', '>=', $d30)->selectRaw("COALESCE(app_version, '?') v, platform, COUNT(*) n")
            ->groupBy('v', 'platform')->orderByDesc('n')->limit(12)->get();

        $orders = ['app' => ['count' => 0, 'total' => 0.0], 'web' => ['count' => 0, 'total' => 0.0]];
        $hasSource = \App\Support\Has::column('orders', 'source');
        if ($hasSource) {
            $rows = DB::table('orders')->where('created_at', '>=', $d30)->whereNotIn('status', ['cancelled', 'refunded'])
                ->selectRaw("CASE WHEN source IN ('android','ios') THEN 'app' ELSE 'web' END s, COUNT(*) n, SUM(total) t")->groupBy('s')->get();
            foreach ($rows as $r) {
                $orders[$r->s] = ['count' => (int) $r->n, 'total' => round((float) $r->t, 3)];
            }
        }

        // تذكير السلة: كم أُرسل، وكم جهاز طلب خلال 3 أيام بعد التذكير
        $cart = ['sent' => 0, 'recovered' => 0, 'recovered_total' => 0.0];
        if (\App\Support\Has::column('app_devices', 'cart_reminded_at')) {
            $cart['sent'] = DB::table('app_devices')->where('cart_reminded_at', '>=', $d30)->count();
            if ($hasSource) {
                $rec = DB::table('orders as o')->join('app_devices as d', 'd.id', '=', 'o.app_device_id')
                    ->where('o.created_at', '>=', $d30)->whereNotIn('o.status', ['cancelled', 'refunded'])
                    ->whereNotNull('d.cart_reminded_at')->whereColumn('o.created_at', '>=', 'd.cart_reminded_at')
                    ->whereRaw('o.created_at <= DATE_ADD(d.cart_reminded_at, INTERVAL 3 DAY)')
                    ->selectRaw('COUNT(DISTINCT o.id) n, SUM(o.total) t')->first();
                $cart['recovered'] = (int) ($rec->n ?? 0);
                $cart['recovered_total'] = round((float) ($rec->t ?? 0), 3);
            }
        }

        $favorites = \App\Support\Has::table('app_favorites') ? DB::table('app_favorites as f')->join('products as p', 'p.id', '=', 'f.product_id')
            ->selectRaw('p.id, p.name_ar name, p.slug, COUNT(*) n')->groupBy('p.id', 'p.name_ar', 'p.slug')->orderByDesc('n')->limit(10)->get() : collect();
        $searches = DB::table('activity_logs')->where('type', 'search')->where('created_at', '>=', $d30)->whereNotNull('label')
            ->selectRaw('LOWER(label) q, COUNT(*) n')->groupBy('q')->orderByDesc('n')->limit(10)->get();
        $empty = DB::table('activity_logs')->where('type', 'search')->where('created_at', '>=', $d30)->whereNotNull('label')
            ->where('meta', 'like', '%"results":0%')->selectRaw('LOWER(label) q, COUNT(*) n')->groupBy('q')->orderByDesc('n')->limit(10)->get();
        $alerts = \App\Support\Has::table('app_stock_alerts') ? DB::table('app_stock_alerts as a')->join('products as p', 'p.id', '=', 'a.product_id')
            ->selectRaw('p.id, p.name_ar name, p.slug, COUNT(*) n')->groupBy('p.id', 'p.name_ar', 'p.slug')->orderByDesc('n')->limit(10)->get() : collect();

        return response()->json(compact('devices', 'versions', 'orders', 'cart', 'favorites', 'searches', 'empty', 'alerts'));
    }
}
