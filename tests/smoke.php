<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/smtp.php';
require dirname(__DIR__).'/app/email_usage.php';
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
