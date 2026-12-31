<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** أعمدة مشتركة لقوائم المنتجات (تعمل قبل «تحديث الآن» أيضاً) */
class Catalog
{
    private static ?bool $pre = null;

    public static function hasPreorder(): bool
    {
        return self::$pre ??= \App\Support\Has::column('products', 'preorder');
    }

    /** علامة «جديد»: آخر 15 منتجاً ظاهراً أُضيف للمتجر (طلب المالك). المتجر والتطبيق يقرؤون نفس القائمة */
    public const NEW_COUNT = 15;

    /** ذاكرة الطلب الحالي (تُمسح بعد كل طلب في AppServiceProvider) */
    private static ?array $newest = null;

    public static function flushMemo(): void
    {
        self::$newest = null;
    }

    /** @return int[] الأحدث أولاً */
    public static function newest(): array
    {
        return self::$newest ??= DB::table('products')->where('is_visible', true)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::NEW_COUNT)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** علامة «جديد» في الصفحات المرسومة من الخادم (نفس Catalog.fresh في products.js) */
    public static function newBadge(int $id, string $class = ''): string
    {
        return in_array($id, self::newest(), true)
            ? '<span class="nw-b'.$class.'"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m19 9 1.25-2.75L23 5l-2.75-1.25L19 1l-1.25 2.75L15 5l2.75 1.25L19 9zm-7.500.500L9 4 6.500 9.500 1 12l5.500 2.500L9 20l2.500-5.500L17 12l-5.500-2.500zM19 15l-1.250 2.750L15 19l2.750 1.250L19 23l1.250-2.750L23 19l-2.750-1.250L19 15z"/></svg>جديد</span>'
            : '';
    }

    /** صور المنتج الإضافية لبطاقات التطبيق (تقليب الصور داخل البطاقة، 0.11.58): حتى 5 روابط بالترتيب، أو [] إذا صورة واحدة فقط */
    public static function gallery($images, int $max = 5): array
    {
        $urls = collect($images ?? [])->pluck('url')->filter()->unique()->take($max)->values()->all();

        return count($urls) > 1 ? $urls : [];
    }

    /**
     * النص البديل (alt) لصورة منتج في المتجر: النص المحفوظ يبقى فقط إذا كان وصفاً عربياً حقيقياً،
     * وإلا (اسم ملف مثل «Hf02f272d…» أو «… 800x800.png» — كان يُؤخذ تلقائياً من اسم الملف عند الرفع)
     * يصير اسم المنتج، ومن الصورة الثانية: «اسم المنتج - صورة 2».
     */
    public static function alt(?string $alt, string $name, int $n = 1): string
    {
        $alt = trim((string) $alt);
        if ($alt !== '' && preg_match('/\p{Arabic}/u', $alt) && ! self::fileLike($alt)) {
            return $alt;
        }

        return $n > 1 ? "{$name} - صورة {$n}" : $name;
    }

    /** علامات اسم الملف: امتداد صورة، مقاس في آخر النص (800x800 / 2000x)، رمز عشوائي طويل، تاريخ/وقت، أو اسم واتساب/لقطة شاشة/كاميرا */
    private static function fileLike(string $alt): bool
    {
        return (bool) preg_match('/\.(png|jpe?g|webp|gif|avif|heic)\b'
            .'|\b\d{3,4}\s*x\s*\d{0,4}\s*$'
            .'|(?=[0-9a-f]*\d)(?=[0-9a-f]*[a-f])[0-9a-f]{8,}|[A-Za-z0-9]{20,}'
            .'|\d{4}[-\s.]\d{2}[-\s.]\d{2}|\b\d{1,2}\.\d{2}\.\d{2}\b'
            .'|واتساب|whatsapp|لقطة شاشة|screenshot|\bIMG\b|\bDSC/iu', $alt);
    }

    /** نفس صور gallery() بالنسخة الصغيرة لكل صورة (أو الأصلية إن لم توجد) — لتقليب الصور داخل البطاقة */
    public static function galleryThumbs($images, int $max = 5): array
    {
        return array_map(fn ($u) => self::thumb($u) ?? $u, self::gallery($images, $max));
    }

    /** النسخة الصغيرة (400px) من صورة مرفوعة: x.webp ← x-thumb.webp إن كانت موجودة، وإلا null (تُستخدم الأصلية) */
    public static function thumb(?string $url): ?string
    {
        static $memo = [];
        if (! $url || ! str_starts_with(ltrim($url, '/'), 'uploads/') || str_contains($url, '-thumb.')) {
            return null;
        }
        if (array_key_exists($url, $memo)) {
            return $memo[$url];
        }
        $t = preg_replace('/(\.[a-z0-9]+)$/i', '-thumb$1', $url);

        return $memo[$url] = ($t !== $url && is_file(public_path(ltrim($t, '/')))) ? $t : null;
    }

    /** عمود الحجز المسبق في الاستعلام، أو 0 إن لم يُنشأ العمود بعد */
    public static function preorderCol(string $alias = 'p')
    {
        return self::hasPreorder() ? "{$alias}.preorder" : DB::raw('0 as preorder');
    }
}
