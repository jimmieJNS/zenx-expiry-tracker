<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{

    /**
     * Banner snooze table, created/upgraded here at install time
     * only (never on admin page views). v1.0.17 adds
     * snoozed_expiry_date: the batch's use-by date when it was
     * snoozed, so the alert returns if that date is corrected or
     * the batch expires during the snooze. Existing snoozes are
     * backfilled from their batches.
     */
    private function zenxEnsureSnoozeSchema(): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $snoozes = $prefix . 'zenx_expiry_alert_snoozes';
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $snoozes
            . " (admin_id int NOT NULL, alert_key int NOT NULL,"
            . " snooze_until date NOT NULL, date_created datetime NOT NULL,"
            . " snoozed_expiry_date date NULL,"
            . " PRIMARY KEY (admin_id, alert_key))"
            . " ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $col = $db->Execute("SHOW COLUMNS FROM " . $snoozes
            . " LIKE 'snoozed_expiry_date'");
        if ($col->EOF) {
            $db->Execute("ALTER TABLE " . $snoozes
                . " ADD snoozed_expiry_date date NULL AFTER date_created");
        }
        $batches = defined('TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES')
            ? TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES
            : $prefix . 'zenx_adhesive_expiry_batches';
        $exists = $db->Execute("SELECT COUNT(*) AS c FROM information_schema.TABLES"
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '"
            . zen_db_input($batches) . "'");
        if ((int)$exists->fields['c'] > 0) {
            $db->Execute("UPDATE " . $snoozes . " sn JOIN " . $batches
                . " b ON b.id = sn.alert_key"
                . " SET sn.snoozed_expiry_date = b.expiry_date"
                . " WHERE sn.snoozed_expiry_date IS NULL");
        }
    }

    /** Rename legacy (pre-zenx_) tables to zenx_ names, preserving data.
     *  Runs on install/upgrade before schema creation. If both legacy and
     *  zenx_ tables exist, nothing is renamed or dropped. */
    private function zenxRenameLegacyTables(): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $map = ['jns_adhesive_expiry_batches' => 'zenx_adhesive_expiry_batches'];
        $exists = function (string $t) use ($db): bool {
            $r = $db->Execute("SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . zen_db_input($t) . "'");
            return (int)$r->fields['c'] > 0;
        };
        foreach ($map as $legacy => $new) {
            foreach (array_unique([$prefix . $legacy, $legacy]) as $from) {
                $to = $prefix . $new;
                if ($from !== $to && $exists($from) && !$exists($to) && !$exists($new)) {
                    $db->Execute("RENAME TABLE `" . $from . "` TO `" . $to . "`");
                    break;
                }
            }
        }
    }

    /**
     * v1.0.2 rename migration. Releases up to v1.0.1 shipped under
     * the legacy plugin folder/identity named in $legacy below;
     * v1.0.2 ships as ZenxAdhesiveExpiry with zenx_* names throughout.
     * Configuration keys and zenx_ tables did not change, so all
     * merchant settings and data carry over untouched. This moves
     * the legacy plugin registration history and admin-profile
     * access to the new names, removes the legacy registration and
     * admin page, and rewrites stored set_function/use_function
     * references that named legacy helpers. The legacy strings in
     * this one method are kept solely to find and migrate them.
     * After installing v1.0.2 the old plugin folder can be
     * deleted.
     */
    private function migrateRenamedPlugin(): void
    {
        global $db;
        $legacy = [
            'unique_key' => 'JnsAdhesiveExpiry',
            'page_keys' => ['toolsJnsAdhesiveExpiry' => 'toolsZenxAdhesiveExpiry'],
            'stored_refs' => ['jns_ae_' => 'zenx_ae_', 'jns_adhesive_expiry' => 'zenx_adhesive_expiry', 'JnsAdhesiveExpiry' => 'ZenxAdhesiveExpiry'],
        ];
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $tableExists = static function (string $table) use ($db): bool {
            $check = $db->Execute("SHOW TABLES LIKE '" . str_replace('_', '\\_', $table) . "'");
            return !$check->EOF;
        };
        $versionsTable = $prefix . 'plugin_control_versions';
        if ($tableExists($versionsTable)) {
            $db->Execute("UPDATE `" . $versionsTable . "` SET unique_key = 'ZenxAdhesiveExpiry'"
                . " WHERE unique_key = '" . zen_db_input($legacy['unique_key']) . "'");
        }
        $pluginTable = defined('TABLE_PLUGIN_CONTROL')
            ? TABLE_PLUGIN_CONTROL
            : $prefix . 'plugin_control';
        if ($tableExists($pluginTable)) {
            $db->Execute("DELETE FROM `" . $pluginTable . "` WHERE unique_key = '"
                . zen_db_input($legacy['unique_key']) . "'");
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
            ? TABLE_ADMIN_PAGES_TO_PROFILES
            : $prefix . 'admin_pages_to_profiles';
        if ($tableExists($profilesTable)) {
            foreach ($legacy['page_keys'] as $oldKey => $newKey) {
                $db->Execute("INSERT IGNORE INTO `" . $profilesTable . "` (profile_id, page_key)"
                    . " SELECT profile_id, '" . zen_db_input($newKey) . "' FROM `" . $profilesTable . "`"
                    . " WHERE page_key = '" . zen_db_input($oldKey) . "'");
                $db->Execute("DELETE FROM `" . $profilesTable . "` WHERE page_key = '"
                    . zen_db_input($oldKey) . "'");
            }
        }
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(array_keys($legacy['page_keys']));
        }
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION
            : $prefix . 'configuration';
        if ($tableExists($configTable) && !empty($legacy['stored_refs'])) {
            $where = [];
            foreach (array_keys($legacy['stored_refs']) as $oldRef) {
                $where[] = "INSTR(set_function, '" . zen_db_input($oldRef) . "') > 0";
                $where[] = "INSTR(use_function, '" . zen_db_input($oldRef) . "') > 0";
            }
            $rows = $db->Execute("SELECT configuration_id, set_function, use_function FROM `"
                . $configTable . "` WHERE " . implode(' OR ', $where));
            while (!$rows->EOF) {
                $setFunction = str_replace(array_keys($legacy['stored_refs']),
                    array_values($legacy['stored_refs']), (string)($rows->fields['set_function'] ?? ''));
                $useFunction = str_replace(array_keys($legacy['stored_refs']),
                    array_values($legacy['stored_refs']), (string)($rows->fields['use_function'] ?? ''));
                $db->Execute("UPDATE `" . $configTable . "` SET set_function = '"
                    . zen_db_input($setFunction) . "', use_function = '"
                    . zen_db_input($useFunction) . "' WHERE configuration_id = "
                    . (int)$rows->fields['configuration_id']);
                $rows->MoveNext();
            }
        }
    }

    protected function executeInstall()
    {
        $this->migrateRenamedPlugin();
        $this->zenxRenameLegacyTables();
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxAdhesiveExpiryManager.php';
        ZenxAdhesiveExpiryManager::ensureSchema();
        $this->zenxEnsureSnoozeSchema();
        zen_deregister_admin_pages(['toolsZenxAdhesiveExpiry']);
        zen_register_admin_page('toolsZenxAdhesiveExpiry', 'BOX_TOOLS_ZENX_ADHESIVE_EXPIRY',
            'FILENAME_ZENX_ADHESIVE_EXPIRY', '', 'catalog', 'Y', 30);
        // Superuser profile only by default; grant other profiles in Admin Access if wanted.
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'toolsZenxAdhesiveExpiry')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion = null)
    {
        $this->migrateRenamedPlugin();
        $this->zenxRenameLegacyTables();
        zen_deregister_admin_pages(['toolsZenxAdhesiveExpiry']);
        zen_register_admin_page('toolsZenxAdhesiveExpiry', 'BOX_TOOLS_ZENX_ADHESIVE_EXPIRY',
            'FILENAME_ZENX_ADHESIVE_EXPIRY', '', 'catalog', 'Y', 30);
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxAdhesiveExpiryManager.php';
        ZenxAdhesiveExpiryManager::ensureSchema();
        $this->zenxEnsureSnoozeSchema();
        global $db;
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'toolsZenxAdhesiveExpiry')");
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        // Keep the plugin's data tables on uninstall (documented in
        // INSTRUCTIONS.md with how to drop them), but remove every
        // admin-profile grant for its page, not just the page itself.
        global $db;
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
            ? TABLE_ADMIN_PAGES_TO_PROFILES
            : (defined('DB_PREFIX') ? DB_PREFIX : '') . 'admin_pages_to_profiles';
        $db->Execute("DELETE FROM `" . $profilesTable
            . "` WHERE page_key = 'toolsZenxAdhesiveExpiry'");
        zen_deregister_admin_pages(['toolsZenxAdhesiveExpiry']);
        parent::executeUninstall();
    }
}
