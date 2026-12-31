# zenX Expiry Tracker — Instructions

Batch-level expiry/use-by tracking for any product that expires, in
Zen Cart 2.2.x. Encapsulated plugin, no core edits. Admin only —
customers never see it. Each batch records a use-by date, a
purchased-on date and a received date.

## Install
1. Copy `ZenxAdhesiveExpiry` into `zc_plugins/` (so the path is
   `zc_plugins/ZenxAdhesiveExpiry/v1.0.17/`).
2. Admin > Modules > Plugin Manager: install **zenX Expiry Tracker**.
3. The page appears under **Catalog > zenX Expiry Tracker** for the
   Superuser profile. Grant other profiles in Admin Access if wanted.

Upgrading: copy the new `ZenxAdhesiveExpiry` folder into
`zc_plugins/` the same way, then upgrade in Admin > Modules > Plugin
Manager. Do not uninstall first; batches, settings and snoozes are
kept. Once the new version shows installed and enabled, the old
version folder can be deleted. Upgrading from v1.0.1 or earlier (the
plugin was renamed in v1.0.2): the installer migrates the old
registration, admin page and profile grants automatically.

**After upgrading to v1.0.17, look over long notes and locations:**
text an older version cut off in the middle of a code can keep a
small piece of it, such as `&a` at the end of a note. Edit the batch
to remove it.

## Use
- **Add a batch:** search the product by model or name, click it, enter
  the batch quantity (a whole number) and the use-by date off the
  package. A month like `2025-07` means use by the end of July 2025.
  Add location/note, the purchased-on date and received date if
  useful, then **Add batch**. Batches can also be added and edited on
  the product edit page: Inventory & IDs > **Enable expiry tracker
  for this product**. Same records, either screen.
- One product can have several batches with different dates. Batch
  quantity is only the amount with that date — the rest of the stock
  may differ. If live batch quantities add up to more than the stock
  quantity, the row warns you.
- The list is soonest-expiry first. **Red = expired**, **amber = due
  within the due-soon window** (a setting, 60 days by default). Tabs
  and cards count Expired, Due-soon, each status, Archived and All;
  every list pages through all matching batches.
- **In stock, date unknown** lists expiry-sensitive products with
  stock and no live batch record. Work through it as you check
  packages; click **Record date** on each.
- When a batch is sold through, edit it to a finished status (for
  example Used, or Discarded if thrown out) so it stops counting as
  live. Delete is for mistakes.
- If a batch's status is no longer in the Batch statuses setting, the
  edit screens still offer that status, selected, and saving keeps it
  unless you pick a different one — editing the note never makes a
  finished batch live again.
- If a save is refused, the page keeps everything you typed and says
  what to fix.

## Alert banner and snooze
When any live batch is expired or due within the window, every admin
page shows an inline banner at the top (red for expired, amber for
due soon), naming the soonest batch. **× Remind me next time** hides
it for that page view only. **Remind me in … days** snoozes the shown
batches for your admin account: the alert returns on that date,
sooner if a snoozed batch expires or its use-by date is corrected.
Snoozing changes nothing underneath.

## Settings
Settings live at the bottom of Catalog > zenX Expiry Tracker, each
with its default shown beside the field: show banner on/off,
Remind-me-in day choices, due-soon window days, earliest/latest year
accepted, unknown-date candidate keywords, list rows per page,
product search limit, batch statuses, and the two hint texts.

- **Batch statuses:** comma list of one-word statuses; the first is
  the live/default status used by counts and the banner. `expired`,
  `due_soon`, `archived` and `all` are reserved for the plugin's own
  lists. Renaming a status does not rename existing batches. To
  rename the first (live) status while batches still use the old
  name, tick **Move existing batches if I rename the first (live)
  status** — otherwise the rename is refused, so expiry warnings
  cannot switch off unnoticed.
- A setting that does not validate (for example a keyword list over
  50 keywords or 1,000 characters) is refused with a message and its
  old value kept; nothing is silently cut or adjusted. The other
  settings still save, and what you typed stays on screen.

## Uninstall

Admin > Modules > Plugin Manager > uninstall **zenX Expiry Tracker**.
That removes the Catalog menu page and every admin profile's grant
for it. It deliberately **keeps the plugin's four data tables** (your
batch records, per-product on/off switches, settings and banner
snoozes), so reinstalling later picks everything back up:

- `<prefix>zenx_adhesive_expiry_batches`
- `<prefix>zenx_adhesive_expiry_products`
- `<prefix>zenx_adhesive_expiry_settings`
- `<prefix>zenx_expiry_alert_snoozes`

`<prefix>` is your store's table prefix (often empty). To remove the
data for good, back up first, then drop those four tables, for
example in phpMyAdmin or with SQL:
`DROP TABLE zenx_adhesive_expiry_batches, zenx_adhesive_expiry_products, zenx_adhesive_expiry_settings, zenx_expiry_alert_snoozes;`
(adding your prefix to each name if your store uses one).

## Version history

See README.md — the full history lives there, newest first, so the
two files cannot disagree.
