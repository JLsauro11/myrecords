<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;
require_once __DIR__.'/ui.php';
function link_to(string $page,string $label,array $params=[],string $class=''): string {return '<a class="'.h($class).'" href="'.h(route($page,$params)).'">'.h($label).'</a>';}
function begin_form(string $action,string $class='',bool $upload=false): void {echo '<form method="post" class="'.h($class).'"'.($upload?' enctype="multipart/form-data"':'').'><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="action" value="'.h($action).'">';}
function hidden(string $name,mixed $val): void {echo '<input type="hidden" name="'.h($name).'" value="'.h($val).'">';}
function end_form(string $label,string $class='primary'): void {echo '<button class="'.h($class).'" type="submit">'.h($label).'</button></form>';}
function release_credit_notice(): void {
 echo '<div class="release-credit" data-credit-blocked="yes"><div class="release-credit-status" role="status" aria-live="polite"><strong>Checking email credits...</strong><span></span></div><button class="secondary credit-refresh" type="button">Refresh credits</button></div>';
}
function input_field(string $name,string $label,mixed $value='',string $type='text',bool $required=false,string $extra=''): void {echo '<label class="field"><span>'.h($label).($required?' *':'').'</span><input type="'.h($type).'" name="'.h($name).'" value="'.h($value).'"'.($required?' required':'').' '.$extra.'></label>';}
function select_field(string $name,string $label,array $options,mixed $selected='',bool $required=false): void {echo '<label class="field"><span>'.h($label).($required?' *':'').'</span><select name="'.h($name).'"'.($required?' required':'').'>';foreach($options as $v=>$t)echo '<option value="'.h($v).'"'.((string)$v===(string)$selected?' selected':'').'>'.h($t).'</option>';echo '</select></label>';}
function searchable_select(string $name,string $label,array $options,mixed $selected='',bool $required=false): void {
 echo '<div class="field searchable-field"><label>'.h($label).($required?' *':'').'<select data-searchable name="'.h($name).'"'.($required?' required':'').'>';
 foreach($options as $val=>$text)echo '<option value="'.h($val).'"'.((string)$val===(string)$selected?' selected':'').'>'.h($text).'</option>';
 echo '</select></label></div>';
}
function workspace_tabs(string $page,array $tabs,string $active,array $params=[]): void {
 echo '<nav class="workspace-tabs" aria-label="Workspace sections">';
 foreach($tabs as $key=>$label)echo '<a href="'.h(route($page,$params+['tab'=>$key])).'"'.($active===$key?' class="selected" aria-current="page"':'').'>'.h($label).'</a>';
 echo '</nav>';
}
function workspace_tab(array $allowed,string $default): string {
 $tab=get_text('tab',20);return in_array($tab,$allowed,true)?$tab:$default;
}
function check_field(string $name,string $label,bool $checked=false,string $value='yes',bool $required=false): void {echo '<label class="check"><input type="checkbox" name="'.h($name).'" value="'.h($value).'"'.($checked?' checked':'').($required?' required':'').'><span>'.h($label).'</span></label>';}
function text_area(string $name,string $label,bool $required=false): void {echo '<label class="field"><span>'.h($label).($required?' *':'').'</span><textarea name="'.h($name).'" maxlength="500" rows="3"'.($required?' required':'').'></textarea></label>';}
function badge_state(string $s): string {return '<span class="pill state-'.h($s).'">'.h(state_text($s)).'</span>';}
function start_page(string $title,?array $u=null,string $active=''): void {
 $staff=$u&&$u['type']==='staff';
 echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#ffffff"><title>'.h($title).' | RS8 MyRecords</title><link rel="icon" type="image/svg+xml" href="/assets/favicon.svg?v=2.4.0"><link rel="stylesheet" href="/assets/style.css?v=2.4.0">'.(!$staff?'<link rel="stylesheet" href="/assets/portal.css?v=2.4.0">':'<link rel="stylesheet" href="/assets/staff-mobile.css?v=2.4.0">').'<script defer src="/assets/app.js?v=2.4.0"></script>'.($staff?'<script defer src="/assets/hr-notifications.js?v=2.4.0"></script>':'').'</head><body class="'.($staff?'staff-app':'employee-app').'"><a class="skip-link" href="#main-content">Skip to content</a>';
 if($staff){
  $menu=['Workspace'=>['dashboard'=>'Overview','requests'=>'Records requests'],'People & records'=>[],'Administration'=>[]];
  if(in_array($u['role'],['admin','processor'],true))$menu['People & records']['quarterly']='Quarterly records';
  if($u['role']==='admin'){$menu['People & records']['employees']='Employees';$menu['Administration']=['staff'=>'User management','audit'=>'Audit & email log','settings'=>'Settings'];}
  $sectionNames=['dashboard'=>'Overview','requests'=>'Records requests','quarterly'=>'Quarterly records','employees'=>'Employees','staff'=>'User management','audit'=>'Audit & email log','settings'=>'Settings'];
  echo '<div class="shell"><aside class="sidebar" id="hr-sidebar" aria-label="HR workspace navigation"><div class="sidebar-head"><a class="brand" href="'.h(route('dashboard')).'">'.ui_brand().'</a><button type="button" class="mobile-nav-close" aria-label="Close navigation">'.ui_icon('close').'</button></div><div class="workspace-label"><span class="workspace-emblem">'.ui_icon('shield').'</span><span><strong>HR workspace</strong><small>Internal access</small></span></div><nav id="hr-nav" aria-label="HR navigation">';
  foreach($menu as $group=>$links){if(!$links)continue;echo '<div class="nav-group"><span class="nav-heading">'.h($group).'</span>';foreach($links as $p=>$label)echo '<a class="'.($active===$p?'nav-active':'').'" href="'.h(route($p)).'"'.($active===$p?' aria-current="page"':'').'>'.ui_icon($p).'<span>'.h($label).'</span>'.($active===$p?'<span class="nav-indicator"></span>':'').'</a>';echo '</div>';}
  echo '</nav><div class="account"><div class="account-profile"><span class="avatar">'.h(strtoupper(substr((string)$u['email'],0,1))).'</span><div><strong>'.h(ucfirst($u['role'])).'</strong><small>'.h($u['email']).'</small></div></div>';begin_form('logout');echo '<button type="submit" class="signout">'.ui_icon('logout').' Sign out</button></form></div></aside><button type="button" class="mobile-nav-backdrop" aria-label="Close navigation" hidden tabindex="-1"></button><div class="app-workspace"><header class="app-header"><div class="mobile-header-brand"><button type="button" class="nav-toggle" aria-expanded="false" aria-controls="hr-sidebar" aria-label="Open navigation">'.ui_icon('menu').'</button><a class="brand" href="'.h(route('dashboard')).'">'.ui_brand().'</a></div><div class="breadcrumbs"><span>Workspace</span>'.ui_icon('chevron').'<strong>'.h($sectionNames[$active]??$title).'</strong></div><div class="header-context"><span class="header-date">'.ui_icon('calendar').h(date('D, M j, Y')).'</span><span class="secure-label">'.ui_icon('shield').' Confidential</span>'.ui_hr_notifications().'</div></header><main class="main" id="main-content">';
 }else{
  echo '<header class="topbar"><a class="brand" href="/">'.ui_brand().'</a><div class="portal-header-actions"><span class="secure-label">'.ui_icon('shield').' Secure employee portal</span>';
  if($u){begin_form('logout');echo '<button type="submit" class="secondary portal-signout">'.ui_icon('logout').' Sign out</button></form>';}
  echo '</div></header><main class="employee-main" id="main-content">';
 }
 if(isset($_SESSION['flash'])){$f=$_SESSION['flash'];unset($_SESSION['flash']);echo '<div role="status" class="notice flash '.h($f['type']).'">'.ui_icon($f['type']==='error'?'alert':'check').'<span>'.h($f['message']).'</span></div>';}
}
function finish_page(?array $u=null): void {echo '<footer><span>RS8 MyRecords &middot; HR confidential</span><span>v2.4.0</span></footer></main>'.($u&&$u['type']==='staff'?'</div></div>':'').'</body></html>';}
function heading(string $title,string $subtitle=''): void {echo '<div class="heading"><h1>'.h($title).'</h1>'.($subtitle!==''?'<p>'.h($subtitle).'</p>':'').'</div>';}
function empty_state(string $text): void {ui_empty($text);}

function view_error(string $message,?array $u=null): void {
 start_page('Notice',$u);
 if($u&&$u['type']==='staff'){echo '<section class="card narrow">';heading('MyRecords notice',$message);echo link_to('home','Return to portal',[],'primary');echo '</section>';finish_page($u);return;}
 echo '<div class="portal-center"><section class="card portal-notice"><div class="portal-notice-band"><span>'.ui_icon('shield').' MYRECORDS / ACCESS &amp; SUPPORT</span></div><div class="portal-notice-body"><span class="notice-symbol">'.ui_icon('alert').'</span><span class="overline">PORTAL NOTICE</span><h1>Unable to continue</h1><p class="portal-message">'.h($message).'</p><div class="portal-notice-actions"><a class="primary portal-primary" href="'.h(route('home')).'">'.ui_icon('arrow').' Return to portal</a></div><div class="portal-help">'.ui_icon('shield').'<p>Use your authorized account. If you need help accessing the portal, contact HR.</p></div></div></section></div>';
 finish_page($u);
}
function view_home(): void {
 start_page('Sign in');
 echo '<div class="portal-login"><section class="portal-hero"><div class="portal-hero-kicker"><span class="hero-kicker-dot"></span> RS8 MOTO CORP &middot; HUMAN RESOURCES</div><div class="portal-hero-content"><span class="portal-hero-tag">'.ui_icon('shield').' Employee records service</span><h1>Your records.<br><span>Securely accessible.</span></h1><p>Request your quarterly employee records in one place. HR verifies your request and sends only the requested information to your registered email.</p></div><div class="portal-journey"><span class="journey-label">HOW IT WORKS</span><ol>';
 foreach([['shield','Sign in','Use your registered Google account'],['requests','Choose records','Select a reporting period and the records you need'],['mail','Receive by email','HR verifies and releases your request']] as $i=>$step)echo '<li><span class="journey-icon">'.ui_icon($step[0]).'</span><div><strong>'.h($step[1]).'</strong><small>'.h($step[2]).'</small></div><span class="journey-number">0'.($i+1).'</span></li>';
 echo '</ol></div></section><section class="card portal-login-card"><div class="portal-login-content"><div class="portal-login-brand"><img src="/assets/rs8-logo.svg" width="144" height="44" alt="RS8"><span>EMPLOYEE PORTAL</span></div><span class="overline">WELCOME</span><h2>Sign in to MyRecords</h2><p class="portal-lead">Use the Google email address registered with HR.</p><a class="google portal-google" href="'.h(route('oauth_start',['mode'=>'employee'])).'">'.ui_google_icon().'<span>Continue with Google</span>'.ui_icon('arrow').'</a><div class="portal-help">'.ui_icon('shield').'<p>Only authorized employee accounts may submit requests. If your email has changed, contact HR.</p></div></div><div class="portal-staff-entry"><span class="staff-entry-icon">'.ui_icon('staff').'</span><div><strong>HR Administration</strong><small>For authorized HR staff</small></div></div><div class="staff-login-form">';
 $normal=route('oauth_start',['mode'=>'staff']);$rememberHref='';
 if(remember_ready()){
  $rememberHref=route('oauth_start',['mode'=>'staff','remember_optin'=>remember_optin_nonce()]);
  echo '<label class="check trusted-device-check" hidden><input type="checkbox" name="keep_signed_in" value="yes"><span><strong>Keep me signed in</strong><small>Trusted devices only. Renews for 30 days when used.</small></span></label>';
 }
 else echo '<p class="muted">Persistent sign-in requires the latest database upgrade.</p>';
 echo '<a class="secondary" id="hr-login-link" href="'.h($normal).'" data-normal-href="'.h($normal).'" data-remember-href="'.h($rememberHref).'">HR Administration sign-in '.ui_icon('arrow').'</a></div></section></div>';
 finish_page();
}
function view_new(array $u): void {
 // Same authorized period lookup, POST action, requested keys and consent as previous versions.
 $periods=monday_report_open_periods($u);
 start_page('New request',$u,'new');
 echo '<div class="portal-heading"><div><span class="overline">EMPLOYEE SERVICES</span><h1>Request your records</h1><p>Select what you need. HR will send verified records directly to your email.</p></div><span class="portal-delivery">'.ui_icon('mail').' Delivered by email</span></div>';
 echo '<div class="employee-request-layout portal-request-layout"><aside class="card employee-profile-card portal-profile"><div class="portal-profile-head">'.ui_icon('person').'<div><strong>Your account</strong><small>Employee identity</small></div></div><div class="portal-profile-body"><div class="identity"><span class="checkmark">'.ui_icon('check').'</span><div><strong>Registered Google account matched</strong><small>'.h($u['email']).'</small></div></div><div class="portal-profile-fields"><div>'.ui_icon('person').'<div><small>FULL NAME</small><strong>'.h($u['full_name']).'</strong></div></div><div>'.ui_icon('layers').'<div><small>DEPARTMENT / BUSINESS UNIT</small><strong>'.h($u['department']).'</strong></div></div></div><div class="profile-note">'.ui_icon('mail').'<p>Records are delivered only to your registered email after HR verification.</p></div></div></aside><section class="card request-form-card portal-form"><div class="portal-form-head"><span class="portal-form-icon">'.ui_icon('requests').'</span><div><h2>New records request</h2><p>Choose the reporting period and the records you need.</p></div></div>';
 if(!$periods){ui_empty('No reporting periods available','Contact HR to confirm your eligible reporting periods.','calendar');echo '</section></div>';finish_page($u);return;}
 $periodOptions=[''=>'Select reporting period'];foreach($periods as $p)$periodOptions[$p['report_year'].':'.$p['quarter']]=period_text($p);
 begin_form('submit','stack portal-request-form');
 echo '<div class="portal-period-row">';
 select_field('period','Reporting period',$periodOptions,count($periods)===1?array_key_last($periodOptions):'',true);
 echo '<div class="portal-period-note">'.ui_icon('info').'<span>Only open periods with a verified employee identity link are available.</span></div></div>';
 echo '<fieldset class="portal-record-fieldset"><legend class="portal-sr-only">Choose records</legend><div class="portal-record-heading"><div><h3>Choose records</h3><p id="portal-record-count" aria-live="polite" hidden></p></div><label class="check select-all"><input type="checkbox" id="select-all"><span>Select all records</span></label></div><div class="records-list portal-records">';
 $icons=['performance'=>'quarterly','absences'=>'calendar','tardiness'=>'clock','minor'=>'requests','serious'=>'alert'];
 foreach(requestable_labels() as $k=>$label)echo '<label class="check portal-record-tile"><span class="record-tile-icon">'.ui_icon($icons[$k]??'requests').'</span><span class="record-tile-label">'.h($label).'</span><input type="checkbox" name="records[]" value="'.h($k).'"></label>';
 echo '</div></fieldset><details class="privacy portal-privacy" open><summary>'.ui_icon('shield').'<span>Data privacy and confidentiality</span><span class="portal-disclosure-arrow">'.ui_icon('chevron').'</span></summary><p>Your identity, selected records and request history will be processed by authorized HR staff for verification and release. Only the requested information will be sent directly to your registered email. Email can be retained or forwarded by recipients; keep your account secure and do not share confidential records. HR retains an audit trail. Contact HR for corrections or privacy concerns.</p></details><div class="portal-consent">';
 check_field('consent','I confirm that I am requesting my own records and acknowledge the privacy and confidentiality notice.',false,'yes',true);
 echo '</div><div class="portal-submit-area"><p id="portal-submit-hint" aria-live="polite" hidden></p><button class="primary portal-primary" type="submit">Submit records request '.ui_icon('arrow').'</button></div></form></section></div>';
 finish_page($u);
}
function view_submitted(array $u): void {
 $ref=$_SESSION['submission_receipt']??null;if(!is_string($ref))go('new');
 start_page('Request submitted',$u);
 echo '<div class="portal-center"><section class="card portal-receipt"><div class="portal-receipt-head"><span class="receipt-symbol">'.ui_icon('check').'</span><span class="overline">REQUEST RECEIVED</span><h1>Request successfully submitted</h1><p>HR will verify your request and send only the requested records directly to your registered email.</p></div><div class="portal-receipt-body"><div class="receipt-reference"><span>REQUEST REFERENCE</span><strong>'.h($ref).'</strong><small>Keep this reference for HR follow-up.</small></div><div class="receipt-email">'.ui_icon('mail').'<div><small>REGISTERED EMAIL</small><strong>'.h($u['email']).'</strong></div></div><div class="receipt-next"><h2>What happens next?</h2><ol><li><span>'.ui_icon('shield').'</span><div><strong>HR verification</strong><small>Authorized HR staff review your request.</small></div></li><li><span>'.ui_icon('mail').'</span><div><strong>Records sent by email</strong><small>Check your registered inbox after HR verification.</small></div></li></ol><p class="muted">No records or request history are available in this portal. For concerns or follow-up, contact HR and provide your reference number.</p></div><a class="primary portal-primary" href="'.h(route('new')).'">Submit another request '.ui_icon('arrow').'</a></div></section></div>';finish_page($u);
}
function view_email_usage(): void {
 echo '<section class="card email-usage" id="email-usage" aria-labelledby="email-usage-title"><div class="between usage-heading"><div><h2 id="email-usage-title">Daily Email Usage</h2><p class="muted">Brevo &middot; Account-wide email credits</p></div><button type="button" class="secondary usage-refresh" id="usage-refresh">Refresh</button></div>';
 echo '<div id="usage-message" class="usage-message" role="status" aria-live="polite">Checking Brevo credits...</div>';
 echo '<div id="usage-daily" hidden><div class="usage-metrics"><div><small>Used today</small><strong id="usage-used">&mdash;</strong></div><div><small>Remaining</small><strong id="usage-remaining">&mdash;</strong></div><div><small>Daily allowance</small><strong id="usage-limit">&mdash;</strong></div></div><progress id="usage-progress" max="300" value="0" aria-label="Daily email credits used"></progress><div class="between usage-caption"><span id="usage-percent"></span><span id="usage-level"></span></div></div>';
 echo '<div id="usage-other" hidden></div><div class="usage-footer"><small id="usage-checked">No verified balance yet</small><small>Includes other systems using the same Brevo account. Refreshes automatically while open.</small></div><noscript><p class="muted">Enable JavaScript to check current email credits.</p></noscript></section>';
}
function view_dashboard(array $u): void {
 start_page('HR dashboard',$u,'dashboard');
 $counts=[];foreach(all('SELECT status,COUNT(*) AS n FROM requests GROUP BY status') as $r)$counts[$r['status']]=(int)$r['n'];
 $pending=$counts['pending']??0;$processing=$counts['processing']??0;$legacy=$counts['for_approval']??0;$failed=$counts['email_failed']??0;$completed=$counts['completed']??0;
 echo '<div class="dashboard-intro"><div>';heading('Overview','Manage employee records and email releases from one workspace.');echo '</div><span class="period-label">'.ui_icon('calendar').h(date('F Y')).'</span></div>';
 echo '<section class="overview-banner"><div><span class="overline">RECORDS OPERATIONS</span><h2>'.(($pending+$processing+$legacy+$failed)>0?'Your work queue is ready.':'You are all caught up.').'</h2><p>'.($pending+$processing+$legacy+$failed).' request(s) awaiting review, processing or email follow-up.</p>'.link_to('requests','Open request queue',[],'banner-button').'</div><div class="banner-metric"><span>Needs attention</span><strong>'.number_format($pending+$processing+$legacy+$failed).'</strong><span>Across all reporting periods</span></div></section>';
 echo '<div class="section-heading"><h2>Request overview</h2><span>All-time totals</span></div><div class="stats dashboard-stats">';
 ui_stat('Pending review',$pending,'clock','amber',route('requests',['status'=>'pending']),'Awaiting HR action');
 ui_stat('Processing',$processing,'progress','blue',route('requests',['status'=>'processing']),'Under verification');
 if($legacy)ui_stat('Ready to release',$legacy,'check','blue',route('requests',['status'=>'for_approval']));
 ui_stat('Email failed',$failed,'alert','red',route('requests',['status'=>'email_failed']),'Check delivery logs');
 ui_stat('Completed',$completed,'check','green',route('requests',['status'=>'completed']),'Released records');
 echo '</div><div class="dashboard-columns"><section class="card recent-card"><div class="between"><div><span class="overline">ACTIVITY</span><h2>Recent requests</h2></div>'.link_to('requests','View all',[],'secondary').'</div>';
 $rows=all('SELECT r.*,e.full_name,e.department FROM requests r JOIN employees e ON e.id=r.employee_id ORDER BY r.id DESC LIMIT 8');
 if(!$rows)ui_empty('No requests yet','New employee submissions will appear here.');else request_table($rows);
 echo '</section><div class="dashboard-rail">';view_email_usage();
 echo '<section class="card quick-card"><div class="section-heading"><h2>Quick access</h2></div>';
 $quick=['requests'=>['Request queue','Review and release records']];
 if(in_array($u['role'],['admin','processor'],true))$quick['quarterly']=['Quarterly records','Look up employee records'];
 if($u['role']==='admin')$quick+=['employees'=>['Employee directory','Manage access and profiles'],'settings'=>['Reporting periods','Manage request availability']];
 foreach($quick as $p=>$q)echo '<a class="quick-link" href="'.h(route($p)).'"><span class="quick-icon">'.ui_icon($p).'</span><span><strong>'.h($q[0]).'</strong><small>'.h($q[1]).'</small></span>'.ui_icon('chevron').'</a>';
 echo '</section></div></div>';finish_page($u);
}
function request_table(array $rows,bool $canDelete=false): void {
 if(!$rows){empty_state('No requests found.');return;}
 if($canDelete){
  echo '<form method="post" id="request-bulk-delete" class="delete-toolbar">';hidden('csrf',csrf());hidden('action','request_delete_preview');
  echo '<span id="request-selection-count" class="muted" aria-live="polite">Select requests on this page</span><button class="danger" type="submit" id="delete-selected-requests">Delete selected</button></form>';
 }
 echo '<div class="table-wrap request-card-table'.($canDelete?' selectable-requests':'').'"><table role="table"><thead role="rowgroup"><tr role="row">'.($canDelete?'<th role="columnheader" class="selection-cell"><label class="request-select-label"><input type="checkbox" id="request-select-all" aria-label="Select all requests on this page"><span>Select all on this page</span></label></th>':'').'<th role="columnheader">Reference / employee</th><th role="columnheader">Period</th><th role="columnheader">Status</th><th role="columnheader">Submitted</th><th role="columnheader">Action</th></tr></thead><tbody role="rowgroup">';
 foreach($rows as $r){
  echo '<tr role="row">'.($canDelete?'<td role="cell" class="selection-cell request-select-cell"><input type="checkbox" form="request-bulk-delete" name="ids[]" value="'.h($r['id']).'" aria-label="Select '.h(reference($r)).'"></td>':'').'<td role="cell" class="request-identity"><strong>'.h(reference($r)).'</strong><small><span class="request-person">'.h($r['full_name']).'</span><span class="request-separator"> &middot; </span><span class="request-department">'.h($r['department']).'</span></small></td><td role="cell" class="request-period">'.h(period_text($r)).'</td><td role="cell" class="request-state">'.badge_state($r['status']).'</td><td role="cell" class="request-date">'.h($r['created_at']).'</td><td role="cell" class="request-actions"><div class="row-actions">'.link_to('request','Open',['id'=>$r['id']],'secondary');
  if($canDelete){begin_form('request_delete_preview');hidden('ids[]',$r['id']);end_form('Delete','danger-outline');}
  echo '</div></td></tr>';
 }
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
 $states=[''=>'All statuses','pending'=>'Pending','processing'=>'Processing','for_approval'=>'Ready to release (legacy)','email_failed'=>'Email Failed','completed'=>'Completed','rejected'=>'Rejected','cancelled'=>'Cancelled'];
 $where=[];$args=[];if($s!==''){$where[]="(e.full_name LIKE ? OR e.email LIKE ? OR CONCAT('MR-',r.report_year,'-',LPAD(r.id,6,'0')) LIKE ?)";$args=[...$args,"%$s%","%$s%","%$s%"];}
 if($status!==''&&isset($states[$status])){$where[]='r.status=?';$args[]=$status;}
 if(preg_match('/^20\d{2}$/',$year)){$where[]='r.report_year=?';$args[]=$year;}
 if(in_array($quarter,['1','2','3','4'],true)){$where[]='r.quarter=?';$args[]=$quarter;}
 if($dept!==''){$where[]='e.department=?';$args[]=$dept;}
 $departments=[''=>'All departments'];foreach(all('SELECT DISTINCT department FROM employees ORDER BY department') as $d)$departments[$d['department']]=$d['department'];
 $queueCounts=[];foreach(all('SELECT status,COUNT(*) AS n FROM requests GROUP BY status') as $r)$queueCounts[$r['status']]=(int)$r['n'];
 echo '<nav class="queue-tabs" aria-label="Request queue">';foreach([''=>'All requests','pending'=>'Pending','processing'=>'Processing','email_failed'=>'Email failed','completed'=>'Completed'] as $key=>$label){$n=$key===''?array_sum($queueCounts):($queueCounts[$key]??0);echo '<a class="'.($status===$key?'selected':'').'" href="'.h(route('requests',['status'=>$key,'s'=>$s,'year'=>$year,'quarter'=>$quarter,'dept'=>$dept])).'"'.($status===$key?' aria-current="page"':'').'>'.h($label).'<span>'.number_format($n).'</span></a>';}echo '</nav>';
 echo '<section class="card request-inbox"><div class="between"><h2>Request inbox</h2>'.link_to('requests','Clear filters',[],'text-link').'</div><details class="request-filter-panel" open data-active="'.(($s!==''||$year!==''||$quarter!==''||$dept!=='')?'yes':'no').'"><summary>'.ui_icon('search').' Search &amp; filters</summary><form method="get" class="filters">';hidden('page','requests');input_field('s','Search',$s);select_field('status','Status',$states,$status);input_field('year','Year',$year,'number',false,'min="2000" max="2099"');select_field('quarter','Quarter',[''=>'All',1=>'Q1',2=>'Q2',3=>'Q3',4=>'Q4'],$quarter);select_field('dept','Department',$departments,$dept);echo '<button class="secondary">Filter</button></form></details>';
 $rows=all('SELECT r.*,e.full_name,e.department FROM requests r JOIN employees e ON e.id=r.employee_id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY r.id DESC LIMIT '.($size+1).' OFFSET '.$offset,$args);
 request_table(array_slice($rows,0,$size),$u['role']==='admin');pagination('requests',$offset,$size,['s'=>$s,'status'=>$status,'year'=>$year,'quarter'=>$quarter,'dept'=>$dept],count($rows)>$size);echo '</section>';finish_page($u);
}
function value_fields(array $keys,array $vals,bool $required): void {
 foreach($keys as $k){$whole=in_array($k,['minor','serious','tardiness'],true);$max=in_array($k,['performance','incentives'],true)?'100':'999999999';input_field('values['.$k.']',labels()[$k],$vals[$k]??'','number',$required,'min="0" max="'.$max.'" step="'.($whole?'1':'0.0001').'"');}
}
function view_request(array $u,int $id): void {
 $r=one('SELECT r.*,e.full_name,e.department,e.email,e.enabled,e.employment_status,e.access_version FROM requests r JOIN employees e ON e.id=r.employee_id WHERE r.id=?',[$id]);if(!$r)fail('Request not found.');
 $storedKeys=decoded($r['requested']);$storedValues=decoded($r['snapshot']);
 $disclosureAllowed=request_fields_allowed($storedKeys)&&!array_diff_key($storedValues,requestable_labels());
 $keys=array_values(array_intersect(array_keys(requestable_labels()),array_filter($storedKeys,'is_string')));
 $vals=array_intersect_key($storedValues,requestable_labels());$source=one('SELECT record_values FROM quarterly_records WHERE employee_id=? AND report_year=? AND quarter=?',[$r['employee_id'],$r['report_year'],$r['quarter']]);
 start_page('Request '.$id,$u,'requests');echo link_to('requests','← Back to requests',[],'text-link');heading(reference($r),period_text($r).' | '.$r['full_name']);
 $tab=workspace_tab(['review','actions','activity'],'review');workspace_tabs('request',['review'=>'Review & release','actions'=>'Other actions','activity'=>'Activity'],$tab,['id'=>$id]);
 $canRelease=in_array($u['role'],['admin','processor','approver'],true);
 if($tab==='activity'){echo '<section class="card"><h2>Request activity</h2>';audit_table(all('SELECT * FROM audit_log WHERE request_id=? ORDER BY id DESC LIMIT 50',[$id]));echo '</section>';finish_page($u);return;}
 if($tab==='review'){echo '<div class="detail-grid request-detail-grid"><section class="card request-info-card"><div class="between"><h2>Request information</h2>'.badge_state($r['status']).'</div><dl><dt>Employee</dt><dd>'.h($r['full_name']).'</dd><dt>Department</dt><dd>'.h($r['department']).'</dd><dt>Submitted email</dt><dd>'.h($r['submitted_email']).'</dd><dt>Current registered email</dt><dd>'.h($r['email']??'Not registered').'</dd><dt>Submitted</dt><dd>'.h($r['created_at']).'</dd><dt>Requested records</dt><dd>'.h($keys?implode(', ',array_map(fn($k)=>requestable_labels()[$k],$keys)):'No currently disclosable records').'</dd></dl>';
 if($r['submitted_email']!==$r['email'])echo '<div class="notice error">Registered email changed. Confirm the employee identity before verification. The original email will not be used.</div>';
 if($r['remarks'])echo '<div class="notice">'.h($r['remarks']).'</div>';
 echo '</section><section class="card release-card"><h2>Verify &amp; send records</h2>';
 $canRelease=in_array($u['role'],['admin','processor','approver'],true);
 if(!$disclosureAllowed){
  echo '<div class="notice error"><strong>Employee disclosure restricted</strong><br>This request contains a previously available record that is now confidential. It cannot be released, retried or copied by email.</div>';
  if(in_array($r['status'],['pending','processing','for_approval','email_failed'],true)){
   echo '<p class="muted">Cancel this request under Other actions and ask the employee to submit a new request using the available records.</p>'.link_to('request','Other actions',['id'=>$id,'tab'=>'actions'],'secondary');
  }else echo '<p class="muted">The historical request and original snapshot are retained. Previously sent emails cannot be recalled by this portal.</p>';
  // Show only previously verified, still-disclosable values to HR.
  if($vals&&$keys){
   echo '<div class="table-wrap"><table><thead><tr><th>Available record</th><th>Historical verified value</th></tr></thead><tbody>';
   foreach($keys as $k)if(array_key_exists($k,$vals))echo '<tr><td>'.h(requestable_labels()[$k]).'</td><td><strong>'.h(format_value($k,$vals[$k])).'</strong></td></tr>';
   echo '</tbody></table></div>';
  }
 }elseif(in_array($r['status'],['pending','processing','for_approval'],true)&&$canRelease){
  echo '<p class="muted">Confirm the employee identity and the requested record values. One action verifies, approves and emails these values directly to the current registered account.</p>';
  echo '<div class="notice">Release recipient: <strong>'.h($r['email']??'Not registered').'</strong><br>Record values will appear in the email itself. Verify the recipient carefully.</div>';
  try{
   $cfg=monday_report_config((int)$r['report_year'],(int)$r['quarter']);
   $report=$cfg?monday_report_read($cfg,$r,$keys):null;
   if($cfg){echo '<p class="muted">Source: '.h($cfg['board_title']).' / '.h($cfg['group_title']).'</p>';monday_report_render_values($report,$keys);echo link_to('request','Refresh Monday values',['id'=>$id],'text-link');}
   else echo '<div class="notice">No Monday report board is mapped for this period. Manual records mode.</div>';
   begin_form('verify_send','stack');hidden('id',$id);hidden('access_version',$r['access_version']);
   if($report){hidden('report_preview',monday_report_preview_key($r,$r,$report));echo '<p class="muted">Values are read-only and checked again against Monday before sending. Blank source cells are shown as zero.</p>';}
   else{echo '<div class="two-col">';value_fields($keys,$vals?:($source?decoded($source['record_values']):[]),true);echo '</div>';}
   echo '<div class="release-confirm">';check_field('verified','I confirm the employee identity, registered email and accuracy of the requested records.',false,'yes',true);echo '<button class="primary" type="submit" disabled>Verify &amp; Send Email</button>';release_credit_notice();echo '</div></form>';
  }catch(DomainException $err){
   echo '<div class="notice error">'.h($err->getMessage()).'</div>';
   if($err instanceof MondayReportValueException){
    echo '<details class="source-diagnostic"><summary>Monday source details</summary><dl>';
    foreach(['record'=>'Requested record','column'=>'Mapped column','column_id'=>'Column ID','type'=>'Column type','api_field'=>'API response field','received'=>'Received value'] as $k=>$label)echo '<dt>'.h($label).'</dt><dd>'.h($err->detail[$k]).'</dd>';
    echo '</dl><p class="muted">If the board shows a value but the API does not, refresh. Ask an administrator to review this period’s column mapping if the problem persists.</p></details>';
   }
   echo '<p class="muted">Release blocked until all requested source values and the employee identity are verified.</p>'.link_to('request','Refresh Monday values',['id'=>$id],'secondary');
  }
 }elseif($vals){
  echo '<div class="table-wrap"><table><thead><tr><th>Requested record</th><th>Verified value</th></tr></thead><tbody>';foreach($keys as $k)echo '<tr><td>'.h(labels()[$k]).'</td><td><strong>'.h(format_value($k,$vals[$k]??'')).'</strong></td></tr>';echo '</tbody></table></div>';
  if($canRelease&&$r['status']==='email_failed'){
   echo '<div class="notice error">Email acceptance could not be confirmed. Check Brevo logs before retrying. Recipient: <strong>'.h($r['email']??'Not registered').'</strong>.</div>';
   begin_form('retry_email','stack');hidden('id',$id);hidden('access_version',$r['access_version']);check_field('verified','I checked the email logs and confirmed the employee identity, email and verified values.',false,'yes',true);echo '<button class="primary" type="submit" disabled>Retry Email</button>';release_credit_notice();echo '</form>';
  }
  if($r['status']==='completed'){
   echo '<p class="muted">Mail server acceptance: '.h($r['sent_at']).'. Final mailbox delivery is not guaranteed.</p>';
   if($canRelease&&!one("SELECT id FROM audit_log WHERE request_id=? AND event='records_email_accepted' LIMIT 1",[$id])){
    if($r['verified_email']===$r['email']&&(int)$r['verified_version']===(int)$r['access_version']){
     echo '<div class="notice">Previous-version release: send a copy of the original verified records directly by email, since older portal links are disabled. Recipient: <strong>'.h($r['email']).'</strong>. Check prior email logs before sending.</div>';
     begin_form('legacy_copy','stack');hidden('id',$id);hidden('access_version',$r['access_version']);check_field('verified','I confirmed the employee identity, email and the original verified values.',false,'yes',true);echo '<button class="secondary" type="submit" disabled>Send Records Email Copy</button>';release_credit_notice();echo '</form>';
    }else echo '<p class="muted">The account changed after the original release. The employee must submit a new request for an email copy.</p>';
   }
  }
 }else empty_state('No verified records are available for this request.');
 echo '</section></div>';finish_page($u);return;}
 if(in_array($r['status'],['pending','processing','for_approval','email_failed'],true)){echo '<section class="card"><h2>Other actions</h2><div class="action-grid">';
 if($canRelease&&in_array($r['status'],['for_approval','email_failed'],true)){begin_form('return','stack');hidden('id',$id);text_area('reason','Reason for returning to processing',true);end_form('Return for correction','secondary');}
 begin_form('reject','stack');hidden('id',$id);text_area('reason','Rejection reason (internal HR record)',true);end_form('Reject request','danger');
 begin_form('cancel','stack');hidden('id',$id);text_area('reason','Cancellation reason (internal HR record)',true);end_form('Cancel request','secondary');echo '</div></section>';}
 if($u['role']!=='admin'&&!in_array($r['status'],['pending','processing','for_approval','email_failed'],true)){echo '<section class="card">';empty_state('No further actions are available.');echo '</section>';}
 if($u['role']==='admin'){echo '<section class="card delete-zone"><div><h2>Delete request</h2><p class="muted">Permanently remove this request without deleting the employee or quarterly source records.</p></div>';begin_form('request_delete_preview');hidden('ids[]',$id);end_form('Delete request','danger-outline');echo '</section>';}
 finish_page($u);
}
function view_employees(array $u): void {
 start_page('Manage employees',$u,'employees');heading('Manage Employees','Manage employee profiles and portal access.');
 $tab=workspace_tab(['directory','sync'],'directory');workspace_tabs('employees',['directory'=>'Employee directory','sync'=>'Monday sync'],$tab);
 if($tab==='sync'){monday_sync_panel();finish_page($u);return;}
 $s=get_text('s');$status=get_text('status');$offset=get_offset();$size=50;$args=[];$where=[];
 if($s!==''){$where[]='(full_name LIKE ? OR email LIKE ? OR department LIKE ? OR location LIKE ?)';$args=["%$s%","%$s%","%$s%","%$s%"];}
 $statuses=[''=>'All','Active'=>'Active','Resigned'=>'Resigned','Terminated'=>'Terminated','Archived'=>'Archived','no_email'=>'No email','disabled'=>'Access disabled'];
 if(in_array($status,['Active','Resigned','Terminated','Archived'],true)){$where[]='employment_status=?';$args[]=$status;}elseif($status==='no_email')$where[]='email IS NULL';elseif($status==='disabled')$where[]='enabled=0';
 $count=one('SELECT COUNT(*) AS total, COUNT(email) AS registered FROM employees');
 echo '<div class="stats directory-stats">';ui_stat('Total employees',(int)$count['total'],'employees','neutral',route('employees'));ui_stat('Registered email',(int)$count['registered'],'check','green');ui_stat('Missing email',(int)$count['total']-(int)$count['registered'],'mail','amber',route('employees',['status'=>'no_email']));echo '</div>';
 echo '<section class="card"><div class="between"><h2>Employee masterlist</h2><div class="toolbar">'.link_to('employee','+ Add employee',[],'primary');begin_form('employee_export');end_form('Export','secondary');echo '</div></div><form method="get" class="filters">';hidden('page','employees');input_field('s','Search name, email or department',$s);select_field('status','Filter',$statuses,$status);echo '<button class="secondary">Search</button></form>';
 $rows=all('SELECT * FROM employees'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY full_name,id LIMIT '.($size+1).' OFFSET '.$offset,$args);
 if(!$rows)empty_state('No matching employees. Add an employee or sync from Monday.com.');
 else{echo '<div class="table-wrap employee-card-table"><table role="table"><thead role="rowgroup"><tr role="row"><th role="columnheader">Employee</th><th role="columnheader">Registered Google email</th><th role="columnheader">Employment</th><th role="columnheader">Portal access</th><th role="columnheader">Action</th></tr></thead><tbody role="rowgroup">';foreach(array_slice($rows,0,$size) as $e)echo '<tr role="row"><td role="cell" class="employee-identity"><strong>'.h($e['full_name']).'</strong><small>'.h($e['department']).'</small></td><td role="cell" class="employee-email">'.h($e['email']??'Not registered').'</td><td role="cell" class="employee-employment">'.h($e['employment_status']).'</td><td role="cell" class="employee-access">'.(active_employee($e)?'<span class="pill state-completed">Enabled</span>':'<span class="pill">Unavailable</span>').'</td><td role="cell" class="employee-action">'.link_to('employee','Edit',['id'=>$e['id']],'secondary').'</td></tr>';echo '</tbody></table></div>';}
 pagination('employees',$offset,$size,['s'=>$s,'status'=>$status],count($rows)>$size);echo '</section>';finish_page($u);
}
function view_employee(array $u,int $id): void {
 $e=$id?one('SELECT * FROM employees WHERE id=?',[$id]):['full_name'=>'','department'=>'','position'=>'','location'=>'','email'=>'','employment_status'=>'Active','enabled'=>1];
 if(!$e)fail('Employee not found.');
 start_page($id?'Edit employee':'Add employee',$u,'employees');echo link_to('employees','← Back to employees',[],'text-link');heading($id?'Edit employee':'Add employee',$id?$e['full_name']:'Register an authorized employee account.');
 $tab=$id?workspace_tab(['profile','requests','activity'],'profile'):'profile';if($id)workspace_tabs('employee',['profile'=>'Profile','requests'=>'Request history','activity'=>'Account activity'],$tab,['id'=>$id]);
 if($tab==='requests'){echo '<section class="card"><h2>Employee request history</h2>';request_table(all('SELECT r.*,e.full_name,e.department FROM requests r JOIN employees e ON e.id=r.employee_id WHERE r.employee_id=? ORDER BY r.id DESC LIMIT 100',[$id]));echo '</section>';finish_page($u);return;}
 if($tab==='activity'){echo '<section class="card"><h2>Account change history</h2>';audit_table(all("SELECT * FROM audit_log WHERE employee_id=? AND event IN ('employee_email_changed','employee_access_changed','employee_created','employee_imported','employee_monday_created','employee_monday_linked','employee_monday_updated','employee_deleted') ORDER BY id DESC LIMIT 100",[$id]));echo '</section>';finish_page($u);return;}
 echo '<section class="card narrow">';begin_form('employee_save','stack');hidden('id',$id?:'');if($id)hidden('profile_revision',employee_edit_revision($e));echo '<div class="two-col">';
 input_field('full_name','Full name',$e['full_name'],'text',true,'maxlength="180"');input_field('department','Department / Business Unit',$e['department'],'text',true,'maxlength="120"');input_field('position','Position',$e['position'],'text',false,'maxlength="120"');input_field('location','Location',$e['location'],'text',false,'maxlength="120"');input_field('email','Registered Google email',$e['email'],'email',false,'maxlength="254"');select_field('employment_status','Employment status',array_combine(['Active','Resigned','Terminated','Archived'],['Active','Resigned','Terminated','Archived']),$e['employment_status'],true);echo '</div>';
 check_field('enabled','Enable employee portal access',(bool)$e['enabled']);
 if($id){echo '<div class="notice">Changing the registered email or access will invalidate old sessions and return pending requests to processing. Existing completed history is retained. Verify identity before saving.</div>';text_area('reason','Reason (required for email or access changes)');}
 end_form('Save employee');echo '</section>';
 finish_page($u);
}
function view_quarterly(array $u): void {
 start_page('Quarterly records',$u,'quarterly');heading('Quarterly Records','Find employee records or manage quarterly sources.');
 $tab=workspace_tab(['records','sources'],'records');
 workspace_tabs('quarterly',['records'=>'Employee records','sources'=>'Report sources'],$tab);
 if($tab==='sources'){monday_report_source_panel($u);finish_page($u);return;}
 $employees=[''=>'Select employee'];foreach(all('SELECT id,full_name,department FROM employees ORDER BY full_name') as $e)$employees[$e['id']]=$e['full_name'].' - '.$e['department'];
 $id=get_text('employee_id',16);$year=get_text('year',4)?:date('Y');$quarter=get_text('quarter',1)?:'3';
 echo '<section class="card lookup-card"><div class="between"><div><span class="overline">RECORD LOOKUP</span><h2>Find employee records</h2></div><span class="subtle-icon">'.ui_icon('search').'</span></div><form method="get" class="filters">';hidden('page','quarterly');searchable_select('employee_id','Employee',$employees,$id,true);input_field('year','Year',$year,'number',true,'min="2000" max="2099"');select_field('quarter','Quarter',[1=>'Q1',2=>'Q2',3=>'Q3',4=>'Q4'],$quarter,true);echo '<button class="primary">Load records</button></form></section>';if($id===''){echo '<section class="card workspace-empty">';ui_empty('Start with an employee','Search by name or department, then choose the year and quarter.','search');echo '</section>';}
 if($id!==''&&isset($employees[$id])&&preg_match('/^20\d{2}$/',$year)&&in_array($quarter,['1','2','3','4'],true)){
 echo '<section class="card record-result"><div class="between"><div><span class="overline">QUARTERLY RECORDS</span><h2>'.h($employees[$id]).'</h2></div><span class="period-label">Q'.h($quarter).' '.h($year).'</span></div>';
 try{
  $cfg=monday_report_config((int)$year,(int)$quarter);
  if($cfg){$employee=one('SELECT id,full_name FROM employees WHERE id=?',[$id]);if(!$employee)fail('Employee not found.');$report=monday_report_read($cfg,$employee,array_keys(labels()));echo '<p class="muted">Read-only source: '.h($cfg['board_title']).' / '.h($cfg['group_title']).'</p>';monday_report_render_values($report,array_keys(labels()));}
  else{$r=one('SELECT record_values,updated_at FROM quarterly_records WHERE employee_id=? AND report_year=? AND quarter=?',[$id,$year,$quarter]);echo '<p class="muted">Unmapped period: enter manual source records. Leave unavailable values blank.</p>';begin_form('quarterly_save','stack');hidden('employee_id',$id);hidden('year',$year);hidden('quarter',$quarter);echo '<div class="two-col">';value_fields(array_keys(labels()),$r?decoded($r['record_values']):[],false);echo '</div>';end_form('Save quarterly records');}
 }catch(DomainException $err){echo '<div class="notice error">'.h($err->getMessage()).'</div>';}
 echo '</section>';
 }finish_page($u);
}
function view_settings(array $u): void {
 start_page('Settings',$u,'settings');heading('Settings','Manage reporting availability, integrations and operational safeguards.');
 $tab=workspace_tab(['periods','integrations','safeguards'],'periods');workspace_tabs('settings',['periods'=>'Reporting periods','integrations'=>'Integrations','safeguards'=>'Security & backup'],$tab);
 if($tab==='periods'){
  $editYear=get_text('year',4)?:date('Y');$editQuarter=get_text('quarter',1)?:'4';
  if(!preg_match('/^20\d{2}$/D',$editYear)||!in_array($editQuarter,['1','2','3','4'],true)){$editYear=date('Y');$editQuarter='4';}
  $edit=one('SELECT * FROM periods WHERE report_year=? AND quarter=?',[$editYear,$editQuarter]);
  if(get_text('from',12)==='reports'){echo link_to('report_links','← Back to identity review',['year'=>$editYear,'quarter'=>$editQuarter],'text-link');ui_steps(4);}
  echo '<div class="settings-grid"><section class="card"><div class="between"><div><h2>Reporting periods</h2><p class="muted">Open periods only after verifying report sources and employee links.</p></div>'.link_to('quarterly','Report sources',['tab'=>'sources'],'secondary').'</div><div class="table-wrap"><table><thead><tr><th>Period</th><th>Requests</th><th></th></tr></thead><tbody>';
  foreach(all('SELECT * FROM periods ORDER BY report_year DESC,quarter DESC') as $p)echo '<tr><td><strong>'.h(period_text($p)).'</strong></td><td><span class="pill '.($p['is_open']?'state-completed':'').'">'.($p['is_open']?'Open':'Closed').'</span></td><td>'.link_to('settings','Manage',['year'=>$p['report_year'],'quarter'=>$p['quarter']],'secondary').'</td></tr>';
  echo '</tbody></table></div></section><section class="card"><h2>'.($edit?'Manage period':'Create period').'</h2><p class="muted">New periods should be created closed first.</p>';begin_form('period_save','stack');if(get_text('from',12)==='reports')hidden('from','reports');echo '<div class="two-col">';input_field('year','Year',$editYear,'number',true,'min="2000" max="2099"');select_field('quarter','Quarter',[1=>'Q1',2=>'Q2',3=>'Q3',4=>'Q4'],$editQuarter,true);echo '</div>';check_field('is_open','Allow employee requests',(bool)($edit['is_open']??false));end_form('Save period');echo '</section></div>';
 }elseif($tab==='integrations'){
  echo '<div class="integration-grid"><section class="card"><span class="integration-icon">'.ui_icon('shield').'</span><h2>Google sign-in</h2><p class="muted">OAuth credentials are stored in the private server configuration.</p></section><section class="card"><span class="integration-icon">'.ui_icon('mail').'</span><h2>Brevo email</h2><p class="muted">SMTP and account usage API use private configuration. Current credits are available on Overview.</p>'.link_to('dashboard','View email usage',[],'secondary').'</section><section class="card"><span class="integration-icon">'.ui_icon('employees').'</span><h2>Monday employee sync</h2><p class="muted">Manage the employee masterlist connection and scheduler.</p>'.link_to('employees','Sync settings',['tab'=>'sync'],'secondary').'</section><section class="card"><span class="integration-icon">'.ui_icon('quarterly').'</span><h2>Monday incentive reports</h2><p class="muted">Manage source boards and identity links for each quarter.</p>'.link_to('quarterly','Report sources',['tab'=>'sources'],'secondary').'</section></div>';
 }else{
  echo '<div class="integration-grid"><section class="card"><span class="integration-icon">'.ui_icon('shield').'</span><h2>Monday access</h2><p>Restrict employee email and incentive source edits to authorized HR staff. Verify mailbox ownership before changing email. Review the audit trail after sync.</p>'.link_to('audit','Review audit log',[],'secondary').'</section><section class="card"><span class="integration-icon">'.ui_icon('audit').'</span><h2>Backup and recovery</h2><p>Use Hostinger database and private configuration backups, keep encrypted copies outside public_html, and verify restoration in an isolated database.</p><p class="muted">Backup status is not monitored by MyRecords.</p></section></div>';
 }finish_page($u);
}
function view_staff(array $u): void {
 start_page('User management',$u,'staff');heading('User management','Manage authorized HR accounts and access levels.');
 $id=get_text('id',16);$edit=$id!==''?one('SELECT id,email,role,enabled FROM staff WHERE id=?',[ident($id)]):null;
 if($edit&&(int)$edit['id']===(int)$u['id'])$edit=null;
 $form=$edit||get_text('mode',8)==='add';
 if($form){echo link_to('staff','← Back to HR accounts',[],'text-link').'<section class="card narrow"><h2>'.($edit?'Edit HR account':'Add HR account').'</h2>';begin_form('staff_save','stack');hidden('id',$edit['id']??'');input_field('email','Google email',$edit['email']??'','email',true);select_field('role','Role',['admin'=>'Admin','processor'=>'HR Processor','approver'=>'HR Approver'],$edit['role']??'processor',true);check_field('enabled','Enable access',(bool)($edit['enabled']??true));end_form('Save HR account');echo '</section>';}
 else{echo '<section class="card"><div class="between"><div><h2>HR accounts</h2><p class="muted">Grant only the permissions required for each role.</p></div>'.link_to('staff','+ Add HR account',['mode'=>'add'],'primary').'</div><div class="table-wrap"><table><thead><tr><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead><tbody>';foreach(all('SELECT id,email,role,enabled FROM staff ORDER BY id') as $s)echo '<tr><td><strong>'.h($s['email']).'</strong></td><td>'.h(ucfirst($s['role'])).'</td><td><span class="pill '.($s['enabled']?'state-completed':'').'">'.($s['enabled']?'Enabled':'Disabled').'</span></td><td>'.((int)$s['id']===(int)$u['id']?'Current account':link_to('staff','Edit',['id'=>$s['id']],'secondary')).'</td></tr>';echo '</tbody></table></div></section>';}
 finish_page($u);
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
 echo '<section class="card"><form method="get" class="filters">';hidden('page','audit');select_field('event','Activity',[''=>'All activities','email_accepted'=>'Email accepted','email_failed'=>'Email failed','release_approved'=>'Release approved','employee_email_changed'=>'Email changed','employee_access_changed'=>'Access changed','request_submitted'=>'Request submitted','request_deleted'=>'Request deleted','employee_deleted'=>'Employee deleted','records_verified'=>'Records verified','records_email_accepted'=>'Records email accepted','legacy_email_failed'=>'Legacy email failed','records_viewed'=>'Records viewed (legacy)'],$event);echo '<button class="secondary">Filter</button></form>';
 $rows=all('SELECT * FROM audit_log'.($event!==''?' WHERE event=?':'').' ORDER BY id DESC LIMIT '.($size+1).' OFFSET '.$offset,$event!==''?[$event]:[]);audit_table(array_slice($rows,0,$size));pagination('audit',$offset,$size,['event'=>$event],count($rows)>$size);echo '</section>';finish_page($u);
}
