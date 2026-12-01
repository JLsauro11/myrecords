<?php
declare(strict_types=1);
// No public HTTP endpoint or token in the URL. Execute through Hostinger PHP cron.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('MYRECORDS',true);
require __DIR__.'/bootstrap.php';
require __DIR__.'/actions.php';
require __DIR__.'/monday_employees.php';
require __DIR__.'/monday_sync.php';
$_SESSION=[];if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
try{
 $r=monday_sync_run('automatic');
 echo $r===null?"Monday scheduler: manual mode, no employee changes.\n":"Monday scheduler: sync completed.\n";
}catch(Throwable $e){
 // Never print tokens, source records, SQL or employee email addresses.
 fwrite(STDERR,"Monday scheduler: sync unavailable or busy. Check MyRecords sync status.\n");exit(1);
}
