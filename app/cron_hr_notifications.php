<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('MYRECORDS',true);
require __DIR__.'/bootstrap.php';
require __DIR__.'/hr_notifications.php';
$_SESSION=[];if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
try{try{if(hr_credit_ready())brevo_monitored_usage(config());}catch(Throwable $e){error_log('MyRecords: credit monitor unavailable');}$r=hr_push_run();echo 'HR notifications: '.json($r).PHP_EOL;if($r['status']==='setup_required')exit(1);}
catch(Throwable $e){fwrite(STDERR,"HR notification worker unavailable. Check configuration and migration.\n");exit(1);}
