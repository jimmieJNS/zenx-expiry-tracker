<?php
return [
    'pluginVersion' => 'v1.0.7',
    'pluginName' => 'zenX Expiry Tracker',
    'pluginDescription' => 'Batch-level expiry/use-by tracking for any product that expires — adhesives, caulk, grout, cleaners, food, medicine, paint, chemicals and more: Catalog > zenX Expiry Tracker, soonest-expiry-first list, expired and due-within-60-days flags, unknown-date in-stock candidates, add/edit/delete batches with audit fields.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'changelog' => 'v1.0.7 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error). v1.0.6 2026-12-24: expiry on the product edit page - Enable expiry tracker for this product toggle in Inventory & IDs, list/add/edit/delete batches in place (same records as the tracker page); off hides fields and leaves the product out of tracker lists/counts/unknown-date candidates, batches kept. v1.0.5 was a rig version bump, not deployed. v1.0.4 2026-12-21: admin layout cleanup — How It Works help, status badges, dark-mode readable cards/rows; v1.0.3 2026-12-20: fixed undefined status warning on the admin page when no status filter is in the URL (found in clean-store rig test), full GPL license text, menu wording corrected to Catalog; v1.0.2 2026-12-17: plugin folder and all internal names renamed to zenX (ZenxAdhesiveExpiry folder, zenx_* admin page/files/classes/functions, zenx-* CSS/JS ids), with installer migration from the pre-rename registration, admin page, profile grants and stored setting helpers - configuration keys and zenx_ tables unchanged, delete the old plugin folder after installing; v1.0.1 2026-12-17: database tables renamed to zenx_ prefix (installer migrates legacy table names preserving data; uninstall/purge lists zenx_ tables only). v1.0.0 initial release 2026-12-14; renamed zenX Expiry Tracker (generic, any expiring product) 2026-12-14',
    'github_repo' => '',
    'pluginGroups' => [],
];
