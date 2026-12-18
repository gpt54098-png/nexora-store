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
