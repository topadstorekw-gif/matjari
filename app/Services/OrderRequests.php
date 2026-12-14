<?php

namespace App\Services;

use App\Http\Controllers\CustomerAccountController;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * طلبات العميل على طلبه:
 * - الإلغاء قبل التجهيز (الحالة «تم الطلب» أو «معلّق» فقط) ويُرجع المخزون
 * - الإرجاع أو الاستبدال بعد اكتمال الطلب خلال مدة (الإعدادات ← الطلبات)، بطلب واحد نشط في كل مرة
 */
class OrderRequests
{
    public const CANCEL_STATUSES = ['new', 'on_hold'];

    public const CANCEL_REASONS = [
        'changed_mind' => 'غيّرت رأيي', 'wrong_item' => 'طلبت منتجاً خطأ', 'better_price' => 'وجدت سعراً أفضل',
        'late' => 'التوصيل سيتأخر علي', 'duplicate' => 'طلب مكرر', 'other' => 'سبب آخر',
    ];

    public const RETURN_REASONS = [
        'defective' => 'المنتج لا يعمل أو فيه عيب', 'damaged' => 'وصل تالفاً أو مكسوراً', 'wrong_item' => 'وصلني منتج غير الذي طلبته',
        'not_as_described' => 'مختلف عن الوصف أو الصور', 'changed_mind' => 'غيّرت رأيي', 'other' => 'سبب آخر',
    ];

    public const RETURN_STATUS = ['pending' => 'قيد المراجعة', 'approved' => 'تمت الموافقة', 'rejected' => 'مرفوض', 'received' => 'استلمنا المنتج', 'completed' => 'مكتمل'];

    public const ACTIVE = ['pending', 'approved', 'received'];

    public static function cancelEnabled(): bool
    {
        return (bool) (app(Settings::class)->get('orders')['customer_cancel'] ?? true);
    }

    public static function canCancel(object $o): bool
    {
        return self::cancelEnabled() && in_array($o->status, self::CANCEL_STATUSES, true);
    }

    /** آخر موعد لطلب الإرجاع (من وقت اكتمال الطلب)، أو null */
    public static function returnUntil(object $o): ?CarbonImmutable
    {
        if ($o->status !== 'completed') {
            return null;
        }
        $at = DB::table('order_status_history')->where('order_id', $o->id)->where('to_status', 'completed')->max('created_at') ?? $o->updated_at;
        $days = max(1, (int) (app(Settings::class)->get('orders')['returns_days'] ?? 14));

        return CarbonImmutable::parse($at)->addDays($days);
    }

    public static function canReturn(object $o): bool
    {
        if (empty(app(Settings::class)->get('orders')['returns_enabled']) || ! \App\Support\Has::table('return_requests')) {
            return false;
        }
        $until = self::returnUntil($o);
        if (! $until || $until->isPast()) {
            return false;
        }

        return ! DB::table('return_requests')->where('order_id', $o->id)->whereIn('status', self::ACTIVE)->exists();
    }

    /** يُضاف لبيانات الطلب للعميل (صفحة الطلب، حسابي، التطبيق) */
    public static function forOrder(object $o): array
    {
        $returns = \App\Support\Has::table('return_requests')
            ? DB::table('return_requests')->where('order_id', $o->id)->orderByDesc('id')->get()->map(fn ($r) => self::presentReturn($r))->all() : [];
        $until = self::returnUntil($o);

        return [
            'can_cancel' => self::canCancel($o),
            'can_return' => self::canReturn($o),
            'return_until' => $until?->toIso8601String(),
            'returns' => $returns,
        ];
    }

    public static function presentReturn(object $r, bool $admin = false): array
    {
        $images = array_map(fn ($u) => url('/'.ltrim($u, '/')), json_decode($r->images ?? '[]', true) ?: []);
        $out = [
            'id' => $r->id, 'type' => $r->type, 'type_ar' => $r->type === 'exchange' ? 'استبدال' : 'إرجاع',
            'reason' => $r->reason, 'reason_ar' => self::RETURN_REASONS[$r->reason] ?? $r->reason, 'note' => $r->note,
            'items' => json_decode($r->items, true) ?: [], 'images' => $images,
            'status' => $r->status, 'status_ar' => self::RETURN_STATUS[$r->status] ?? $r->status,
            'admin_note' => $r->admin_note,
            'created_at' => CarbonImmutable::parse($r->created_at)->toIso8601String(),
            'updated_at' => CarbonImmutable::parse($r->updated_at)->toIso8601String(),
        ];
        if ($admin) {
            $o = DB::table('orders')->find($r->order_id);
            $out += ['order_id' => $r->order_id, 'number' => $o ? OrderNumber::of($o) : null, 'customer' => $o ? ['name' => $o->customer_name, 'phone' => $o->customer_phone, 'email' => $o->customer_email] : null,
                'order_total' => $o ? (float) $o->total : null];
        }

        return $out;
    }

    /** إلغاء العميل لطلبه: يرمي \RuntimeException برسالة للعميل إذا لم يعد ممكناً */
    public static function cancel(int $orderId, string $reason, ?string $note): void
    {
        $label = self::CANCEL_REASONS[$reason] ?? 'سبب آخر';
        $text = trim($label.($note ? ' — '.$note : ''));
        DB::transaction(function () use ($orderId, $text) {
            $o = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
            if (! $o || ! self::canCancel($o)) {
                throw new \RuntimeException('لا يمكن إلغاء هذا الطلب الآن لأنه دخل مرحلة التجهيز أو الشحن. تواصل معنا إذا احتجت مساعدة.');
            }
            OrderStock::$orderId = $orderId;
            OrderStock::apply(OrderStock::ofOrder($orderId), []);
            DB::table('orders')->where('id', $orderId)->update(['status' => 'cancelled', 'updated_at' => now()]
                + (\App\Support\Has::column('orders', 'cancel_reason') ? ['cancel_reason' => mb_substr($text, 0, 300)] : []));
            OrderSerials::sync($orderId);   // IMEI يرجع «في المخزون»
            DB::table('order_status_history')->insert(['order_id' => $orderId, 'from_status' => $o->status, 'to_status' => 'cancelled',
                'note' => 'ألغاه العميل: '.$text, 'created_at' => now()]);
        });
        $o = DB::table('orders')->find($orderId);
        $num = OrderNumber::of($o);
        Activity::log('order_cancelled', 'ألغى العميل الطلب #'.$num, 'order', $orderId, ['reason' => $text], $o->customer_id ? (int) $o->customer_id : null);
        Apns::later('order_status', "❌ ألغى العميل الطلب {$num}", $o->customer_name.' — '.$text, ['order_id' => $orderId, 'number' => $num]);
        try {
            app(AdminPush::class)->send("❌ ألغى العميل الطلب {$num}", $text, '/dashboard#orders/'.$orderId);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * طلب إرجاع أو استبدال
     * @param  array<int, array{id: int, qty: int}>  $items
     * @param  UploadedFile[]  $images
     */
    public static function createReturn(object $o, string $type, string $reason, ?string $note, array $items, array $images): object
    {
        if (! self::canReturn($o)) {
            throw new \RuntimeException(self::returnUntil($o)?->isPast()
                ? 'انتهت مدة الإرجاع لهذا الطلب.'
                : 'لا يمكن طلب إرجاع لهذا الطلب الآن (يوجد طلب قيد المراجعة، أو الطلب لم يكتمل بعد).');
        }
        $rows = DB::table('order_items')->where('order_id', $o->id)->get(['id', 'name_ar', 'variant_ar', 'qty'])->keyBy('id');
        $picked = [];
        foreach ($items as $i) {
            $row = $rows[(int) ($i['id'] ?? 0)] ?? null;
            $qty = (int) ($i['qty'] ?? 0);
            if ($row && $qty > 0) {
                $picked[] = ['item_id' => $row->id, 'name' => $row->name_ar.($row->variant_ar ? ' — '.$row->variant_ar : ''), 'qty' => min($qty, (int) $row->qty)];
            }
        }
        if (! $picked) {
            throw new \RuntimeException('اختر المنتج الذي تريد إرجاعه أو استبداله.');
        }
        $paths = [];
        foreach (array_slice($images, 0, 3) as $file) {
            $paths[] = app(ImageUploader::class)->store($file, 'returns', 1400);
        }
        $id = DB::table('return_requests')->insertGetId([
            'order_id' => $o->id, 'customer_id' => $o->customer_id, 'type' => $type === 'exchange' ? 'exchange' : 'return',
            'reason' => array_key_exists($reason, self::RETURN_REASONS) ? $reason : 'other', 'note' => $note ? mb_substr(trim($note), 0, 1000) : null,
            'items' => json_encode($picked, JSON_UNESCAPED_UNICODE), 'images' => $paths ? json_encode($paths) : null,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $num = OrderNumber::of($o);
        $kind = $type === 'exchange' ? 'استبدال' : 'إرجاع';
        Activity::log('return_requested', "طلب {$kind} للطلب #{$num}", 'order', (int) $o->id, ['reason' => $reason], $o->customer_id ? (int) $o->customer_id : null);
        Apns::later('order_updated', "↩️ طلب {$kind} — الطلب {$num}", $o->customer_name.' — '.(self::RETURN_REASONS[$reason] ?? ''), ['order_id' => $o->id, 'number' => $num]);
        try {
            app(AdminPush::class)->send("↩️ طلب {$kind} — الطلب {$num}", self::RETURN_REASONS[$reason] ?? '', '/dashboard#returns');
        } catch (\Throwable $e) {
            report($e);
        }

        return DB::table('return_requests')->find($id);
    }

    /** عدد طلبات الإرجاع بانتظار المراجعة (شارة القائمة في اللوحة) */
    public static function pendingCount(): int
    {
        return \App\Support\Has::table('return_requests') ? DB::table('return_requests')->where('status', 'pending')->count() : 0;
    }

    public static function statusAr(string $s): string
    {
        return CustomerAccountController::STATUS[$s] ?? $s;
    }
}
