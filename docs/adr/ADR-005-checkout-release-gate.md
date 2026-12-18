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
`design/premium-commerce`, using `nexora:verify-erp`. Both order paths were run.

| | `draft_confirm` | `confirm_now` |
| --- | --- | --- |
| 1. confirmation end to end | pass — 201, stock moved exactly 2 | **pass** — one order at 201, stock moved exactly 2 |
| 2. insufficient stock | pass — refusal, stock untouched, no order | **pass** — `rejected_out_of_stock` / 409, stock untouched, no order |
| 3. retry after a lost reply | pass — same ERP order id, one order per external ref, deduction 2 not 4 | **pass** — same ERP order id, one order per external ref, deduction 2 not 4 |
| exit code | 0 | 0 |

Evidence held by the ERP-side agent: the verifier's stdout for both runs, which carries
the store order number, the `external_id`, the ERP order id and the ERP's `available`
before and after each case. Those ids are not reproduced here — a pass written from a
summary is weaker than one that can be traced to the run's own output, so the stdout is
the record. Ask for it if the file needs the ids inline.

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
