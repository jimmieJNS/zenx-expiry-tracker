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
        $this->attach($this, ['NOTIFY_ADMIN_FOOTER_END']);
    }

    public function updateNotifyAdminFooterEnd(&$callingClass, $notifier)
    {
        if (($_GET['cmd'] ?? '') !== 'product') {
            return;
        }
        $pid = max(0, (int)($_GET['pID'] ?? $_GET['products_id'] ?? 0));
        $cfg = [
            'pid' => $pid,
            'endpoint' => defined('FILENAME_ZENX_ADHESIVE_EXPIRY')
                ? html_entity_decode(zen_href_link(FILENAME_ZENX_ADHESIVE_EXPIRY), ENT_QUOTES, 'UTF-8')
                : 'index.php?cmd=zenx_adhesive_expiry',
            'token' => (string)($_SESSION['securityToken'] ?? ''),
        ];
        echo '<script>window.zenxExpiryCfg=' . json_encode($cfg) . ';</script>' . "\n";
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
    +'<label class="zx-exp-toggle"><input type="checkbox" class="zx-exp-switch" id="zenx-expiry-enabled">'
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
  function field(label,name,value,type,ph){
    return '<div class="zx-exp-field"><label>'+label+'</label>'
      +'<input class="form-control" type="'+(type||'text')+'" name="'+name+'" value="'
      +esc(value)+'" placeholder="'+esc(ph||'')+'"></div>';
  }
  function rowHtml(b){
    var expiry=b&&b.expiry_date?String(b.expiry_date).slice(0,7):'';
    var status=b?b.status:'active';
    var opts=['active','used','discarded'].map(function(s){
      return '<option value="'+s+'"'+(status===s?' selected':'')+'>'
        +s.charAt(0).toUpperCase()+s.slice(1)+'</option>';}).join('');
    return '<div class="zx-exp-row" data-id="'+(b?b.id:0)+'">'
      +field('Batch qty','batch_qty',b?b.batch_qty:'','number','0')
      +field('Use-by (month or date)','expiry',expiry,'text','2026-07 or 2026-07-31')
      +field('Location','location',b?b.location:'','text','Stockroom / shelf')
      +field('Received','received_date',b&&b.received_date?b.received_date:'','date','')
      +'<div class="zx-exp-field"><label>Status</label><select class="form-control" name="status">'+opts+'</select></div>'
      +field('Note','note',b?b.note:'','text','')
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
}
