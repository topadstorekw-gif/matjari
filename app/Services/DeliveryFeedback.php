<?php

namespace App\Services;

use App\Support\Has;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * «كيف كانت تجربة التوصيل؟» — العميل يختار 😊 / 😐 / 😞 مرة واحدة بعد اكتمال طلبه (+ ملاحظة اختيارية)،
 * والنتيجة في لوحة التحكم (صفحة الطلب + ملخص آخر 30 يوماً في قائمة الطلبات).
 */
class DeliveryFeedback
{
    public const LABELS = [3 => 'ممتازة', 2 => 'عادية', 1 => 'سيئة'];

    public const EMOJI = [3 => '😊', 2 => '😐', 1 => '😞'];

    public static function ready(): bool
    {
        return Has::column('orders', 'delivery_rating');
    }

    /** للعميل وللوحة: هل يقدر يقيّم الآن، وتقييمه إن وُجد */
    public static function forOrder(object $o): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $r = $o->delivery_rating !== null ? (int) $o->delivery_rating : null;

        return [
            'can' => $r === null && $o->status === 'completed',
            'rating' => $r,
            'label' => $r ? self::LABELS[$r] ?? null : null,
            'emoji' => $r ? self::EMOJI[$r] ?? null : null,
            'note' => $o->delivery_note,
            'at' => $o->delivery_rated_at ? CarbonImmutable::parse($o->delivery_rated_at)->toIso8601String() : null,
        ];
    }

    /** @throws \RuntimeException */
    public static function save(object $o, int $rating, ?string $note): void
    {
        if (! self::ready()) {
            throw new \RuntimeException('الخدمة غير متاحة حالياً.');
        }
        if ($o->status !== 'completed') {
            throw new \RuntimeException('تقدر تقيّم التوصيل بعد وصول طلبك.');
        }
        if ($o->delivery_rating !== null) {
            throw new \RuntimeException('سجّلنا تقييمك لهذا الطلب من قبل. شكراً لك!');
        }
        DB::table('orders')->where('id', $o->id)->whereNull('delivery_rating')->update([
            'delivery_rating' => $rating,
            'delivery_note' => $note !== null && trim($note) !== '' ? mb_substr(trim(strip_tags($note)), 0, 300) : null,
            'delivery_rated_at' => now(),
        ]);
        if ($rating === 1) {
            $id = (int) $o->id;
            dispatch(fn () => self::alert($id))->afterResponse();
        }
    }

    /**
     * تقييم سيئ 😞 ← تنبيه فوري لك حتى تتواصل مع العميل: تطبيق الإدارة (آيفون)، إشعار المتصفح للوحة،
     * وواتساب لأرقام التاجر (نفس إعدادات «طلب جديد» في الإشعارات). يُسجَّل في سجل رسائل الطلب.
     */
    public static function alert(int $orderId): int
    {
        $o = DB::table('orders')->find($orderId);
        if (! $o) {
            return 0;
        }
        $num = OrderNumber::of($o);
        $title = "😞 تقييم توصيل سيئ — الطلب {$num}";
        $note = trim((string) $o->delivery_note);
        $body = $o->customer_name.' · '.$o->customer_phone.($note !== '' ? ' — «'.mb_substr($note, 0, 140).'»' : '');
        $link = SiteUrl::to('/dashboard#orders/'.$o->id);
        $log = fn (string $action, array $d) => DB::table('audit_log')->insert([
            'admin_id' => null, 'action' => $action, 'entity' => 'order', 'entity_id' => $o->id,
            'details' => json_encode($d + ['kind' => 'delivery_bad', 'status' => $o->status], JSON_UNESCAPED_UNICODE), 'ip' => null, 'created_at' => now(),
        ]);
        $sent = 0;
        try {
            $n = app(Apns::class)->event('review_new', $title, $body, ['order_id' => $o->id, 'number' => $num]);
            $sent += $n;
            $cfg = app(Settings::class)->get('notifications');
            if (! empty($cfg['merchant_push'])) {
                $n = app(AdminPush::class)->send($title, $body, $link);
                if ($n) {
                    $log('order.push', ['ok' => true, 'devices' => $n]);
                    $sent += $n;
                }
            }
            $wa = app(WhatsApp::class);
            if (! empty($cfg['merchant_whatsapp']) && $wa->configured()) {
                $text = $title."\nالعميل: {$o->customer_name} — {$o->customer_phone}".($note !== '' ? "\nملاحظته: {$note}" : '')."\n\nفتح الطلب: {$link}";
                foreach (array_slice($cfg['merchant_numbers'] ?? [], 0, 5) as $to) {
                    $err = $wa->sendText((string) $to, $text);
                    $log('order.whatsapp', ['to' => $to, 'ok' => ! $err, 'error' => $err]);
                    $sent += $err ? 0 : 1;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $sent;
    }

    /** ملخص آخر N يوماً: {total, 3, 2, 1} */
    public static function summary(int $days = 30): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $rows = DB::table('orders')->whereNotNull('delivery_rating')->where('delivery_rated_at', '>=', now()->subDays($days))
            ->groupBy('delivery_rating')->pluck(DB::raw('COUNT(*)'), 'delivery_rating');
        $out = ['total' => (int) $rows->sum(), 'days' => $days];
        foreach ([3, 2, 1] as $k) {
            $out[$k] = (int) ($rows[$k] ?? 0);
        }

        return $out;
    }
}
