<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsAdhesiveExpiryManager.php';
        JnsAdhesiveExpiryManager::ensureSchema();
        zen_deregister_admin_pages(['toolsJnsAdhesiveExpiry']);
        zen_register_admin_page('toolsJnsAdhesiveExpiry', 'BOX_TOOLS_JNS_ADHESIVE_EXPIRY',
            'FILENAME_JNS_ADHESIVE_EXPIRY', '', 'tools', 'Y', 27);
        // Superuser profile only by default; grant other profiles in Admin Access if wanted.
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'toolsJnsAdhesiveExpiry')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion = null)
    {
        // Idempotent: creates the batch table if missing, preserves data.
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsAdhesiveExpiryManager.php';
        JnsAdhesiveExpiryManager::ensureSchema();
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        // Keep batch data on uninstall.
        zen_deregister_admin_pages(['toolsJnsAdhesiveExpiry']);
        parent::executeUninstall();
    }
}
