<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('MYRECORDS_DELETION_TEST')!=='1'){http_response_code(404);exit;}
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/deletion.php';
function verify(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function must_fail(callable $fn): void {try{$fn();}catch(DomainException $e){return;}throw new RuntimeException('Expected safe rejection');}
verify(config()['db_name']==='myrecords_deletion_test'&&config()['db_host']==='127.0.0.1','Refuse any non-test database');
verify((int)one('SELECT COUNT(*) AS n FROM employees')['n']===0,'Disposable empty database required');
verify((int)one('SELECT COUNT(*) AS n FROM staff')['n']===0,'Disposable empty staff table required');
query("INSERT INTO staff(email,role) VALUES('test-admin@gmail.com','admin')");
$admin=(int)db()->lastInsertId();
$_SESSION['identity']=['type'=>'staff','id'=>$admin];
function fixture_employee(string $name,string $email): int {
 query("INSERT INTO employees(full_name,department,email) VALUES(?,'IT',?)",[$name,$email]);return (int)db()->lastInsertId();
}
function fixture_request(int $id,string $email,string $status): int {
 query('INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version,status) VALUES(?,2026,3,?,?,?,?,?)',[$id,json(['performance']),str_repeat('a',64),$email,'1.1',$status]);return (int)db()->lastInsertId();
}
$e=fixture_employee('Manual fixture','manual@gmail.com');$other=fixture_employee('Synced fixture','synced@gmail.com');
$r1=fixture_request($e,'manual@gmail.com','completed');$r2=fixture_request($e,'manual@gmail.com','pending');$r3=fixture_request($e,'manual@gmail.com','email_failed');$r4=fixture_request($other,'synced@gmail.com','pending');
query("INSERT INTO quarterly_records(employee_id,report_year,quarter,record_values,updated_by) VALUES(?,2026,3,?,?)",[$e,json(['performance'=>99]),$admin]);
query("INSERT INTO monday_employee_links(board_id,item_id,employee_id) VALUES('101','202',?)",[$other]);
must_fail(fn()=>deletion_snapshot('employee',[$other]));
$preview=deletion_snapshot('requests',[$r1,$r2]);
query("UPDATE requests SET status='cancelled' WHERE id=?",[$r2]);
verify(deletion_digest('requests',[$r1,$r2],$preview)!==deletion_digest('requests',[$r1,$r2],deletion_snapshot('requests',[$r1,$r2])),'Changed request invalidates preview');
must_fail(fn()=>deletion_snapshot('requests',[$r1,999999]));
try{transactional(function()use($r1,$r2){$s=deletion_snapshot('requests',[$r1,$r2],true);execute_deletion('requests',$s,'rollback fixture',true,false);fail('Force rollback');});}catch(DomainException $x){}
verify((int)one('SELECT COUNT(*) AS n FROM requests')['n']===4,'Deletion rollback restores requests');
verify((int)one("SELECT COUNT(*) AS n FROM audit_log WHERE event='request_deleted'")['n']===0,'Deletion rollback restores audit');
transactional(function()use($r1,$r2){$s=deletion_snapshot('requests',[$r1,$r2],true);execute_deletion('requests',$s,'Bulk cleanup test',true,false);});
verify((int)one('SELECT COUNT(*) AS n FROM requests')['n']===2,'Bulk removes exactly selected requests');
verify((int)one('SELECT COUNT(*) AS n FROM employees')['n']===2,'Request deletion preserves employees');
verify((int)one('SELECT COUNT(*) AS n FROM quarterly_records')['n']===1,'Request deletion preserves quarterly data');
must_fail(fn()=>transactional(function()use($e){execute_deletion('employee',deletion_snapshot('employee',[$e],true),'test',true,false);}));
verify(one('SELECT id FROM employees WHERE id=?',[$e])!==null,'Employee deletion requires dependency consent');
transactional(function()use($e){$s=deletion_snapshot('employee',[$e],true);execute_deletion('employee',$s,'Manual test cleanup',true,true);});
verify(one('SELECT id FROM employees WHERE id=?',[$e])===null,'Manual employee deleted');
verify(one('SELECT id FROM requests WHERE id=?',[$r3])===null&&one('SELECT id FROM requests WHERE id=?',[$r4])!==null,'Only employee-dependent requests deleted');
verify((int)one('SELECT COUNT(*) AS n FROM quarterly_records')['n']===0,'Only manual employee quarterly data removed');
verify((int)one('SELECT COUNT(*) AS n FROM staff')['n']===1&&one('SELECT employee_id FROM monday_employee_links WHERE employee_id=?',[$other])!==null,'Staff and Monday mapping preserved');
verify((int)one("SELECT COUNT(*) AS n FROM audit_log WHERE event='request_deleted'")['n']===3&&(int)one("SELECT COUNT(*) AS n FROM audit_log WHERE event='employee_deleted'")['n']===1,'Deletion audit remains');
echo "Disposable MySQL deletion integration checks passed.\n";
