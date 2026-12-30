# zenX Expiry Tracker

Batch-level expiry/use-by tracking for any product that expires — adhesives, caulk, grout, cleaners, food, medicine, paint, chemicals and more
in Zen Cart 2.2.x. Encapsulated plugin, no core edits.

- Catalog > zenX Expiry Tracker admin page (Superuser profile by default)
- Batches: product, quantity, use-by month/date, location, note, received
  date, status (active/used/discarded), created/updated by + time
- Soonest expiry first; expired red, due within 60 days amber
- Counts: expired, due within 60 days, active batches, date-unknown
- Unknown-date section lists in-stock expiry-sensitive products with no batch
  record, so dates can be recorded off the can as stock is checked
- Warns when active batch quantities exceed the product's stock quantity

GPL-2.0-or-later. See INSTRUCTIONS.md.

## Upgrading from v1.0.1 or earlier (plugin renamed in v1.0.2)

Copy the `ZenxAdhesiveExpiry` folder into `zc_plugins/`, then install **zenX Expiry Tracker** v1.0.3 from Admin > Plugins > Plugin Manager. Do not uninstall the old plugin first. The installer migrates the old registration, admin page and profile grants; configuration keys, settings and data are unchanged. Once v1.0.3 shows installed and enabled, delete the old plugin folder from `zc_plugins/`.

## v1.0.4 (2026-12-21)

admin layout cleanup — How It Works help, status badges, dark-mode readable cards/rows. Layout only — no settings, data or behavior changes.


## Product edit page (v1.0.6)

Edit any product > Inventory & IDs > **Enable expiry tracker for this product**. Off: no expiry fields and the product is left out of the tracker. On: list, add, edit and delete that product's batches in place — the same records as Catalog > zenX Expiry Tracker, synced both ways. Turning it off keeps existing batches but hides them from the tracker.


## v1.0.7 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
