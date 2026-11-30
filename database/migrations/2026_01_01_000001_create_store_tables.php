<?php

/*
 * متجري - قاعدة البيانات (الإصدار الأول)
 * كل المبالغ بالدينار الكويتي decimal(12,3) لأن الدينار 3 خانات عشرية،
 * والعملات الأخرى تُعرض بالتحويل من جدول currencies.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ===== 1) الإعدادات العامة =====
        Schema::create('currencies', function (Blueprint $t) {
            $t->char('code', 3)->primary();                  // KWD, SAR ...
            $t->string('name_ar');
            $t->string('symbol', 10);                         // د.ك
            $t->unsignedTinyInteger('decimals')->default(2);  // الدينار 3
            $t->decimal('rate_per_kwd', 14, 6);               // كم وحدة = 1 دينار
            $t->boolean('is_active')->default(true);
            $t->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('countries', function (Blueprint $t) {
            $t->char('code', 2)->primary();                   // KW, SA, AE, QA, OM
            $t->string('name_ar');
            $t->string('name_en');
            $t->string('dial_code', 5);                       // 965
            $t->unsignedTinyInteger('phone_length');          // عدد أرقام الجوال بدون الرمز
            $t->string('phone_pattern');                      // تعبير للتحقق من الرقم
            $t->char('currency_code', 3);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->foreign('currency_code')->references('code')->on('currencies');
        });

        Schema::create('shipping_methods', function (Blueprint $t) {
            $t->id();
            $t->char('country_code', 2);
            $t->string('name_ar');                            // توصيل عادي، توصيل سريع
            $t->decimal('price', 12, 3)->unsigned()->default(0);
            $t->decimal('free_over', 12, 3)->unsigned()->nullable();  // شحن مجاني فوق هذا المبلغ
            $t->unsignedTinyInteger('eta_min_days')->default(1);
            $t->unsignedTinyInteger('eta_max_days')->default(3);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->foreign('country_code')->references('code')->on('countries');
            $t->index(['country_code', 'is_active']);
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->json('value');
            $t->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });

        // ===== 2) العملاء =====
        // ملاحظة: ترتيب utf8mb4_unicode_ci يجعل البريد لا يفرّق بين الأحرف الكبيرة والصغيرة
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('full_name');
            $t->string('email')->unique();
            $t->char('phone_country', 2);
            $t->string('phone', 15);                          // بدون رمز الدولة: 51234567
            $t->string('password');
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamp('phone_verified_at')->nullable();
            $t->enum('status', ['active', 'blocked'])->default('active');
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
            $t->unique(['phone_country', 'phone']);           // رقم الجوال لا يتكرر في نفس الدولة
            $t->foreign('phone_country')->references('code')->on('countries');
        });

        // عناوين التوصيل (المنطقة، القطعة، الشارع، المنزل)
        Schema::create('customer_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('label')->nullable();                  // البيت، العمل
            $t->string('recipient');
            $t->string('phone', 15);
            $t->char('country_code', 2);
            $t->string('city');                               // المحافظة / المدينة
            $t->string('area');                               // المنطقة
            $t->string('block')->nullable();                  // القطعة
            $t->string('street');
            $t->string('building');                           // المنزل / المبنى
            $t->string('floor')->nullable();
            $t->string('apartment')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_default')->default(false);        // عنوان افتراضي واحد (يُضبط من التطبيق)
            $t->timestamps();
            $t->foreign('country_code')->references('code')->on('countries');
        });

        // ===== 3) المدراء =====
        Schema::create('admins', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('username')->nullable()->unique();
            $t->string('phone', 20)->nullable();              // لإرسال رمز التحقق بخطوتين
            $t->string('password');
            $t->enum('role', ['owner', 'manager', 'staff'])->default('staff');
            $t->boolean('two_factor')->default(true);
            $t->unsignedTinyInteger('failed_attempts')->default(0);  // محاولات خاطئة متتالية
            $t->timestamp('locked_until')->nullable();        // قفل مؤقت بعد محاولات كثيرة
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        // رموز لمرة واحدة: التحقق بخطوتين، استعادة كلمة المرور، تأكيد الجوال أو البريد
        Schema::create('one_time_codes', function (Blueprint $t) {
            $t->id();
            $t->enum('user_type', ['customer', 'admin']);
            $t->unsignedBigInteger('user_id');
            $t->enum('purpose', ['login_2fa', 'password_reset', 'verify_phone', 'verify_email']);
            $t->string('code_hash');                          // لا نحفظ الرمز نفسه
            $t->unsignedTinyInteger('attempts')->default(0);  // يُلغى بعد 5 محاولات خاطئة
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_type', 'user_id', 'purpose']);
        });

        // ===== 4) الكتالوج =====
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();  // أقسام فرعية
            $t->string('slug')->unique();
            $t->string('name_ar');
            $t->string('name_en')->nullable();
            $t->string('image_url')->nullable();
            $t->integer('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name');
            $t->string('logo_url')->nullable();
            $t->boolean('is_active')->default(true);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->string('slug')->unique();
            $t->string('name_ar');
            $t->string('name_en')->nullable();
            $t->text('description_ar')->nullable();
            $t->text('description_en')->nullable();
            $t->boolean('is_visible')->default(true);         // مفتاح الظهور في لوحة التحكم
            $t->boolean('is_featured')->default(false);
            $t->timestamps();
            $t->index(['category_id', 'is_visible']);
        });

        // كل منتج له خيار واحد على الأقل (اللون / السعة). السعر والمخزون على الخيار
        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('sku')->unique();
            $t->string('name_ar')->nullable();                // أزرق / 512GB
            $t->decimal('price', 12, 3)->unsigned();
            $t->decimal('compare_at_price', 12, 3)->unsigned()->nullable();  // السعر قبل الخصم
            $t->decimal('cost', 12, 3)->unsigned()->nullable();              // التكلفة (للمدير فقط)
            $t->unsignedInteger('stock_qty')->default(0);     // لا يقبل السالب
            $t->unsignedInteger('low_stock_threshold')->default(5);
            $t->unsignedInteger('weight_grams')->nullable();
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('product_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('url');
            $t->string('alt_ar')->nullable();
            $t->integer('sort_order')->default(0);
            $t->index(['product_id', 'sort_order']);
        });

        // ===== 5) السلة والكوبونات =====
        Schema::create('carts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('customer_id')->nullable()->unique()->constrained()->cascadeOnDelete();  // سلة واحدة لكل عميل
            $t->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $t) {
            $t->foreignUuid('cart_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->unsignedTinyInteger('qty');                   // 1 إلى 99 (يُضبط من التطبيق)
            $t->timestamp('added_at')->useCurrent();
            $t->primary(['cart_id', 'variant_id']);
        });

        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();                     // SALE10
            $t->enum('type', ['percent', 'fixed', 'free_shipping']);
            $t->decimal('value', 12, 3)->unsigned()->default(0);
            $t->decimal('min_order', 12, 3)->unsigned()->default(0);
            $t->decimal('max_discount', 12, 3)->unsigned()->nullable();  // حد أقصى لخصم النسبة
            $t->unsignedInteger('usage_limit')->nullable();
            $t->unsignedInteger('per_customer_limit')->default(1);
            $t->unsignedInteger('used_count')->default(0);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // ===== 6) الطلبات والدفع =====
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('order_number', 20)->nullable()->unique();   // M-1001 (يُضبط من نموذج Order بعد الحفظ: M- + (1000 + id))
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('status', ['new', 'processing', 'shipped', 'completed', 'cancelled', 'refunded'])->default('new');
            $t->enum('payment_status', ['pending', 'paid', 'failed', 'refunded'])->default('pending');
            $t->enum('payment_method', ['knet', 'card', 'cod']);
            // العملة التي اختارها العميل وسعر الصرف وقت الطلب
            $t->char('currency_code', 3);
            $t->decimal('exchange_rate', 14, 6)->default(1);
            // المبالغ بالدينار الكويتي
            $t->decimal('subtotal', 12, 3)->unsigned();
            $t->decimal('discount', 12, 3)->unsigned()->default(0);
            $t->decimal('shipping_fee', 12, 3)->unsigned()->default(0);
            $t->decimal('total', 12, 3)->unsigned();
            $t->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $t->string('coupon_code')->nullable();
            $t->foreignId('shipping_method_id')->nullable()->constrained()->nullOnDelete();
            // نسخة من بيانات العميل والعنوان وقت الطلب
            $t->string('customer_name');
            $t->string('customer_email');
            $t->string('customer_phone', 20);                 // +96551234567
            $t->char('shipping_country', 2);
            $t->json('shipping_address');
            $t->text('customer_notes')->nullable();
            $t->text('admin_notes')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('shipped_at')->nullable();
            $t->timestamps();
            $t->foreign('currency_code')->references('code')->on('currencies');
            $t->foreign('shipping_country')->references('code')->on('countries');
            $t->index(['customer_id', 'created_at']);
            $t->index(['status', 'created_at']);
            $t->index('created_at');
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            // نسخة من بيانات المنتج وقت الشراء
            $t->string('name_ar');
            $t->string('variant_ar')->nullable();
            $t->string('sku');
            $t->string('image_url')->nullable();
            $t->decimal('unit_price', 12, 3)->unsigned();
            $t->unsignedInteger('qty');
            $t->decimal('line_total', 12, 3)->unsigned();
        });

        Schema::create('order_status_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20);
            $t->text('note')->nullable();
            $t->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['order_id', 'created_at']);
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('provider', 30);                       // myfatoorah, tap, knet
            $t->string('provider_ref')->nullable();           // رقم العملية عند البوابة
            $t->enum('method', ['knet', 'card', 'cod']);
            $t->decimal('amount', 12, 3)->unsigned();
            $t->char('currency_code', 3);
            $t->enum('status', ['initiated', 'paid', 'failed', 'refunded'])->default('initiated');
            $t->json('raw_response')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'provider_ref']);
            $t->foreign('currency_code')->references('code')->on('currencies');
        });

        Schema::create('coupon_redemptions', function (Blueprint $t) {
            $t->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->primary(['coupon_id', 'order_id']);
            $t->index(['coupon_id', 'customer_id']);
        });

        // ===== 7) التسويق والسجل =====
        Schema::create('banners', function (Blueprint $t) {
            $t->id();
            $t->string('title_ar')->nullable();
            $t->string('image_url');
            $t->string('mobile_image_url')->nullable();
            $t->string('link_url')->nullable();
            $t->enum('position', ['home_slider', 'home_middle', 'category_top'])->default('home_slider');
            $t->integer('sort_order')->default(0);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('audit_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 50);                         // product.update, order.status
            $t->string('entity', 30);                         // product, order
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->json('details')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['entity', 'entity_id']);
            $t->index('created_at');
        });

        // ===== قواعد إضافية تحمي البيانات =====
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_total_check CHECK (total = subtotal - discount + shipping_fee)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_line_check CHECK (line_total = unit_price * qty)');
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_percent_check CHECK (type <> 'percent' OR value <= 100)");
        DB::statement('ALTER TABLE cart_items ADD CONSTRAINT cart_items_qty_check CHECK (qty BETWEEN 1 AND 99)');
        DB::statement('ALTER TABLE shipping_methods ADD CONSTRAINT shipping_eta_check CHECK (eta_max_days >= eta_min_days)');

    }

    public function down(): void
    {
        foreach ([
            'audit_log', 'banners', 'coupon_redemptions', 'payments', 'order_status_history', 'order_items',
            'orders', 'coupons', 'cart_items', 'carts', 'product_images', 'product_variants', 'products',
            'brands', 'categories', 'one_time_codes', 'admins', 'customer_addresses', 'customers',
            'settings', 'shipping_methods', 'countries', 'currencies',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
