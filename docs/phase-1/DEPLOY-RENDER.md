# Deploying the store on Render (free Docker web service)

Railway is out: the account is at 5 of 5 services and the free slot went to the ERP.
This is the Render route. Free web service only: no paid plan, no card, no Render
Postgres (free Render databases expire after 30 days and are not needed). The
database stays on Railway's Postgres, reached over its public TCP proxy.

Everything that does not need an account is committed here. Creating the account and
clicking "deploy" is the only remaining step.

## What is in the repo for this

| File | What it does |
| --- | --- |
| `Dockerfile` | Three stages: `node:20` builds the React storefront into `public/app`, `composer:2` installs PHP dependencies without dev packages, `php:8.4-cli` is the runtime with `pdo_pgsql` and `bcmath`. |
| `docker/start.sh` | Runs on every boot: `storage:link`, `migrate --force`, `config:cache`, then serves on `$PORT`. Migrations belong here, not in the image, because a fresh container has no tables and a free instance restarts often. |
| `render.yaml` | The blueprint: docker runtime, `plan: free`, region `frankfurt`, health check `/health`, and the env vars below. Secrets are `sync: false`, so they are typed into the dashboard and never committed. |
| `.dockerignore` | Keeps `node_modules`, the built assets, `.env`, `vendor` and the tests out of the build context. |
| `phpunit.pgsql.xml` | The test suite pointed at Postgres instead of MySQL. This is how the Postgres path was verified (see below). |

## Environment variables

Fixed in `render.yaml` unless marked **secret** (typed once in the dashboard).

| Variable | Value | Why |
| --- | --- | --- |
| `APP_NAME` | `NEXORA Store` | — |
| `APP_ENV` | `production` | — |
| `APP_DEBUG` | `false` | An error page must not print a stack trace to a customer. |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `ar` | Arabic first. |
| `APP_TIMEZONE` | `Africa/Cairo` | Order times and delivery windows are Cairo time. |
| `APP_KEY` | **secret** | `php artisan key:generate --show` output, pasted once. It must never change between deploys: a new key invalidates every session cookie and logs everyone out on the next cold start. |
| `APP_URL` | **secret** | The `https://…onrender.com` URL Render assigns, set after the first deploy so product image URLs are absolute. |
| `DB_CONNECTION` | `pgsql` | — |
| `DB_HOST` | **secret** | Railway Postgres public TCP proxy host (`*.proxy.rlwy.net`). |
| `DB_PORT` | **secret** | The proxy port, not 5432. |
| `DB_DATABASE` | `nexora_store` | Created on that instance; nothing else uses it. |
| `DB_USERNAME` / `DB_PASSWORD` | **secret** | From the Railway Postgres service. |
| `DB_SSLMODE` | `require` | The public proxy terminates TLS; `require` makes a downgrade fail loudly instead of silently sending a password in clear. |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` | No Redis on the free plan. All three are tables. |
| `SESSION_SECURE_COOKIE` | `true` | The site is https only. |
| `LOG_CHANNEL` | `stderr` | Render reads the log stream; a file inside the container is lost on restart. |
| `STORE_PHONE` / `STORE_WHATSAPP` / `STORE_HOURS` | empty | Empty means the line is not shown at all. No placeholder number ships: a customer would call it. Bilal fills these from the settings screen. |
| `PAYMENT_WALLETS_ENABLED` | `false` | Bilal has no Vodafone Cash / InstaPay account. |
| `WHATSAPP_DRIVER` | `log` | No provider is chosen yet. |
| `ERP_ENABLED` | `false` | The demo is not connected to the ERP. Turning this on needs the staging checks in `docs/phase-1/VERIFY-ERP.md` first. |
| `ERP_ORDER_MODE` / `ERP_CUSTOMER_PROVISIONING` | `draft_confirm` / `false` | Same reason: off until verified end to end. |
| `DEMO_PASSWORD` | **secret** | Login for the demo catalogue account (`demo@nexora.store`). Demo data only. |

## Build and start commands

Render runs these from the `Dockerfile`; they are listed because a native PHP runtime
(if the Docker route is ever dropped) needs them explicitly.

```
build:  docker build -t nexora-store .
start:  /usr/local/bin/start.sh
```

`start.sh` is exactly:

```
php artisan storage:link
php artisan migrate --force
php artisan config:cache
php artisan serve --host=0.0.0.0 --port=$PORT
```

`route:cache` is deliberately not used: `routes/web.php` has a closure for the SPA
catch-all, which cannot be cached.

## Sequence once the account exists

1. **Create the database first.** On the Railway Postgres instance, create an empty
   database `nexora_store` (owned by a user that the store will use). Nothing else is
   touched on Railway: no service, no variable, no plan change.
2. **Render → New → Blueprint**, point it at `gpt54098-png/nexora-store`, branch
   `design/premium-commerce`. Render reads `render.yaml` and asks for the `sync: false`
   values: `APP_KEY`, `APP_URL`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`,
   `DEMO_PASSWORD`. Leave `APP_URL` blank on the first pass.
3. **First deploy.** Watch the log: the interesting lines are `migrate` (23 migrations
   on an empty database) and `serving on 0.0.0.0:10000`. If the build fails, the log
   names the stage (node, composer or php).
4. **Health check.** `GET https://<service>.onrender.com/health` must return `200` with
   `"database":{"ok":true,"migrations":true}`. A `503` names the failing check.
5. **Set `APP_URL`** to the assigned URL and redeploy, so image URLs are absolute.
6. **Seed the demo catalogue once**, from the Render shell:
   `php artisan db:seed --class=DemoSeeder --force`. It prints the demo login. Never run
   it twice on a database that already has real orders; it writes demo products, a demo
   trader and a few demo orders.
7. **Open it on a phone.** `/` redirects to `/store`. The admin console is at `/admin`.

## What is verified, and what is not

Verified here, in this environment, against a real PostgreSQL 16.2 server:

- All 23 migrations run clean on an empty Postgres database.
- The full suite passes on Postgres: **103 tests, 400 assertions** (`php artisan test -c phpunit.pgsql.xml`), including the row-lock concurrency tests.
- The exact start sequence (`storage:link`, `migrate --force`, `config:cache`, `artisan serve`) on a fresh Postgres database serves `/health` 200 with `database.ok = true`, the storefront API with the demo catalogue, and the React storefront at 1440 and 390.

Not verified:

- **The Docker image itself was never built**: there is no Docker daemon in this environment. The Dockerfile's steps were run by hand as the same commands and they work, but the image build is unproven until Render builds it. This is the most likely place for a first-deploy failure.
- **Railway's public TCP proxy was never reached from here**: no credentials, and touching Railway is out of scope. `DB_SSLMODE=require` is the setting that usually matters there; if the proxy presents a self-signed chain, the failure is a clear `SSL` error in the log and the fix is a CA bundle, not `sslmode=prefer`.
- **Free instance behaviour**: the service sleeps after about 15 minutes idle, so the first request after a pause takes 30–60 seconds (more on the very first pull). Render's health check also runs on wake.
- **Uploads do not survive a restart**: the container filesystem is ephemeral, so a product photo uploaded from the admin screen is gone after the next cold start. The demo catalogue's photos are committed under `public/demo` and are unaffected. Real uploads need object storage; that is a later decision, not a blocker for a demo.
