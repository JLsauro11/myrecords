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
$cfg=monday_report_config(2026,3);$map=decoded($cfg['column_map']);
$items=[['id'=>'999','name'=>$employee['full_name'],'group'=>['id'=>$cfg['group_id']],'parent_item'=>null],['id'=>'1000','name'=>'UNKNOWN, SAMPLE','group'=>['id'=>$cfg['group_id']],'parent_item'=>null]];
$selected=['id'=>$cfg['group_id'],'items_page'=>['cursor'=>null,'items'=>$items]];
$board=['id'=>$cfg['board_id'],'name'=>$cfg['board_title'],'groups'=>[['id'=>$cfg['group_id'],'title'=>$cfg['group_title']]],'columns'=>array_values($map),'selected'=>[$selected]];
$api=fn(string $q)=>['boards'=>[$board]];
function render(string $name,array $params,callable $fn): void {
 global $out;$_GET=$params;ob_start();$fn();$html=ob_get_clean();
 if(!str_contains($html,'v2.0.0')||!str_contains($html,'id="main-content"'))throw new RuntimeException('Failed to render '.$name);
 file_put_contents($out.'/'.$name.'.html',$html);
}
render('dashboard',[],fn()=>view_dashboard($staff));
render('sources',['tab'=>'sources'],fn()=>view_quarterly($staff));
render('quarterly',[],fn()=>view_quarterly($staff));
render('employees',[],fn()=>view_employees($staff));
render('sync',['tab'=>'sync'],fn()=>view_employees($staff));
render('profile',['id'=>$employee['id']],fn()=>view_employee($staff,(int)$employee['id']));
render('requests',[],fn()=>view_requests($staff));
render('settings',['year'=>'2026','quarter'=>'3','from'=>'reports'],fn()=>view_settings($staff));
render('staff',[],fn()=>view_staff($staff));
render('staff-add',['mode'=>'add'],fn()=>view_staff($staff));
render('connect',['year'=>'2026','quarter'=>'3','step'=>'board'],fn()=>view_monday_report_sources($staff));
render('links',['year'=>'2026','quarter'=>'3','tab'=>'candidates'],fn()=>view_monday_report_links($staff,$api));
render('manual',['year'=>'2026','quarter'=>'3','tab'=>'manual','item_id'=>'1000'],fn()=>view_monday_report_links($staff,$api));
render('unmatched',['year'=>'2026','quarter'=>'3','tab'=>'unmatched'],fn()=>view_monday_report_links($staff,$api));
render('login',[],fn()=>view_home());
transactional(fn()=>monday_report_link_write($cfg,$employee,['id'=>'999','name'=>$employee['full_name']],(int)$staff['id']));
query('UPDATE periods SET is_open=1 WHERE report_year=2026 AND quarter=3');
render('verified',['year'=>'2026','quarter'=>'3','tab'=>'verified'],fn()=>view_monday_report_links($staff,$api));
render('employee-portal',[],fn()=>view_new($employee));
echo "Rendered production UI views using isolated synthetic data.\n";
