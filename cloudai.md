# cloudai.md — ملف استمرارية العمل (SYSTEMPOS ← دمج في لوحة التحكم)

> اقرأ هذا الملف أولاً في أي محادثة/سياق جديد. آخر تحديث: 2026-12-12.
> **أحدث حالة (12 ديسمبر 2026):** حُذف بطلب المالك: الاستلام والتوصيل، المناديب، الوردية والدرج، صفحة الحسابات والفلوس، تقرير Z والتقرير اليومي على واتساب،
> ملصقات الرف، الأسعار بالجملة، عروض الأسعار، الحجز/العربون/الطلب الخاص، الشحنات القادمة، اقتراح الطلب (migration `2027_01_02_000001_pos_cleanup_orders_shifts`). كل التقارير في صفحة واحدة
> «تقارير الشركة» (`#pos/reports/<تبويب>`، `public/js/pos/reports.js`). قبل ذلك حُذفت الصيانة وفُصل عملاء المحل عن عملاء المتجر. اقرأ docs/POS_README.md.
> **بعدها:** حُذف سعر المحل المنفصل (migration drop_pos_price)، تحرير سريع للمنتج (أيقونة القلم)، تصميم جديد لفواتير المحل، نظرة عامة أوضح في «تقارير الشركة».
> **ثم:** شاشة البيع «جميع المنتجات» + فلتر العلامة، زر دفع كامل وتحته أزرار بأسماء، «الدفع عند الاستلام» (method `cod` = مستحق على العميل)، فواتير المحل: ربح كل فاتورة + تحديد/تحديد الكل بمجموع المبيعات والأرباح + فلاتر مدفوعة/مستحقة/عند الاستلام، حذف نهائي للفاتورة (المالك)، الأرباح بدون الشحن/التوصيل، «تقارير الشركة» آخر القائمة.
> **ثم:** الأرقام التسلسلية تقبل أي رقم وتنحذف عند الإلغاء/الحذف/المرتجع؛ حُذف قسم «الجرد» وجداوله؛ لا صوت عند الضغط على منتج في البيع.
> قواعد المالك: الرد بالعربي ببساطة، بدون صور شاشة، zip فقط عند «ارسله zip»، commit + push بعد كل ميزة،
> مدخل في أول `resources/changelog.json` مع كل تحديث (الأحدث أولاً حسب التاريخ — اختبار ChangelogTest)، لا .env في git،
> لا خدمات خارجية. لا تذكر بريد/بيانات المالك في أي خدمة خارجية.

## البيئة المحلية
- المستودع `/home/user/matjari` (فرع main، origin = topadstorekw-gif/matjari). آخر commit مدفوع: `a3b2714` (المرحلتان 2 و3).
- قاعدة البيانات MariaDB (تتوقف عند إعادة تشغيل الحاوية): شغّلها بـ `mariadbd --user=mysql &` (أو `service mariadb start`).
  قاعدة التطوير `matjari_dev` (مستخدم t / كلمة t)، الاختبارات:
  `DB_CONNECTION=mysql DB_DATABASE=matjari_test DB_USERNAME=t DB_PASSWORD=t php artisan test` (آخر نتيجة 102/102).
- خادم تجريبي: `php artisan serve --port=8099` (APP_URL=http://127.0.0.1:8099). دخول تجريبي للمتصفح: ملف مؤقت
  `routes/zz_devlogin.php` (مستثنى في .git/info/exclude) + سطر في routes/web.php:
  `if (is_file(__DIR__.'/zz_devlogin.php')) require __DIR__.'/zz_devlogin.php';` — **احذف السطر من web.php قبل أي commit**.
  الرابط `/__devlogin` يدخل كمالك (owner@x.com) ويحوّل إلى /systempos (غيّره إلى /dashboard عند الدمج).
- سكربتات Playwright في المجلد المؤقت scratchpad (p23.cjs) — لا تُرسل صور للمالك.

## ما تم (مدفوع على GitHub)
- المرحلة 1: المخزون، الموردين، المشتريات، الجرد، الباركود، الحركات (migration 2026_12_27_000001_systempos_phase1).
- المرحلة 2: الحسابات + دفتر pos_ledger، المصاريف، الأرباح، التقارير، رأس المال، تقرير Z، واتساب يومي، الإعدادات (2026_12_28_000001).
- المرحلة 3: شاشة البيع، الدفع، الإيصال /r/{key}، العملاء والآجل، الورديات، الكاشير PIN، سجل النشاط (2026_12_28_000002).
- الواجهات الخلفية: `app/Http/Controllers/Systempos/*`, `app/Services/Systempos/*`, `routes/systempos.php` (تحت admin.php ← /api/admin/systempos و /api/mobile/admin/systempos).
- الواجهة الحالية المنفصلة: `public/SYSTEMPOS/` (pos.js pos.css pos-money.js pos-sell.js pos-sales.js scanner.js barcode.js vendor/zxing)
  + `resources/pages/systempos.html` + `systempos-login.html` + `Systempos\PageController` على GET /systempos.
- التوثيق: `SYSTEMPOS/README.md`, `SYSTEMPOS/API.md`, `docs/POS_PLAN.md`, قسم في CLAUDE.md.

## عمل المرحلة 4 (غير مدفوع بعد — ملفات محلية)
- `database/migrations/2026_12_29_000001_systempos_phase4.php`: pos_sales.due_date/pickup_status/delivery json/delivery_fee/ready_at/delivered_at
  + index(status,kind)، product_variants.reserved_qty، orders.pickup_ready_at، جدول pos_price_batches. (شُغّلت محلياً قبل الانقطاع.)
  **مخطط إضافته (لم يُنفَّذ):** جدول pos_couriers (name, phone, fee, is_active) + pos_sales.courier_id (FK nullOnDelete) داخل نفس الملف،
  ثم `migrate:rollback --step=1` و `migrate` محلياً. تحقق أولاً هل الـ rollback حدث (`php artisan migrate:status`).
- `Inventory::LATEST = 'pos_price_batches'` (غيّره لآخر جدول جديد إذا أُضيف جدول: مثلاً يبقى pos_price_batches لأن pos_couriers يُنشأ قبله).
- `app/Services/Systempos/Orders.php`: create (reserve/later/special/delivery/quote — العربون kind deposit، الحجز يخصم المخزون حركة 'reserve'
  ويزيد reserved_qty، الطلب الخاص يقبل أسطر حرة بدون variant، التوصيل عنوان + delivery_fee، quote رقم QT-xxxxx بلا مخزون/دفع)،
  reserved(), deposit(), ready(), deliver() (تحصيل الباقي أو آجل، الخاص يُخصم الآن، status completed)، markConverted().
  ملاحظة: «later» حالياً يشترط الدفع الكامل — **المطلوب الجديد: السماح بدفع جزئي للاستلام من المحل** (المبلغ المدفوع/المتبقي).
- `Sales::void` عُدّل: يرجع المخزون للمكتمل أو للحجز المفتوح (unreserve) ويُنقص reserved_qty.
- `OrderKindsController`: create (من SaleController::store عند kind≠sale، يدعم quote_id)، index (GET pickups: طلبات المحل المفتوحة +
  طلبات الموقع بـ shipping_address like '%"pickup":true%')، quotes، deposit، ready (واتساب wa.ready)، deliver، onlineReady، onlinePicked.
- `PriceController`: preview/apply/batches/undo لتغيير الأسعار بالجملة (price أو pos_price؛ نسبة/مبلغ/ثابت/هامش/مسح، تقريب، نطاق قسم/علامة/بحث/منتجات/all)
  + shelf (ملصقات رف بـ QR لرابط المنتج). `ProductController::flushStore` أصبحت public static.
- `ProductController` (systempos): حقل pos_price في الحفظ، و full() يرجع pos_price و reserved.
- `SaleController::whatsapp`: رقم مفقود ← ValidationException fields.phone.
- **لم تُكتب المسارات بعد** في routes/systempos.php. المطلوب إضافتها داخل مجموعة SystemposReady:
  - للجميع (cashier مسموح بـ pickups و sales): `GET pickups`, `GET quotes`, `POST sales/{id}/deposit`, `POST sales/{id}/ready`,
    `POST sales/{id}/deliver`, `POST pickups/online/{id}/ready`, `POST pickups/online/{id}/picked`.
  - مالك/مدير: `POST prices/preview`, `POST prices/apply`, `GET prices/batches`, `POST prices/batches/{id}/undo`, `POST labels/shelf`, couriers CRUD.
  - في SaleController::store بعد Sales::complete: إذا `quote_id` ← `Orders::markConverted($quote, $id)`.
- لم تُكتب اختبارات المرحلة 4 بعد (أضفها في tests/Feature/SystemposSellTest.php أو ملف جديد).

## الطلب الجديد من المالك (الأهم — المهمة الحالية)
دمج **كل** ميزات SYSTEMPOS داخل لوحة تحكم المتجر `/dashboard` (public/dashboard.html + public/js/dashboard*.js + public/css/dashboard.css):
1. نفس تصميم لوحة التحكم، ومتوافق مع الجوال 100%. **لا تحذف أي ميزة موجودة في اللوحة ولا تغيّر سلوكها**.
2. **صفحة المنتجات = صفحة لوحة التحكم الحالية** (dashboard-products.js)، واحذف تصميم منتجات SYSTEMPOS. أضف لمحرر منتجات اللوحة ما ينقصه:
   الباركود، التكلفة (للمالك/المدير)، سعر المحل pos_price، خدمة بدون مخزون is_service، حركة المخزون/سجل السعر، تعديل الكمية بسبب.
   انتبه: Admin\ProductController::index يخفي المنتجات `in_dashboard=false` (سطر ~49) — بعد الدمج يجب إظهارها (فلتر «للمحل فقط»/مخفية) حتى لا تضيع.
3. **أيقونة نقطة البيع في الشريط العلوي (header .top)** تفتح شاشة البيع: اختيار/إضافة عميل، اختيار المنتجات، الدفع كاش أو كي نت (أو مقسّم/آجل)،
   **المبلغ المدفوع والمتبقي**، وطريقة الاستلام: **في المحل الآن / استلام من المحل لاحقاً / توصيل مع مندوب** (اختيار المندوب + رسوم + عنوان).
   الربط: الآن = kind sale (المتبقي = آجل)، استلام لاحقاً = kind later (دفع جزئي مسموح = عربون)، توصيل = kind delivery + courier_id.
4. **قاعدة بيانات واحدة و API واحد** (موجود: admin/systempos ضمن routes/admin.php يعمل للويب وتطبيق الآيفون ControlAppAdmin).
5. **قسم الطلبات يعرض طلبات المتجر + مبيعات نقطة البيع معاً** (union). لا تكسر تطبيق الإدارة: أضف مبيعات المحل فقط مع باراميتر `with_pos=1`
   ترسله اللوحة (Admin\OrderController::index). صف المحل يفتح تفاصيل فاتورة المحل. فلتر المصدر: الكل/المتجر/نقطة البيع.
6. خيار إرسال الفاتورة: واتساب أو لا (للمحل)، و واتساب + بريد لطلبات المتجر (زر في صفحة الطلب).
7. كل الصفحات: البيع، فواتير المحل، اليوم، الأرباح، المصاريف، الحسابات والفلوس، رأس المال، تقرير Z، الإعدادات، الكاشيرية وسجل النشاط،
   المشتريات، الموردين، الجرد، حركة المخزون، ملصقات الباركود، الوردية والدرج، عملاء المحل والآجل، الاستلام من المحل، عروض الأسعار،
   تغيير الأسعار بالجملة، ملصقات الرف — كلها داخل اللوحة.
8. إكمال باقي المراحل المتفق عليها داخل اللوحة (أدناه).
9. **في النهاية احذف مجلد public/SYSTEMPOS وصفحات /systempos** (systempos.html, systempos-login.html, PageController، المسار) وحوّل /systempos إلى /dashboard#pos.
   (يبقى مجلد التوثيق SYSTEMPOS/README.md و API.md أو انقله إلى docs/ — قرار: انقله إلى docs/POS_README.md و docs/POS_API.md.)
10. الكود نظيف ولا يبطئ المتجر أو تطبيق المتجر: **تحميل كسول** لملفات نقطة البيع في اللوحة فقط عند فتحها.

## خطة التنفيذ المعتمدة (تصميمي)
- ملفات جديدة: `public/js/pos/core.js` (runtime مأخوذ من public/SYSTEMPOS/pos.js: $, esc, money, Api بـ fetch خاص يضيف X-POS-User/X-POS-Register
  وبادئة `admin/systempos/`، sheet, toast, confirmBox, fieldErrors, busy, fl, tgl, formData, emptyState, skeleton، views المخزون: purchases/purchase/
  suppliers/supplier/counts/count/movements/labels — **بدون** Products/Product/productForm؛ عند منتج غير موجود: رسالة + زر يفتح صفحة منتجات اللوحة)،
  `public/js/pos/money.js` و `sell.js` و `sales.js` (من pos-money/pos-sell/pos-sales) و `orders.js` (المرحلة 4: الاستلام، عروض الأسعار، الأسعار بالجملة،
  ملصقات الرف، المناديب)، ونقل `scanner.js` و `barcode.js` إلى public/js/pos/ و zxing إلى public/vendor/zxing/.
- `public/css/pos.css`: كل قواعد pos.css مسبوقة بـ `.pz` (حاوية نقطة البيع) — المتغيرات نفس أسماء اللوحة (--bg --card --fg --mut --line --soft --navy --org ...)،
  عرّف داخل .pz: --btnb, --rad:10px, --safe-*؛ الأزرار بشكل اللوحة (radius 19px). احذف الشريط السفلي (tabs) وقائمة rail الخاصة.
- `public/js/dashboard-pos.js` (صغير، يُحمَّل دائماً): يضيف مجموعة «نقطة البيع» في القائمة الجانبية (`data-v="pos" data-pos="<page>"`)، زر الأيقونة في
  header.top، قسم `<section id="pos" class="view pz">` (رأس .head فيه h2 + .tools للأزرار + زر رجوع)، ويحمّل core/css كسولاً عند أول فتح.
  التوجيه: hash `#pos/<page>/<id>`؛ dashboard.js view() يكتب '#pos' ثم الموجّه يكتب الصفحة الفرعية؛ أضف `pos` إلى TITLES في dashboard.js.
  `setTitle` يكتب في #ttl و h2 القسم؛ `topBtn` يضيف أزراراً في .tools.
- شاشة البيع: طبقة ملء الشاشة `.pz.pos-sell` فوق اللوحة (تُفتح من أيقونة الهيدر أو #pos/sell)، الجوال: الفاتورة شريط سفلي، الكمبيوتر عمودان.
- الأداء: لا تُضف أي سكربت نقطة بيع إلى صفحات المتجر؛ في اللوحة فقط dashboard-pos.js الصغير.

## مراحل متبقية حسب اختيار المالك (أرقام docs/POS_PLAN.md)
- 4: 59 العربون، 201 حجز قطعة، 199 ادفع الآن واستلم لاحقاً، 200 بيع مع توصيل، 101 طلب خاص بعربون، 86 عرض سعر يتحول لفاتورة،
  137 «استلم من المحل» على شاشة المحل، 66 سعر المحل ≠ الموقع، 67 تغيير الأسعار بالجملة + تراجع، 97 QR على الرف. (الخلفية شبه جاهزة)
- 5: 7 اقتراح الطلب حسب سرعة البيع، 6 أمر شراء PDF واتساب، 9 الشحنات القادمة، 10 إشعار الحجز المسبق عند وصول الشحنة، 20 Serial/IMEI،
  21 الضمان، 22 تاريخ الانتهاء، 30 شبكة المقاسات والألوان، 168 جرد مفاجئ لقسم، 198 الكمية المحجوزة، 197 «باقي 2 فقط» في المتجر.
- 6: 120 مبيعات كل كاشير، 121 الملغية والمعدّلة، 122 بيع بأقل من السعر، 166 قفل الشهر (تم في الإعدادات)، 106 ميزانية المصاريف (تمت).
- 7: 138 المناديب + صفحة المندوب، 139 تسوية كاش المندوب، 141 «المندوب في الطريق» واتساب، 142 إثبات التسليم، 140 ترتيب حسب المنطقة،
  157 التوصيل بموعد، (99 الصيانة حُذفت بطلب المالك).
- 8: 178 بحث شامل، 34 اختصارات لوحة المفاتيح (جزئياً في البيع: F2 F4 F8 F9)، 39 تكرار فاتورة (تم)، 40 ملء الشاشة، 76 المرتجع التالف
  (يحتاج شاشة مرتجع: `P.returnSale` غير موجودة بعد)، 46 الوضع الليلي (اللوحة فيها)، 43 شاشة العميل، 44 البحث بالصورة.

## مهام (Task list)
- #7 إنهاء خلفية المرحلة 4 + المناديب + الدفع الجزئي للاستلام + دمج الطلبات + إرسال الفاتورة + اختبارات.
- #8 نقل واجهة SYSTEMPOS إلى اللوحة (تحميل كسول، تصميم اللوحة، جوال).
- #9 محرر منتجات اللوحة (باركود/تكلفة/سعر محل/خدمة/سجل) + الطلبات المدمجة.
- #10 حذف /systempos و public/SYSTEMPOS، تحديث التوثيق و changelog و CLAUDE.md، اختبارات كاملة + فحص المتصفح، commit + push.
- بعدها: المراحل 5–8 داخل اللوحة.

## آخر نقطة (محدّث)
- ✅ خلفية المرحلة 4 + المناديب (pos_couriers) + الدفع الجزئي للاستلام — commit 8172309.
- ✅ الدمج في اللوحة (#8) + حذف /systempos و public/SYSTEMPOS و SYSTEMPOS/ (التوثيق نُقل إلى docs/POS_README.md و docs/POS_API.md) — commit «دمج نقطة البيع».
  الملفات: public/js/dashboard-pos.js، public/js/pos/{core,money,sell,sales,orders,scanner,barcode}.js، public/css/pos.css، public/vendor/zxing/.
  dashboard.js: TITLES.pos، window.DashView، fromHash يتجاهل pos، معالج [data-v] يتجاهل ما داخل .pz.
- ⏳ التالي (#9): محرر منتجات اللوحة: dash:open لـ #products/new و #products/<id> + preset من sessionStorage 'pe-preset' (barcode) و 'p-filter'؛
  حقول الباركود/التكلفة/سعر المحل/خدمة + سجل المخزون وتعديل الكمية؛ إظهار منتجات in_dashboard=false (فلتر)؛ ثم الطلبات الموحدة (with_pos=1) وإرسال الفاتورة.
- ثم المراحل 5–8 داخل اللوحة (js/pos/*.js جديدة لكل مرحلة).
- اختبار المتصفح: scratchpad/pz.cjs (كل الصفحات، جوال + كمبيوتر) و pzflow.cjs (توصيل مع مندوب) و dchk.cjs (باقي اللوحة).

- ✅ #9 محرر المنتجات + الطلبات الموحدة (8713410, 2894142).
- ✅ المرحلة 5 (migration 2026_12_30_000001_systempos_phase5، js/pos/stock.js، StockController، اختبار SystemposStockTest). التالي: المراحل 6–8.
- ✅ المرحلة 6 (reports/control، js/pos/control.js، اختبار SystemposControlTest). التالي: المرحلة 7 (المناديب).
- ✅ المرحلة 7 (migration systempos_phase7، DeliveryController، js/pos/delivery.js، اختبار SystemposDeliveryTest). التالي: المرحلة 8.
- ✅ المرحلة 8 (SearchController، ImageSearch، Sales::returnItems، js/pos/extras.js، اختبار SystemposExtrasTest). **كل المراحل 1–8 مكتملة.**
- ✅ 12 ديسمبر: تصميم فاتورة الشراء الجديد (purchaseEditor بالصور)، العميل يُختار كل مرة في البيع (custCard)، الدفع: مكان (محل/عند الاستلام) + حالة (مدفوع/غير مدفوع: `unpaid`/`cod` في POST sales)، ألوان أزرار شاشة البيع.
- ✅ نافذة العميل في البيع: بحث مباشر برقم الجوال (customers?q=) + «إضافة العميل» لو غير موجود (POST customers).
- ✅ الأرقام التسلسلية: تنظيف إجباري Sales::pruneSerials (صفحة serials + بعد حذف الفاتورة + migration 2027_01_06_000001_pos_serials_force_cleanup) + حذف يدوي DELETE serials/{id} (المالك).
- ✅ التحرير السريع للمنتج فيه SKU (PATCH admin/products/{id}/quick ‏sku اختياري، فريد).
- ✅ عنوان التوصيل لعملاء المحل: pos_customers.address + pos_sales.customer_address (migration 2027_01_07_000001_pos_customer_address)، في POST customers و POST sales customer.address، ويظهر في الفاتورة والإيصال.
- ✅ IMEI/السيريال + مدة الكفالة وبدايتها ونهايتها في الإيصال وصفحة الفاتورة (warranty_start/warranty_months في Sales::present).
