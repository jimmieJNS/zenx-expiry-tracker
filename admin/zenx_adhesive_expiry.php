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

function zenx_ae_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function zenx_ae_admin() {
    global $db;
    $id = (int)($_SESSION['admin_id'] ?? 0);
    if ($id > 0) {
        $rs = $db->Execute("SELECT admin_name FROM " . TABLE_ADMIN . " WHERE admin_id = " . $id . " LIMIT 1");
        if (!$rs->EOF && $rs->fields['admin_name'] !== '') return $rs->fields['admin_name'];
    }
    return 'admin#' . $id;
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $zenxAeAjax = !empty($_POST['zenx_ae_ajax']);
    if (!isset($_POST['securityToken'])
        || !hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)$_POST['securityToken'])) {
        if ($zenxAeAjax) zenx_ae_json(['ok' => false, 'error' => 'Security token mismatch. Refresh the page and try again.']);
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY));
    }
    $action = (string)($_POST['zenx_ae_action'] ?? '');
    if ($action === 'save_settings') {
        ZenxAdhesiveExpiryManager::saveSettings([
            'alert_banner_enabled' => !empty($_POST['alert_banner_enabled']) ? '1' : '0',
            'alert_snooze_days' => (string)($_POST['alert_snooze_days'] ?? ''),
            'alert_days' => (string)($_POST['alert_days'] ?? '60'),
            'unknown_candidate_keywords' => (string)($_POST['unknown_candidate_keywords'] ?? ''),
            'list_per_page' => (string)($_POST['list_per_page'] ?? '25'),
            'product_search_limit' => (string)($_POST['product_search_limit'] ?? '20'),
            'batch_statuses' => (string)($_POST['batch_statuses'] ?? ''),
            'unknown_list_hint' => (string)($_POST['unknown_list_hint'] ?? ''),
            'review_hint' => (string)($_POST['review_hint'] ?? ''),
        ]);
        $messageStack->add_session('Expiry Tracker settings saved.', 'success');
        zen_redirect(zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY));
    }
    if ($action === 'product_state' || $action === 'toggle') {
        $pid = (int)($_POST['products_id'] ?? 0);
        if ($pid <= 0 || !ZenxAdhesiveExpiryManager::product($pid)) {
            zenx_ae_json(['ok' => false, 'error' => 'Product not found. Save the product first.']);
        }
        if ($action === 'toggle') {
            ZenxAdhesiveExpiryManager::setEnabled($pid, !empty($_POST['enabled']), zenx_ae_admin());
        }
        zenx_ae_json(zenx_ae_product_state($pid));
    }
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $delPid = (int)($_POST['products_id'] ?? 0);
        if ($id > 0) {
            if ($delPid <= 0) {
                $row = ZenxAdhesiveExpiryManager::get($id);
                $delPid = $row ? (int)$row['products_id'] : 0;
            }
            ZenxAdhesiveExpiryManager::delete($id);
            $messageStack->add_session('Batch #' . $id . ' deleted.', 'success');
        }
        if ($zenxAeAjax) zenx_ae_json(zenx_ae_product_state($delPid));
    } elseif ($action === 'save') {
        $pid = (int)($_POST['products_id'] ?? 0);
        $qty = (int)($_POST['batch_qty'] ?? 0);
        $expiryRaw = trim((string)($_POST['expiry'] ?? ''));
        $parsed = $expiryRaw === '' ? [null, ''] : ZenxAdhesiveExpiryManager::parseExpiry($expiryRaw);
        $received = trim((string)($_POST['received_date'] ?? ''));
        $purchased = trim((string)($_POST['purchased_date'] ?? ''));
        $errors = [];
        if ($pid <= 0 || !ZenxAdhesiveExpiryManager::product($pid)) $errors[] = 'Pick a product first (search above).';
        if ($qty < 0) $errors[] = 'Batch quantity cannot be negative.';
        if ($parsed === null) $errors[] = 'Expiry must be a month (YYYY-MM) or a full date (YYYY-MM-DD).';
        $validDate = static function ($v) {
            return $v === '' || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)
                && checkdate((int)$m[2], (int)$m[3], (int)$m[1]));
        };
        if (!$validDate($received)) $errors[] = 'Received date must be a real date (YYYY-MM-DD).';
        if (!$validDate($purchased)) $errors[] = 'Purchased date must be a real date (YYYY-MM-DD).';
        if ($errors) {
            if ($zenxAeAjax) zenx_ae_json(['ok' => false, 'error' => implode(' ', $errors)]);
            foreach ($errors as $err) $messageStack->add_session($err, 'error');
        } else {
            $id = ZenxAdhesiveExpiryManager::save([
                'id' => (int)($_POST['id'] ?? 0),
                'products_id' => $pid,
                'batch_qty' => $qty,
                'expiry_date' => $parsed[0],
                'expiry_label' => $parsed[1],
                'location' => substr(trim((string)($_POST['location'] ?? '')), 0, 120),
                'note' => substr(trim((string)($_POST['note'] ?? '')), 0, 255),
                'received_date' => $received === '' ? null : $received,
                'purchased_date' => $purchased === '' ? null : $purchased,
                'status' => (string)($_POST['status'] ?? ZenxAdhesiveExpiryManager::activeStatus()),
            ], zenx_ae_admin());
            $messageStack->add_session('Batch #' . $id . ' saved.', 'success');
            if ($zenxAeAjax) zenx_ae_json(zenx_ae_product_state($pid));
        }
    }
    zen_redirect(zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY));
}

$aeSettings = ZenxAdhesiveExpiryManager::settings();
$aeDefaults = ZenxAdhesiveExpiryManager::defaults();
$batchStatuses = ZenxAdhesiveExpiryManager::batchStatuses();
$activeStatus = $batchStatuses[0];
$alertDays = ZenxAdhesiveExpiryManager::alertDays();
// Working list = active batches, soonest expiry first. Used / discarded
// (archived) batches sit on their own tabs; every list pages through all
// matching batches, nothing is deleted.
$statusRaw = (string)($_GET['status'] ?? $activeStatus);
$views = array_merge([$activeStatus, 'expired', 'due_soon'],
    array_slice($batchStatuses, 1), ['archived', 'all']);
$status = in_array($statusRaw, $views, true) ? $statusRaw : $activeStatus;
$q = trim((string)($_GET['q'] ?? ''));
$validDate = static fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)
    && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : '';
$fromDate = $validDate($_GET['from'] ?? '');
$toDate = $validDate($_GET['to'] ?? '');
$perPageSetting = ZenxAdhesiveExpiryManager::listPerPage();
$perPage = in_array((int)($_GET['per_page'] ?? 0), [10, 25, 50, 100], true)
    ? (int)$_GET['per_page'] : $perPageSetting;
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
$batchPage = min(max(1, (int)($_GET['page'] ?? 1)),
    max(1, (int)ceil($totalBatches / $perPage)));
$batches = ZenxAdhesiveExpiryManager::batches($status, $q,
    $listOpts + ['per' => $perPage, 'offset' => ($batchPage - 1) * $perPage]);
$uq = trim((string)($_GET['uq'] ?? ''));
$totalUnknown = ZenxAdhesiveExpiryManager::unknownCount($uq);
$unknownPage = min(max(1, (int)($_GET['upage'] ?? 1)),
    max(1, (int)ceil($totalUnknown / $perPage)));
$unknown = ZenxAdhesiveExpiryManager::unknownCandidates(
    $perPage, ($unknownPage - 1) * $perPage, $uq);
$baseParams = ['status' => $status];
if ($q !== '') $baseParams['q'] = $q;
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
$today = date('Y-m-d');
$dueSoon = date('Y-m-d', strtotime('+' . $alertDays . ' days'));

$edit = null;
if (!empty($_GET['edit'])) $edit = ZenxAdhesiveExpiryManager::get((int)$_GET['edit']);
$formPid = $edit ? (int)$edit['products_id'] : (int)($_GET['add_pid'] ?? 0);
$formProduct = $formPid > 0 ? ZenxAdhesiveExpiryManager::product($formPid) : null;
$searchResults = [];
if (!empty($_GET['pq'])) $searchResults = ZenxAdhesiveExpiryManager::searchProducts(trim((string)$_GET['pq']));
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>zenX Expiry Tracker</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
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
  <label>Show
    <select name="status" class="form-control">
      <?php foreach ($views as $s) { ?>
      <option value="<?php echo zenx_ae_e($s); ?>"<?php echo $status === $s ? ' selected' : ''; ?>><?php
        echo zenx_ae_e($viewLabels[$s] ?? ucfirst($s)); ?> (<?php echo (int)($viewCounts[$s] ?? 0); ?>)</option>
      <?php } ?>
    </select></label>
  <input type="text" name="q" value="<?php echo zenx_ae_e($q); ?>" placeholder="Search model / name / location / note" class="form-control">
  <label>Expiry from <input type="date" name="from" value="<?php echo zenx_ae_e($fromDate); ?>" class="form-control"></label>
  <label>to <input type="date" name="to" value="<?php echo zenx_ae_e($toDate); ?>" class="form-control"></label>
  <label>Per page
    <select name="per_page" class="form-control">
      <?php foreach (array_unique([$perPageSetting, 10, 25, 50, 100]) as $n) { ?>
      <option value="<?php echo (int)$n; ?>"<?php echo $perPage === (int)$n ? ' selected' : ''; ?>><?php echo (int)$n; ?></option>
      <?php } ?>
    </select></label>
  <button type="submit" class="btn btn-default">Filter</button>
  <a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>">Clear</a>
</form>
<?php echo $pager($baseParams, 'page', $batchPage, $totalBatches, count($batches)); ?>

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
    $over = (int)$b['active_batch_total'] > (int)$b['products_quantity'];
?>
<tr class="<?php echo $cls; ?>">
  <td><?php echo zenx_ae_e($b['expiry_label'] !== '' ? $b['expiry_label'] : ($b['expiry_date'] ?? 'unknown')); ?>
      <?php if ($cls === 'zenx-ae-expired') echo ' <span class="zxmg-badge bad">EXPIRED</span>'; elseif ($cls === 'zenx-ae-due60') echo ' <span class="zxmg-badge warn">Due within ' . $alertDays . ' days</span>'; ?></td>
  <td><strong><?php echo zenx_ae_e($b['products_name']); ?></strong><br>
      <small><?php echo zenx_ae_e($b['products_model']); ?></small></td>
  <td><?php echo (int)$b['batch_qty']; ?></td>
  <td><?php echo (int)$b['products_quantity']; ?>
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
<?php echo $pager($baseParams, 'page', $batchPage, $totalBatches, count($batches)); ?>

<h2><?php echo $edit ? 'Edit batch #' . (int)$edit['id'] : 'Add a batch'; ?></h2>
<form method="get" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>" class="form-inline" style="margin-bottom:8px">
  <input type="hidden" name="cmd" value="<?php echo FILENAME_ZENX_ADHESIVE_EXPIRY; ?>">
  <input type="text" name="pq" value="<?php echo zenx_ae_e($_GET['pq'] ?? ''); ?>"
         placeholder="Search product by model or name" class="form-control" style="min-width:280px">
  <button type="submit" class="btn btn-default">Search product</button>
</form>
<?php if ($searchResults) { ?>
<ul>
<?php foreach ($searchResults as $r) { ?>
  <li><a href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'add_pid=' . (int)$r['products_id']); ?>">
      <?php echo zenx_ae_e($r['products_name']); ?> (<?php echo zenx_ae_e($r['products_model']); ?>)</a>
      &mdash; stock <?php echo (int)$r['products_quantity']; ?></li>
<?php } ?>
</ul>
<?php } ?>

<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>">
  <?php echo zenx_ae_token(); ?>
  <input type="hidden" name="zenx_ae_action" value="save">
  <input type="hidden" name="id" value="<?php echo $edit ? (int)$edit['id'] : 0; ?>">
  <input type="hidden" name="products_id" value="<?php echo $formPid; ?>">
  <div class="form-group">
    <label>Product</label>
    <div><?php echo $formProduct
        ? '<strong>' . zenx_ae_e($formProduct['products_name']) . '</strong> (' . zenx_ae_e($formProduct['products_model'])
          . ') &mdash; stock ' . (int)$formProduct['products_quantity']
        : '<em>Search and pick a product above first.</em>'; ?></div>
  </div>
  <div class="row">
    <div class="col-sm-2 form-group"><label>Batch qty</label>
      <input type="number" name="batch_qty" min="0" class="form-control"
             value="<?php echo $edit ? (int)$edit['batch_qty'] : ''; ?>"></div>
    <div class="col-sm-3 form-group"><label>Use-by (month or date)</label>
      <input type="text" name="expiry" class="form-control" placeholder="2025-07 or 2025-07-31"
             value="<?php echo $edit ? zenx_ae_e(substr((string)($edit['expiry_date'] ?? ''), 0, 7)) : ''; ?>"></div>
    <div class="col-sm-3 form-group"><label>Location</label>
      <input type="text" name="location" class="form-control" placeholder="Stockroom / shelf"
             value="<?php echo $edit ? zenx_ae_e($edit['location']) : ''; ?>"></div>
    <div class="col-sm-2 form-group"><label>Purchased on</label>
      <input type="date" name="purchased_date" class="form-control"
             value="<?php echo $edit ? zenx_ae_e($edit['purchased_date'] ?? '') : ''; ?>"></div>
    <div class="col-sm-2 form-group"><label>Received</label>
      <input type="date" name="received_date" class="form-control"
             value="<?php echo $edit ? zenx_ae_e($edit['received_date'] ?? '') : ''; ?>"></div>
    <div class="col-sm-2 form-group"><label>Status</label>
      <select name="status" class="form-control">
        <?php foreach ($batchStatuses as $s) { ?>
        <option value="<?php echo zenx_ae_e($s); ?>"<?php echo (($edit ? $edit['status'] : $activeStatus) === $s) ? ' selected' : ''; ?>><?php echo zenx_ae_e(ucfirst($s)); ?></option>
        <?php } ?>
      </select></div>
  </div>
  <div class="form-group"><label>Note</label>
    <input type="text" name="note" class="form-control" maxlength="255"
           value="<?php echo $edit ? zenx_ae_e($edit['note']) : ''; ?>"></div>
  <button type="submit" class="btn btn-primary"<?php echo $formProduct ? '' : ' disabled'; ?>>
    <?php echo $edit ? 'Save batch' : 'Add batch'; ?></button>
  <?php if ($edit) { ?>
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
    <div class="col-sm-4 form-group"><label>Remind-me-in day choices</label>
      <input type="text" name="alert_snooze_days" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['alert_snooze_days'] ?? $aeDefaults['alert_snooze_days']); ?>">
      <small>Your own snooze choices, comma list of days (1-365, up to 10). Default: <?php echo zenx_ae_e($aeDefaults['alert_snooze_days']); ?></small></div>
    <div class="col-sm-3 form-group"><label>Due-soon window (days)</label>
      <input type="number" name="alert_days" min="1" max="365" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['alert_days'] ?? $aeDefaults['alert_days']); ?>">
      <small>Banner, counts and this page warn this many days before expiry. Default: <?php echo zenx_ae_e($aeDefaults['alert_days']); ?></small></div>
  </div>
  <div class="form-group"><label>Unknown-date candidate keywords</label>
    <textarea name="unknown_candidate_keywords" class="form-control" rows="3"><?php echo zenx_ae_e($aeSettings['unknown_candidate_keywords'] ?? $aeDefaults['unknown_candidate_keywords']); ?></textarea>
    <small>Comma list matched on product and category names for the &ldquo;In stock, date unknown&rdquo; list. Blank = no candidate list. Default: <?php echo zenx_ae_e($aeDefaults['unknown_candidate_keywords']); ?></small></div>
  <div class="row">
    <div class="col-sm-3 form-group"><label>List rows per page</label>
      <input type="number" name="list_per_page" min="5" max="200" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['list_per_page'] ?? $aeDefaults['list_per_page']); ?>">
      <small>Batches and unknown-date candidates per page; both lists page through everything. Default: <?php echo zenx_ae_e($aeDefaults['list_per_page']); ?></small></div>
    <div class="col-sm-3 form-group"><label>Product search limit</label>
      <input type="number" name="product_search_limit" min="1" max="100" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['product_search_limit'] ?? $aeDefaults['product_search_limit']); ?>">
      <small>Most search results shown. Default: <?php echo zenx_ae_e($aeDefaults['product_search_limit']); ?></small></div>
    <div class="col-sm-6 form-group"><label>Batch statuses</label>
      <input type="text" name="batch_statuses" class="form-control"
             value="<?php echo zenx_ae_e($aeSettings['batch_statuses'] ?? $aeDefaults['batch_statuses']); ?>">
      <small>Comma list; the first is the live/default status used by counts and the banner. Renaming a status does not rename existing batches. Default: <?php echo zenx_ae_e($aeDefaults['batch_statuses']); ?></small></div>
  </div>
  <div class="form-group"><label>Unknown-date list hint</label>
    <input type="text" name="unknown_list_hint" class="form-control"
           value="<?php echo zenx_ae_e($aeSettings['unknown_list_hint'] ?? $aeDefaults['unknown_list_hint']); ?>">
    <small>Shown above the &ldquo;In stock, date unknown&rdquo; list. Default: <?php echo zenx_ae_e($aeDefaults['unknown_list_hint']); ?></small></div>
  <div class="form-group"><label>Review hint</label>
    <input type="text" name="review_hint" class="form-control"
           value="<?php echo zenx_ae_e($aeSettings['review_hint'] ?? $aeDefaults['review_hint']); ?>">
    <small>Finishes &ldquo;Work the list as you check packages, and &hellip;&rdquo; in How It Works. Default: <?php echo zenx_ae_e($aeDefaults['review_hint']); ?></small></div>
  <button type="submit" class="btn btn-primary">Save settings</button>
</form>

<h2 style="margin-top:28px">In stock, date unknown (<?php echo (int)$totalUnknown; ?>)</h2>
<p>Expiry-sensitive products with stock on hand and no <?php echo zenx_ae_e($activeStatus); ?> batch record.
<?php echo zenx_ae_e($aeSettings['unknown_list_hint'] ?? $aeDefaults['unknown_list_hint']); ?></p>
<form method="get" action="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY); ?>" class="form-inline" style="margin-bottom:12px">
  <input type="hidden" name="cmd" value="<?php echo FILENAME_ZENX_ADHESIVE_EXPIRY; ?>">
  <?php foreach ($baseParams as $k => $v) { ?><input type="hidden" name="<?php echo zenx_ae_e($k); ?>" value="<?php echo zenx_ae_e($v); ?>"><?php } ?>
  <input type="text" name="uq" value="<?php echo zenx_ae_e($uq); ?>" placeholder="Search unknown-date products" class="form-control">
  <button type="submit" class="btn btn-default">Search</button>
  <?php if ($uq !== '') { ?><a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, http_build_query($baseParams)); ?>">Clear</a><?php } ?>
</form>
<?php $uParams = $baseParams + ($uq !== '' ? ['uq' => $uq] : []);
echo $pager($uParams, 'upage', $unknownPage, $totalUnknown, count($unknown)); ?>
<table class="table table-bordered table-striped">
<thead><tr><th>Product</th><th>Model</th><th>Stock qty</th><th></th></tr></thead>
<tbody>
<?php foreach ($unknown as $u) { ?>
<tr>
  <td><?php echo zenx_ae_e($u['products_name']); ?></td>
  <td><?php echo zenx_ae_e($u['products_model']); ?></td>
  <td><?php echo (int)$u['products_quantity']; ?></td>
  <td><a class="btn btn-xs btn-default"
         href="<?php echo zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY, 'add_pid=' . (int)$u['products_id']); ?>">Record date</a></td>
</tr>
<?php } ?>
<?php if (!$unknown) { ?><tr><td colspan="4">No unknown-date products match.</td></tr><?php } ?>
</tbody>
</table>
<?php echo $pager($uParams, 'upage', $unknownPage, $totalUnknown, count($unknown)); ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
