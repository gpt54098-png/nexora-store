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
