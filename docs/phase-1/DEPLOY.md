# Deploying the store against the staging ERP

Written so a deploy tomorrow is mechanical. The staging ERP is already live on the public
internet:

```
https://nexora-erp-staging-production.up.railway.app
```

HTTPS only (http → https 301), rate limited at 120 requests/minute per key (429 with
`Retry-After`), on its own `nexora_staging` database. The three ADR-005 gate checks have
been run against it over that public URL, not over loopback.

The service key and the seeded ids are **not in this repository and never will be**. They
are entered straight into the deployed service's environment.

## 0. Deploying to Railway / Render (Postgres or MySQL)

The repo carries `nixpacks.toml` and `railway.json`, so the platform builds PHP 8.4 + the
storefront and starts with `php artisan migrate --force` before serving. Nothing else is
needed for a preview deploy.

Both engines are supported. The migrations that had to rebuild an enum are driver-aware:
MySQL rebuilds the column, Postgres swaps the check constraint, SQLite needs nothing. Set:

```
APP_KEY=<generated>            # php artisan key:generate --show
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<the service url>
DB_CONNECTION=pgsql            # or mysql
DATABASE_URL=<from the platform>   # or DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD
```

Laravel reads `DATABASE_URL` for Postgres when `DB_CONNECTION=pgsql`. Leave the ERP block
off for a design preview (`ERP_ENABLED=false`): a preview without an ERP sells nothing, and
checkout would refuse every order for lack of an ERP customer.

**Not verified here:** the Postgres path was made portable and reviewed, but this machine
has only the Postgres client tools, no server, so the suite could not be run against
Postgres. Run `php artisan test` once on the deployed service before showing it around.

## 1. What the box needs

| | |
| --- | --- |
| PHP | **8.4.1+** (verified on 8.4.16) with `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `curl` |
| MySQL | 8.0+ — SQLite will not run the migrations (`ALTER TABLE … MODIFY … ENUM`) |
| Composer | 2.x |
| Node | 20+ — only to build the storefront (`npm run build` → `public/app`); not needed at runtime |
| Web root | `public/` |
| Scheduler | one cron entry: `* * * * * cd /path/to/store && php artisan schedule:run` |

The ERP pushes nothing: `nexora:sync-orders` (every 5 min) and `nexora:sync-invoices`
(hourly) are polled from that schedule. Without the cron entry the store never reconciles.

## 2. Environment variables

Copy `.env.example` and fill it in. The ERP block is the part that matters here.

| Variable | Value for staging | Secret? | Notes |
| --- | --- | --- | --- |
| `APP_KEY` | `php artisan key:generate` | **yes** | per deployment; never reuse across environments |
| `APP_URL` | the store's public URL | no | |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | no | debug on a live store leaks stack traces to buyers |
| `DB_*` | MySQL 8 database | `DB_PASSWORD` **yes** | |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` | no | needs `php artisan migrate` to have run |
| `WHATSAPP_DRIVER` | `log` until a provider is chosen | no | |
| `STORE_PHONE` / `STORE_WHATSAPP` / `STORE_HOURS` | the shop's contact lines | no | empty = the footer renders no contact line at all; there is no placeholder number anywhere |
| `PAYMENT_VODAFONE_CASH` | the collection number | no | empty = the method shows as "not ready" and cannot take an order |
| `PAYMENT_INSTAPAY` | the collection number | no | same |
| `ERP_ENABLED` | `true` | no | the switch that makes the store talk to the ERP at all |
| `ERP_BASE_URL` | `https://nexora-erp-staging-production.up.railway.app` | no | public, safe to write down |
| `ERP_API_KEY` | from the ERP agent | **yes** | never in git, never in a message, never in a log |
| `ERP_WAREHOUSE_ID` | the seeded warehouse id | no | the ERP refuses an order without it (`400 validation`) |
| `ERP_CUSTOMER_PROVISIONING` | `true` | no | lets a guest become an ERP customer at first checkout |
| `ERP_ORDER_MODE` | `confirm_now` | no | the atomic create+confirm+reserve path, verified in ADR-005 |
| `ERP_TIMEOUT` / `ERP_CONFIRM_TIMEOUT` | `8` / `20` | no | confirm locks the warehouse's stock rows; it needs the longer one |
| `ERP_RESERVATION_MODE` | `at_confirm` | no | the ERP has no separate reservation API |
| `ERP_CUSTOMER_CREATE_PATH` | `/customers` | no | verified against the ERP |
| `ERP_INVOICE_PATH` | `/sales-invoices/{orderId}` | no | verified against the ERP |
| `ERP_CUSTOMER_BY_PHONE_PATH` | *(unused)* | no | kept for reference only: the ERP has no customer search |

Secrets are exactly three: `APP_KEY`, `DB_PASSWORD`, `ERP_API_KEY`. Everything else can be
reviewed in a PR.

**The contact and wallet numbers are not deployment work any more.** Once the store is up,
they are entered from the dashboard at **إعدادات المتجر** (authenticated, owner only), which
writes the same settings the storefront reads. The env keys below remain as the fallback for
a fresh install; a value saved on the screen wins. Saving a number makes the footer block,
the merchant-account buttons, the wallet methods and the COD confirmation channel appear on
the next page load — no rebuild, no deploy.

## 3. First deploy, in order

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env          # then fill it in from §2, including the three secrets
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=DeliveryZonesSeeder --force   # the four delivery areas
cd frontend && npm ci && npm run build && cd ..
php artisan config:cache && php artisan route:cache
```

Add the cron entry from §1. Backups are separate and already specified in
`docs/backup.md` (daily, off the server, with a tested restore) — do not skip it because
the deploy "worked".

## 4. Verify live after the first deploy

Run these on the deployed box, in this order. Each one reads the live value, not the file.

1. **The app is up**
   `curl -sS https://<store>/health` → 200 with `database` and `storage` ok.

2. **The ERP settings are really live**
   ```bash
   php artisan tinker --execute="echo json_encode(config('services.erp'));"
   ```
   Expect `enabled: true`, `base_url` = the staging URL, `order_mode: confirm_now`,
   `customer_provisioning: true`, `warehouse_id` set, and a non-empty `api_key`. A flag
   that reads `false` here means the config cache was built before the env changed: run
   `php artisan config:clear && php artisan config:cache` and read it again.

3. **The scheduler is registered**
   `php artisan schedule:list` → `nexora:sync-orders` every 5 minutes,
   `nexora:sync-invoices` hourly.

4. **Delivery and payment read back correctly**
   `curl -sS https://<store>/api/store/delivery-zones` → four areas with the fees,
   thresholds and minimums from ADR-006.
   `curl -sS https://<store>/api/store/payment-methods` → `cash` available; Vodafone Cash
   and InstaPay available only once their numbers are set.

5. **The three gate checks, over the internet, with the deployed key**
   ```bash
   php artisan nexora:verify-erp
   ```
   With no flags it uses the deployed config. Exit 0 = all three passed. This spends real
   stock in the staging warehouse (`--qty` in checks 1 and 3), so reset the product
   afterwards. Its output carries the order numbers, `external_id`, ERP order id and the
   ERP's `available` before and after — keep that output, it is the deploy's evidence.

5. **One real guest checkout**
   Place an order on the storefront with a phone number that has never ordered. Expect
   `201`, `sync_state: confirmed`, an ERP order id stored on the order, and a new customer
   in the ERP with that phone. Then check the store has exactly one trader for that phone.

6. **Rate limiting behaves**
   The ERP answers `429` with `Retry-After` above 120 requests/minute. The store treats
   `429` as retryable: the order stays `pending_sync` and `nexora:sync-orders` retries it
   with the same idempotency key. It must never surface as a failed sale to the buyer.

7. **Invoicing arrives later, not at checkout**
   Mark a delivered order, run `php artisan nexora:sync-invoices`, and confirm the invoice
   number is stored only when the ERP has actually invoiced it (`invoiceNo` non-null). An
   uninvoiced order stores nothing and the buyer's receipt shows no invoice line.

## 5. If something is wrong

- **`400 validation` on every order** → `ERP_WAREHOUSE_ID` is missing.
- **`404 not_found` on every order** → the buyer has no ERP customer and
  `ERP_CUSTOMER_PROVISIONING` is `false`.
- **`403 forbidden`** → the key is valid but lacks a scope (`orders.write`,
  `customer.write`, or the invoice scope).
- **Orders stuck at `pending_sync`** → the ERP is unreachable or answering 5xx; the retry
  runs every 5 minutes and stops at 8 attempts, then the order becomes `needs_review` so a
  human looks instead of it hanging forever.
- **Every check passes but the storefront is stale** → `public/app` was not rebuilt; the
  built assets are what the browser loads.

## 6. Still open (not blockers for a staging deploy)

- The ERP returned **no invoice number** on confirm in either gate run; invoicing happens
  later in its lifecycle, which is why the store pulls it after delivery (§4.7).
- No WhatsApp provider is chosen yet (`WHATSAPP_DRIVER=log`), so order notifications are
  written to the log rather than sent.
