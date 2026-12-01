<?php

namespace App\Services;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * تنظيف وصف المنتج القادم من المحرر قبل حفظه:
 * يسمح بالتنسيق (عناوين، ألوان، قوائم، محاذاة، روابط، صور، فيديو يوتيوب) ويحذف أي سكربت أو كود ضار
 */
class HtmlSanitizer
{
    private ?HTMLPurifier $purifier = null;

    public function clean(?string $html): ?string
    {
        $html = trim((string) $html);
        if ($html === '' || preg_match('#^(<p>(<br\s*/?>|\s|&nbsp;)*</p>)+$#i', $html)) {
            return null;   // محرر فارغ
        }

        // إطار من موقع غير مسموح يبقى فارغاً بعد التنظيف، فنحذفه
        $out = preg_replace('#<iframe[^>]*>\s*</iframe>#i', '', $this->purifier()->purify($html));

        return trim((string) $out) ?: null;
    }

    private function purifier(): HTMLPurifier
    {
        if ($this->purifier) {
            return $this->purifier;
        }
        $c = HTMLPurifier_Config::createDefault();
        $c->set('Cache.DefinitionImpl', null);
        $c->set('HTML.Doctype', 'HTML 4.01 Transitional');
        // h1 محجوز لاسم المنتج في الصفحة (أفضل لمحركات البحث)
        $c->set('HTML.Allowed', implode(',', [
            'p[class|style]', 'br', 'h2[class|style]', 'h3[class|style]', 'h4[class|style]',
            'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'span[class|style]',
            'a[href|target|rel|title]', 'ul[class]', 'ol[class]', 'li[class|style]',
            'blockquote[class|style]', 'pre[class]', 'code',
            'img[src|alt|title|width|height|class|style]',
            'iframe[src|class|width|height|frameborder|allowfullscreen]',
        ]));
        $c->set('CSS.AllowedProperties', ['color', 'background-color', 'text-align', 'direction', 'width', 'max-width']);
        $c->set('Attr.AllowedClasses', array_merge(
            ['ql-align-center', 'ql-align-right', 'ql-align-left', 'ql-align-justify', 'ql-direction-rtl',
             'ql-size-small', 'ql-size-large', 'ql-size-huge', 'ql-video', 'ql-syntax'],
            array_map(fn ($i) => "ql-indent-$i", range(1, 8)),
        ));
        $c->set('Attr.AllowedFrameTargets', ['_blank']);
        $c->set('Attr.AllowedRel', ['nofollow', 'noopener', 'noreferrer', 'sponsored', 'ugc']);
        $c->set('HTML.SafeIframe', true);
        $c->set('URI.SafeIframeRegexp', '%^https://(www\.youtube(-nocookie)?\.com/embed/|player\.vimeo\.com/video/)%');
        $c->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $c->set('AutoFormat.RemoveEmpty', false);
        $def = $c->getHTMLDefinition(true);
        $def->addAttribute('iframe', 'allowfullscreen', 'Bool');

        return $this->purifier = new HTMLPurifier($c);
    }
}
