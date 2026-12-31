<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }

// Legacy function-name aliases (pre-rename) for companion code.
if (!function_exists('jns_ae_e')) { function jns_ae_e($s) { return zenx_ae_e($s); } }
if (!function_exists('jns_ae_admin')) { function jns_ae_admin() { return zenx_ae_admin(); } }
if (!function_exists('jns_ae_token')) { function jns_ae_token() { return zenx_ae_token(); } }
/** Catalog > zenX Expiry Tracker: batch-level expiry/use-by tracking. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxAdhesiveExpiryManager.php';
ZenxAdhesiveExpiryManager::ensureSchema();

function zenx_ae_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function zenx_ae_admin() {
    global $db;
    $id = (int)($_SESSION['admin_id'] ?? 0);
    if ($id > 0) {
        $rs = $db->Execute("SELECT admin_name FROM " . TABLE_ADMIN . " WHERE admin_id = " . $id . " LIMIT 1");
        if (!$rs->EOF && $rs->fields['admin_name'] !== '') return $rs->fields['admin_name'];
    }
    return 'admin#' . $id;
}
/**
 * Read a request field as text only. A field sent as a list (array)
 * reads as '' instead of logging "Array to string conversion".
 * $decode undoes the one encoding pass Zen Cart's admin filter
 * applies to posted text (& -> &amp; etc.), so stored text and
 * searches see what the admin actually typed.
 */
function zenx_ae_str($src, $key, $decode = false) {
    $v = $src[$key] ?? '';
    if (!is_string($v)) return '';
    return $decode ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
}
function zenx_ae_int($src, $key) {
    $v = $src[$key] ?? 0;
    return is_scalar($v) ? (int)$v : 0;
}
function zenx_ae_token() {
    return '<input type="hidden" name="securityToken" value="'
        . zenx_ae_e($_SESSION['securityToken'] ?? '') . '">';
}

function zenx_ae_product_state($pid) {
    return [
        'ok' => true,
        'products_id' => (int)$pid,
        'enabled' => ZenxAdhesiveExpiryManager::isEnabled($pid),
        'batches' => ZenxAdhesiveExpiryManager::batchesForProduct($pid),
    ];
}
function zenx_ae_json($payload) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    require DIR_WS_INCLUDES . 'application_bottom.php';
    exit;
}

$zenxAeFormOverride = null;      // typed batch values kept after a refused save
$zenxAeSettingsOverride = null;  // typed settings kept after a refused field
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $zenxAeAjax = zenx_ae_str($_POST, 'zenx_ae_ajax') !== '';
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), zenx_ae_str($_POST, 'securityToken'))) {
        if ($zenxAeAjax) zenx_ae_json(['ok' => false, 'error' => 'Security token mismatch. Refresh the page and try again.']);
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY));
    }
    $action = zenx_ae_str($_POST, 'zenx_ae_action');
    if ($action === 'save_settings') {
        $settingsResult = ZenxAdhesiveExpiryManager::saveSettings([
            'alert_banner_enabled' => zenx_ae_str($_POST, 'alert_banner_enabled') === '1' ? '1' : '0',
            'alert_snooze_days' => zenx_ae_str($_POST, 'alert_snooze_days', true),
            'alert_days' => zenx_ae_str($_POST, 'alert_days') !== '' ? zenx_ae_str($_POST, 'alert_days') : '60',
            'unknown_candidate_keywords' => zenx_ae_str($_POST, 'unknown_candidate_keywords', true),
            'earliest_year' => zenx_ae_str($_POST, 'earliest_year') !== '' ? zenx_ae_str($_POST, 'earliest_year') : '2000',
            'latest_year' => zenx_ae_str($_POST, 'latest_year') !== '' ? zenx_ae_str($_POST, 'latest_year') : '2100',
            'list_per_page' => zenx_ae_str($_POST, 'list_per_page') !== '' ? zenx_ae_str($_POST, 'list_per_page') : '25',
            'product_search_limit' => zenx_ae_str($_POST, 'product_search_limit') !== '' ? zenx_ae_str($_POST, 'product_search_limit') : '20',
            'batch_statuses' => zenx_ae_str($_POST, 'batch_statuses', true),
            'unknown_list_hint' => zenx_ae_str($_POST, 'unknown_list_hint', true),
            'review_hint' => zenx_ae_str($_POST, 'review_hint', true),
        ], ['move_renamed_status' => zenx_ae_str($_POST, 'move_renamed_status') === '1']);
        if ($settingsResult['errors'] !== []) {
            // Keep what was typed on screen; valid fields were saved,
            // refused fields kept their old values and are named.
            foreach ($settingsResult['errors'] as $err) $messageStack->add($err, 'error');
            foreach ($settingsResult['notices'] as $note) $messageStack->add($note, 'warning');
            $zenxAeSettingsOverride = [
                'alert_banner_enabled' => zenx_ae_str($_POST, 'alert_banner_enabled') === '1' ? '1' : '0',
                'alert_snooze_days' => zenx_ae_str($_POST, 'alert_snooze_days', true),
                'alert_days' => zenx_ae_str($_POST, 'alert_days'),
                'unknown_candidate_keywords' => zenx_ae_str($_POST, 'unknown_candidate_keywords', true),
                'earliest_year' => zenx_ae_str($_POST, 'earliest_year'),
                'latest_year' => zenx_ae_str($_POST, 'latest_year'),
                'list_per_page' => zenx_ae_str($_POST, 'list_per_page'),
                'product_search_limit' => zenx_ae_str($_POST, 'product_search_limit'),
                'batch_statuses' => zenx_ae_str($_POST, 'batch_statuses', true),
                'unknown_list_hint' => zenx_ae_str($_POST, 'unknown_list_hint', true),
                'review_hint' => zenx_ae_str($_POST, 'review_hint', true),
                'move_renamed_status' => zenx_ae_str($_POST, 'move_renamed_status') === '1',
            ];
        } else {
            foreach ($settingsResult['notices'] as $note) {
                $messageStack->add_session($note, 'warning');
            }
            if (!$zenxAeAjax) $messageStack->add_session('Expiry Tracker settings saved.', 'success');
            zen_redirect(zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY));
        }
    }
    if ($action === 'product_state' || $action === 'toggle') {
        $pid = zenx_ae_int($_POST, 'products_id');
        if ($pid <= 0 || !ZenxAdhesiveExpiryManager::product($pid)) {
            zenx_ae_json(['ok' => false, 'error' => 'Product not found. Save the product first.']);
        }
        if ($action === 'toggle') {
            ZenxAdhesiveExpiryManager::setEnabled($pid, zenx_ae_str($_POST, 'enabled') !== '', zenx_ae_admin());
        }
        zenx_ae_json(zenx_ae_product_state($pid));
    }
    if ($action === 'delete') {
        $id = zenx_ae_int($_POST, 'id');
        $delPid = zenx_ae_int($_POST, 'products_id');
        if ($id > 0) {
            if ($delPid <= 0) {
                $row = ZenxAdhesiveExpiryManager::get($id);
                $delPid = $row ? (int)$row['products_id'] : 0;
            }
            ZenxAdhesiveExpiryManager::delete($id);
            if (!$zenxAeAjax) $messageStack->add_session('Batch #' . $id . ' deleted.', 'success');
        }
        if ($zenxAeAjax) zenx_ae_json(zenx_ae_product_state($delPid));
    } elseif ($action === 'save') {
        $pid = zenx_ae_int($_POST, 'products_id');
        $batchId = zenx_ae_int($_POST, 'id');
        $qtyRaw = trim(zenx_ae_str($_POST, 'batch_qty'));
        $qty = 0;
        $expiryRaw = trim(zenx_ae_str($_POST, 'expiry'));
        $parsed = $expiryRaw === '' ? [null, ''] : ZenxAdhesiveExpiryManager::parseExpiry($expiryRaw);
        $received = trim(zenx_ae_str($_POST, 'received_date'));
        $purchased = trim(zenx_ae_str($_POST, 'purchased_date'));
        $errors = [];
        // Editing a batch whose product was deleted stays possible:
        // the batch keeps its (now missing) product id.
        $existing = $batchId > 0 ? ZenxAdhesiveExpiryManager::get($batchId) : null;
        $deletedProductBatch = $existing && (int)$existing['products_id'] === $pid
            && !ZenxAdhesiveExpiryManager::product($pid);
        if ($pid <= 0 || $pid > 4294967295
            || (!$deletedProductBatch && !ZenxAdhesiveExpiryManager::product($pid))) {
            $errors[] = 'Pick a product first (search above).';
        }
        if ($existing && (int)$existing['products_id'] !== $pid) {
            $errors[] = 'That batch belongs to a different product and cannot be moved.';
        }
        $locationRaw = trim(zenx_ae_str($_POST, 'location', true));
        $noteRaw = trim(zenx_ae_str($_POST, 'note', true));
        if (!mb_check_encoding($locationRaw, 'UTF-8') || !mb_check_encoding($noteRaw, 'UTF-8')) {
            $errors[] = 'Location and note must be readable text.';
        }
        if (mb_strlen($locationRaw, 'UTF-8') > 120) {
            $errors[] = 'Location is longer than 120 characters; shorten it. Nothing was cut off.';
        }
        if (mb_strlen($noteRaw, 'UTF-8') > 255) {
            $errors[] = 'Note is longer than 255 characters; shorten it. Nothing was cut off.';
        }
        if ($qtyRaw === '' || !preg_match('/^\d+$/', $qtyRaw)) {
            $errors[] = 'Batch quantity must be a whole number (0 or more).';
        } elseif ((float)$qtyRaw > 2147483647) {
            $errors[] = 'Batch quantity is too large (maximum 2147483647).';
        } else {
            $qty = (int)$qtyRaw;
        }
        if ($parsed === null) $errors[] = 'Expiry must be a month (YYYY-MM) or a full date (YYYY-MM-DD).';
        [$firstYear, $lastYear] = ZenxAdhesiveExpiryManager::yearRange();
        $unchangedDates = $existing ? [
            'Expiry' => (string)($existing['expiry_date'] ?? ''),
            'Purchased date' => (string)($existing['purchased_date'] ?? ''),
            'Received date' => (string)($existing['received_date'] ?? ''),
        ] : [];
        foreach (['Expiry' => $parsed[0] ?? '', 'Purchased date' => $purchased, 'Received date' => $received] as $what => $date) {
            if ($date !== '' && $date !== null
                && ($unchangedDates[$what] ?? null) !== (string)$date
                && !ZenxAdhesiveExpiryManager::yearAllowed($date)) {
                $errors[] = $what . ' year must be between ' . $firstYear . ' and ' . $lastYear . '.';
            }
        }
        if ($batchId > 0 && !$existing) {
            $errors[] = 'That batch no longer exists. Reload the page.';
        }
        $validDate = static function ($v) {
            return $v === '' || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)
                && checkdate((int)$m[2], (int)$m[3], (int)$m[1]));
        };
        if (!$validDate($received)) $errors[] = 'Received date must be a real date (YYYY-MM-DD).';
        if (!$validDate($purchased)) $errors[] = 'Purchased date must be a real date (YYYY-MM-DD).';
        if ($errors) {
            if ($zenxAeAjax) zenx_ae_json(['ok' => false, 'error' => implode(' ', $errors)]);
            foreach ($errors as $err) $messageStack->add($err, 'error');
            $zenxAeFormOverride = [
                'id' => $batchId,
                'products_id' => $pid,
                'batch_qty' => $qtyRaw,
                'expiry_raw' => $expiryRaw,
                'location' => $locationRaw,
                'note' => $noteRaw,
                'purchased_date' => $purchased,
                'received_date' => $received,
                'status' => zenx_ae_str($_POST, 'status'),
            ];
        } else {
            $id = ZenxAdhesiveExpiryManager::save([
                'id' => $batchId,
                'products_id' => $pid,
                'batch_qty' => $qty,
                'expiry_date' => $parsed[0],
                'expiry_label' => $parsed[1],
                'location' => $locationRaw,
                'note' => $noteRaw,
                'received_date' => $received === '' ? null : $received,
                'purchased_date' => $purchased === '' ? null : $purchased,
                // Passed exactly as posted: save() keeps an existing
                // batch's own status when the posted one is not in
                // the Batch statuses setting.
                'status' => zenx_ae_str($_POST, 'status'),
            ], zenx_ae_admin());
            if (!$zenxAeAjax) $messageStack->add_session('Batch #' . $id . ' saved.', 'success');
            if ($zenxAeAjax) zenx_ae_json(zenx_ae_product_state($pid));
        }
    }
    if ($zenxAeFormOverride === null && $zenxAeSettingsOverride === null) {
        zen_redirect(zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY));
    }
}

$aeSettings = ZenxAdhesiveExpiryManager::settings();
if ($zenxAeSettingsOverride !== null) {
    $aeSettings = array_merge($aeSettings, $zenxAeSettingsOverride);
}
$aeDefaults = ZenxAdhesiveExpiryManager::defaults();
$batchStatuses = ZenxAdhesiveExpiryManager::batchStatuses();
$activeStatus = $batchStatuses[0];
$alertDays = ZenxAdhesiveExpiryManager::alertDays();
// Working list = active batches, soonest expiry first. Used / discarded
// (archived) batches sit on their own tabs; every list pages through all
// matching batches, nothing is deleted.
$statusRaw = zenx_ae_str($_GET, 'status') !== '' ? zenx_ae_str($_GET, 'status') : $activeStatus;
$views = array_merge([$activeStatus, 'expired', 'due_soon'],
    array_slice($batchStatuses, 1), ['archived', 'all']);
$status = in_array($statusRaw, $views, true) ? $statusRaw : $activeStatus;
$q = trim(zenx_ae_str($_GET, 'zenx_q', true) !== '' ? zenx_ae_str($_GET, 'zenx_q', true) : zenx_ae_str($_GET, 'q', true));
$validDate = static fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)
    && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : '';
$fromDate = $validDate(zenx_ae_str($_GET, 'from'));
$toDate = $validDate(zenx_ae_str($_GET, 'to'));
$perPageSetting = ZenxAdhesiveExpiryManager::listPerPage();
$perPage = in_array(zenx_ae_int($_GET, 'per_page'), [10, 25, 50, 100], true)
    ? zenx_ae_int($_GET, 'per_page') : $perPageSetting;
$counts = ZenxAdhesiveExpiryManager::counts();
$viewCounts = [
    $activeStatus => $counts['active'],
    'expired' => $counts['expired'],
    'due_soon' => $counts['due_soon'],
    'archived' => $counts['archived'],
    'all' => $counts['all'],
];
foreach ($batchStatuses as $bs) $viewCounts[$bs] = $counts['by_status'][$bs] ?? 0;
$listOpts = ['from' => $fromDate, 'to' => $toDate];
$totalBatches = ZenxAdhesiveExpiryManager::batchesCount($status, $q, $listOpts);
$batchPage = min(max(1, zenx_ae_int($_GET, 'page') ?: 1),
    max(1, (int)ceil($totalBatches / $perPage)));
$batches = ZenxAdhesiveExpiryManager::batches($status, $q,
    $listOpts + ['per' => $perPage, 'offset' => ($batchPage - 1) * $perPage]);
$uq = trim(zenx_ae_str($_GET, 'zenx_uq', true) !== '' ? zenx_ae_str($_GET, 'zenx_uq', true) : zenx_ae_str($_GET, 'uq', true));
$totalUnknown = ZenxAdhesiveExpiryManager::unknownCount($uq);
$unknownPage = min(max(1, zenx_ae_int($_GET, 'upage') ?: 1),
    max(1, (int)ceil($totalUnknown / $perPage)));
$unknown = ZenxAdhesiveExpiryManager::unknownCandidates(
    $perPage, ($unknownPage - 1) * $perPage, $uq);
$baseParams = ['status' => $status];
if ($q !== '') $baseParams['zenx_q'] = $q;
if ($fromDate !== '') $baseParams['from'] = $fromDate;
if ($toDate !== '') $baseParams['to'] = $toDate;
if (isset($_GET['per_page'])) $baseParams['per_page'] = $perPage;
$pager = static function (array $params, string $pageKey, int $cur, int $total, int $shown)
    use ($perPage): string {
    $pages = max(1, (int)ceil($total / $perPage));
    $from = $total === 0 ? 0 : ($cur - 1) * $perPage + 1;
    $to = $total === 0 ? 0 : $from + $shown - 1;
    $html = '<nav class="zenx-ae-pager" aria-label="List pages"><span>Showing '
        . $from . '&ndash;' . $to . ' of ' . $total . ' &middot; Page '
        . $cur . ' of ' . $pages . '</span> ';
    $link = static function (int $p, string $label, bool $current = false)
        use ($params, $pageKey): string {
        if ($current) return '<strong aria-current="page">' . zenx_ae_e($label) . '</strong> ';
        return '<a href="' . zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY,
            http_build_query($params + [$pageKey => $p])) . '">'
            . zenx_ae_e($label) . '</a> ';
    };
    if ($cur > 1) $html .= $link($cur - 1, '‹ Prev');
    $lo = max(1, min($cur - 2, $pages - 4));
    for ($p = $lo; $p <= min($pages, $lo + 4); $p++) $html .= $link($p, (string)$p, $p === $cur);
    if ($cur < $pages) $html .= $link($cur + 1, 'Next ›');
    return $html . '</nav>';
};
$fmtQty = static function ($v) {
    $v = (float)$v;
    return $v == (int)$v ? (string)(int)$v : rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
};
$today = date('Y-m-d');
$dueSoon = date('Y-m-d', strtotime('+' . $alertDays . ' days'));

$edit = null;
if (zenx_ae_int($_GET, 'edit') > 0) $edit = ZenxAdhesiveExpiryManager::get(zenx_ae_int($_GET, 'edit'));
if ($zenxAeFormOverride !== null) {
    // A refused save re-renders with exactly what was typed.
    $edit = $zenxAeFormOverride + ['expiry_label' => '', 'expiry_date' => null];
    if ((int)$edit['id'] === 0) $edit = null;
}
$formPid = $zenxAeFormOverride !== null ? (int)$zenxAeFormOverride['products_id']
    : ($edit ? (int)$edit['products_id'] : zenx_ae_int($_GET, 'add_pid'));
$formProduct = $formPid > 0 ? ZenxAdhesiveExpiryManager::product($formPid) : null;
$searchResults = [];
$pq = trim(zenx_ae_str($_GET, 'zenx_pq', true) !== '' ? zenx_ae_str($_GET, 'zenx_pq', true) : zenx_ae_str($_GET, 'pq', true));
if ($pq !== '') $searchResults = ZenxAdhesiveExpiryManager::searchProducts($pq);
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>zenX Expiry Tracker</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.container-fluid small{overflow-wrap:anywhere}
.zenx-ae-expired{background:#f8d7da!important}
.zenx-ae-due60{background:#fff3cd!important}
.zenx-ae-cards{display:flex;gap:12px;flex-wrap:wrap;margin:12px 0}
.zenx-ae-card{border:1px solid #ccc;border-radius:8px;padding:10px 16px;min-width:140px}
.zenx-ae-card b{font-size:22px;display:block}
a.zenx-ae-card{text-decoration:none;color:inherit}
.zenx-ae-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0}
.zenx-ae-tabs a{padding:8px 16px;border:1px solid #888;border-radius:999px;text-decoration:none;font-weight:600}
.zenx-ae-tabs a.active{outline:2px solid currentColor}
.zenx-ae-pager{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;margin:.75rem 0}
.zenx-ae-pager a{padding:.35rem .7rem;border:1px solid #888;border-radius:.5rem;text-decoration:none}
.zxmg-help{border:1px solid #dbe3ec;border-radius:12px;background:#fff;color:#1c2733;padding:12px 16px;margin:14px 0}
.zxmg-help>summary{cursor:pointer;font-weight:700;font-size:16px;list-style:none}
.zxmg-help>summary::-webkit-details-marker{display:none}
.zxmg-help>summary:before{content:"\25B8 ";color:#2b6cb0}
.zxmg-help[open]>summary:before{content:"\25BE "}
.zxmg-help div{margin-top:8px}
.zxmg-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700;white-space:nowrap}
.zxmg-badge.good{background:#dff2e2;color:#14532d}
.zxmg-badge.warn{background:#fdf0d3;color:#713f12}
.zxmg-badge.bad{background:#fbe0e0;color:#7f1d1d}
.zxmg-badge.muted{background:#e5e7eb;color:#374151}
.zxmg-savebar{position:sticky;bottom:0;z-index:25;display:flex;gap:14px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:13px 16px;margin-top:16px;box-shadow:0 -2px 10px rgba(0,0,0,.08);color:#1c2733}
.zxmg-unsaved{display:none;font-weight:700;color:#92400e;background:#fef3c7;border-radius:999px;padding:5px 13px}
.zxmg-unsaved.on{display:inline-block}
body.zenx-admin-skin.zenx-dark .zxmg-help{background:#1e242e;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-badge{background:#31435a;color:#d6e7f8}
body.zenx-admin-skin.zenx-dark .zxmg-badge.good{background:#1d4028;color:#b7e4c7}
body.zenx-admin-skin.zenx-dark .zxmg-badge.warn{background:#4a3a17;color:#f5dfae}
body.zenx-admin-skin.zenx-dark .zxmg-badge.bad{background:#4a2222;color:#f3c2c2}
body.zenx-admin-skin.zenx-dark .zxmg-badge.muted{background:#374151;color:#e5e7eb}
body.zenx-admin-skin.zenx-dark .zxmg-savebar{background:#232b36;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-unsaved{color:#fde68a;background:#4a3a17}
body.zenx-admin-skin.zenx-dark .zenx-ae-card{background:#1e242e;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zenx-ae-expired{background:#4a2222!important;color:#f3c2c2}
body.zenx-admin-skin.zenx-dark .zenx-ae-due60{background:#4a3a17!important;color:#f5dfae}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
<h1>zenX Expiry Tracker</h1>
<p>Batch-level use-by dates for anything that expires — adhesives, caulk, grout, cleaners, food, medicine, paint, chemicals and more.
Expired batches are red, due within <?php echo $alertDays; ?> days are amber, soonest expiry first.
A batch is only part of a product's stock &mdash; the rest may have a different date.</p>
<details class="zxmg-help"><summary>How It Works</summary><div>
<p>Add a batch: search the product by model or name, click it, enter the batch quantity and the use-by date off the package (a month like 2025-07 means use by the end of that month), the date you purchased it if you know it, then <strong>Add batch</strong>. One product can have several batches with different dates.</p>
<p>The list is soonest-expiry first: <span class="zxmg-badge bad">Expired</span> <span class="zxmg-badge warn">Due within <?php echo $alertDays; ?> days</span> <span class="zxmg-badge good"><?php echo zenx_ae_e(ucfirst($activeStatus)); ?></span><?php $otherStatuses = array_slice($batchStatuses, 1); if ($otherStatuses) { ?> <span class="zxmg-badge muted"><?php echo zenx_ae_e(implode(' / ', array_map('ucfirst', $otherStatuses))); ?></span><?php } ?>. When a batch is sold through, edit it to a finished status (for example Used, or Discarded if thrown out); delete is only for mistakes. You can also edit batches right on the product: Catalog &gt; Categories/Products &gt; edit a product &gt; Inventory &amp; IDs &gt; <strong>Enable expiry tracker for this product</strong>. Same records, either screen. Work the &ldquo;In stock, date unknown&rdquo; list as you check packages, and <?php echo zenx_ae_e($aeSettings['review_hint'] ?? $aeDefaults['review_hint']); ?> &mdash; expired count first.</p>
</div></details>

<div class="zenx-ae-cards">
  <a class="zenx-ae-card" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'status=expired'); ?>"><b><?php echo $counts['expired']; ?></b>Expired batches</a>
  <a class="zenx-ae-card" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'status=due_soon'); ?>"><b><?php echo $counts['due_soon']; ?></b>Due within <?php echo $alertDays; ?> days</a>
  <a class="zenx-ae-card" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'status=' . $activeStatus); ?>"><b><?php echo $counts['active']; ?></b><?php echo zenx_ae_e(ucfirst($activeStatus)); ?> batches</a>
  <a class="zenx-ae-card" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'status=archived'); ?>"><b><?php echo $counts['archived']; ?></b>Archived (used / discarded)</a>
  <div class="zenx-ae-card"><b><?php echo $totalUnknown; ?></b>In-stock, date unknown</div>
</div>
<nav class="zenx-ae-tabs" aria-label="Batch lists">
<?php
$viewLabels = [$activeStatus => ucfirst($activeStatus), 'expired' => 'Expired',
    'due_soon' => 'Due within ' . $alertDays . ' days', 'archived' => 'Archived', 'all' => 'All'];
foreach (array_slice($batchStatuses, 1) as $bs) $viewLabels[$bs] = ucfirst($bs);
foreach ($views as $v) { ?>
  <a class="<?php echo $status === $v ? 'active' : ''; ?>"
     href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY,
        http_build_query(['status' => $v] + array_diff_key($baseParams, ['status' => 1]))); ?>"><?php
     echo zenx_ae_e($viewLabels[$v] ?? ucfirst($v)); ?> (<?php echo (int)($viewCounts[$v] ?? 0); ?>)</a>
<?php } ?>
</nav>

<form method="get" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>" class="form-inline" style="margin-bottom:12px">
  <input type="hidden" name="cmd" value="<?php echo FILENAME_ZENX_ADHESIVE_EXPIRY; ?>">
  <label for="zenx-ae-status">Show</label>
    <select id="zenx-ae-status" name="status" class="form-control">
      <?php foreach ($views as $s) { ?>
      <option value="<?php echo zenx_ae_e($s); ?>"<?php echo $status === $s ? ' selected' : ''; ?>><?php
        echo zenx_ae_e($viewLabels[$s] ?? ucfirst($s)); ?> (<?php echo (int)($viewCounts[$s] ?? 0); ?>)</option>
      <?php } ?>
    </select>
  <label class="sr-only" for="zenx-ae-q">Search batches</label>
  <input id="zenx-ae-q" type="text" name="zenx_q" value="<?php echo zenx_ae_e($q); ?>" placeholder="Search model / name / location / note" class="form-control">
  <label for="zenx-ae-from">Expiry from</label> <input id="zenx-ae-from" type="date" name="from" value="<?php echo zenx_ae_e($fromDate); ?>" class="form-control">
  <label for="zenx-ae-to">to</label> <input id="zenx-ae-to" type="date" name="to" value="<?php echo zenx_ae_e($toDate); ?>" class="form-control">
  <label for="zenx-ae-perpage">Per page</label>
    <select id="zenx-ae-perpage" name="per_page" class="form-control">
      <?php foreach (array_unique([$perPageSetting, 10, 25, 50, 100]) as $n) { ?>
      <option value="<?php echo (int)$n; ?>"<?php echo $perPage === (int)$n ? ' selected' : ''; ?>><?php echo (int)$n; ?></option>
      <?php } ?>
    </select>
  <button type="submit" class="btn btn-default">Filter</button>
  <a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>">Clear</a>
</form>
<?php echo $pager($baseParams, 'page', $batchPage, $totalBatches, count($batches)); ?>

<div class="table-responsive">
<table class="table table-bordered table-striped">
<thead><tr>
<th>Expiry</th><th>Product</th><th>Batch qty</th><th>Stock qty</th><th>Location</th>
<th>Note</th><th>Purchased</th><th>Received</th><th>Status</th><th>Updated</th><th></th>
</tr></thead>
<tbody>
<?php if (!$batches) { ?>
<tr><td colspan="11">No batches match this list<?php echo $q !== '' || $fromDate !== '' || $toDate !== '' ? ' and filter' : ''; ?>.</td></tr>
<?php } ?>
<?php foreach ($batches as $b) {
    $cls = '';
    if ($b['status'] === $activeStatus && $b['expiry_date']) {
        if ($b['expiry_date'] < $today) $cls = 'zenx-ae-expired';
        elseif ($b['expiry_date'] <= $dueSoon) $cls = 'zenx-ae-due60';
    }
    $over = ($b['products_quantity'] ?? null) !== null
        && (int)$b['active_batch_total'] > (int)$b['products_quantity'];
?>
<tr class="<?php echo $cls; ?>">
  <td><?php echo zenx_ae_e($b['expiry_label'] !== '' ? $b['expiry_label'] : ($b['expiry_date'] ?? 'unknown')); ?>
      <?php if ($cls === 'zenx-ae-expired') echo ' <span class="zxmg-badge bad">EXPIRED</span>'; elseif ($cls === 'zenx-ae-due60') echo ' <span class="zxmg-badge warn">Due within ' . $alertDays . ' days</span>'; ?></td>
  <td><strong><?php echo zenx_ae_e(($b['products_name'] ?? '') !== '' ? $b['products_name'] : '(deleted product)'); ?></strong><br>
      <small><?php echo zenx_ae_e($b['products_model']); ?></small></td>
  <td><?php echo (int)$b['batch_qty']; ?></td>
  <td><?php echo ($b['products_quantity'] ?? null) === null ? '&mdash;' : $fmtQty($b['products_quantity']); ?>
      <?php if ($over) echo '<br><strong style="color:#a00">Batches (' . (int)$b['active_batch_total'] . ') exceed stock!</strong>'; ?></td>
  <td><?php echo zenx_ae_e($b['location']); ?></td>
  <td><?php echo zenx_ae_e($b['note']); ?></td>
  <td><?php echo zenx_ae_e($b['purchased_date'] ?? ''); ?></td>
  <td><?php echo zenx_ae_e($b['received_date'] ?? ''); ?></td>
  <td><span class="zxmg-badge <?php echo $b['status'] === $activeStatus ? 'good' : 'muted'; ?>"><?php echo zenx_ae_e(ucfirst((string)$b['status'])); ?></span></td>
  <td><small><?php echo zenx_ae_e($b['updated_by']); ?><br><?php echo zenx_ae_e($b['updated_at'] ?? ''); ?></small></td>
  <td style="white-space:nowrap">
    <a class="btn btn-xs btn-default" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'edit=' . (int)$b['id']); ?>">Edit</a>
    <form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>" style="display:inline"
          onsubmit="return confirm('Delete this batch record?');">
      <?php echo zenx_ae_token(); ?>
      <input type="hidden" name="zenx_ae_action" value="delete">
      <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
      <button type="submit" class="btn btn-xs btn-danger">Delete</button>
    </form>
  </td>
</tr>
<?php } ?>
</tbody>
</table>
</div>
<?php echo $pager($baseParams, 'page', $batchPage, $totalBatches, count($batches)); ?>

<h2><?php echo $edit ? 'Edit batch #' . (int)$edit['id']
    : (($zenxAeFormOverride !== null && (int)$zenxAeFormOverride['id'] > 0)
        ? 'Edit batch #' . (int)$zenxAeFormOverride['id'] : 'Add a batch'); ?></h2>
<form method="get" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>" class="form-inline" style="margin-bottom:8px">
  <input type="hidden" name="cmd" value="<?php echo FILENAME_ZENX_ADHESIVE_EXPIRY; ?>">
  <label class="sr-only" for="zenx-ae-pq">Search product by model or name</label>
  <input id="zenx-ae-pq" type="text" name="zenx_pq" value="<?php echo zenx_ae_e($pq); ?>"
         placeholder="Search product by model or name" class="form-control" style="min-width:280px">
  <button type="submit" class="btn btn-default">Search product</button>
</form>
<?php if ($searchResults) { ?>
<ul>
<?php foreach ($searchResults as $r) { ?>
  <li><a href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'add_pid=' . (int)$r['products_id']); ?>">
      <?php echo zenx_ae_e($r['products_name']); ?> (<?php echo zenx_ae_e($r['products_model']); ?>)</a>
      &mdash; stock <?php echo $fmtQty($r['products_quantity']); ?></li>
<?php } ?>
</ul>
<?php } ?>

<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>">
  <?php echo zenx_ae_token(); ?>
  <input type="hidden" name="zenx_ae_action" value="save">
  <input type="hidden" name="id" value="<?php echo $zenxAeFormOverride !== null ? (int)$zenxAeFormOverride['id'] : ($edit ? (int)$edit['id'] : 0); ?>">
  <input type="hidden" name="products_id" value="<?php echo $formPid; ?>">
  <div class="form-group">
    <strong>Product</strong>
    <div><?php echo $formProduct
        ? '<strong>' . zenx_ae_e($formProduct['products_name']) . '</strong> (' . zenx_ae_e($formProduct['products_model'])
          . ') &mdash; stock ' . $fmtQty($formProduct['products_quantity'])
        : ($edit ? '<em>(deleted product &mdash; batch kept; edit or delete it here)</em>'
                 : '<em>Search and pick a product above first.</em>'); ?></div>
  </div>
  <div class="row">
    <div class="col-sm-2 form-group"><label for="zenx-ae-qty">Batch qty (whole number)</label>
      <input id="zenx-ae-qty" type="number" name="batch_qty" min="0" max="2147483647" step="1" class="form-control"
             value="<?php echo $zenxAeFormOverride !== null ? zenx_ae_e($zenxAeFormOverride['batch_qty']) : ($edit ? (int)$edit['batch_qty'] : ''); ?>"></div>
    <div class="col-sm-3 form-group"><label for="zenx-ae-expiry">Use-by (month or date)</label>
      <input id="zenx-ae-expiry" type="text" name="expiry" class="form-control" placeholder="2025-07 or 2025-07-31"
             value="<?php echo $zenxAeFormOverride !== null ? zenx_ae_e($zenxAeFormOverride['expiry_raw']) : ($edit ? zenx_ae_e(($edit['expiry_label'] ?? '') !== '' ? $edit['expiry_label'] : ($edit['expiry_date'] ?? '')) : ''); ?>"></div>
    <div class="col-sm-3 form-group"><label for="zenx-ae-location">Location</label>
      <input id="zenx-ae-location" type="text" name="location" maxlength="120" class="form-control" placeholder="Stockroom / shelf"
             value="<?php echo $zenxAeFormOverride !== null ? zenx_ae_e($zenxAeFormOverride['location']) : ($edit ? zenx_ae_e($edit['location']) : ''); ?>"></div>
    <div class="col-sm-2 form-group"><label for="zenx-ae-purchased">Purchased on</label>
      <input id="zenx-ae-purchased" type="date" name="purchased_date" class="form-control"
             value="<?php echo $zenxAeFormOverride !== null ? zenx_ae_e($zenxAeFormOverride['purchased_date']) : ($edit ? zenx_ae_e($edit['purchased_date'] ?? '') : ''); ?>"></div>
    <div class="col-sm-2 form-group"><label for="zenx-ae-received">Received</label>
      <input id="zenx-ae-received" type="date" name="received_date" class="form-control"
             value="<?php echo $zenxAeFormOverride !== null ? zenx_ae_e($zenxAeFormOverride['received_date']) : ($edit ? zenx_ae_e($edit['received_date'] ?? '') : ''); ?>"></div>
    <div class="col-sm-2 form-group"><label for="zenx-ae-batch-status">Status</label>
      <select id="zenx-ae-batch-status" name="status" class="form-control">
        <?php
        $formStatus = $zenxAeFormOverride !== null && $zenxAeFormOverride['status'] !== ''
            ? $zenxAeFormOverride['status']
            : ($edit ? (string)$edit['status'] : $activeStatus);
        $statusOptions = $batchStatuses;
        if (!in_array($formStatus, $statusOptions, true)) $statusOptions[] = $formStatus;
        foreach ($statusOptions as $s) { ?>
        <option value="<?php echo zenx_ae_e($s); ?>"<?php echo $formStatus === $s ? ' selected' : ''; ?>><?php
          echo zenx_ae_e(ucfirst($s));
          if (!in_array($s, $batchStatuses, true)) echo ' (not in Batch statuses setting)'; ?></option>
        <?php } ?>
      </select></div>
  </div>
  <div class="form-group"><label for="zenx-ae-note">Note</label>
    <input id="zenx-ae-note" type="text" name="note" class="form-control" maxlength="255"
           value="<?php echo $zenxAeFormOverride !== null ? zenx_ae_e($zenxAeFormOverride['note']) : ($edit ? zenx_ae_e($edit['note']) : ''); ?>"></div>
  <button type="submit" class="btn btn-primary"<?php echo ($formProduct || $edit || $zenxAeFormOverride !== null) ? '' : ' disabled'; ?>>
    <?php echo ($edit || ($zenxAeFormOverride !== null && (int)$zenxAeFormOverride['id'] > 0)) ? 'Save batch' : 'Add batch'; ?></button>
  <?php if ($edit || $zenxAeFormOverride !== null) { ?>
  <a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>">Cancel edit</a>
  <?php } ?>
</form>

<h2 style="margin-top:28px">Settings</h2>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>">
  <?php echo zenx_ae_token(); ?>
  <input type="hidden" name="zenx_ae_action" value="save_settings">
  <div class="form-group">
    <label><input type="checkbox" name="alert_banner_enabled" value="1"<?php echo ($aeSettings['alert_banner_enabled'] ?? '1') === '1' ? ' checked' : ''; ?>>
    Show expired / due-soon banner in admin</label>
    <div><small>Off = don't show the banner at all. Batches and this page still work. Default: on.</small></div>
  </div>
  <div class="row">
    <div class="col-sm-4 form-group"><label for="zenx-ae-set-alert-snooze-days">Remind-me-in day choices</label>
      <input type="text" id="zenx-ae-set-alert-snooze-days" name="alert_snooze_days" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['alert_snooze_days'] ?? $aeDefaults['alert_snooze_days']); ?>">
      <small>Your own snooze choices, comma list of days (1-365, up to 10). Default: <?php echo zenx_ae_e($aeDefaults['alert_snooze_days']); ?></small></div>
    <div class="col-sm-3 form-group"><label for="zenx-ae-set-alert-days">Due-soon window (days)</label>
      <input type="number" id="zenx-ae-set-alert-days" name="alert_days" min="1" max="365" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['alert_days'] ?? $aeDefaults['alert_days']); ?>">
      <small>Banner, counts and this page warn this many days before expiry. Default: <?php echo zenx_ae_e($aeDefaults['alert_days']); ?></small></div>
  </div>
  <div class="row">
<?php foreach (['earliest_year' => 'Earliest year accepted', 'latest_year' => 'Latest year accepted'] as $yk => $yl) { ?>
    <div class="col-sm-3 form-group"><label for="zenx-ae-set-<?php echo $yk; ?>"><?php echo $yl; ?></label>
      <input type="number" id="zenx-ae-set-<?php echo $yk; ?>" name="<?php echo $yk; ?>" min="1900" max="9999" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings[$yk] ?? $aeDefaults[$yk]); ?>">
      <small>Catches mistyped dates. Default: <?php echo zenx_ae_e($aeDefaults[$yk]); ?></small></div>
<?php } ?>
  </div>
  <div class="form-group"><label for="zenx-ae-set-unknown-candidate-keywords">Unknown-date candidate keywords</label>
    <textarea id="zenx-ae-set-unknown-candidate-keywords" name="unknown_candidate_keywords" class="form-control" rows="3"><?php echo zenx_ae_e($aeSettings['unknown_candidate_keywords'] ?? $aeDefaults['unknown_candidate_keywords']); ?></textarea>
    <small>Comma list matched on product and category names for the &ldquo;In stock, date unknown&rdquo; list. At most 50 keywords, 1,000 characters in total; a longer list is refused, never cut. Blank = no candidate list. Default: <?php echo zenx_ae_e($aeDefaults['unknown_candidate_keywords']); ?></small></div>
  <div class="row">
    <div class="col-sm-3 form-group"><label for="zenx-ae-set-list-per-page">List rows per page</label>
      <input type="number" id="zenx-ae-set-list-per-page" name="list_per_page" min="5" max="200" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['list_per_page'] ?? $aeDefaults['list_per_page']); ?>">
      <small>Batches and unknown-date candidates per page; both lists page through everything. Default: <?php echo zenx_ae_e($aeDefaults['list_per_page']); ?></small></div>
    <div class="col-sm-3 form-group"><label for="zenx-ae-set-product-search-limit">Product search limit</label>
      <input type="number" id="zenx-ae-set-product-search-limit" name="product_search_limit" min="1" max="100" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['product_search_limit'] ?? $aeDefaults['product_search_limit']); ?>">
      <small>Most search results shown. Default: <?php echo zenx_ae_e($aeDefaults['product_search_limit']); ?></small></div>
    <div class="col-sm-6 form-group"><label for="zenx-ae-set-batch-statuses">Batch statuses</label>
      <input type="text" id="zenx-ae-set-batch-statuses" name="batch_statuses" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['batch_statuses'] ?? $aeDefaults['batch_statuses']); ?>">
      <small>Comma list of one-word statuses; the first is the live/default status used by counts and the banner. expired, due_soon, archived and all are reserved for the plugin's own lists. Renaming a status does not rename existing batches &mdash; a batch whose status is removed stays under Archived and keeps that status when edited. Default: <?php echo zenx_ae_e($aeDefaults['batch_statuses']); ?></small>
      <div><label><input type="checkbox" name="move_renamed_status" value="1"<?php echo !empty($aeSettings['move_renamed_status']) ? ' checked' : ''; ?>>
      Move existing batches if I rename the first (live) status</label>
      <div><small>Required to rename the live status while batches still use the old name, so their expiry warnings stay on under the new name. Default: off (rename refused).</small></div></div></div>
  </div>
  <div class="form-group"><label for="zenx-ae-set-unknown-list-hint">Unknown-date list hint</label>
    <input type="text" id="zenx-ae-set-unknown-list-hint" name="unknown_list_hint" class="form-control"
           value="<?php echo zenx_ae_e($aeSettings['unknown_list_hint'] ?? $aeDefaults['unknown_list_hint']); ?>">
    <small>Shown above the &ldquo;In stock, date unknown&rdquo; list. Blank restores the default. Default: <?php echo zenx_ae_e($aeDefaults['unknown_list_hint']); ?></small></div>
  <div class="form-group"><label for="zenx-ae-set-review-hint">Review hint</label>
    <input type="text" id="zenx-ae-set-review-hint" name="review_hint" class="form-control"
           value="<?php echo zenx_ae_e($aeSettings['review_hint'] ?? $aeDefaults['review_hint']); ?>">
    <small>Finishes &ldquo;Work the list as you check packages, and &hellip;&rdquo; in How It Works. Blank restores the default. Default: <?php echo zenx_ae_e($aeDefaults['review_hint']); ?></small></div>
  <button type="submit" class="btn btn-primary">Save settings</button>
</form>

<h2 style="margin-top:28px">In stock, date unknown (<?php echo (int)$totalUnknown; ?>)</h2>
<p>Expiry-sensitive products with stock on hand and no <?php echo zenx_ae_e($activeStatus); ?> batch record.
<?php echo zenx_ae_e($aeSettings['unknown_list_hint'] ?? $aeDefaults['unknown_list_hint']); ?></p>
<form method="get" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>" class="form-inline" style="margin-bottom:12px">
  <input type="hidden" name="cmd" value="<?php echo FILENAME_ZENX_ADHESIVE_EXPIRY; ?>">
  <?php foreach ($baseParams as $k => $v) { ?><input type="hidden" name="<?php echo zenx_ae_e($k); ?>" value="<?php echo zenx_ae_e($v); ?>"><?php } ?>
  <label class="sr-only" for="zenx-ae-uq">Search unknown-date products</label>
  <input id="zenx-ae-uq" type="text" name="zenx_uq" value="<?php echo zenx_ae_e($uq); ?>" placeholder="Search unknown-date products" class="form-control">
  <button type="submit" class="btn btn-default">Search</button>
  <?php if ($uq !== '') { ?><a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, http_build_query($baseParams)); ?>">Clear</a><?php } ?>
</form>
<?php $uParams = $baseParams + ($uq !== '' ? ['zenx_uq' => $uq] : []);
echo $pager($uParams, 'upage', $unknownPage, $totalUnknown, count($unknown)); ?>
<div class="table-responsive">
<table class="table table-bordered table-striped">
<thead><tr><th>Product</th><th>Model</th><th>Stock qty</th><th></th></tr></thead>
<tbody>
<?php foreach ($unknown as $u) { ?>
<tr>
  <td><?php echo zenx_ae_e($u['products_name']); ?></td>
  <td><?php echo zenx_ae_e($u['products_model']); ?></td>
  <td><?php echo $fmtQty($u['products_quantity']); ?></td>
  <td><a class="btn btn-xs btn-default"
         href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'add_pid=' . (int)$u['products_id']); ?>">Record date</a></td>
</tr>
<?php } ?>
<?php if (!$unknown) { ?><tr><td colspan="4">No unknown-date products match.</td></tr><?php } ?>
</tbody>
</table>
</div>
<?php echo $pager($uParams, 'upage', $unknownPage, $totalUnknown, count($unknown)); ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
