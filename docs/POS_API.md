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

### `GET overview`
الشاشة الرئيسية.
```json
{
  "ready": true, "products": 120, "pos_only": 8, "low": 5, "out": 2, "open_counts": 1, "draft_purchases": 0,
  "recent": [ /* حركة مخزون (انظر الشكل أدناه) آخر 8 */ ],
  "value": { "cost_value": 4520.5, "retail_value": 7900, "expected_profit": 3379.5, "units": 860, "items": 112, "missing_cost": 6 },
  "dues": { "total": 130, "overdue": 0, "soon": [ /* فواتير غير مسددة لها موعد */ ] }
}
```
`value` و`dues` للمالك والمدير فقط.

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
| GET | `purchases?status=draft\|received\|cancelled&supplier=&q=&page=` | ← `{purchases, total, page, pages}` |
| POST | `purchases` | فاتورة جديدة (مسودة، أو `receive: true` للاستلام مباشرة) |
| GET | `purchases/{id}` | التفاصيل مع `items`, `extras`, `payments` |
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

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `counts` | آخر 100 جرد |
| POST | `counts` | `{kind: opening\|full\|partial, title?}` (حتى 5 جرود مفتوحة) |
| GET | `counts/{id}` | ← `{count: {..., lines: [{variant_id, product_id, name, barcode, sku, system, counted, diff, unit_cost?, diff_value?}], totals: {plus, minus, matched, value?}}}` |
| POST | `counts/{id}/items` | `{code}` أو `{product_id}` + (`add: 1` للمسح المتكرر، أو `counted: 12` للضبط، `unit_cost` للافتتاحي) ← `{item: {name, counted, system}, count}` |
| DELETE | `counts/{id}/items/{variant_id}` | حذف سطر |
| POST | `counts/{id}/apply` | `{backup: true, zero_missing?: false, force?}` اعتماد (مالك/مدير) ← `{count, stats: {up, down, zeroed}, backup, message}` |
| POST | `counts/{id}/cancel` | إلغاء |

- المسح بالكاميرا: أرسل `POST counts/{id}/items {code, add: 1}` لكل مسحة (الـ throttle يسمح 600/دقيقة).
- إذا فشلت النسخة الاحتياطية: 422 مع `fields.backup` ← اسأل المستخدم ثم أعد الطلب بـ `backup: false`.
- `zero_missing` للجرد الشامل فقط: كل منتج لم يُعد يصبح صفراً.

---

## ملاحظات لتطبيق الآيفون
- **المسح:** استخدم الكاميرا (AVFoundation / `mobile_scanner` في Flutter) وأرسل النص إلى `products/lookup` أو `counts/{id}/items` أو أضفه لفاتورة الشراء.
- **منتج غير موجود بعد المسح:** اعرض «إضافة منتج جديد بهذا الباركود» وافتح نموذج `POST products` مع `barcode` معبأ.
- **الطباعة:** `POST labels` يعطي البيانات؛ ارسم الباركود (EAN-13 إذا كان 13 رقماً صحيحاً، وإلا Code128) كما في `public/js/pos/barcode.js`.

---

## الكاشير بالرمز PIN (المرحلة 3)
- الرأس `X-POS-User: <token>` بعد الدخول، و`X-POS-Register: <اسم الجهاز>` (الوردية والدرج لكل جهاز؛ الافتراضي `main`).
- إذا كان «PIN إلزامي» مفعّلاً: كل الواجهات (إلا `boot` و `pin/*`) ترجع `423` و `code: "pin_required"` ← اعرض شاشة الرمز.
- دور `cashier` يُسمح له فقط بـ: `sell/*`, `sales*`, `customers*`, `shifts*`, `products/lookup`؛ وباقي المسارات `403`. الكاشير لا يرى `cost` أبداً.

| الطلب | الوصف |
|---|---|
| `GET pin/status` | `{required, idle_minutes, has_cashiers, user}` |
| `POST pin/login {pin, device?}` | `{token, user{id,name,role,role_label}, idle_minutes}` — 5 محاولات خاطئة = قفل مؤقت |
| `POST pin/logout` | إنهاء الجلسة |
| `GET cashiers` / `POST cashiers {id?, name, pin?, role cashier\|supervisor\|manager, is_active, admin_id?}` | مالك/مدير (مدير = المالك فقط) |
| `GET activity?alerts=1&action=&pos_user_id=&from=&to=&page=` | سجل العمليات |

## البيع (المرحلة 3)
| الطلب | الوصف |
|---|---|
| `GET sell/boot` | الإعدادات (rounding, below_cost, receipt, pin, credit, big_touch, show_images, returns_days)، `methods`, `kinds`, `best` (أزرار سريعة)، `held` (عدد المعلّقة)، `shift`، `supervisor`، `categories`، `whatsapp` |
| `GET sell/products?q=&category=&page=&per=` | منتجات البيع: `{variant_id, product_id, name, variant, sku, barcode, price, web_price, compare_at, stock, low_stock, is_service, image, cost?}` |
| `GET sell/lookup?code=` | بالباركود/SKU (أو الرقم التسلسلي) ← `{product}` أو `null` |
| `POST sales/preview` | نفس جسم البيع ← `{subtotal, discount, rounding, total, below, saved}` |
| `POST sales` | **إتمام البيع** — `{items:[{variant_id, qty, price?, discount?, note?}], discount?, discount_reason?, payments:[{method cash\|knet\|card\|bank\|link\|credit, amount, ref?}], customer?:{phone, name}, note?, client_ref, held_id?, override?, lang ar\|en}` ← `201 {sale}`. أي خصم أو سعر أقل يحتاج `discount_reason`. الكاش الزائد = الباقي `change`. `credit` يحتاج عميلاً. `client_ref` (نص فريد من الجهاز) يمنع تكرار الفاتورة عند إعادة الإرسال. البيع بأقل من التكلفة: `422 fields.below_cost` ← المشرف يعيد الإرسال بـ `override: true` |
| `POST sales/hold` · `GET sales/held` · `DELETE sales/held/{id}` | الفواتير المعلّقة |
| `GET sales?q=&status=&kind=&due=1&date=&customer_id=&shift_id=&page=` | القائمة |
| `GET sales/{id}` | التفاصيل: البنود، المدفوعات، `due`، `receipt_url` (رابط عام للعميل)، `void` |
| `POST sales/{id}/void {reason}` | إلغاء (مشرف) يرجع المخزون والمبلغ |
| `POST sales/{id}/pay {method, amount, ref?}` | تحصيل آجل |
| `POST sales/{id}/whatsapp {phone?}` | إرسال الإيصال (PDF إن أمكن) ← `{sent}` أو `{wa_link}` لفتح واتساب يدوياً |
| `GET sales/{id}/pdf` | PDF |
| الإيصال العام | `GET /r/{key}?print=1&paper=80\|58\|a4&lang=ar\|en\|both` و `/r/{key}/pdf` |

## العملاء والآجل
| الطلب | الوصف |
|---|---|
| `GET customers/lookup?phone=` | `{customer}` (ملف موحّد: المحل + الأونلاين + الآجل) أو `{suggest}` من حساب المتجر/الطلبات |
| `GET customers?q=&due=1&page=` | القائمة مع `due` و`due_total` |
| `POST customers {id?, phone, name?, email?, notes?}` | حفظ |
| `GET customers/{id}` | الملف + `sales`, `orders`, `products` |
| `GET customers/{id}/statement` | كشف حساب `{rows[{date,label,debit,credit}], balance}` |
| `POST customers/{id}/pay {amount, method}` | تحصيل يسدد الأقدم أولاً |
| `POST customers/{id}/remind` | تذكير واتساب |

## الورديات والدرج
| الطلب | الوصف |
|---|---|
| `GET shifts/current` | وردية هذا الجهاز: `{shift{..., opening, cash_payments, moves, expected}, summary}` |
| `POST shifts/open {opening_cash, note?}` | (تُفتح تلقائياً مع أول بيعة أيضاً) |
| `POST shifts/drawer {type cash_in\|cash_out, amount, note}` | إدخال/سحب |
| `POST shifts/{id}/close {counted_cash, note?, deposit_account_id?, deposit_amount?}` | ← `{expected, counted, difference, summary}` |
| `POST shifts/close-day` | إغلاق كل المفتوح + التقرير اليومي |
| `GET shifts` · `GET shifts/{id}` | السجل |

## الفلوس والأرباح (المرحلة 2 — مالك/مدير)
كل التقارير تقبل `?format=csv` أو `?format=pdf` للتصدير.

| الطلب | الوصف |
|---|---|
| `GET reports/today` | شاشة اليوم: `today` (مثل profit)، `yesterday`، `hours[24]`، `top`، `recent`، `methods`، `receivables`، `expenses_due`، `low_stock`، `open_shift` |
| `GET reports/profit?from=&to=` | `{pos{}, online{}, revenue, cogs, gross_profit, shipping_income, delivery_cost, fees, expenses, expenses_by_category, net_profit, margin, net_margin, missing_cost, days[]}` |
| `GET reports/breakdown?from=&to=&by=product\|category\|brand\|source` | `{rows[{name, qty, revenue, cost, profit, margin, color red\|yellow\|green, share}], margin_colors}` |
| `GET reports/invoices?from=&to=&source=all\|pos\|online&page=` | ربح كل فاتورة/طلب |
| `POST orders/{id}/delivery-cost {delivery_cost\|null}` | تكلفة التوصيل الفعلية لطلب أونلاين |
| `GET reports/day?date=` | تقرير Z · `POST reports/daily/send {date?}` إرساله واتساب |
| `GET reports/cashflow?from=&to=&account_id=` | التدفق النقدي |
| `GET reports/capital` | الميزانية ورأس المال |
| `GET accounts` · `POST accounts` · `POST accounts/{id}` | الحسابات `{accounts[{id,name,kind,balance,...}], total, kinds, types}` |
| `GET ledger?account_id=&type=&from=&to=&page=` · `DELETE ledger/{id}` (مالك) | حركة الفلوس |
| `POST money {type owner_withdraw\|owner_deposit\|transfer\|cash_in\|cash_out\|adjustment, amount, account_id, to_account_id?, direction?, date?, note?}` | حركة يدوية |
| `GET expenses?status=paid\|due\|overdue&category_id=&from=&to=&page=` | `{expenses, sum, due{total, overdue, soon}}` |
| `POST expenses` (multipart مع `image`) · `POST expenses/{id}` · `DELETE expenses/{id}` | `{title, amount, category_id?, spent_on, status paid\|due, due_date?, account_id, repeat none\|weekly\|monthly\|yearly, note?, image?, remove_image?}` |
| `POST expenses/{id}/pay {account_id, paid_on?, amount?}` | دفع مستحق (+ إنشاء التالي للمتكرر) |
| `GET expense-categories?month=YYYY-MM` · `POST expense-categories {id?, name, monthly_budget?, is_active}` | الميزانية |
| `GET settings` · `PUT settings {...}` | إعدادات نقطة البيع (مفاتيح PosConfig؛ `locked_until` للمالك) |

إشعارات الآيفون الجديدة (APNs): `pos_sale` (كل بيعة، اختياري) و `pos_alert` (خصم كبير، إلغاء، بيع بخسارة، فرق درج).

## المرحلة 4: الطلبات المفتوحة والاستلام والتوصيل والأسعار

### `POST sales` بأنواع إضافية (`kind`)
| kind | المعنى | ملاحظات |
|---|---|---|
| `later` | ادفع/استلم لاحقاً من المحل | العميل إلزامي، `payments` اختياري (دفع جزئي)، `due_date` اختياري |
| `delivery` | بيع مع توصيل | `delivery: {address*, area, phone, slot, notes}`، `courier_id`، `delivery_fee` (افتراضياً رسوم المندوب) |
| `reserve` | حجز قطعة بعربون | تُخصم من المخزون + `reserved_qty` |
| `special` | طلب خاص | البنود تقبل `{name, price, qty}` بدون `variant_id` |
| `quote` | عرض سعر | بدون عميل إلزامي، بدون مخزون ولا دفع، رقم `QT-xxxxx`، `due_date` = صالح حتى |

أي فاتورة (عادية أو من هذه الأنواع) تقبل `quote_id` ← يُسجَّل التحويل في العرض (`converted_to`) وفي الفاتورة (`converted_from`).
الفاتورة المفتوحة ترجع: `pickup_status` (waiting|ready|delivered), `pickup_label`, `due_date`, `delivery`, `delivery_fee`, `courier {id,name,phone}`, `left`.

| الطريقة | المسار | الجسم / الرد |
|---|---|---|
| GET | `pickups?status=all|waiting|ready&kind=later|reserve|delivery|special|online` | `orders[]` (src pos|online، items، left، courier، late) + `counts {waiting, ready, late, deposits}` |
| GET | `quotes?q=&page=` | `quotes[]` (valid_until, expired, converted) |
| POST | `sales/{id}/deposit` | `{payments:[{method, amount}]}` — دفعة/عربون |
| POST | `sales/{id}/ready` | `{notify}` ← جاهز + واتساب (`wa_link` إن لم يكن الإرسال تلقائياً) |
| POST | `sales/{id}/deliver` | `{payments[]}` ← تسليم وإتمام (الباقي غير المدفوع آجل) |
| POST | `pickups/online/{id}/ready` | طلب أونلاين للاستلام من المحل جاهز + واتساب |
| POST | `pickups/online/{id}/picked` | العميل استلم ← الطلب «مكتمل» (والدفع عند الاستلام مدفوع) |
| GET | `couriers` | `couriers[] {id, name, phone, fee, is_active, open, to_collect}` |
| POST | `couriers` (مالك/مدير) | `{id?, name, phone, fee, is_active}` |
| POST | `prices/preview` / `prices/apply` (مالك/مدير) | `{field: price|pos_price, mode: pct|amount|set|margin|clear, value, round, scope: {category_id, brand_id, q, variant_ids[], on_sale, all}, title}` |
| GET | `prices/batches` · POST `prices/batches/{id}/undo` | السجل والتراجع |
| POST | `labels/shelf` | `{items:[{variant_id}]}` ← `labels[] {name, price, compare_at, url, qr (svg)}` |

`GET sell/boot` يرجع أيضاً `couriers` (الفعّالين).

## المرحلة 5: الشراء الذكي والأرقام التسلسلية والضمان والمقاسات

| الطريقة | المسار | الجسم / الرد |
|---|---|---|
| POST | `purchases/{id}/order` (مالك/مدير) | `{expected_at?}` ← status `ordered` + `share_url` |
| GET | `purchases/{id}/pdf` · عام `GET /po/{key}` | أمر شراء PDF (بدون التكلفة الإضافية) |
| POST | `purchases/{id}/receive` | يقبل أيضاً `lines:[{id, expiry_date, serials[]}]`؛ الرد فيه `waiting[]` (المنتظرون للمنتجات) |
| GET | `incoming` (مالك/مدير) | الشحنات المطلوبة + بنودها والكمية المتبقية |
| GET | `reorder?days=30&cover=14` (مالك/مدير) | `items[] {variant_id, name, stock, incoming, sold, rate, suggest, supplier_id, last_cost}` |
| GET | `serials?q=` | الرقم ← المنتج، الحالة in_stock/sold/returned، الشراء، الفاتورة، `warranty_until`, `in_warranty` |
| GET | `expiry?days=60` | دفعات قريبة/منتهية |
| GET | `products/{id}/grid` · POST `products/{id}/grid` `{option1[], option2[]}` · POST `products/{id}/grid/cells` `{cells:[{id, stock, price, barcode, is_active}]}` | شبكة الخيارات |

- `sales` بنود: `serials[]` (إلزامي بعدد الكمية للمنتج `track_serial`) — الرد فيه `serials` و `warranty_until` لكل سطر.
- `counts` POST: `{category_id, blind}` ← جرد مفاجئ (الكمية المتوقعة والفرق مخفية حتى الإغلاق).
- منتج اللوحة (`admin/products`): `track_serial`, `warranty_months`، والرد فيه `incoming_qty`, `options`.
- `settings/public.low_stock_max` (1–20، افتراضي 5).

## المرحلة 6: الرقابة (مالك/مدير)
`GET reports/control?from=&to=` ← `cashiers[] {name, count, total, average, discount, off_total, discounted, refunded, voids, voids_total, profit}`,
`voids[] {id, number, total, void_reason, voided_at, cashier, voided_by}`, `refunds[]`, `activity[]` (held.delete, return, drawer),
`discounts[] {number, cashier, list_total, total, off, pct, reason}`, `below[] {… items[{name, price, cost}], loss}`, `totals`.
التصدير: `&format=csv|pdf&tab=cashiers|voids|discounts|below`.

## المرحلة 7: التوصيل والصيانة
| الطريقة | المسار | الجسم / الرد |
|---|---|---|
| GET | `deliveries?date=YYYY-MM-DD&courier_id=&area=` | طلبات التوصيل المفتوحة مرتبة بالمنطقة ثم الموعد: `orders[] {id, number, customer, phone, address, area, slot, date, late, today, total, left, status waiting|ready|out, courier}`, `areas[]`, `couriers[]` |
| GET | `couriers/{id}` | `courier`, `orders[]`, `cash {total, count, rows[]}` (كاش لم يُسلَّم), `settlements[]` |
| POST | `sales/{id}/out` | `{courier_id?, notify}` ← `wa_link` (العميل)، `courier_link` (تفاصيل للمندوب) |
| POST | `sales/{id}/proof` (multipart) | `name`, `photo`, `signature` ← `proof {name, photo, signature, at}` |
| POST | `sales/{id}/deliver` | يقبل أيضاً `courier_cash: true` ← الكاش يُسجَّل بطريقة `courier` حتى التسوية |
| POST | `couriers/{id}/settle` (مالك/مدير) | `{amount, note}` ← `expected, amount, diff` (حركة `courier` في حساب الكاش؛ العجز تنبيه `courier_short`) |
| GET | `repairs?status=open|all|<status>&q=&page=` | `repairs[]`, `counts`, `statuses` |
| POST | `repairs` | `{customer{phone*, name}, device*, problem*, serial, accessories, passcode, estimate, due_date, technician, note, deposit{method, amount}, notify}` |
| GET/PUT | `repairs/{id}` | التفاصيل + `logs[]` + `wa_text` / تعديل (`price`, `parts_cost` للمالك والمدير…) |
| POST | `repairs/{id}/status` | `{status: received|checking|waiting_parts|repairing|ready|delivered|cancelled, note, price, payment{method, amount}, notify}` |
| POST | `repairs/{id}/pay` | `{method, amount}` |

- `sales` بنوع `delivery` يقبل `due_date` = يوم التوصيل. الفاتورة ترجع `out_at` و `proof`.
- `reports/profit` يرجع `repairs {count, revenue, cost, profit}` (الصيانة المسلّمة تدخل المبيعات والتكلفة).

## المرحلة 8: البحث والمرتجع
| الطريقة | المسار | الجسم / الرد |
|---|---|---|
| GET | `search?q=` | `groups[] {key: products|sales|orders|customers|repairs|serials|suppliers|purchases, label, items[] {title, sub, amount?, at?, href}}` (الكاشير بالـ PIN لا يرى الطلبات والموردين والمشتريات) |
| POST | `search/image` (multipart `image`) | `products[] {product_id, variant_id, name, price, stock, image, score 0–100}` |
| GET | `sell/lookup?variant_id=` | صف المنتج للبيع (لإضافته للفاتورة) |
| POST | `sales/{id}/return` | `{items:[{item_id, qty, damaged}], method: cash|knet|card|bank|link, reason}` ← `amount, refund, from_due, damaged_loss, sale` |

المرتجع: بنسبة سعر الصنف بعد الخصم، يُخصم أولاً من الآجل، السليم يرجع للمخزون (`pos_return`) والتالف يُسجَّل (`damaged`). بعد `returns.days` يحتاج مشرف.
