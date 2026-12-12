# SYSTEMPOS API — لتطبيق إدارة المتجر (ControlAppAdmin) والويب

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
- **الطباعة:** `POST labels` يعطي البيانات؛ ارسم الباركود (EAN-13 إذا كان 13 رقماً صحيحاً، وإلا Code128) كما في `public/SYSTEMPOS/barcode.js`.
- **المراحل القادمة** (البيع، الأرباح، المصاريف) ستُضاف هنا بنفس الأسلوب تحت نفس البادئة.
