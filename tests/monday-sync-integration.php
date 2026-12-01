<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('MYRECORDS_DELETION_TEST')!=='1'){http_response_code(404);exit;}
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/actions.php';
require dirname(__DIR__).'/app/monday_employees.php';
require dirname(__DIR__).'/app/monday_sync.php';
function verify(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function must_fail(callable $fn): void {try{$fn();}catch(DomainException $e){return;}throw new RuntimeException('Expected sync failure');}
verify(config()['db_name']==='myrecords_deletion_test'&&config()['db_host']==='127.0.0.1','Refuse any non-test database');
$admin=(int)one('SELECT id FROM staff WHERE role=? LIMIT 1',['admin'])['id'];
verify($admin>0,'Disposable admin fixture required');
$_SESSION['identity']=['type'=>'staff','id'=>$admin];
query("INSERT INTO employees(full_name,department,position,email,google_sub,access_version) VALUES('SOURCE, JANE','IT','Staff','old-source@gmail.com','google-old-source',3)");
$e=(int)db()->lastInsertId();
query("INSERT INTO monday_employee_links(board_id,item_id,employee_id) VALUES('901','111',?)",[$e]);
query("INSERT INTO employees(full_name,department,position,email,enabled) VALUES('SOURCE, SAM','IT','Staff',NULL,0)");
$blank=(int)db()->lastInsertId();
query("INSERT INTO monday_employee_links(board_id,item_id,employee_id) VALUES('901','112',?)",[$blank]);
query("INSERT INTO employees(full_name,department,position,email) VALUES('OTHER, PERSON','IT','Staff','occupied-source@gmail.com')");
$other=(int)db()->lastInsertId();
function sync_request(int $id,string $status,int $staff): int {
 query('INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version,status,snapshot,verified_email,verified_version,processed_by,approved_by) VALUES(?,2026,3,?,?,?,?,?,?,?,?,?,?)',[$id,json(['performance']),str_repeat('b',64),'old-source@gmail.com','1.1',$status,json(['performance'=>90]),'old-source@gmail.com',3,$staff,$staff]);return (int)db()->lastInsertId();
}
$pending=sync_request($e,'email_failed',$admin);$complete=sync_request($e,'completed',$admin);
query("INSERT INTO quarterly_records(employee_id,report_year,quarter,record_values,updated_by) VALUES(?,2026,3,?,?)",[$e,json(['performance'=>90]),$admin]);
$completeBefore=one('SELECT * FROM requests WHERE id=?',[$complete]);$quarterBefore=one('SELECT * FROM quarterly_records WHERE employee_id=?',[$e]);
$source=['board'=>'901','group'=>'test','group_title'=>'Test','domains'=>[],'rows'=>[
 ['item_id'=>'111','full_name'=>'SOURCE, JANE','department'=>'HR','position'=>'Specialist','email'=>'new-source@gmail.com'],
 ['item_id'=>'112','full_name'=>'SOURCE, SAM','department'=>'IT','position'=>'Staff','email'=>'filled-source@gmail.com'],
 ['item_id'=>'113','full_name'=>'SOURCE, NEW','department'=>'IT','position'=>'Staff','email'=>'fresh-source@gmail.com']
]];
query('UPDATE monday_employee_sync_state SET auto_enabled=0 WHERE id=1');
$called=false;$result=monday_sync_run('automatic',null,function()use(&$called,$source){$called=true;return $source;});
verify($result===null&&!$called&&monday_sync_state()['last_cron_at']!==null,'Manual mode records heartbeat without contacting source or updating');
$counts=monday_sync_run('manual',null,fn()=>$source);
verify($counts['email_changed']===2&&$counts['update']===2&&$counts['create']===1,'Manual sync applies linked email changes and creates new employee');
$employee=one('SELECT * FROM employees WHERE id=?',[$e]);
verify($employee['email']==='new-source@gmail.com'&&$employee['department']==='HR'&&$employee['position']==='Specialist'&&$employee['google_sub']===null&&(int)$employee['access_version']===4,'Old Google binding revoked, employee ID retained');
verify(one("SELECT id FROM employees WHERE email='old-source@gmail.com'")===null,'Old email no longer matches any local employee');
$after=one('SELECT * FROM requests WHERE id=?',[$pending]);
verify($after['status']==='processing'&&$after['snapshot']===null&&$after['verified_email']===null&&$after['verified_version']===null&&$after['processed_by']===null&&$after['approved_by']===null,'Pending verification reset on email change');
verify(one('SELECT * FROM requests WHERE id=?',[$complete])===$completeBefore,'Completed snapshot and history preserved');
verify(one('SELECT * FROM quarterly_records WHERE employee_id=?',[$e])===$quarterBefore,'Quarterly record preserved');
$filled=one('SELECT * FROM employees WHERE id=?',[$blank]);
verify($filled['email']==='filled-source@gmail.com'&&(int)$filled['enabled']===0,'Missing email filled, existing disabled setting preserved');
verify(monday_sync_state()['last_status']==='success'&&monday_sync_state()['last_success_at']!==null,'Manual success persisted');
$counts=monday_sync_run('manual',null,fn()=>$source);
verify($counts['create']===0&&$counts['update']===0&&$counts['email_changed']===0&&$counts['unchanged']===3,'Repeated sync is idempotent');
query('UPDATE monday_employee_sync_state SET auto_enabled=1 WHERE id=1');
$changed=$source;$changed['rows'][0]['email']='';
$_SESSION=[]; // The cron job acts as system, not the previous HR admin.
$counts=monday_sync_run('automatic',null,fn()=>$changed);
verify($counts['email_changed']===1&&one('SELECT email FROM employees WHERE id=?',[$e])['email']===null,'Automatic mode removes cleared email');
$state=monday_sync_state();
verify($state['last_mode']==='automatic'&&$state['last_status']==='success'&&$state['last_cron_at']!==null,'Automatic result and heartbeat persisted');
verify(one("SELECT actor_type FROM audit_log WHERE event='employee_email_changed' AND employee_id=? ORDER BY id DESC LIMIT 1",[$e])['actor_type']==='system','Cron email change audited as system');
$conflict=$changed;$conflict['rows'][0]['email']='occupied-source@gmail.com';
$counts=monday_sync_run('manual',null,fn()=>$conflict);
verify($counts['review']===1&&one('SELECT email FROM employees WHERE id=?',[$e])['email']===null&&one('SELECT email FROM employees WHERE id=?',[$other])['email']==='occupied-source@gmail.com','Conflicting update skipped; no other account overwritten');
$last=monday_sync_state()['last_success_at'];
must_fail(fn()=>monday_sync_run('manual',null,fn()=>fail('Fixture provider unavailable')));
$state=monday_sync_state();
verify($state['last_status']==='failed'&&$state['last_success_at']===$last&&$state['last_error']==='Fixture provider unavailable','Failure does not misrepresent successful data');
[$locals,$links]=monday_employee_local();
$plan=monday_employee_plan($changed,$locals,$links);
$preview=['hash'=>monday_employee_digest($changed,$plan)];
$newer=$changed;$newer['rows'][0]['department']='Changed since preview';
must_fail(fn()=>monday_sync_run('reviewed',$preview,fn()=>$newer));
verify(one('SELECT department FROM employees WHERE id=?',[$e])['department']==='HR','Stale preview cannot overwrite fresh state');
verify(one('SELECT * FROM requests WHERE id=?',[$complete])===$completeBefore&&one('SELECT * FROM quarterly_records WHERE employee_id=?',[$e])===$quarterBefore,'History survives all sync outcomes');
verify((int)one('SELECT COUNT(*) AS n FROM monday_employee_links WHERE board_id=?',['901'])['n']===3,'Stable mappings preserved');
echo "Disposable MySQL Monday sync integration checks passed.\n";
