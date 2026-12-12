# cloudai.md — ملف استمرارية العمل + مرجع تطبيق إدارة المتجر

> اقرأ هذا الملف أولاً في أي محادثة جديدة. آخر تحديث: **2026-12-13** (آخر commit للمتجر: `e8b1257`).
> الهدف القادم: **تطبيق إدارة المتجر (آيفون، Flutter)** في المستودع `topadstorekw-gif/ControlAppAdmin` (Bundle ID `com.topadstore.admin`)
> يستخدم نفس واجهات لوحة التحكم ونقطة البيع الموجودة هنا (المستودع `topadstorekw-gif/matjari`). هذا الملف يجمع كل ما يحتاجه التطبيق.
> النسخة القديمة من هذا الملف (تاريخ دمج SYSTEMPOS) في سجل git قبل هذا التحديث.

## قواعد المالك (ثابتة)
- المالك لا يبرمج ويكتب بالعربي (لهجة كويتية): الرد بالعربي ببساطة.
- بدون صور شاشة للمالك في المتجر (صور الفحص لنفسك فقط). zip فقط عند «ارسله zip» (`./build.sh` ← `dist/matjari.zip`).
- commit + push بعد كل ميزة. مدخل في **أول** `resources/changelog.json` (الأحدث أولاً، `migration: true` إذا يحتاج «تحديث الآن»)، والـ commit hash في commit لاحق.
- حدّث `docs/POS_README.md` و `docs/POS_API.md` و `CLAUDE.md` وهذا الملف مع كل تغيير.
- لا `.env` ولا `routes/zz_devlogin.php` في git (احذف سطر devlogin من routes/web.php قبل الـ commit).
- لا خدمات خارجية، ولا تذكر بريد/بيانات المالك في أي خدمة خارجية.

## البيئة المحلية (للمطوّر)
- Laravel + PHP 8.3 + MariaDB. تشغيل القاعدة: `(mariadbd --user=mysql >/dev/null 2>&1 &)`.
- الاختبارات: `DB_CONNECTION=mysql DB_DATABASE=matjari_test DB_USERNAME=t DB_PASSWORD=t php artisan test` (**121/121 ناجحة**).
- قاعدة التطوير `matjari_dev` (مستخدم t / t). السيرفر: `php artisan serve --host=127.0.0.1 --port=8099`.

---

## 1) الدخول في تطبيق الإدارة (routes/mobile.php تحت `/api/mobile`)
- مجموعة api: بدون جلسة/CSRF. التوكن: `Authorization: Bearer <token>` أو `X-Admin-Token`.
- `GET info` · `POST auth/login` ← `POST auth/verify` (رمز البريد للجهاز الجديد) · `POST auth/resend` · `GET auth/me` · `POST auth/logout`
- `GET sessions` · `DELETE sessions/{id}` · `GET dashboard` · `GET sync` · `POST device` (رمز APNs) · `POST push/test`
- المالك: `GET/PUT apns`. المالك/المدير: `POST products/{id}/stock` · `PUT store-status`.
- **كل واجهات لوحة الويب** متاحة للتطبيق تحت `/api/mobile/admin/*` (نفس routes/admin.php)، ومنها نقطة البيع تحت
  **`/api/mobile/admin/systempos/*`**. الصلاحيات بـ `admin.role` (owner / manager / staff).
- إشعارات الآيفون (APNs): order_new، order_status/order_updated، low_stock، review_new، وبيعة المحل `pos_sale` (owner/manager حسب الإعدادات).

## 2) نقطة البيع — الواجهات (البادئة `/api/mobile/admin/systempos/`)
> التفاصيل الكاملة لكل جسم/رد في `docs/POS_API.md`. الأخطاء: `{error:{message, fields?}}` (422 تحقق).

**عام:** `GET boot` (الإعدادات، المتجر، `admin.role`، الصلاحيات `can.*`) · `GET overview` · `GET search?q=` (بحث شامل) · `POST search/image`.
الكاشير بالـ PIN (اختياري): `POST pin/login` ← رأس `X-POS-User` · `POST pin/logout` · `GET pin/status`.

**المنتجات والمخزون:** `GET products?q=&per=` · `GET products/lookup?code=` (باركود/SKU/IMEI) · `GET products/{id}` · `GET products/{id}/history`
· (مالك/مدير) `POST products` · `POST products/{id}` · `POST products/{id}/flags` · `POST products/{id}/stock` · `POST products/{id}/barcode` · `GET barcode/new` · `POST labels`
· `GET movements` · `GET inventory/value` · `GET/POST products/{id}/grid` (+`/cells`).
- **التحرير السريع (واجهة لوحة المنتجات):** `PATCH admin/products/{id}/quick {price, sale_price?, cost?, stock_qty, sku?}` — `sku` فريد (أحرف إنجليزية/أرقام/`. _ -`)، الفارغ يبقي الحالي.
- **سعر المحل = سعر المتجر** (لا يوجد سعر محل منفصل).

**الأرقام التسلسلية والضمان:** `GET serials?q=` (يشغّل تنظيفاً إجبارياً `Sales::pruneSerials` قبل العرض) · `DELETE serials/{id}` (المالك).
- أي رقم يُقبل عند البيع. الإلغاء/الحذف/المرتجع: الرقم المسجّل عند البيع يُحذف، والمستلم من فاتورة شراء يرجع «في المخزون».

**الموردون والمشتريات (مالك/مدير):** `GET suppliers` · `GET suppliers/dues` · `POST suppliers` · `GET/POST suppliers/{id}` · `POST suppliers/{id}/payments` · `DELETE payments/{id}` (مالك)
· `GET purchases` · `POST purchases` · `GET/POST purchases/{id}` · `POST purchases/{id}/receive` (`lines:[{id, serials[]}]`) · `/cancel` · `/order` · `GET /pdf` · `DELETE purchases/{id}` (مسودة).
- عناصر `purchases/{id}` فيها `image` (صورة المنتج) و `barcode`.

**البيع:** `GET sell/boot` (فيه `brands`) · `GET sell/products?brand=&category=&page=` · `GET sell/lookup?code=` · `POST sales/preview` · **`POST sales`**
· `POST sales/hold` · `GET sales/held` · `DELETE sales/held/{id}`.
- جسم `POST sales`: `{items:[{variant_id, qty, price?, discount?, note?, serials?[]}], discount?, discount_reason?, payments:[{method, amount, ref?}],
  customer?:{phone, name?, address?}, note?, client_ref, held_id?, override?, lang ar|en, unpaid?, cod?}`.
- طرق الدفع `Sales::METHODS`: cash, knet, card, bank, link, credit (آجل), **cod (عند الاستلام)**. `DUE_METHODS = ['credit','cod']`.
- **مكان الدفع + حالة الدفع** (شاشة الدفع):
  - في المحل + مدفوع ← دفع عادي. في المحل + غير مدفوع ← `unpaid: true` + `{method:'credit'}`.
  - عند الاستلام + غير مدفوع ← `unpaid: true` + `{method:'cod'}`. عند الاستلام + مدفوع ← `cod: true` + دفع كامل (يُسجّل سطر `cod` بمبلغ 0 كعلامة).
  - `unpaid: true` يُقبل **بدون عميل** وحتى لو الآجل غير مفعّل؛ دفعة مقدمة اختيارية كسطر cash قبله.
- `client_ref` فريد من الجهاز يمنع تكرار الفاتورة. البيع بأقل من التكلفة: `422 fields.below_cost` ← المشرف يعيد بـ `override: true`.
- المنتج `track_serial` يحتاج رقماً لكل قطعة (`items.N.serials`).

**فواتير المحل:** `GET sales?pay=paid|due|cod&status=&q=&from=&to=&page=` (لكل فاتورة: `profit`, `due`, `cod`) · `GET sales/{id}` · `GET sales/{id}/pdf`
· `POST sales/{id}/void {reason}` · `DELETE sales/{id}` (**حذف نهائي — المالك**) · `POST sales/{id}/pay {method, amount, ref?}` (تحصيل)
· `POST sales/{id}/return {items:[{item_id, qty}], method}` · `POST sales/{id}/whatsapp {phone?, paper?: '80'|'a4'}` (رقم دولي كامل؛ يرجع `sent` أو `wa_link`) · `GET sales/{id}/pdf?paper=a4`.
- `GET sales/{id}` ‏`sale.customer = {id, name, phone, address}`، ولكل سطر: `serials[]`, `warranty_until`, `warranty_start` (يوم البيع), `warranty_months`.
- الإيصال العام: `GET /r/{key}` (HTML، `?print=1&paper=80|58|a4&lang=ar|en|both`) و `/r/{key}/pdf` (`?paper=a4` = قالب A4 الجديد `pos-invoice-a4`) — يعرض العميل وعنوان التوصيل، و IMEI/السيريال، ومدة الكفالة وبدايتها ونهايتها.

**عملاء المحل والآجل** (منفصلون تماماً عن عملاء المتجر): `GET customers?q=&due=1&page=` (بحث مباشر بالرقم/الاسم؛ لكل عميل `address`, `due`, `count`)
· `GET customers/lookup?phone=` · `POST customers {phone, name?, address?, email?, notes?}` (إضافة/تعديل) · `GET customers/{id}` · `GET customers/{id}/statement`
· `POST customers/{id}/pay` · `POST customers/{id}/remind` (واتساب).
- الجوال: 8 أرقام = الكويت (يُخزّن `965xxxxxxxx`)، أو دولي كامل. العنوان يُنسخ على الفاتورة وقت البيع (`pos_sales.customer_address`).

**الفلوس والتقارير (مالك/مدير):** `GET accounts` · `GET/POST expenses` · `POST expenses/{id}` · `/pay` · `DELETE expenses/{id}` · `GET/POST expense-categories`
· `GET reports/profit?from=&to=` · `reports/today` · `reports/breakdown?by=&source=` (لكل منتج `image`) · `reports/invoices` · **`reports/product-sales?product_id=&from=&to=`** (كل مبيعات منتج) · `reports/control` · `reports/capital` · `reports/expenses-export`
· `GET/PUT settings` · `GET/POST cashiers` · `GET activity`.
- **الأرباح = نقطة البيع + المتجر الأونلاين:** المبيعات (المحل: الإجمالي − المرتجع؛ الأونلاين: المنتجات بعد الخصم **بدون الشحن/التوصيل**) − التكلفة (وقت البيع، وإلا متوسط التكلفة).
  الصافي = الإجمالي − رسوم الدفع − المصاريف. الفاتورة غير المدفوعة يُحسب ربحها يوم البيع. إعداد `online_profit`: all | completed.

## 3) ما حُذف بطلب المالك (لا تضفه في التطبيق)
الصيانة، الاستلام والتوصيل، المناديب، الوردية والدرج، صفحة الحسابات، تقرير Z والتقرير اليومي، ملصقات الرف، الأسعار بالجملة، عروض الأسعار،
الحجز/العربون، الشحنات القادمة، اقتراح الطلب، **الجرد** (جداوله حُذفت)، سعر المحل المنفصل، **صفحة تاريخ الانتهاء** (وخانتها في استلام الشراء). كل فاتورة `kind=sale` فقط.

## 4) سلوك الواجهة في لوحة الويب (ليكون التطبيق مثلها)
- شاشة البيع: جميع المنتجات + فلتر الأقسام والعلامة التجارية؛ زر «دفع» بعرض كامل وتحته: تراجع (أزرق)، خصم على الفاتورة (أخضر)، تعليق (أصفر)، المعلّقة (برتقالي)، مسح (أحمر).
- **العميل لا يُحفظ:** كل دخول لشاشة البيع يبدأ بدون عميل. نافذة العميل: بحث مباشر بالرقم، وإن لم يوجد (8 أرقام) «إضافة العميل» بالاسم وعنوان التوصيل.
  بطاقة العميل: زرقاء «إضافة عميل» بدون عميل، وخضراء بالاسم والرقم والعنوان و«تغيير» بعد الاختيار.
- شاشة الدفع: «مكان الدفع» (في المحل / عند الاستلام) + «حالة الدفع» (مدفوع / غير مدفوع)، ثم طريقة الدفع (كاش، كي نت، بطاقة، مقسّم). «غير مدفوع» لا يفتح نافذة العميل.
- لا صوت عند الضغط على منتج (الصوت عند مسح الباركود فقط).
- فاتورة الشراء: بطاقات منتجات بالصور، بحث مباشر، كمية ±، تكلفة، سعر بيع جديد، هامش الربح، ملخص الربح المتوقع.
- فواتير المحل: ربح كل فاتورة، تحديد/تحديد الكل بمجموع المبيعات والأرباح، فلاتر الكل/مدفوعة/مستحقة/عند الاستلام/ملغاة.
- **بعد إتمام البيع لا انتقال للفاتورة:** نافذة «تم البيع» فيها صندوق «إرسال الفاتورة على واتساب»: الحجم (إيصال 80mm / ورقة A4)، رقم العميل مع **رمز الدولة**، زر إرسال؛ إرسال تلقائي إذا خيار واتساب مفعّل والعميل له رقم. زر «طباعة» بالحجم المختار.
- **رمز الدولة** في كل حقول جوال العملاء (قائمة: الكويت 965 افتراضياً، السعودية 966، الإمارات 971، البحرين 973، قطر 974، عُمان 968، مصر 20، الهند 91…)، والرقم يُرسل دولياً كاملاً.
- صفحة الفاتورة: طباعة 80mm / A4، PDF / PDF A4، واتساب. تحت كل منتج IMEI/السيريال وشارة «كفالة 12 شهر · من … إلى …» (خضراء داخل الكفالة).

## 5) migrations تحتاج «تحديث الآن» على السيرفر
systempos_phase1…phase5، systempos_phase7، remove_repairs_split_customers، `2027_01_02_000001_pos_cleanup_orders_shifts`، drop_pos_price،
`2027_01_04_000001_pos_serials_cleanup`، `2027_01_05_000001_drop_pos_stock_counts`، **`2027_01_06_000001_pos_serials_force_cleanup`**، **`2027_01_07_000001_pos_customer_address`**.

## 6) سجل آخر التحديثات (الأحدث أولاً)
- المنتجات: فلتر `filter=has_cost` (فيها تكلفة) + `cost_summary` (القطع وقيمتها بالتكلفة وبسعر البيع)؛ القائمة تعرض التكلفة تحت السعر.
- حذف فواتير الشراء نهائياً (المالك): `POST purchases/{id}/purge` و `POST purchases/bulk-delete`؛ في التطبيق: زر حذف نهائي + تحديد/تحديد الكل في قائمة المشتريات.
- بعد التحصيل: نافذة «تم التحصيل» + رسالة شكر واتساب للعميل مع الفاتورة (80mm/A4) أو بدونها: `POST sales/{id}/thanks` و `POST customers/{id}/thanks`؛ `customers/{id}/pay` يرجع `sale_ids`, `due_left`؛ إعداد `wa.paid`.
- حذف جماعي للمالك: `POST sales/bulk-delete` و `POST customers/bulk-delete` ({ids[]} أو {all:true + فلاتر القائمة})، و `DELETE customers/{id}`؛ تصميم جديد لعملاء المحل والآجل (ملخص `all_count`/`due_count`/`due_total`). اعمل في التطبيق: تحديد متعدد + «تحديد الكل» + حذف.
- أجرة التوصيل (13 ديسمبر): `reports/profit` فيه `delivery {count, charged, cost, net}`، و`revenue` صار يشمل رسوم التوصيل المحسوبة، و`net_profit` يخصم أجرة المندوب. فاتورة المحل فيها `delivery_fee` (للكل) و`delivery_cost` (لمن يرى التكلفة)، و`profit` بعد الأجرة. تفاصيل الطلب في اللوحة: `order.delivery_cost {value, fee, net, default}` للمالك/المدير، والتعديل `PUT admin/orders/{id}/delivery-cost {delivery_cost}`. في البيع: `sell/boot` ‏`settings.delivery {fee, cost}`، و`POST sales` مع `cod: true` يقبل `delivery {enabled, fee, cost}`.
- السرعة (13 ديسمبر): لا تغيير في أي API؛ الإعدادات واستعلامات وجود الجداول صارت محفوظة في الذاكرة لكل طلب فالردود أسرع قليلاً.
- رأس المال = البضاعة الموجودة بسعر التكلفة بدون الربح (`reports/capital` ‏`equity.capital`)؛ المجموع الكامل اسمه «صافي قيمة المحل» (`equity.net_worth`). في التطبيق اعرض `equity.capital` كرأس المال.
- الفاتورتان (80mm و A4) فيهما: الإجمالي، طريقة الدفع، نوع الدفع (آجل/عند الاستلام)، المدفوع، الباقي، المتبقي، الحالة. إيصال 80mm بدون شعار.
- واتساب بعد البيع (80mm/A4، إرسال تلقائي، بدون فتح الفاتورة) + تصميم فاتورة A4 + رمز الدولة في أرقام العملاء.
- تقارير الشركة: «المستحق غير مدفوع» تحت المصاريف ← العملاء عليهم مستحقات (`customers/due`، و`no_customer_due` للفواتير بلا عميل)؛ «الأكثر ربحاً» بتصميم جديد، والضغط على المنتج ← صفحة مبيعات المنتج؛ إصلاح زر الرجوع من المنتجات.
- حذف صفحة «تاريخ الانتهاء» من نقطة البيع (والواجهة `expiry` وخانة التاريخ في استلام الشراء).
- `e8b1257` IMEI/السيريال + مدة الكفالة وبدايتها ونهايتها في الإيصال وصفحة الفاتورة.
- `7d69064` عنوان التوصيل لعملاء المحل (`pos_customers.address` + `pos_sales.customer_address`) في الفاتورة والإيصال.
- `9cf1cde` SKU في التحرير السريع للمنتج.
- `40d91df` تنظيف إجباري للأرقام التسلسلية + حذف يدوي، و«غير مدفوع» بدون عميل.
- `c614c5d` بحث العميل المباشر في البيع + إضافة العميل إن لم يوجد.
- `a16e4ae` تصميم فاتورة الشراء الجديد، العميل يُختار كل مرة، مكان/حالة الدفع (`unpaid`/`cod`)، ألوان أزرار البيع.
- `03f76e1` حذف الجرد + لا صوت عند الضغط على منتج.
- `fe1b01c` الأرقام التسلسلية تقبل أي رقم وتنحذف عند الإلغاء/الحذف/المرتجع.
- `ed03271` الدفع عند الاستلام، أرباح الفواتير، تحديد الفواتير، حذف نهائي، فلتر العلامة، بدون الشحن في الأرباح.
- قبلها: دمج SYSTEMPOS في لوحة التحكم (المراحل 1–8)، تقارير الشركة، حذف الأقسام غير المطلوبة.

## 7) تطبيق الإدارة — ترتيب العمل المقترح
1. الدخول (login/verify) وحفظ التوكن، `auth/me`، تسجيل رمز APNs بـ `POST device`.
2. الرئيسية من `GET dashboard` + `systempos/reports/today`.
3. الطلبات (`admin/orders`) وفواتير المحل (`systempos/sales`) مع التفاصيل والتحصيل والإلغاء والحذف.
4. المنتجات: البحث، التحرير السريع (`PATCH admin/products/{id}/quick` مع SKU)، المخزون بالباركود (`systempos/products/lookup`).
5. نقطة بيع: `sell/boot` + `sell/products` + `POST sales` (العميل وعنوانه، مكان/حالة الدفع، IMEI).
6. العملاء والآجل، المشتريات، التقارير والأرباح، الأرقام التسلسلية والضمان.
