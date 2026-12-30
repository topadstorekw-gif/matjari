<?php

namespace App\Services;

/**
 * «إعلانات popup»: نافذة أول زيارة في المتجر (تحميل التطبيق ومتابعة الحسابات). لوحة التحكم ← إعلانات popup، والإعداد settings.popup.
 * غير «النافذة الإعلانية» في تطبيق العملاء (app_popup). الشكل للجوال وللكمبيوتر كل واحد لحاله، والرسم في js/store-popup.js وcss/store-popup.css.
 * لا تظهر في السلة ولا إتمام الطلب، ومرة واحدة لكل زائر. روابط التطبيق من الفوتر أو Bio، والحسابات كذلك.
 */
class StorePopup
{
    public const STYLES = ['photo', 'chat', 'list', 'card'];

    /** النصوص الافتراضية لكل شكل ({store} = اسم المتجر). الحقل الفارغ في اللوحة يأخذها */
    public const TEXTS = [
        'photo' => ['title' => 'حمّل تطبيق {store}', 'text' => 'تسوّق أسرع، وتابع طلبك، وتوصلك العروض أول بأول.', 'social' => 'وتابعنا على حساباتنا', 'close' => 'أكمل التسوق من المتجر'],
        'chat' => ['title' => 'هلا فيك! نورت متجرنا', 'text' => 'عندنا تطبيق تتابع فيه طلبك خطوة بخطوة، وتوصلك العروض أول بأول.', 'social' => 'وتابعنا هنا عشان يوصلك الجديد والعروض:', 'close' => 'شكراً، أكمل التسوق'],
        'list' => ['title' => 'خلك قريب من {store}', 'text' => 'تابع طلبك من جوالك', 'close' => 'أكمل التسوق'],
        'card' => ['title' => 'تطبيق {store}', 'text' => 'تسوّق أسرع وتابع طلبك من جوالك', 'social' => 'وتابعنا'],
    ];

    /** سطر تحت اسم الحساب في شكل «قائمة» */
    private const SUBS = [
        'instagram' => 'صور وعروض المتجر', 'snapchat' => 'يومياتنا والجديد أول بأول', 'tiktok' => 'مقاطع وتجارب المنتجات',
        'x' => 'الأخبار والإعلانات', 'youtube' => 'فيديوهات المنتجات', 'facebook' => 'أخبار وعروض المتجر', 'whatsapp' => 'اسألنا ونرد عليك',
    ];

    /** @return array{ios: ?string, android: ?string} */
    public static function apps(): array
    {
        $s = app(Settings::class);
        $a = Site::footerApps(['show_apps' => true] + $s->get('footer'), $s);

        return ['ios' => $a['ios'] ?? null, 'android' => $a['android'] ?? null];
    }

    /** روابط الحسابات المضافة: الفوتر أولاً ثم أزرار صفحة Bio */
    public static function accounts(): array
    {
        $s = app(Settings::class);
        $f = $s->get('footer');
        $bio = [];
        foreach ((array) ($s->get('bio')['links'] ?? []) as $l) {
            if (! empty($l['enabled']) && trim((string) ($l['value'] ?? '')) !== '') {
                $bio[$l['type'] ?? ''] ??= (string) $l['value'];
            }
        }
        $out = [];
        foreach (array_keys(Site::SOCIAL) as $k) {
            $url = null;
            foreach ([$f[$k] ?? '', $bio[$k] ?? ''] as $v) {
                $url ??= Site::socialUrl($k, (string) $v);
            }
            if ($k === 'whatsapp') {
                $url ??= Site::whatsappUrl();   // رقم المتجر آخر خيار
            }
            if ($url !== null && preg_match('#^https?://[^\s<>"]+$#i', $url)) {
                $out[$k] = $url;
            }
        }

        return $out;
    }

    private static function style(array $p, string $key, string $def): string
    {
        return in_array($p[$key] ?? '', self::STYLES, true) ? $p[$key] : $def;
    }

    /** بيانات النافذة للمتجر، أو null إذا ما فيها شي يظهر */
    public static function config(): ?array
    {
        $s = app(Settings::class);
        $p = $s->get('popup');
        $apps = ! empty($p['apps']) ? self::apps() : ['ios' => null, 'android' => null];
        $nets = [];
        foreach (array_intersect_key(self::accounts(), array_flip((array) $p['nets'])) as $k => $url) {
            $nets[] = [$k, Site::SOCIAL[$k][0], $url, self::SUBS[$k]];
        }
        if (! $nets && ! $apps['ios'] && ! $apps['android']) {
            return null;
        }
        $store = $s->get('store');
        $name = trim((string) $store['name_ar']) ?: 'متجري';
        $texts = [];
        foreach (self::TEXTS as $style => $def) {
            foreach ($def as $k => $v) {
                $texts[$style][$k] = str_replace('{store}', $name, trim((string) ($p['texts'][$style][$k] ?? '')) ?: $v);
            }
        }
        $src = fn (string $v) => preg_match('#^https?://#i', $v) ? $v : '/'.ltrim($v, '/');
        $logo = (string) ($store['logo_small'] ?: $store['logo']);
        $m = self::style($p, 'style_m', 'card');
        $d = self::style($p, 'style_d', 'photo');

        return [
            'm' => $m, 'd' => $d, 'texts' => $texts,
            'name' => $name, 'logo' => $logo !== '' ? $src($logo) : null,
            'shot' => $src((string) ($p['shot'] ?: 'images/apd/'.$s->appControl()['product_style'].'.webp')),
            'ios' => $apps['ios'], 'android' => $apps['android'], 'nets' => $nets,
            'dark' => (bool) ($s->get('appearance')['dark_mode'] ?? true),
            'css' => '/css/store-popup.css?v='.(@filemtime(public_path('css/store-popup.css')) ?: 1),
        ];
    }

    /** يضيف النافذة لصفحات المتجر. ‎?popup=<الشكل> للتجربة من لوحة التحكم حتى وهي مطفية */
    public static function inject(string $html): string
    {
        $try = in_array(request()->query('popup'), self::STYLES, true);
        if ((! $try && empty(app(Settings::class)->get('popup')['enabled'])) || ! str_contains($html, '<nav class="nbar') || ! str_contains($html, '</body>')
            || str_contains($html, 'class="cart-sticky"') || request()->is('cart', 'checkout', 'order', 'invoice') || str_contains($html, 'id="storePopup"')) {
            return $html;
        }
        $c = self::config();
        if ($c === null) {
            return $html;
        }
        $c['home'] = request()->path() === '/';
        $json = json_encode($c, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
        $tag = '<script type="application/json" id="storePopup">'.$json.'</script>'
            .'<script src="/js/store-popup.js?v='.(@filemtime(public_path('js/store-popup.js')) ?: 1).'" defer></script>';

        return preg_replace_callback('#</body>#', fn () => $tag."\n</body>", $html, 1);
    }
}
