<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;
require_once __DIR__.'/hr_notifications.php';

function locked_request(int $id): array {
 // Always lock employee before request, including email-change and release operations.
 $link=one('SELECT employee_id FROM requests WHERE id=?',[$id]);if(!$link)fail('Request not found.');
 $e=one('SELECT * FROM employees WHERE id=? FOR UPDATE',[$link['employee_id']]);
 $r=one('SELECT * FROM requests WHERE id=? FOR UPDATE',[$id]);if(!$e||!$r)fail('Request not found.');
 return [$r,$e];
}
function active_employee(array $e): bool { return (bool)$e['enabled']&&$e['employment_status']==='Active'&&$e['email']!==null; }
function assert_state(array $r,array $allowed): void { if(!in_array($r['status'],$allowed,true))fail('Request status changed. Refresh and try again.'); }
function invalidate_employee(int $id): void {
 query("UPDATE requests SET status='processing',snapshot=NULL,verified_email=NULL,verified_version=NULL,processed_by=NULL,approved_by=NULL,remarks=NULL WHERE employee_id=? AND status IN ('pending','processing','for_approval','email_failed')",[$id]);
}
function employee_input(): array {
 $name=field('full_name',180);$department=field('department',120);$status=field('employment_status',20);
 if(!$name||!$department||!in_array($status,['Active','Resigned','Terminated','Archived'],true))fail('Complete employee name, department and status.');
 return [$name,$department,field('position',120),field('location',120),email_value(field('email'),true),$status,isset($_POST['enabled'])?1:0];
}
// Reject stale edit forms after background sync changes an employee profile.
function employee_edit_revision(array $row): string {
 $fields=['id','full_name','department','position','location','email','employment_status','enabled','access_version','updated_at'];
 $snapshot=[];foreach($fields as $key)$snapshot[$key]=$row[$key]??null;
 return hash('sha256',json($snapshot));
}
function save_employee(): never {
 require_identity('staff',['admin']);$data=employee_input();$id=field('id',16)===''?0:ident($_POST['id']);
 transactional(function()use($id,$data){
  if(!$id){
   query('INSERT INTO employees(full_name,department,position,location,email,employment_status,enabled,company) VALUES(?,?,?,?,?,?,?,?)',[...$data,'Not specified']);
   audit('employee_created',(int)db()->lastInsertId());return;
  }
  $old=one('SELECT * FROM employees WHERE id=? FOR UPDATE',[$id]);if(!$old)fail('Employee not found.');
  if(!hash_equals(employee_edit_revision($old),field('profile_revision',64)))fail('Employee information changed after this form was opened. Reopen the employee and review the latest data before saving.');
  $emailChanged=$old['email']!==$data[4];
  $accessChanged=$emailChanged||$old['employment_status']!==$data[5]||(int)$old['enabled']!==$data[6];
  $reason=field('reason',500);if($accessChanged&&$reason==='')fail('Enter a reason for changing email or access.');
  if($accessChanged){
   query('UPDATE employees SET full_name=?,department=?,position=?,location=?,email=?,employment_status=?,enabled=?,google_sub=?,access_version=access_version+1 WHERE id=?',[...$data,$emailChanged?null:$old['google_sub'],$id]);
   invalidate_employee($id);
   audit($emailChanged?'employee_email_changed':'employee_access_changed',$id,null,['old_email'=>$old['email'],'new_email'=>$data[4],'reason'=>$reason]);
  }else{query('UPDATE employees SET full_name=?,department=?,position=?,location=?,email=?,employment_status=?,enabled=? WHERE id=?',[...$data,$id]);audit('employee_updated',$id);}
 });
 flash('Employee saved.');go('employees');
}
function submit_request(): never {
 $u=require_identity('employee');[$y,$q]=monday_report_request_period_input();$keys=requested_fields();
 if(($_POST['consent']??'')!=='yes')fail('Confirm the privacy notice before submitting.');
 $hash=hash('sha256',json($keys));
 $id=transactional(function()use($u,$y,$q,$keys,$hash){
  $e=one('SELECT * FROM employees WHERE id=? FOR UPDATE',[$u['id']]);
  if(!$e||!active_employee($e)||$e['email']!==$u['email']||(int)$e['access_version']!==(int)$u['access_version'])fail('Your account has changed. Sign in again.');
  if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=? AND is_open=1 FOR UPDATE',[$y,$q]))fail('This reporting period is not available.');
  $cfg=monday_report_config($y,$q,true);if(!$cfg)fail('This reporting period is not connected to Monday.');monday_report_confirmed_link($cfg,$e,true);
  if(one("SELECT id FROM requests WHERE employee_id=? AND report_year=? AND quarter=? AND request_hash=? AND status IN ('pending','processing','for_approval','email_failed')",[$u['id'],$y,$q,$hash]))fail('An identical request is already being processed. Contact HR if you need an update.');
  query('INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version) VALUES(?,?,?,?,?,?,?)',[$u['id'],$y,$q,json($keys),$hash,$e['email'],'1.1']);
  $id=(int)db()->lastInsertId();audit('request_submitted',(int)$u['id'],$id);hr_notice_enqueue($id);return $id;
 });
 $_SESSION['submission_receipt']=reference(['id'=>$id,'report_year'=>$y]);hr_notice_finish_submission($id);
}
// All authorized HR processing/approval roles can perform the single-step release.
// Hold the employee and request locks until SMTP accepts or fails; completed requests
// cannot be submitted again by double-clicking the verification button.
function release_identity(array $e): void {
 if(!active_employee($e)||empty($e['google_sub']))fail('Employee must have an active, matched Google account before release.');
 if((int)$e['access_version']!==ident($_POST['access_version']??null))fail('Employee email or access changed. Refresh and reverify before sending.');
 if(($_POST['verified']??'')!=='yes')fail('Confirm the employee identity, current registered email and record accuracy.');
}
function send_verified_request(): never {
 $u=require_identity('staff',['admin','processor','approver']);$id=ident($_POST['id']??null);
 $retry=field('action',40)==='retry_email';
 // Read Monday outside the write transaction, then revalidate the mapping and identity under locks.
 $prepared=$retry?null:monday_report_prepare_release($id);
 try{$result=brevo_with_send_guard(fn()=>transactional(function()use($u,$id,$retry,$prepared){
  [$r,$e]=locked_request($id);
  assert_state($r,$retry?['email_failed']:['pending','processing','for_approval']);
  assert_releasable_fields(decoded($r['requested']));
  release_identity($e);
  if($retry){
   if($r['verified_email']!==$e['email']||(int)$r['verified_version']!==(int)$e['access_version'])fail('Employee identity changed. HR must revalidate the request.');
   validated_snapshot($r);
   audit('email_retry',(int)$e['id'],$id);
  }else{
   $values=monday_report_release_values($prepared,$r,$e);
   $r['snapshot']=json($values);
   validated_snapshot($r);
   // Verification and approval are one authorized action; no new approval queue.
   query("UPDATE requests SET snapshot=?,verified_email=?,verified_version=?,processed_by=?,approved_by=?,remarks=NULL WHERE id=?",[$r['snapshot'],$e['email'],$e['access_version'],$u['id'],$u['id'],$id]);
   audit('records_verified',(int)$e['id'],$id,['fields'=>array_keys($values),'source'=>$prepared['report']?'monday':'manual','source_item'=>$prepared['report']['item_id']??null,'source_mapping'=>$prepared['config_key'],'blank_defaults'=>$prepared['report']['blank_defaults']??[]]);
   audit('release_approved',(int)$e['id'],$id,['mode'=>'single_step']);
  }
  try{send_release_email($e['email'],$r);}catch(Throwable $err){
   query("UPDATE requests SET status='email_failed',remarks='Email acceptance could not be confirmed. Check Brevo logs before retrying.' WHERE id=?",[$id]);
   audit('email_failed',(int)$e['id'],$id);return false;
  }
  query("UPDATE requests SET status='completed',sent_at=CURRENT_TIMESTAMP,remarks=NULL WHERE id=?",[$id]);
  audit('email_accepted',(int)$e['id'],$id,['recipient'=>$e['email'],'mode'=>'records_in_email']);
  audit('records_email_accepted',(int)$e['id'],$id,['recipient'=>$e['email']]);return true;
 }));}catch(BrevoCreditBlocked $err){flash($err->getMessage(),'error');go('request',['id'=>$id]);}
 flash($result?'Records verified, approved and sent to the registered email.':'Email acceptance was not confirmed. Check Brevo logs before retrying to avoid a duplicate email.',$result?'success':'error');go('request',['id'=>$id]);
}
// Old completed requests contain a portal link only. HR may explicitly send the
// original approved snapshot once in the new email format; never auto-resend.
function send_legacy_copy(): never {
 require_identity('staff',['admin','processor','approver']);$id=ident($_POST['id']??null);
 try{$result=brevo_with_send_guard(fn()=>transactional(function()use($id){
  [$r,$e]=locked_request($id);assert_state($r,['completed']);assert_releasable_fields(decoded($r['requested']));release_identity($e);
  if($r['verified_email']!==$e['email']||(int)$r['verified_version']!==(int)$e['access_version'])fail('The registered account has changed since the original release. Ask the employee to submit a new request.');
  if(one("SELECT id FROM audit_log WHERE request_id=? AND event='records_email_accepted' LIMIT 1",[$id]))fail('A records email has already been accepted for this request.');
  validated_snapshot($r);
  audit('legacy_email_requested',(int)$e['id'],$id);
  try{send_release_email($e['email'],$r);}catch(Throwable $err){audit('legacy_email_failed',(int)$e['id'],$id);return false;}
  audit('records_email_accepted',(int)$e['id'],$id,['recipient'=>$e['email'],'mode'=>'legacy_copy']);return true;
 }));}catch(BrevoCreditBlocked $err){flash($err->getMessage(),'error');go('request',['id'=>$id]);}
 flash($result?'Original verified records sent by email. Historical completion is unchanged.':'Email acceptance was not confirmed. Check Brevo logs before trying again.',$result?'success':'error');go('request',['id'=>$id]);
}
function change_request(string $act): never {
 $u=require_identity('staff',['admin','processor','approver']);$id=ident($_POST['id']??null);
 $reason=field('reason',500);if(!$reason)fail('Enter a reason.');
 transactional(function()use($id,$act,$reason){
  [$r,$e]=locked_request($id);
  assert_state($r,$act==='return'?['for_approval','email_failed']:['pending','processing','for_approval','email_failed']);
  $status=match($act){'return'=>'processing','reject'=>'rejected','cancel'=>'cancelled'};
  query('UPDATE requests SET status=?,remarks=?,snapshot=NULL,verified_email=NULL,verified_version=NULL,processed_by=NULL,approved_by=NULL WHERE id=?',[$status,$reason,$id]);
  audit('request_'.$act,(int)$e['id'],$id,['reason'=>$reason]);
 });
 flash('Request updated.');go('request',['id'=>$id]);
}
function save_quarterly(): never {
 $u=require_identity('staff',['admin','processor']);$id=ident($_POST['employee_id']??null);[$y,$q]=period_input();$vals=values_input(array_keys(labels()),false);if(!$vals)fail('Enter at least one record value.');
 transactional(function()use($u,$id,$y,$q,$vals){
  if(!one('SELECT id FROM employees WHERE id=? FOR UPDATE',[$id]))fail('Employee not found.');
  if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=? FOR UPDATE',[$y,$q]))fail('Create the period first in Settings.');
  if(monday_report_config($y,$q,true))fail('This reporting period uses Monday.com. Update the source board instead of manually saving values.');
  query('INSERT INTO quarterly_records(employee_id,report_year,quarter,record_values,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE record_values=VALUES(record_values),updated_by=VALUES(updated_by)',[$id,$y,$q,json($vals),$u['id']]);
  audit('quarterly_records_saved',$id,null,['year'=>$y,'quarter'=>$q,'fields'=>array_keys($vals)]);
 });
 flash('Quarterly records saved. Already-approved snapshots are unchanged.');go('quarterly',['employee_id'=>$id,'year'=>$y,'quarter'=>$q]);
}
function save_period(): never {
 require_identity('staff',['admin']);[$y,$q]=period_input();$open=isset($_POST['is_open'])?1:0;
 transactional(function()use($y,$q,$open){
  if($open){if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=? FOR UPDATE',[$y,$q]))fail('Create the period closed first, then configure its source.');monday_report_require_open_source($y,$q);}
  query('INSERT INTO periods(report_year,quarter,is_open) VALUES(?,?,?) ON DUPLICATE KEY UPDATE is_open=VALUES(is_open)',[$y,$q,$open]);audit('period_updated',null,null,['year'=>$y,'quarter'=>$q,'open'=>$open]);
 });
 flash('Reporting period saved.');if(($_POST['from']??'')==='reports')go('quarterly',['tab'=>'sources']);go('settings',['year'=>$y,'quarter'=>$q]);
}
function save_staff(): never {
 $u=require_identity('staff',['admin']);$id=field('id',16)===''?0:ident($_POST['id']);$email=email_value(field('email'));$role=field('role',20);$enabled=isset($_POST['enabled'])?1:0;
 if(!in_array($role,['admin','processor','approver'],true))fail('Select a valid role.');
 if($id===(int)$u['id'])fail('You cannot change your own HR account.');
 transactional(function()use($id,$email,$role,$enabled){
  if(!$id){query('INSERT INTO staff(email,role,enabled) VALUES(?,?,?)',[$email,$role,$enabled]);audit('staff_created',null,null,['staff_id'=>(int)db()->lastInsertId(),'role'=>$role]);return;}
  $old=one('SELECT * FROM staff WHERE id=? FOR UPDATE',[$id]);if(!$old)fail('HR account not found.');
  query('UPDATE staff SET email=?,role=?,enabled=?,google_sub=?,access_version=access_version+1 WHERE id=?',[$email,$role,$enabled,$old['email']===$email?$old['google_sub']:null,$id]);remember_revoke_staff($id);audit('staff_updated',null,null,['staff_id'=>$id,'role'=>$role,'enabled'=>$enabled]);
 });
 flash('HR account saved.');go('staff');
}
function export_employees(): never {
 require_identity('staff',['admin']);audit('employee_exported');
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="myrecords-employees.csv"');
 $f=fopen('php://output','w');$fields=['full_name','department','position','location','email','employment_status','enabled'];fputcsv($f,$fields,',','"','');
 foreach(all('SELECT full_name,department,position,location,email,employment_status,enabled FROM employees ORDER BY full_name') as $row){
  $values=array_map(function($v){$v=(string)$v;return preg_match('/^[=+\-@\t\r\n]/',$v)?"'".$v:$v;},array_values($row));fputcsv($f,$values,',','"','');
 }fclose($f);exit;
}
function handle_post(): never {
 check_csrf();$act=field('action',40);
 switch($act){
 case 'logout':$beforeLogout=$_SESSION['identity']??[];$logoutUser=identity();remember_revoke_current($beforeLogout);if($logoutUser){if($logoutUser['type']==='staff')hr_push_revoke_current($logoutUser);audit('logout');}$_SESSION=[];session_regenerate_id(true);go('home');
 case 'submit':submit_request();
 case 'employee_save':save_employee();
 case 'request_delete_preview':preview_deletion('requests');
 case 'deletion_confirm':confirm_deletion();
 case 'deletion_cancel':cancel_deletion();
 case 'monday_sync_now':monday_sync_now();
 case 'monday_sync_set_mode':monday_sync_set_mode();
 case 'monday_employee_preview':monday_employee_preview();
 case 'monday_employee_confirm':monday_employee_confirm();
 case 'monday_employee_cancel':monday_employee_cancel();
 case 'employee_export':export_employees();
 case 'verify_send':case 'retry_email':send_verified_request();
 case 'legacy_copy':send_legacy_copy();
 case 'return':case 'reject':case 'cancel':change_request($act);
 case 'monday_report_discover':monday_report_discover();
 case 'monday_report_save':monday_report_save();
 case 'monday_report_link_save':monday_report_link_save();
 case 'quarterly_save':save_quarterly();
 case 'period_save':save_period();
 case 'staff_save':save_staff();
 default:fail('Unknown action.');
 }
}
