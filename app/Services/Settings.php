<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * إعدادات المتجر المحفوظة في جدول settings (مفتاح ← قيمة JSON)
 * القيم الافتراضية هنا تُستخدم إذا لم يُحفظ الإعداد بعد.
 */
class Settings
{
    public const DEFAULTS = [
        'store' => [
            'name_ar' => 'متجري',
            'name_en' => 'Matjari',
            'email' => '',
            'phone' => '',
        ],
        'customer_accounts' => [
            'login_enabled' => true,      // السماح للعملاء بتسجيل الدخول
            'register_enabled' => true,   // السماح بفتح حسابات جديدة
        ],
    ];

    public function get(string $key): array
    {
        $saved = Cache::rememberForever("settings.{$key}", function () use ($key) {
            $value = DB::table('settings')->where('key', $key)->value('value');

            return $value ? json_decode($value, true) : [];
        });

        return array_merge(self::DEFAULTS[$key] ?? [], $saved);
    }

    public function set(string $key, array $value): array
    {
        $merged = array_merge($this->get($key), $value);
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($merged, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]
        );
        Cache::forget("settings.{$key}");

        return $merged;
    }

    /** الإعدادات التي يحتاجها المتجر (بدون أي بيانات خاصة بالإدارة) */
    public function public(): array
    {
        $store = $this->get('store');
        $accounts = $this->get('customer_accounts');

        return [
            'store_name' => $store['name_ar'],
            'contact_email' => $store['email'],
            'contact_phone' => $store['phone'],
            'login_enabled' => (bool) $accounts['login_enabled'],
            'register_enabled' => (bool) $accounts['register_enabled'],
        ];
    }
}
