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
        global $db;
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
            setting_value VARCHAR(255) NOT NULL DEFAULT '',
            PRIMARY KEY (setting_key)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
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
            'alert_days' => '60',             // due-soon window for the banner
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
            . zen_db_input((string)$admin) . "', NOW())"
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

    public static function batches($status = 'active', $q = '')
    {
        global $db;
        self::ensureSchema();
        $where = [self::notDisabledSql('b')];
        if ($status !== 'all') $where[] = "b.status = '" . zen_db_input($status) . "'";
        if ($q !== '') {
            $like = "'%" . zen_db_input($q) . "%'";
            $where[] = "(p.products_model LIKE $like OR pd.products_name LIKE $like OR b.location LIKE $like OR b.note LIKE $like)";
        }
        $sql = "SELECT b.*, p.products_model, p.products_quantity, p.products_status, pd.products_name,
                (SELECT COALESCE(SUM(b2.batch_qty),0) FROM " . self::table() . " b2
                  WHERE b2.products_id = b.products_id AND b2.status = 'active') AS active_batch_total
                FROM " . self::table() . " b
                LEFT JOIN " . TABLE_PRODUCTS . " p ON p.products_id = b.products_id
                LEFT JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd
                  ON pd.products_id = b.products_id AND pd.language_id = " . (int)$_SESSION['languages_id'] . "
                " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
                ORDER BY (b.expiry_date IS NULL), b.expiry_date ASC, pd.products_name ASC";
        $rs = $db->Execute($sql);
        $out = [];
        while (!$rs->EOF) { $out[] = $rs->fields; $rs->MoveNext(); }
        return $out;
    }

    public static function counts()
    {
        global $db;
        $rs = $db->Execute("SELECT
            SUM(status='active' AND expiry_date IS NOT NULL AND expiry_date < CURDATE()) AS expired,
            SUM(status='active' AND expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 60 DAY)) AS due60,
            SUM(status='active') AS active_total
            FROM " . self::table() . " b WHERE " . self::notDisabledSql('b'));
        return [
            'expired' => (int)($rs->fields['expired'] ?? 0),
            'due60' => (int)($rs->fields['due60'] ?? 0),
            'active' => (int)($rs->fields['active_total'] ?? 0),
        ];
    }

    /** In-stock expiry-sensitive products with no active batch record (date unknown). */
    public static function unknownCandidates($limit = 200)
    {
        global $db;
        $kw = ['adhesive','sealant','caulk','epoxy','silicone','grout','thinset','thin-set','mastic','urethane','polyurethane','contact cement','floor patch','self-leveling','primer','cleaner','chemical','paint','food','vitamin','medicine','supplement','battery','perishable','expires','use-by','best by'];
        $conds = [];
        foreach ($kw as $k) {
            $like = "'%" . zen_db_input($k) . "%'";
            $conds[] = "pd.products_name LIKE $like";
            $conds[] = "cd.categories_name LIKE $like";
        }
        $sql = "SELECT p.products_id, p.products_model, p.products_quantity, pd.products_name
                FROM " . TABLE_PRODUCTS . " p
                JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd
                  ON pd.products_id = p.products_id AND pd.language_id = " . (int)$_SESSION['languages_id'] . "
                LEFT JOIN " . TABLE_PRODUCTS_TO_CATEGORIES . " p2c ON p2c.products_id = p.products_id
                LEFT JOIN " . TABLE_CATEGORIES_DESCRIPTION . " cd
                  ON cd.categories_id = p2c.categories_id AND cd.language_id = " . (int)$_SESSION['languages_id'] . "
                WHERE p.products_status = 1 AND p.products_quantity > 0
                  AND " . self::notDisabledSql('p') . "
                  AND (" . implode(' OR ', $conds) . ")
                  AND NOT EXISTS (SELECT 1 FROM " . self::table() . " b
                                  WHERE b.products_id = p.products_id AND b.status = 'active')
                GROUP BY p.products_id
                ORDER BY pd.products_name ASC
                LIMIT " . (int)$limit;
        $rs = $db->Execute($sql);
        $out = [];
        while (!$rs->EOF) { $out[] = $rs->fields; $rs->MoveNext(); }
        return $out;
    }

    public static function searchProducts($q, $limit = 20)
    {
        global $db;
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
            'batch_qty' => (int)$data['batch_qty'],
            'expiry_date' => $data['expiry_date'],
            'expiry_label' => (string)$data['expiry_label'],
            'location' => (string)$data['location'],
            'note' => (string)$data['note'],
            'received_date' => $data['received_date'] ?? null,
            'purchased_date' => $data['purchased_date'] ?? null,
            'status' => in_array($data['status'] ?? 'active', ['active','used','discarded'], true) ? $data['status'] : 'active',
            'updated_by' => (string)$admin,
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
            . ", created_by = '" . zen_db_input((string)$admin) . "', created_at = NOW(), updated_at = NOW()");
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
