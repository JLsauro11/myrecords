<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;
require_once __DIR__.'/email_usage.php';

// Keep all notification state private. No external provider credentials are needed.
function hr_notice_ready(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 try{return $ready=(int)one("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('hr_notification_events','hr_notification_reads','hr_push_keys','hr_push_subscriptions','hr_push_jobs','hr_push_worker_state')")['n']===6;}
 catch(Throwable $e){return $ready=false;}
}
function hr_notice_enqueue(int $id): void {
 // Called inside the same request transaction, after the request and audit insert.
 if(!hr_notice_ready())return;
 db()->exec('SAVEPOINT hr_notice_enqueue');
 try{
  query('INSERT INTO hr_notification_events(request_id) VALUES(?)',[$id]);
  query('INSERT INTO hr_push_jobs(endpoint_hash,request_id) SELECT s.endpoint_hash,? FROM hr_push_subscriptions s JOIN staff h ON h.id=s.staff_id AND h.enabled=1 AND h.access_version=s.access_version',[$id]);
  db()->exec('RELEASE SAVEPOINT hr_notice_enqueue');
 }catch(Throwable $e){
  // Notification failure must not silently discard an already valid request.
  // If MySQL aborted the entire transaction, propagate rather than claim success.
  if(!db()->inTransaction())throw $e;
  db()->exec('ROLLBACK TO SAVEPOINT hr_notice_enqueue');db()->exec('RELEASE SAVEPOINT hr_notice_enqueue');
  error_log('MyRecords: notification enqueue unavailable');
 }
}
function hr_notice_feed(int $staffId): array {
 $counts=one('SELECT COUNT(*) AS total,COALESCE(SUM(v.request_id IS NULL),0) AS unread FROM hr_notification_events n LEFT JOIN hr_notification_reads v ON v.request_id=n.request_id AND v.staff_id=?',[$staffId]);
 $unread=(int)$counts['unread'];
 $items=all('SELECT r.id,r.report_year,r.quarter,r.status,n.created_at,(v.request_id IS NULL) AS unread FROM hr_notification_events n JOIN requests r ON r.id=n.request_id LEFT JOIN hr_notification_reads v ON v.request_id=n.request_id AND v.staff_id=? ORDER BY n.created_at DESC,n.request_id DESC LIMIT 20',[$staffId]);
 $unreadItems=all('SELECT r.id,r.report_year,r.quarter,r.status,n.created_at,1 AS unread FROM hr_notification_events n JOIN requests r ON r.id=n.request_id LEFT JOIN hr_notification_reads v ON v.request_id=n.request_id AND v.staff_id=? WHERE v.request_id IS NULL ORDER BY n.created_at DESC,n.request_id DESC LIMIT 20',[$staffId]);
 $worker=one('SELECT last_run_at,last_success_at,last_status,last_accepted,last_retry,TIMESTAMPDIFF(SECOND,last_run_at,NOW()) AS age FROM hr_push_worker_state WHERE id=1');
 $scheduler=!$worker||$worker['last_run_at']===null?'not_seen':((int)$worker['age']>180?'delayed':($worker['last_status']==='error'?'error':($worker['last_status']==='running'?'running':'active')));
 $map=fn($r)=>['id'=>(string)$r['id'],'reference'=>reference($r),'period'=>period_text($r),'status'=>state_text($r['status']),'created_at'=>$r['created_at'],'unread'=>(bool)$r['unread']];
 $credits=hr_credit_feed($staffId);
 $merge=function(array $a,array $b): array {
  $rows=array_merge($a,$b);
  usort($rows,fn($x,$y)=>strcmp($y['created_at'],$x['created_at'])?:strnatcmp($y['id'],$x['id']));
  return array_slice($rows,0,20);
 };
 return ['status'=>'ok','scheduler'=>$scheduler,'total'=>(int)$counts['total']+$credits['total'],'unread'=>$unread+$credits['unread'],'items'=>$merge(array_map($map,$items),$credits['items']),'unread_items'=>$merge(array_map($map,$unreadItems),$credits['unread_items'])];
}
function hr_notice_read(int $staffId,?int $id=null): void {
 if($id===null)query('INSERT IGNORE INTO hr_notification_reads(staff_id,request_id) SELECT ?,request_id FROM hr_notification_events',[$staffId]);
 else query('INSERT IGNORE INTO hr_notification_reads(staff_id,request_id) SELECT ?,request_id FROM hr_notification_events WHERE request_id=?',[$staffId,$id]);
}
function hr_push_b64(string $v): string {return rtrim(strtr(base64_encode($v),'+/','-_'),'=');}
function hr_push_endpoint(string $endpoint): ?string {
 // Browser-supplied URLs are untrusted. Only known HTTPS browser push services,
 // no credentials, ports, fragments, whitespace, redirects or arbitrary hosts.
 if(strlen($endpoint)>2048||!preg_match('~^https://[A-Za-z0-9.-]+/[\x21-\x7e]+$~D',$endpoint)||!filter_var($endpoint,FILTER_VALIDATE_URL)||str_contains($endpoint,'\\'))return null;
 $p=parse_url($endpoint);if(!$p||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['fragment']))return null;
 $host=strtolower($p['host']??'');$path=$p['path']??'';
 if($host==='fcm.googleapis.com'&&(str_starts_with($path,'/fcm/send/')||str_starts_with($path,'/wp/')))return 'https://'.$host;
 if($host==='updates.push.services.mozilla.com'&&str_starts_with($path,'/wpush/'))return 'https://'.$host;
 if($host==='web.push.apple.com'||preg_match('/^[a-z0-9-]+\.push\.apple\.com$/D',$host))return 'https://'.$host;
 if(preg_match('/^[a-z0-9-]+\.notify\.windows\.com$/D',$host))return 'https://'.$host;
 return null;
}
function hr_push_key_details(string $pem): array {
 $key=openssl_pkey_get_private($pem);if(!$key)throw new RuntimeException('Invalid push key');
 $d=openssl_pkey_get_details($key);$ec=$d['ec']??[];
 if(($ec['curve_name']??'')!=='prime256v1'||!is_string($ec['x']??null)||!is_string($ec['y']??null)||strlen($ec['x'])>32||strlen($ec['y'])>32)throw new RuntimeException('Invalid push curve');
 return ['private'=>$key,'public'=>hr_push_b64("\x04".str_pad($ec['x'],32,"\0",STR_PAD_LEFT).str_pad($ec['y'],32,"\0",STR_PAD_LEFT))];
}
function hr_push_generate_pem(): string {
 if(!function_exists('openssl_pkey_new'))throw new RuntimeException('OpenSSL required');
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
 if(!$key||!openssl_pkey_export($key,$pem))throw new RuntimeException('Push key creation failed');
 return $pem;
}
function hr_push_key(bool $create=false): ?array {
 $row=one('SELECT private_pem FROM hr_push_keys WHERE id=1');
 if(!$row&&$create){query('INSERT IGNORE INTO hr_push_keys(id,private_pem) VALUES(1,?)',[hr_push_generate_pem()]);$row=one('SELECT private_pem FROM hr_push_keys WHERE id=1');}
 return $row?hr_push_key_details($row['private_pem']):null;
}
function hr_push_raw_signature(string $der): string {
 // P-256 DER ECDSA signatures always fit in a short-length ASN.1 sequence.
 $n=strlen($der);if($n<8||$n>72||ord($der[0])!==48||ord($der[1])!==$n-2)throw new RuntimeException('Invalid push signature');
 $i=2;$out='';
 for($j=0;$j<2;$j++){
  if($i+2>$n||ord($der[$i++])!==2)throw new RuntimeException('Invalid push signature');
  $len=ord($der[$i++]);if($len<1||$len>33||$i+$len>$n)throw new RuntimeException('Invalid push signature');
  $v=ltrim(substr($der,$i,$len),"\0");$i+=$len;if(strlen($v)>32)throw new RuntimeException('Invalid push signature');$out.=str_pad($v,32,"\0",STR_PAD_LEFT);
 }
 if($i!==$n)throw new RuntimeException('Invalid push signature');return $out;
}
function hr_push_authorization(array $key,string $origin,string $subject,?int $now=null): string {
 $token=hr_push_b64(json(['typ'=>'JWT','alg'=>'ES256'])).'.'.hr_push_b64(json(['aud'=>$origin,'exp'=>($now??time())+3600,'sub'=>$subject]));
 if(!openssl_sign($token,$sig,$key['private'],OPENSSL_ALGO_SHA256))throw new RuntimeException('Push signing failed');
 return 'vapid t='.$token.'.'.hr_push_b64(hr_push_raw_signature($sig)).', k='.$key['public'];
}
function hr_push_send(string $endpoint,array $key,int $timeoutMs=6000): int {
 $origin=hr_push_endpoint($endpoint);if(!$origin)return 410;
 if(!function_exists('curl_init'))throw new RuntimeException('cURL required');
 $ch=curl_init($endpoint);
 // RFC 8030 / RFC 8292: payload-free wake-up message; the worker displays
 // a fixed generic notification. No employee info, no cookies, no HR data.
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT_MS=>min(3000,max(1,$timeoutMs)),CURLOPT_TIMEOUT_MS=>max(1,$timeoutMs),CURLOPT_NOSIGNAL=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>['Authorization: '.hr_push_authorization($key,$origin,config()['base_url']),'TTL: 3600','Urgency: high','Topic: myrecords-hr','Content-Length: 0','Content-Type:']]);
 $body=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);return $body===false?0:$code;
}
function hr_push_register(array $staff,string $endpoint): string {
 if(!hr_push_endpoint($endpoint))fail('This browser push service is not supported.');
 $hash=hash('sha256',$endpoint);
 transactional(function()use($staff,$endpoint,$hash){
  $current=one('SELECT id,enabled,access_version FROM staff WHERE id=? FOR UPDATE',[$staff['id']]);
  if(!$current||!$current['enabled']||(int)$current['access_version']!==(int)$staff['access_version'])fail('HR access changed. Sign in again.');
  $old=one('SELECT staff_id,access_version FROM hr_push_subscriptions WHERE endpoint_hash=? FOR UPDATE',[$hash]);
  if($old&&(int)$old['staff_id']===(int)$staff['id']&&(int)$old['access_version']===(int)$staff['access_version'])return;
  if((int)one('SELECT COUNT(*) AS n FROM hr_push_subscriptions WHERE staff_id=?',[$staff['id']])['n']>=10)fail('Device limit reached. Disable an existing push device first.');
  // A browser may be explicitly registered to another authorized HR account.
  // Remove prior jobs before binding it to the new account.
  if($old)query('DELETE FROM hr_push_subscriptions WHERE endpoint_hash=?',[$hash]);
  query('INSERT INTO hr_push_subscriptions(endpoint_hash,endpoint,staff_id,access_version) VALUES(?,?,?,?)',[$hash,$endpoint,$staff['id'],$staff['access_version']]);
 });
 return $hash;
}
function hr_push_revoke_current(array $staff): void {
 $hash=$_SESSION['hr_push_device']??null;unset($_SESSION['hr_push_device']);
 if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!hr_notice_ready())return;
 try{query('DELETE FROM hr_push_subscriptions WHERE endpoint_hash=? AND staff_id=?',[$hash,$staff['id']]);}catch(Throwable $e){error_log('MyRecords: device revoke unavailable');}
}
function hr_notice_endpoint(): never {
 header('Content-Type: application/json; charset=UTF-8');
 try{
  $last=$_SESSION['identity']['last']??null;$u=require_identity('staff',['admin','processor','approver']);
  $method=$_SERVER['REQUEST_METHOD']??'GET';
  if($method==='GET'||($_POST['op']??'')==='device'){if($last!==null)$_SESSION['identity']['last']=$last;}
  if(!hr_notice_ready()){echo json(['status'=>'setup_required']);exit;}
  if($method==='GET'){$result=hr_notice_feed((int)$u['id']);}
  elseif($method==='POST'){
   check_csrf();$op=field('op',24);
   switch($op){
    case 'read':hr_notice_read((int)$u['id'],ident($_POST['id']??null));$result=['status'=>'ok'];break;
    case 'credit_read':hr_credit_read((int)$u['id'],ident($_POST['id']??null));$result=['status'=>'ok'];break;
    case 'read_all':hr_notice_read((int)$u['id']);hr_credit_read((int)$u['id']);$result=['status'=>'ok'];break;
    case 'prepare':$result=['status'=>'ok','public_key'=>hr_push_key(true)['public']];break;
    case 'subscribe':
     $key=hr_push_key(false);if(!$key||!hash_equals($key['public'],field('public_key',100)))fail('Push key changed. Enable notifications again.');
     $_SESSION['hr_push_device']=hr_push_register($u,field('endpoint',2048));remember_bind_push($u,$_SESSION['hr_push_device']);$result=['status'=>'ok','enabled'=>true];break;
    case 'device':
     $endpoint=field('endpoint',2048);$hash=hash('sha256',$endpoint);
     $row=hr_push_endpoint($endpoint)?one('SELECT endpoint_hash FROM hr_push_subscriptions WHERE endpoint_hash=? AND staff_id=? AND access_version=?',[$hash,$u['id'],$u['access_version']]):null;
     if($row)$_SESSION['hr_push_device']=$hash;else unset($_SESSION['hr_push_device']);
     remember_bind_push($u,$row?$hash:null);
     $result=['status'=>'ok','enabled'=>(bool)$row];break;
    case 'disable':
     $endpoint=field('endpoint',2048);
     if($endpoint!==''&&hr_push_endpoint($endpoint))query('DELETE FROM hr_push_subscriptions WHERE endpoint_hash=? AND staff_id=?',[hash('sha256',$endpoint),$u['id']]);
     hr_push_revoke_current($u);remember_bind_push($u,null);$result=['status'=>'ok','enabled'=>false];break;
    default:fail('Invalid notification action.');
   }
  }else{http_response_code(405);$result=['status'=>'unavailable'];}
  echo json($result);
 }catch(DomainException $e){if(http_response_code()===403)echo json(['status'=>'unauthorized']);else{http_response_code(400);echo json(['status'=>'error','message'=>$e->getMessage()]);}}
 catch(Throwable $e){http_response_code(503);echo json(['status'=>'unavailable']);}
 exit;
}
// Both entry points use the same nonblocking lock and persistent queue.
// Only the cron invocation updates the scheduler heartbeat.
function hr_push_run(?callable $transport=null,?int $requestId=null,int $budgetMs=43000): array {
 if(db()->inTransaction())throw new LogicException('Push delivery must run after commit.');
 if(!hr_notice_ready())return ['status'=>'setup_required','accepted'=>0,'retry'=>0,'removed'=>0];
 $cron=$requestId===null;
 $deadline=microtime(true)+max(1,min(43000,$budgetMs))/1000;
 $lock='myrecords-hr-push-'.substr(hash('sha256',config()['db_name']),0,30);
 if((int)one('SELECT GET_LOCK(?,0) AS acquired',[$lock])['acquired']!==1)return ['status'=>'busy','accepted'=>0,'retry'=>0,'removed'=>0];
 $result=['status'=>'ok','accepted'=>0,'retry'=>0,'removed'=>0];
 try{
  if($cron){
   query("UPDATE hr_push_worker_state SET last_run_at=NOW(),last_status='running' WHERE id=1");
   query('DELETE s FROM hr_push_subscriptions s JOIN staff h ON h.id=s.staff_id WHERE h.enabled=0 OR h.access_version<>s.access_version');
   query('DELETE FROM hr_push_jobs WHERE created_at<DATE_SUB(NOW(),INTERVAL 24 HOUR) OR attempts>=5');
   query("DELETE j FROM hr_push_jobs j JOIN hr_push_subscriptions s ON s.endpoint_hash=j.endpoint_hash JOIN requests r ON r.id=j.request_id LEFT JOIN hr_notification_reads v ON v.staff_id=s.staff_id AND v.request_id=j.request_id WHERE v.request_id IS NOT NULL OR r.status IN ('completed','rejected','cancelled')");
  }
  $jobs=all('SELECT endpoint_hash,request_id FROM hr_push_jobs WHERE next_attempt_at<=NOW() AND attempts<5 AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)'.($cron?'':' AND request_id=?').' ORDER BY next_attempt_at,request_id,endpoint_hash LIMIT 12',$cron?[]:[$requestId]);
  $key=$jobs?hr_push_key(false):null;
  if($key)foreach($jobs as $j){
   $remaining=(int)floor(($deadline-microtime(true))*1000);
   if($remaining<100)break;
   // Recheck authorization, status, due time, and read state before each send.
   $row=one("SELECT s.endpoint,j.attempts FROM hr_push_jobs j JOIN hr_push_subscriptions s ON s.endpoint_hash=j.endpoint_hash JOIN staff h ON h.id=s.staff_id AND h.enabled=1 AND h.access_version=s.access_version JOIN requests r ON r.id=j.request_id LEFT JOIN hr_notification_reads v ON v.staff_id=s.staff_id AND v.request_id=j.request_id WHERE j.endpoint_hash=? AND j.request_id=? AND j.next_attempt_at<=NOW() AND j.attempts<5 AND j.created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR) AND v.request_id IS NULL AND r.status NOT IN ('completed','rejected','cancelled')",[$j['endpoint_hash'],$j['request_id']]);
   if(!$row)continue;
   $remaining=(int)floor(($deadline-microtime(true))*1000);
   if($remaining<100)break;
   try{$code=$transport?(int)$transport($row['endpoint'],$key):hr_push_send($row['endpoint'],$key,min($cron?6000:2500,$remaining));}catch(Throwable $e){$code=0;}
   if($code===404||$code===410){query('DELETE FROM hr_push_subscriptions WHERE endpoint_hash=?',[$j['endpoint_hash']]);$result['removed']++;continue;}
   if($code>=200&&$code<300){query('DELETE FROM hr_push_jobs WHERE endpoint_hash=? AND request_id=?',[$j['endpoint_hash'],$j['request_id']]);$result['accepted']++;continue;}
   // Network/5xx retries can recover at the next cron tick; be conservative
   // for provider throttling, authorization and other non-transient responses.
   $attempts=(int)$row['attempts'];
   $delay=($code===0||$code>=500)?min(300,30*(2**$attempts)):300;
   query('UPDATE hr_push_jobs SET attempts=attempts+1,next_attempt_at=TIMESTAMPADD(SECOND,?,NOW()) WHERE endpoint_hash=? AND request_id=?',[$delay,$j['endpoint_hash'],$j['request_id']]);$result['retry']++;
  }
  if($cron){
   $creditResult=hr_credit_push_run($transport,$deadline);
   foreach($creditResult as $k=>$v)$result[$k]+=$v;
   query("UPDATE hr_push_worker_state SET last_success_at=NOW(),last_status='ok',last_accepted=?,last_retry=? WHERE id=1",[$result['accepted'],$result['retry']]);
  }
  return $result;
 }catch(Throwable $e){if($cron)try{query("UPDATE hr_push_worker_state SET last_status='error' WHERE id=1");}catch(Throwable $ignored){}throw $e;}
 finally{one('SELECT RELEASE_LOCK(?) AS released',[$lock]);}
}
// The request and notification queue have already committed. Keep the receipt
// successful even if push fails, the user closes the tab, or a cron run is busy.
function hr_notice_finish_submission(int $id): never {
 header('Location: '.route('submitted'),true,303);
 if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
 ignore_user_abort(true);
 $flushed=false;
 try{
  if(function_exists('litespeed_finish_request'))$flushed=litespeed_finish_request();
  elseif(function_exists('fastcgi_finish_request'))$flushed=fastcgi_finish_request();
 }catch(Throwable $ignored){}
 try{hr_push_run(null,$id,$flushed?8000:2000);}
 catch(Throwable $e){error_log('MyRecords: immediate HR push unavailable; scheduled retry retained');}
 exit;
}
