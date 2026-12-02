<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('MYRECORDS_DELETION_TEST')!=='1'){http_response_code(404);exit;}
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/actions.php';
require dirname(__DIR__).'/app/views.php';
require dirname(__DIR__).'/app/monday_employees.php';
require dirname(__DIR__).'/app/monday_sync.php';
require dirname(__DIR__).'/app/monday_reports.php';
require dirname(__DIR__).'/app/monday_report_links.php';
require dirname(__DIR__).'/app/deletion.php';
if(config()['db_name']!=='myrecords_deletion_test'||config()['db_host']!=='127.0.0.1')throw new RuntimeException('Disposable database required.');
$out=$argv[1]??'';if($out===''||!is_dir($out))throw new RuntimeException('Fixture directory required.');
$staff=one("SELECT * FROM staff WHERE role='admin' LIMIT 1");$staff['type']='staff';
$_SESSION['identity']=['type'=>'staff','id'=>(int)$staff['id']];
$employee=one("SELECT * FROM employees WHERE email='report-fixture@gmail.com'");$employee['type']='employee';
query("INSERT INTO employees(full_name,department,position,email) VALUES('SAMPLE, MARIA L.','Purchasing','Staff','smart-fixture@gmail.com')");
$smartEmployee=one("SELECT * FROM employees WHERE email='smart-fixture@gmail.com'");$smartEmployee['type']='employee';
$cfg=monday_report_config(2026,3);$map=decoded($cfg['column_map']);
$items=[['id'=>'999','name'=>$employee['full_name'],'group'=>['id'=>$cfg['group_id']],'parent_item'=>null],['id'=>'1000','name'=>'UNKNOWN, SAMPLE','group'=>['id'=>$cfg['group_id']],'parent_item'=>null],['id'=>'1001','name'=>'SAMPLE, MARIA LAGERA','group'=>['id'=>$cfg['group_id']],'parent_item'=>null]];
$selected=['id'=>$cfg['group_id'],'items_page'=>['cursor'=>null,'items'=>$items]];
$board=['id'=>$cfg['board_id'],'name'=>$cfg['board_title'],'groups'=>[['id'=>$cfg['group_id'],'title'=>$cfg['group_title']]],'columns'=>array_values($map),'selected'=>[$selected]];
$api=fn(string $q)=>['boards'=>[$board]];
function render(string $name,array $params,callable $fn): void {
 global $out;$_GET=$params;ob_start();$fn();$html=ob_get_clean();
 if(!str_contains($html,'v2.4.1')||!str_contains($html,'id="main-content"'))throw new RuntimeException('Failed to render '.$name);
 file_put_contents($out.'/'.$name.'.html',$html);
}
render('dashboard',[],fn()=>view_dashboard($staff));
render('sources',['tab'=>'sources'],fn()=>view_quarterly($staff));
render('quarterly',[],fn()=>view_quarterly($staff));
render('employees',[],fn()=>view_employees($staff));
render('sync',['tab'=>'sync'],fn()=>view_employees($staff));
render('profile',['id'=>$employee['id']],fn()=>view_employee($staff,(int)$employee['id']));
render('requests',[],fn()=>view_requests($staff));
query('INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version) VALUES(?,2026,2,?,?,?,?)',[$employee['id'],json(['performance','absences']),hash('sha256','mobile-request-fixture'),'report-fixture@gmail.com','1.1']);
$mobileRequestId=(int)db()->lastInsertId();
render('request-detail',['id'=>(string)$mobileRequestId],fn()=>view_request($staff,$mobileRequestId));
foreach(['pending','email_failed','completed'] as $status){
 query('INSERT INTO requests(employee_id,report_year,quarter,requested,request_hash,submitted_email,consent_version,status,snapshot) VALUES(?,2026,2,?,?,?,?,?,?)',[$employee['id'],json(['performance','incentives']),hash('sha256','restricted-fixture-'.$status),'report-fixture@gmail.com','1.1',$status,json(['performance'=>78.5,'incentives'=>93.21])]);
 $restrictedId=(int)db()->lastInsertId();
 render('restricted-'.$status,['id'=>(string)$restrictedId],fn()=>view_request($staff,$restrictedId));
}
render('settings',['year'=>'2026','quarter'=>'3','from'=>'reports'],fn()=>view_settings($staff));
render('staff',[],fn()=>view_staff($staff));
render('staff-add',['mode'=>'add'],fn()=>view_staff($staff));
render('connect',['year'=>'2026','quarter'=>'3','step'=>'board'],fn()=>view_monday_report_sources($staff));
render('links',['year'=>'2026','quarter'=>'3','tab'=>'candidates'],fn()=>view_monday_report_links($staff,$api));
render('manual',['year'=>'2026','quarter'=>'3','tab'=>'manual','item_id'=>'1000'],fn()=>view_monday_report_links($staff,$api));
render('unmatched',['year'=>'2026','quarter'=>'3','tab'=>'unmatched'],fn()=>view_monday_report_links($staff,$api));
render('resolve',['year'=>'2026','quarter'=>'3','tab'=>'resolve','item_id'=>'1001','employee_id'=>(string)$smartEmployee['id']],fn()=>view_monday_report_links($staff,$api));
render('login',[],fn()=>view_home());
render('notice',[],fn()=>view_error('This Google account is not authorized for this portal. Contact HR.'));
render('employee-no-period',[],fn()=>view_new($smartEmployee));
transactional(fn()=>monday_report_link_write($cfg,$employee,['id'=>'999','name'=>$employee['full_name']],(int)$staff['id']));
query('UPDATE periods SET is_open=1 WHERE report_year=2026 AND quarter=3');
render('verified',['year'=>'2026','quarter'=>'3','tab'=>'verified'],fn()=>view_monday_report_links($staff,$api));
render('employee-portal',[],fn()=>view_new($employee));
$_SESSION['submission_receipt']='MR-2026-000123';
render('submitted',[],fn()=>view_submitted($employee));
require_once dirname(__DIR__).'/app/smtp.php';
$emailFixture=['id'=>123,'report_year'=>2026,'quarter'=>3,'requested'=>json(array_keys(requestable_labels())),'snapshot'=>json(['performance'=>78.5,'absences'=>1.44,'tardiness'=>6,'minor'=>0,'serious'=>0])];
$boundary='myrecords_fixture_boundary';
file_put_contents($out.'/email-fixture.eml',"MIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$boundary\"\r\n\r\n".records_email_mime($emailFixture,$boundary));
echo "Rendered production UI views using isolated synthetic data.\n";
