<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Expiry Tracker: batch-level expiry records. */
class ZenxAdhesiveExpiryManager
{
    public static function table()
    {
        return defined('TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES')
            ? TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES
            : DB_PREFIX . 'zenx_adhesive_expiry_batches';
    }

    public static function ensureSchema()
    {
        static $done = false;
        if ($done) return;
        $done = true;
        global $db;
        // Fast path: everything already exists (the usual case) - no DDL,
        // no seed inserts on every page view.
        try {
            $names = [self::table(), self::settingsTable(), self::productsTable()];
            $in = "'" . implode("','", array_map('zen_db_input', $names)) . "'";
            $rs = $db->Execute("SELECT TABLE_NAME FROM information_schema.TABLES"
                . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (" . $in . ")");
            $found = [];
            while (!$rs->EOF) { $found[] = (string)$rs->fields['TABLE_NAME']; $rs->MoveNext(); }
            if (count($found) === 3) {
                $col = $db->Execute("SHOW COLUMNS FROM " . self::table() . " LIKE 'purchased_date'");
                $sv = $db->Execute("SHOW COLUMNS FROM " . self::settingsTable() . " LIKE 'setting_value'");
                if (!$col->EOF && !$sv->EOF
                    && stripos((string)$sv->fields['Type'], 'varchar(255)') === false) {
                    self::cleanStoredEntitiesOnce();
                    return;
                }
            }
        } catch (Throwable $e) {
        }
        $db->Execute("CREATE TABLE IF NOT EXISTS " . self::table() . " (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            products_id INT UNSIGNED NOT NULL,
            batch_qty INT NOT NULL DEFAULT 0,
            expiry_date DATE NULL,
            expiry_label VARCHAR(20) NOT NULL DEFAULT '',
            location VARCHAR(120) NOT NULL DEFAULT '',
            note VARCHAR(255) NOT NULL DEFAULT '',
            received_date DATE NULL,
            purchased_date DATE NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_by VARCHAR(80) NOT NULL DEFAULT '',
            updated_by VARCHAR(80) NOT NULL DEFAULT '',
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_products (products_id),
            KEY idx_status_expiry (status, expiry_date)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        // v1.0.8: purchased-on date (when the shop bought the batch),
        // separate from received_date. Add the column to existing tables.
        $rs = $db->Execute("SHOW COLUMNS FROM " . self::table() . " LIKE 'purchased_date'");
        if ($rs->EOF) {
            $db->Execute("ALTER TABLE " . self::table()
                . " ADD purchased_date DATE NULL AFTER received_date");
        }
        $db->Execute("CREATE TABLE IF NOT EXISTS " . self::settingsTable() . " (
            setting_key VARCHAR(64) NOT NULL,
            setting_value VARCHAR(1000) NOT NULL DEFAULT '',
            PRIMARY KEY (setting_key)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        // v1.0.13: keyword/hint settings can exceed the old 255 chars.
        $col = $db->Execute("SHOW COLUMNS FROM " . self::settingsTable() . " LIKE 'setting_value'");
        if (!$col->EOF && stripos((string)$col->fields['Type'], 'varchar(255)') !== false) {
            $db->Execute("ALTER TABLE " . self::settingsTable()
                . " MODIFY setting_value VARCHAR(1000) NOT NULL DEFAULT ''");
        }
        foreach (self::defaults() as $k => $v) {
            $db->Execute("INSERT IGNORE INTO " . self::settingsTable()
                . " (setting_key, setting_value) VALUES ('" . zen_db_input($k) . "', '"
                . zen_db_input($v) . "')");
        }
        $db->Execute("CREATE TABLE IF NOT EXISTS " . self::productsTable() . " (
            products_id INT UNSIGNED NOT NULL,
            enabled TINYINT NOT NULL DEFAULT 0,
            updated_by VARCHAR(80) NOT NULL DEFAULT '',
            updated_at DATETIME NULL,
            PRIMARY KEY (products_id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        self::cleanStoredEntitiesOnce();
    }

    /**
     * One-time repair (v1.0.15): earlier versions stored location/note
     * after Zen Cart's admin filter had encoded &, quotes and angle
     * brackets, and re-encoded them on every save, so the text grew
     * (& -> &amp; -> &amp;amp; ...). Decode each stored value until
     * no layer is left, then never again.
     * Guarded by a settings flag row.
     */
    private static function cleanStoredEntitiesOnce()
    {
        global $db;
        try {
            $rs = $db->Execute("SELECT setting_value FROM " . self::settingsTable()
                . " WHERE setting_key = 'entities_cleaned_v116' LIMIT 1");
            if (!$rs->EOF) return;
            $rows = $db->Execute("SELECT id, location, note FROM " . self::table()
                . " WHERE location LIKE '%&%' OR note LIKE '%&%'");
            while (!$rows->EOF) {
                $loc = self::fullyDecoded((string)$rows->fields['location']);
                $note = self::fullyDecoded((string)$rows->fields['note']);
                if ($loc !== (string)$rows->fields['location']
                    || $note !== (string)$rows->fields['note']) {
                    $db->Execute("UPDATE " . self::table() . " SET location = '"
                        . zen_db_input(mb_substr($loc, 0, 120, 'UTF-8')) . "', note = '"
                        . zen_db_input(mb_substr($note, 0, 255, 'UTF-8'))
                        . "' WHERE id = " . (int)$rows->fields['id']);
                }
                $rows->MoveNext();
            }
            $db->Execute("INSERT IGNORE INTO " . self::settingsTable()
                . " (setting_key, setting_value) VALUES ('entities_cleaned_v116', '1')");
        } catch (Throwable $e) {
        }
    }

    /** Undo any number of encoding layers. Each pass only gets shorter. */
    private static function fullyDecoded($text)
    {
        do {
            $before = $text;
            $text = htmlspecialchars_decode($text, ENT_QUOTES);
        } while ($text !== $before);
        return $text;
    }

    /** Can the signed-in admin open the tracker page? Banner/panel gate. */
    public static function adminCanAccess()
    {
        if (empty($_SESSION['admin_id'])) return false;
        if (function_exists('check_page')) {
            try { return (bool)check_page('zenx_adhesive_expiry'); } catch (Throwable $e) {}
        }
        global $db;
        try {
            $rs = $db->Execute("SELECT a.admin_profile FROM " . TABLE_ADMIN . " a"
                . " WHERE a.admin_id = " . (int)$_SESSION['admin_id'] . " LIMIT 1");
            if ($rs->EOF) return false;
            if ((int)$rs->fields['admin_profile'] === 1) return true;
            $profiles = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
                ? TABLE_ADMIN_PAGES_TO_PROFILES : DB_PREFIX . 'admin_pages_to_profiles';
            $rs = $db->Execute("SELECT page_key FROM " . $profiles
                . " WHERE profile_id = " . (int)$rs->fields['admin_profile']
                . " AND page_key = 'toolsZenxAdhesiveExpiry' LIMIT 1");
            return !$rs->EOF;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function productsTable()
    {
        return DB_PREFIX . 'zenx_adhesive_expiry_products';
    }

    public static function settingsTable()
    {
        return DB_PREFIX . 'zenx_adhesive_expiry_settings';
    }

    public static function defaults()
    {
        return [
            'alert_banner_enabled' => '1',    // expired/due-soon banner in admin
            'alert_snooze_days' => '5,10,15,20,25', // Remind-me-in choices (days)
            'alert_days' => '60',             // due-soon window (banner, counts, tracker page)
            'unknown_candidate_keywords' => 'expires,use-by,best by,perishable,food,medicine,vitamin,supplement,battery,paint,chemical,cleaner,primer,adhesive,sealant',
            'earliest_year' => '2000',        // oldest year accepted in a date
            'latest_year' => '2100',          // newest year accepted in a date
            'list_per_page' => '25',          // batches / unknown-date rows per admin page
            'product_search_limit' => '20',
            'batch_statuses' => 'active,used,discarded', // first = live/default status
            'unknown_list_hint' => 'Check the date on the package and click to record it. Nothing here is assumed expired.',
            'review_hint' => 'check this page regularly',
        ];
    }

    public static function settings()
    {
        global $db;
        $out = self::defaults();
        try {
            self::ensureSchema();
            $r = $db->Execute("SELECT setting_key, setting_value FROM " . self::settingsTable());
            while (!$r->EOF) {
                $out[(string)$r->fields['setting_key']] = (string)$r->fields['setting_value'];
                $r->MoveNext();
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    public static function saveSettings(array $values)
    {
        global $db;
        self::ensureSchema();
        foreach (self::defaults() as $k => $def) {
            if (!array_key_exists($k, $values)) continue;
            $v = trim((string)$values[$k]);
            if ($k === 'alert_banner_enabled') $v = ($v === '1') ? '1' : '0';
            if ($k === 'alert_snooze_days') $v = implode(',', self::snoozeDayChoices($v));
            if ($k === 'alert_days') $v = (string)max(1, min(365, (int)$v));
            if ($k === 'earliest_year') $v = (string)max(1900, min(9999, (int)$v));
            if ($k === 'latest_year') $v = (string)max(1900, min(9999, (int)$v));
            if ($k === 'list_per_page') $v = (string)max(5, min(200, (int)$v));
            if ($k === 'product_search_limit') $v = (string)max(1, min(100, (int)$v));
            if ($k === 'batch_statuses') $v = implode(',', self::batchStatuses($v));
            if ($k === 'unknown_candidate_keywords') {
                $v = mb_substr(implode(',', self::unknownKeywords($v)), 0, 1000, 'UTF-8');
            }
            if ($k === 'batch_statuses') {
                $v = mb_substr($v, 0, 1000, 'UTF-8');
            }
            if ($k === 'unknown_list_hint' || $k === 'review_hint') {
                $v = mb_substr($v, 0, 500, 'UTF-8');
                if ($v === '') $v = $def;
            }
            $db->Execute("INSERT INTO " . self::settingsTable()
                . " (setting_key, setting_value) VALUES ('" . zen_db_input($k) . "', '"
                . zen_db_input($v) . "') ON DUPLICATE KEY UPDATE setting_value = '"
                . zen_db_input($v) . "'");
        }
    }

    /** Parse a comma list of snooze day choices: positive whole days,
     *  capped at 365, de-duplicated, sorted, at most 10 choices.
     *  Empty/invalid input falls back to the default 5,10,15,20,25. */
    public static function snoozeDayChoices($raw = null)
    {
        if ($raw === null) {
            $s = self::settings();
            $raw = (string)($s['alert_snooze_days'] ?? '');
        }
        $days = [];
        foreach (explode(',', (string)$raw) as $part) {
            $part = trim($part);
            if ($part === '' || !ctype_digit($part)) continue;
            $d = (int)$part;
            if ($d >= 1 && $d <= 365) $days[$d] = $d;
        }
        $days = array_values($days);
        sort($days);
        $days = array_slice($days, 0, 10);
        return $days !== [] ? $days : [5, 10, 15, 20, 25];
    }

    /** Batch statuses from the setting: comma list, first is the live
     *  (default) status used by counts/banner. Invalid/empty input
     *  falls back to active,used,discarded. */
    public static function batchStatuses($raw = null)
    {
        if ($raw === null) {
            $s = self::settings();
            $raw = (string)($s['batch_statuses'] ?? '');
        }
        $out = [];
        foreach (explode(',', (string)$raw) as $part) {
            $part = strtolower(trim($part));
            if ($part !== '' && preg_match('/^[a-z0-9_-]{1,20}$/', $part)
                && !in_array($part, $out, true)) {
                $out[] = $part;
            }
        }
        return $out !== [] ? $out : ['active', 'used', 'discarded'];
    }

    /** The live/default batch status (first in batch_statuses). */
    public static function activeStatus()
    {
        $statuses = self::batchStatuses();
        return $statuses[0];
    }

    /** Unknown-date candidate keywords from the setting (comma list,
     *  matched on product + category name). Empty setting = no list. */
    public static function unknownKeywords($raw = null)
    {
        if ($raw === null) {
            $s = self::settings();
            $raw = (string)($s['unknown_candidate_keywords'] ?? '');
        }
        $out = [];
        foreach (explode(',', (string)$raw) as $part) {
            $part = trim($part);
            if ($part !== '' && !in_array($part, $out, true)) $out[] = mb_substr($part, 0, 60, 'UTF-8');
        }
        return $out;
    }

    /** Due-soon window in days (alert_days setting). */
    public static function alertDays()
    {
        if (defined('ZENX_EXPIRY_ALERT_DAYS')) {
            return max(1, min(365, (int)ZENX_EXPIRY_ALERT_DAYS));
        }
        $s = self::settings();
        return max(1, min(365, (int)($s['alert_days'] ?? 60)));
    }

    /** [earliest, latest] year accepted in any date (settings). */
    public static function yearRange()
    {
        $s = self::settings();
        $a = (int)($s['earliest_year'] ?? 2000);
        $b = (int)($s['latest_year'] ?? 2100);
        return [min($a, $b), max($a, $b)];
    }

    /** Is the year of a YYYY-MM-DD date inside yearRange()? */
    public static function yearAllowed($date)
    {
        [$from, $to] = self::yearRange();
        $y = (int)substr((string)$date, 0, 4);
        return $y >= $from && $y <= $to;
    }

    /** Admin list rows per page (list_per_page setting, default 25). */
    public static function listPerPage()
    {
        $s = self::settings();
        return max(5, min(200, (int)($s['list_per_page'] ?? 25)));
    }



    /** Per-product opt-in (v1.0.6). No row yet = on only when batches exist. */
    public static function isEnabled($pid)
    {
        global $db;
        self::ensureSchema();
        $rs = $db->Execute("SELECT enabled FROM " . self::productsTable()
            . " WHERE products_id = " . (int)$pid . " LIMIT 1");
        if (!$rs->EOF) return (int)$rs->fields['enabled'] === 1;
        $rs = $db->Execute("SELECT COUNT(*) AS c FROM " . self::table()
            . " WHERE products_id = " . (int)$pid);
        return (int)$rs->fields['c'] > 0;
    }

    public static function setEnabled($pid, $enabled, $admin)
    {
        global $db;
        self::ensureSchema();
        $db->Execute("INSERT INTO " . self::productsTable()
            . " (products_id, enabled, updated_by, updated_at) VALUES ("
            . (int)$pid . ", " . ($enabled ? 1 : 0) . ", '"
            . zen_db_input(mb_substr((string)$admin, 0, 80, 'UTF-8')) . "', NOW())"
            . " ON DUPLICATE KEY UPDATE enabled = VALUES(enabled),"
            . " updated_by = VALUES(updated_by), updated_at = NOW()");
        $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
        return self::isEnabled($pid);
    }

    public static function batchesForProduct($pid)
    {
        global $db;
        self::ensureSchema();
        $rs = $db->Execute("SELECT * FROM " . self::table()
            . " WHERE products_id = " . (int)$pid
            . " ORDER BY (expiry_date IS NULL), expiry_date ASC, id ASC");
        $out = [];
        while (!$rs->EOF) { $out[] = $rs->fields; $rs->MoveNext(); }
        return $out;
    }

    /** SQL fragment: product not explicitly switched off. */
    private static function notDisabledSql($alias)
    {
        return "NOT EXISTS (SELECT 1 FROM " . self::productsTable() . " ep"
            . " WHERE ep.products_id = " . $alias . ".products_id AND ep.enabled = 0)";
    }

    /** Parse YYYY-MM (use-by month -> last day) or YYYY-MM-DD. Returns [date,label] or null. */
    public static function parseExpiry($raw)
    {
        $raw = trim((string)$raw);
        if (preg_match('/^(\d{4})-(\d{2})$/', $raw, $m)) {
            $y = (int)$m[1]; $mo = (int)$m[2];
            if ($mo < 1 || $mo > 12) return null;
            $last = (int)date('t', mktime(0, 0, 0, $mo, 1, $y));
            return [sprintf('%04d-%02d-%02d', $y, $mo, $last), sprintf('%02d/%04d', $mo, $y)];
        }
        if (preg_match('/^(\d{2})\/(\d{4})$/', $raw, $m)) {
            return self::parseExpiry($m[2] . '-' . $m[1]);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
            return [$raw, $raw];
        }
        return null;
    }

    /**
     * WHERE parts for a batch list view. $status is a batch status, or
     * 'archived' (every non-active status: used / discarded / ...),
     * 'expired' / 'due_soon' (active batches by date), or 'all'.
     * $opts: from/to expiry-date range (YYYY-MM-DD).
     */
    private static function batchWhere($status, $q, array $opts)
    {
        $active = zen_db_input(self::activeStatus());
        $where = [self::notDisabledSql('b')];
        if ($status === 'archived') {
            $where[] = "b.status <> '" . $active . "'";
        } elseif ($status === 'expired') {
            $where[] = "b.status = '" . $active . "' AND b.expiry_date IS NOT NULL AND b.expiry_date < CURDATE()";
        } elseif ($status === 'due_soon') {
            $where[] = "b.status = '" . $active . "' AND b.expiry_date >= CURDATE()"
                . " AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL " . self::alertDays() . " DAY)";
        } elseif ($status !== 'all') {
            $where[] = "b.status = '" . zen_db_input($status) . "'";
        }
        if ($q !== '') {
            $like = "'%" . zen_db_input($q) . "%'";
            $where[] = "(p.products_model LIKE $like OR pd.products_name LIKE $like OR b.location LIKE $like OR b.note LIKE $like OR b.status LIKE $like)";
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            $d = (string)($opts[$key] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                $where[] = "b.expiry_date $op '" . $d . "'";
            }
        }
        return $where;
    }

    private static function batchFrom()
    {
        return " FROM " . self::table() . " b
                LEFT JOIN " . TABLE_PRODUCTS . " p ON p.products_id = b.products_id
                LEFT JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd
                  ON pd.products_id = b.products_id AND pd.language_id = " . (int)$_SESSION['languages_id'];
    }

    /** Total batches matching a list view (for pagination). */
    public static function batchesCount($status = null, $q = '', array $opts = [])
    {
        global $db;
        self::ensureSchema();
        if ($status === null) $status = self::activeStatus();
        $rs = $db->Execute("SELECT COUNT(*) AS c" . self::batchFrom()
            . " WHERE " . implode(' AND ', self::batchWhere($status, $q, $opts)));
        return $rs->EOF ? 0 : (int)$rs->fields['c'];
    }

    /**
     * Batches for a list view, soonest expiry first. $opts per/offset
     * page the result (no per = every matching batch, as before).
     */
    public static function batches($status = null, $q = '', array $opts = [])
    {
        global $db;
        self::ensureSchema();
        if ($status === null) $status = self::activeStatus();
        $sql = "SELECT b.*, p.products_model, p.products_quantity, p.products_status, pd.products_name,
                (SELECT COALESCE(SUM(b2.batch_qty),0) FROM " . self::table() . " b2
                  WHERE b2.products_id = b.products_id AND b2.status = '"
                . zen_db_input(self::activeStatus()) . "') AS active_batch_total"
                . self::batchFrom()
                . " WHERE " . implode(' AND ', self::batchWhere($status, $q, $opts)) . "
                ORDER BY (b.expiry_date IS NULL), b.expiry_date ASC, pd.products_name ASC, b.id ASC";
        if (!empty($opts['per'])) {
            $sql .= " LIMIT " . max(1, (int)$opts['per'])
                . " OFFSET " . max(0, (int)($opts['offset'] ?? 0));
        }
        $rs = $db->Execute($sql);
        $out = [];
        while (!$rs->EOF) { $out[] = $rs->fields; $rs->MoveNext(); }
        return $out;
    }

    public static function counts()
    {
        global $db;
        // v1.0.13: due-soon window is the alert_days setting (was a
        // hardcoded 60 that could disagree with the banner).
        $days = self::alertDays();
        $active = zen_db_input(self::activeStatus());
        $rs = $db->Execute("SELECT
            SUM(status='" . $active . "' AND expiry_date IS NOT NULL AND expiry_date < CURDATE()) AS expired,
            SUM(status='" . $active . "' AND expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL " . $days . " DAY)) AS due_soon,
            SUM(status='" . $active . "') AS active_total
            FROM " . self::table() . " b WHERE " . self::notDisabledSql('b'));
        $out = [
            'expired' => (int)($rs->fields['expired'] ?? 0),
            'due60' => (int)($rs->fields['due_soon'] ?? 0), // legacy key
            'due_soon' => (int)($rs->fields['due_soon'] ?? 0),
            'active' => (int)($rs->fields['active_total'] ?? 0),
            'archived' => 0,
            'all' => 0,
            'by_status' => [],
        ];
        $rs = $db->Execute("SELECT b.status, COUNT(*) AS c FROM " . self::table()
            . " b WHERE " . self::notDisabledSql('b') . " GROUP BY b.status");
        while (!$rs->EOF) {
            $n = (int)$rs->fields['c'];
            $out['by_status'][(string)$rs->fields['status']] = $n;
            $out['all'] += $n;
            if ((string)$rs->fields['status'] !== self::activeStatus()) $out['archived'] += $n;
            $rs->MoveNext();
        }
        return $out;
    }

    /** FROM/WHERE for the unknown-date candidate list, or null when off. */
    private static function unknownFromWhere($q = '')
    {
        $kw = self::unknownKeywords();
        if ($kw === []) return null;
        $conds = [];
        foreach ($kw as $k) {
            // Whole-word match for single words (so "paint" does not find
            // "painting"), allowing a simple plural; phrases match as text.
            if (preg_match('/^[\p{L}\p{N}-]+$/u', $k)) {
                $re = "'(^|[^[:alnum:]])" . zen_db_input($k) . "(s|es)?([^[:alnum:]]|$)'";
                $conds[] = "pd.products_name REGEXP $re";
                $conds[] = "cd.categories_name REGEXP $re";
            } else {
                $like = "'%" . zen_db_input($k) . "%'";
                $conds[] = "pd.products_name LIKE $like";
                $conds[] = "cd.categories_name LIKE $like";
            }
        }
        $where = "p.products_status = 1 AND p.products_quantity > 0
                  AND " . self::notDisabledSql('p') . "
                  AND (" . implode(' OR ', $conds) . ")
                  AND NOT EXISTS (SELECT 1 FROM " . self::table() . " b
                                  WHERE b.products_id = p.products_id AND b.status = '"
                . zen_db_input(self::activeStatus()) . "')";
        if ($q !== '') {
            $like = "'%" . zen_db_input($q) . "%'";
            $where .= " AND (pd.products_name LIKE $like OR p.products_model LIKE $like)";
        }
        return " FROM " . TABLE_PRODUCTS . " p
                JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd
                  ON pd.products_id = p.products_id AND pd.language_id = " . (int)$_SESSION['languages_id'] . "
                LEFT JOIN " . TABLE_PRODUCTS_TO_CATEGORIES . " p2c ON p2c.products_id = p.products_id
                LEFT JOIN " . TABLE_CATEGORIES_DESCRIPTION . " cd
                  ON cd.categories_id = p2c.categories_id AND cd.language_id = " . (int)$_SESSION['languages_id'] . "
                WHERE " . $where;
    }

    /** Total unknown-date candidates matching $q (for pagination). */
    public static function unknownCount($q = '')
    {
        global $db;
        $from = self::unknownFromWhere($q);
        if ($from === null) return 0;
        $rs = $db->Execute("SELECT COUNT(DISTINCT p.products_id) AS c" . $from);
        return $rs->EOF ? 0 : (int)$rs->fields['c'];
    }

    /**
     * In-stock expiry-sensitive products with no active batch record
     * (date unknown), one page at a time. $per null = list_per_page.
     */
    public static function unknownCandidates($per = null, $offset = 0, $q = '')
    {
        global $db;
        if ($per === null) $per = self::listPerPage();
        $from = self::unknownFromWhere($q);
        if ($from === null) return [];
        $sql = "SELECT p.products_id, p.products_model, p.products_quantity, pd.products_name"
                . $from . "
                GROUP BY p.products_id
                ORDER BY pd.products_name ASC
                LIMIT " . max(1, (int)$per) . " OFFSET " . max(0, (int)$offset);
        $rs = $db->Execute($sql);
        $out = [];
        while (!$rs->EOF) { $out[] = $rs->fields; $rs->MoveNext(); }
        return $out;
    }

    public static function searchProducts($q, $limit = null)
    {
        global $db;
        if ($limit === null) {
            $s = self::settings();
            $limit = max(1, min(100, (int)($s['product_search_limit'] ?? 20)));
        }
        $like = "'%" . zen_db_input($q) . "%'";
        $rs = $db->Execute("SELECT p.products_id, p.products_model, p.products_quantity, pd.products_name
            FROM " . TABLE_PRODUCTS . " p
            JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd
              ON pd.products_id = p.products_id AND pd.language_id = " . (int)$_SESSION['languages_id'] . "
            WHERE p.products_model LIKE $like OR pd.products_name LIKE $like
            ORDER BY pd.products_name ASC LIMIT " . (int)$limit);
        $out = [];
        while (!$rs->EOF) { $out[] = $rs->fields; $rs->MoveNext(); }
        return $out;
    }

    public static function product($pid)
    {
        global $db;
        $rs = $db->Execute("SELECT p.products_id, p.products_model, p.products_quantity, pd.products_name
            FROM " . TABLE_PRODUCTS . " p
            JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd
              ON pd.products_id = p.products_id AND pd.language_id = " . (int)$_SESSION['languages_id'] . "
            WHERE p.products_id = " . (int)$pid . " LIMIT 1");
        return $rs->EOF ? null : $rs->fields;
    }

    public static function save($data, $admin)
    {
        global $db;
        $id = (int)($data['id'] ?? 0);
        $fields = [
            'products_id' => (int)$data['products_id'],
            'batch_qty' => max(0, min(2147483647, (int)$data['batch_qty'])),
            'expiry_date' => $data['expiry_date'],
            'expiry_label' => mb_substr((string)$data['expiry_label'], 0, 20, 'UTF-8'),
            'location' => mb_substr((string)$data['location'], 0, 120, 'UTF-8'),
            'note' => mb_substr((string)$data['note'], 0, 255, 'UTF-8'),
            'received_date' => $data['received_date'] ?? null,
            'purchased_date' => $data['purchased_date'] ?? null,
            'status' => in_array($data['status'] ?? '', self::batchStatuses(), true)
                ? $data['status'] : self::activeStatus(),
            'updated_by' => mb_substr((string)$admin, 0, 80, 'UTF-8'),
        ];
        $set = [];
        foreach ($fields as $k => $v) {
            $set[] = $k . ' = ' . ($v === null ? 'NULL' : "'" . zen_db_input((string)$v) . "'");
        }
        self::setEnabled((int)$data['products_id'], true, $admin);
        if ($id > 0) {
            $db->Execute("UPDATE " . self::table() . " SET " . implode(', ', $set)
                . ", updated_at = NOW() WHERE id = " . $id);
            $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
            return $id;
        }
        $db->Execute("INSERT INTO " . self::table() . " SET " . implode(', ', $set)
            . ", created_by = '" . zen_db_input(mb_substr((string)$admin, 0, 80, 'UTF-8')) . "', created_at = NOW(), updated_at = NOW()");
        $newId = (int)$db->Insert_ID();
        $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
        return $newId;
    }

    public static function get($id)
    {
        global $db;
        $rs = $db->Execute("SELECT * FROM " . self::table() . " WHERE id = " . (int)$id . " LIMIT 1");
        return $rs->EOF ? null : $rs->fields;
    }

    public static function delete($id)
    {
        global $db;
        $db->Execute("DELETE FROM " . self::table() . " WHERE id = " . (int)$id);
        $db->Execute("DELETE FROM " . TABLE_DB_CACHE);
    }
}

// Legacy class-name alias so companion plugins/templates that
// still reference the pre-rename name keep working.
if (!class_exists('JnsAdhesiveExpiryManager', false)) {
    class_alias('ZenxAdhesiveExpiryManager', 'JnsAdhesiveExpiryManager');
}
