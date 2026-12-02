<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

// These thresholds govern the Free daily allowance; paid plans are not
// represented as daily limits. An unknown balance is never treated as zero.
function brevo_credit_level(array $usage): string {
 $status=$usage['status']??'';
 if($status==='not_brevo')return 'not_brevo';
 if($status==='daily'){
  $n=$usage['remaining']??null;$limit=$usage['limit']??null;$used=$usage['used']??null;
  if(!is_int($n)||!is_int($limit)||!is_int($used)||$limit!==BREVO_FREE_DAILY_LIMIT||$n<0||$used<0||$n+$used!==$limit)return 'unknown';
  return $n===0?'exhausted':($n<=10?'critical':($n<=30?'low':'available'));
 }
 if($status==='other_plan'&&is_array($usage['balances']??null)&&$usage['balances']){
  $positive=false;
  foreach($usage['balances'] as $b){
   if(!is_array($b)||!is_int($b['remaining']??null)||$b['remaining']<0)return 'unknown';
   if($b['remaining']>0)$positive=true;
  }
  return $positive?'available':'exhausted';
 }
 return 'unknown';
}
function brevo_credit_transition(string $before,string $after): ?string {
 if($after==='exhausted'&&$before!=='exhausted')return 'exhausted';
 if($before==='exhausted'&&in_array($after,['available','low','critical'],true))return 'restored';
 if(in_array($after,['low','critical'],true)&&in_array($before,['unknown','available'],true))return 'low';
 return null;
}
function hr_credit_ready(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 try{return $ready=(int)one("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('hr_credit_state','hr_credit_events','hr_credit_reads','hr_credit_push_jobs')")['n']===4;}
 catch(Throwable $e){return $ready=false;}
}
function hr_credit_observe(array $usage,string $accountKey): void {
 if(($usage['status']??null)!=='daily'||!is_int($usage['checked_at']??null)||$usage['checked_at']<=0||!hr_credit_ready())return;
 $level=brevo_credit_level($usage);
 if($level==='unknown'||db()->inTransaction())return;
 $observed=is_int($usage['observed_at']??null)?$usage['observed_at']:$usage['checked_at']*1000000;
 // Serialize observations and deduplicate across staff, cron and manual refresh.
 transactional(function()use($usage,$level,$accountKey,$observed){
  $old=one('SELECT * FROM hr_credit_state WHERE id=1 FOR UPDATE');
  if(!$old)return;
  $same=hash_equals($old['account_key'],$accountKey);
  if($same&&(int)$old['observed_at']>=$observed)return;
  $kind=brevo_credit_transition($same?$old['last_level']:'unknown',$level);
  query('UPDATE hr_credit_state SET account_key=?,last_level=?,observed_at=? WHERE id=1',[$accountKey,$level,$observed]);
  if(!$kind)return;
  query('INSERT INTO hr_credit_events(kind,remaining) VALUES(?,?)',[$kind,$usage['remaining']]);
  $id=(int)db()->lastInsertId();
  query('INSERT INTO hr_credit_push_jobs(endpoint_hash,event_id) SELECT s.endpoint_hash,? FROM hr_push_subscriptions s JOIN staff h ON h.id=s.staff_id AND h.enabled=1 AND h.access_version=s.access_version',[$id]);
 });
}
function brevo_monitored_usage(array $c,?int $maxAge=null): array {
 $usage=brevo_account_usage($c,$maxAge);
 try{
  $accountKey=hash('sha256',json([$c['base_url']??'',strtolower(trim((string)($c['smtp_user']??'')))]));
  hr_credit_observe($usage,$accountKey);
 }catch(Throwable $e){error_log('MyRecords: email credit notification unavailable');}
 return $usage;
}
function hr_credit_feed(int $staffId): array {
 $empty=['total'=>0,'unread'=>0,'items'=>[],'unread_items'=>[]];
 if(!hr_credit_ready())return $empty;
 $counts=one('SELECT COUNT(*) AS total,COALESCE(SUM(v.event_id IS NULL),0) AS unread FROM hr_credit_events n LEFT JOIN hr_credit_reads v ON v.event_id=n.id AND v.staff_id=?',[$staffId]);
 $select='SELECT n.id,n.kind,n.remaining,n.created_at,(v.event_id IS NULL) AS unread FROM hr_credit_events n LEFT JOIN hr_credit_reads v ON v.event_id=n.id AND v.staff_id=?';
 $map=fn($r)=>['id'=>'credit:'.$r['id'],'kind'=>'credit_'.$r['kind'],'remaining'=>(int)$r['remaining'],'created_at'=>$r['created_at'],'unread'=>(bool)$r['unread']];
 return ['total'=>(int)$counts['total'],'unread'=>(int)$counts['unread'],'items'=>array_map($map,all($select.' ORDER BY n.created_at DESC,n.id DESC LIMIT 20',[$staffId])),'unread_items'=>array_map($map,all($select.' WHERE v.event_id IS NULL ORDER BY n.created_at DESC,n.id DESC LIMIT 20',[$staffId]))];
}
function hr_credit_read(int $staffId,?int $id=null): void {
 if(!hr_credit_ready())return;
 if($id===null)query('INSERT IGNORE INTO hr_credit_reads(staff_id,event_id) SELECT ?,id FROM hr_credit_events',[$staffId]);
 else query('INSERT IGNORE INTO hr_credit_reads(staff_id,event_id) SELECT ?,id FROM hr_credit_events WHERE id=?',[$staffId,$id]);
}
// Called by the existing push worker under its shared lock. No email queue,
// no employee data in OS alerts, and no second scheduler.
function hr_credit_push_run(?callable $transport,float $deadline): array {
 $result=['accepted'=>0,'retry'=>0,'removed'=>0];
 if(!hr_credit_ready())return $result;
 query('DELETE FROM hr_credit_push_jobs WHERE created_at<DATE_SUB(NOW(),INTERVAL 24 HOUR) OR attempts>=5');
 query('DELETE j FROM hr_credit_push_jobs j JOIN hr_push_subscriptions s ON s.endpoint_hash=j.endpoint_hash JOIN hr_credit_reads v ON v.staff_id=s.staff_id AND v.event_id=j.event_id');
 $jobs=all('SELECT endpoint_hash,event_id FROM hr_credit_push_jobs WHERE next_attempt_at<=NOW() AND attempts<5 ORDER BY next_attempt_at,event_id,endpoint_hash LIMIT 12');
 $key=$jobs?hr_push_key(false):null;
 if(!$key)return $result;
 foreach($jobs as $j){
  $left=(int)floor(($deadline-microtime(true))*1000);
  if($left<100)break;
  $r=one('SELECT s.endpoint,j.attempts FROM hr_credit_push_jobs j JOIN hr_push_subscriptions s ON s.endpoint_hash=j.endpoint_hash JOIN staff h ON h.id=s.staff_id AND h.enabled=1 AND h.access_version=s.access_version LEFT JOIN hr_credit_reads v ON v.staff_id=s.staff_id AND v.event_id=j.event_id WHERE j.endpoint_hash=? AND j.event_id=? AND j.next_attempt_at<=NOW() AND j.attempts<5 AND v.event_id IS NULL',[$j['endpoint_hash'],$j['event_id']]);
  if(!$r)continue;
  try{$code=$transport?(int)$transport($r['endpoint'],$key):hr_push_send($r['endpoint'],$key,min(6000,$left));}catch(Throwable $e){$code=0;}
  if($code===404||$code===410){query('DELETE FROM hr_push_subscriptions WHERE endpoint_hash=?',[$j['endpoint_hash']]);$result['removed']++;continue;}
  if($code>=200&&$code<300){query('DELETE FROM hr_credit_push_jobs WHERE endpoint_hash=? AND event_id=?',[$j['endpoint_hash'],$j['event_id']]);$result['accepted']++;continue;}
  $delay=($code===0||$code>=500)?min(300,30*(2**(int)$r['attempts'])):300;
  query('UPDATE hr_credit_push_jobs SET attempts=attempts+1,next_attempt_at=TIMESTAMPADD(SECOND,?,NOW()) WHERE endpoint_hash=? AND event_id=?',[$delay,$j['endpoint_hash'],$j['event_id']]);$result['retry']++;
 }
 return $result;
}
final class BrevoCreditBlocked extends DomainException {}
function brevo_require_send_credit(array $usage): void {
 $level=brevo_credit_level($usage);
 if($level==='exhausted')throw new BrevoCreditBlocked(($usage['status']??'')==='daily'?'Daily email limit reached. Request unchanged. Refresh credits when available.':'Email credits exhausted. Request unchanged. Refresh credits when available.');
 if($level==='unknown')throw new BrevoCreditBlocked('Email credit balance could not be verified. Request unchanged. Refresh credits and try again.');
}
function brevo_with_send_guard(callable $send,?callable $readUsage=null,?array $settings=null): mixed {
 $c=$settings??config();
 $host=strtolower(trim((string)($c['smtp_host']??'')));
 if(!in_array($host,['smtp-relay.brevo.com','smtp-relay.sendinblue.com'],true))return $send();
 // All MyRecords release/retry/copy actions share this lock. Other systems
 // using the same Brevo account are outside our control.
 $lock='myrecords-brevo-send-'.substr(hash('sha256',$c['db_name']),0,32);
 if((int)(one('SELECT GET_LOCK(?,3) AS acquired',[$lock])['acquired']??0)!==1)throw new BrevoCreditBlocked('Another email is being processed. Try again shortly.');
 try{
  brevo_require_send_credit($readUsage?$readUsage($c,0):brevo_monitored_usage($c,0));
  try{return $send();}
  finally{try{brevo_invalidate_usage();}catch(Throwable $ignored){error_log('MyRecords: could not invalidate credit cache');}}
 }finally{try{one('SELECT RELEASE_LOCK(?) AS released',[$lock]);}catch(Throwable $ignored){error_log('MyRecords: credit lock release unavailable');}}
}
