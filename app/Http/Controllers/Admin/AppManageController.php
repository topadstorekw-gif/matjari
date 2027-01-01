<?php

namespace App\Http\Controllers\Admin;

use App\Services\External;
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
            'week' => \App\Services\ProductWeek::admin(),
            'stories' => \App\Services\AppStories::admin(),
            'categories' => DB::table('categories')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'parent_id', 'is_active', 'image_url']),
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

    /** PUT admin/app-manage/look {nav_style?: 0–7, cats_style?: 0–6, bar_style?: 0–3, suggest_style?: 0–3, product_style?: 0–3, brand_style?: 0–4, brand_style_web?: 0–4 (المتجر), auth_style?: Settings::AUTH_STYLES, account_style?: Settings::ACCOUNT_STYLES, card_gallery?: bool} — شكل الشريط السفلي وصفحة الأقسام (0.11.24)
     *  وشريط البحث والتصفية في صفحات الأقسام (0.11.57) واقتراحات البحث (0.11.60) وصفحة المنتج (1.0.8) وبطاقة العلامة (1.0.20) وصفحة تسجيل الدخول (1.0.28) وصفحة «حسابي» (1.0.29) في التطبيق — يُحفظ فوراً */
    public function look(Request $request): JsonResponse
    {
        $d = $request->validate([
            'nav_style' => ['required_without_all:cats_style,bar_style,suggest_style,card_gallery,product_style,brand_style,brand_style_web,auth_style,account_style', 'integer', 'between:0,7'],
            'cats_style' => ['required_without_all:nav_style,bar_style,suggest_style,card_gallery,product_style,brand_style,brand_style_web,auth_style,account_style', 'integer', 'between:0,6'],
            'bar_style' => ['required_without_all:nav_style,cats_style,suggest_style,card_gallery,product_style,brand_style,brand_style_web,auth_style,account_style', 'integer', 'between:0,3'],
            'suggest_style' => ['required_without_all:nav_style,cats_style,bar_style,card_gallery,product_style,brand_style,brand_style_web,auth_style,account_style', 'integer', 'between:0,3'],
            'product_style' => ['required_without_all:nav_style,cats_style,bar_style,suggest_style,card_gallery,brand_style,brand_style_web,auth_style,account_style', 'integer', 'between:0,3'],
            'brand_style' => ['required_without_all:nav_style,cats_style,bar_style,suggest_style,product_style,card_gallery,brand_style_web,auth_style,account_style', 'integer', 'between:0,4'],
            'brand_style_web' => ['required_without_all:nav_style,cats_style,bar_style,suggest_style,product_style,brand_style,card_gallery,auth_style,account_style', 'integer', 'between:0,4'],
            'auth_style' => ['required_without_all:nav_style,cats_style,bar_style,suggest_style,product_style,brand_style,brand_style_web,card_gallery,account_style', 'integer', Rule::in(Settings::AUTH_STYLES)],
            'account_style' => ['required_without_all:nav_style,cats_style,bar_style,suggest_style,product_style,brand_style,brand_style_web,auth_style,card_gallery', 'integer', Rule::in(Settings::ACCOUNT_STYLES)],
            'card_gallery' => ['required_without_all:nav_style,cats_style,bar_style,suggest_style,product_style,brand_style,brand_style_web,auth_style,account_style', 'boolean'],
        ], ['account_style.in' => 'اختر شكلاً من القائمة.', 'auth_style.in' => 'اختر شكلاً من القائمة.', '*.between' => 'اختر شكلاً من القائمة.', '*.integer' => 'اختر شكلاً من القائمة.', '*.required_without_all' => 'اختر شكلاً من القائمة.', '*.boolean' => 'قيمة غير صحيحة.']);
        $set = array_map('intval', array_intersect_key($d, array_flip(['nav_style', 'cats_style', 'bar_style', 'suggest_style', 'product_style', 'brand_style', 'brand_style_web', 'auth_style', 'account_style'])));
        if (array_key_exists('card_gallery', $d)) {
            $set['card_gallery'] = (bool) $d['card_gallery'];
        }
        // المتجر لم يُختر له شكل بعد: يثبت على شكله الظاهر حتى لا يتغير مع التطبيق
        if (isset($set['brand_style']) && ! isset($set['brand_style_web']) && ($this->settings->get('app_control')['brand_style_web'] ?? null) === null) {
            $set['brand_style_web'] = $this->settings->storeBrandStyle();
        }
        $msg = match (true) {
            isset($set['card_gallery']) => $set['card_gallery'] ? 'تم تشغيل تقليب صور المنتج داخل البطاقة.' : 'تم إيقاف تقليب صور المنتج داخل البطاقة.',
            isset($set['account_style']) => 'تم تغيير شكل صفحة «حسابي» في التطبيق.',
            isset($set['auth_style']) => 'تم تغيير شكل صفحة تسجيل الدخول في التطبيق.',
            isset($set['nav_style']) => 'تم تغيير شكل الشريط السفلي في التطبيق.',
            isset($set['bar_style']) => 'تم تغيير شكل البحث والتصفية في صفحات الأقسام.',
            isset($set['suggest_style']) => 'تم تغيير شكل اقتراحات البحث في التطبيق.',
            isset($set['product_style']) => 'تم تغيير شكل صفحة المنتج في التطبيق.',
            isset($set['brand_style']) => 'تم تغيير شكل بطاقة العلامة في التطبيق.',
            isset($set['brand_style_web']) => 'تم تغيير شكل بطاقة العلامة في المتجر.',
            default => 'تم تغيير شكل صفحة الأقسام في التطبيق.',
        };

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

    /** PUT admin/app-manage/week {enabled, product_id, title, note?, ends_at?, timer?} — «منتج الأسبوع» في رئيسية التطبيق */
    public function week(Request $request): JsonResponse
    {
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'product_ids' => ['nullable', 'array', 'max:'.\App\Services\ProductWeek::MAX],
            'product_ids.*' => ['integer', 'distinct', 'exists:products,id'],
            'title' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:120'],
            'ends_at' => ['nullable', 'date'],
            'timer' => ['sometimes', 'boolean'],
            'auto' => ['sometimes', 'boolean'],   // بدونهما يبقى السابق
            'seconds' => ['sometimes', 'integer', 'between:'.implode(',', \App\Services\ProductWeek::SECONDS)],
            'style' => ['nullable', \Illuminate\Validation\Rule::in(\App\Services\ProductWeek::STYLES)],   // بدونه يبقى الشكل السابق
        ], ['style.*' => 'شكل البطاقة غير معروف.', 'seconds.*' => 'اكتب عدد الثواني من '.implode(' إلى ', \App\Services\ProductWeek::SECONDS).'.', 'product_id.*' => 'اختر المنتج.', 'product_ids.max' => 'حتى '.\App\Services\ProductWeek::MAX.' منتجات.', 'product_ids.*' => 'اختر المنتجات.', 'title.max' => 'العنوان طويل (40 حرفاً على الأكثر).', 'note.max' => 'السطر طويل (120 حرفاً على الأكثر).', 'ends_at.*' => 'تاريخ النهاية غير صحيح.']);
        // product_ids (أكثر من منتج، بالترتيب) أو product_id القديم
        $ids = array_key_exists('product_ids', $d) && $d['product_ids'] !== null
            ? array_values(array_unique(array_map('intval', $d['product_ids'])))
            : (! empty($d['product_id']) ? [(int) $d['product_id']] : []);
        if ($d['enabled'] && ! $ids) {
            return response()->json(['error' => ['message' => 'اختر المنتج أولاً.', 'fields' => ['product_id' => 'اختر المنتج.']]], 422);
        }
        // من اللوحة بتوقيت الكويت ← UTC؛ بدون تاريخ = بعد 7 أيام (آخر اليوم)
        $ends = ! empty($d['ends_at']) ? Carbon::parse($d['ends_at'], 'Asia/Kuwait') : Carbon::now('Asia/Kuwait')->addDays(7)->endOfDay();
        // عدّاد الوقت: بدون الحقل يبقى السابق؛ موقّف = لا نهاية فلا يُفحص الوقت
        $timer = array_key_exists('timer', $d) ? (bool) $d['timer'] : ((\App\Services\ProductWeek::cfg()['timer'] ?? true) !== false);
        if ($d['enabled'] && $timer && $ends->isPast()) {
            return response()->json(['error' => ['message' => 'وقت النهاية مضى، اختر وقتاً قادماً.', 'fields' => ['ends_at' => 'وقت قادم.']]], 422);
        }
        if ($d['enabled']) {
            foreach ($ids as $id) {
                if (! \App\Services\ProductWeek::product($id)) {
                    $name = (string) DB::table('products')->where('id', $id)->value('name_ar');

                    return response()->json(['error' => ['message' => "«{$name}» مخفي في المتجر، أظهره أولاً أو احذفه من القائمة.", 'fields' => ['product_id' => 'منتج مخفي.']]], 422);
                }
            }
        }
        $this->settings->set('app_week', [
            'enabled' => (bool) $d['enabled'], 'product_id' => $ids[0] ?? null, 'product_ids' => $ids,
            'title' => trim((string) ($d['title'] ?? '')) ?: 'منتج الأسبوع', 'note' => trim((string) ($d['note'] ?? '')),
            'ends_at' => $ends->utc()->toIso8601String(), 'timer' => $timer,
            'style' => $d['style'] ?? \App\Services\ProductWeek::style(),
        ] + (isset($d['auto']) ? ['auto' => (bool) $d['auto']] : []) + (isset($d['seconds']) ? ['seconds' => (int) $d['seconds']] : []));

        return response()->json(['week' => \App\Services\ProductWeek::admin(), 'message' => $d['enabled'] ? 'تم الحفظ، ويظهر في رئيسية التطبيق والمتجر خلال دقائق.' : 'تم إيقاف «منتج الأسبوع».']);
    }

    /** PUT admin/app-manage/stories {enabled, web?, seconds, items[]} — «ستوري المنتجات» في رئيسية التطبيق (enabled) والمتجر (web؛ بدونه يبقى كما هو).
     *  items بالترتيب: {type: product, id} أو {type: image, id?, image, title, link_type: category|url, link_id?, link_url?}
     *  أو {type: category, category_id, count, sort: new|old|best|random, title?} = دائرة واحدة فيها منتجات القسم (title فاضي = اسم القسم). (product_ids وحدها = لوحة مفتوحة من قبل التحديث) */
    public function stories(Request $request): JsonResponse
    {
        $max = \App\Services\AppStories::MAX;
        if (! $request->has('items') && is_array($request->input('product_ids'))) {
            $request->merge(['items' => array_map(fn ($id) => ['type' => 'product', 'id' => $id], $request->input('product_ids'))]);
        }
        $d = $request->validate([
            'enabled' => ['required', 'boolean'],
            'web' => ['sometimes', 'boolean'],
            'seconds' => ['required', 'integer', 'between:'.implode(',', \App\Services\AppStories::SECONDS)],
            'items' => ['present', 'array', 'max:'.$max],
            'items.*.type' => ['required', Rule::in(['product', 'image', 'category'])],
            'items.*.id' => ['nullable', 'max:20'],
            'items.*.image' => ['nullable', 'string', 'max:300'],
            'items.*.title' => ['nullable', 'string', 'max:40'],
            'items.*.short' => ['nullable', 'string', 'max:20'],
            'items.*.link_type' => ['nullable', Rule::in(['category', 'url'])],
            'items.*.link_id' => ['nullable', 'integer'],
            'items.*.link_url' => ['nullable', 'string', 'max:500'],
            'items.*.category_id' => ['exclude_unless:items.*.type,category', 'required', 'integer'],
            'items.*.count' => ['exclude_unless:items.*.type,category', 'required', 'integer', "between:1,$max"],
            'items.*.sort' => ['exclude_unless:items.*.type,category', 'required', Rule::in(\App\Services\AppStories::SORTS)],
        ], [
            'items.max' => "أكثر عدد في الستوري $max.", 'items.*.title.max' => 'الاسم تحت الدائرة طويل (40 حرفاً كحد أقصى).', 'items.*.count.*' => "عدد منتجات القسم من 1 إلى $max.", 'items.*.short.max' => 'الاسم القصير طويل (20 حرفاً كحد أقصى).', 'items.*' => 'أحد عناصر الستوري غير صحيح، حدّث الصفحة.',
            'seconds.*' => 'اكتب عدد الثواني من '.implode(' إلى ', \App\Services\AppStories::SECONDS).'.',
        ]);
        $fail = fn (string $m) => response()->json(['error' => ['message' => $m, 'fields' => ['items' => $m]]], 422);
        // لوحة مفتوحة من قبل التحديث لا ترسل web: يبقى المحفوظ
        $web = array_key_exists('web', $d) ? (bool) $d['web'] : $this->settings->get('app_stories')['web'];
        if (($d['enabled'] || $web) && ! $d['items']) {
            return $fail('أضف منتجاً أو صورة واحدة على الأقل.');
        }
        $all = \App\Services\AppStories::TOTAL;
        if (array_sum(array_map(fn ($i) => $i['type'] === 'category' ? (int) $i['count'] : 1, $d['items'])) > $all) {
            return $fail("مجموع الستوري مع منتجات الأقسام أكثر من $all منتج. قلّل العدد في أحد الأقسام.");
        }
        $items = $ids = $cats = [];
        foreach ($d['items'] as $i) {
            if ($i['type'] === 'category') {
                $cats[] = $id = (int) $i['category_id'];
                $items[] = ['type' => 'category', 'category_id' => $id, 'count' => (int) $i['count'], 'sort' => $i['sort']] + (($title = trim((string) ($i['title'] ?? ''))) !== '' ? ['title' => $title] : []);

                continue;
            }
            if ($i['type'] === 'product') {
                $ids[] = $id = (int) ($i['id'] ?? 0);
                $short = trim((string) ($i['short'] ?? ''));
                $items[] = ['type' => 'product', 'id' => $id] + ($short !== '' ? ['short' => $short] : []);

                continue;
            }
            $title = trim((string) ($i['title'] ?? ''));
            $image = ltrim((string) ($i['image'] ?? ''), '/');
            $url = trim((string) ($i['link_url'] ?? ''));
            // «topadstore.com/…» بدون https://
            if (preg_match('#^[\w-]+(\.[\w-]+)+([/?].*)?$#u', $url)) {
                $url = 'https://'.$url;
            }
            $cat = ($i['link_type'] ?? '') === 'category';
            $m = match (true) {
                $title === '' => 'اكتب اسم الصورة.',
                ! \App\Services\HomeSlider::validImage($image) => "اختر صورة «{$title}» من مكتبة الوسائط.",
                $cat && ! DB::table('categories')->where('id', (int) ($i['link_id'] ?? 0))->exists() => "اختر قسم «{$title}».",
                ! $cat && ! preg_match('#^(/[^/\\\\\s]\S*|/|https?://[^\s/]+\S*)$#i', $url) => "رابط «{$title}» غير صحيح: يبدأ بـ / (مثل /deals) أو https://",
                default => null,
            };
            if ($m) {
                return $fail($m);
            }
            // الأبعاد حتى يحجز التطبيق شكل الصورة قبل تحميلها
            [$w, $h] = @getimagesize(public_path($image)) ?: [0, 0];
            $items[] = [
                'type' => 'image', 'id' => preg_match('/^s[a-z0-9]{6,15}$/', (string) ($i['id'] ?? '')) ? $i['id'] : 's'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)),
                'image' => $image, 'w' => (int) $w, 'h' => (int) $h, 'title' => $title, 'link_type' => $cat ? 'category' : 'url', 'link_id' => $cat ? (int) $i['link_id'] : null, 'link_url' => $cat ? '' : $url,
            ];
        }
        if (count($ids) !== count(array_unique($ids)) || DB::table('products')->whereIn('id', $ids)->count() !== count($ids)) {
            return $fail('أحد المنتجات مكرر أو غير موجود، حدّث الصفحة.');
        }
        if (count($cats) !== count(array_unique($cats))) {
            return $fail('نفس القسم مضاف مرتين، خلّه مرة واحدة وزد عدد منتجاته.');
        }
        if (DB::table('categories')->whereIn('id', $cats)->count() !== count($cats)) {
            return $fail('أحد الأقسام محذوف، احذفه من قائمة الستوري.');
        }
        $this->settings->set('app_stories', ['enabled' => (bool) $d['enabled'], 'web' => $web, 'product_ids' => $ids, 'items' => $items, 'seconds' => (int) $d['seconds']]);

        return response()->json(['stories' => \App\Services\AppStories::admin(), 'message' => $d['enabled'] || $web ? 'تم حفظ الستوري.' : 'تم إيقاف الستوري.']);
    }

    /** GET admin/app-manage/errors — أعطال التطبيق (الأحدث أولاً) */
    public function errors(): JsonResponse
    {
        return response()->json(\App\Services\AppErrors::list(50));
    }

    /** DELETE admin/app-manage/errors/{id?} — «تم الإصلاح» لخطأ واحد، أو مسح الكل */
    public function deleteError(?int $id = null): JsonResponse
    {
        if (\App\Services\AppErrors::ready()) {
            DB::table('app_errors')->when($id, fn ($q) => $q->where('id', $id))->delete();
        }

        return response()->json(['message' => $id ? 'تم حذف الخطأ.' : 'تم مسح كل الأعطال.'] + \App\Services\AppErrors::list(50));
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
            $rows = External::joinOrders(DB::table('orders as o'))->where('o.created_at', '>=', $d30)->whereNotIn('o.status', ['cancelled', 'refunded'])
                ->selectRaw("CASE WHEN o.source IN ('android','ios') THEN 'app' ELSE 'web' END s, SUM(".External::orderCounts().') n, SUM(o.total - '.External::orderAmount().') t')->groupBy('s')->get();
            foreach ($rows as $r) {
                $orders[$r->s] = ['count' => (int) $r->n, 'total' => round((float) $r->t, 3)];
            }
        }

        // تذكير السلة: كم أُرسل، وكم جهاز طلب خلال 3 أيام بعد التذكير
        $cart = ['sent' => 0, 'recovered' => 0, 'recovered_total' => 0.0];
        if (\App\Support\Has::column('app_devices', 'cart_reminded_at')) {
            $cart['sent'] = DB::table('app_devices')->where('cart_reminded_at', '>=', $d30)->count();
            if ($hasSource) {
                $rec = External::joinOrders(DB::table('orders as o'))->join('app_devices as d', 'd.id', '=', 'o.app_device_id')
                    ->where('o.created_at', '>=', $d30)->whereNotIn('o.status', ['cancelled', 'refunded'])
                    ->whereNotNull('d.cart_reminded_at')->whereColumn('o.created_at', '>=', 'd.cart_reminded_at')
                    ->whereRaw('o.created_at <= DATE_ADD(d.cart_reminded_at, INTERVAL 3 DAY)')
                    ->selectRaw('COUNT(DISTINCT CASE WHEN '.External::orderCounts().' = 1 THEN o.id END) n, SUM(o.total - '.External::orderAmount().') t')->first();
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
