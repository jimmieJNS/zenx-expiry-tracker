<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Expiry Tracker on the product edit page (v1.0.6): an
 * "Enable expiry tracker for this product" toggle in Inventory & IDs.
 * Off = no expiry fields, product left out of the tracker.
 * On = list/add/edit/delete this product's batches in place, writing
 * the same records as Catalog > zenX Expiry Tracker (AJAX to that
 * page, security-token checked). Product form fields/submit untouched:
 * batch buttons are type=button and save immediately on their own.
 */
class zcObserverZenxAdhesiveExpiry extends base
{
    public function __construct()
    {
        $this->handleSnooze();
        $this->attach($this, ['NOTIFY_ADMIN_FOOTER_END']);
    }


    /** Only admins whose profile may open the tracker page see the
     *  banner or the product-page panel. */
    private function canAccess()
    {
        static $ok = null;
        if ($ok !== null) return $ok;
        $ok = false;
        if (empty($_SESSION['admin_id'])) return $ok;
        if (function_exists('check_page')) {
            try { $ok = (bool)check_page('zenx_adhesive_expiry'); return $ok; }
            catch (Throwable $e) {}
        }
        global $db;
        try {
            $rs = $db->Execute("SELECT admin_profile FROM " . TABLE_ADMIN
                . " WHERE admin_id = " . (int)$_SESSION['admin_id'] . " LIMIT 1");
            if ($rs->EOF) return $ok;
            if ((int)$rs->fields['admin_profile'] === 1) { $ok = true; return $ok; }
            $profiles = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
                ? TABLE_ADMIN_PAGES_TO_PROFILES
                : (defined('DB_PREFIX') ? DB_PREFIX : '') . 'admin_pages_to_profiles';
            $rs = $db->Execute("SELECT page_key FROM " . $profiles
                . " WHERE profile_id = " . (int)$rs->fields['admin_profile']
                . " AND page_key = 'toolsZenxAdhesiveExpiry' LIMIT 1");
            $ok = !$rs->EOF;
        } catch (Throwable $e) {
        }
        return $ok;
    }

    /** v1.0.9: admin alert banner — expired / due-soon batches. Admin only. */
    private function alertBanner()
    {
        if (empty($_SESSION['admin_id'])) return;
        if (!$this->canAccess()) return;
        if (is_string($_GET['cmd'] ?? null) && $_GET['cmd'] === 'zenx_adhesive_expiry') return;
        if (defined('ZENX_EXPIRY_ALERT_BANNER') && !ZENX_EXPIRY_ALERT_BANNER) return;
        $bs = $this->bannerSettings();
        if (($bs['alert_banner_enabled'] ?? '1') !== '1') return; // banner off in Settings; batches unchanged
        global $db;
        try {
            $days = defined('ZENX_EXPIRY_ALERT_DAYS') ? max(1, (int)ZENX_EXPIRY_ALERT_DAYS)
                : max(1, min(365, (int)($bs['alert_days'] ?? 60)));
            $table = defined('TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES')
                ? TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES : DB_PREFIX . 'zenx_adhesive_expiry_batches';
            $snoozeClause = $this->snoozeHideClause();
            $r = $db->Execute("SELECT b.id, b.expiry_date, b.batch_qty, p.products_model, pd.products_name,"
                . " DATEDIFF(b.expiry_date, CURDATE()) AS days_left"
                . " FROM " . $table . " b"
                . " LEFT JOIN " . TABLE_PRODUCTS . " p ON p.products_id = b.products_id"
                . " LEFT JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd ON pd.products_id = b.products_id"
                . " AND pd.language_id = " . (int)($_SESSION['languages_id'] ?? 1)
                . " WHERE b.status = '" . zen_db_input($this->activeStatus($bs)) . "' AND b.expiry_date IS NOT NULL"
                . " AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL " . $days . " DAY)"
                . " AND NOT EXISTS (SELECT 1 FROM " . DB_PREFIX . "zenx_adhesive_expiry_products ep"
                . " WHERE ep.products_id = b.products_id AND ep.enabled = 0)"
                . $snoozeClause
                . " ORDER BY b.expiry_date ASC");
            $expired = 0; $due = 0; $soonest = null; $keys = [];
            while (!$r->EOF) {
                if ((int)$r->fields['days_left'] < 0) $expired++; else $due++;
                $keys[] = (int)$r->fields['id'];
                if ($soonest === null) $soonest = $r->fields;
                $r->MoveNext();
            }
            if ($expired === 0 && $due === 0) return;
            $url = zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY);
            $bg = $expired > 0 ? '#b42318' : '#b54708';
            $parts = [];
            if ($expired > 0) $parts[] = $expired . ' expired batch' . ($expired === 1 ? '' : 'es');
            if ($due > 0) $parts[] = $due . ' due within ' . $days . ' days';
            $label = trim((string)($soonest['products_model'] ?? '')) !== ''
                ? (string)$soonest['products_model']
                : (trim((string)($soonest['products_name'] ?? '')) !== ''
                    ? (string)$soonest['products_name']
                    : '(deleted product, batch #' . (int)$soonest['id'] . ')');
            $when = (int)$soonest['days_left'] < 0
                ? 'expired ' . date('M j, Y', strtotime((string)$soonest['expiry_date']))
                : 'expires ' . date('M j, Y', strtotime((string)$soonest['expiry_date']))
                  . ' (' . (int)$soonest['days_left'] . ' days)';
            echo '<div id="zenx-expiry-alert" role="alert" style="background:' . $bg
                . ';color:#fff;padding:10px 14px;border-radius:8px;font-weight:700;'
                . 'margin:10px 0;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap">'
                . '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="color:#fff;text-decoration:none">'
                . 'Expiry Tracker: ' . htmlspecialchars(implode(', ', $parts), ENT_QUOTES, 'UTF-8')
                . ' — soonest: ' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ' ' . $when
                . '</a>'
                . $this->snoozeControls('zenx-expiry-alert', $keys)
                . '<button type="button" title="Remind me next time" aria-label="Dismiss, remind me next time"'
                . ' onclick="document.getElementById(\'zenx-expiry-alert\').style.display=\'none\'"'
                . ' style="background:transparent;border:1px solid rgba(255,255,255,.7);color:#fff;'
                . 'border-radius:999px;padding:4px 10px;font-weight:700;cursor:pointer">'
                . '&times; Remind me next time</button></div>'
                . '<script>(function(){var b=document.getElementById("zenx-expiry-alert");'
                . 'var h=document.querySelector("h1");'
                . 'if(b&&h&&h.parentNode){h.parentNode.insertBefore(b,h);}else if(b&&document.body){document.body.insertBefore(b,document.body.firstChild);}})();</script>';
        } catch (Throwable $e) {
        }
    }

    public function updateNotifyAdminFooterEnd(&$callingClass, $notifier)
    {
        $this->alertBanner();
        if (!is_string($_GET['cmd'] ?? null) || $_GET['cmd'] !== 'product') {
            return;
        }
        if (!$this->canAccess()) return;
        $pidRaw = $_GET['pID'] ?? $_GET['products_id'] ?? 0;
        $pid = is_scalar($pidRaw) ? max(0, (int)$pidRaw) : 0;
        $cfg = [
            'statuses' => $this->batchStatuses(),
            'pid' => $pid,
            'endpoint' => defined('FILENAME_ZENX_ADHESIVE_EXPIRY')
                ? html_entity_decode(zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY), ENT_QUOTES, 'UTF-8')
                : 'index.php?cmd=zenx_adhesive_expiry',
            'token' => (string)($_SESSION['securityToken'] ?? ''),
        ];
        echo '<script>window.zenxExpiryCfg='
            . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
            . ';</script>' . "\n";
        echo <<<'JS'
<script>(function(){
  var cfg=window.zenxExpiryCfg||{};
  var form=document.querySelector('form[name="new_product"]');
  if(!form||document.getElementById('zenx-expiry-panel'))return;
  if(!form.querySelector('[name^="products_name"]'))return; // preview page
  var panel=document.createElement('div');
  panel.id='zenx-expiry-panel';panel.className='form-group zenx-expiry-panel';
  panel.innerHTML=
    '<style>'
    +'#zenx-expiry-panel{border:1px solid rgba(128,128,128,.45);border-radius:10px;padding:14px 16px;margin:14px 0}'
    +'#zenx-expiry-panel .zx-exp-head{display:flex;align-items:center;gap:12px;flex-wrap:wrap}'
    +'#zenx-expiry-panel .zx-exp-title{font-weight:700;font-size:16px}'
    +'#zenx-expiry-panel label.zx-exp-toggle{display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin:0}'
    +'#zenx-expiry-panel .zx-exp-switch{width:20px;height:20px;cursor:pointer}'
    +'#zenx-expiry-panel .zx-exp-body{margin-top:12px}'
    +'#zenx-expiry-panel .zx-exp-row{display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-bottom:8px}'
    +'#zenx-expiry-panel .zx-exp-field{display:flex;flex-direction:column;gap:3px}'
    +'#zenx-expiry-panel .zx-exp-field label{font-size:12px;font-weight:600;margin:0}'
    +'#zenx-expiry-panel .zx-exp-msg{font-weight:600;margin-top:8px}'
    +'#zenx-expiry-panel .zx-exp-err{color:#c0392b}'
    +'</style>'
    +'<div class="zx-exp-head"><span class="zx-exp-title">Expiry Tracker</span>'
    +'<label class="zx-exp-toggle"><input type="checkbox" form="zenx-expiry-no-form" class="zx-exp-switch" id="zenx-expiry-enabled">'
    +' Enable expiry tracker for this product</label></div>'
    +'<div class="zx-exp-hint">Off: no expiry tracking for this product. On: record use-by batches here — same records as Catalog &gt; zenX Expiry Tracker.</div>'
    +'<div class="zx-exp-body" id="zenx-expiry-body" style="display:none"></div>'
    +'<div class="zx-exp-msg" id="zenx-expiry-msg"></div>';
  var inv=document.getElementById('zenx-sec-inventory');
  if(inv){inv.appendChild(panel);}else{form.appendChild(panel);}
  var toggle=panel.querySelector('#zenx-expiry-enabled');
  var body=panel.querySelector('#zenx-expiry-body');
  var msg=panel.querySelector('#zenx-expiry-msg');
  if(!cfg.pid){
    toggle.disabled=true;
    msg.textContent='Save the product first, then expiry tracking can be enabled here.';
    return;
  }
  function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){
    return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
  function post(data){
    var fd=new FormData();
    fd.append('securityToken',cfg.token);
    fd.append('zenx_ae_ajax','1');
    fd.append('products_id',cfg.pid);
    Object.keys(data).forEach(function(k){fd.append(k,data[k]);});
    return fetch(cfg.endpoint,{method:'POST',body:fd,credentials:'same-origin'})
      .then(function(r){return r.json();});
  }
  function field(label,name,value,type,ph,attrs,rowId){
    var id='zx-exp-'+(rowId||0)+'-'+name;
    return '<div class="zx-exp-field"><label for="'+id+'">'+label+'</label>'
      +'<input form="zenx-expiry-no-form" id="'+id+'" class="form-control" type="'+(type||'text')+'" name="'+name+'" value="'
      +esc(value)+'" placeholder="'+esc(ph||'')+'"'+(attrs||'')+'></div>';
  }
  function rowHtml(b){
    var expiry=b?((b.expiry_label&&String(b.expiry_label)!=='')?String(b.expiry_label)
      :(b.expiry_date?String(b.expiry_date):'')):'';
    var statuses=(cfg.statuses&&cfg.statuses.length)?cfg.statuses.slice():['active','used','discarded'];
    var status=b?String(b.status):statuses[0];
    if(statuses.indexOf(status)===-1)statuses.push(status);
    var opts=statuses.map(function(s){
      var label=s.charAt(0).toUpperCase()+s.slice(1);
      if((cfg.statuses||[]).indexOf(s)===-1)label+=' (not in Batch statuses setting)';
      return '<option value="'+esc(s)+'"'+(status===s?' selected':'')+'>'
        +esc(label)+'</option>';}).join('');
    var rid=b?b.id:0;
    return '<div class="zx-exp-row" data-id="'+rid+'">'
      +field('Batch qty (whole number)','batch_qty',b?b.batch_qty:'','number','0',' min="0" max="2147483647" step="1"',rid)
      +field('Use-by (month or date)','expiry',expiry,'text','2026-07 or 2026-07-31','',rid)
      +field('Location','location',b?b.location:'','text','Stockroom / shelf',' maxlength="120"',rid)
      +field('Purchased on','purchased_date',b&&b.purchased_date?b.purchased_date:'','date','','',rid)
      +field('Received','received_date',b&&b.received_date?b.received_date:'','date','','',rid)
      +'<div class="zx-exp-field"><label for="zx-exp-'+rid+'-status">Status</label><select form="zenx-expiry-no-form" id="zx-exp-'+rid+'-status" class="form-control" name="status">'+opts+'</select></div>'
      +field('Note','note',b?b.note:'','text','',' maxlength="255"',rid)
      +'<button type="button" class="btn btn-primary zx-exp-save">'+(b?'Save batch':'Add batch')+'</button>'
      +(b?'<button type="button" class="btn btn-danger zx-exp-del">Delete</button>':'')
      +'</div>';
  }
  function render(state){
    toggle.checked=!!state.enabled;
    body.style.display=state.enabled?'':'none';
    if(!state.enabled){body.innerHTML='';return;}
    var html=(state.batches||[]).map(rowHtml).join('');
    if(!state.batches||!state.batches.length){
      html+='<p>No batches recorded yet for this product.</p>';
    }
    html+='<h4>Add a batch</h4>'+rowHtml(null);
    body.innerHTML=html;
    body.querySelectorAll('.zx-exp-row').forEach(function(row){
      row.addEventListener('keydown',function(ev){
        if(ev.key==='Enter'&&ev.target&&ev.target.tagName==='INPUT'){
          ev.preventDefault();
          row.querySelector('.zx-exp-save').click();
        }
      });
      row.querySelector('.zx-exp-save').addEventListener('click',function(){
        var data={zenx_ae_action:'save',id:row.getAttribute('data-id')};
        row.querySelectorAll('input,select').forEach(function(f){data[f.name]=f.value;});
        act(post(data),'Batch saved.');
      });
      var del=row.querySelector('.zx-exp-del');
      if(del)del.addEventListener('click',function(){
        if(!confirm('Delete this batch record?'))return;
        act(post({zenx_ae_action:'delete',id:row.getAttribute('data-id')}),'Batch deleted.');
      });
    });
  }
  function act(promise,okText){
    msg.className='zx-exp-msg';msg.textContent='Working...';
    promise.then(function(state){
      if(!state||!state.ok)throw new Error((state&&state.error)||'Request failed.');
      render(state);msg.textContent=okText;
    }).catch(function(e){
      msg.className='zx-exp-msg zx-exp-err';msg.textContent=e.message;
    });
  }
  toggle.addEventListener('change',function(){
    act(post({zenx_ae_action:'toggle',enabled:toggle.checked?'1':''}),
      toggle.checked?'Expiry tracker enabled for this product.'
                     :'Expiry tracker off for this product. Existing batches are kept but hidden from the tracker.');
  });
  act(post({zenx_ae_action:'product_state'}),'');
})();
</script>
JS;
        echo "\n";
    }


    /** Store settings for the banner (defaults when unset/unreadable). */
    private function bannerSettings() {
        $out = ['alert_banner_enabled' => '1', 'alert_snooze_days' => '5,10,15,20,25', 'alert_days' => '60',
            'batch_statuses' => 'active,used,discarded'];
        global $db;
        try {
            $r = $db->Execute("SELECT setting_key, setting_value FROM "
                . (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'zenx_adhesive_expiry_settings');
            while (!$r->EOF) {
                $out[(string)$r->fields['setting_key']] = (string)$r->fields['setting_value'];
                $r->MoveNext();
            }
        } catch (Throwable $e) {
        }
        return $out;
    }
    /** Batch statuses setting: comma list, first is the live status. */
    private function batchStatuses($bs = null) {
        if ($bs === null) $bs = $this->bannerSettings();
        $out = [];
        foreach (explode(',', (string)($bs['batch_statuses'] ?? '')) as $part) {
            $part = strtolower(trim($part));
            if ($part !== '' && preg_match('/^[a-z0-9_-]{1,20}$/', $part)
                && !in_array($part, ['expired', 'due_soon', 'archived', 'all'], true)
                && !in_array($part, $out, true)) $out[] = $part;
        }
        return $out !== [] ? $out : ['active', 'used', 'discarded'];
    }
    private function activeStatus($bs = null) {
        $statuses = $this->batchStatuses($bs);
        return $statuses[0];
    }
    /** Custom Remind-me-in day choices: positive whole days, max 365,
     *  de-duplicated, sorted, at most 10; invalid falls back to defaults. */
    private function snoozeDayChoices() {
        $s = $this->bannerSettings();
        $days = [];
        foreach (explode(',', (string)($s['alert_snooze_days'] ?? '')) as $part) {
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
    private function snoozeTable() { return (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'zenx_expiry_alert_snoozes'; }
    private function batchesTable() {
        return defined('TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES')
            ? TABLE_ZENX_ADHESIVE_EXPIRY_BATCHES
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'zenx_adhesive_expiry_batches';
    }
    /**
     * Snooze schema state, read-only: the table is created by the
     * installer, never on an admin page view. Returns
     * [tableExists, hasSnoozedExpiryDateColumn].
     */
    private function snoozeSchema() {
        static $state = null;
        if ($state !== null) return $state;
        $state = [false, false];
        global $db;
        try {
            $rs = $db->Execute("SELECT COLUMN_NAME FROM information_schema.COLUMNS"
                . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '"
                . zen_db_input($this->snoozeTable()) . "'");
            while (!$rs->EOF) {
                $state[0] = true;
                if ((string)$rs->fields['COLUMN_NAME'] === 'snoozed_expiry_date') $state[1] = true;
                $rs->MoveNext();
            }
        } catch (Throwable $e) {
        }
        return $state;
    }
    /**
     * SQL fragment hiding batches this admin snoozed. A snooze ends
     * ON its date (the alert returns that day, as documented), when
     * the batch's use-by date is corrected, and as soon as a batch
     * that was due soon when snoozed actually expires. A batch that
     * was already expired when snoozed stays snoozed for the period.
     */
    private function snoozeHideClause() {
        [$tableExists, $hasExpiryCol] = $this->snoozeSchema();
        if (!$tableExists) return '';
        $hide = "sn.admin_id = " . (int)($_SESSION['admin_id'] ?? 0)
            . " AND sn.alert_key = b.id AND sn.snooze_until > CURDATE()";
        if ($hasExpiryCol) {
            $hide .= " AND (sn.snoozed_expiry_date IS NULL"
                . " OR sn.snoozed_expiry_date <=> b.expiry_date)"
                . " AND (b.expiry_date >= CURDATE()"
                . " OR (sn.snoozed_expiry_date IS NOT NULL"
                . " AND sn.snoozed_expiry_date < DATE(sn.date_created)))";
        } else {
            $hide .= " AND b.expiry_date >= CURDATE()";
        }
        return " AND NOT EXISTS (SELECT 1 FROM " . $this->snoozeTable() . " sn WHERE " . $hide . ")";
    }
    private function handleSnooze() {
        if (!is_string($_POST['zenx_snooze_plugin'] ?? null)
            || $_POST['zenx_snooze_plugin'] !== 'expiry') return;
        header('Content-Type: application/json');
        $daysRaw = $_POST['zenx_snooze_days'] ?? 0;
        $days = is_scalar($daysRaw) ? (int)$daysRaw : 0;
        $token = is_string($_POST['securityToken'] ?? null) ? $_POST['securityToken'] : '';
        if (empty($_SESSION['admin_id']) || !$this->canAccess()
            || !in_array($days, $this->snoozeDayChoices(), true)
            || empty($_SESSION['securityToken']) || !hash_equals((string)$_SESSION['securityToken'], $token)) {
            echo json_encode(['ok'=>false]); exit;
        }
        global $db;
        try {
            [$tableExists, $hasExpiryCol] = $this->snoozeSchema();
            if (!$tableExists) { echo json_encode(['ok'=>false]); exit; }
            $keysRaw = is_string($_POST['zenx_snooze_keys'] ?? null) ? $_POST['zenx_snooze_keys'] : '';
            // Only plain whole numbers that fit the alert_key column;
            // anything else (huge, negative, text, empty) is ignored.
            $wanted = [];
            foreach (explode(',', $keysRaw) as $part) {
                $part = trim($part);
                if ($part === '' || !ctype_digit($part)) continue;
                $digits = ltrim($part, '0');
                if ($digits === '' || strlen($digits) > 10
                    || (float)$digits > 2147483647) continue;
                $wanted[(int)$digits] = (int)$digits;
            }
            // Store snoozes only for batches that actually exist, so a
            // made-up number can never reach the database as an error
            // or as a stray row. No cap on how many: the banner's own
            // button sends every batch it counts.
            $stored = 0;
            foreach (array_chunk(array_values($wanted), 500) as $chunk) {
                $rs = $db->Execute("SELECT id, expiry_date FROM " . $this->batchesTable()
                    . " WHERE id IN (" . implode(',', $chunk) . ")");
                while (!$rs->EOF) {
                    $expiry = $rs->fields['expiry_date'] ?? null;
                    $db->Execute("REPLACE INTO " . $this->snoozeTable()
                        . " (admin_id, alert_key, snooze_until, date_created"
                        . ($hasExpiryCol ? ", snoozed_expiry_date" : "") . ") VALUES ("
                        . (int)$_SESSION['admin_id'] . ", " . (int)$rs->fields['id']
                        . ", DATE_ADD(CURDATE(), INTERVAL " . $days . " DAY), NOW()"
                        . ($hasExpiryCol
                            ? ", " . ($expiry === null ? "NULL" : "'" . zen_db_input((string)$expiry) . "'")
                            : "")
                        . ")");
                    $stored++;
                    $rs->MoveNext();
                }
            }
            echo json_encode(['ok'=>true,'days'=>$days,'count'=>$stored]);
        } catch (Throwable $e) { echo json_encode(['ok'=>false]); }
        exit;
    }
    private function snoozeControls($bannerId, $keys) {
        $opts = '';
        foreach ($this->snoozeDayChoices() as $d) $opts .= '<option value="' . $d . '">' . $d . ' days</option>';
        $token = htmlspecialchars((string)($_SESSION['securityToken'] ?? ''), ENT_QUOTES, 'UTF-8');
        return '<span style="display:inline-flex;gap:6px;align-items:center;flex-wrap:wrap">'
            . '<label style="font-weight:700">Remind me in <select id="' . $bannerId . '-snooze-days" '
            . 'style="border-radius:999px;padding:4px 8px;font-weight:700">' . $opts . '</select></label>'
            . '<button type="button" title="Snooze this alert" aria-label="Snooze this alert" '
            . 'onclick="(function(){var b=document.getElementById(\'' . $bannerId . '\');'
            . 'var d=document.getElementById(\'' . $bannerId . '-snooze-days\').value;'
            . 'var fd=new FormData();fd.append(\'zenx_snooze_plugin\',\'expiry\');'
            . 'fd.append(\'zenx_snooze_days\',d);fd.append(\'zenx_snooze_keys\',\'' . implode(',', $keys) . '\');'
            . 'fd.append(\'securityToken\',\'' . $token . '\');'
            . 'fetch(window.location.href,{method:\'POST\',body:fd,credentials:\'same-origin\'})'
            . '.then(function(r){return r.json();}).then(function(j){if(j&&j.ok){b.style.display=\'none\';}});})()" '
            . 'style="background:transparent;border:1px solid rgba(255,255,255,.7);color:#fff;'
            . 'border-radius:999px;padding:4px 10px;font-weight:700;cursor:pointer">Snooze</button></span>';
    }
}
