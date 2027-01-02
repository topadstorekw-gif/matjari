# نقطة البيع API — لتطبيق إدارة المتجر (ControlAppAdmin) ولوحة التحكم

نفس الواجهات تعمل في مكانين بنفس الصلاحيات ونفس البيانات:

| من أين | الرابط الأساسي | الدخول |
|---|---|---|
| تطبيق الآيفون | `https://topadstore.com/api/mobile/admin/systempos/` | `Authorization: Bearer <token>` (أو `X-Admin-Token`) من `POST /api/mobile/auth/login` — نفس توكن التطبيق الحالي |
| صفحة الويب `/systempos` | `/api/admin/systempos/` | جلسة المدير + رأس `X-XSRF-TOKEN` |

- كل الاستجابات JSON. الأخطاء: `{ "error": { "message": "...", "fields": { "name": ["..."] }, "code": "..." } }`
  - `401` غير مسجّل، `403` لا صلاحية، `404` غير موجود، `422` بيانات غير صحيحة (`fields` لكل حقل)،
    `503` مع `code: "systempos_not_ready"` = لم يُضغط «تحديث الآن» على السيرفر بعد.
- المبالغ بالدينار الكويتي (3 منازل عشرية) كأرقام. التواريخ: `YYYY-MM-DD` للأيام، و`created_at`/`at` بتوقيت UTC (`YYYY-MM-DD HH:MM:SS`).
- **الصلاحيات:** `owner` و`manager` كل شيء. `staff`: قراءة المنتجات (بدون `cost`) + الجرد (بدون اعتماد).
  حقل `cost` وكل ما يخص التكلفة لا يُرسل للموظف أصلاً. التطبيق يقرأ `can` من `boot` ليخفي الأزرار.
- رفع صورة منتج: `POST /api/mobile/admin/media` (multipart، الحقل `file`) ← `file.id` ثم أرسله كـ `media_id` مع المنتج.

---

## البداية

### `GET boot`
أول طلب عند فتح نقطة البيع.
```json
{
  "ready": true,
  "admin": { "id": 1, "name": "صاحب المتجر", "role": "owner" },
  "can": { "see_cost": true, "edit_products": true, "purchases": true, "suppliers": true, "count": true, "apply_count": true, "delete_payments": true },
  "store": { "name": "توباد ستور", "logo": "images/store-logo.png", "currency": "د.ك" },
  "categories": [{ "id": 3, "name": "سماعات", "parent_id": null }],
  "brands": [{ "id": 1, "name": "Apple" }],
  "version": 1, "phase": 1
}
```
`ready: false` = اعرض رسالة «حدّث قاعدة البيانات من لوحة التحكم».

### ~~`GET overview`~~ — حُذفت مع صفحة «المخزون» بطلب المالك (نقطة البيع تفتح على شاشة البيع).

---

## المنتجات

شكل المنتج في القوائم:
```json
{ "id": 7, "variant_id": 9, "name": "سماعة بلوتوث", "sku": "P7-LRAXS", "barcode": "2006601413438",
  "price": 12.5, "compare_at_price": null, "cost": 7, "stock": 10, "low_stock": 5, "category": "سماعات",
  "is_visible": false, "in_dashboard": false, "is_service": false, "image": "uploads/2026/12/x.webp" }
```
- `price` = السعر الذي يدفعه العميل، `compare_at_price` = السعر قبل الخصم (إن وُجد).
- `is_visible` = **يظهر في المتجر** (false = للمحل فقط، ميزة 210). `in_dashboard` = **يظهر في لوحة التحكم** (ميزة 211). `is_service` = خدمة بدون مخزون.
- الصورة: `https://topadstore.com/` + `image`.

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `products?q=&filter=&category=&page=&per=` | القائمة (40 افتراضياً، حتى 100). `filter`: `store` `pos_only` `hidden_dash` `low` `out` `service` `no_cost` `no_barcode`. البحث بالاسم أو SKU أو الباركود. ← `{products, total, page, pages}` |
| GET | `products/lookup?code=` | بحث بالباركود أو SKU (بعد المسح) ← `{product: {...} \| null}` |
| GET | `products/{id}` | التفاصيل ← `{product}` (انظر أدناه) |
| GET | `products/{id}/history` | ← `{movements: [...], prices: [{field, field_label, old, new, source, admin, at}]}` |
| POST | `products` | منتج جديد (مالك/مدير) |
| POST | `products/{id}` | تعديل (الكمية لا تتغير هنا) |
| POST | `products/{id}/flags` | `{is_visible?, in_dashboard?}` تشغيل/إيقاف سريع |
| POST | `products/{id}/stock` | `{mode: add\|subtract\|set, qty, note}` تعديل الكمية يدوياً — `note` (السبب) إلزامي |
| POST | `products/{id}/barcode` | يولّد باركود EAN-13 داخلي ويحفظه ← `{barcode, product}` |
| GET | `barcode/new` | باركود جديد غير مستخدم (لنموذج المنتج الجديد) ← `{barcode}` |
| POST | `labels` | `{items: [{id, qty}]}` ← `{labels: [{id, name, barcode, price, compare_at_price, qty}], store}` (يولّد باركود لمن ليس له) |

**جسم إضافة/تعديل منتج:**
```json
{ "name_ar": "سماعة بلوتوث", "name_en": "", "price": 12.5, "sale_price": null, "cost": 7,
  "stock_qty": 10, "low_stock_threshold": 5, "barcode": "2006601413438", "sku": "",
  "category_id": 3, "brand_id": null, "media_id": 55,
  "is_visible": false, "in_dashboard": true, "is_service": false }
```
- `stock_qty` يُستخدم عند **الإضافة فقط** (يُسجَّل كحركة «منتج جديد» بالتكلفة). بعدها: الجرد أو `stock`.
- `sale_price` يجب أن يكون أقل من `price`. `cost` يُتجاهل للموظف.
- الباركود وSKU لا يتكرران (422 برسالة واضحة).

**`GET products/{id}` ← `product`:**
```json
{ "id": 7, "slug": "...", "name_ar": "...", "name_en": null, "variant_id": 9, "sku": "...", "barcode": "...",
  "price": 15, "sale_price": 12.5, "selling_price": 12.5, "cost": 7, "stock": 10, "low_stock_threshold": 5,
  "category_id": 3, "brand_id": null, "is_visible": true, "in_dashboard": true, "is_service": false,
  "image": "uploads/...", "media_id": 55, "store_url": "/p/...", "updated_at": "..." }
```
هنا `price` = السعر الأصلي و`sale_price` = سعر الخصم (نفس نموذج التعديل)، و`selling_price` = ما يدفعه العميل.

---

## حركة المخزون وقيمته

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `movements?type=&product=&from=&to=&page=` | 50 في الصفحة. `from`/`to` أيام بتوقيت الكويت. ← `{movements, types: [{id, label}], total, page, pages}` |
| GET | `inventory/value` | ← `{value: {cost_value, retail_value, expected_profit, units, items, missing_cost}}` (مالك/مدير) |

شكل الحركة:
```json
{ "id": 31, "product_id": 7, "product": "سماعة بلوتوث", "type": "purchase", "type_label": "فاتورة شراء",
  "change": 20, "after": 30, "unit_cost": 6.5, "ref_type": "purchase", "ref_id": 1, "ref": "PO-000001",
  "note": "PO-000001", "admin": "صاحب المتجر", "at": "2026-12-12 10:31:00" }
```
الأنواع: `purchase` `purchase_cancel` `online_order` `order_change` `count` `opening` `manual` `dashboard` `app` `new`.

---

## الموردين (مالك/مدير)

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `suppliers?q=&all=1` | ← `{suppliers: [{id, name, contact_name, phone, email, address, notes, is_active, purchases, paid, balance}], total_due}` |
| POST | `suppliers` | `{name, contact_name?, phone?, email?, address?, notes?}` |
| GET | `suppliers/{id}` | ← `{supplier, statement: [{date, kind: purchase\|payment, id, title, debit, credit, balance, due_date?}], open_purchases, methods}` (الأحدث أولاً) |
| POST | `suppliers/{id}` | تعديل + `is_active` |
| POST | `suppliers/{id}/payments` | `{amount, method: cash\|knet\|bank\|other, paid_on?, purchase_id?, note?}` ← `{message, balance}` |
| DELETE | `payments/{id}` | حذف دفعة (المالك فقط) |
| GET | `suppliers/dues` | الفواتير غير المسددة ← `{dues: [{id, number, supplier_id, supplier, purchase_date, due_date, total, paid, remaining}], overdue, total}` |

`balance` موجب = علينا للمورد. الدفعة بدون `purchase_id` تسدد أقدم فاتورة أولاً.

---

## فواتير الشراء (مالك/مدير)

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `purchases?status=draft\|received\|cancelled&supplier=&q=&page=` | ← `{purchases, total, page, pages}` — `q` = رقم الفاتورة/رقم المورد/اسم المورد/اسم المنتج/IMEI أو سيريال؛ مع `q` كل فاتورة فيها `hits: [{serial, name} \| {name, qty}]` (حتى 6) |
| POST | `purchases` | فاتورة جديدة (مسودة، أو `receive: true` للاستلام مباشرة) |
| GET | `purchases/{id}` | التفاصيل مع `items` (فيها `image`, `serials[]`, `serial_sales: {serial: {id, number} | {order: true, id, number}}` للمباع في المحل أو في طلب أونلاين), `extras`, `payments` |
| POST | `purchases/{id}` | تعديل المسودة (بعد الاستلام: `supplier_ref`, `due_date`, `notes` فقط) |
| POST | `purchases/{id}/receive` | `{pay_amount?, pay_method?}` استلام: يزيد المخزون ويحدّث متوسط التكلفة |
| POST | `purchases/{id}/cancel` | المسودة تُلغى؛ المستلمة ترجع كمياتها وتكلفتها (يُرفض إن بيعت الكمية أو عليها دفعات) |
| DELETE | `purchases/{id}` | حذف مسودة |

**جسم الفاتورة:**
```json
{ "supplier_id": 2, "supplier_ref": "INV-77", "purchase_date": "2026-12-12", "due_date": "2026-12-22", "notes": "",
  "extras": [{ "label": "شحن", "amount": 8 }, { "label": "جمارك", "amount": 2 }], "discount": 0,
  "items": [{ "product_id": 7, "qty": 10, "unit_cost": 6, "price": 12 }], "receive": false }
```
- `price` اختياري لكل بند: يحدّث سعر البيع (إذا لم يكن على المنتج خصم).
- التكلفة الفعلية لكل بند (`landed_cost`) = `unit_cost` + نصيبه من (المصاريف − الخصم) حسب قيمة البند.
- متوسط التكلفة الجديد = (الكمية الحالية × التكلفة الحالية + الكمية الواردة × التكلفة الفعلية) ÷ المجموع.

---

## الجرد
حُذف بطلب المالك (واجهات `counts*` ترجع 404، والجدولان محذوفان).

## ملاحظات لتطبيق الآيفون
- **المسح:** استخدم الكاميرا (AVFoundation / `mobile_scanner` في Flutter) وأرسل النص إلى `products/lookup` أو أضفه لفاتورة الشراء.
- **منتج غير موجود بعد المسح:** اعرض «إضافة منتج جديد بهذا الباركود» وافتح نموذج `POST products` مع `barcode` معبأ.
- **الطباعة:** `POST labels` يعطي البيانات؛ ارسم الباركود (EAN-13 إذا كان 13 رقماً صحيحاً، وإلا Code128) كما في `public/js/pos/barcode.js`.

---

## الكاشير بالرمز PIN (المرحلة 3)
- الرأس `X-POS-User: <token>` بعد الدخول، .
- إذا كان «PIN إلزامي» مفعّلاً: كل الواجهات (إلا `boot` و `pin/*`) ترجع `423` و `code: "pin_required"` ← اعرض شاشة الرمز.
- دور `cashier` يُسمح له فقط بـ: `sell/*`, `sales*`, `customers*`, `products/lookup`, `search`؛ وباقي المسارات `403`. الكاشير لا يرى `cost` أبداً.
- دور `supervisor`: كل نقطة البيع عدا `cashiers*` وحفظ `settings` ← `403` و `code: "supervisor_forbidden"`.

| الطلب | الوصف |
|---|---|
| `GET pin/status` | `{required, idle_minutes, has_cashiers, user}` |
| `POST pin/login {pin, device?}` | `{token, user{id,name,role,role_label}, idle_minutes}` — 5 محاولات خاطئة = قفل مؤقت |
| `POST pin/logout` | إنهاء الجلسة |
| `GET cashiers` / `POST cashiers {id?, name, pin?, role cashier\|supervisor\|manager, is_active, admin_id?}` | مالك/مدير (مدير = المالك فقط). الرمز: الكاشير 4 إلى 6 أرقام، المشرف والمدير 6 أرقام، ورفع الدور يحتاج رمزاً جديداً |
| `GET activity?alerts=1&action=&pos_user_id=&from=&to=&page=` | سجل العمليات |

## البيع (المرحلة 3)
| الطلب | الوصف |
|---|---|
| `GET sell/boot` | الإعدادات (rounding, below_cost, receipt, pin, credit, big_touch, show_images, returns_days)، `methods`, `kinds` (`sale` فقط)، `best` (أزرار سريعة، لم تعد الشاشة تعرضها)، `held` (عدد المعلّقة)، `supervisor`، `categories`، `brands [{id, name}]` (العلامات التي لها منتجات)، `whatsapp` |
| `GET sell/products?q=&category=&brand=&page=&per=` | (شاشة البيع تعرض **جميع المنتجات** صفحات من 60 مع تحميل المزيد عند التمرير) | منتجات البيع: `{variant_id, product_id, name, variant, sku, barcode, price, web_price, compare_at, stock, low_stock, is_service, image, cost?}` |
| `GET sell/products?group=1&…` | شاشة البيع: **بطاقة واحدة للمنتج**. المنتج بأكثر من خيار: `variant_id` و`variant` = null، `stock` المجموع، `price` أقل سعر متوفر، `from` (الأسعار تختلف)، و`options {groups:[{name, type c\|t, vals:[{id, t, c?, image?}]}], variants:[صف كامل + key مثل v1-v11], match: variant_id\|null}` (`match` = الخيار الوحيد المطابق للبحث). المنتج بخيار واحد = الصف العادي. يُباع بـ `variant_id` من `options.variants` |
| `GET sell/lookup?code=` | بالباركود/SKU (أو الرقم التسلسلي) ← `{product}` أو `null` |
| `POST sales/preview` | نفس جسم البيع ← `{subtotal, discount, rounding, total, below, saved}` |
| `POST sales` | **إتمام البيع** — `{items:[{variant_id, qty, price?, discount?, note?}], discount?, discount_reason?, payments:[{method cash\|knet\|card\|bank\|link\|credit\|cod, amount, ref?}], customer?:{phone, name, address?}, note?, client_ref, held_id?, override?, lang ar\|en}` ← `201 {sale}`. أي خصم أو سعر أقل يحتاج `discount_reason`. الكاش الزائد = الباقي `change`. `credit` يحتاج عميلاً. **`cod` (الدفع عند الاستلام)** يحتاج عميلاً ولا يحتاج تفعيل الآجل: الفاتورة تُحفظ مكتملة و`paid=0` وكل المبلغ مستحق (سطر دفع `cod` بالمبلغ)، ثم `sales/{id}/pay` عند الاستلام. **`unpaid: true`** يسمح بـ `credit`/`cod` (مستحق) حتى بدون عميل وحتى لو الآجل غير مفعّل. **`cod: true`** مع دفع كامل = مدفوعة عند الاستلام (تظهر في `pay=cod`، والقائمة تعيد `cod: true`). `client_ref` (نص فريد من الجهاز) يمنع تكرار الفاتورة عند إعادة الإرسال. البيع بأقل من التكلفة: `422 fields.below_cost` ← المشرف يعيد الإرسال بـ `override: true` |
| `POST sales/hold` · `GET sales/held` · `DELETE sales/held/{id}` | الفواتير المعلّقة |
| `GET sales?q=&status=completed\|void&pay=paid\|due\|cod&due=1&date=&from=&to=&customer_id=&page=` | القائمة: كل فاتورة فيها `items` (أول 3 أسماء)، `count` (القطع)، `lines`، `methods[]`، `cod` (دفع عند الاستلام)، `phone`، و`cost`/`profit` لمن يرى التكلفة؛ و`summary {count, total, average, due, voids, cost?, profit?}` في الصفحة الأولى (الربح = صافي المبيعات − تكلفة القطع بعد المرتجع، بدون رسوم توصيل). `pay=paid` مدفوعة بالكامل، `due` مستحقة، `cod` فواتير الدفع عند الاستلام |
| `GET sales/{id}` | التفاصيل: البنود، المدفوعات، `due`، `receipt_url` (رابط عام للعميل)، `void` |
| `POST sales/{id}/void {reason}` | إلغاء فاتورة مكتملة (مشرف) يرجع المخزون والمبلغ |
| `DELETE sales/{id}` | **المالك فقط:** حذف نهائي «من الجذور»: يعكس صافي حركات المخزون المسجّلة عليها ثم يحذفها، ويحذف الدفعات وقيود pos_ledger والأصناف والفاتورة، ويحذف أرقامها التسلسلية (المستلمة من شراء ترجع `in_stock`)؛ يبقى سطر `delete` في سجل النشاط (يرفض الأشهر المقفلة) |
| `POST sales/{id}/pay {method, amount, ref?}` | تحصيل آجل |
| `POST purchases/{id}/purge` · `POST purchases/bulk-delete {ids[]} \| {all: true, status?, q?}` | **المالك:** حذف فاتورة شراء نهائياً بأي حالة (يرجع المخزون والتكلفة، يحذف دفعات المورد وقيودها والسيريالات غير المباعة) |
| `POST sales/{id}/thanks {amount, phone?, pdf?: bool, paper?: 80\|a4}` | رسالة «تم استلام المبلغ، شكراً لك» بعد التحصيل (مع PDF الفاتورة أو نص فقط) ← `{sent}` أو `{wa_link}` |
| `POST customers/{id}/thanks {amount, sale_ids?[], pdf?, paper?}` | نفسها لتحصيل آجل العميل (`customers/{id}/pay` يرجع `sale_ids`, `due_left`) |
| `POST sales/bulk-delete {ids[]} \| {all: true, q?, status?, pay?, from?, to?}` | **المالك:** حذف نهائي جماعي (نفس فلتر القائمة مع all) ← `{deleted, failed, message}` |
| `POST sales/{id}/whatsapp {phone?, paper?: 80\|a4}` | إرسال الفاتورة (PDF بالحجم المختار إن أمكن، والرابط يحمل `?paper=a4`) ← `{sent}` أو `{wa_link}` لفتح واتساب يدوياً. `phone` رقم دولي كامل (مع رمز الدولة) |
| `GET sales/{id}/pdf?paper=a4` | PDF (80mm أو A4) |
| **التوصيل مع «عند الاستلام»** | `POST sales` مع `cod: true` يقبل `delivery: {enabled: true, fee, cost?}` — `fee` رسوم على العميل تُضاف إلى `total` وتظهر في الإيصال، `cost` أجرة المندوب على المحل (فارغة = من الإعدادات `shipping.kw.courier_cost`) لا تظهر للعميل. `sell/boot` ‏`settings.delivery {fee, cost}` = القيم الافتراضية. الفاتورة: `delivery_fee` للكل، `delivery_cost` و`profit` (بعد الأجرة) لمن يرى التكلفة. `reports/profit` ‏`delivery {count, charged, cost, net}`. الطلبات الأونلاين: `orders.delivery_cost` يُحفظ عند الطلب، ويُعدّل بـ `PUT /api/admin/orders/{id}/delivery-cost {delivery_cost}` (المالك/المدير) |
| الإيصال العام | `GET /r/{key}?print=1&paper=80\|58\|a4&lang=ar\|en\|both` و `/r/{key}/pdf?paper=a4` — `paper=a4` يعرض قالب A4 (`pos-invoice-a4`) |

## العملاء والآجل
| الطلب | الوصف |
|---|---|
| `GET customers/lookup?phone=` | `{customer}` (مشتريات المحل والآجل فقط) أو `{customer: null}`. عملاء المحل منفصلون تماماً عن حسابات المتجر وطلبات الموقع |
| `GET customers?q=&due=1&page=` | القائمة مع `due` و`due_total` |
| `POST customers {id?, phone, name?, email?, notes?}` | حفظ |
| `GET customers/{id}` | الملف + `sales`, `orders`, `products` |
| `GET customers/{id}/statement` | كشف حساب `{rows[{date,label,debit,credit}], balance}` |
| `DELETE customers/{id}` · `POST customers/bulk-delete {ids[]} \| {all: true, q?, due?}` | **المالك:** حذف ملف العميل (الفواتير تبقى باسمه ورقمه) ← `{deleted}`. `GET customers` فيه `all_count`, `due_count` |
| `POST customers/{id}/pay {amount, method}` | تحصيل يسدد الأقدم أولاً |
| `POST customers/{id}/remind` | تذكير واتساب |

## «تقارير الشركة» والمصاريف (مالك/مدير)
صفحة واحدة في اللوحة `#pos/reports/<overview|today|profit|products|invoices|capital|control>` تستخدم هذه الواجهات.
كل التقارير تقبل `?format=csv` أو `?format=pdf` للتصدير.

| الطلب | الوصف |
|---|---|
| `GET reports/today` | شاشة اليوم: `today` (مثل profit)، `yesterday`، `hours[24]`، `top`، `recent`، `methods`، `receivables`، `expenses_due`، `low_stock` |
| `GET reports/profit?from=&to=` | `{pos{}, online{}, revenue, cogs, gross_profit, fees, expenses, expenses_by_category, net_profit, margin, net_margin, missing_cost, days[]}` — رسوم الشحن/التوصيل لا تدخل في الربح (لا تُضاف ولا تُخصم) |
| `GET reports/breakdown?from=&to=&by=product\|category\|brand\|source` | `{rows[{name, qty, revenue, cost, profit, margin, color red\|yellow\|green, share}], margin_colors}` |
| `GET reports/invoices?from=&to=&source=all\|pos\|online&page=` | ربح كل فاتورة/طلب |
| `GET expenses?status=paid\|due\|overdue&category_id=&from=&to=&page=` | `{expenses, sum, due{total, overdue, soon}}` |
| `POST expenses` (multipart مع `image`) · `POST expenses/{id}` · `DELETE expenses/{id}` | `{title, amount, category_id?, spent_on, status paid\|due, due_date?, account_id, repeat none\|weekly\|monthly\|yearly, note?, image?, remove_image?}` |
| `POST expenses/{id}/pay {account_id, paid_on?, amount?}` | دفع مستحق (+ إنشاء التالي للمتكرر) |
| `GET expense-categories?month=YYYY-MM` · `POST expense-categories {id?, name, monthly_budget?, is_active}` | الميزانية |
| `GET settings` · `PUT settings {...}` | إعدادات نقطة البيع (مفاتيح PosConfig؛ `locked_until` للمالك؛ `home_layout` = `list` القائمة \| `tiles` المربعات — شكل رئيسية لوحة التحكم، ويرجع في `GET /api/admin/overview` ‏`layout`، والذي يقبل أيضاً `from`/`to` (Y-m-d) ويرجع `pos_customers`/`pos_customers_prev`/`customers_prev`) |

إشعارات الآيفون الجديدة (APNs): `pos_sale` (كل بيعة، اختياري) و `pos_alert` (خصم كبير، إلغاء، بيع بخسارة).

## المرحلة 4 — حُذفت
كل واجهات الحجز/الاستلام/التوصيل/المناديب/عروض الأسعار/الأسعار بالجملة/ملصقات الرف (`pickups`, `quotes`, `couriers`, `deliveries`, `prices/*`, `labels/shelf`, `sales/{id}/deposit|ready|deliver|out|proof`, `shifts*`, `ledger`, `money`, `reports/day`, `reports/cashflow`, `reports/daily/send`, `incoming`, `reorder`, `counts*`) حُذفت وترجع 404. `POST sales` يقبل البيع العادي فقط.

## المرحلة 5: الشراء الذكي والأرقام التسلسلية والضمان والمقاسات

| الطريقة | المسار | الجسم / الرد |
|---|---|---|
| POST | `purchases/{id}/order` (مالك/مدير) | `{expected_at?}` ← status `ordered` + `share_url` |
| GET | `purchases/{id}/pdf` · عام `GET /po/{key}` | أمر شراء PDF (بدون التكلفة الإضافية) |
| POST | `purchases/{id}/receive` | يقبل أيضاً `lines:[{id, serials[]}]`؛ الرد فيه `waiting[]` (الحجز المسبق أونلاين للمنتجات) |
| GET | `serials?q=` | الرقم ← المنتج، الحالة in_stock/sold/returned، الشراء، الفاتورة، `warranty_until`, `in_warranty`. يشغّل التنظيف الإجباري `Sales::pruneSerials` قبل العرض |
| DELETE | `serials/{id}` | حذف رقم تسلسلي وضمانه (المالك) |
| ~~GET~~ | ~~`expiry`~~ | **حُذفت بطلب المالك** (صفحة تاريخ الانتهاء) |
| GET | `products/{id}/grid` · POST `products/{id}/grid` `{option1[], option2[]}` · POST `products/{id}/grid/cells` `{cells:[{id, stock, price, barcode, is_active}]}` | شبكة الخيارات |

- `sales` بنود: `serials[]` (إلزامي بعدد الكمية للمنتج `track_serial`) — الرد فيه `serials` و `warranty_until` و `warranty_start` (يوم البيع) و `warranty_months` لكل سطر، وتظهر في الإيصال.
- منتج اللوحة (`admin/products`): `track_serial`, `warranty_months`، والرد فيه `incoming_qty`, `options`. القائمة فيها `cost` و`sees_cost` للمالك/المدير، و`capital {value, units, missing_cost}` = رأس مال كل المنتجات المطابقة (كل الصفحات؛ null للموظف).
- `PATCH admin/products/{id}/quick {price, sale_price?, cost?, stock_qty, sku?}` (مالك/مدير) — التحرير السريع؛ يسجّل حركة المخزون وسجل السعر. `sku` (أحرف إنجليزية وأرقام و . _ -، فريد؛ الفارغ يبقي الحالي). **لا يوجد سعر محل منفصل**: سعر البيع في المحل = سعر المتجر.
- `settings/public.low_stock_max` (1–20، افتراضي 5).

## المرحلة 6: الرقابة (مالك/مدير)
`GET reports/control?from=&to=` ← `cashiers[] {name, count, total, average, discount, off_total, discounted, refunded, voids, voids_total, profit}`,
`voids[] {id, number, total, void_reason, voided_at, cashier, voided_by}`, `refunds[]`, `activity[]` (held.delete, return, drawer),
`discounts[] {number, cashier, list_total, total, off, pct, reason}`, `below[] {… items[{name, price, cost}], loss}`, `totals`.
التصدير: `&format=csv|pdf&tab=cashiers|voids|discounts|below`.

## المرحلة 8: البحث والمرتجع
| الطريقة | المسار | الجسم / الرد |
|---|---|---|
| GET | `search?q=` | `groups[] {key: products|sales|orders|customers|serials|suppliers|purchases, label, items[] {title, sub, amount?, at?, href}}` (الكاشير بالـ PIN لا يرى الطلبات والموردين والمشتريات) |
| POST | `search/image` (multipart `image`) | `products[] {product_id, variant_id, name, price, stock, image, score 0–100}` |
| GET | `sell/lookup?variant_id=` | صف المنتج للبيع (لإضافته للفاتورة) |
| POST | `sales/{id}/return` | `{items:[{item_id, qty, damaged}], method: cash|knet|card|bank|link, reason}` ← `amount, refund, from_due, damaged_loss, sale` |

المرتجع: بنسبة سعر الصنف بعد الخصم، يُخصم أولاً من الآجل، السليم يرجع للمخزون (`pos_return`) والتالف يُسجَّل (`damaged`). بعد `returns.days` يحتاج مشرف.

- `GET reports/product-sales?product_id=&from=&to=` — كل مبيعات منتج (المحل + الأونلاين). `customers` فيه `no_customer_due`.

## مرفقات فاتورة الشراء
- `POST purchases/files` (multipart file: jpg/png/webp/heic/pdf ≤10MB) → `{file:{file,name,type}}`
- `GET purchases/files/{file}` — عرض الملف (للمدير)
- `POST purchases/{id}/files {attachments:[{file,name}]}` — قائمة المرفقات كاملة (حتى 10)؛ `purchase.attachments` في GET purchases/{id}

## الأجهزة المستعملة
- `GET used?q=&status=in|sold|all` → `{devices:[{id, variant_id, name, ram, serials[], available[], sold[], sold_in:{serial:{id, number}}, match[], warranty_months, price, barcode, cost?, stock, date}], summary:{count, sell, capital?}}` — مع `q` يبحث في كل الأجهزة (المتوفرة والمباعة) و`match` = السيريالات المطابقة
- `POST used {name, cost, price, qty≥1, ram?, serials?, warranty? (bool: مطفي = بدون ضمان في الفاتورة)، warranty_months? (1–120، إلزامي مع warranty=true), media_id?}` (الصورة تُرفع أولاً `POST /api/admin/media`؛ في التعديل `remove_image:true` يحذفها؛ الصف فيه `image`) (نص: سطر لكل رقم) — المالك/المدير. ينشئ منتجاً مخفياً من المتجر (is_used=true) ويدخل الكمية بسعر الشراء.
- `POST used/{id}` نفس الحقول (qty≥0؛ الزيادة تدخل بسعر الشراء، النقص تعديل يدوي) · `DELETE used/{id}`
- في البيع: `sell/products` و `sell/lookup` يرجعان `used:{ram, serials}` للأجهزة المستعملة، و`sell/lookup?code=<سيريال>` يجد الجهاز ويرجع `serial`.

## رأس المال حسب المنتج
- `GET reports/capital-products` (المالك/المدير) → `{items:[{id, name, variant, image, qty, cost|null, capital, used, ram}], total, used_total, units, missing_cost}` — كل خيار كميته > 0 (بدون الخدمات)، الأكبر رأس مال أولاً.
- `GET reports/stocktake.pdf?orientation=portrait|landscape&kind=all|new|used&q=` (المالك/المدير، throttle 20/دقيقة) → ملف PDF «جرد المخزون» A4 طولي أو عرضي، أسود فقط: # | المنتج | SKU | الكمية | سعر الشراء | سعر البيع | رأس المال (الكمية × سعر الشراء)، رأس الجدول يتكرر بكل صفحة، و«رأس المال الكامل» + عدد الأصناف والقطع في آخر صفحة. نفس فلتر وبحث تبويب رأس المال (App\Services\Systempos\StocktakePdf).

### IMEI / السيريال في المشتريات والمبيعات
- `POST purchases` و `POST purchases/{id}`: كل بند يقبل `serials[]` (نص ≤80، العدد ≤ الكمية وإلا 422 على `items.N.serials`). تُحفظ في الفاتورة وتُسجَّل في `pos_serials` عند الاستلام؛ رقم موجود «في المخزون» من فاتورة شراء أخرى ← 422.
- `GET sales?q=` يبحث أيضاً في IMEI/السيريال لبنود الفاتورة (ومنها الأجهزة المستعملة)، ومع `q` كل فاتورة فيها `hits: [{serial, name}]`.
- طلبات المتجر: `PUT /api/admin/orders/{id}/serials {items:[{id, serials[]}]}` — الرقم يصير «مباع» في `pos_serials` مربوطاً بالطلب (`order_id`)، ويرجع للمخزون عند مسحه أو إلغاء/حذف الطلب. `GET serials` فيه `order_id`, `order_number`.
