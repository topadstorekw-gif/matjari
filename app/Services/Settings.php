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
            'email_verification' => true, // الحساب الجديد لا يعمل إلا بعد تفعيله من رابط البريد
        ],
        // البريد الصادر (SMTP) لرسائل التفعيل واستعادة كلمة المرور
        'mail' => [
            'host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '',
            'password' => '',   // مشفّرة
            'from_address' => '', 'from_name' => '',
        ],
        // حالة المتجر: إغلاق الموقع للزوار (صيانة) أو إيقاف الشراء فقط
        'store_status' => [
            'site_enabled' => true,
            'site_message' => 'نعمل على تحديث المتجر، وسنعود قريباً.',
            'purchase_enabled' => true,
            'purchase_message' => 'الطلبات متوقفة مؤقتاً. تستطيع تصفّح المنتجات وسنعود لاستقبال الطلبات قريباً.',
        ],
        // الشحن: الكويت بسعر ثابت (سريع وعادي)، وباقي الدول بالوزن (أول كيلو + كل كيلو إضافي)
        'shipping' => [
            'default_weight_kg' => 0.5,   // للمنتجات التي لم يُحدد وزنها
            'kw' => [
                'enabled' => true,
                'express_enabled' => true, 'express_price' => 3, 'express_eta' => 'خلال 3-4 ساعات',
                'standard_enabled' => true, 'standard_price' => 2, 'standard_eta' => 'خلال 24 ساعة',
                'free_over' => null,
            ],
            'countries' => [
                'SA' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null],
                'AE' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null],
                'QA' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-5 أيام عمل', 'free_over' => null],
                'OM' => ['enabled' => true, 'first_kg' => 4, 'per_kg' => 1.5, 'eta' => 'خلال 3-6 أيام عمل', 'free_over' => null],
            ],
        ],
    ];

    /** أسماء الدول للشحن */
    public const COUNTRY_NAMES = ['KW' => 'الكويت', 'SA' => 'السعودية', 'AE' => 'الإمارات', 'QA' => 'قطر', 'OM' => 'عُمان'];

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

        $status = $this->get('store_status');
        $ship = $this->get('shipping');

        return [
            'site_enabled' => (bool) $status['site_enabled'],
            'site_message' => $status['site_message'],
            'purchase_enabled' => (bool) $status['purchase_enabled'],
            'purchase_message' => $status['purchase_message'],
            // الدول المتاح الشحن لها (بالترتيب)
            'shipping_countries' => array_values(array_filter(array_keys(self::COUNTRY_NAMES), fn ($c) => $c === 'KW'
                ? ! empty($ship['kw']['enabled'])
                : ! empty($ship['countries'][$c]['enabled']))),
            'store_name' => $store['name_ar'],
            'contact_email' => $store['email'],
            'contact_phone' => $store['phone'],
            'login_enabled' => (bool) $accounts['login_enabled'],
            'register_enabled' => (bool) $accounts['register_enabled'],
        ];
    }
}
