<?php

namespace App\Services;

use App\Mail\BackInStockEmail;
use Illuminate\Support\Facades\DB;

/**
 * «أعلمني عند التوفر»: عندما يتوفر مخزون منتج كان نافداً، نرسل لكل من سجّل بريده
 * إشعاراً واحداً فقط، ثم يُحذف بريده من القائمة (يسجّل من جديد إذا أراد إشعاراً آخر)
 */
class StockAlerts
{
    public function __construct(private StoreMailer $mailer, private Settings $settings) {}

    /** بعد إرسال الرد للمتصفح (لا ينتظر المدير أو العميل اتصال البريد) */
    public static function later(array $productIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids && DB::table('stock_alerts')->whereIn('product_id', $ids)->exists()) {
            dispatch(fn () => app(self::class)->send($ids))->afterResponse();
        }
        // نفس الشيء لتطبيق الجوال (إشعار على الجهاز)
        if ($ids && \App\Support\Has::table('app_stock_alerts') && DB::table('app_stock_alerts')->whereIn('product_id', $ids)->exists()) {
            dispatch(function () use ($ids) {
                try {
                    app(AppPush::class)->stockAlerts($ids);
                } catch (\Throwable $e) {
                    report($e);
                }
            })->afterResponse();
        }
    }

    /** يرسل إشعارات المنتجات المتوفرة الآن، ويرجع عدد الرسائل المرسلة */
    public function send(array $productIds): int
    {
        if (! $this->mailer->configured()) {
            return 0;   // تبقى القائمة حتى تُضبط إعدادات البريد
        }
        $products = DB::table('products as p')
            ->join('product_variants as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereRaw('v.id = (select min(id) from product_variants where product_id = p.id)'))
            ->whereIn('p.id', $productIds)->where('p.is_visible', true)->where('v.stock_qty', '>', 0)
            ->get(['p.id', 'p.slug', 'p.name_ar', 'v.price', 'v.compare_at_price']);
        $store = $this->settings->get('store')['name_ar'] ?? 'متجري';
        $sent = 0;
        foreach ($products as $p) {
            $img = DB::table('product_images')->where('product_id', $p->id)->orderBy('sort_order')->orderBy('id')->value('url');
            $data = [
                'name' => $p->name_ar, 'price' => (float) $p->price, 'old' => $p->compare_at_price !== null ? (float) $p->compare_at_price : null,
                'url' => SiteUrl::to('/p/'.rawurlencode($p->slug)), 'image' => $img ? SiteUrl::to('/'.ltrim($img, '/')) : null,
            ];
            foreach (DB::table('stock_alerts')->where('product_id', $p->id)->orderBy('id')->limit(500)->get() as $a) {
                $err = $this->mailer->send($a->email, new BackInStockEmail($data, $store, SiteUrl::to('/')));
                if (! $err) {
                    DB::table('stock_alerts')->where('id', $a->id)->delete();   // إشعار واحد فقط
                    $sent++;
                }
            }
        }

        return $sent;
    }
}
