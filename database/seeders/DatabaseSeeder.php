<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * البيانات الأساسية: العملات، الدول، الشحن، الأقسام، منتجات تجريبية، والمدير الأول.
 * آمن للتشغيل أكثر من مرة (لا يكرر البيانات).
 */
class DatabaseSeeder extends Seeder
{
    // أسعار صرف تقريبية - تُحدَّث من لوحة التحكم لاحقاً
    private const CURRENCIES = [
        ['KWD', 'دينار كويتي', 'د.ك', 3, 1],
        ['SAR', 'ريال سعودي', 'ر.س', 2, 12.2],
        ['AED', 'درهم إماراتي', 'د.إ', 2, 11.95],
        ['QAR', 'ريال قطري', 'ر.ق', 2, 11.85],
        ['OMR', 'ريال عماني', 'ر.ع', 3, 1.25],
    ];

    // نفس قواعد التحقق المستخدمة في الواجهة (js/countries.js)
    private const COUNTRIES = [
        ['KW', 'الكويت', 'Kuwait', '965', 8, '^[4569][0-9]{7}$', 'KWD'],
        ['SA', 'السعودية', 'Saudi Arabia', '966', 9, '^5[0-9]{8}$', 'SAR'],
        ['AE', 'الإمارات', 'United Arab Emirates', '971', 9, '^5[0-9]{8}$', 'AED'],
        ['QA', 'قطر', 'Qatar', '974', 8, '^[3567][0-9]{7}$', 'QAR'],
        ['OM', 'عُمان', 'Oman', '968', 8, '^[79][0-9]{7}$', 'OMR'],
    ];

    // [الدولة، الاسم، السعر، مجاني فوق، أقل أيام، أكثر أيام]
    private const SHIPPING = [
        ['KW', 'توصيل عادي', 1.5, 10, 1, 2],
        ['KW', 'توصيل سريع (نفس اليوم)', 3, null, 0, 0],
        ['SA', 'توصيل دولي', 4, 30, 3, 5],
        ['AE', 'توصيل دولي', 4, 30, 3, 5],
        ['QA', 'توصيل دولي', 4, 30, 3, 5],
        ['OM', 'توصيل دولي', 4, 30, 3, 6],
    ];

    // نفس الأقسام العشرين في الواجهة
    private const CATEGORIES = [
        ['smartphones', 'هواتف ذكية', 'Smartphones'],
        ['gaming-phones', 'هواتف الألعاب', 'Gaming Phones'],
        ['tablets', 'أجهزة لوحية', 'Tablets'],
        ['laptops', 'لابتوبات', 'Laptops'],
        ['smartwatches', 'ساعات ذكية', 'Smartwatches'],
        ['headphones', 'سماعات', 'Headphones'],
        ['phone-accessories', 'إكسسوارات الجوال', 'Phone Accessories'],
        ['chargers-cables', 'شواحن وكابلات', 'Chargers & Cables'],
        ['cameras', 'كاميرات', 'Cameras'],
        ['gaming', 'أجهزة الألعاب', 'Gaming'],
        ['screens-tv', 'شاشات وتلفزيونات', 'Screens & TVs'],
        ['appliances', 'أجهزة منزلية', 'Appliances'],
        ['home-kitchen', 'المنزل والمطبخ', 'Home & Kitchen'],
        ['men-fashion', 'أزياء رجالية', "Men's Fashion"],
        ['women-fashion', 'أزياء نسائية', "Women's Fashion"],
        ['perfumes', 'عطور', 'Perfumes'],
        ['beauty', 'الجمال والعناية', 'Beauty & Care'],
        ['toys-kids', 'ألعاب وأطفال', 'Toys & Kids'],
        ['sports', 'رياضة ولياقة', 'Sports & Fitness'],
        ['gift-cards', 'بطاقات الهدايا', 'Gift Cards'],
    ];

    // [slug، الاسم، القسم، الماركة، الصورة، ظاهر؟، الخيارات: [sku، اسم الخيار، السعر، قبل الخصم، المخزون]]
    private const PRODUCTS = [
        ['red-magic-10-pro', 'ريد ماجيك 10 برو', 'gaming-phones', 'red-magic', 'images/cat-1.webp', true, [
            ['RM10P-BLU-512', 'أزرق / 512GB', 289, 319, 6],
            ['RM10P-BLK-512', 'أسود / 512GB', 279, 309, 3],
        ]],
        ['wireless-headphones', 'سماعة لاسلكية', 'headphones', null, null, true, [['HP-WL-01', null, 17.25, null, 14]]],
        ['fast-charger-65w', 'شاحن سريع 65W', 'chargers-cables', null, null, true, [['CH-65W', null, 4.3, null, 48]]],
        ['usb-c-cable', 'كابل Type-C', 'chargers-cables', null, null, true, [['CB-TC-1M', null, 2.45, null, 2]]],
        ['smart-watch', 'ساعة ذكية', 'smartwatches', null, null, false, [['SW-01', null, 21.5, 25, 0]]],
        ['game-controller', 'يد تحكم ألعاب', 'gaming', null, null, true, [['GC-01', null, 18.7, null, 22]]],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::CURRENCIES as [$code, $name, $symbol, $decimals, $rate]) {
                DB::table('currencies')->insertOrIgnore(compact('code', 'symbol', 'decimals') + ['name_ar' => $name, 'rate_per_kwd' => $rate]);
            }

            foreach (self::COUNTRIES as $i => [$code, $ar, $en, $dial, $len, $pattern, $currency]) {
                DB::table('countries')->insertOrIgnore([
                    'code' => $code, 'name_ar' => $ar, 'name_en' => $en, 'dial_code' => $dial,
                    'phone_length' => $len, 'phone_pattern' => $pattern, 'currency_code' => $currency, 'sort_order' => $i + 1,
                ]);
            }

            if (! DB::table('shipping_methods')->exists()) {
                foreach (self::SHIPPING as $i => [$country, $name, $price, $free, $min, $max]) {
                    DB::table('shipping_methods')->insert([
                        'country_code' => $country, 'name_ar' => $name, 'price' => $price, 'free_over' => $free,
                        'eta_min_days' => $min, 'eta_max_days' => $max, 'sort_order' => $i,
                    ]);
                }
            }

            foreach (self::CATEGORIES as $i => [$slug, $ar, $en]) {
                DB::table('categories')->insertOrIgnore([
                    'slug' => $slug, 'name_ar' => $ar, 'name_en' => $en,
                    'image_url' => 'images/cat-'.($i % 2 + 1).'.webp', 'sort_order' => $i,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            DB::table('brands')->insertOrIgnore(['slug' => 'red-magic', 'name' => 'Red Magic']);

            foreach (self::PRODUCTS as [$slug, $name, $cat, $brand, $img, $visible, $variants]) {
                if (DB::table('products')->where('slug', $slug)->exists()) {
                    continue;
                }
                $productId = DB::table('products')->insertGetId([
                    'slug' => $slug, 'name_ar' => $name, 'is_visible' => $visible,
                    'category_id' => DB::table('categories')->where('slug', $cat)->value('id'),
                    'brand_id' => $brand ? DB::table('brands')->where('slug', $brand)->value('id') : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                // ربط المنتج بقسمه (المنتج قد يكون في أكثر من قسم)
                $catId = DB::table('categories')->where('slug', $cat)->value('id');
                if ($catId && Schema::hasTable('category_product')) {
                    DB::table('category_product')->insertOrIgnore(['category_id' => $catId, 'product_id' => $productId]);
                }
                foreach ($variants as $j => [$sku, $vname, $price, $compare, $stock]) {
                    DB::table('product_variants')->insert([
                        'product_id' => $productId, 'sku' => $sku, 'name_ar' => $vname, 'price' => $price,
                        'compare_at_price' => $compare, 'stock_qty' => $stock, 'sort_order' => $j,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                if ($img) {
                    DB::table('product_images')->insert(['product_id' => $productId, 'url' => $img, 'alt_ar' => $name]);
                }
            }

            DB::table('settings')->insertOrIgnore([
                ['key' => 'store', 'value' => json_encode(['name_ar' => 'متجري', 'name_en' => 'Matjari', 'email' => '', 'phone' => '', 'default_country' => 'KW', 'default_currency' => 'KWD'], JSON_UNESCAPED_UNICODE)],
                ['key' => 'payment_methods', 'value' => json_encode(['knet' => true, 'card' => true, 'cod' => true])],
                ['key' => 'customer_accounts', 'value' => json_encode(['login_enabled' => true, 'register_enabled' => true])],
            ]);

            $this->seedAdmin();
        });
    }

    /** المدير الأول: من معالج التركيب، أو من ملف .env */
    private function seedAdmin(): void
    {
        $data = config('install.admin') ?: [
            'name' => env('ADMIN_NAME', 'مدير المتجر'),
            'email' => env('ADMIN_EMAIL', 'admin@example.com'),
            'username' => env('ADMIN_USERNAME', 'admin'),
            'password' => env('ADMIN_PASSWORD', 'admin'),
        ];

        if (Admin::where('email', $data['email'])->orWhere('username', $data['username'])->exists()) {
            return;
        }

        Admin::create($data + ['role' => 'owner', 'two_factor' => false, 'is_active' => true]);
        $this->command?->info("✓ تم إنشاء المدير: {$data['username']}");
    }
}
