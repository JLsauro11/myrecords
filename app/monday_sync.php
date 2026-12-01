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
 go('employees');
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
function monday_sync_cron_active(mixed $value,int $now): bool {
 if(!is_string($value)||$value==='')return false;$t=strtotime($value);
 return $t!==false&&$t<=$now&&$now-$t<=900;
}
function monday_sync_panel(bool $settings=false): void {
 $s=monday_sync_state(false);
 echo '<section class="card sync-card"><div class="between"><div><h2>Monday.com Employee Sync</h2><p class="muted">Employee name, designation, department and registered email.</p></div>';
 if(!$s){echo '<span class="pill">Setup required</span></div><div class="notice">Run database/upgrade-1.3.0.sql in the existing MyRecords database to enable Auto Sync and Sync Now.</div></section>';return;}
 $auto=(bool)$s['auto_enabled'];$heartbeat=monday_sync_cron_active($s['last_cron_at'],time());
 echo '<span class="pill '.($auto&&$heartbeat?'state-completed':'').'">'.($auto?($heartbeat?'Auto Sync on':'Auto Sync &middot; scheduler not detected'):'Manual Sync').'</span></div>';
 echo '<div class="sync-meta"><div><small>Last successful sync</small><strong>'.h(monday_sync_time($s['last_success_at'])).'</strong></div><div><small>Last attempt</small><strong>'.h(monday_sync_time($s['last_attempt_at'])).'</strong></div><div><small>Scheduler heartbeat</small><strong>'.h(monday_sync_time($s['last_cron_at'])).'</strong></div></div>';
 if($s['last_status']==='failed')echo '<div class="notice error">'.h($s['last_error']??'Last sync failed.').'</div>';
 elseif($s['last_status']==='running')echo '<div class="notice">Last attempt is marked running. If no new heartbeat appears, check the server scheduler.</div>';
 if($s['summary_json']){
  $summary=decoded($s['summary_json']);$c=$summary['results']??[];
  echo '<p class="muted sync-result">Last successful result: '.h($summary['count']??0).' source employees &middot; '.h($c['create']??0).' added &middot; '.h($c['update']??0).' updated &middot; '.h($c['email_changed']??0).' email changes &middot; '.h($c['review']??0).' need review</p>';
 }
 if($auto&&!$heartbeat)echo '<p class="muted">Configure the Hostinger PHP cron job to run app/cron_monday_employees.php every five minutes. Sync Now remains available.</p>';
 echo '<div class="sync-actions">';
 begin_form('monday_sync_now');end_form('Sync Now');
 if(!$settings)echo link_to('employee_sync','Sync Settings / Preview',[],'secondary');
 echo '</div>';
 if($settings){
  echo '<hr><p class="muted">Auto Sync requires a server cron job. Changing a linked employee email in Monday updates the registered address, clears the old Google binding and requires new verification of pending requests. Only authorized HR staff should edit the source email.</p>';
  begin_form('monday_sync_set_mode','filters');select_field('sync_mode','Sync mode',['manual'=>'Manual Sync','automatic'=>'Auto Sync (every 5 minutes)'],$auto?'automatic':'manual',true);end_form('Save mode','secondary');
 }
 echo '</section>';
}
