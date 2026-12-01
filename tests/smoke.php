<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/smtp.php';
require dirname(__DIR__).'/app/email_usage.php';
require dirname(__DIR__).'/app/monday_employees.php';
require dirname(__DIR__).'/app/monday_sync.php';
require dirname(__DIR__).'/app/monday_reports.php';
require dirname(__DIR__).'/app/actions.php';
require dirname(__DIR__).'/app/deletion.php';
function check(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function expect_failure(callable $f): void {try{$f();}catch(DomainException $e){return;}throw new RuntimeException('Expected validation failure');}
check(email_value(' TEST@GMAIL.COM ')==='test@gmail.com','Normalize email');
check(email_value('',true)===null,'Optional email');
expect_failure(fn()=>email_value("x@example.com\r\nBcc: bad@example.com"));
check(count(labels())===6,'Six supported records');
$_POST=['records'=>['incentives','absences','absences']];check(requested_fields()===['absences','incentives'],'Canonical record keys');
$_POST=['records'=>[['bad']]];expect_failure(fn()=>requested_fields());
$_POST=['year'=>'2026','quarter'=>'4'];check(period_input()===[2026,4],'Quarter validation');
$_POST=['year'=>'2026','quarter'=>'5'];expect_failure(fn()=>period_input());
$_POST=['values'=>['absences'=>'1.44','performance'=>'80.80','tardiness'=>'82','minor'=>'0']];
check(values_input(['absences','performance','tardiness','minor'],true)===['absences'=>1.44,'performance'=>80.8,'tardiness'=>82,'minor'=>0],'Record validation');
check(format_value('tardiness',82)==='82 mins','Minutes label');
check(format_value('performance',80.8)==='80.8%','Percentage label');
$_POST=['values'=>['performance'=>'101']];expect_failure(fn()=>values_input(['performance'],true));
$_POST=['values'=>['minor'=>'1.5']];expect_failure(fn()=>values_input(['minor'],true));
$_POST=['values'=>[]];expect_failure(fn()=>values_input(['absences'],true));
check(reference(['report_year'=>2026,'id'=>12])==='MR-2026-000012','Reference');
$r=['id'=>12,'report_year'=>2026,'quarter'=>3,'requested'=>json(['performance','absences']),'snapshot'=>json(['absences'=>1.44,'performance'=>80.8])];
$parts=records_email_content($r);
foreach($parts as $part){
 check(str_contains($part,'80.8%')&&str_contains($part,'1.44 times'),'Requested records included');
 check(!str_contains($part,'Incentives Percentage')&&!str_contains($part,'NOD - Minor')&&!str_contains($part,'page=release'),'No extra records or portal link');
 check(str_contains($part,'Q3 2026')&&str_contains($part,'MR-2026-000012'),'Period and reference');
}
$mime=records_email_mime($r,'test_boundary');check(str_contains($mime,'text/plain')&&str_contains($mime,'text/html'),'Multipart mail');
$bad=$r;$bad['snapshot']=json(['performance'=>80.8,'incentives'=>55]);expect_failure(fn()=>validated_snapshot($bad));
$bad=$r;$bad['snapshot']=json(['performance'=>80.8,'absences'=>1.44,'minor'=>0]);expect_failure(fn()=>validated_snapshot($bad));
$bad=$r;$bad['snapshot']=json(['performance'=>101,'absences'=>1.44]);expect_failure(fn()=>validated_snapshot($bad));
// Credit parsing uses official account-plan fixtures, never SMTP send counts.
$login='test@smtp-brevo.com';
$account=['relay'=>['enabled'=>true,'data'=>['userName'=>$login]],'plan'=>[['type'=>'free','creditsType'=>'sendLimit','credits'=>250],['type'=>'sms','creditsType'=>'sendLimit','credits'=>15]]];
check(brevo_usage_from_account($account,$login)===['status'=>'daily','limit'=>300,'remaining'=>250,'used'=>50],'Free balance from provider, ignore SMS');
foreach([0,300] as $remaining){$x=$account;$x['plan'][0]['credits']=$remaining;$v=brevo_usage_from_account($x,$login);check($v['remaining']===$remaining&&$v['used']===300-$remaining,'Free balance boundary');}
foreach([301,-1,1.5,null,false,'NaN'] as $bad){$x=$account;$x['plan'][0]['credits']=$bad;check(brevo_usage_from_account($x,$login)['status']==='invalid_balance','No fabricated balance');}
check(brevo_usage_from_account($account,'other@smtp-brevo.com')['status']==='account_mismatch','Reject wrong SMTP account');
$x=$account;unset($x['relay']);check(brevo_usage_from_account($x,$login)['status']==='account_unverified','Reject missing account identity');
$x=$account;$x['plan'][0]['creditsType']='other';check(brevo_usage_from_account($x,$login)['status']==='unknown_plan','Reject unknown credit type');
$x=$account;$x['plan'][]=$x['plan'][0];check(brevo_usage_from_account($x,$login)['status']==='unknown_plan','Reject duplicate plans');
$x=$account;$x['plan'][]=['type'=>'payAsYouGo','creditsType'=>'sendLimit','credits'=>100];check(brevo_usage_from_account($x,$login)['status']==='unknown_plan','Mixed free/prepaid is not assumed daily');
$x=$account;$x['plan']=[['type'=>'subscription','creditsType'=>'sendLimit','credits'=>4321],['type'=>'payAsYouGo','creditsType'=>'sendLimit','credits'=>100]];
$v=brevo_usage_from_account($x,$login);check($v['status']==='other_plan'&&!isset($v['limit'])&&$v['balances'][0]['remaining']===4321&&$v['balances'][1]['remaining']===100,'Paid and prepaid separate, no daily estimate');
check(brevo_account_usage(['smtp_host'=>'smtp-relay.brevo.com','smtp_user'=>$login])['status']==='not_configured','Optional API key');
check(brevo_account_usage(['smtp_host'=>'smtp.hostinger.com'])['status']==='not_brevo','Other SMTP provider');
$cache=['fingerprint'=>'test','result'=>['status'=>'daily','checked_at'=>100]];
check(usage_cache_hit($cache,'test',60,159)&&!usage_cache_hit($cache,'test',60,160)&&!usage_cache_hit($cache,'wrong',60,101),'Cache expiry and config invalidation');
echo "MyRecords smoke checks passed.\n";

check(monday_employee_name_key('SAURO, TEST NAME')===monday_employee_name_key('Test Name Sauro'),'Normalized exact name');
check(monday_employee_name_key('SAURO, TEST NAME A')!==monday_employee_name_key('Test Name Sauro'),'Missing name token is not exact match');
check(monday_employee_email('a@gmail.cm',[])[0]===null,'Do not register unverified domain');
check(monday_employee_email('a@icloud.com',[])[0]===null,'Do not register unsupported email');
check(monday_employee_email(' A@GMAIL.COM ',[])[0]==='a@gmail.com','Gmail normalization');
check(monday_employee_email('a@company.example',['company.example'])[0]==='a@company.example','Explicit Workspace domain');
$source=['board'=>'100','group'=>'g','group_title'=>'Master','domains'=>[],'rows'=>[
 ['item_id'=>'1','full_name'=>'DOE, JANE','department'=>'HR','position'=>'Staff','email'=>'jane@gmail.com'],
 ['item_id'=>'2','full_name'=>'NEW, SAM','department'=>'IT','position'=>'Staff','email'=>''],
 ['item_id'=>'3','full_name'=>'NEW, JOE','department'=>'IT','position'=>'Staff','email'=>'joe@gmail.cm']
]];
$local=[['id'=>10,'full_name'=>'Jane Doe','email'=>'jane@gmail.com','department'=>'HR','position'=>'Old'],['id'=>11,'full_name'=>'Local Only','email'=>'local@gmail.com','department'=>'HR','position'=>'Staff']];
$plan=monday_employee_plan($source,$local,[]);
check(array_column($plan,'action')===['link','create','create','local_only'],'Link, add no-email, add invalid-domain, retain local');
check($plan[1]['email']===null&&$plan[2]['email']===null,'Unsafe emails are never registered');
$link=[['board_id'=>'100','item_id'=>'1','employee_id'=>10]];
$plan=monday_employee_plan($source,$local,$link);
check($plan[0]['action']==='update','Existing stable item link updates profile');
$changed=$source;$changed['rows'][0]['email']='changed@gmail.com';
check(monday_employee_plan($changed,$local,$link)[0]['action']==='update','Linked same-person email change applies');
$blankLocal=$local;$blankLocal[0]['email']=null;
check(monday_employee_plan($source,$blankLocal,$link)[0]['action']==='update','Fill previously missing email');
$cleared=$source;$cleared['rows'][0]['email']='';
$clearPlan=monday_employee_plan($cleared,$local,$link);
check($clearPlan[0]['action']==='update'&&$clearPlan[0]['email']===null,'Cleared source email revokes registration');
$invalid=$source;$invalid['rows'][0]['email']='jane@gmail.cm';
$invalidPlan=monday_employee_plan($invalid,$local,$link);
check($invalidPlan[0]['action']==='update'&&$invalidPlan[0]['email']===null,'Invalid source email revokes registration');
$otherIdentity=$changed;$otherIdentity['rows'][0]['full_name']='DIFFERENT PERSON';
check(monday_employee_plan($otherIdentity,$local,$link)[0]['action']==='review','Simultaneous substantive name and email changes require review');
$existingEmail=$source;$existingEmail['rows'][0]['email']='local@gmail.com';
check(monday_employee_plan($existingEmail,$local,$link)[0]['action']==='review','Email owned by another employee blocked');
check(monday_sync_cron_active('2026-12-01 10:00:00',strtotime('2026-12-01 10:05:00'))&&!monday_sync_cron_active(null,time())&&!monday_sync_cron_active('2026-12-01 10:00:00',strtotime('2026-12-01 10:20:00')),'Cron heartbeat state');
$conflict=$source;$conflict['rows'][0]['full_name']='DIFFERENT PERSON';
check(monday_employee_plan($conflict,$local,[])[0]['action']==='review','No email-only identity match');
$dupe=$source;$dupe['rows'][1]['email']='jane@gmail.com';
check(monday_employee_plan($dupe,$local,[])[0]['action']==='review'&&monday_employee_plan($dupe,$local,[])[1]['action']==='review','Duplicate source emails blocked');
check(monday_employee_digest($source,$plan)!==monday_employee_digest($changed,$plan),'Changed source invalidates preview');
echo "Monday employee sync planner checks passed.\n";

$_POST=['full_name'=>'Test Employee','department'=>'IT','position'=>'Staff','location'=>'','email'=>'test@gmail.com','employment_status'=>'Active','enabled'=>'yes'];
check(employee_input()===['Test Employee','IT','Staff','','test@gmail.com','Active',1],'Employee input without Company');
check(deletion_ids(['4','2','4'])===[2,4],'Bulk deletion normalizes unique IDs');
expect_failure(fn()=>deletion_ids([]));
expect_failure(fn()=>deletion_ids(['0']));
expect_failure(fn()=>deletion_ids([['1']]));
expect_failure(fn()=>deletion_ids(array_fill(0,51,'1')));
$s=['employee'=>['id'=>1],'requests'=>[['id'=>5]],'quarterly'=>[],'employees'=>[]];
expect_failure(fn()=>deletion_assert_consent('employee',$s,'test',true,false));
expect_failure(fn()=>deletion_assert_consent('requests',$s,'',true,false));
expect_failure(fn()=>deletion_assert_consent('requests',$s,'test',false,false));
expect_failure(fn()=>deletion_assert_consent('employee',$s,'test',true,true));
deletion_assert_consent('requests',$s,'test',true,false);
check(deletion_digest('requests',[5],$s)!==deletion_digest('requests',[6],$s),'Different target invalidates deletion preview');
check(deletion_preview_valid(['kind'=>'requests','actor'=>'1','time'=>100],['id'=>1],700)&&!deletion_preview_valid(['kind'=>'requests','actor'=>'1','time'=>100],['id'=>2],100)&&!deletion_preview_valid(['kind'=>'requests','actor'=>'1','time'=>100],['id'=>1],701),'Preview bound to admin and expiry');
check(!deletion_preview_valid(['kind'=>'employee','actor'=>'1','time'=>100],['id'=>1],100),'Stale employee deletion previews rejected');
echo "Reviewed deletion checks passed.\n";

$edit=['id'=>1,'full_name'=>'Fixture','department'=>'IT','email'=>'old@gmail.com','access_version'=>1,'enabled'=>1];
$newEdit=$edit;$newEdit['email']='new@gmail.com';
check(employee_edit_revision($edit)!==employee_edit_revision($newEdit),'Background email change invalidates stale employee edit form');

check(monday_report_number('performance','93.2%')===93.2,'Percentage points preserved');
check(monday_report_number('absences','4.44 times')===4.44,'Fractional frequency preserved');
check(monday_report_number('tardiness','308 mins')===308,'Minutes parsed');
check(monday_report_number('minor','0 minor NOD')===0,'Explicit zero preserved');
check(monday_report_number('serious','2 serious NODs')===2,'Serious NOD parsed');
foreach(['','N/A','-1','101%','1,000%','0.00001%'] as $bad)expect_failure(fn()=>monday_report_number('performance',$bad));
expect_failure(fn()=>monday_report_number('tardiness','1.5 mins'));
expect_failure(fn()=>monday_report_number('minor','1 serious NOD'));
$testItems=[['id'=>'10','name'=>'DOE, JANE'],['id'=>'11','name'=>'SMITH, SAM']];
check(monday_report_choose_item('Jane Doe',['Jane Doe','Sam Smith'],$testItems)['id']==='10','Unique normalized full name');
expect_failure(fn()=>monday_report_choose_item('Jane A Doe',['Jane A Doe'],$testItems));
expect_failure(fn()=>monday_report_choose_item('Jane Doe',['Jane Doe','DOE JANE'],$testItems));
expect_failure(fn()=>monday_report_choose_item('Jane Doe',['Jane Doe'],[...$testItems,['id'=>'12','name'=>'Jane Doe']]));
$meta=['board'=>'100','title'=>'Test incentive','groups'=>['group'=>'Quarter'],'columns'=>[]];$selected=[];
foreach(monday_report_titles() as $k=>$title){$selected[$k]='col_'.$k;$meta['columns'][$selected[$k]]=['id'=>$selected[$k],'title'=>$title,'type'=>'formula'];}
$map=monday_report_mapping($meta,'group',$selected);
$cfg=['report_year'=>2026,'quarter'=>3,'board_id'=>'100','group_id'=>'group','board_title'=>'Test incentive','group_title'=>'Quarter','column_map'=>json($map)];
check(monday_report_validate_mapping($cfg,$meta)===$map,'Validated source mapping');
$reordered=$map;foreach($reordered as &$col){$col=['type'=>$col['type'],'title'=>$col['title'],'id'=>$col['id']];}unset($col);
$cfgReordered=$cfg;$cfgReordered['column_map']=json($reordered);
check(monday_report_validate_mapping($cfgReordered,$meta)===$map,'Database JSON key ordering does not invalidate mapping');
$changedMeta=$meta;$changedMeta['columns']['col_performance']['title']='Different';
expect_failure(fn()=>monday_report_validate_mapping($cfg,$changedMeta));
$duplicate=$selected;$duplicate['minor']=$duplicate['serious'];expect_failure(fn()=>monday_report_mapping($meta,'group',$duplicate));
$raw=['performance'=>'100%','absences'=>'4.44 times','tardiness'=>'60 mins','minor'=>'0 minor NOD','serious'=>'1 serious NOD','incentives'=>'75%'];
$apiCalls=0;
$api=function(string $q)use(&$apiCalls,$meta,$map,$raw){
 $apiCalls++;
 if(str_contains($q,'selected: groups'))return ['boards'=>[['id'=>'100','name'=>'Test incentive','groups'=>[['id'=>'group','title'=>'Quarter']],'columns'=>array_values($meta['columns']),'selected'=>[['id'=>'group','items_page'=>['cursor'=>null,'items'=>[['id'=>'10','name'=>'DOE, JANE','group'=>['id'=>'group'],'parent_item'=>null]]]]]]]];
 $vals=[];foreach($map as $k=>$c)if(str_contains($q,json($c['id'])))$vals[]=['id'=>$c['id'],'type'=>'formula','text'=>'','display_value'=>$raw[$k]];
 check(count($vals)<=5,'Formula column query capped at five');
 return ['items'=>[['id'=>'10','name'=>'DOE, JANE','board'=>['id'=>'100'],'group'=>['id'=>'group'],'parent_item'=>null,'column_values'=>$vals]]];
};
$report=monday_report_read($cfg,['full_name'=>'Jane Doe'],array_keys(labels()),$api,['Jane Doe']);
check($apiCalls===3&&$report['values']===['performance'=>100,'absences'=>4.44,'tardiness'=>60,'minor'=>0,'serious'=>1,'incentives'=>75],'On-demand read, formula split, all six verified');
$apiCalls=0;$report=monday_report_read($cfg,['full_name'=>'Jane Doe'],['absences'],$api,['Jane Doe']);
check($apiCalls===2&&$report['values']===['absences'=>4.44],'Only requested values fetched');
$req=['id'=>1,'employee_id'=>9,'report_year'=>2026,'quarter'=>3,'requested'=>json(['absences'])];$emp=['full_name'=>'Jane Doe','email'=>'fixture@gmail.com','access_version'=>1];
$hash=monday_report_preview_key($req,$emp,$report);$changedReport=$report;$changedReport['values']['absences']=5;
check($hash!==monday_report_preview_key($req,$emp,$changedReport),'Changed Monday value invalidates preview');
$emp['access_version']=2;check($hash!==monday_report_preview_key($req,$emp,$report),'Changed access invalidates preview');
echo "Monday incentive source checks passed.\n";
