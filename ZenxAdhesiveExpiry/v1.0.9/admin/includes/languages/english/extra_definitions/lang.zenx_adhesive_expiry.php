<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$define = ['BOX_TOOLS_ZENX_ADHESIVE_EXPIRY' => 'zenX Expiry Tracker'];
$define['BOX_TOOLS_JNS_ADHESIVE_EXPIRY'] = 'zenX Expiry Tracker'; // legacy language-key alias
return $define;
