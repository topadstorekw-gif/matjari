<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use App\Services\Site;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** صفحات المتجر: /page/{slug} (من نحن، الخصوصية، الشحن…) — تُرسل من الخادم مع وسوم SEO */
class StorePageController extends Controller
{
    public function __construct(private Settings $settings) {}

    /** يستبدل المتغيرات {store} … والأجزاء التلقائية [shipping_table] [contact_buttons] */
    public function render(string $html): string
    {
        $store = $this->settings->get('store');
        $footer = $this->settings->get('footer');
        $wa = Site::socialUrl('whatsapp', (string) ($footer['whatsapp'] ?: ($store['phone'] ?? '')));
        $html = strtr($html, [
            '{store}' => e($store['name_ar'] ?: 'متجري'),
            '{phone}' => '<span dir="ltr">'.e($store['phone'] ?: '—').'</span>',
            '{email}' => $store['email'] ? '<a href="mailto:'.e($store['email']).'">'.e($store['email']).'</a>' : '—',
            '{whatsapp}' => $wa ? '<a href="'.e($wa).'">واتساب</a>' : '—',
        ]);
        if (str_contains($html, '[shipping_table]')) {
            $html = preg_replace_callback('#(<p>\s*)?\[shipping_table\](\s*</p>)?#', fn () => $this->shippingTable(), $html);
        }
        if (str_contains($html, '[contact_buttons]')) {
            $html = preg_replace_callback('#(<p>\s*)?\[contact_buttons\](\s*</p>)?#', fn () => $this->contactButtons($store, $wa), $html);
        }

        return $html;
    }

    private function shippingTable(): string
    {
        $sh = $this->settings->get('shipping');
        $kwd = fn ($n) => number_format((float) $n, 3).' د.ك';
        $rows = [];
        if (! empty($sh['kw']['enabled'])) {
            foreach (['express' => 'توصيل سريع', 'standard' => 'توصيل عادي'] as $k => $label) {
                if (! empty($sh['kw']["{$k}_enabled"])) {
                    $rows[] = ['الكويت — '.$label, $kwd($sh['kw']["{$k}_price"]), $sh['kw']["{$k}_eta"] ?: '—',
                        ! empty($sh['kw']['free_over']) ? 'مجاني فوق '.$kwd($sh['kw']['free_over']) : '—'];
                }
            }
        }
        foreach (Settings::COUNTRY_NAMES as $code => $name) {
            $c = $sh['countries'][$code] ?? null;
            if ($code === 'KW' || ! $c || empty($c['enabled'])) {
                continue;
            }
            $rows[] = [$name, $kwd($c['first_kg']).' لأول كيلو'.((float) $c['per_kg'] ? ' + '.$kwd($c['per_kg']).' لكل كيلو إضافي' : ''), $c['eta'] ?: '—',
                ! empty($c['free_over']) ? 'مجاني فوق '.$kwd($c['free_over']) : '—'];
        }
        if (! $rows) {
            return '<p>الشحن غير متاح حالياً.</p>';
        }

        return '<div class="pg-table"><table><thead><tr><th>الدولة / الطريقة</th><th>السعر</th><th>المدة</th><th>التوصيل المجاني</th></tr></thead><tbody>'
            .implode('', array_map(fn ($r) => '<tr><td>'.e($r[0]).'</td><td>'.e($r[1]).'</td><td>'.e($r[2]).'</td><td>'.e($r[3]).'</td></tr>', $rows))
            .'</tbody></table></div>';
    }

    private function contactButtons(array $store, ?string $wa): string
    {
        $b = [];
        if ($wa) {
            $b[] = '<a class="pg-btn pg-wa" href="'.e($wa).'" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l1.3-4A8 8 0 1 1 8 18.7z"/></svg><span><b>واتساب</b><small>الأسرع للرد</small></span></a>';
        }
        if (! empty($store['phone'])) {
            $tel = '+'.ltrim(preg_replace('/\D/', '', $store['phone']), '0');
            $b[] = '<a class="pg-btn" href="tel:'.e($tel).'"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg><span><b>اتصال</b><small dir="ltr">'.e($store['phone']).'</small></span></a>';
        }
        if (! empty($store['email'])) {
            $b[] = '<a class="pg-btn" href="mailto:'.e($store['email']).'"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg><span><b>البريد الإلكتروني</b><small>'.e($store['email']).'</small></span></a>';
        }

        return $b ? '<div class="pg-contact">'.implode('', $b).'</div>' : '<p>أضف رقم التواصل والبريد من لوحة التحكم ← الإعدادات.</p>';
    }

    /** GET /page/{slug} */
    public function page(string $slug): Response
    {
        $html = (string) file_get_contents(resource_path('pages/page.html'));
        $storeName = $this->settings->get('store')['name_ar'] ?: 'متجري';
        $p = DB::table('pages')->where('slug', $slug)->where('is_active', true)->first();
        if (! $p) {
            $html = preg_replace_callback('#<title>.*?</title>#s', fn () => '<title>الصفحة غير موجودة | '.e($storeName).'</title>', $html, 1);
            $html = str_replace('<meta charset="UTF-8">', "<meta charset=\"UTF-8\">\n<base href=\"/\"><meta name=\"robots\" content=\"noindex\">", $html);
            $html = str_replace('<!--PAGE_TITLE-->', 'الصفحة غير موجودة', $html);
            $html = str_replace('<!--PAGE_BODY-->', '<p>ربما تغيّر رابطها أو أصبحت مخفية. <a href="/">العودة للصفحة الرئيسية</a></p>', $html);

            return response($html, 404)->header('Content-Type', 'text/html; charset=UTF-8');
        }
        $body = $this->render((string) $p->content);
        $title = $p->meta_title ?: $p->title.' | '.$storeName;
        $desc = $p->meta_description ? strtr($p->meta_description, ['{store}' => $storeName]) : Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($body))), 160, '…');
        $url = url('/page/'.rawurlencode($p->slug));
        $json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        $head = implode("\n", [
            '<base href="/">',
            '<title>'.e($title).'</title>',
            '<meta name="description" content="'.e($desc).'">',
            '<link rel="canonical" href="'.e($url).'">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="'.e($storeName).'">',
            '<meta property="og:title" content="'.e($p->title).'">',
            '<meta property="og:description" content="'.e($desc).'">',
            '<meta property="og:url" content="'.e($url).'">',
            '<script type="application/ld+json">'.$json(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $p->title, 'item' => $url],
            ]]).'</script>',
        ]);
        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        $html = str_replace('<meta charset="UTF-8">', "<meta charset=\"UTF-8\">\n".$head, $html);
        $html = str_replace('<!--PAGE_TITLE-->', e($p->title), $html);
        $html = str_replace('<!--PAGE_BODY-->', $body, $html);
        $html = str_replace('<!--PAGE_UPDATED-->', 'آخر تحديث: '.\Carbon\Carbon::parse($p->updated_at)->locale('ar')->translatedFormat('j F Y'), $html);

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
