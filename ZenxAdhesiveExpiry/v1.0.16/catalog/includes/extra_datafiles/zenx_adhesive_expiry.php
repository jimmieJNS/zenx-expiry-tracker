<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES')) define('TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES', DB_PREFIX . 'zenx_adhesive_expiry_batches');
