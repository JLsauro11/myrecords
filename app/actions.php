<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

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
 $name=field('full_name',180);$department=field('department',120);$company=field('company',120);$status=field('employment_status',20);
 if(!$name||!$department||!$company||!in_array($status,['Active','Resigned','Terminated','Archived'],true))fail('Complete employee name, company, department and status.');
 return [$name,$company,$department,field('position',120),field('location',120),email_value(field('email'),true),$status,isset($_POST['enabled'])?1:0];
}
function save_employee(): never {
 require_identity('staff',['admin']);$data=employee_input();$id=field('id',16)===''?0:ident($_POST['id']);
 transactional(function()use($id,$data){
  if(!$id){
   query('INSERT INTO employees(full_name,company,department,position,location,email,employment_status,enabled) VALUES(?,?,?,?,?,?,?,?)',$data);
   audit('employee_created',(int)db()->lastInsertId());return;
  }
  $old=one('SELECT * FROM employees WHERE id=? FOR UPDATE',[$id]);if(!$old)fail('Employee not found.');
  $emailChanged=$old['email']!==$data[5];
  $accessChanged=$emailChanged||$old['employment_status']!==$data[6]||(int)$old['enabled']!==$data[7];
  $reason=field('reason',500);if($accessChanged&&$reason==='')fail('Enter a reason for changing email or access.');
  if($accessChanged){
   query('UPDATE employees SET full_name=?,company=?,department=?,position=?,location=?,email=?,employment_status=?,enabled=?,google_sub=?,access_version=access_version+1 WHERE id=?',[...$data,$emailChanged?null:$old['google_sub'],$id]);
   invalidate_employee($id);
   audit($emailChanged?'employee_email_changed':'employee_access_changed',$id,null,['old_email'=>$old['email'],'new_email'=>$data[5],'reason'=>$reason]);
  }else{query('UPDATE employees SET full_name=?,company=?,department=?,position=?,location=?,email=?,employment_status=?,enabled=? WHERE id=?',[...$data,$id]);audit('employee_updated',$id);}
 });
 flash('Employee saved.');go('employees');
}
function import_employees(): never {
 require_identity('staff',['admin']);
 $file=$_FILES['csv']??null;if(!$file||$file['error']!==UPLOAD_ERR_OK||$file['size']>1048576||!is_uploaded_file($file['tmp_name']))fail('Upload a CSV file under 1 MB.');
 $f=fopen($file['tmp_name'],'r');if(!$f)fail('Cannot open CSV.');
 $rows=[];$header=fgetcsv($f,0,',','"','');
 if($header)$header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
 if($header!==['full_name','company','department','position','location','email']){fclose($f);fail('Use the exact CSV template headers.');}
 try{while(($row=fgetcsv($f,0,',','"',''))!==false){
  if($row===[null])continue;
  if(count($row)!==6||count($rows)>=1000)fail('CSV must contain six columns and at most 1,000 employees.');
  $row=array_map(fn($x)=>trim((string)$x),$row);
  if(!$row[0]||!$row[1]||!$row[2]||strlen($row[0])>180||max(strlen($row[1]),strlen($row[2]),strlen($row[3]),strlen($row[4]))>120)fail('Invalid employee details on CSV row '.(count($rows)+2).'.');
  $row[5]=email_value($row[5],true);$rows[]=$row;
 }}finally{fclose($f);}
 if(!$rows)fail('CSV is empty.');
 transactional(function()use($rows){foreach($rows as $row){query('INSERT INTO employees(full_name,company,department,position,location,email) VALUES(?,?,?,?,?,?)',$row);audit('employee_imported',(int)db()->lastInsertId());}});
 flash(count($rows).' employees imported.');go('employees');
}
function submit_request(): never {
 $u=require_identity('employee');[$y,$q]=period_input();$keys=requested_fields();
 if(($_POST['consent']??'')!=='yes')fail('Confirm the privacy notice before submitting.');
 $hash=hash('sha256',json($keys));
 $id=transactional(function()use($u,$y,$q,$keys,$hash){
  $e=one('SELECT * FROM employees WHERE id=? FOR UPDATE',[$u['id']]);
  if(!$e||!active_employee($e)||$e['email']!==$u['email']||(int)$e['access_version']!==(int)$u['access_version'])fail('Your account has changed. Sign in again.');
  if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=? AND is_open=1 FOR UPDATE',[$y,$q]))fail('This reporting period is not available.');
  if(one("SELECT id FROM requests WHERE employee_id=? AND report_year=? AND quarter=? AND request_hash=? AND status IN ('pending','processing','for_approval','email_failed')",[$u['id'],$y,$q,$hash]))fail('An identical request is already being processed. Contact HR if you need an update.');
  query('INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version) VALUES(?,?,?,?,?,?,?)',[$u['id'],$y,$q,json($keys),$hash,$e['email'],'1.1']);
  $id=(int)db()->lastInsertId();audit('request_submitted',(int)$u['id'],$id);return $id;
 });
 $_SESSION['submission_receipt']=reference(['id'=>$id,'report_year'=>$y]);go('submitted');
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
 $result=transactional(function()use($u,$id,$retry){
  [$r,$e]=locked_request($id);
  assert_state($r,$retry?['email_failed']:['pending','processing','for_approval']);
  release_identity($e);
  if($retry){
   if($r['verified_email']!==$e['email']||(int)$r['verified_version']!==(int)$e['access_version'])fail('Employee identity changed. HR must revalidate the request.');
   validated_snapshot($r);
   audit('email_retry',(int)$e['id'],$id);
  }else{
   $values=values_input(decoded($r['requested']),true);
   $r['snapshot']=json($values);
   validated_snapshot($r);
   // Verification and approval are one authorized action; no new approval queue.
   query("UPDATE requests SET snapshot=?,verified_email=?,verified_version=?,processed_by=?,approved_by=?,remarks=NULL WHERE id=?",[$r['snapshot'],$e['email'],$e['access_version'],$u['id'],$u['id'],$id]);
   audit('records_verified',(int)$e['id'],$id,['fields'=>array_keys($values)]);
   audit('release_approved',(int)$e['id'],$id,['mode'=>'single_step']);
  }
  try{send_release_email($e['email'],$r);}catch(Throwable $err){
   query("UPDATE requests SET status='email_failed',remarks='Email acceptance could not be confirmed. Check Brevo logs before retrying.' WHERE id=?",[$id]);
   audit('email_failed',(int)$e['id'],$id);return false;
  }
  query("UPDATE requests SET status='completed',sent_at=CURRENT_TIMESTAMP,remarks=NULL WHERE id=?",[$id]);
  audit('email_accepted',(int)$e['id'],$id,['recipient'=>$e['email'],'mode'=>'records_in_email']);
  audit('records_email_accepted',(int)$e['id'],$id,['recipient'=>$e['email']]);return true;
 });
 flash($result?'Records verified, approved and sent to the registered email.':'Email acceptance was not confirmed. Check Brevo logs before retrying to avoid a duplicate email.',$result?'success':'error');go('request',['id'=>$id]);
}
// Old completed requests contain a portal link only. HR may explicitly send the
// original approved snapshot once in the new email format; never auto-resend.
function send_legacy_copy(): never {
 require_identity('staff',['admin','processor','approver']);$id=ident($_POST['id']??null);
 $result=transactional(function()use($id){
  [$r,$e]=locked_request($id);assert_state($r,['completed']);release_identity($e);
  if($r['verified_email']!==$e['email']||(int)$r['verified_version']!==(int)$e['access_version'])fail('The registered account has changed since the original release. Ask the employee to submit a new request.');
  if(one("SELECT id FROM audit_log WHERE request_id=? AND event='records_email_accepted' LIMIT 1",[$id]))fail('A records email has already been accepted for this request.');
  validated_snapshot($r);
  audit('legacy_email_requested',(int)$e['id'],$id);
  try{send_release_email($e['email'],$r);}catch(Throwable $err){audit('legacy_email_failed',(int)$e['id'],$id);return false;}
  audit('records_email_accepted',(int)$e['id'],$id,['recipient'=>$e['email'],'mode'=>'legacy_copy']);return true;
 });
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
  if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=?',[$y,$q]))fail('Create the period first in Settings.');
  query('INSERT INTO quarterly_records(employee_id,report_year,quarter,record_values,updated_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE record_values=VALUES(record_values),updated_by=VALUES(updated_by)',[$id,$y,$q,json($vals),$u['id']]);
  audit('quarterly_records_saved',$id,null,['year'=>$y,'quarter'=>$q,'fields'=>array_keys($vals)]);
 });
 flash('Quarterly records saved. Already-approved snapshots are unchanged.');go('quarterly',['employee_id'=>$id,'year'=>$y,'quarter'=>$q]);
}
function save_period(): never {
 require_identity('staff',['admin']);[$y,$q]=period_input();$open=isset($_POST['is_open'])?1:0;
 transactional(function()use($y,$q,$open){query('INSERT INTO periods(report_year,quarter,is_open) VALUES(?,?,?) ON DUPLICATE KEY UPDATE is_open=VALUES(is_open)',[$y,$q,$open]);audit('period_updated',null,null,['year'=>$y,'quarter'=>$q,'open'=>$open]);});
 flash('Reporting period saved.');go('settings');
}
function save_staff(): never {
 $u=require_identity('staff',['admin']);$id=field('id',16)===''?0:ident($_POST['id']);$email=email_value(field('email'));$role=field('role',20);$enabled=isset($_POST['enabled'])?1:0;
 if(!in_array($role,['admin','processor','approver'],true))fail('Select a valid role.');
 if($id===(int)$u['id'])fail('You cannot change your own HR account.');
 transactional(function()use($id,$email,$role,$enabled){
  if(!$id){query('INSERT INTO staff(email,role,enabled) VALUES(?,?,?)',[$email,$role,$enabled]);audit('staff_created',null,null,['staff_id'=>(int)db()->lastInsertId(),'role'=>$role]);return;}
  $old=one('SELECT * FROM staff WHERE id=? FOR UPDATE',[$id]);if(!$old)fail('HR account not found.');
  query('UPDATE staff SET email=?,role=?,enabled=?,google_sub=?,access_version=access_version+1 WHERE id=?',[$email,$role,$enabled,$old['email']===$email?$old['google_sub']:null,$id]);audit('staff_updated',null,null,['staff_id'=>$id,'role'=>$role,'enabled'=>$enabled]);
 });
 flash('HR account saved.');go('staff');
}
function export_employees(): never {
 require_identity('staff',['admin']);audit('employee_exported');
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="myrecords-employees.csv"');
 $f=fopen('php://output','w');$fields=['full_name','company','department','position','location','email','employment_status','enabled'];fputcsv($f,$fields,',','"','');
 foreach(all('SELECT full_name,company,department,position,location,email,employment_status,enabled FROM employees ORDER BY full_name') as $row){
  $values=array_map(function($v){$v=(string)$v;return preg_match('/^[=+\-@\t\r\n]/',$v)?"'".$v:$v;},array_values($row));fputcsv($f,$values,',','"','');
 }fclose($f);exit;
}
function handle_post(): never {
 check_csrf();$act=field('action',40);
 switch($act){
 case 'logout':if(identity())audit('logout');$_SESSION=[];session_regenerate_id(true);go('home');
 case 'submit':submit_request();
 case 'employee_save':save_employee();
 case 'employee_import':import_employees();
 case 'employee_export':export_employees();
 case 'verify_send':case 'retry_email':send_verified_request();
 case 'legacy_copy':send_legacy_copy();
 case 'return':case 'reject':case 'cancel':change_request($act);
 case 'quarterly_save':save_quarterly();
 case 'period_save':save_period();
 case 'staff_save':save_staff();
 default:fail('Unknown action.');
 }
}
