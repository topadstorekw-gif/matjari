<?php

namespace App\Services;

use App\Support\Has;
use Illuminate\Support\Facades\DB;

/**
 * حذف الصور القديمة بعد «تبييض وقص»: تُحذف من الوسائط فقط إذا لا يستخدمها شيء (منتج، قسم، علامة، بنر، صفحة، إعداد…).
 * الملف نفسه يبقى 30 يوماً (صفحات وسلات محفوظة عند العملاء)، ثم يُحذف إلا إذا ظهر في طلب أو إشعار سابق.
 */
class MediaCleaner
{
    public const KEEP_DAYS = 30;

    /** أماكن العرض الحالية */
    private const LIVE = [
        'product_images' => ['url'], 'categories' => ['image_url', 'description'], 'brands' => ['logo_url'], 'fit_devices' => ['image_url'],
        'banners' => ['image_url', 'mobile_image_url'], 'home_sections' => ['config'], 'pages' => ['content'],
        'products' => ['description_ar', 'description_en', 'options', 'spec_design', 'super_content'], 'settings' => ['value'],
    ];

    /** السجلات: لا تمنع حذفها من الوسائط، لكن ملفها يبقى */
    private const HISTORY = ['order_items' => ['image_url'], 'app_inbox' => ['image'], 'app_notifications' => ['image']];

    public function __construct(private ImageUploader $images) {}

    /** أرقام الصور المحذوفة من الوسائط (المستخدمة تبقى) */
    public function drop(array $ids): array
    {
        $gone = [];
        foreach (DB::table('media')->whereIn('id', $ids)->get() as $m) {
            foreach (['product_images', 'categories', 'brands', 'fit_devices'] as $t) {
                if (Has::column($t, 'media_id') && DB::table($t)->where('media_id', $m->id)->exists()) {
                    continue 2;
                }
            }
            if ($this->used(self::LIVE, $m->path, $m->thumb_path)) {
                continue;
            }
            DB::table('media')->where('id', $m->id)->delete();
            $gone[] = $m;
        }
        $this->trash($gone);

        return $gone;
    }

    private function used(array $places, ?string ...$paths): bool
    {
        // اسم الملف فقط: الرابط داخل JSON يُكتب بشرطة مائلة مهرّبة
        $names = array_map('basename', array_filter($paths));
        foreach ($places as $table => $columns) {
            $columns = array_filter($columns, fn ($c) => Has::column($table, $c));
            if ($columns && DB::table($table)->where(function ($w) use ($columns, $names) {
                foreach ($columns as $c) {
                    foreach ($names as $n) {
                        $w->orWhere($c, 'like', '%'.addcslashes($n, '%_\\').'%');
                    }
                }
            })->exists()) {
                return true;
            }
        }

        return false;
    }

    /** يضيف ملفات الصور لقائمة الانتظار، ويحذف ما مر عليه 30 يوماً ولا يستخدمه شيء */
    private function trash(array $gone): void
    {
        $h = @fopen(storage_path('app/media-trash.json'), 'c+');
        if (! $h) {
            return;   // الملفات تبقى
        }
        flock($h, LOCK_EX);
        $list = json_decode((string) stream_get_contents($h), true) ?: [];
        $keep = [];
        $done = 0;
        foreach ($list as $x) {
            if ($x['at'] > now()->subDays(self::KEEP_DAYS)->timestamp || $done >= 50) {
                $keep[] = $x;

                continue;
            }
            $done++;
            // رجعت للوسائط (استعادة نسخة احتياطية): لا يُحذف ملفها
            if (! DB::table('media')->where('path', $x['path'])->exists() && ! $this->used(self::LIVE + self::HISTORY, $x['path'], $x['thumb'])) {
                $this->images->deleteMedia($x['path'], $x['thumb']);
            }
        }
        foreach ($gone as $m) {
            $keep[] = ['path' => $m->path, 'thumb' => $m->thumb_path, 'at' => now()->timestamp];
        }
        ftruncate($h, 0);
        rewind($h);
        fwrite($h, json_encode($keep));
        fclose($h);
    }
}
