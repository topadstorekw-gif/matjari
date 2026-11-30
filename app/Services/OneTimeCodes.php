<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * رموز لمرة واحدة (التحقق بخطوتين، استعادة كلمة المرور ...)
 * نحفظ hash الرمز فقط، والرمز ينتهي بعد 10 دقائق أو 5 محاولات خاطئة.
 */
class OneTimeCodes
{
    public const MAX_ATTEMPTS = 5;

    /** إنشاء رمز جديد وإلغاء أي رمز سابق لنفس الغرض */
    public function issue(string $userType, int $userId, string $purpose, int $minutes = 10): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('one_time_codes')
            ->where(['user_type' => $userType, 'user_id' => $userId, 'purpose' => $purpose])
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        DB::table('one_time_codes')->insert([
            'user_type' => $userType,
            'user_id' => $userId,
            'purpose' => $purpose,
            'code_hash' => hash('sha256', $code),
            'expires_at' => now()->addMinutes($minutes),
            'created_at' => now(),
        ]);

        return $code;
    }

    /** هل أُرسل رمز خلال الثواني الأخيرة؟ (لمنع الإرسال المتكرر) */
    public function sentRecently(string $userType, int $userId, string $purpose, int $seconds = 30): bool
    {
        return DB::table('one_time_codes')
            ->where(['user_type' => $userType, 'user_id' => $userId, 'purpose' => $purpose])
            ->where('created_at', '>', now()->subSeconds($seconds))
            ->exists();
    }

    /**
     * التحقق من الرمز
     *
     * @return string ok | wrong | too_many | expired
     */
    public function verify(string $userType, int $userId, string $purpose, string $code): string
    {
        return DB::transaction(function () use ($userType, $userId, $purpose, $code) {
            $row = DB::table('one_time_codes')
                ->where(['user_type' => $userType, 'user_id' => $userId, 'purpose' => $purpose])
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return 'expired';
            }

            if (! hash_equals($row->code_hash, hash('sha256', $code))) {
                $attempts = $row->attempts + 1;
                DB::table('one_time_codes')->where('id', $row->id)->update([
                    'attempts' => $attempts,
                    'consumed_at' => $attempts >= self::MAX_ATTEMPTS ? now() : null,
                ]);

                return $attempts >= self::MAX_ATTEMPTS ? 'too_many' : 'wrong';
            }

            DB::table('one_time_codes')->where('id', $row->id)->update(['consumed_at' => now()]);

            return 'ok';
        });
    }

    /** إرسال الرمز. لا توجد خدمة رسائل SMS بعد، فيُكتب في سجل الموقع (storage/logs) */
    public function deliver(string $to, string $code, string $purpose): void
    {
        // TODO: ربط مزوّد رسائل SMS أو بريد إلكتروني
        Log::info("[{$purpose}] الرمز لـ {$to}: {$code}");
    }
}
