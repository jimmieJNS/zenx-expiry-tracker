# zenX Expiry Tracker — Instructions

## Install
1. Copy `ZenxAdhesiveExpiry` into `zc_plugins/` (so the path is
   `zc_plugins/ZenxAdhesiveExpiry/v1.0.14/`).
2. Admin > Modules > Plugin Manager: install **zenX Expiry Tracker**.
3. The page appears under **Catalog > zenX Expiry Tracker** for the Superuser
   profile. Grant other profiles in Admin Access if wanted.

## Use
- **Add a batch:** search the product by model or name, click it, enter the
  batch quantity and the use-by date off the package. A month like
  `2025-07` means use by the end of July 2025. Add location/note, the purchased-on date
  and received date if useful, then **Add batch**.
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

Copy the `ZenxAdhesiveExpiry` folder into `zc_plugins/`, then install **zenX Expiry Tracker** v1.0.14 from Admin > Plugins > Plugin Manager. Do not uninstall the old plugin first. The installer migrates the old registration, admin page and profile grants; configuration keys, settings and data are unchanged. Once v1.0.14 shows installed and enabled, delete the old plugin folder from `zc_plugins/`.

## v1.0.4 (2026-12-21)

admin layout cleanup — How It Works help, status badges, dark-mode readable cards/rows. Layout only — no settings, data or behavior changes.


## Product edit page (v1.0.6)

Edit any product > Inventory & IDs > **Enable expiry tracker for this product**. Off: no expiry fields and the product is left out of the tracker. On: list, add, edit and delete that product's batches in place — the same records as Catalog > zenX Expiry Tracker, synced both ways. Turning it off keeps existing batches but hides them from the tracker.


## v1.0.7 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.


## v1.0.14 (2026-12-30)

Admin list pagination: the working list opens on active batches,
soonest expiry first, with Expired, Due-soon, each finished status,
**Archived** (used / discarded) and All as counted tabs and cards.
Search plus an expiry-date range; batches and the unknown-date list
page through everything at the new **List rows per page** setting
(default 25; 10/25/50/100 in the filter), replacing the unknown-date
list cap. Banner, snooze and admin-only behaviour unchanged; nothing
is deleted.

## v1.0.13 (2026-12-30)

Hardcoded values moved to Settings on the tracker page, defaults shown beside each field: due-soon counts and the tracker page now use the due-soon window setting (was a fixed 60 that could disagree with the banner), unknown-date candidate keywords and list limit, product search limit, batch statuses (comma list; first is the live/default status used by counts and the banner - renaming a status does not rename existing batches), unknown-list hint and review hint wording. Existing batches, banner on/off and snooze choices are unchanged.

## v1.0.12 (2026-12-30)

Banner settings on the tracker page: **Show banner** on/off (off = don't show the banner at all; batches unchanged), your own **Remind-me-in day choices** (comma list, 1-365 days, up to 10; default 5,10,15,20,25), and the due-soon window in days (default 60). Defaults are shown beside each field.

## v1.0.11 (2026-12-30)

Snooze timer on the alert banner: **Remind me in 5 / 10 / 15 / 20 / 25 days** hides the shown alert(s) for your admin account until that date, then it returns. Other alerts still show. The **× Remind me next time** button still hides it for that page view only. Snoozing changes nothing underneath.

## v1.0.10 (2026-12-30)

- **Purchased on** date on every batch — the date the shop bought it, kept
  separate from the received date. It shows in the tracker list and can be
  entered or changed on Catalog > zenX Expiry Tracker and on the product
  edit page. The new column is added automatically; existing batches keep
  their dates and simply start with Purchased blank.

## Admin alert banner (v1.0.9, settings v1.0.12)

When any active batch is expired or due within the alert window (60 days by default), every admin page shows an inline banner at the top: red for expired, amber for due soon, naming the soonest batch and linking to Catalog > zenX Expiry Tracker. Admin only — customers never see it. Banner on/off, Remind-me-in day choices and the due-soon window are settings on the tracker page (Banner settings). The legacy constants `ZENX_EXPIRY_ALERT_DAYS` / `ZENX_EXPIRY_ALERT_BANNER`, if defined, still override.

The banner has an **× Remind me next time** button: it hides the banner for that page view only so it never covers your work. It comes back on your next admin visit until the batches are dealt with — dismissing it does not clear anything.
