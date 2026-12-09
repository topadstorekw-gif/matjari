<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Merchant;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** لوحة التحكم ← SEO ومحركات البحث */
class SeoController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** GET /api/admin/seo */
    public function show(): JsonResponse
    {
        return response()->json([
            'seo' => $this->settings->get('seo'),
            'store' => ['name' => $this->settings->get('store')['name_ar'] ?? 'متجري', 'logo' => $this->settings->get('store')['logo'] ?? null],
            'urls' => ['home' => url('/'), 'sitemap' => url('/sitemap.xml'), 'robots' => url('/robots.txt')],
            'checks' => $this->checks(),
            'merchant' => $this->merchant(),
        ]);
    }

    /** إعدادات Google Merchant Center + رابط ملف المنتجات + ملخص ما يصل لجوجل */
    private function merchant(): array
    {
        $c = Merchant::collect();
        $kw = Merchant::shippingOptions(0, null, true)[0] ?? null;
        $ship = $this->settings->get('shipping');

        return [
            'settings' => Merchant::settings(),
            'feed_url' => url('/feeds/google.xml'),
            'stats' => ['total' => $c['total'], 'included' => count($c['items']), 'skipped' => $c['skipped'],
                'out_of_stock' => count(array_filter($c['items'], fn ($i) => (int) $i['v']->stock_qty <= 0))],
            'shipping' => $kw ? ['service' => $kw['service'], 'price' => $kw['price'],
                'free_over' => $ship['kw']['free_over'] ?? null, 'transit' => $kw['transit'],
                'countries' => array_map(fn ($c) => Settings::COUNTRY_NAMES[$c] ?? $c, Merchant::countries())] : null,
            'returns_page' => DB::table('pages')->where('slug', 'returns')->where('is_active', true)->exists(),
        ];
    }

    /** PUT /api/admin/seo/merchant */
    public function updateMerchant(Request $request): JsonResponse
    {
        $d = $request->validate([
            'feed_enabled' => ['required', 'boolean'],
            'returns_enabled' => ['required', 'boolean'],
            'return_days' => ['required_if:returns_enabled,true', 'nullable', 'integer', 'min:1', 'max:365'],
            'return_fees' => ['required', 'in:free,customer'],
            'return_method' => ['required', 'in:mail,store'],
            'handling_min' => ['required', 'integer', 'min:0', 'max:30'],
            'handling_max' => ['required', 'integer', 'min:0', 'max:30', 'gte:handling_min'],
        ], [
            'return_days.*' => 'مدة الاسترجاع من 1 إلى 365 يوماً.',
            'handling_max.gte' => 'أقصى مدة تجهيز يجب أن تكون أكبر من أو تساوي أقل مدة.',
            'handling_min.*' => 'مدة التجهيز من 0 إلى 30 يوماً.',
            'handling_max.*' => 'مدة التجهيز من 0 إلى 30 يوماً.',
        ]);
        $d['feed_enabled'] = (bool) $d['feed_enabled'];
        $d['returns_enabled'] = (bool) $d['returns_enabled'];
        $d['return_days'] = (int) ($d['return_days'] ?? Merchant::settings()['return_days']);
        $this->settings->set('merchant', $d);
        Merchant::forget();
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => 'seo.merchant', 'entity' => 'settings', 'entity_id' => null,
            'details' => json_encode($d, JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now()]);

        return response()->json(['merchant' => $this->merchant(), 'checks' => $this->checks(), 'message' => 'تم حفظ إعدادات تسوق جوجل.']);
    }

    /** PUT /api/admin/seo */
    public function update(Request $request): JsonResponse
    {
        $d = $request->validate([
            'home_title' => ['nullable', 'string', 'max:70'],
            'home_description' => ['nullable', 'string', 'max:170'],
            'keywords' => ['nullable', 'string', 'max:255'],
            'og_image' => ['nullable', 'string', 'max:255', 'regex:#^(/?uploads/|/?images/|https?://)#'],
            'google_verification' => ['nullable', 'string', 'max:200'],
            'bing_verification' => ['nullable', 'string', 'max:200'],
            'ga4_id' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{4,20}$/i'],
            'gtm_id' => ['nullable', 'string', 'regex:/^GTM-[A-Z0-9]{4,12}$/i'],
        ], [
            'home_title.max' => 'العنوان طويل (70 حرفاً كحد أقصى، والأفضل أقل من 60).',
            'home_description.max' => 'الوصف طويل (170 حرفاً كحد أقصى، والأفضل 120-160).',
            'og_image.regex' => 'اختر الصورة من مكتبة الوسائط.',
            'ga4_id.regex' => 'رقم Google Analytics يبدأ بـ G- مثل G-ABC123XYZ.',
            'gtm_id.regex' => 'رقم Tag Manager يبدأ بـ GTM- مثل GTM-AB12CD3.',
        ]);
        // كود التحقق: نقبل الكود فقط أو وسم <meta> كاملاً (نحفظ الكود فقط)
        foreach (['google_verification', 'bing_verification'] as $k) {
            $v = trim((string) ($d[$k] ?? ''));
            if (preg_match('/content=["\']([^"\']+)["\']/', $v, $m)) {
                $v = $m[1];
            }
            if ($v !== '' && ! preg_match('/^[A-Za-z0-9_\-]{10,120}$/', $v)) {
                return response()->json(['error' => ['message' => 'كود التحقق غير صحيح. انسخه من جوجل كما هو.', 'fields' => [$k => ['كود التحقق غير صحيح.']]]], 422);
            }
            $d[$k] = $v;
        }
        $d = array_map(fn ($v) => is_string($v) ? trim($v) : '', $d + array_fill_keys(array_keys($this->settings->get('seo')), ''));
        $d['ga4_id'] = strtoupper($d['ga4_id']);
        $d['gtm_id'] = strtoupper($d['gtm_id']);
        $seo = $this->settings->set('seo', $d);
        Cache::forget('sitemap.xml');
        DB::table('audit_log')->insert(['admin_id' => $request->user('admin')->id, 'action' => 'seo.update', 'entity' => 'settings', 'entity_id' => null,
            'details' => json_encode(array_keys(array_filter($d)), JSON_UNESCAPED_UNICODE), 'ip' => $request->ip(), 'created_at' => now()]);

        return response()->json(['seo' => $seo, 'checks' => $this->checks(), 'message' => 'تم حفظ إعدادات SEO.']);
    }

    /** فحص سريع: ما الذي ينقص لتقوية ظهور المتجر في جوجل */
    private function checks(): array
    {
        $seo = $this->settings->get('seo');
        $store = $this->settings->get('store');
        $p = DB::table('products')->where('is_visible', true);
        $noDesc = (clone $p)->whereNull('meta_description')->where(fn ($w) => $w->whereNull('short_description')->orWhere('short_description', ''))->count();
        $noImg = (clone $p)->whereNotExists(fn ($e) => $e->from('product_images')->whereColumn('product_id', 'products.id'))->count();
        $noAlt = DB::table('product_images as i')->join('products as p', 'p.id', '=', 'i.product_id')->where('p.is_visible', true)
            ->leftJoin('media as m', 'm.id', '=', 'i.media_id')
            ->where(fn ($w) => $w->whereNull('i.alt_ar')->orWhere('i.alt_ar', ''))->where(fn ($w) => $w->whereNull('m.alt')->orWhere('m.alt', ''))->count();
        $hasCat = Schema::hasColumn('categories', 'description');
        $catsNoAbout = $hasCat ? DB::table('categories')->where('is_active', true)->where(fn ($w) => $w->whereNull('description')->orWhere('description', ''))->count() : 0;
        $cats = DB::table('categories')->where('is_active', true)->count();
        $brandsNoDesc = DB::table('brands')->where('is_active', true)->where(fn ($w) => $w->whereNull('description')->orWhere('description', ''))->count();

        $c = fn ($ok, $title, $text, $go = null) => ['ok' => (bool) $ok, 'title' => $title, 'text' => $text, 'go' => $go];

        return [
            $c(trim($seo['home_description']) !== '', 'وصف المتجر في جوجل', trim($seo['home_description']) !== '' ? 'مكتوب.' : 'اكتب وصفاً للمتجر بالأعلى (يظهر تحت اسم المتجر في نتائج البحث).'),
            $c($seo['google_verification'] !== '', 'ربط Google Search Console', $seo['google_verification'] !== '' ? 'كود التحقق مضاف.' : 'أضف كود التحقق ثم أرسل خريطة الموقع في Search Console.'),
            $c(! empty($store['logo']), 'شعار المتجر', ! empty($store['logo']) ? 'مضاف (يظهر في جوجل وعند المشاركة).' : 'ارفع شعار المتجر من الإعدادات.', 'settings'),
            $c(! empty($store['phone']) || ! empty($store['email']), 'بيانات التواصل', ! empty($store['phone']) || ! empty($store['email']) ? 'مضافة (تزيد ثقة جوجل والعملاء).' : 'أضف رقم الهاتف والبريد من الإعدادات.', 'settings'),
            $c($noDesc === 0, 'وصف المنتجات', $noDesc === 0 ? 'كل المنتجات لها وصف.' : "{$noDesc} منتج بدون وصف مختصر أو وصف جوجل.", 'products'),
            $c($noImg === 0, 'صور المنتجات', $noImg === 0 ? 'كل المنتجات لها صور.' : "{$noImg} منتج بدون صورة.", 'products'),
            $c($noAlt === 0, 'النص البديل للصور (Alt)', $noAlt === 0 ? 'كل صور المنتجات لها نص بديل.' : "{$noAlt} صورة منتج بدون نص بديل (اكتبه من مكتبة الوسائط).", 'media'),
            $c($catsNoAbout === 0, 'النص التعريفي للأقسام', $catsNoAbout === 0 ? 'كل الأقسام لها نص تعريفي.' : "{$catsNoAbout} من {$cats} قسم بدون نص تعريفي (عدّل القسم ← تحسين الظهور في جوجل).", 'categories'),
            $c(! empty($this->settings->get('merchant')['feed_enabled']), 'تسوق جوجل (Merchant Center)', ! empty($this->settings->get('merchant')['feed_enabled'])
                ? 'رابط المنتجات يعمل. سجّله في Merchant Center مرة واحدة (الخطوات بالأعلى).' : 'رابط المنتجات موقوف: منتجاتك لن تظهر في تبويب «التسوق».'),
            $c($brandsNoDesc === 0, 'وصف العلامات التجارية', $brandsNoDesc === 0 ? 'كل العلامات لها وصف.' : "{$brandsNoDesc} علامة بدون وصف قصير.", 'brands'),
        ];
    }
}
