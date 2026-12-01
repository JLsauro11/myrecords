<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('MYRECORDS_DELETION_TEST')!=='1')exit(1);
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/hr_notifications.php';
if(config()['db_name']!=='myrecords_deletion_test'||config()['db_host']!=='127.0.0.1')throw new RuntimeException('Disposable DB required');
function ncheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
ncheck(hr_notice_ready(),'Notification schema');
ncheck(hr_notice_feed(0)['scheduler']==='not_seen','No false scheduler heartbeat');
query("INSERT INTO staff(email,role) VALUES('notice-admin@example.test','admin'),('notice-processor@example.test','processor')");
$a=one("SELECT * FROM staff WHERE email='notice-admin@example.test'");$b=one("SELECT * FROM staff WHERE email='notice-processor@example.test'");
query("INSERT INTO employees(full_name,department,email) VALUES('NOTICE, FIXTURE','Test','notice-employee@example.test')");
$eid=(int)db()->lastInsertId();
$key=hr_push_key(true);ncheck($key['public']===hr_push_key(false)['public'],'Stable private server key');
$ha=hr_push_register($a,'https://fcm.googleapis.com/fcm/send/fixture-a');
$hb=hr_push_register($b,'https://fcm.googleapis.com/fcm/send/fixture-b');
$id=transactional(function()use($eid){
 query("INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version) VALUES(?,2026,3,'[\"performance\"]',?,'notice-employee@example.test','1.1')",[$eid,hash('sha256','fixture')]);
 $id=(int)db()->lastInsertId();hr_notice_enqueue($id);return $id;
});
ncheck((int)one('SELECT COUNT(*) AS n FROM hr_push_jobs WHERE request_id=?',[$id])['n']===2,'One queued job per opted-in staff device');
ncheck(hr_notice_feed((int)$a['id'])['unread']>0,'Unread event');
$before=hr_notice_feed((int)$a['id']);ncheck($before['total']>0&&in_array((string)$id,array_column($before['unread_items'],'id'),true),'Real count and unread list');
hr_notice_read((int)$a['id'],$id);
$after=hr_notice_feed((int)$a['id']);ncheck(!in_array((string)$id,array_column($after['unread_items'],'id'),true)&&$after['total']===$before['total']&&$after['unread']===$before['unread']-1,'Read filter and total are independent');
ncheck((int)one('SELECT COUNT(*) AS n FROM hr_notification_reads WHERE staff_id=? AND request_id=?',[$b['id'],$id])['n']===0,'Read state is per staff account');
$sent=[];
$result=hr_push_run(function($endpoint,$key)use(&$sent){$sent[]=$endpoint;return 201;},$id,8000);
ncheck($sent===['https://fcm.googleapis.com/fcm/send/fixture-b']&&$result['accepted']===1,'Read notification suppressed; opted-in unread device sent');
ncheck(hr_notice_feed((int)$a['id'])['scheduler']==='not_seen','Immediate send must not fake a cron heartbeat');
$again=hr_push_run(function(){throw new RuntimeException('Accepted job must not be sent twice');});
ncheck($again['accepted']===0&&$again['retry']===0,'Backup cron cannot resend accepted job');
ncheck(hr_notice_feed((int)$a['id'])['scheduler']==='active','Worker heartbeat recorded');
ncheck((int)one('SELECT COUNT(*) AS n FROM hr_push_jobs WHERE request_id=?',[$id])['n']===0,'Accepted jobs removed');
// Test a second request, with a transient provider failure and a backup retry.
$id2=transactional(function()use($eid){
 query("INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version) VALUES(?,2026,3,'[\"absences\"]',?,'notice-employee@example.test','1.1')",[$eid,hash('sha256','fixture-retry')]);
 $new=(int)db()->lastInsertId();hr_notice_enqueue($new);return $new;
});
$failed=hr_push_run(fn()=>503,$id2,8000);
ncheck($failed['retry']===2,'Immediate failure retains both jobs');
ncheck((int)one('SELECT COUNT(*) AS n FROM hr_push_jobs WHERE request_id=? AND attempts=1 AND next_attempt_at>NOW() AND next_attempt_at<=TIMESTAMPADD(SECOND,30,NOW())',[$id2])['n']===2,'Short transient retry scheduled');
$early=hr_push_run(fn()=>201,$id2,8000);
ncheck($early['accepted']===0,'Fast path respects future retry time');
query('UPDATE hr_push_jobs SET next_attempt_at=NOW() WHERE request_id=?',[$id2]);
$recovered=hr_push_run(fn()=>201);
ncheck($recovered['accepted']===2,'Cron retries and removes failed immediate jobs');
query('DELETE FROM requests WHERE id=?',[$id2]);
query('DELETE FROM requests WHERE id=?',[$id]);ncheck(!one('SELECT 1 FROM hr_notification_events WHERE request_id=?',[$id]),'Request deletion cascades only notification state');
$_SESSION['hr_push_device']=$ha;hr_push_revoke_current($a);ncheck(!one('SELECT 1 FROM hr_push_subscriptions WHERE endpoint_hash=?',[$ha]),'Sign out revokes current device');
query('DELETE FROM staff WHERE id IN (?,?)',[$a['id'],$b['id']]);query('DELETE FROM employees WHERE id=?',[$eid]);
echo "HR notification queue, per-user read state and mocked delivery passed.\n";
