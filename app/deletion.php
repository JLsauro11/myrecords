<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

// Permanent deletion is separate from cancellation and Monday sync.
function deletion_ids(mixed $raw,int $max=50): array {
 if(!is_array($raw)||!array_is_list($raw)||count($raw)<1||count($raw)>$max)fail('Select between 1 and '.$max.' records.');
 $ids=[];foreach($raw as $v){if(!is_int($v)&&!is_string($v))fail('Invalid deletion selection.');$ids[]=ident($v);}
 $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);return $ids;
}
function deletion_snapshot(string $kind,array $ids,bool $lock=false): array {
 $suffix=$lock?' FOR UPDATE':'';
 if($kind==='employee'){
  if(count($ids)!==1)fail('Select one employee.');
  $id=$ids[0];
  // Match the mapping-before-employee lock order used by Monday sync.
  try{$link=one('SELECT employee_id FROM monday_employee_links WHERE employee_id=?'.$suffix,[$id]);}
  catch(PDOException $e){if($e->getCode()==='42S02')fail('Complete the existing 1.2.0 Monday mapping database upgrade before deleting employees.');throw $e;}
  if($link)fail('This employee is linked to Monday.com. Disable or archive portal access instead; the source board is unchanged.');
  $e=one('SELECT * FROM employees WHERE id=?'.$suffix,[$id]);if(!$e)fail('Employee not found.');
  $requests=all('SELECT * FROM requests WHERE employee_id=? ORDER BY id'.$suffix,[$id]);
  $quarterly=all('SELECT * FROM quarterly_records WHERE employee_id=? ORDER BY report_year,quarter'.$suffix,[$id]);
  return ['employee'=>$e,'requests'=>$requests,'quarterly'=>$quarterly,'employees'=>[$e]];
 }
 if($kind!=='requests')fail('Invalid deletion target.');
 $ids=deletion_ids($ids);
 $placeholders=implode(',',array_fill(0,count($ids),'?'));
 $pre=all('SELECT id,employee_id FROM requests WHERE id IN ('.$placeholders.') ORDER BY id',$ids);
 if(count($pre)!==count($ids))fail('One or more selected requests no longer exist. Refresh the list.');
 $employeeIds=array_values(array_unique(array_map(fn($r)=>(int)$r['employee_id'],$pre)));sort($employeeIds,SORT_NUMERIC);
 $employees=[];
 // All other request writers lock the owning employee before the request.
 foreach($employeeIds as $id){$e=one('SELECT * FROM employees WHERE id=?'.$suffix,[$id]);if(!$e)fail('An employee record changed. Review the selection again.');$employees[]=$e;}
 $requests=all('SELECT * FROM requests WHERE id IN ('.$placeholders.') ORDER BY id'.$suffix,$ids);
 if(count($requests)!==count($ids))fail('One or more requests changed. Review the selection again.');
 $actual=array_map(fn($r)=>[(int)$r['id'],(int)$r['employee_id']],$requests);
 $expected=array_map(fn($r)=>[(int)$r['id'],(int)$r['employee_id']],$pre);
 if($actual!==$expected)fail('The selected request identities changed. Review again.');
 return ['employee'=>null,'requests'=>$requests,'quarterly'=>[],'employees'=>$employees];
}
function deletion_digest(string $kind,array $ids,array $snapshot): string {return hash('sha256',json([$kind,$ids,$snapshot]));}
function deletion_has_dependents(array $snapshot): bool {return count($snapshot['requests'])>0||count($snapshot['quarterly'])>0;}
function deletion_assert_consent(string $kind,array $snapshot,string $reason,bool $confirmed,bool $dependents): void {
 if(!in_array($kind,['employee','requests'],true)||trim($reason)===''||strlen($reason)>500||!$confirmed)fail('Enter a reason and confirm permanent deletion.');
 if($kind==='employee'&&deletion_has_dependents($snapshot)&&!$dependents)fail('Explicitly confirm deletion of the listed related requests and quarterly records.');
}
function deletion_preview_valid(mixed $p,array $u,int $now): bool {
 return is_array($p)&&($p['actor']??null)===(string)$u['id']&&is_int($p['time']??null)&&$p['time']<=$now&&$now-$p['time']<=600;
}
function deletion_back(string $kind,array $ids): never {
 if($kind==='employee'&&isset($ids[0]))go('employee',['id'=>$ids[0]]);
 if($kind==='employee')go('employees');
 go('requests');
}
function preview_deletion(string $kind): never {
 $u=require_identity('staff',['admin']);unset($_SESSION['deletion_preview']);
 $ids=[];
 try{
  $ids=$kind==='employee'?[ident($_POST['id']??null)]:deletion_ids($_POST['ids']??null);
  $s=deletion_snapshot($kind,$ids);
  $_SESSION['deletion_preview']=['actor'=>(string)$u['id'],'kind'=>$kind,'ids'=>$ids,'digest'=>deletion_digest($kind,$ids,$s),'time'=>time(),'nonce'=>bin2hex(random_bytes(24))];
 }catch(DomainException $e){flash($e->getMessage(),'error');deletion_back($kind,$ids);}
 go('delete_review');
}
// Called only inside a transaction with the snapshot re-read under locks.
function execute_deletion(string $kind,array $s,string $reason,bool $confirmed,bool $dependents): array {
 if(!db()->inTransaction())throw new RuntimeException('Deletion requires transaction');
 deletion_assert_consent($kind,$s,$reason,$confirmed,$dependents);
 $employee=$s['employee'];
 foreach($s['requests'] as $r){
  $id=(int)$r['id'];$employeeId=(int)$r['employee_id'];
  audit('request_deleted',$employeeId,$id,['reason'=>$reason,'reference'=>reference($r),'previous_status'=>$r['status'],'mail_accepted_at'=>$r['sent_at'],'mode'=>$kind==='employee'?'employee_cleanup':'request_delete']);
  if(query('DELETE FROM requests WHERE id=?',[$id])->rowCount()!==1)fail('A selected request changed. No deletion was saved.');
 }
 if($kind==='employee'){
  $id=(int)$employee['id'];
  $quarters=query('DELETE FROM quarterly_records WHERE employee_id=?',[$id])->rowCount();
  if($quarters!==count($s['quarterly']))fail('Related records changed. No deletion was saved.');
  audit('employee_deleted',$id,null,['reason'=>$reason,'requests_deleted'=>count($s['requests']),'quarterly_records_deleted'=>$quarters,'source'=>'unlinked_local_employee']);
  if(query('DELETE FROM employees WHERE id=?',[$id])->rowCount()!==1)fail('The employee changed. No deletion was saved.');
 }
 return ['requests'=>count($s['requests']),'quarterly'=>count($s['quarterly'])];
}
function confirm_deletion(): never {
 $u=require_identity('staff',['admin']);$p=$_SESSION['deletion_preview']??null;
 if(!deletion_preview_valid($p,$u,time())||!is_string($_POST['nonce']??null)||!hash_equals($p['nonce'],$_POST['nonce'])){
  unset($_SESSION['deletion_preview']);flash('Deletion review expired. Select the records again.','error');go('requests');
 }
 $reason=field('reason',500);$confirmed=($_POST['confirmed']??'')==='yes';$dependents=($_POST['delete_dependents']??'')==='yes';
 if($reason===''||!$confirmed){flash('Enter a reason and confirm permanent deletion.','error');go('delete_review');}
 $kind=$p['kind'];$ids=$p['ids'];
 try{
  $result=transactional(function()use($p,$kind,$ids,$reason,$confirmed,$dependents){
   $s=deletion_snapshot($kind,$ids,true);
   if(!hash_equals($p['digest'],deletion_digest($kind,$ids,$s)))fail('The selected records changed after review. Nothing was deleted. Select them again.');
   return execute_deletion($kind,$s,$reason,$confirmed,$dependents);
  });
 }catch(DomainException $e){
  unset($_SESSION['deletion_preview']);flash($e->getMessage(),'error');deletion_back($kind,$ids);
 }
 unset($_SESSION['deletion_preview'],$_SESSION['monday_employee_preview']);
 if($kind==='employee'){
  flash('Employee permanently deleted. '.$result['requests'].' requests and '.$result['quarterly'].' quarterly records removed. Audit trail retained.');go('employees');
 }
 flash($result['requests'].' request(s) permanently deleted. Employee accounts, quarterly records and audit history retained.');go('requests');
}
function cancel_deletion(): never {
 $u=require_identity('staff',['admin']);$p=$_SESSION['deletion_preview']??null;unset($_SESSION['deletion_preview']);
 if(deletion_preview_valid($p,$u,time()))deletion_back($p['kind'],$p['ids']);
 go('requests');
}
function view_deletion_review(array $u): void {
 $p=$_SESSION['deletion_preview']??null;
 if(!deletion_preview_valid($p,$u,time())){unset($_SESSION['deletion_preview']);flash('Deletion review expired. Select the records again.','error');go('requests');}
 $kind=$p['kind'];$ids=$p['ids'];
 try{
  $s=deletion_snapshot($kind,$ids);
  if(!hash_equals($p['digest'],deletion_digest($kind,$ids,$s)))fail('Records changed after review. Select them again.');
 }catch(DomainException $e){unset($_SESSION['deletion_preview']);flash($e->getMessage(),'error');deletion_back($kind,$ids);}
 $isEmployee=$kind==='employee';$title=$isEmployee?'Delete employee':'Delete '.count($s['requests']).' request(s)';
 start_page($title,$u,$isEmployee?'employees':'requests');heading($title,'Review exactly what will be permanently removed.');
 echo '<section class="card narrow delete-review"><div class="notice error"><strong>This action cannot be undone in MyRecords.</strong><br>Previously sent emails and Brevo usage cannot be reversed. The audit trail will be retained.</div>';
 if($isEmployee){
  $e=$s['employee'];echo '<h2>'.h($e['full_name']).'</h2><p class="muted">'.h($e['department']).' &middot; '.h($e['email']??'No registered email').'</p><div class="stats"><div class="stat"><span>Related requests</span><strong>'.count($s['requests']).'</strong></div><div class="stat"><span>Quarterly records</span><strong>'.count($s['quarterly']).'</strong></div></div><p class="muted">This is an unlinked local employee. Its portal access will end. The HR staff account and Monday.com board will not change. A future Monday sync can create a fresh employee account.</p>';
 }else echo '<p class="muted">Only the selected requests and their stored verification snapshots will be deleted. Employee profiles and quarterly source records remain unchanged.</p>';
 if($s['requests']){
  $employees=[];foreach($s['employees'] as $e)$employees[(int)$e['id']]=$e['full_name'];
  echo '<h2>Requests to remove</h2><div class="table-wrap"><table><thead><tr><th>Reference / employee</th><th>Status</th><th>Submitted</th></tr></thead><tbody>';
  foreach($s['requests'] as $r)echo '<tr><td><strong>'.h(reference($r)).'</strong><small>'.h($employees[(int)$r['employee_id']]??'').'</small></td><td>'.badge_state($r['status']).'</td><td>'.h($r['created_at']).'</td></tr>';
  echo '</tbody></table></div>';
 }
 if($isEmployee&&$s['quarterly']){
  echo '<h2 class="delete-subheading">Quarterly records to remove</h2><div class="table-wrap"><table><thead><tr><th>Period</th><th>Last updated</th></tr></thead><tbody>';
  foreach($s['quarterly'] as $r)echo '<tr><td>'.h(period_text($r)).'</td><td>'.h($r['updated_at']).'</td></tr>';echo '</tbody></table></div>';
 }
 echo '<hr>';begin_form('deletion_confirm','stack');hidden('nonce',$p['nonce']);text_area('reason','Reason for deletion',true);
 if($isEmployee&&deletion_has_dependents($s))check_field('delete_dependents','Also permanently delete all '.count($s['requests']).' related requests and '.count($s['quarterly']).' quarterly records listed above.',false,'yes',true);
 check_field('confirmed','I understand this is permanent and I am authorized to delete these records.',false,'yes',true);
 end_form($isEmployee?'Permanently delete employee':'Permanently delete selected requests','danger');
 begin_form('deletion_cancel','delete-cancel');end_form('Cancel','secondary');echo '</section>';finish_page($u);
}
