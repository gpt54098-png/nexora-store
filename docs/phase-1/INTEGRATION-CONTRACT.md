# Integration Contract — Store ↔ ERP (تصميم، مش كود)

تصميم العقد بين الستور والـERP حسب ADR-001. **مفيش كود ربط في الـPR ده.**

> **افتراض محتاج تأكيد:** إحنا لسه ماشوفناش واجهة الـERP. اللي تحت هو **المطلوب من الـERP يوفره**. لو الـERP عنده أسماء مختلفة، العقد بيتطبع على أسمائه — المهم السلوك.

## 1) المصادقة والتحقق

- اتصال خدمة-لخدمة (مش مستخدم): `X-Api-Key` + توقيع `HMAC-SHA256` على (method + path + timestamp + body hash).
- `X-Timestamp` وصلاحية ٥ دقائق → منع إعادة الإرسال (replay).
- مفتاح لكل اتجاه: مفتاح للستور→ERP، ومفتاح مختلف للـERP→الستور (webhooks).
- كل نداء بيتسجل في `integration_logs` عندنا: الاتجاه، الـendpoint، الـidempotency key، الكود، الزمن، وحجم الرد.

## 2) الـendpoints اللي الستور محتاجها من الـERP

### كتالوج ومخزون (سحب)

| # | Endpoint | المدخلات | المخرجات | عند الفشل |
| --- | --- | --- | --- | --- |
| 1 | `GET /v1/catalog/products` | `updated_since`, `page`, `per_page` | `items[]`: `erp_id, sku, name, brand, unit, sale_mode, retail_price, wholesale_price, box, carton, image_ref, stock_available, stock_version, updated_at` + `next_page` | الستور يفضل على آخر نسخة ويعرض «آخر تحديث HH:MM» |
| 2 | `GET /v1/catalog/stock` | `product_ids[]` أو `updated_since` | `items[]`: `product_id, available, reserved, warehouse_id, version` | عرض آخر رقم معروف + وسم «قد يكون غير محدّث» |
| 3 | `GET /v1/prices` | `trader_id?` | `items[]`: `product_id, price, carton_price, price_source` | منع الأسعار الخاصة مؤقتًا والرجوع لسعر الجملة المعلن |

### تاجر (سحب)

| # | Endpoint | المدخلات | المخرجات |
| --- | --- | --- | --- |
| 4 | `GET /v1/traders/{erp_id}` | — | `name, company, phone, credit_limit, balance, classification, rep_id` |
| 5 | `GET /v1/traders/{erp_id}/statement` | `from`, `to` | `opening_balance, lines[], balance` |

### أوردر (كتابة)

| # | Endpoint | المدخلات | المخرجات | عند الفشل |
| --- | --- | --- | --- | --- |
| 6 | `POST /v1/reservations` | `external_id, items[{product_id, qty, unit}], ttl_seconds` | `reservation_id, expires_at, status` | لو فشل: الطلب يفضل `pending_sync` ومفيش خصم |
| 7 | `POST /v1/orders` | `external_id, trader_id?, customer{name,phone,address}, items[], reservation_id, prices_ack, payment_method` | `erp_order_id, invoice_number?, status, totals` | `4xx` بسبب واضح → رفض نهائي · `5xx`/timeout → إعادة محاولة بنفس المفتاح |
| 8 | `POST /v1/orders/{external_id}/cancel` | `reason` | `status` | يفضل `cancel_requested` لحد التأكيد |
| 9 | `GET /v1/orders/{external_id}` | — | `status, invoice_number, totals` | يُستخدم في المطابقة (reconciliation) |

### مرتجع (مرحلة لاحقة)

| # | Endpoint | ملاحظات |
| --- | --- | --- |
| 10 | `POST /v1/returns` | طلب مرتجع؛ المعالجة والقيمة المالية في الـERP |

## 3) الـwebhooks من الـERP للستور

`order.status_changed` · `order.invoice_issued` · `stock.changed` · `product.updated` · `trader.balance_changed`

- كل webhook بيتحقق من التوقيع، وبيتخزن بـ`event_id` لمنع التطبيق مرتين.
- **الـwebhooks تحسين، مش اعتماد:** لو فات واحد، المطابقة الدورية بتمسكه.

## 4) الـIdempotency — بالظبط إزاي

1. الستور بيولّد `external_id` = ULID **لحظة إنشاء الطلب**، وبيحفظه في قاعدة بياناته **قبل** أي نداء شبكة.
2. كل نداء كتابة بيبعت الهيدر `Idempotency-Key: <external_id>` + نفس القيمة جوه الـbody.
3. الـERP **لازم** يخزن المفتاح مع نتيجة أول تنفيذ. أي تكرار بنفس المفتاح يرجّع **نفس الرد** (200) ومايعملش أوردر تاني.
4. إعادة المحاولة **بتبقى بنفس المفتاح دايمًا**. مفتاح جديد = أوردر جديد = منع تكرار مكسور.
5. الحجز له مفتاح مستقل: `<external_id>:reservation`.
6. عندنا جدول `sync_attempts`: المحاولة، المفتاح، الرد، الخطأ، ووقت المحاولة.

**قاعدة:** الستور مايعتبرش الأوردر «مبيع» غير لما يشوف `erp_order_id` راجع. مفيش تأكيد محلي بدون تأكيد من الـERP.

## 5) لو الـERP رفض أو وقع

| الحالة | الستور بيعمل إيه | العميل بيشوف إيه | المخزون |
| --- | --- | --- | --- |
| الـERP بطيء / timeout | الطلب `pending_sync` + إعادة محاولة (1s, 5s, 30s, 2m, 10m — بحد أقصى ٨) | «استلمنا طلبك — بنأكده ونكلمك على واتساب» | **مفيش خصم** |
| الـERP رفض: مخزون خلص | `rejected_out_of_stock` + إشعار | «الصنف ده خلص — نقدر نقترح بديل» | لا خصم |
| الـERP رفض: حد ائتمان | `rejected_credit` + إشعار لصاحب الشركة | «محتاج تحصيل قبل أوردر جديد» | لا خصم |
| الـERP وقع خالص وقت الإتمام | نقبل الطلب كـ`pending_sync` (مش نرفض العميل) | نفس رسالة الانتظار | لا خصم |
| رد غير معروف بعد المحاولات | `failed_needs_review` + تنبيه لصاحب الشركة | رسالة انتظار | لا خصم |
| الـwebhook فات | مطابقة كل ٥ دقايق للطلبات الأقدم من دقيقتين | — | يتصحح من الـERP |

**مبدأ:** الستور مايخصمش مخزون بنفسه وهو مربوط، ومايعلنش «تم البيع» قبل تأكيد الـERP، ومايصدرش رقم فاتورة من عنده.

## 6) حالة الطلب في الستور

```
draft → placed → pending_sync → confirmed → preparing → out_for_delivery → delivered
                        ↘ rejected_out_of_stock
                        ↘ rejected_credit
                        ↘ failed_needs_review
   (cancelled من placed/pending_sync/confirmed قبل الشحن)
```

الحالات دي **للعميل والداشبورد**، ومابتغيّرش حالة الـERP — بتعكسها.

## 7) المطابقة (Reconciliation)

- كل ٥ دقايق: كل طلب `pending_sync` أقدم من دقيقتين → `GET /v1/orders/{external_id}` → تصحيح الحالة.
- يوميًا: مقارنة عدد وقيمة أوردرات الستور المؤكدة مع فواتير الـERP لنفس اليوم، وتقرير فروق.
- أي فرق → تنبيه لصاحب الشركة، مش تصحيح صامت.

## 8) المطلوب تأكيده من ناحية الـERP قبل أي كود

1. هل الـERP عنده HTTP API (المعروف إن فيه سيرفر للموبايل على بورت 8741)؟ وإيه شكله؟
2. هل بيقبل `Idempotency-Key`؟ لو لأ — لازم يتضاف، وإلا منع التكرار هيتحل من طرفنا فقط (أضعف).
3. هل عنده مفهوم «حجز مخزون» (reservation) ولا خصم فوري بس؟
4. بيبعت webhooks ولا polling بس؟
5. هل يقدر يرجّع `stock_version` (رقم يزيد مع كل تغيير)؟ ده اللي بيخلي الـreplica تعرف إنها قديمة.

---

# العقد التفصيلي للخمسة الحرجة (بعد ADR-002)

كل واحدة من الخمسة دول لازم الاتنين (الستور والـERP) يشتغلوا عليها بنفس الشكل. كل نداء كتابة بيحمل `Idempotency-Key` = `external_id` بتاع الأوردر.

## 1) إنشاء الطلب

```
POST /v1/orders
Idempotency-Key: 01JXXXX... (external_id)
```

**المدخلات**

| الحقل | نوع | ملاحظة |
| --- | --- | --- |
| `external_id` | string(26) | ULID من الستور، ثابت للأبد |
| `store_order_number` | string | رقم الستور للعرض (SO-YYMMDD-NNNNN) |
| `erp_customer_id` | string? | للتاجر؛ فاضي للعميل العادي |
| `customer` | {name, phone, address} | |
| `items[]` | {product_id, unit, quantity, unit_price, line_total} | الأسعار محسوبة في الستور ومعروضة في `prices_ack` |
| `total` | decimal | |
| `payment_method` | cash \| wallet \| credit | |
| `reservation_id` | string? | من الخطوة ٣ |

**المخرجات (200/201)**

```json
{"erp_order_id":"ERP-00042","status":"confirmed",
 "invoice":{"number":"INV-2026-000123","status":"issued","url":"https://erp/.../INV-2026-000123.pdf"},
 "total":1080.00}
```

**الأخطاء**

| الكود | المعنى | سلوك الستور |
| --- | --- | --- |
| `409 out_of_stock` | كمية غير متاحة | رفض نهائي + رسالة «خلص» |
| `422 credit_limit` | تعدّى الائتمان | رفض نهائي + رسالة «ائتمان» |
| `422 validation` | بيانات ناقصة/غلط | رفض نهائي + تنبيه للمطوّر (خطأ تكامل) |
| `5xx` / timeout | الـERP وقع | `pending_sync` + إعادة محاولة بنفس المفتاح |

**Idempotency:** نفس المفتاح → نفس الرد، مفيش أوردر تاني. ده متغطي باختبار `test_a_lost_reply_does_not_create_a_second_erp_order`.

## 2) التحقق من السعر (Price Authority)

```
GET /v1/prices?product_ids=1,2,3&erp_customer_id=TRD-77
```

**المدخلات:** `product_ids[]` · `erp_customer_id?` · `at` (تاريخ للأسعار السارية)
**المخرجات:** `items[]: {product_id, price, carton_price, price_source, valid_from, valid_to}`
**الفشل:** لو الـERP وقع → الستور بيعرض آخر سعر معروف **بوسم «آخر تحديث HH:MM»**، ومابيبيعش بسعر خاص قديم؛ بيرجع لسعر الجملة المعلن لو السعر الخاص أقدم من ٢٤ ساعة.

**قاعدة:** الستور بيحسب ويعرض، لكن **السعر المعتمد هو اللي بيرجع من الـERP مع تأكيد الأوردر**. لو اختلف → الستور يعتمد رد الـERP ويبلّغ العميل بالفرق قبل التحصيل.

## 3) حجز المخزون

```
POST /v1/reservations
Idempotency-Key: <external_id>:reservation
```

**المدخلات:** `external_id, items[{product_id, quantity}], ttl_seconds (افتراضي 900)`
**المخرجات:** `{reservation_id, status: held|rejected, expires_at}`
**الفشل:**
- `409` → نفس معالجة رفض المخزون (نهائي).
- `5xx`/timeout → الطلب `pending_sync`، **مفيش خصم**، وإعادة المحاولة بنفس مفتاح الحجز.
- الحجز المنتهي (`expires_at` عدّى) → الستور بيعيد الحجز قبل التأكيد، ولو فشل → `rejected_out_of_stock`.

**قاعدة ADR-001:** الحجز والخصم **في الـERP**؛ الستور مابيخصمش محليًا وهو مربوط.

## 4) إصدار الفاتورة

الفاتورة **مش endpoint مستقل** — بتيجي مع رد تأكيد الأوردر، وبتتحدّث بـwebhook.

```
POST /v1/orders        → invoice{number,status,url}
webhook order.invoice_issued → {external_id, invoice{number,status,url}}
GET /v1/orders/{external_id} → invoice{...}   (للمطابقة)
```

**المدخلات:** مفيش — الفاتورة نتيجة إنشاء الأوردر في الـERP.
**المخرجات عندنا:** `orders.invoice_number`, `orders.invoice_status`, `orders.invoice_url`.
**الفشل:** الـERP أنشأ الأوردر وما أصدرش فاتورة بعد → `invoice_status = pending`، والستور بيعرض «الفاتورة بتتجهز» وبيحدّثها بـwebhook أو بالمطابقة. **الستور مايولّدش رقم فاتورة أبدًا.**
**العميل:** يشوفها من `GET /api/store/orders/{number}?phone=` (متغطي باختبار `test_the_erp_invoice_number_and_link_are_stored_and_shown_to_the_customer`).

## 5) ربط التاجر

```
GET /v1/traders/{erp_customer_id}
```

**المدخلات:** `erp_customer_id`
**المخرجات:** `{erp_customer_id, name, company, phone, credit_limit, balance, classification, rep_id, price_list_id}`
**الفشل:** الـERP وقع → الستور بيعرض بيانات التاجر المخزّنة (cache) بوسم «آخر تحديث»، **ويمنع أوردرات الآجل** لحد ما الـERP يرجع (لأن قرار الائتمان عنده).

**الربط:** `users.erp_customer_id` ← المصدر. أكتر من مستخدم لنفس التاجر مسموح. ممنوع تغيير `erp_customer_id` من الستور.

## جدول الأخطاء الموحّد

| كود الـERP | رسالة الستور للعميل | حالة الأوردر |
| --- | --- | --- |
| `out_of_stock` | «الصنف ده خلص قبل ما نأكد طلبك» | `rejected_out_of_stock` |
| `credit_limit` | «محتاج تحصيل قبل أوردر جديد» | `rejected_credit` |
| `validation` | «في مشكلة في بيانات الطلب» | `failed_needs_review` |
| `5xx`/timeout | «استلمنا طلبك — بانتظار تأكيد المخزن» | `pending_sync` |

---

# الواقع من جرد الـERP (١٨/١٢/٢٠٢٦) — والعقد المطابق

الـERP **ASP.NET Core (.NET 10) Minimal APIs** + React + **PostgreSQL**، ٣٥٣ endpoint كلها JSON. مش Laravel، فمفيش أي افتراض مشترك غير JSON + HTTP.

## المسارات الحقيقية

| الحاجة | Endpoint الـERP | ملاحظة |
| --- | --- | --- |
| كتالوج | `GET /products` · `GET /catalog` | |
| مخزون | `GET /stock` | صنف × مخزن + محجوز/وارد/صادر |
| أسعار التاجر | `GET /customers/{id}/prices` | السعر الفعلي بعد عميل ← قايمة ← جملة/تجزئة |
| رصيد/كشف | `GET /customers/{id}/balance` · `/statement` · `/summary` | |
| أوردر | `POST /sales-orders` | **Draft من غير حجز** |
| تأكيد وحجز | `POST /sales-orders/{id}/confirm` | `FOR UPDATE` على صفوف مخزون المخزن + فحص ائتمان + فحص متاح |
| فاتورة | `POST /sales-invoices` | |

## اللي اتغير في فهمنا

1. **الحجز مش endpoint مستقل.** مفيش «احجز سلة». الحجز بيحصل على `/confirm`. فمسار الستور بقى: **`POST /sales-orders` (draft) ثم `/confirm` في نفس العملية**، و`reserve()` بترجع `deferred_to_confirm` ومابتعملش أي نداء. (`ERP_RESERVATION_MODE=separate` يفتح المسار التاني لو بلال قرر يضيف API حجز.)
2. **الـ`Idempotency-Key` على POST بس**، ومخزّن مع الرد كامل، وبيتعاد مع هيدر `Idempotency-Replayed`. **نفس المفتاح بجسم مختلف = 422.** طلب لسه شغال = **409 ومش بيتعاد عندهم** → عندنا 409 معناها «لسه بيعالج» وبتتحول لإعادة محاولة، مش رفض.
3. **مفيش webhooks** → `nexora:sync-orders` بالـpolling، ومكتوبة بحيث تتبدل لـwebhook بعدين.
4. **مفيش `stock_version`** → بنخزن `fetched_at` مع كل نسخة مخزون، والكشف إن النسخة قديمة بيبقى على أساسه. (بلال بيتناقش معاهم على عمود `Version`.)
5. **`/confirm` بيقفل كل صفوف مخزون المخزن** مش صف الصنف → تحت حمل حقيقي فيه صفوف انتظار. عشان كده:
   - `/confirm` ليه **timeout مستقل** (`ERP_CONFIRM_TIMEOUT=20` بدل ٨ للقراءات).
   - **زمن الاستجابة بيتسجل** في `integration_logs.duration_ms` لكل نداء، وده الرقم اللي بنراقبه.
   - إعادة المحاولة بنفس المفتاح، فالانتظار مش بيعمل أوردر مكرر.

## الافتراضات اللي لسه محتاجة تأكيد (أسماء الحقول)

المحوّل `HttpErpClient` بيقرأ بأكتر من اسم (`id`/`orderId`، `creditLimit`/`credit_limit`، `invoice`/`invoiceNumber`/`invoiceUrl`) لحد ما نشوف رد حقيقي. **أول ما يبقى فيه رد JSON واحد من `/sales-orders` و`/confirm` و`/customers/{id}/prices`، بنثبّت الأسماء ونشيل الاحتياط.**

## الحالة

- `ERP_ENABLED=false` — الستور شغال مستقل زي ما هو، والـ٣٨ اختبار ناجحين.
- لما يتفعّل: draft → confirm → فاتورة، وإعادة المحاولة بنفس `external_id`.

---

# الاتصال per-deployment (ADR-003)

الستور بيتـربط **بتنصيبة ERP واحدة**، والاتصال بيتضبط **على مستوى التنصيبة**:

```
ERP_ENABLED=true
ERP_BASE_URL=https://erp.company-x.example
ERP_API_KEY=<مفتاح التنصيبة>
ERP_COMPANY_NAME=<اسم الشركة للتحقق والعرض>
```

- **مفيش `company_id` في أي نداء ولا في أي جدول عندنا.** العزل بقاعدة بيانات مستقلة لكل شركة، مش بفلتر.
- **مفيش multi-tenancy في الستور.** تنصيبة = شركة. عميل تاني = تنصيبة تانية (سيرفر وقاعدة ومفاتيح).
- **أكتر من ستور على نفس التنصيبة:** مسموح مستقبلًا؛ كل ستور تنصيبته وإعداداته، والـERP بيفرز بالـAPI key.
- **حماية مطلوبة قبل التشغيل الحقيقي:** الستور يخزّن هوية الـERP (`company id/name` من `/summary`) أول اتصال ناجح، ويرفض المزامنة لو الهوية اتغيرت (حماية من الربط الغلط أو استرجاع نسخة شركة على تنصيبة تانية).

---

# الشكل الحقيقي للـJSON (١٨/١٢/٢٠٢٦)

كل حاجة **camelCase**. مفيش `snake_case` في أي رد.

## إنشاء أوردر — `POST /sales-orders` → 201
```json
{"id":"<uuid>","no":"SO-261218-313BFD","total":150,"status":"Draft"}
```
**المعرّف هو `id`.** `no` رقم مقروء للعرض مش مفتاح.

## تأكيد — `POST /sales-orders/{id}/confirm` → 200
```json
{"id":"<uuid>","no":"SO-261218-313BFD","status":"Confirmed","total":50.0000,"cogsTotal":0.0000}
```
هنا الحجز/الخصم الذرّي + فحص الائتمان + فحص المتاح. **مفيش حقول فاتورة في الرد** — الفاتورة بتتعمل في الـERP (ADR-002)، والستور مابيخترعهاش.

## رفض → 422
```json
{"error":"Insufficient available stock to reserve"}
```
**حقل واحد `error`، مفيش `code`، والرسالة إنجليزي للمخزون وعربي للائتمان → مفيش تفريق برمجي.**

**الحل المؤقت:** `code` لو موجود بيغلب، وإلا مطابقة نص (`stock`/`reserve`/`available` → `out_of_stock` · `credit`/`ائتمان`/`رصيد`/`مديون` → `credit_limit` · غير كده `rejected`)، **والنص الخام بيتسجل في `integration_logs.error`**. الكود فيه `TODO` واضح إن ده مؤقت ويتشال لما `code` يوصل.

## لسه بيعالج → 409
رسالة `error` عادية، مفيش حقل حالة. معناها **إعادة محاولة**، مش رفض.

## إعادة التشغيل
الهيدر **`Idempotent-Replay: true`** (مش `Idempotency-Replayed`). بيتسجل `replayed=true` في `integration_logs`.

## بيئة الاختبار — `https://nexora-erp-staging-production.up.railway.app`

ERP حقيقي على الإنترنت العام (HTTPS، http→https 301، حد ١٢٠ طلب/دقيقة لكل مفتاح مع 429
و`Retry-After`، داتابيز `nexora_staging`). التلات نقاط في ADR-005 اتجربوا عليه من خلال
العنوان العام مش loopback. المفتاح والـids مابتسافرش في أي رسالة ومابتتحطش في الريبو —
بتتحط في environment الخدمة وقت الدبلوي. الخطوات في `docs/phase-1/DEPLOY.md`.

## الشكل النهائي — متأكد من الـERP نفسه (١٨/١٢/٢٠٢٦)

أول تشغيل حقيقي لـ`nexora:verify-erp` رجّع `400 validation`، والسبب إن الستور كان بيبعت
شكل مختلف عن اللي الـERP بيقبله. الشكل اللي اتأكد عليه:

**الطلب — `POST /sales-orders`**

```json
{
  "customerId": "<erp customer id — بيتشال لو الأوردر من غير تاجر>",
  "warehouseId": "<guid>",
  "externalRef": "<external_id بتاع الستور>",
  "lines": [{ "productId": "<guid>", "qty": 2, "price": 90.0 }]
}
```

`price` هو **سعر الوحدة** — الـERP بيحسب `Qty × UnitPrice` بنفسه
(`o.Total = o.Lines.Sum(l => l.Qty * l.UnitPrice)`). لو بعتنا إجمالي السطر، كل إجمالي
أوردر بيتضرب في كميته. مفيش حقل لإجمالي السطر في الـERP أصلاً.

`customerId` **إجباري**: الـERP مالوش عميل «زائر»، وأي أوردر من غيره بيرجع
`404 {"code":"not_found"}`. الربط عن طريق `traders.erp_customer_id`.
`warehouseId` إجباري — الـERP بيرفض الأوردر من غيره. مفيش `customer` ولا `paymentMethod`
في الشكل اللي الـERP قبله؛ لو محتاجهم، أسماء الحقول تيجي من الـERP.

**الرفض**

```json
400 { "error": "The lines field is required.", "code": "validation" }
422 { "error": "Insufficient available stock to reserve", "code": "out_of_stock" }
```

**`409 conflict` على إنشاء الأوردر حالة خاصة:** معناها إن الأوردر موجود بالفعل بنفس
`externalRef` — دي بالظبط صورة «الرد الضايع». الستور بيسأل
`GET /sales-orders/by-external/{ref}` ويتبنّى الأوردر الموجود (ولو كان Draft بيكمّل
تأكيده) بدل ما يفشل أو يعمل أوردر تاني.

`code` هو الفاصل: **أي 4xx فيه `code` = رفض نهائي** (الأوردر بيتلغي ويروح
`failed_needs_review` ومش بيتعاد)، و**409 من غير `code` = لسه بيعالج** (يتعاد)،
و**408/429/5xx/timeout = يتعاد بنفس المفتاح**. الفرق ده هو اللي بيمنع أوردر مرفوض
إنه يفضل يتبعت للأبد كأنه عطل شبكة.

## الفواتير — `GET /sales-invoices/{orderId}`

بيرجّع مستند الأوردر لما مفيش فاتورة، والفاتورة لما تبقى موجودة.

**مهم:** `no` بيرجع رقم الأوردر (`SO-…`) كـfallback لما مفيش فاتورة. **ماتخزنهوش كرقم
فاتورة.** رقم الفاتورة هو `invoiceNo` بس (بيتضاف من الـERP، و`null` لما مفيش فاتورة).
ولحد ما يوصل: نعتبره فاتورة فقط لو بيبدأ بـ`INV-`.

`vatAmount` = `0` على أوردر مش مفوتَر، وبيتملى وقت الإصدار — ممنوع نعرض ضريبة من مستند
أوردر. الفاتورة بتتصدر عند **Invoiced** في دورة الـERP، مش عند الشراء.

**الاستهلاك في الستور:** `nexora:sync-invoices` (كل ساعة) بيسحب فواتير الأوردرات
`delivered`، وبيسجل `invoiceNo` لما يبقى موجود. `invoiceNo = null` = مفيش فاتورة = مفيش
عرض. `403 {"code":"forbidden"}` بيتسجل ويتخطى ومابيكسرش الإيصال.

## أسعار التاجر — `GET /customers/{id}/prices`
```json
[{"productId":"<guid>","price":125.0}]
```
**الأسعار الخاصة بس.** `[]` معناها «مفيش أسعار خاصة»، **مش «مفيش سعر»**. الدمج في المحوّل: سعر العميل ← `wholesalePrice` ← `sellPrice` من `GET /products`. لو الصنف مش موجود خالص، بنرجّع `source: missing` وسعر `null` — **مش صفر**.

## المخزون — `GET /stock`
```json
{"productId":"…","warehouseId":"…","qty":6.0,"avgCost":40.0,"supplierId":"…",
 "piecesPerCarton":null,"packUom":null,"reserved":0,"incoming":0,"outgoing":0}
```
**مفيش `available`:** المتاح = `qty − reserved`، بنحسبه إحنا. `version` بيتقرأ لو موجود.

## الربط بالأصناف
الـERP بيستخدم GUID، والستور عنده ids رقمية → **`products.erp_product_id`** هو الربط (unique)، والطلب بيبعت `productId` بالـGUID.

## قادم من الـERP (الستور مستعد له)
- `code` جنب `error` → مطابقة النص تتشال.
- `confirm-now` ذرّي → `ERP_ORDER_MODE=confirm_now` بيحوّل المسار لنداء واحد.
- `Version` على المخزون → `stock.erp_version` للكشف عن القِدَم بس (ADR-004).
