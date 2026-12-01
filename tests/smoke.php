<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('MYRECORDS',true);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/smtp.php';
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
echo "MyRecords smoke checks passed.\n";
