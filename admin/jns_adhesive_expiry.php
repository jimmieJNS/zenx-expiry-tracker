<?php
/** Tools > Expiry Tracker: batch-level expiry/use-by tracking. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/JnsAdhesiveExpiryManager.php';
JnsAdhesiveExpiryManager::ensureSchema();

function jns_ae_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function jns_ae_admin() {
    global $db;
    $id = (int)($_SESSION['admin_id'] ?? 0);
    if ($id > 0) {
        $rs = $db->Execute("SELECT admin_name FROM " . TABLE_ADMIN . " WHERE admin_id = " . $id . " LIMIT 1");
        if (!$rs->EOF && $rs->fields['admin_name'] !== '') return $rs->fields['admin_name'];
    }
    return 'admin#' . $id;
}
function jns_ae_token() {
    return '<input type="hidden" name="securityToken" value="'
        . jns_ae_e($_SESSION['securityToken'] ?? '') . '">';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['securityToken'])
        || !hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)$_POST['securityToken'])) {
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY));
    }
    $action = (string)($_POST['jns_ae_action'] ?? '');
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            JnsAdhesiveExpiryManager::delete($id);
            $messageStack->add_session('Batch #' . $id . ' deleted.', 'success');
        }
    } elseif ($action === 'save') {
        $pid = (int)($_POST['products_id'] ?? 0);
        $qty = (int)($_POST['batch_qty'] ?? 0);
        $expiryRaw = trim((string)($_POST['expiry'] ?? ''));
        $parsed = $expiryRaw === '' ? [null, ''] : JnsAdhesiveExpiryManager::parseExpiry($expiryRaw);
        $received = trim((string)($_POST['received_date'] ?? ''));
        $errors = [];
        if ($pid <= 0 || !JnsAdhesiveExpiryManager::product($pid)) $errors[] = 'Pick a product first (search above).';
        if ($qty < 0) $errors[] = 'Batch quantity cannot be negative.';
        if ($parsed === null) $errors[] = 'Expiry must be a month (YYYY-MM) or a full date (YYYY-MM-DD).';
        if ($received !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $received)) $errors[] = 'Received date must be YYYY-MM-DD.';
        if ($errors) {
            foreach ($errors as $err) $messageStack->add_session($err, 'error');
        } else {
            $id = JnsAdhesiveExpiryManager::save([
                'id' => (int)($_POST['id'] ?? 0),
                'products_id' => $pid,
                'batch_qty' => $qty,
                'expiry_date' => $parsed[0],
                'expiry_label' => $parsed[1],
                'location' => substr(trim((string)($_POST['location'] ?? '')), 0, 120),
                'note' => substr(trim((string)($_POST['note'] ?? '')), 0, 255),
                'received_date' => $received === '' ? null : $received,
                'status' => (string)($_POST['status'] ?? 'active'),
            ], jns_ae_admin());
            $messageStack->add_session('Batch #' . $id . ' saved.', 'success');
        }
    }
    zen_redirect(zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY));
}

$status = in_array($_GET['status'] ?? 'active', ['active','used','discarded','all'], true) ? $_GET['status'] : 'active';
$q = trim((string)($_GET['q'] ?? ''));
$counts = JnsAdhesiveExpiryManager::counts();
$batches = JnsAdhesiveExpiryManager::batches($status, $q);
$unknown = JnsAdhesiveExpiryManager::unknownCandidates();
$today = date('Y-m-d');
$due60 = date('Y-m-d', strtotime('+60 days'));

$edit = null;
if (!empty($_GET['edit'])) $edit = JnsAdhesiveExpiryManager::get((int)$_GET['edit']);
$formPid = $edit ? (int)$edit['products_id'] : (int)($_GET['add_pid'] ?? 0);
$formProduct = $formPid > 0 ? JnsAdhesiveExpiryManager::product($formPid) : null;
$searchResults = [];
if (!empty($_GET['pq'])) $searchResults = JnsAdhesiveExpiryManager::searchProducts(trim((string)$_GET['pq']));
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>zenX Expiry Tracker</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.jns-ae-expired{background:#f8d7da!important}
.jns-ae-due60{background:#fff3cd!important}
.jns-ae-cards{display:flex;gap:12px;flex-wrap:wrap;margin:12px 0}
.jns-ae-card{border:1px solid #ccc;border-radius:8px;padding:10px 16px;min-width:140px}
.jns-ae-card b{font-size:22px;display:block}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
<h1>zenX Expiry Tracker</h1>
<p>Batch-level use-by dates for anything that expires — adhesives, caulk, grout, cleaners, food, medicine, paint, chemicals and more.
Expired batches are red, due within 60 days are amber, soonest expiry first.
A batch is only part of a product's stock &mdash; the rest may have a different date.</p>

<div class="jns-ae-cards">
  <div class="jns-ae-card"><b><?php echo $counts['expired']; ?></b>Expired batches</div>
  <div class="jns-ae-card"><b><?php echo $counts['due60']; ?></b>Due within 60 days</div>
  <div class="jns-ae-card"><b><?php echo $counts['active']; ?></b>Active batches</div>
  <div class="jns-ae-card"><b><?php echo count($unknown); ?></b>In-stock, date unknown</div>
</div>

<form method="get" action="<?php echo zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY); ?>" class="form-inline" style="margin-bottom:12px">
  <input type="hidden" name="cmd" value="<?php echo FILENAME_JNS_ADHESIVE_EXPIRY; ?>">
  <label>Show
    <select name="status" class="form-control">
      <?php foreach (['active','used','discarded','all'] as $s) { ?>
      <option value="<?php echo $s; ?>"<?php echo $status === $s ? ' selected' : ''; ?>><?php echo ucfirst($s); ?></option>
      <?php } ?>
    </select></label>
  <input type="text" name="q" value="<?php echo jns_ae_e($q); ?>" placeholder="Filter model / name / location" class="form-control">
  <button type="submit" class="btn btn-default">Filter</button>
</form>

<table class="table table-bordered table-striped">
<thead><tr>
<th>Expiry</th><th>Product</th><th>Batch qty</th><th>Stock qty</th><th>Location</th>
<th>Note</th><th>Received</th><th>Status</th><th>Updated</th><th></th>
</tr></thead>
<tbody>
<?php if (!$batches) { ?>
<tr><td colspan="10">No batches recorded<?php echo $status !== 'all' ? ' with status ' . jns_ae_e($status) : ''; ?>.</td></tr>
<?php } ?>
<?php foreach ($batches as $b) {
    $cls = '';
    if ($b['status'] === 'active' && $b['expiry_date']) {
        if ($b['expiry_date'] < $today) $cls = 'jns-ae-expired';
        elseif ($b['expiry_date'] <= $due60) $cls = 'jns-ae-due60';
    }
    $over = (int)$b['active_batch_total'] > (int)$b['products_quantity'];
?>
<tr class="<?php echo $cls; ?>">
  <td><?php echo jns_ae_e($b['expiry_label'] !== '' ? $b['expiry_label'] : ($b['expiry_date'] ?? 'unknown')); ?>
      <?php if ($cls === 'jns-ae-expired') echo '<strong>EXPIRED</strong>'; ?></td>
  <td><strong><?php echo jns_ae_e($b['products_name']); ?></strong><br>
      <small><?php echo jns_ae_e($b['products_model']); ?></small></td>
  <td><?php echo (int)$b['batch_qty']; ?></td>
  <td><?php echo (int)$b['products_quantity']; ?>
      <?php if ($over) echo '<br><strong style="color:#a00">Batches (' . (int)$b['active_batch_total'] . ') exceed stock!</strong>'; ?></td>
  <td><?php echo jns_ae_e($b['location']); ?></td>
  <td><?php echo jns_ae_e($b['note']); ?></td>
  <td><?php echo jns_ae_e($b['received_date'] ?? ''); ?></td>
  <td><?php echo jns_ae_e($b['status']); ?></td>
  <td><small><?php echo jns_ae_e($b['updated_by']); ?><br><?php echo jns_ae_e($b['updated_at'] ?? ''); ?></small></td>
  <td style="white-space:nowrap">
    <a class="btn btn-xs btn-default" href="<?php echo zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY, 'edit=' . (int)$b['id']); ?>">Edit</a>
    <form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY); ?>" style="display:inline"
          onsubmit="return confirm('Delete this batch record?');">
      <?php echo jns_ae_token(); ?>
      <input type="hidden" name="jns_ae_action" value="delete">
      <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
      <button type="submit" class="btn btn-xs btn-danger">Delete</button>
    </form>
  </td>
</tr>
<?php } ?>
</tbody>
</table>

<h2><?php echo $edit ? 'Edit batch #' . (int)$edit['id'] : 'Add a batch'; ?></h2>
<form method="get" action="<?php echo zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY); ?>" class="form-inline" style="margin-bottom:8px">
  <input type="hidden" name="cmd" value="<?php echo FILENAME_JNS_ADHESIVE_EXPIRY; ?>">
  <input type="text" name="pq" value="<?php echo jns_ae_e($_GET['pq'] ?? ''); ?>"
         placeholder="Search product by model or name" class="form-control" style="min-width:280px">
  <button type="submit" class="btn btn-default">Search product</button>
</form>
<?php if ($searchResults) { ?>
<ul>
<?php foreach ($searchResults as $r) { ?>
  <li><a href="<?php echo zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY, 'add_pid=' . (int)$r['products_id']); ?>">
      <?php echo jns_ae_e($r['products_name']); ?> (<?php echo jns_ae_e($r['products_model']); ?>)</a>
      &mdash; stock <?php echo (int)$r['products_quantity']; ?></li>
<?php } ?>
</ul>
<?php } ?>

<form method="post" action="<?php echo zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY); ?>">
  <?php echo jns_ae_token(); ?>
  <input type="hidden" name="jns_ae_action" value="save">
  <input type="hidden" name="id" value="<?php echo $edit ? (int)$edit['id'] : 0; ?>">
  <input type="hidden" name="products_id" value="<?php echo $formPid; ?>">
  <div class="form-group">
    <label>Product</label>
    <div><?php echo $formProduct
        ? '<strong>' . jns_ae_e($formProduct['products_name']) . '</strong> (' . jns_ae_e($formProduct['products_model'])
          . ') &mdash; stock ' . (int)$formProduct['products_quantity']
        : '<em>Search and pick a product above first.</em>'; ?></div>
  </div>
  <div class="row">
    <div class="col-sm-2 form-group"><label>Batch qty</label>
      <input type="number" name="batch_qty" min="0" class="form-control"
             value="<?php echo $edit ? (int)$edit['batch_qty'] : ''; ?>"></div>
    <div class="col-sm-3 form-group"><label>Use-by (month or date)</label>
      <input type="text" name="expiry" class="form-control" placeholder="2025-07 or 2025-07-31"
             value="<?php echo $edit ? jns_ae_e(substr((string)($edit['expiry_date'] ?? ''), 0, 7)) : ''; ?>"></div>
    <div class="col-sm-3 form-group"><label>Location</label>
      <input type="text" name="location" class="form-control" placeholder="Stockroom / shelf"
             value="<?php echo $edit ? jns_ae_e($edit['location']) : ''; ?>"></div>
    <div class="col-sm-2 form-group"><label>Received</label>
      <input type="date" name="received_date" class="form-control"
             value="<?php echo $edit ? jns_ae_e($edit['received_date'] ?? '') : ''; ?>"></div>
    <div class="col-sm-2 form-group"><label>Status</label>
      <select name="status" class="form-control">
        <?php foreach (['active','used','discarded'] as $s) { ?>
        <option value="<?php echo $s; ?>"<?php echo ($edit && $edit['status'] === $s) ? ' selected' : ''; ?>><?php echo ucfirst($s); ?></option>
        <?php } ?>
      </select></div>
  </div>
  <div class="form-group"><label>Note</label>
    <input type="text" name="note" class="form-control" maxlength="255"
           value="<?php echo $edit ? jns_ae_e($edit['note']) : ''; ?>"></div>
  <button type="submit" class="btn btn-primary"<?php echo $formProduct ? '' : ' disabled'; ?>>
    <?php echo $edit ? 'Save batch' : 'Add batch'; ?></button>
  <?php if ($edit) { ?>
  <a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY); ?>">Cancel edit</a>
  <?php } ?>
</form>

<h2 style="margin-top:28px">In stock, date unknown (<?php echo count($unknown); ?>)</h2>
<p>Expiry-sensitive products with stock on hand and no active batch record.
Check the date on the can/tube and click to record it. Nothing here is assumed expired.</p>
<table class="table table-bordered table-striped">
<thead><tr><th>Product</th><th>Model</th><th>Stock qty</th><th></th></tr></thead>
<tbody>
<?php foreach ($unknown as $u) { ?>
<tr>
  <td><?php echo jns_ae_e($u['products_name']); ?></td>
  <td><?php echo jns_ae_e($u['products_model']); ?></td>
  <td><?php echo (int)$u['products_quantity']; ?></td>
  <td><a class="btn btn-xs btn-default"
         href="<?php echo zen_href_link(FILENAME_JNS_ADHESIVE_EXPIRY, 'add_pid=' . (int)$u['products_id']); ?>">Record date</a></td>
</tr>
<?php } ?>
</tbody>
</table>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
