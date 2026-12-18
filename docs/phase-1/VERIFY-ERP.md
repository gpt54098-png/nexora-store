# Running the ERP checkout gate (`nexora:verify-erp`)

ADR-005 says `confirm_now` stays off until three things are proven on a real ERP:
confirmation succeeds end to end, an insufficient-stock refusal leaves no partial
order and no orphan hold, and a retry after a lost reply returns the same order.
`nexora:verify-erp` proves them and prints the evidence.

Written for someone who has never opened this repo.

**Staging ERP (live, public):** `https://nexora-erp-staging-production.up.railway.app` —
HTTPS only, 120 requests/minute per key, its own `nexora_staging` database. Deployment
steps and the full environment list are in `docs/phase-1/DEPLOY.md`.

## 1. Prerequisites

| Need | Version | Note |
| --- | --- | --- |
| PHP | **8.4.1+** | verified on 8.4.16; 8.3 fails. extensions: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `curl` |
| Composer | 2.x | |
| MySQL | 8.0+ | **SQLite will not work** — migration `2026_12_18_000011` runs `ALTER TABLE orders MODIFY … ENUM`, which SQLite rejects |
| git | any | |
| Node / npm | **not needed** | the verifier is a CLI command; there is no frontend build in this path |

## 2. Clone and install

```bash
git clone --branch design/premium-commerce --depth 1 https://github.com/gpt54098-png/nexora-store.git
cd nexora-store
composer install --no-interaction --no-scripts
cp .env.example .env
```

Edit `.env` so the database lines point at a MySQL 8 database this machine can write to:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nexora_verify
DB_USERNAME=<user>
DB_PASSWORD=<password>
```

The ERP lines in `.env` can stay empty. Then:

```bash
php artisan key:generate
php artisan migrate --force
```

`migrate` must finish with no errors. That is the only setup the verifier needs —
no `npm install`, no `npm run build`, no web server.

## 3. Run the gate

```bash
php artisan nexora:verify-erp \
  --base-url=http://127.0.0.1:<erp port> \
  --api-key=<api key> \
  --product=<ERP product id (GUID)> \
  --warehouse=<warehouse id> \
  --customer=<ERP customer id (GUID)> \
  --create-product \
  --qty=2
```

Or run it the way a real customer arrives — as a guest with only a phone number, letting
the store provision the ERP customer itself:

```bash
php artisan nexora:verify-erp \
  --base-url=http://127.0.0.1:<erp port> --api-key=<key> \
  --product=<ERP product id> --warehouse=<warehouse id> \
  --guest-phone=01000000000 --create-product --qty=2
```

- `--guest-phone` turns on customer provisioning for the run (`ERP_CUSTOMER_PROVISIONING`),
  so the buyer is created in the ERP on first order and reused on the second.
- `--customer` is required unless `--guest-phone` is given: the ERP keys the order on its own customer id and has no
  walk-in customer. The flag binds (or creates) a store trader with that `erp_customer_id`.
- `--warehouse` is **required**: the ERP rejects any order without `warehouseId`
  (`400 validation`). It can also come from `ERP_WAREHOUSE_ID` in `.env`.
- `--create-product` creates the store-side product row bound to that ERP GUID. A fresh
  database has no products, and the store will not sell a product it does not know.
  `--price=100` sets its retail price (default 100).
- `--mode=confirm_now` runs the same three checks through the atomic endpoint. Omit it to
  use the configured mode (`draft_confirm`).
- `--json` prints the whole result as JSON instead of the readable report.
- `ERP_ENABLED`, `ERP_BASE_URL` and `ERP_API_KEY` in `.env` are irrelevant here: the
  command enables the ERP in-process from its own flags.

Exit code `0` means all three checks passed. Anything else means do not turn on
`confirm_now`. Send back the full stdout (it contains every order id and stock number),
or the `--json` output.

## 4. What the ERP must answer

| Call | Expected |
| --- | --- |
| `POST /sales-orders` | 201 `{"id","no","status":"Draft"}`; must honour `Idempotency-Key` and replay the same order for the same key. Request body: `{"customerId","warehouseId","externalRef","lines":[{"productId","qty","price"}]}`. **`price` is the unit price** — the ERP computes `Qty × UnitPrice` itself. A duplicate `externalRef` answers `409 {"code":"conflict"}`, which the store treats as "the order already exists" and adopts |
| `POST /sales-orders/{id}/confirm` | 200 `{"id","status":"Confirmed",…}` and the stock moves; `422 {"error":…,"code":"out_of_stock"}` when there is not enough |
| `GET /sales-orders/by-external/{externalId}` | the order, or 404 when the ERP has none |
| `GET /stock` | `[{"productId","warehouseId","qty","reserved","version"}]` — `available` is computed as `qty − reserved` |

Authentication is `X-Api-Key: <api key>`.

## 4a. Customer provisioning (unverified endpoints)

The ERP has no walk-in customer, so a guest buyer must become an ERP customer at first
checkout. The store creates it once, keyed on the phone number, and adopts the existing
customer when the ERP answers `409 conflict`. Two things are **assumed and unverified**:

- `ERP_CUSTOMER_CREATE_PATH` (default `POST /customers`) — body `{"name","phone"}`, answer
  `{"id","name"}`
- `ERP_CUSTOMER_BY_PHONE_PATH` (default `GET /customers/by-phone/{phone}`) — 404 when absent

They are config values, not hard-coded, so correcting them needs no code change.
Provisioning is off by default (`ERP_CUSTOMER_PROVISIONING=false`): with it off, a guest
order is refused before anything is created, never after payment.

## 4b. What the store does with each answer

| ERP answer | Store behaviour |
| --- | --- |
| 2xx | order confirmed, ERP order id and invoice mirrored |
| 400 / 422 / 409 **with** a `code` | terminal refusal: order cancelled and moved to `failed_needs_review` (or `rejected_out_of_stock` / `rejected_credit`), never retried automatically |
| 409 **without** a code | still processing: stays `pending_sync`, retried |
| 408 / 429 / 5xx | retryable: stays `pending_sync`, retried with the same idempotency key |
| connection error / timeout | retryable: stays `pending_sync` |

## 5. What it creates

Three orders in the ERP and three in the store database, all labelled
`VERIFY-ERP — …` in the customer name and notes, so they are easy to find and cancel.
It **spends real stock** in the warehouse you point it at: `--qty` in check 1 and the
same `--qty` again in check 3. Check 2 asks for `available + 1` and must not move stock.
Reset the product's stock in the ERP afterwards.

## 6. Reading the result

Each check prints the store order number, the `external_id`, the ERP order id and the
ERP's own `available` before and after. A passing run looks like:

```
✅ ١) تأكيد ناجح من الأول للآخر
   حالة الستور: confirmed / http 201
   رقم الأوردر: SO-261218-00001 | external_id: 01MA4Z… | ERP order id: <guid>
   خصم المخزون: 2 (المطلوب 2)
✅ ٢) رصيد مش كفاية: مفيش أوردر جزئي
   أوردر مؤكد في الـERP: لأ | المخزون: 8 → 8 (متغيّرش)
✅ ٣) إعادة إرسال بعد رد ضايع
   بعد الإعادة: confirmed / ERP order id <guid> (نفسه)
   أوردرات بنفس الـexternal_id: 1 (لازم ١) | خصم المخزون: 2 (مش 4)
النتيجة: التلاتة نجحوا على الـERP ده.
```

The harness itself is tested on every build against a stateful fake ERP:
`tests/Feature/Integration/VerifyErpCommandTest.php` (`php artisan test --filter=VerifyErpCommandTest`).
