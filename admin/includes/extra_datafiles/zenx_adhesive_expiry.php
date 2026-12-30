<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('FILENAME_ZENX_ADHESIVE_EXPIRY')) define('FILENAME_ZENX_ADHESIVE_EXPIRY', 'zenx_adhesive_expiry');
if (!defined('TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES')) define('TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES', DB_PREFIX . 'zenx_adhesive_expiry_batches');
// Legacy constant alias (pre-rename name) for companion plugins/templates.
if (!defined('FILENAME_JNS_ADHESIVE_EXPIRY')) define('FILENAME_JNS_ADHESIVE_EXPIRY', 'zenx_adhesive_expiry');
