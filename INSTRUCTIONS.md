# zenX Expiry Tracker — Instructions

## Install
1. Copy `JnsAdhesiveExpiry` into `zc_plugins/` (so the path is
   `zc_plugins/JnsAdhesiveExpiry/v1.0.0/`).
2. Admin > Modules > Plugin Manager: install **zenX Expiry Tracker**.
3. The page appears under **Tools > Expiry Tracker** for the Superuser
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

## Upgrade

Copy the new `JnsAdhesiveExpiry` folder over `zc_plugins/JnsAdhesiveExpiry/`,
then Plugin Manager > Upgrade when prompted. Batch data is preserved.

## Uninstall / purge

Plugin Manager > Uninstall removes only the Tools menu registration; the
`<prefix>jns_adhesive_expiry_batches` table is retained and reinstalling
reuses it. To purge completely (irreversible, back up first), replace
`<prefix>` with your `DB_PREFIX` (often empty), run
`DROP TABLE IF EXISTS <prefix>jns_adhesive_expiry_batches;`, then delete
`zc_plugins/JnsAdhesiveExpiry/`. No external service is contacted.
