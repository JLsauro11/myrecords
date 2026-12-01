<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

// The scheduler and both manual sync paths share a database advisory lock.
// The state row is separate from employee records and is durable across sessions.
function monday_sync_state(bool $required=true): ?array {
 try{$state=one('SELECT * FROM monday_employee_sync_state WHERE id=1');}
 catch(PDOException $e){if($e->getCode()!=='42S02')throw $e;$state=null;}
 if(!$state&&$required)fail('Run database/upgrade-1.3.0.sql before using automatic or manual sync.');
 return $state;
}
function monday_sync_lock_name(): string {return 'myrecords-monday-'.substr(hash('sha256',config()['db_name']),0,40);}
function monday_sync_locked(callable $fn): mixed {
 $name=monday_sync_lock_name();$r=one('SELECT GET_LOCK(?,0) AS acquired',[$name]);
 if((int)($r['acquired']??0)!==1)fail('Another Monday sync or settings change is running. Try again shortly.');
 try{return $fn();}finally{try{one('SELECT RELEASE_LOCK(?) AS released',[$name]);}catch(Throwable $e){error_log('MyRecords: Monday sync lock release failed');}}
}
function monday_sync_run(string $mode,?array $preview=null,?callable $loadSource=null): ?array {
 if(!in_array($mode,['manual','automatic','reviewed'],true))fail('Invalid Monday sync mode.');
 monday_sync_state();
 return monday_sync_locked(function()use($mode,$preview,$loadSource){
  $state=monday_sync_state();
  if($mode==='automatic'){
   query('UPDATE monday_employee_sync_state SET last_cron_at=CURRENT_TIMESTAMP WHERE id=1');
   if(!(bool)$state['auto_enabled'])return null;
  }
  query("UPDATE monday_employee_sync_state SET last_attempt_at=CURRENT_TIMESTAMP,last_mode=?,last_status='running',last_error=NULL WHERE id=1",[$mode]);
  try{
   // No API call is made while holding employee row locks.
   $source=$loadSource!==null?$loadSource():monday_employee_source(config());
   return transactional(function()use($source,$preview,$mode){
    [$locals,$links]=monday_employee_local(true);$plan=monday_employee_plan($source,$locals,$links);
    if($preview!==null&&!hash_equals($preview['hash'],monday_employee_digest($source,$plan)))fail('Monday or local records changed since preview. Run a new preview before saving.');
    $counts=monday_employee_apply($source,$plan,$mode);
    $summary=['count'=>count($source['rows']),'results'=>$counts];
    // The successful state and all employee updates commit together.
    query("UPDATE monday_employee_sync_state SET last_success_at=CURRENT_TIMESTAMP,last_status='success',last_error=NULL,summary_json=? WHERE id=1",[json($summary)]);
    return $counts;
   });
  }catch(Throwable $e){
   $safe=$e instanceof DomainException?$e->getMessage():'Monday sync failed. No employee changes were saved. Check server/database configuration.';
   try{query("UPDATE monday_employee_sync_state SET last_status='failed',last_error=? WHERE id=1",[substr($safe,0,500)]);}catch(Throwable $ignored){error_log('MyRecords: unable to record Monday sync failure');}
   if(!($e instanceof DomainException))error_log('MyRecords: Monday sync failed ('.get_class($e).')');
   fail($safe);
  }
 });
}
function monday_sync_now(): never {
 require_identity('staff',['admin']);unset($_SESSION['monday_employee_preview']);
 try{$counts=monday_sync_run('manual');flash(monday_employee_sync_message($counts));}
 catch(DomainException $e){flash($e->getMessage(),'error');}
 go('employees',['tab'=>'sync']);
}
function monday_sync_set_mode(): never {
 require_identity('staff',['admin']);$mode=field('sync_mode',12);
 try{
  if(!in_array($mode,['manual','automatic'],true))fail('Choose a valid sync mode.');
  monday_sync_locked(function()use($mode){
   monday_sync_state();if($mode==='automatic')monday_employee_settings(config());
   transactional(function()use($mode){
    query('UPDATE monday_employee_sync_state SET auto_enabled=? WHERE id=1',[$mode==='automatic'?1:0]);
    audit('employee_monday_sync_mode',null,null,['mode'=>$mode]);
   });
  });
  flash($mode==='automatic'?'Automatic mode enabled. The server cron job must be configured and running.':'Manual mode enabled. Scheduled runs will skip employee updates.');
 }catch(DomainException $e){flash($e->getMessage(),'error');}
 go('employee_sync');
}
function monday_sync_time(mixed $value): string {
 if(!is_string($value)||$value==='')return 'Not yet';
 $t=strtotime($value);return $t===false?'Not yet':date('M j, Y g:i A',$t).' PHT';
}
function monday_sync_health(mixed $value,int $now): string {
 if(!is_string($value)||$value==='')return 'not_detected';
 $t=strtotime($value);if($t===false||$t>$now+15)return 'not_detected';
 $age=max(0,$now-$t);
 return $age<=180?'healthy':($age<600?'delayed':'offline');
}
function monday_sync_cron_active(mixed $value,int $now): bool {return monday_sync_health($value,$now)==='healthy';}
function monday_sync_status_data(array $s,int $now): array {
 $auto=(bool)$s['auto_enabled'];$health=monday_sync_health($s['last_cron_at'],$now);
 $labels=['healthy'=>'Scheduler active','delayed'=>'Scheduler delayed','offline'=>'Scheduler not responding','not_detected'=>'Scheduler not detected'];
 $successHealth=monday_sync_health($s['last_success_at'],$now);
 $message='';
 if($auto&&$health!=='healthy')$message='Scheduled heartbeat is missing or delayed. Check the one-minute Hostinger cron job. Sync Now remains available.';
 elseif($auto&&$successHealth!=='healthy')$message='Scheduler is active, but no recent successful sync was recorded. Check Monday API and the last attempt.';
 elseif(!$auto)$message='Manual mode: scheduled runs do not call Monday. Sync Now fetches current data.';
 $c=$s['summary_json']?decoded($s['summary_json']):[];
 $r=$c['results']??[];
 return ['mode'=>$auto?'Auto Sync':'Manual Sync','health'=>$health,'scheduler'=>$labels[$health],'last_success'=>monday_sync_time($s['last_success_at']),'last_attempt'=>monday_sync_time($s['last_attempt_at']),'heartbeat'=>monday_sync_time($s['last_cron_at']),'status'=>$s['last_status'],'message'=>$message,'error'=>$s['last_status']==='failed'?($s['last_error']??'Last sync failed.'):'','result'=>$c?'Last successful result: '.($c['count']??0).' source employees · '.($r['create']??0).' added · '.($r['update']??0).' updated · '.($r['email_changed']??0).' email changes · '.($r['review']??0).' need review':'No successful sync recorded.'];
}
function monday_sync_status_endpoint(): never {
 header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
 if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);echo json(['status'=>'unavailable']);exit;}
 try{
  $last=$_SESSION['identity']['last']??null;require_identity('staff',['admin']);
  if(is_int($last))$_SESSION['identity']['last']=$last;
  $s=monday_sync_state(false);if(!$s)fail('Setup required.');
  echo json(monday_sync_status_data($s,time()));
 }catch(DomainException $e){http_response_code(403);echo json(['status'=>'unavailable']);}
 catch(Throwable $e){http_response_code(503);echo json(['status'=>'unavailable']);}
 exit;
}
function monday_sync_panel(bool $settings=false): void {
 $s=monday_sync_state(false);
 echo '<section class="card sync-card"><div class="between"><div><h2>Monday.com Employee Sync</h2><p class="muted">Employee name, designation, department and registered email.</p></div>';
 if(!$s){echo '<span class="pill">Setup required</span></div><div class="notice">Run database/upgrade-1.3.0.sql in the existing MyRecords database to enable Auto Sync and Sync Now.</div></section>';return;}
 $auto=(bool)$s['auto_enabled'];$d=monday_sync_status_data($s,time());
 echo '<span class="pill" id="sync-mode-label">'.h($d['mode']).'</span></div>';
 echo '<div id="sync-monitor" data-health="'.h($d['health']).'"><div class="sync-health"><span class="health-dot"></span><strong id="sync-health-label">'.h($d['scheduler']).'</strong></div>';
 echo '<div class="sync-meta"><div><small>Last successful sync</small><strong id="sync-last-success">'.h($d['last_success']).'</strong></div><div><small>Last attempt</small><strong id="sync-last-attempt">'.h($d['last_attempt']).'</strong></div><div><small>Scheduler heartbeat</small><strong id="sync-heartbeat">'.h($d['heartbeat']).'</strong></div></div>';
 echo '<p id="sync-monitor-message" class="muted"'.($d['message']===''?' hidden':'').'>'.h($d['message']).'</p>';
 echo '<div id="sync-monitor-error" role="status" class="notice error"'.($d['error']===''?' hidden':'').'>'.h($d['error']).'</div>';
 echo '<p id="sync-result" class="muted sync-result">'.h($d['result']).'</p></div>';
 echo '<div class="sync-actions">';
 begin_form('monday_sync_now');end_form('Sync Now');
 if(!$settings)echo link_to('employee_sync','Sync Settings / Preview',[],'secondary');
 echo '</div>';
 if($settings){
  echo '<hr><p class="muted">Auto Sync requires a server cron job. Changing a linked employee email in Monday updates the registered address, clears the old Google binding and requires new verification of pending requests. Restrict Monday email-column edit permissions to authorized HR staff; verify mailbox ownership before changes. This portal cannot change Monday board permissions.</p>';
  begin_form('monday_sync_set_mode','filters');select_field('sync_mode','Sync mode',['manual'=>'Manual Sync','automatic'=>'Auto Sync (every 1 minute)'],$auto?'automatic':'manual',true);end_form('Save mode','secondary');
 }
 echo '</section>';
}
