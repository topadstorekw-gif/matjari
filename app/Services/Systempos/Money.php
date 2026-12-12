<?php

namespace App\Services\Systempos;

use Illuminate\Support\Facades\DB;

/**
 * الحسابات وحركة الفلوس (104، 105، 176): كل مبلغ يدخل أو يخرج يُسجَّل في pos_ledger على حساب (الدرج، كي نت، البنك…)
 * رصيد الحساب = الرصيد الافتتاحي + مجموع حركاته.
 */
class Money
{
    public const TYPES = [
        'sale' => 'بيع', 'sale_void' => 'إلغاء فاتورة', 'debt_payment' => 'تحصيل آجل', 'deposit' => 'عربون',
        'refund' => 'مرتجع', 'expense' => 'مصروف', 'supplier_payment' => 'دفع لمورد',
        'owner_withdraw' => 'سحب المالك', 'owner_deposit' => 'إيداع المالك (رأس مال)',
        'transfer_in' => 'تحويل داخل', 'transfer_out' => 'تحويل خارج', 'online_order' => 'طلب أونلاين',
        'courier' => 'تسوية مندوب', 'cash_in' => 'إدخال للدرج', 'cash_out' => 'سحب من الدرج', 'adjustment' => 'تسوية',
        'repair' => 'صيانة',
    ];

    public const KINDS = ['cash' => 'كاش', 'knet' => 'كي نت', 'card' => 'بطاقة', 'bank' => 'بنك', 'wallet' => 'محفظة', 'other' => 'أخرى'];

    /** الحساب المناسب لطريقة دفع (cash→الدرج، knet→كي نت، card→بطاقة أو كي نت، bank/link→البنك) */
    public static function accountFor(string $method): ?int
    {
        $kinds = match ($method) {
            'cash' => ['cash'],
            'knet' => ['knet', 'card', 'bank'],
            'card' => ['card', 'knet', 'bank'],
            'bank', 'link', 'other' => ['bank', 'wallet', 'other'],
            default => [],
        };
        foreach ($kinds as $k) {
            $id = DB::table('pos_accounts')->where('kind', $k)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->value('id');
            if ($id) {
                return (int) $id;
            }
        }

        return null;
    }

    public static function entry(?int $accountId, float $amount, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null, ?string $date = null, ?int $adminId = null): ?int
    {
        if (! $accountId || round($amount, 3) == 0.0) {
            return null;
        }

        return DB::table('pos_ledger')->insertGetId([
            'account_id' => $accountId, 'entry_date' => $date ?: now('Asia/Kuwait')->toDateString(), 'amount' => round($amount, 3),
            'type' => $type, 'ref_type' => $refType, 'ref_id' => $refId, 'note' => $note ? mb_substr($note, 0, 300) : null,
            'admin_id' => $adminId ?? self::adminId(), 'created_at' => now(),
        ]);
    }

    /** يحذف حركات مرتبطة بعملية (عند حذف دفعة/مصروف) */
    public static function removeRef(string $refType, int $refId): void
    {
        DB::table('pos_ledger')->where('ref_type', $refType)->where('ref_id', $refId)->delete();
    }

    /** الحسابات وأرصدتها (حتى تاريخ اختياري شاملاً) */
    public static function balances(?string $until = null, bool $all = false): array
    {
        $sums = DB::table('pos_ledger')->when($until, fn ($q) => $q->where('entry_date', '<=', $until))
            ->groupBy('account_id')->selectRaw('account_id, SUM(amount) as s')->pluck('s', 'account_id');

        return DB::table('pos_accounts')->when(! $all, fn ($q) => $q->where('is_active', true))->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->name, 'kind' => $a->kind, 'kind_label' => self::KINDS[$a->kind] ?? $a->kind,
                'opening_balance' => (float) $a->opening_balance, 'is_active' => (bool) $a->is_active, 'sort_order' => $a->sort_order,
                'balance' => round((float) $a->opening_balance + (float) ($sums[$a->id] ?? 0), 3),
            ])->all();
    }

    public static function total(?string $until = null): float
    {
        return round(collect(self::balances($until, true))->sum('balance'), 3);
    }

    private static function adminId(): ?int
    {
        try {
            return auth('admin')->id();
        } catch (\Throwable) {
            return null;
        }
    }
}
