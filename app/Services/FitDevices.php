<?php

namespace App\Services;

use App\Support\Has;
use Illuminate\Support\Facades\DB;

/**
 * «شنو جهازك؟» أعلى صفحة القسم (الموقع والتطبيق): العميل يختار جهازه فتبقى المنتجات التي تناسبه فقط.
 * الأجهزة من لوحة التحكم ← أنواع الأجهزة (fit_devices)، وكل منتج تُحدد أجهزته من نموذجه (fit_device_product).
 * غير app_devices (أجهزة التطبيق للإشعارات) و admin_devices (أجهزة المدراء).
 */
class FitDevices
{
    public static function enabled(): bool
    {
        return Has::table('fit_device_product');
    }

    /**
     * يضيف لبيانات القائمة: devices = الأجهزة الظاهرة التي لها منتج في هذه القائمة بالترتيب، و products[].devices = معرّفاتها.
     * قبل تحديث قاعدة البيانات ترجع البيانات كما هي.
     */
    public static function attach(array $d): array
    {
        if (! self::enabled()) {
            return $d;
        }
        $links = $d['products'] ? DB::table('fit_device_product as f')->join('fit_devices as d', 'd.id', '=', 'f.fit_device_id')
            ->where('d.is_active', true)->whereIn('f.product_id', array_column($d['products'], 'id'))
            ->orderBy('d.sort_order')->orderBy('d.id')->get(['f.product_id', 'd.id', 'd.name', 'd.name_en', 'd.image_url']) : collect();
        $of = [];
        $devices = [];
        foreach ($links as $l) {
            $of[$l->product_id][] = (int) $l->id;
            $devices[$l->id] ??= ['id' => (int) $l->id, 'name' => $l->name, 'name_en' => $l->name_en, 'image' => $l->image_url,
                'image_thumb' => Catalog::thumb($l->image_url) ?? $l->image_url, 'count' => 0];
            $devices[$l->id]['count']++;
        }
        $d['products'] = array_map(fn ($p) => $p + ['devices' => $of[$p['id']] ?? []], $d['products']);
        $d['devices'] = array_values($devices);

        return $d;
    }

    /** @return int[] أجهزة منتج (والمخفية معها) */
    public static function of(int $productId): array
    {
        return DB::table('fit_device_product')->where('product_id', $productId)->pluck('fit_device_id')->map(fn ($v) => (int) $v)->all();
    }

    /** يحفظ أجهزة المنتج كما اختيرت (الجهاز المحذوف أثناء التعديل يُتجاهل) */
    public static function sync(int $productId, array $ids): void
    {
        $ids = DB::table('fit_devices')->whereIn('id', array_map('intval', $ids))->pluck('id')->all();
        DB::table('fit_device_product')->where('product_id', $productId)->whereNotIn('fit_device_id', $ids ?: [0])->delete();
        DB::table('fit_device_product')->insertOrIgnore(array_map(fn ($id) => ['fit_device_id' => $id, 'product_id' => $productId], $ids));
    }

    /** أزرار الأجهزة — نفس deviceTiles() في js/category-page.js حرفياً (أول رسم من الخادم) */
    public static function tiles(array $devices): string
    {
        $tile = fn (int $id, bool $on, string $im, string $name) => '<button type="button" class="cg-dv" data-dev="'.$id.'" aria-pressed="'.($on ? 'true' : 'false').'"><span class="cg-dv-im">'.$im.'</span><span class="cg-dv-n">'.e($name).'</span></button>';

        return $tile(0, true, '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="6.5" height="6.5" rx="1.5"></rect><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"></rect><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"></rect><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"></rect></svg>', 'الكل')
            .implode('', array_map(fn ($d) => $tile($d['id'], false, $d['image'] ? '<img src="'.e($d['image_thumb'] ?: $d['image']).'" alt="">'
                : '<svg viewBox="0 0 24 24"><rect x="6.5" y="2.5" width="11" height="19" rx="2.5"></rect><path d="M10.5 18.5h3"></path></svg>', $d['name']), $devices));
    }
}
