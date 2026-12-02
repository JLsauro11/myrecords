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
require dirname(__DIR__).'/app/monday_report_links.php';
require dirname(__DIR__).'/app/actions.php';
require dirname(__DIR__).'/app/deletion.php';
function check(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function expect_failure(callable $f): void {try{$f();}catch(DomainException $e){return;}throw new RuntimeException('Expected validation failure');}
$rememberFixture=str_repeat('a',32).'.'.str_repeat('b',64);
check(remember_parts($rememberFixture)===['selector'=>str_repeat('a',32),'validator'=>str_repeat('b',64)],'Remember token has strict random token shape');
foreach([null,[],'',str_repeat('a',96),$rememberFixture."\n",strtoupper($rememberFixture)] as $bad)check(remember_parts($bad)===null,'Invalid remember cookie rejected');
check(REMEMBER_LIFETIME===2592000&&REMEMBER_RENEW_WINDOW===2505600,'Thirty-day rolling trusted-device policy');
$opt=remember_optin_nonce();
check(!remember_consume_optin('employee',$opt),'Employee cannot opt into HR persistent login');
$opt=remember_optin_nonce();
check(!remember_consume_optin('staff','bad'),'Untrusted opt-in rejected');
$opt=remember_optin_nonce();
check(remember_consume_optin('staff',$opt)&&!remember_consume_optin('staff',$opt),'Single-use browser-bound HR opt-in');
check(email_value(' TEST@GMAIL.COM ')==='test@gmail.com','Normalize email');
check(email_value('',true)===null,'Optional email');
expect_failure(fn()=>email_value("x@example.com\r\nBcc: bad@example.com"));
check(count(labels())===6,'Six legacy/internal source keys retained');
check(array_keys(requestable_labels())===['performance','absences','tardiness','minor','serious'],'Exactly five employee-disclosable records');
$_POST=['records'=>['serious','absences','absences']];check(requested_fields()===['absences','serious'],'Canonical record keys');
foreach([['incentives'],['absences','incentives'],[['bad']],['unknown'],[],['field'=>'absences']] as $selection){$_POST=['records'=>$selection];expect_failure(fn()=>requested_fields());}
check(request_fields_allowed(array_keys(requestable_labels())),'All five public records permitted');
foreach([['incentives'],['performance','incentives'],['performance','performance'],[],[['bad']]] as $selection)expect_failure(fn()=>assert_releasable_fields($selection));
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
check(str_contains($mime,'multipart/related')&&str_contains($mime,'Content-ID: <rs8-myrecords-logo@myrecords.local>'),'Embedded email logo');
check(str_contains($parts['html'],'cid:rs8-myrecords-logo@myrecords.local')&&!str_contains($parts['html'],'src="http'),'No remote email images');
$png=base64_decode(records_email_logo_b64(),true);
check(is_string($png)&&str_starts_with($png,"\x89PNG\r\n\x1a\n"),'Valid PNG signature');
$offset=8;$idat='';$end=false;$dimensions=null;
while($offset+12<=strlen($png)){
 $len=unpack('N',substr($png,$offset,4))[1];
 check($len<=strlen($png)-$offset-12,'Complete PNG chunk');
 $chunk=substr($png,$offset+4,4+$len);$type=substr($chunk,0,4);$bytes=substr($chunk,4);
 check(hash('crc32b',$chunk,true)===substr($png,$offset+8+$len,4),'Valid PNG chunk CRC: '.$type);
 if($type==='IHDR')$dimensions=unpack('Nwidth/Nheight',substr($bytes,0,8));
 if($type==='IDAT')$idat.=$bytes;
 $offset+=12+$len;
 if($type==='IEND'){$end=true;break;}
}
check($end&&$offset===strlen($png)&&$dimensions===['width'=>208,'height'=>63],'Complete embedded logo dimensions');
check(is_string(zlib_decode($idat)),'Embedded PNG pixel stream decodes');
check(str_contains($parts['html'],'VERIFIED VALUE')&&str_contains($parts['html'],'Confidential employee information'),'Premium email template sections');
$bad=$r;$bad['snapshot']=json(['performance'=>80.8,'incentives'=>55]);expect_failure(fn()=>validated_snapshot($bad));
$bad=$r;$bad['snapshot']=json(['performance'=>80.8,'absences'=>1.44,'minor'=>0]);expect_failure(fn()=>validated_snapshot($bad));
$bad=$r;$bad['snapshot']=json(['performance'=>101,'absences'=>1.44]);expect_failure(fn()=>validated_snapshot($bad));
foreach(['pending','email_failed','completed'] as $state){
 $restricted=$r;$restricted['status']=$state;$restricted['requested']=json(['performance','incentives']);$restricted['snapshot']=json(['performance'=>80.8,'incentives'=>55]);
 expect_failure(fn()=>validated_snapshot($restricted));
 expect_failure(fn()=>records_email_content($restricted));
 expect_failure(fn()=>records_email_mime($restricted,'restricted_fixture'));
 expect_failure(fn()=>send_release_email('fixture@example.test',$restricted));
}
$restricted=$r;$restricted['requested']=json(['incentives']);$restricted['snapshot']=json(['incentives'=>55]);expect_failure(fn()=>records_email_content($restricted));
$extra=$r;$extra['snapshot']=json(['performance'=>80.8,'absences'=>1.44,'incentives'=>55]);expect_failure(fn()=>records_email_content($extra));
$five=$r;$five['requested']=json(array_keys(requestable_labels()));$five['snapshot']=json(['performance'=>80.8,'absences'=>0,'tardiness'=>0,'minor'=>0,'serious'=>0]);
foreach(records_email_content($five) as $part){foreach(requestable_labels() as $label)check(str_contains($part,$label),'All allowed labels rendered');check(!str_contains($part,'Incentives Percentage'),'Confidential field omitted');}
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
foreach([300=>'available',31=>'available',30=>'low',11=>'low',10=>'critical',1=>'critical',0=>'exhausted'] as $n=>$level){
 $usage=['status'=>'daily','limit'=>300,'remaining'=>$n,'used'=>300-$n];
 check(brevo_credit_level($usage)===$level,'Credit threshold '.$n);
 if($n===0)expect_failure(fn()=>brevo_require_send_credit($usage));else brevo_require_send_credit($usage);
}
foreach(['access_denied','unavailable','not_configured','account_mismatch','rate_limited'] as $status)expect_failure(fn()=>brevo_require_send_credit(['status'=>$status]));
brevo_require_send_credit(['status'=>'not_brevo']);
check(brevo_credit_level(['status'=>'daily','limit'=>300,'remaining'=>0,'used'=>0])==='unknown','Inconsistent balance never unlocks send');
check(brevo_credit_transition('unknown','low')==='low'&&brevo_credit_transition('available','critical')==='low'&&brevo_credit_transition('low','critical')===null,'Only one low-credit alert per threshold crossing');
check(brevo_credit_transition('critical','exhausted')==='exhausted'&&brevo_credit_transition('exhausted','exhausted')===null&&brevo_credit_transition('exhausted','critical')==='restored','Exhaustion and restoration transitions');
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
$now=strtotime('2026-12-01 10:00:00');
check(monday_sync_health('2026-12-01 09:57:00',$now)==='healthy'&&monday_sync_health('2026-12-01 09:56:59',$now)==='delayed'&&monday_sync_health('2026-12-01 09:50:00',$now)==='offline'&&monday_sync_health(null,$now)==='not_detected','Scheduler health thresholds');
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
check(monday_report_number('absences','.56')===0.56,'Monday leading decimal without zero');
check(monday_report_number('absences','.56 times')===0.56,'Leading decimal with correct unit');
check(monday_report_number('absences',',56 times')===0.56,'Leading comma decimal');
check(monday_report_number('absences',' .44 ')===0.44,'Whitespace around leading decimal');
check(monday_report_number('absences','.0')===0,'Explicit fractional zero');
check(monday_report_number('performance','.5%')===0.5,'Leading decimal percentage points');
foreach(['.',',','. times','-.56','..56','.5.6','.56 mins',',123','.00001','1,000','.56 and 1'] as $bad)expect_failure(fn()=>monday_report_number('absences',$bad));
expect_failure(fn()=>monday_report_number('tardiness','.56 mins'));
expect_failure(fn()=>monday_report_number('minor','.5 NOD'));
check(monday_report_number('absences',"0.56\u{00A0}times")===0.56,'Non-breaking space frequency');
check(monday_report_number('absences',"0.56\u{202F}times")===0.56,'Narrow space frequency');
check(monday_report_number('absences','0,56 times')===0.56,'Unambiguous comma decimal');
check(monday_report_number('absences','0.5600000000000001 times')===0.56,'Floating representation noise only');
check(monday_report_number('absences','0.560000 times')===0.56,'Trailing zero precision');
foreach(['0.55555 times','1,000 times','N/A 0.56 times','0.56 mins','-0.56 times','0.0000000000001 times'] as $bad)expect_failure(fn()=>monday_report_number('absences',$bad));
$numericColumn=['id'=>'absences_number','title'=>'Absences (Frequency)','type'=>'numbers'];
check(monday_report_cell_number('absences',['text'=>null,'number'=>0.56],$numericColumn)===0.56,'Typed numeric fallback');
check(monday_report_cell_number('absences',['text'=>'','number'=>0],$numericColumn)===0,'Typed explicit zero');
check(monday_report_cell_number('absences',['text'=>'0.56 times','number'=>0.56],$numericColumn)===0.56,'Formatted number preserved');
check(monday_report_values(['column_values'=>[['id'=>'absences_number','type'=>'numbers','text'=>'.56','number'=>0.56]]],['absences'],['absences'=>$numericColumn])===['absences'=>0.56],'Regression: exact Monday numbers response .56');
check(monday_report_cell_number('absences',['text'=>'.56','number'=>null],$numericColumn)===0.56,'Leading decimal text with no typed fallback');
check(monday_report_cell_number('absences',['display_value'=>'.56 times'],['id'=>'formula_absences','title'=>'Absences','type'=>'formula'])===0.56,'Leading decimal formula display');
check(monday_report_values(['column_values'=>[['id'=>'absences_number','type'=>'numbers','text'=>null,'number'=>0.56]]],['absences'],['absences'=>$numericColumn])===['absences'=>0.56],'NumbersValue scalar resolution through mapped item');
expect_failure(fn()=>monday_report_values(['column_values'=>[['id'=>'absences_number','type'=>'formula','display_value'=>'0.56 times']]],['absences'],['absences'=>$numericColumn]));
check(monday_report_cell_number('absences',['text'=>'','number'=>null],$numericColumn,false,$defaulted)===0&&$defaulted,'Explicit empty numeric cell defaults to zero');
check(monday_report_cell_number('absences',['text'=>null,'number'=>null],$numericColumn,false,$defaulted)===0&&$defaulted,'Explicit null numeric cell defaults to zero');
check(monday_report_cell_number('absences',['text'=>'','number'=>0],$numericColumn,false,$defaulted)===0&&!$defaulted,'Real numeric zero is not a blank default');
check(monday_report_cell_number('absences',['text'=>'','number'=>0.56],$numericColumn,false,$defaulted)===0.56&&!$defaulted,'Nonzero typed value preserved');
expect_failure(fn()=>monday_report_cell_number('absences',['text'=>''],$numericColumn));
expect_failure(fn()=>monday_report_cell_number('absences',['number'=>null],$numericColumn));
expect_failure(fn()=>monday_report_cell_number('absences',['text'=>'','number'=>'invalid'],$numericColumn));
expect_failure(fn()=>monday_report_cell_number('absences',['text'=>'N/A','number'=>null],$numericColumn));
foreach(labels() as $key=>$label){
 $textCol=['id'=>'fixture','title'=>$label,'type'=>'text'];
 foreach(['',null," \u{00A0} "] as $blank)check(monday_report_cell_number($key,['text'=>$blank],$textCol,false,$defaulted)===0&&$defaulted,'Explicit blank defaults for '.$key);
 expect_failure(fn()=>monday_report_cell_number($key,[],$textCol));
}
expect_failure(fn()=>monday_report_cell_number('absences',['text'=>'0.56 mins','number'=>0.56],$numericColumn));
$formulaColumn=['id'=>'absences_formula','title'=>'Absences (Frequency)','type'=>'formula'];
try{monday_report_cell_number('absences',['text'=>'','display_value'=>''],$formulaColumn);throw new RuntimeException('Blank formula must be retried');}
catch(MondayReportValueException $e){check($e->retryable&&$e->detail['api_field']==='display_value'&&$e->detail['received']==='(empty)','Blank formula diagnostics');}
check(monday_report_cell_number('absences',['text'=>'','display_value'=>null],$formulaColumn,true,$defaulted)===0&&$defaulted,'Confirmed blank formula defaults to zero');
expect_failure(fn()=>monday_report_cell_number('absences',['text'=>'0.56 times','display_value'=>''],$formulaColumn,true));
expect_failure(fn()=>monday_report_cell_number('absences',['text'=>''],$formulaColumn,true));
expect_failure(fn()=>monday_report_cell_number('absences',['display_value'=>''],$formulaColumn,true));
expect_failure(fn()=>monday_report_cell_number('absences',['text'=>'','display_value'=>'#DIV/0!'],$formulaColumn,true));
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
$fixtureEmployee=['id'=>9,'full_name'=>'Jane Doe'];$fixtureLink=['employee_id'=>9,'source_key'=>monday_report_config_key($cfg),'item_id'=>'10','employee_name'=>'Jane Doe','source_name'=>'DOE, JANE'];
$report=monday_report_read($cfg,$fixtureEmployee,array_keys(labels()),$api,$fixtureLink);
check($apiCalls===3&&$report['values']===['performance'=>100,'absences'=>4.44,'tardiness'=>60,'minor'=>0,'serious'=>1,'incentives'=>75],'On-demand read, formula split, all six verified');
$apiCalls=0;$report=monday_report_read($cfg,$fixtureEmployee,['absences'],$api,$fixtureLink);
check($apiCalls===2&&$report['values']===['absences'=>4.44],'Only requested values fetched');
$retryReads=0;
$retryApi=function(string $q)use($api,&$retryReads){$r=$api($q);if(isset($r['items'])&&$retryReads++===0)$r['items'][0]['column_values'][0]['display_value']='';return $r;};
$retryReport=monday_report_read($cfg,$fixtureEmployee,['absences'],$retryApi,$fixtureLink);
check($retryReads===2&&$retryReport['values']['absences']===4.44,'Empty formula retry once, same verified identity');
$emptyReads=0;$emptyApi=function(string $q)use($api,&$emptyReads){$r=$api($q);if(isset($r['items'])){$emptyReads++;$r['items'][0]['column_values'][0]['display_value']='';}return $r;};
$blankReport=monday_report_read($cfg,$fixtureEmployee,['absences'],$emptyApi,$fixtureLink);
check($emptyReads===2&&$blankReport['values']===['absences'=>0]&&$blankReport['blank_defaults']===['absences'],'Persistent explicit formula blank defaults after retry');
$allEmptyReads=0;
$allEmptyApi=function(string $q)use($api,&$allEmptyReads){
 $r=$api($q);if(isset($r['items'])){$allEmptyReads++;foreach($r['items'][0]['column_values'] as &$cell)$cell['display_value']=null;unset($cell);}return $r;
};
$allBlank=monday_report_read($cfg,$fixtureEmployee,array_keys(labels()),$allEmptyApi,$fixtureLink);
check($allEmptyReads===4&&$allBlank['values']===array_fill_keys(array_keys(labels()),0)&&$allBlank['blank_defaults']===array_keys(labels()),'All six blank fields default with bounded retries');
$brokenApi=function(string $q)use($api){$r=$api($q);if(isset($r['items']))unset($r['items'][0]['column_values'][0]['display_value']);return $r;};
expect_failure(fn()=>monday_report_read($cfg,$fixtureEmployee,['absences'],$brokenApi,$fixtureLink));
$missingColumnApi=function(string $q)use($api){$r=$api($q);if(isset($r['items']))$r['items'][0]['column_values']=[];return $r;};
expect_failure(fn()=>monday_report_read($cfg,$fixtureEmployee,['absences'],$missingColumnApi,$fixtureLink));
$retryErrorReads=0;
$retryErrorApi=function(string $q)use($api,&$retryErrorReads){$r=$api($q);if(isset($r['items'])){if($retryErrorReads++>0)fail('Monday unavailable');$r['items'][0]['column_values'][0]['display_value']='';}return $r;};
expect_failure(fn()=>monday_report_read($cfg,$fixtureEmployee,['absences'],$retryErrorApi,$fixtureLink));
$req=['id'=>1,'employee_id'=>9,'report_year'=>2026,'quarter'=>3,'requested'=>json(['absences'])];$emp=['full_name'=>'Jane Doe','email'=>'fixture@gmail.com','access_version'=>1];
$explicitZeroReport=$blankReport;$explicitZeroReport['blank_defaults']=[];
check(monday_report_preview_key($req,$emp,$blankReport)!==monday_report_preview_key($req,$emp,$explicitZeroReport),'Blank-default provenance included in approval preview');
$hash=monday_report_preview_key($req,$emp,$report);$changedReport=$report;$changedReport['values']['absences']=5;
check($hash!==monday_report_preview_key($req,$emp,$changedReport),'Changed Monday value invalidates preview');
$emp['access_version']=2;check($hash!==monday_report_preview_key($req,$emp,$report),'Changed access invalidates preview');
echo "Monday incentive source checks passed.\n";

$mc=['monday_api_token'=>'fixture-token','monday_employee_board_id'=>'123','monday_employee_group'=>'Fixture'];
$mcMeta=['group'=>'g','cols'=>['position'=>'p','department'=>'d','email'=>'e'],'types'=>['position'=>'text','department'=>'status','email'=>'email']];
$mcCalls=0;$cacheValue=null;
$mcApi=function(string $q)use(&$mcCalls){
 $mcCalls++;
 $b=['id'=>'123','name'=>'Fixture board','groups'=>[['id'=>'g','title'=>'Fixture']],'columns'=>[['id'=>'p','title'=>'Designation','type'=>'text'],['id'=>'d','title'=>'Department','type'=>'status'],['id'=>'e','title'=>'Email','type'=>'email']]];
 if(str_contains($q,'selected: groups'))$b['selected']=[['id'=>'g','items_page'=>['cursor'=>null,'items'=>[['id'=>'15','name'=>'FIXTURE, JANE','group'=>['id'=>'g'],'parent_item'=>null,'column_values'=>[['id'=>'p','text'=>'Staff'],['id'=>'d','text'=>'IT'],['id'=>'e','email'=>'fixture@gmail.com']]]]]]];
 return ['boards'=>[$b]];
};
$write=function(?array $c)use(&$cacheValue){$cacheValue=$c;};
$first=monday_employee_source($mc,$mcApi,null,$write);
check($mcCalls===2&&$cacheValue==$mcMeta&&count($first['rows'])===1,'Cold metadata discovery uses two calls');
$mcCalls=0;$second=monday_employee_source($mc,$mcApi,$cacheValue,$write);
check($mcCalls===1&&$first===$second,'Warm metadata cache uses a single API call');

check(monday_report_config_key($cfg)==monday_report_config_key($cfgReordered),'Canonical source key across database JSON order');
check(monday_report_linked_item($fixtureLink,$testItems)['id']==='10','Permanent item ID controls retrieval');
$changedIdentity=$fixtureEmployee;$changedIdentity['full_name']='Different Person';
expect_failure(fn()=>monday_report_assert_link($cfg,$changedIdentity,$fixtureLink));
$changedItem=[['id'=>'10','name'=>'Different person']];
expect_failure(fn()=>monday_report_linked_item($fixtureLink,$changedItem));
expect_failure(fn()=>monday_report_linked_item($fixtureLink,[['id'=>'11','name'=>'DOE, JANE']]));
$employees=[['id'=>9,'full_name'=>'Jane Doe','department'=>'HR'],['id'=>10,'full_name'=>'Sam Smith','department'=>'IT']];
$p=monday_report_link_proposals($employees,$testItems,[]);
check(count($p['proposed'])===2,'Unique names proposed, not automatically linked');
check(count(monday_report_link_proposals($employees,$testItems,[$fixtureLink])['proposed'])===1,'Already linked item excluded');
check(count(monday_report_link_proposals($employees,[...$testItems,['id'=>'12','name'=>'JANE DOE']],[])['proposed'])===1,'Ambiguous source never proposed');
$_POST=['period'=>'2026:3'];check(monday_report_request_period_input()===[2026,3],'Single valid period selection');
$_POST=['period'=>'2026:5'];expect_failure(fn()=>monday_report_request_period_input());


// Smart matching is advisory; exact bulk proposals and verified links are unchanged.
check(monday_report_name_hint('SAMPLE, MARIA LAGERA','SAMPLE, MARIA L.AGERA')['label']==='Spacing / punctuation variation','Internal punctuation suggestion');
check(monday_report_name_hint('SAMPLE, MARIA LAGERA','SAMPLE, MARIA L.')['label']==='Initial / full-name variation','Initial suggestion');
check(monday_report_name_hint('SAMPLE, MARIA LAGERA','SAMPLE, MARIA')['label']==='Missing / additional name component','Missing component suggestion');
check(monday_report_name_hint('SAMPLE, MARIA LAGERA','SAMPLE, MARIA LAGREA')['label']==='Possible spelling variation','Transposed letters suggestion');
check(monday_report_name_hint('SAMPLE, MARIA','OTHER, MARIA')===null,'One shared name alone is not a suggestion');
check(monday_report_name_hint('SAMPLE, MARIA','J. OTHER')===null,'Unrelated names not suggested');
$smartEmployees=[
 ['id'=>41,'full_name'=>'SAMPLE, MARIA L.','department'=>'Purchasing'],
 ['id'=>42,'full_name'=>'OTHER, MARIA','department'=>'IT'],
 ['id'=>43,'full_name'=>'DUPLICATE, JANE','department'=>'HR'],
 ['id'=>44,'full_name'=>'JANE DUPLICATE','department'=>'Sales'],
 ['id'=>45,'full_name'=>'TAKEN, SAM','department'=>'IT'],
 ['id'=>46,'full_name'=>'SOURCE, LEO','department'=>'IT']
];
$smartItems=[['id'=>'501','name'=>'SAMPLE, MARIA LAGERA'],['id'=>'502','name'=>'DUPLICATE, JANE'],['id'=>'503','name'=>'TAKEN, SAM'],['id'=>'504','name'=>'UNRELATED, GEORGE'],['id'=>'505','name'=>'SOURCE, LEO'],['id'=>'506','name'=>'LEO SOURCE'],['id'=>'507','name'=>'TAKEN, SAMUEL']];
$smartLinks=[['employee_id'=>45,'item_id'=>'507']];
$smartPlan=monday_report_link_proposals($smartEmployees,$smartItems,$smartLinks);
check($smartPlan['proposed']===[]&&count($smartPlan['unmatched'])===6,'Suggestions never enter exact bulk proposal');
$diag=monday_report_match_diagnostics($smartEmployees,$smartItems,$smartLinks,$smartPlan['unmatched']);
check($diag['501']['candidates'][0]['employee_id']==='41'&&$diag['501']['count']===1,'Ranked local identity suggestion');
check(in_array('duplicate_master',array_column($diag['502']['reasons'],'code'),true),'Duplicate masterlist reason');
check(in_array('already_linked',array_column($diag['503']['reasons'],'code'),true)&&$diag['503']['candidates'][0]['linked_item']==='507','Existing link conflict shown');
check($diag['504']['count']===0,'Unrelated source has no suggestion');
check(in_array('duplicate_source',array_column($diag['505']['reasons'],'code'),true),'Duplicate source name reason');
check($diag['505']['candidates'][0]['other_exact']===true,'Other source candidate warning');
monday_report_resolution_guard('501','501',null,$smartLinks);
expect_failure(fn()=>monday_report_resolution_guard('501','502',null,$smartLinks));
expect_failure(fn()=>monday_report_resolution_guard('501','501',$smartLinks[0],$smartLinks));
expect_failure(fn()=>monday_report_resolution_guard('507','507',null,$smartLinks));
echo "Smart identity suggestions and additive-only resolution checks passed.\n";


check(hr_push_endpoint('https://fcm.googleapis.com/fcm/send/example')==='https://fcm.googleapis.com','FCM allowed');
check(hr_push_endpoint('https://updates.push.services.mozilla.com/wpush/v2/example')!==null,'Mozilla allowed');
foreach(['http://fcm.googleapis.com/fcm/send/x','https://fcm.googleapis.com.evil.test/fcm/send/x','https://fcm.googleapis.com@127.0.0.1/a','https://127.0.0.1/a','https://fcm.googleapis.com:8443/fcm/send/x','https://fcm.googleapis.com/fcm/send/x#bad','https://fcm.googleapis.com/other'] as $bad)check(hr_push_endpoint($bad)===null,'Reject unsafe push destination');
$key=hr_push_key_details(hr_push_generate_pem());
$auth=hr_push_authorization($key,'https://fcm.googleapis.com','https://test.example.com',1700000000);
check(preg_match('/^vapid t=([^.]+)\.([^.]+)\.([A-Za-z0-9_-]+), k=([A-Za-z0-9_-]+)$/D',$auth,$m)===1,'VAPID header');
$unb64=fn($s)=>base64_decode(strtr($s,'-_','+/'),true);
check(strlen($unb64($m[3]))===64&&strlen($unb64($m[4]))===65,'VAPID P-256 raw signature and key');
$claims=decoded($unb64($m[2]));check($claims['aud']==='https://fcm.googleapis.com'&&$claims['exp']===1700003600,'VAPID audience and expiry');
$raw=$unb64($m[3]);$derPart=function($x){$x=ltrim($x,"\0");if($x==='')$x="\0";if(ord($x[0])>=128)$x="\0".$x;return "\x02".chr(strlen($x)).$x;};
$parts=$derPart(substr($raw,0,32)).$derPart(substr($raw,32));$der="\x30".chr(strlen($parts)).$parts;
check(openssl_verify($m[1].'.'.$m[2],$der,openssl_pkey_get_details($key['private'])['key'],OPENSSL_ALGO_SHA256)===1,'VAPID signature verifies');
echo "HR push endpoint and VAPID tests passed.\n";
