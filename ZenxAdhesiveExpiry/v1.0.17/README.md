# zenX Expiry Tracker

Batch-level expiry/use-by tracking for any product that expires — adhesives, caulk, grout, cleaners, food, medicine, paint, chemicals and more
in Zen Cart 2.2.x. Encapsulated plugin, no core edits. Admin only — customers never see it.

- Catalog > zenX Expiry Tracker admin page (Superuser profile by default)
- Batches: product, quantity, use-by month/date, location, note, purchased-on date,
  received date, status (active/used/discarded by default), created/updated by + time
- Soonest expiry first; expired red, due within the due-soon window amber
  (the window is a setting, 60 days by default)
- Counts: expired, due within the window, live batches, archived, date-unknown
- Unknown-date section lists in-stock expiry-sensitive products with no batch
  record, so dates can be recorded off the package as stock is checked
- Warns when live batch quantities exceed the product's stock quantity
- Admin alert banner with a per-admin snooze ("Remind me in … days")
- Batches can also be managed on the product edit page (Inventory & IDs)

GPL-2.0-or-later. See INSTRUCTIONS.md for install and use.

## v1.0.17 (2026-12-31)

Review fixes. **Please look over long notes and locations after
upgrading:** text that an older version cut off in the middle of a code
can keep a small piece of it, such as `&a` at the end of a note. That
piece cannot be recovered automatically; edit the batch to remove it.

- Editing a finished batch no longer makes it live again. If a batch's
  status is no longer in the Batch statuses setting (renamed or
  removed), both edit screens offer that status, selected, and saving
  keeps it unless you pick a different one.
- Renaming the first (live) status can no longer switch off every
  expiry warning unnoticed: while batches still use the old name, the
  rename is refused unless you tick "Move existing batches if I rename
  the first (live) status", which moves them to the new name.
- Batch status names are checked: one word of letters, numbers, `-` or
  `_`, no repeats, and `expired`, `due_soon`, `archived` and `all` are
  reserved for the plugin's own lists. A name that does not fit is
  refused with the reason instead of being dropped silently.
- A snooze request naming a batch that does not exist (including a
  very large, negative or non-numeric number) now stores nothing and
  logs nothing; from a mix, only real batches are snoozed. The
  banner's own button still snoozes every batch it counts.
- A snoozed batch shows again as soon as it expires, and when its
  use-by date is corrected. The snooze also ends on the right day:
  "5 days" brings the alert back on the fifth day, as documented.
  (A batch that was already expired when snoozed stays snoozed for
  the chosen period.)
- The snooze table is created by the installer only, not on admin
  page views.
- A batch whose product was deleted no longer warns that batches
  exceed stock; there is no stock figure for a deleted product.
- When a save is refused (for example a fractional quantity or a
  mistyped date), the tracker page keeps everything you typed. An old
  batch whose stored date is outside the Earliest/Latest year
  settings can still be marked used/discarded without widening the
  range, as long as the date itself is unchanged.
- The product-page panel's fields are no longer part of the product
  form: saving the product neither submits them nor is blocked by
  them (for example a half-typed panel quantity of 2.5).
- Settings are validated instead of silently adjusted: an over-long
  keyword list (over 50 keywords or 1,000 characters), an out-of-range
  number or an over-long hint is refused with a message and the old
  value kept; the last keyword is never cut in half. A note or
  location over its length limit is likewise refused, not cut.
- Search text containing `%` or `_` is matched literally.
- Documentation tidied: version history in order, the due-soon window
  described as the setting it is, one Plugin Manager path, and the
  snooze credited to v1.0.11 (see below).

## v1.0.16 (2026-12-30)

- Text garbled by older versions is now fully cleaned on upgrade, however
  many times it had been saved. (If you really meant to store text such as
  `&amp;`, check it after upgrading.)
- Mistyped years are refused. The accepted range is two settings,
  2000 to 2100 by default.
- Every label in Settings is tied to its field.
- Saving a batch that no longer exists says so.
- The lists scroll sideways inside the page on narrow screens.
- The unknown-date keyword match also works on MySQL 5.7.

## v1.0.15 (2026-12-30)

Review fixes. **Please check your use-by dates after upgrading:** in
earlier versions, opening a batch to edit it and saving — even with
nothing changed — moved a full date (for example 2026-12-15) to the
last day of that month, so an expired batch could stop showing as
expired. Dates already changed that way cannot be recovered
automatically. From v1.0.15 the edit form shows exactly what was
entered and saving it unchanged changes nothing.

- Notes and locations containing `&` or quotes no longer gain extra
  characters (`&amp;`, `&amp;amp;`, ...) on every save. Text already
  stored with those extra characters is cleaned once, automatically,
  on upgrade.
- A long note or location with accented letters, a very large batch
  quantity, or a fractional quantity (batch quantity is a **whole
  number**) now gets a plain message instead of a database error.
- A form field sent as a list instead of text no longer logs PHP
  warnings.
- Uninstalling now removes the admin-profile grants for the tracker
  page. The data tables kept are named under Uninstall below.
- Saving in the product-page panel no longer queues "Batch saved"
  messages for the next admin page.
- The alert banner and the product-page panel only appear for admins
  whose profile may open Catalog > zenX Expiry Tracker.
- A batch whose product was deleted is named as a deleted product in
  the list and banner, and can still be edited or deleted.
- Product search and the list filters handle `&` and accented letters.
- Pressing Enter in a panel field saves that batch instead of
  submitting the product form.
- Unknown-date candidate keywords match whole words (allowing a
  simple plural), so `paint` no longer finds "painting". The keyword
  list is a setting — put your own language's words in it.

## v1.0.14 (2026-12-30)

Admin list pagination: the working list opens on live batches,
soonest expiry first, with Expired, Due-soon, each finished status,
**Archived** (used / discarded) and All as counted tabs and cards.
Search plus an expiry-date range; batches and the unknown-date list
page through everything at the **List rows per page** setting
(default 25; 10/25/50/100 in the filter), replacing the unknown-date
list cap. Banner, snooze and admin-only behaviour unchanged; nothing
is deleted.

## v1.0.13 (2026-12-30)

Hardcoded values moved to Settings on the tracker page, defaults shown
beside each field: due-soon counts and the tracker page use the
due-soon window setting, unknown-date candidate keywords, product
search limit, batch statuses (comma list; first is the live/default
status used by counts and the banner), unknown-list hint and review
hint wording. Existing batches, banner on/off and snooze choices are
unchanged.

## v1.0.12 (2026-12-30)

Banner settings on the tracker page: **Show banner** on/off (off =
don't show the banner at all; batches unchanged), your own
**Remind-me-in day choices** (comma list, 1-365 days, up to 10;
default 5,10,15,20,25), and the due-soon window in days (default 60).
Defaults are shown beside each field.

## v1.0.11 (2026-12-30)

Snooze timer on the alert banner: **Remind me in 5 / 10 / 15 / 20 /
25 days** hides the shown alert(s) for your admin account until that
date, then it returns. Other alerts still show. The **× Remind me
next time** button still hides it for that page view only. Snoozing
changes nothing underneath.

## v1.0.10 (2026-12-30)

Alert banner is inline at the top of the admin page (never covers
content) with an **× Remind me next time** control — hides it for
that page view only; it returns on the next admin visit, underlying
batches unchanged.

## v1.0.9 (2026-12-30)

Admin alert banner on every admin page when batches are expired or
due within the alert window (60 days by default): red for expired,
amber for due soon, soonest batch named, links to Catalog > zenX
Expiry Tracker, admin only, nothing customer-facing.

## v1.0.8 (2026-12-30)

**Purchased on** date on every batch — the date the shop bought it,
kept separate from the received date. It shows in the tracker list
and can be entered or changed on Catalog > zenX Expiry Tracker and on
the product edit page. The new column is added automatically;
existing batches keep their dates and simply start with Purchased
blank.

## v1.0.7 (2026-12-30)

Direct-access guards: opening a plugin PHP file by its web address
now shows "Illegal Access" instead of a server error.

## v1.0.6 (2026-12-24)

Expiry on the product edit page: **Enable expiry tracker for this
product** toggle in Inventory & IDs; list, add, edit and delete that
product's batches in place — the same records as Catalog > zenX
Expiry Tracker, synced both ways. Turning it off keeps existing
batches but hides them from the tracker lists, counts and
unknown-date candidates.

## v1.0.5

Rig version bump, not deployed.

## v1.0.4 (2026-12-21)

Admin layout cleanup — How It Works help, status badges, dark-mode
readable cards/rows. Layout only.

## v1.0.3 (2026-12-20)

Fixed an undefined-status warning on the admin page when no status
filter is in the URL (found in clean-store rig test), full GPL
license text, menu wording corrected to Catalog.

## v1.0.2 (2026-12-17)

Plugin folder and all internal names renamed to zenX
(`ZenxAdhesiveExpiry` folder, `zenx_*` admin page/files/classes),
with installer migration from the pre-rename registration, admin
page, profile grants and stored setting helpers. Configuration keys
and `zenx_` tables unchanged; delete the old plugin folder after
installing.

## v1.0.1 (2026-12-17)

Database tables renamed to the `zenx_` prefix (installer migrates
legacy table names preserving data; uninstall lists `zenx_` tables
only).

## v1.0.0 (2026-12-14)

Initial release; renamed zenX Expiry Tracker (generic, any expiring
product).

## Upgrading from v1.0.1 or earlier (plugin renamed in v1.0.2)

Copy the `ZenxAdhesiveExpiry` folder into `zc_plugins/`, then install
**zenX Expiry Tracker** from Admin > Modules > Plugin Manager. Do not
uninstall the old plugin first. The installer migrates the old
registration, admin page and profile grants; configuration keys,
settings and data are unchanged. Once the new version shows installed
and enabled, delete the old plugin folder from `zc_plugins/`.

## Admin alert banner

When any live batch is expired or due within the alert window (60
days by default), every admin page shows an inline banner at the top:
red for expired, amber for due soon, naming the soonest batch and
linking to Catalog > zenX Expiry Tracker. Admin only — customers
never see it. Banner on/off, Remind-me-in day choices and the
due-soon window are settings on the tracker page.

The banner has an **× Remind me next time** button: it hides the
banner for that page view only. **Remind me in … days** snoozes the
shown batches for your admin account; the alert returns on that
date, sooner if a snoozed batch expires or its use-by date is
corrected.

Two legacy constants still override the settings if defined:
`ZENX_EXPIRY_ALERT_BANNER` (false = never show the banner) and
`ZENX_EXPIRY_ALERT_DAYS` (due-soon window in days; the tracker page
and counts follow it too). To use them, create a file such as
`admin/includes/extra_datafiles/zenx_expiry_overrides.php` in your
admin folder containing, for example:
`<?php define('ZENX_EXPIRY_ALERT_DAYS', 90);`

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
