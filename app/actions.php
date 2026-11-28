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
  if(one("SELECT id FROM requests WHERE employee_id=? AND report_year=? AND quarter=? AND request_hash=? AND status IN ('pending','processing','for_approval','email_failed')",[$u['id'],$y,$q,$hash]))fail('An identical request is already being processed. Check My Requests.');
  query('INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version) VALUES(?,?,?,?,?,?,?)',[$u['id'],$y,$q,json($keys),$hash,$e['email'],'1.0']);
  $id=(int)db()->lastInsertId();audit('request_submitted',(int)$u['id'],$id);return $id;
 });
 flash('Request successfully submitted. HR will verify your records.');go('history');
}
function process_request(string $act): never {
 $u=require_identity('staff',['admin','processor']);$id=ident($_POST['id']??null);
 transactional(function()use($u,$id,$act){
  [$r,$e]=locked_request($id);assert_state($r,['pending','processing']);
  if($act==='start'){query("UPDATE requests SET status='processing' WHERE id=?",[$id]);audit('processing_started',(int)$e['id'],$id);return;}
  if(!active_employee($e))fail('Employee account is not active. Verify the masterlist.');
  if(($_POST['verified']??'')!=='yes')fail('Confirm identity, email and record accuracy.');
  $values=values_input(decoded($r['requested']),true);
  query("UPDATE requests SET status='for_approval',snapshot=?,verified_email=?,verified_version=?,processed_by=?,approved_by=NULL,remarks=NULL WHERE id=?",[json($values),$e['email'],$e['access_version'],$u['id'],$id]);
  audit('records_verified',(int)$e['id'],$id,['fields'=>array_keys($values)]);
 });
 flash($act==='start'?'Request processing started.':'Records verified and submitted for approval.');go('request',['id'=>$id]);
}
function send_request(): never {
 $u=require_identity('staff',['admin','approver']);$id=ident($_POST['id']??null);
 $result=transactional(function()use($u,$id){
  [$r,$e]=locked_request($id);assert_state($r,['for_approval','email_failed']);
  if(!active_employee($e)||$r['verified_email']!==$e['email']||(int)$r['verified_version']!==(int)$e['access_version']||!$r['snapshot'])fail('Employee identity changed. HR must revalidate the request.');
  $values=decoded($r['snapshot']);if(count($values)!==count(decoded($r['requested']))||array_diff(decoded($r['requested']),array_keys($values)))fail('The record snapshot is incomplete.');
  if(($_POST['approved']??'')!=='yes')fail('Confirm final review before sending.');
  query('UPDATE requests SET approved_by=? WHERE id=?',[$u['id'],$id]);
  // Lock identity through SMTP acceptance to prevent concurrent email changes.
  audit('release_approved',(int)$e['id'],$id);
  try{send_release_email($e['email'],$r);}catch(Throwable $err){
   query("UPDATE requests SET status='email_failed',remarks='Email service could not confirm acceptance. HR may retry.' WHERE id=?",[$id]);
   audit('email_failed',(int)$e['id'],$id);return false;
  }
  query("UPDATE requests SET status='completed',sent_at=CURRENT_TIMESTAMP,remarks=NULL WHERE id=?",[$id]);
  audit('email_accepted',(int)$e['id'],$id,['recipient'=>$e['email']]);return true;
 });
 flash($result?'Records approved and email accepted by the mail server.':'Email not confirmed. Request remains Email Failed; check SMTP configuration and retry.',$result?'success':'error');go('request',['id'=>$id]);
}
function change_request(string $act): never {
 $id=ident($_POST['id']??null);$u=identity();if(!$u)fail('Sign in first.');
 $reason=field('reason',500);if(!$reason)fail('Enter a reason.');
 transactional(function()use($id,$act,$u,$reason){
  [$r,$e]=locked_request($id);
  if($u['type']==='employee'){if(!active_employee($e)||(int)$e['access_version']!==(int)$u['access_version']||$e['email']!==$u['email'])fail('Your account changed. Sign in again.');if($act!=='cancel'||(int)$r['employee_id']!==(int)$u['id']||$r['status']!=='pending')fail('Only your own pending request can be cancelled.');}
  else{
   if(!in_array($u['role'],['admin','processor','approver'],true))fail('Not authorized.');
   if($act==='return'&&!in_array($u['role'],['admin','approver'],true))fail('Not authorized.');
   assert_state($r,$act==='return'?['for_approval','email_failed']:['pending','processing','for_approval','email_failed']);
  }
  $status=match($act){'return'=>'processing','reject'=>'rejected','cancel'=>'cancelled'};
  query('UPDATE requests SET status=?,remarks=?,snapshot=NULL,verified_email=NULL,verified_version=NULL,processed_by=NULL,approved_by=NULL WHERE id=?',[$status,$reason,$id]);
  audit('request_'.$act,(int)$e['id'],$id,['reason'=>$reason]);
 });
 flash('Request updated.');go($u['type']==='staff'?'request':'history',$u['type']==='staff'?['id'=>$id]:[]);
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
 case 'start':case 'verify':process_request($act);
 case 'send':send_request();
 case 'return':case 'reject':case 'cancel':change_request($act);
 case 'quarterly_save':save_quarterly();
 case 'period_save':save_period();
 case 'staff_save':save_staff();
 default:fail('Unknown action.');
 }
}
