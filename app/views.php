<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;
function link_to(string $page,string $label,array $params=[],string $class=''): string {return '<a class="'.h($class).'" href="'.h(route($page,$params)).'">'.h($label).'</a>';}
function begin_form(string $action,string $class='',bool $upload=false): void {echo '<form method="post" class="'.h($class).'"'.($upload?' enctype="multipart/form-data"':'').'><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="action" value="'.h($action).'">';}
function hidden(string $name,mixed $val): void {echo '<input type="hidden" name="'.h($name).'" value="'.h($val).'">';}
function end_form(string $label,string $class='primary'): void {echo '<button class="'.h($class).'" type="submit">'.h($label).'</button></form>';}
function input_field(string $name,string $label,mixed $value='',string $type='text',bool $required=false,string $extra=''): void {echo '<label class="field"><span>'.h($label).($required?' *':'').'</span><input type="'.h($type).'" name="'.h($name).'" value="'.h($value).'"'.($required?' required':'').' '.$extra.'></label>';}
function select_field(string $name,string $label,array $options,mixed $selected='',bool $required=false): void {echo '<label class="field"><span>'.h($label).($required?' *':'').'</span><select name="'.h($name).'"'.($required?' required':'').'>';foreach($options as $v=>$t)echo '<option value="'.h($v).'"'.((string)$v===(string)$selected?' selected':'').'>'.h($t).'</option>';echo '</select></label>';}
function check_field(string $name,string $label,bool $checked=false,string $value='yes',bool $required=false): void {echo '<label class="check"><input type="checkbox" name="'.h($name).'" value="'.h($value).'"'.($checked?' checked':'').($required?' required':'').'><span>'.h($label).'</span></label>';}
function text_area(string $name,string $label,bool $required=false): void {echo '<label class="field"><span>'.h($label).($required?' *':'').'</span><textarea name="'.h($name).'" maxlength="500" rows="3"'.($required?' required':'').'></textarea></label>';}
function badge_state(string $s): string {return '<span class="pill state-'.h($s).'">'.h(state_text($s)).'</span>';}
function start_page(string $title,?array $u=null,string $active=''): void {
 echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.h($title).' | RS8 MyRecords</title><link rel="stylesheet" href="/assets/style.css"><script defer src="/assets/app.js"></script></head><body>';
 if($u&&$u['type']==='staff'){
  echo '<div class="shell"><aside class="sidebar"><div class="brand"><span class="logo">RS8</span><div><strong>MyRecords</strong><small>HR Administration</small></div></div><nav>';
  $menu=['dashboard'=>'Dashboard','requests'=>'Records Requests'];
  if(in_array($u['role'],['admin','processor'],true))$menu['quarterly']='Quarterly Records';
  if($u['role']==='admin')$menu+=['employees'=>'Manage Employees','staff'=>'User Management','audit'=>'Audit Trail / Email Log','settings'=>'System Settings'];
  foreach($menu as $p=>$l)echo link_to($p,$l,[],$active===$p?'nav-active':'');
  echo '</nav><div class="account"><small>'.h($u['email']).'</small><strong>'.h(ucfirst($u['role'])).'</strong>';begin_form('logout');end_form('Sign out','secondary');echo '</div></aside><main class="main">';
 }else{
  echo '<header class="topbar"><a class="brand" href="/"><span class="logo">RS8</span><div><strong>RS8 MOTO CORP</strong><small>Employee Records Request Portal</small></div></a>';
  if($u){echo '<nav>'.link_to('new','New Request',[],$active==='new'?'nav-active':'').link_to('history','My Requests',[],$active==='history'?'nav-active':'').'</nav>';begin_form('logout');end_form('Sign out','secondary');}
  echo '</header><main class="employee-main">';
 }
 if(isset($_SESSION['flash'])){$f=$_SESSION['flash'];unset($_SESSION['flash']);echo '<div role="status" class="notice '.h($f['type']).'">'.h($f['message']).'</div>';}
}
function finish_page(?array $u=null): void {echo '<footer>RS8 MyRecords &middot; Confidential HR records &middot; v1.0.0</footer></main>'.($u&&$u['type']==='staff'?'</div>':'').'</body></html>';}
function heading(string $title,string $subtitle=''): void {echo '<div class="heading"><h1>'.h($title).'</h1>'.($subtitle!==''?'<p>'.h($subtitle).'</p>':'').'</div>';}
function empty_state(string $text): void {echo '<div class="empty">'.h($text).'</div>';}
function view_error(string $message,?array $u=null): void {start_page('Notice',$u);echo '<section class="card narrow">';heading('MyRecords notice',$message);echo link_to('home','Return to portal',[],'primary');echo '</section>';finish_page($u);}
function view_home(int $id=0): void {
 start_page('Sign in');
 echo '<div class="login-grid"><section class="hero"><div class="eyebrow">RS8 MOTO CORP &middot; HUMAN RESOURCES</div><h1>Your records.<br>Securely accessible.</h1><p>Request your own quarterly employee records and track the progress of your request. HR validates every release.</p><div class="hero-note">01 &nbsp; Sign in with your registered Google account<br>02 &nbsp; Select a quarter and requested information<br>03 &nbsp; Receive a confidential link after HR approval</div></section><section class="card login-card"><span class="logo big">RS8</span>';heading($id?'Open your employee records':'Welcome to MyRecords','Use the Google email address registered with HR.');
 echo '<a class="google" href="'.h(route('oauth_start',['mode'=>'employee']+($id?['id'=>$id]:[]))).'"><span class="google-mark">G</span> Continue with Google</a><p class="muted">Only authorized employee accounts may request and access records. If your email has changed, contact HR.</p><hr><a class="text-link" href="'.h(route('oauth_start',['mode'=>'staff'])).'">HR Administration sign-in &rarr;</a></section></div>';
 finish_page();
}
function view_new(array $u): void {
 start_page('New request',$u,'new');heading('Request your records','Choose the reporting period and the information you need.');
 $periods=all('SELECT * FROM periods WHERE is_open=1 ORDER BY report_year DESC,quarter DESC');
 echo '<section class="card narrow"><div class="identity"><span class="checkmark">✓</span><div><strong>Registered Google account matched</strong><small>'.h($u['email']).'</small></div></div><div class="readonly-grid"><div><small>FULL NAME</small><strong>'.h($u['full_name']).'</strong></div><div><small>DEPARTMENT / BUSINESS UNIT</small><strong>'.h($u['department']).'</strong></div></div>';
 if(!$periods){empty_state('No reporting periods are currently open. Contact HR.');echo '</section>';finish_page($u);return;}
 $years=[];foreach($periods as $p)$years[$p['report_year']]=(string)$p['report_year'];
 begin_form('submit','stack');
 echo '<div class="two-col">';select_field('year','Reporting year',$years,$periods[0]['report_year'],true);select_field('quarter','Reporting quarter',[1=>'Q1 - Jan to Mar',2=>'Q2 - Apr to Jun',3=>'Q3 - Jul to Sep',4=>'Q4 - Oct to Dec'],$periods[0]['quarter'],true);echo '</div><p class="muted">Available: '.h(implode(', ',array_map('period_text',$periods))).'</p><hr><h2>Information requested</h2><label class="check select-all"><input type="checkbox" id="select-all"><span>Select all records</span></label><div class="records-list">';
 foreach(labels() as $k=>$label)check_field('records[]',$label,false,$k);
 echo '</div><hr><div class="privacy"><strong>Data privacy and confidentiality</strong><p>Your identity, selected records and request history will be processed by authorized HR staff for verification and release. Only requested records are shared with your registered account. HR retains an audit trail. Contact HR for corrections or privacy concerns.</p></div>';
 check_field('consent','I confirm that I am requesting my own records and acknowledge the privacy and confidentiality notice.',false,'yes',true);end_form('Submit records request');echo '</section>';finish_page($u);
}
function view_history(array $u): void {
 start_page('My requests',$u,'history');heading('My requests','Track the status of your requests. Records are visible only after HR release.');
 $rows=all('SELECT id,report_year,quarter,requested,status,remarks,created_at,sent_at FROM requests WHERE employee_id=? ORDER BY id DESC',[$u['id']]);
 if(!$rows)empty_state('No requests yet. Create your first records request.');
 foreach($rows as $r){
 echo '<section class="card request-item"><div class="between"><div><strong>'.h(reference($r)).'</strong><p class="muted">'.h(period_text($r)).' &middot; '.h($r['created_at']).'</p></div>'.badge_state($r['status']).'</div><p>'.h(implode(', ',array_map(fn($k)=>labels()[$k],decoded($r['requested'])))).'</p>';
 if($r['status']==='completed')echo link_to('release','View released records',['id'=>$r['id']],'primary');
 if(in_array($r['status'],['rejected','cancelled'],true)&&$r['remarks'])echo '<p class="muted">'.h($r['remarks']).'</p>';
 if($r['status']==='pending'){echo '<details><summary>Cancel request</summary>';begin_form('cancel','stack');hidden('id',$r['id']);text_area('reason','Cancellation reason',true);end_form('Cancel request','secondary');echo '</details>';}
 echo '</section>';
 }finish_page($u);
}
function view_release(array $u,int $id): void {
 $r=one("SELECT * FROM requests WHERE id=? AND employee_id=? AND status='completed'",[$id,$u['id']]);if(!$r){http_response_code(404);fail('This record is not available to your account.');}
 // Re-check current access under employee lock before rendering a confidential snapshot.
 transactional(function()use($u,$id){$e=one('SELECT * FROM employees WHERE id=? FOR UPDATE',[$u['id']]);if(!$e||!active_employee($e)||(int)$e['access_version']!==(int)$u['access_version']||$e['email']!==$u['email'])fail('Your account has changed. Sign in again.');audit('records_viewed',(int)$u['id'],$id);});
 start_page('Released records',$u,'history');echo '<section class="card report"><div class="between"><div class="brand"><span class="logo">RS8</span><div><strong>RS8 MOTO CORP</strong><small>HUMAN RESOURCES DEPARTMENT</small></div></div><span class="pill state-completed">HR VERIFIED</span></div><hr>';heading('Employee Records Report',reference($r).' | '.period_text($r));
 echo '<dl><dt>Employee</dt><dd>'.h($u['full_name']).'</dd><dt>Department / BU</dt><dd>'.h($u['department']).'</dd><dt>Released</dt><dd>'.h($r['sent_at']).'</dd></dl><table><thead><tr><th>Requested information</th><th>Verified record</th></tr></thead><tbody>';
 $vals=decoded($r['snapshot']);foreach(decoded($r['requested']) as $k)echo '<tr><td>'.h(labels()[$k]).'</td><td><strong>'.h(format_value($k,$vals[$k])).'</strong></td></tr>';
 echo '</tbody></table><p class="muted">Confidential. For the employee’s personal reference only. Contact HR for any correction or clarification.</p><button class="secondary no-print" type="button" id="print-report">Print / Save as PDF</button></section>';finish_page($u);
}
function view_dashboard(array $u): void {
 start_page('HR dashboard',$u,'dashboard');heading('HR Dashboard','Monitor requests and confidential records release.');
 $counts=[];foreach(all('SELECT status,COUNT(*) AS n FROM requests GROUP BY status') as $r)$counts[$r['status']]=(int)$r['n'];
 $cards=['pending'=>'Pending','processing'=>'Processing','for_approval'=>'For approval','email_failed'=>'Email failed','completed'=>'Completed'];
 echo '<div class="stats">';foreach($cards as $k=>$l)echo '<a class="stat" href="'.h(route('requests',['status'=>$k])).'"><span>'.h($l).'</span><strong>'.($counts[$k]??0).'</strong></a>';echo '</div><section class="card"><div class="between"><h2>Recent requests</h2>'.link_to('requests','View all',[],'text-link').'</div>';
 request_table(all('SELECT r.*,e.full_name,e.department FROM requests r JOIN employees e ON e.id=r.employee_id ORDER BY r.id DESC LIMIT 12'));echo '</section>';finish_page($u);
}
function request_table(array $rows): void {
 if(!$rows){empty_state('No requests found.');return;}
 echo '<div class="table-wrap"><table><thead><tr><th>Reference / employee</th><th>Period</th><th>Status</th><th>Submitted</th><th>Action</th></tr></thead><tbody>';
 foreach($rows as $r)echo '<tr><td><strong>'.h(reference($r)).'</strong><small>'.h($r['full_name']).' &middot; '.h($r['department']).'</small></td><td>'.h(period_text($r)).'</td><td>'.badge_state($r['status']).'</td><td>'.h($r['created_at']).'</td><td>'.link_to('request','Open',['id'=>$r['id']],'secondary').'</td></tr>';
 echo '</tbody></table></div>';
}
function get_text(string $k,int $max=100): string {$v=$_GET[$k]??'';return is_string($v)?substr(trim($v),0,$max):'';}
function pagination(string $page,int $offset,int $size,array $params,bool $more): void {
 echo '<div class="pagination">';if($offset>0)echo link_to($page,'Previous',$params+['offset'=>max(0,$offset-$size)],'secondary');if($more)echo link_to($page,'Next',$params+['offset'=>$offset+$size],'secondary');echo '</div>';
}
function get_offset(): int {return max(0,min(1000000,(int)get_text('offset',10)));}
function view_requests(array $u): void {
 start_page('Records requests',$u,'requests');heading('Records Requests','Search, review, verify and release employee requests.');
 $s=get_text('s');$status=get_text('status');$year=get_text('year',4);$quarter=get_text('quarter',1);$dept=get_text('dept');$offset=get_offset();$size=50;
 $states=[''=>'All statuses','pending'=>'Pending','processing'=>'Processing','for_approval'=>'For Approval','email_failed'=>'Email Failed','completed'=>'Completed','rejected'=>'Rejected','cancelled'=>'Cancelled'];
 $where=[];$args=[];if($s!==''){$where[]="(e.full_name LIKE ? OR e.email LIKE ? OR CONCAT('MR-',r.report_year,'-',LPAD(r.id,6,'0')) LIKE ?)";$args=[...$args,"%$s%","%$s%","%$s%"];}
 if($status!==''&&isset($states[$status])){$where[]='r.status=?';$args[]=$status;}
 if(preg_match('/^20\d{2}$/',$year)){$where[]='r.report_year=?';$args[]=$year;}
 if(in_array($quarter,['1','2','3','4'],true)){$where[]='r.quarter=?';$args[]=$quarter;}
 if($dept!==''){$where[]='e.department=?';$args[]=$dept;}
 $departments=[''=>'All departments'];foreach(all('SELECT DISTINCT department FROM employees ORDER BY department') as $d)$departments[$d['department']]=$d['department'];
 echo '<section class="card"><form method="get" class="filters">';hidden('page','requests');input_field('s','Search',$s);select_field('status','Status',$states,$status);input_field('year','Year',$year,'number',false,'min="2000" max="2099"');select_field('quarter','Quarter',[''=>'All',1=>'Q1',2=>'Q2',3=>'Q3',4=>'Q4'],$quarter);select_field('dept','Department',$departments,$dept);echo '<button class="secondary">Filter</button></form>';
 $rows=all('SELECT r.*,e.full_name,e.department FROM requests r JOIN employees e ON e.id=r.employee_id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY r.id DESC LIMIT '.($size+1).' OFFSET '.$offset,$args);
 request_table(array_slice($rows,0,$size));pagination('requests',$offset,$size,['s'=>$s,'status'=>$status,'year'=>$year,'quarter'=>$quarter,'dept'=>$dept],count($rows)>$size);echo '</section>';finish_page($u);
}
function value_fields(array $keys,array $vals,bool $required): void {
 foreach($keys as $k){$whole=in_array($k,['minor','serious','tardiness'],true);$max=in_array($k,['performance','incentives'],true)?'100':'999999999';input_field('values['.$k.']',labels()[$k],$vals[$k]??'','number',$required,'min="0" max="'.$max.'" step="'.($whole?'1':'0.0001').'"');}
}
function view_request(array $u,int $id): void {
 $r=one('SELECT r.*,e.full_name,e.department,e.company,e.email,e.enabled,e.employment_status,e.access_version FROM requests r JOIN employees e ON e.id=r.employee_id WHERE r.id=?',[$id]);if(!$r)fail('Request not found.');
 $keys=decoded($r['requested']);$vals=decoded($r['snapshot']);$source=one('SELECT record_values FROM quarterly_records WHERE employee_id=? AND report_year=? AND quarter=?',[$r['employee_id'],$r['report_year'],$r['quarter']]);
 start_page('Request '.$id,$u,'requests');echo link_to('requests','← Back to requests',[],'text-link');heading(reference($r),period_text($r).' | '.$r['full_name']);echo '<div class="detail-grid"><section class="card"><div class="between"><h2>Request information</h2>'.badge_state($r['status']).'</div><dl><dt>Employee</dt><dd>'.h($r['full_name']).'</dd><dt>Company / department</dt><dd>'.h($r['company'].' / '.$r['department']).'</dd><dt>Submitted email</dt><dd>'.h($r['submitted_email']).'</dd><dt>Current registered email</dt><dd>'.h($r['email']??'Not registered').'</dd><dt>Submitted</dt><dd>'.h($r['created_at']).'</dd><dt>Requested records</dt><dd>'.h(implode(', ',array_map(fn($k)=>labels()[$k],$keys))).'</dd></dl>';
 if($r['submitted_email']!==$r['email'])echo '<div class="notice error">Registered email changed. Confirm the employee identity before verification. The original email will not be used.</div>';
 if($r['remarks'])echo '<div class="notice">'.h($r['remarks']).'</div>';
 echo '</section><section class="card"><h2>Processing and approval</h2>';
 $process=in_array($u['role'],['admin','processor'],true);$approve=in_array($u['role'],['admin','approver'],true);
 if(in_array($r['status'],['pending','processing'],true)&&$process){
 if($r['status']==='pending'){begin_form('start');hidden('id',$id);end_form('Start processing','secondary');}
 echo '<p class="muted">Review the masterlist and enter the exact requested values. Existing quarterly values are prefilled when available.</p>';begin_form('verify','stack');hidden('id',$id);echo '<div class="two-col">';value_fields($keys,$source?decoded($source['record_values']):[],true);echo '</div>';check_field('verified','I verified employee identity, current registered email and the accuracy of all requested records.',false,'yes',true);end_form('Verify & submit for approval');
 }elseif($vals){
 echo '<div class="table-wrap"><table><thead><tr><th>Requested record</th><th>Verified value</th></tr></thead><tbody>';foreach($keys as $k)echo '<tr><td>'.h(labels()[$k]).'</td><td><strong>'.h(format_value($k,$vals[$k]??'')).'</strong></td></tr>';echo '</tbody></table></div>';
 if($approve&&in_array($r['status'],['for_approval','email_failed'],true)){echo '<div class="notice">Release recipient: <strong>'.h($r['email']).'</strong><br>Email contains a secure link only. Records require matching Google sign-in.</div>';begin_form('send','stack');hidden('id',$id);check_field('approved','I approve this exact record snapshot for confidential release to the current registered email.',false,'yes',true);end_form($r['status']==='email_failed'?'Retry email release':'Approve & send email');}
 if($r['status']==='completed')echo '<p class="muted">Mail server acceptance: '.h($r['sent_at']).'. Final mailbox delivery is not guaranteed.</p>';
 }else empty_state('Waiting for the appropriate HR role to process this request.');
 echo '</section></div>';
 if(in_array($r['status'],['pending','processing','for_approval','email_failed'],true)){echo '<section class="card"><h2>Other actions</h2><div class="action-grid">';
 if($approve&&in_array($r['status'],['for_approval','email_failed'],true)){begin_form('return','stack');hidden('id',$id);text_area('reason','Reason for returning to processing',true);end_form('Return for correction','secondary');}
 begin_form('reject','stack');hidden('id',$id);text_area('reason','Rejection reason (visible to employee)',true);end_form('Reject request','danger');
 begin_form('cancel','stack');hidden('id',$id);text_area('reason','Cancellation reason (visible to employee)',true);end_form('Cancel request','secondary');echo '</div></section>';}
 echo '<section class="card"><h2>Request activity</h2>';audit_table(all('SELECT * FROM audit_log WHERE request_id=? ORDER BY id DESC LIMIT 50',[$id]));echo '</section>';finish_page($u);
}
function view_employees(array $u): void {
 start_page('Manage employees',$u,'employees');heading('Manage Employees','Register employee emails and control portal access.');
 $s=get_text('s');$status=get_text('status');$offset=get_offset();$size=50;$args=[];$where=[];
 if($s!==''){$where[]='(full_name LIKE ? OR email LIKE ? OR department LIKE ? OR company LIKE ? OR location LIKE ?)';$args=["%$s%","%$s%","%$s%","%$s%","%$s%"];}
 $statuses=[''=>'All','Active'=>'Active','Resigned'=>'Resigned','Terminated'=>'Terminated','Archived'=>'Archived','no_email'=>'No email','disabled'=>'Access disabled'];
 if(in_array($status,['Active','Resigned','Terminated','Archived'],true)){$where[]='employment_status=?';$args[]=$status;}elseif($status==='no_email')$where[]='email IS NULL';elseif($status==='disabled')$where[]='enabled=0';
 $count=one('SELECT COUNT(*) AS total, COUNT(email) AS registered FROM employees');
 echo '<div class="stats"><div class="stat"><span>Total employees</span><strong>'.h($count['total']).'</strong></div><div class="stat"><span>Email registered</span><strong>'.h($count['registered']).'</strong></div><div class="stat"><span>No email</span><strong>'.((int)$count['total']-(int)$count['registered']).'</strong></div></div>';
 echo '<section class="card"><div class="between"><h2>Employee masterlist</h2>'.link_to('employee','+ Add employee',[],'primary').'</div><form method="get" class="filters">';hidden('page','employees');input_field('s','Search name, email or department',$s);select_field('status','Filter',$statuses,$status);echo '<button class="secondary">Search</button></form>';
 $rows=all('SELECT * FROM employees'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY full_name,id LIMIT '.($size+1).' OFFSET '.$offset,$args);
 if(!$rows)empty_state('No matching employees. Add an employee or import a CSV.');
 else{echo '<div class="table-wrap"><table><thead><tr><th>Employee</th><th>Registered Google email</th><th>Employment</th><th>Portal access</th><th>Action</th></tr></thead><tbody>';foreach(array_slice($rows,0,$size) as $e)echo '<tr><td><strong>'.h($e['full_name']).'</strong><small>'.h($e['company'].' / '.$e['department']).'</small></td><td>'.h($e['email']??'Not registered').'</td><td>'.h($e['employment_status']).'</td><td>'.(active_employee($e)?'<span class="pill state-completed">Enabled</span>':'<span class="pill">Unavailable</span>').'</td><td>'.link_to('employee','Edit',['id'=>$e['id']],'secondary').'</td></tr>';echo '</tbody></table></div>';}
 pagination('employees',$offset,$size,['s'=>$s,'status'=>$status],count($rows)>$size);echo '</section><section class="card"><h2>Import / export</h2><p class="muted">CSV import adds new employees only; duplicate registered emails roll back the entire import. Use the exact headers in the template.</p><a class="text-link" href="/assets/employee-template.csv" download>Download blank import template</a>';begin_form('employee_import','filters',true);echo '<label class="field"><span>Employee CSV</span><input type="file" name="csv" accept=".csv,text/csv" required></label>';end_form('Import employees','secondary');begin_form('employee_export');end_form('Export employee masterlist','secondary');echo '</section>';finish_page($u);
}
function view_employee(array $u,int $id): void {
 $e=$id?one('SELECT * FROM employees WHERE id=?',[$id]):['full_name'=>'','company'=>'RS8 Moto Corp','department'=>'','position'=>'','location'=>'','email'=>'','employment_status'=>'Active','enabled'=>1];
 if(!$e)fail('Employee not found.');
 start_page($id?'Edit employee':'Add employee',$u,'employees');echo link_to('employees','← Back to employees',[],'text-link');heading($id?'Edit employee':'Add employee',$id?$e['full_name']:'Register an authorized employee account.');
 echo '<section class="card narrow">';begin_form('employee_save','stack');hidden('id',$id?:'');echo '<div class="two-col">';
 input_field('full_name','Full name',$e['full_name'],'text',true,'maxlength="180"');input_field('company','Company',$e['company'],'text',true,'maxlength="120"');input_field('department','Department / Business Unit',$e['department'],'text',true,'maxlength="120"');input_field('position','Position',$e['position'],'text',false,'maxlength="120"');input_field('location','Location',$e['location'],'text',false,'maxlength="120"');input_field('email','Registered Google email',$e['email'],'email',false,'maxlength="254"');select_field('employment_status','Employment status',array_combine(['Active','Resigned','Terminated','Archived'],['Active','Resigned','Terminated','Archived']),$e['employment_status'],true);echo '</div>';
 check_field('enabled','Enable employee portal access',(bool)$e['enabled']);
 if($id){echo '<div class="notice">Changing the registered email or access will invalidate old sessions and return pending requests to processing. Existing completed history is retained. Verify identity before saving.</div>';text_area('reason','Reason (required for email or access changes)');}
 end_form('Save employee');echo '</section>';
 if($id){echo '<section class="card"><h2>Employee request history</h2>';request_table(all('SELECT r.*,e.full_name,e.department FROM requests r JOIN employees e ON e.id=r.employee_id WHERE r.employee_id=? ORDER BY r.id DESC LIMIT 100',[$id]));echo '</section><section class="card"><h2>Account change history</h2>';audit_table(all("SELECT * FROM audit_log WHERE employee_id=? AND event IN ('employee_email_changed','employee_access_changed','employee_created','employee_imported') ORDER BY id DESC LIMIT 100",[$id]));echo '</section>';}
 finish_page($u);
}
function view_quarterly(array $u): void {
 start_page('Quarterly records',$u,'quarterly');heading('Quarterly Records','Manually encode source data by employee and reporting period. Monday.com integration is reserved for a later phase.');
 $employees=[''=>'Select employee'];foreach(all('SELECT id,full_name,department FROM employees ORDER BY full_name') as $e)$employees[$e['id']]=$e['full_name'].' - '.$e['department'];
 $id=get_text('employee_id',16);$year=get_text('year',4)?:'2026';$quarter=get_text('quarter',1)?:'3';
 echo '<section class="card"><form method="get" class="filters">';hidden('page','quarterly');select_field('employee_id','Employee',$employees,$id,true);input_field('year','Year',$year,'number',true,'min="2000" max="2099"');select_field('quarter','Quarter',[1=>'Q1',2=>'Q2',3=>'Q3',4=>'Q4'],$quarter,true);echo '<button class="secondary">Load records</button></form></section>';
 if($id!==''&&isset($employees[$id])&&preg_match('/^20\d{2}$/',$year)&&in_array($quarter,['1','2','3','4'],true)){
 $r=one('SELECT record_values,updated_at FROM quarterly_records WHERE employee_id=? AND report_year=? AND quarter=?',[$id,$year,$quarter]);
 echo '<section class="card narrow"><h2>'.h($employees[$id]).' &middot; Q'.h($quarter).' '.h($year).'</h2><p class="muted">Use numbers only. Leave unavailable records blank; they cannot be released until verified. Saving replaces this period’s source values.</p>';begin_form('quarterly_save','stack');hidden('employee_id',$id);hidden('year',$year);hidden('quarter',$quarter);echo '<div class="two-col">';value_fields(array_keys(labels()),$r?decoded($r['record_values']):[],false);echo '</div>';end_form('Save quarterly records');echo '</section>';
 }finish_page($u);
}
function view_settings(array $u): void {
 start_page('Settings',$u,'settings');heading('System Settings','Control available reporting periods. Open a quarter when HR is ready to process requests.');
 echo '<section class="card"><h2>Reporting periods</h2><div class="table-wrap"><table><thead><tr><th>Period</th><th>Employee requests</th></tr></thead><tbody>';foreach(all('SELECT * FROM periods ORDER BY report_year DESC,quarter DESC') as $p)echo '<tr><td>'.h(period_text($p)).'</td><td>'.($p['is_open']?'Open':'Closed').'</td></tr>';echo '</tbody></table></div></section><section class="card narrow"><h2>Add or update period</h2>';begin_form('period_save','stack');echo '<div class="two-col">';input_field('year','Year',date('Y'),'number',true,'min="2000" max="2099"');select_field('quarter','Quarter',[1=>'Q1',2=>'Q2',3=>'Q3',4=>'Q4'],4,true);echo '</div>';check_field('is_open','Allow employee requests');end_form('Save period');echo '</section><section class="card"><h2>Integrations</h2><p>Google OAuth and SMTP are configured in the private server configuration file. Monday.com integration is planned for phase 2.</p></section>';finish_page($u);
}
function view_staff(array $u): void {
 start_page('User management',$u,'staff');heading('User Management','Grant HR staff least-privilege access. Admin can manage the whole portal; processor verifies; approver authorizes releases.');
 echo '<section class="card"><h2>HR accounts</h2><div class="table-wrap"><table><thead><tr><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead><tbody>';foreach(all('SELECT id,email,role,enabled FROM staff ORDER BY id') as $s)echo '<tr><td>'.h($s['email']).'</td><td>'.h(ucfirst($s['role'])).'</td><td>'.($s['enabled']?'Enabled':'Disabled').'</td><td>'.((int)$s['id']===(int)$u['id']?'Current account':link_to('staff','Edit',['id'=>$s['id']],'secondary')).'</td></tr>';echo '</tbody></table></div></section>';
 $id=get_text('id',16);$edit=$id!==''?one('SELECT id,email,role,enabled FROM staff WHERE id=?',[ident($id)]):null;
 if($edit&&(int)$edit['id']===(int)$u['id'])$edit=null;
 echo '<section class="card narrow"><h2>'.($edit?'Edit HR account':'Add HR account').'</h2>';begin_form('staff_save','stack');hidden('id',$edit['id']??'');input_field('email','Google email',$edit['email']??'','email',true);select_field('role','Role',['admin'=>'Admin','processor'=>'HR Processor','approver'=>'HR Approver'],$edit['role']??'processor',true);check_field('enabled','Enable access',(bool)($edit['enabled']??true));end_form('Save HR account');echo '</section>';finish_page($u);
}
function audit_table(array $rows): void {
 if(!$rows){empty_state('No activity recorded.');return;}
 echo '<div class="table-wrap"><table><thead><tr><th>Date / time</th><th>Event</th><th>Actor</th><th>Reference</th><th>Details</th></tr></thead><tbody>';foreach($rows as $a){
 echo '<tr><td>'.h($a['created_at']).'</td><td>'.h(str_replace('_',' ',$a['event'])).'</td><td>'.h($a['actor_type'].' '.($a['actor_id']??'')).'</td><td>'.h($a['request_id']?'Request #'.$a['request_id']:($a['employee_id']?'Employee #'.$a['employee_id']:'—')).'</td><td class="audit-details">'.h($a['details']).'</td></tr>';
 }echo '</tbody></table></div>';
}
function view_audit(array $u): void {
 start_page('Audit trail',$u,'audit');heading('Audit Trail / Email Log','Review recorded activity and mail acceptance or failure.');
 $event=get_text('event',60);$offset=get_offset();$size=50;
 echo '<section class="card"><form method="get" class="filters">';hidden('page','audit');select_field('event','Activity',[''=>'All activities','email_accepted'=>'Email accepted','email_failed'=>'Email failed','release_approved'=>'Release approved','employee_email_changed'=>'Email changed','employee_access_changed'=>'Access changed','request_submitted'=>'Request submitted','records_verified'=>'Records verified','records_viewed'=>'Records viewed'],$event);echo '<button class="secondary">Filter</button></form>';
 $rows=all('SELECT * FROM audit_log'.($event!==''?' WHERE event=?':'').' ORDER BY id DESC LIMIT '.($size+1).' OFFSET '.$offset,$event!==''?[$event]:[]);audit_table(array_slice($rows,0,$size));pagination('audit',$offset,$size,['event'=>$event],count($rows)>$size);echo '</section>';finish_page($u);
}
