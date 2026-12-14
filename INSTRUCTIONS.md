# zenX Adhesive Expiry Tracker — Instructions

## Install
1. Copy `JnsAdhesiveExpiry` into `zc_plugins/` (so the path is
   `zc_plugins/JnsAdhesiveExpiry/v1.0.0/`).
2. Admin > Modules > Plugin Manager: install **zenX Adhesive Expiry Tracker**.
3. The page appears under **Tools > Adhesive Expiry** for the Superuser
   profile. Grant other profiles in Admin Access if wanted.

## Use
- **Add a batch:** search the product by model or name, click it, enter the
  batch quantity and the use-by date off the can/tube. A month like
  `2025-07` means use by the end of July 2025. Add location/note/received
  date if useful, then **Add batch**.
- One product can have several batches with different dates. Batch quantity
  is only the amount with that date — the rest of the stock may differ.
- The list is soonest-expiry first. **Red = expired**, **amber = due within
  60 days**. If batch quantities add up to more than the stock quantity,
  the row warns you.
- **In stock, date unknown** lists adhesive/sealant-type products with stock
  and no batch record. Work through it as you check cans; click
  **Record date** on each.
- When a batch is sold through, edit it to **Used** (or **Discarded** if
  thrown out) so it stops counting as active. Delete is for mistakes.
- Check the page monthly: expired count first, then due-within-60-days.

Uninstalling keeps the batch data table.
