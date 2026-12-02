<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('MYRECORDS_DELETION_TEST')!=='1'){http_response_code(404);exit;}
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/actions.php';
require dirname(__DIR__).'/app/monday_employees.php';
require dirname(__DIR__).'/app/monday_reports.php';
require dirname(__DIR__).'/app/monday_report_links.php';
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
$fixtureItem=['id'=>'999','name'=>'REPORT, FIXTURE'];
must_fail(fn()=>monday_report_confirmed_link($cfg,$employee));
must_fail(fn()=>transactional(fn()=>monday_report_require_open_source(2026,3)));
transactional(fn()=>monday_report_link_write($cfg,$employee,$fixtureItem,$admin));
$link=monday_report_confirmed_link($cfg,$employee);
transactional(fn()=>monday_report_require_open_source(2026,3));
query('UPDATE periods SET is_open=1 WHERE report_year=2026 AND quarter=3');
verify(count(monday_report_open_periods($employee))===1,'Open mapped period is available only to linked employee');
$report=['item_id'=>'999','item_name'=>'REPORT, FIXTURE','values'=>['performance'=>75],'source_key'=>monday_report_config_key($cfg),'link_key'=>monday_report_link_key($link)];
$prepared=['config_key'=>$report['source_key'],'report'=>$report,'preview_key'=>monday_report_preview_key($request,$employee,$report)];
$_POST=['values'=>['performance'=>'99']];
$values=transactional(fn()=>monday_report_release_values($prepared,$request,$employee));
verify($values===['performance'=>75],'Mapped release ignores submitted manual values');
$restrictedRequest=$request;$restrictedRequest['requested']=json(['performance','incentives']);
must_fail(fn()=>transactional(fn()=>monday_report_release_values($prepared,$restrictedRequest,$employee)));
$restrictedManual=$restrictedRequest;$restrictedManual['quarter']=2;
must_fail(fn()=>transactional(fn()=>monday_report_release_values(['config_key'=>'manual','report'=>null],$restrictedManual,$employee)));
$zeroReport=$report;$zeroReport['values']=['performance'=>0];$zeroReport['blank_defaults']=['performance'];
$zeroPrepared=['config_key'=>$zeroReport['source_key'],'report'=>$zeroReport,'preview_key'=>monday_report_preview_key($request,$employee,$zeroReport)];
verify(transactional(fn()=>monday_report_release_values($zeroPrepared,$request,$employee))===['performance'=>0],'Reviewed blank defaults persist as zero even if posted manual value differs');
$zeroPrepared['report']['blank_defaults']=[];
must_fail(fn()=>transactional(fn()=>monday_report_release_values($zeroPrepared,$request,$employee)));
must_fail(fn()=>transactional(fn()=>monday_report_release_values(['config_key'=>'manual','report'=>null],$request,$employee)));
$changed=$employee;$changed['access_version']=2;
must_fail(fn()=>transactional(fn()=>monday_report_release_values($prepared,$request,$changed)));
transactional(fn()=>monday_report_link_write($cfg,$employee,['id'=>'998','name'=>'REPORT, FIXTURE'],$admin));
must_fail(fn()=>transactional(fn()=>monday_report_release_values($prepared,$request,$employee)));
query("UPDATE monday_report_sources SET group_title='Changed group' WHERE report_year=2026 AND quarter=3");
verify(monday_report_open_periods($employee)===[],'Changed source invalidates old identity links');
must_fail(fn()=>transactional(fn()=>monday_report_release_values($prepared,$request,$employee)));
$manual=$request;$manual['quarter']=2;
verify(transactional(fn()=>monday_report_release_values(['config_key'=>'manual','report'=>null],$manual,$employee))===['performance'=>99],'Unmapped period keeps manual workflow');
verify(one('SELECT * FROM requests WHERE id=?',[$id])===$request,'Preview checks never modify requests or send mail');
echo "Disposable MySQL Monday report mapping and release checks passed.\n";
