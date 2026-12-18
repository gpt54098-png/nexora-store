# ADR-005 — Checkout release gate: `confirm_now` stays OFF until staging proves the three ERP guarantees

- Status: accepted (binding)
- Date: 2026-12-18
- Source: Bilal's 4:58pm requirement, restated as a release gate by the product owner at 6:03pm

## Decision

`ERP_ORDER_MODE` stays at `draft_confirm` for every real order. It may only be flipped to
`confirm_now` after the Store and the target ERP are verified **together, in staging**, on all
three points:

1. Confirmation succeeds end to end.
2. Insufficient stock leaves no partial order and no orphan reservation.
3. A retry after a lost response returns the same order instead of creating a duplicate.

After the three points pass, the setting is flipped deliberately and the **live value is read back
from the running process** — not inferred from the config file.

## What does not count

- The homepage / design work.
- The isolated ERP client tests (unit and feature tests against a fake).
- Any single one of the three points on its own.

## Why

Bilal's requirement is one atomic create + confirm + reserve, with no success screen on a failed
or unknown result. A partial or duplicated order in production is the failure mode that costs the
client stock and money, so the gate is enforced before the flag moves, not after.

## Current value

`ERP_ORDER_MODE` default = `draft_confirm` (unchanged). See `.env.example` and
`config/erp.php`.

## How the gate is run

`php artisan nexora:verify-erp` implements the three points against one real ERP and
prints the store order number, the `external_id`, the ERP order id and the ERP's own
`available` before and after each case. It changes no configuration.

```
php artisan nexora:verify-erp \
  --base-url=https://<staging-erp> \
  --api-key=<key> \
  --product=<erp product id> \
  [--warehouse=<id>] [--qty=1] [--mode=draft_confirm|confirm_now] [--json]
```

- It refuses to run without a base URL and key, and refuses a product that has no
  `erp_product_id` or less stock than the check needs.
- Point 2 passes only when the store order is cancelled, the ERP holds no confirmed
  order for that `external_id`, and the ERP's `available` did not move.
- Point 3 reproduces a lost reply: the ERP creates and confirms the order, the reply
  never reaches the store, then the store's own retry path runs. It passes only when
  the store keeps one order, the ERP order id is the same one, and stock moved once.
- The orders it creates are labelled `VERIFY-ERP — …` in the customer name and the
  notes, so they are easy to find and cancel in the ERP.
- Exit code 0 = all three passed; anything else = do not turn on `confirm_now`.

`tests/Feature/Integration/VerifyErpCommandTest.php` runs the same three checks against
a stateful fake ERP, so the harness itself is tested on every build.

## Result — the gate passed (١٨/١٢/٢٠٢٦)

Run by the ERP-side agent against the real ERP, from a fresh clone of
`design/premium-commerce` (`42e2e4d`), using `nexora:verify-erp` with `--guest-phone`,
so the buyer was a guest the store provisioned itself. Both order paths were run.

The raw stdout of both runs is in this repository, unedited:

- `docs/phase-1/evidence/verify-erp-2026-12-18-draft_confirm.txt`
- `docs/phase-1/evidence/verify-erp-2026-12-18-confirm_now.txt`

ERP: `http://127.0.0.1:18781`, product `01a27ce9-7d0d-79d8-923e-215827a3402e`
(`VERIFY-ERP صنف تحقق (staging)`), guest buyer, `--qty=2`.

### `--mode=draft_confirm`

Start: `qty=444 reserved=8 available=436 version=0`.

| # | Store order | external_id | ERP order id | Stock (available) | Result |
| --- | --- | --- | --- | --- | --- |
| 1 | SO-261218-00028 | 01MA507TDEE82JDHZFFMFW0MVW | **01a28a03-e9bb-7f59-87b3-fb7ab0466bad** | 436 → 434 (−2) | confirmed, http 201 |
| 2 | SO-261218-00029 | 01MA507TF8KSETE69Z0GG6YZK4 | — (no confirmed ERP order) | 434 → 434 (unchanged) | `rejected_out_of_stock`, http 409, asked 435 of 434 |
| 3 | SO-261218-00030 | 01MA507THDD7C6FQJXR54CXPST | **01a28a03-ea36-73ce-b4c5-0a748d7e996e** (same before and after the retry) | −2, not −4 | confirmed after a lost reply; one order per external ref |

Exit code 0.

### `--mode=confirm_now`

Start: `qty=444 reserved=0 available=444 version=0`.

| # | Store order | external_id | ERP order id | Stock (available) | Result |
| --- | --- | --- | --- | --- | --- |
| 1 | SO-261218-00031 | 01MA508HHM4320KJJRRKJ671KB | **01a28a04-4642-754b-87ed-06b27144c01c** | 444 → 442 (−2) | confirmed, http 201 |
| 2 | SO-261218-00032 | 01MA508HK5R0MAPCE8HXS5B9G2 | — (no confirmed ERP order) | 442 → 442 (unchanged) | `rejected_out_of_stock`, http 409, asked 443 of 442 |
| 3 | SO-261218-00033 | 01MA508HMFFZDVFPTQBCHGN0QZ | **01a28a04-469a-74c7-a82b-e48b3b24daec** (same before and after the retry) | −2, not −4 | confirmed after a lost reply; one order per external ref |

Exit code 0.

Neither run produced an invoice number: the ERP returned no invoice on confirm. The store
stores the number when the ERP sends one and never invents it (ADR-002) — this is a gap on
the ERP side to confirm, not a store behaviour.

## What the gate changed in the store

The first run failed, and every failure was on the store's side:

1. The order payload did not match the ERP's contract (`externalRef`/`lines`/`qty`, and
   `price` is the **unit** price, not the line total).
2. Every non-2xx was mapped to "ERP unavailable", so a hard validation refusal was parked
   at `pending_sync` and retried forever. Refusals are now terminal and visible.
3. `customerId` is required and the ERP has no walk-in customer; a guest is provisioned as
   an ERP customer at first checkout, keyed on the phone number, with the trader row
   locked so two simultaneous checkouts cannot create two customers.

## Flags — deliberately still off

Read live on ١٨/١٢/٢٠٢٦ (`config('services.erp')`, not the config file):

```
erp_enabled: false   base_url: null   order_mode: draft_confirm
customer_provisioning: false   warehouse_id: null
```

The gate is open, but the store has no production ERP endpoint configured at all. A flag
pointing at nothing proves nothing, so `confirm_now` and `ERP_CUSTOMER_PROVISIONING` stay
off until a real endpoint exists; then both are flipped deliberately and the live values
are read back the same way they were read here.
