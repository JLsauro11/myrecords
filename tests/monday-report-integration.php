<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('MYRECORDS_DELETION_TEST')!=='1'){http_response_code(404);exit;}
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/actions.php';
require dirname(__DIR__).'/app/monday_employees.php';
require dirname(__DIR__).'/app/monday_reports.php';
function verify(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function must_fail(callable $fn): void {try{$fn();}catch(DomainException $e){return;}throw new RuntimeException('Expected report release rejection');}
verify(config()['db_name']==='myrecords_deletion_test'&&config()['db_host']==='127.0.0.1','Refuse any non-test database');
$staff=one("SELECT id FROM staff WHERE role='admin' LIMIT 1");verify($staff!==null,'Disposable admin fixture required');
$admin=(int)$staff['id'];$_SESSION['identity']=['type'=>'staff','id'=>$admin];
query("INSERT INTO employees(full_name,department,position,email,google_sub) VALUES('REPORT, FIXTURE','IT','Staff','report-fixture@gmail.com','report-google-fixture')");
$employeeId=(int)db()->lastInsertId();
query('INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version) VALUES(?,2026,3,?,?,?,?)',[$employeeId,json(['performance']),str_repeat('c',64),'report-fixture@gmail.com','1.1']);
$id=(int)db()->lastInsertId();$request=one('SELECT * FROM requests WHERE id=?',[$id]);$employee=one('SELECT * FROM employees WHERE id=?',[$employeeId]);
$map=[];$columns=[];
foreach(monday_report_titles() as $k=>$title){$map[$k]=['id'=>'col_'.$k,'title'=>$title,'type'=>'formula'];$columns['col_'.$k]=$map[$k];}
$meta=['board'=>'991','title'=>'Test report','groups'=>['g3'=>'Test Q3'],'columns'=>$columns];
query('INSERT INTO monday_report_sources(report_year,quarter,board_id,group_id,board_title,group_title,column_map,updated_by) VALUES(2026,3,?,?,?,?,?,?)',['991','g3','Test report','Test Q3',json($map),$admin]);
$cfg=monday_report_config(2026,3);
verify(monday_report_validate_mapping($cfg,$meta)===$map,'Stored mapping roundtrip');
$report=['item_id'=>'999','item_name'=>'REPORT, FIXTURE','values'=>['performance'=>75],'source_key'=>monday_report_config_key($cfg)];
$prepared=['config_key'=>$report['source_key'],'report'=>$report,'preview_key'=>monday_report_preview_key($request,$employee,$report)];
$_POST=['values'=>['performance'=>'99']];
$values=transactional(fn()=>monday_report_release_values($prepared,$request,$employee));
verify($values===['performance'=>75],'Mapped release ignores submitted manual values');
must_fail(fn()=>transactional(fn()=>monday_report_release_values(['config_key'=>'manual','report'=>null],$request,$employee)));
$changed=$employee;$changed['access_version']=2;
must_fail(fn()=>transactional(fn()=>monday_report_release_values($prepared,$request,$changed)));
query("UPDATE monday_report_sources SET group_title='Changed group' WHERE report_year=2026 AND quarter=3");
must_fail(fn()=>transactional(fn()=>monday_report_release_values($prepared,$request,$employee)));
$manual=$request;$manual['quarter']=2;
verify(transactional(fn()=>monday_report_release_values(['config_key'=>'manual','report'=>null],$manual,$employee))===['performance'=>99],'Unmapped period keeps manual workflow');
verify(one('SELECT * FROM requests WHERE id=?',[$id])===$request,'Preview checks never modify requests or send mail');
echo "Disposable MySQL Monday report mapping and release checks passed.\n";
