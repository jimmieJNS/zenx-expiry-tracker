# zenX Expiry Tracker — Instructions

## Install
1. Copy `ZenxAdhesiveExpiry` into `zc_plugins/` (so the path is
   `zc_plugins/ZenxAdhesiveExpiry/v1.0.4/`).
2. Admin > Modules > Plugin Manager: install **zenX Expiry Tracker**.
3. The page appears under **Catalog > zenX Expiry Tracker** for the Superuser
   profile. Grant other profiles in Admin Access if wanted.

## Use
- **Add a batch:** search the product by model or name, click it, enter the
  batch quantity and the use-by date off the package. A month like
  `2025-07` means use by the end of July 2025. Add location/note/received
  date if useful, then **Add batch**.
- One product can have several batches with different dates. Batch quantity
  is only the amount with that date — the rest of the stock may differ.
- The list is soonest-expiry first. **Red = expired**, **amber = due within
  60 days**. If batch quantities add up to more than the stock quantity,
  the row warns you.
- **In stock, date unknown** lists expiry-sensitive products with stock
  and no batch record. Work through it as you check packages; click
  **Record date** on each.
- When a batch is sold through, edit it to **Used** (or **Discarded** if
  thrown out) so it stops counting as active. Delete is for mistakes.
- Check the page monthly: expired count first, then due-within-60-days.

Uninstalling keeps the batch data table.

## Upgrading from v1.0.1 or earlier (plugin renamed in v1.0.2)

Copy the `ZenxAdhesiveExpiry` folder into `zc_plugins/`, then install **zenX Expiry Tracker** v1.0.3 from Admin > Plugins > Plugin Manager. Do not uninstall the old plugin first. The installer migrates the old registration, admin page and profile grants; configuration keys, settings and data are unchanged. Once v1.0.3 shows installed and enabled, delete the old plugin folder from `zc_plugins/`.

## v1.0.4 (2026-12-21)

admin layout cleanup — How It Works help, status badges, dark-mode readable cards/rows. Layout only — no settings, data or behavior changes.


## Product edit page (v1.0.6)

Edit any product > Inventory & IDs > **Enable expiry tracker for this product**. Off: no expiry fields and the product is left out of the tracker. On: list, add, edit and delete that product's batches in place — the same records as Catalog > zenX Expiry Tracker, synced both ways. Turning it off keeps existing batches but hides them from the tracker.


## v1.0.7 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
