# zenX Expiry Tracker

Batch-level expiry/use-by tracking for any product that expires — adhesives, caulk, grout, cleaners, food, medicine, paint, chemicals and more
in Zen Cart 2.2.x. Encapsulated plugin, no core edits.

- Tools > Expiry Tracker admin page (Superuser profile by default)
- Batches: product, quantity, use-by month/date, location, note, received
  date, status (active/used/discarded), created/updated by + time
- Soonest expiry first; expired red, due within 60 days amber
- Counts: expired, due within 60 days, active batches, date-unknown
- Unknown-date section lists in-stock expiry-sensitive products with no batch
  record, so dates can be recorded off the can as stock is checked
- Warns when active batch quantities exceed the product's stock quantity

## Install

1. Copy `JnsAdhesiveExpiry` into `zc_plugins/` (path
   `zc_plugins/JnsAdhesiveExpiry/v1.0.0/`).
2. Admin > Modules > Plugin Manager > install **zenX Expiry Tracker**.
   This creates the `<prefix>jns_adhesive_expiry_batches` table
   (`DB_PREFIX` honoured) and registers Tools > Expiry Tracker for the
   Superuser profile; grant other profiles in Admin Access if wanted.
   No configuration settings and no external service.

## Upgrade

Copy the new folder over `zc_plugins/JnsAdhesiveExpiry/`, then Plugin
Manager > Upgrade when prompted. Schema creation is idempotent and
batch data is preserved.

## Uninstall / purge

Plugin Manager > Uninstall removes only the Tools menu registration;
the batch table is **retained** so expiry history is not lost, and
reinstalling reuses it. Complete purge (optional, irreversible - back
up first), replacing `<prefix>` with your `DB_PREFIX` (often empty):

```sql
DROP TABLE IF EXISTS <prefix>jns_adhesive_expiry_batches;
```

Then delete `zc_plugins/JnsAdhesiveExpiry/`.

GPL-2.0-or-later. See INSTRUCTIONS.md.
