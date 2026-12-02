<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;
ini_set('display_errors','0');
date_default_timezone_set('Asia/Manila');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Content-Security-Policy: default-src \'self\'; style-src \'self\'; script-src \'self\'; img-src \'self\' data:; form-action \'self\'; frame-ancestors \'none\'; base-uri \'none\'');
session_name('MYRECORDS');
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
session_start();
require_once __DIR__.'/remember.php';
function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function route(string $page, array $params=[]): string { return '/index.php?'.http_build_query(['page'=>$page]+$params); }
function go(string $page, array $params=[]): never { header('Location: '.route($page,$params),true,303); exit; }
function fail(string $message): never { throw new DomainException($message); }
function flash(string $message,string $type='success'): void { $_SESSION['flash']=['message'=>$message,'type'=>$type]; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function check_csrf(): void { if (!is_string($_POST['csrf']??null)||!hash_equals(csrf(),$_POST['csrf'])) fail('Session expired. Refresh the page and try again.'); }
function field(string $name,int $max=254): string { $v=$_POST[$name]??''; if (!is_string($v)) fail('Invalid input.'); $v=trim($v); if(strlen($v)>$max) fail('Input is too long.'); return $v; }
function ident(mixed $v): int { if(!is_scalar($v)||!preg_match('/^[1-9][0-9]{0,15}$/',(string)$v)) fail('Invalid reference.'); return (int)$v; }
function email_value(string $v,bool $optional=false): ?string {
 $v=strtolower(trim($v)); if($optional&&$v==='')return null;
 if(strlen($v)>254||!filter_var($v,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$v))fail('Enter a valid email address.'); return $v;
}
function config(): array {
 static $c;
 if($c!==null)return $c;
 $path=dirname(__DIR__,2).'/myrecords-config.php';
 if(!is_file($path))throw new RuntimeException('Missing configuration');
 $c=require $path;
 if(!is_array($c)||!preg_match('~^https://[a-z0-9.-]+$~i',(string)($c['base_url']??'')))throw new RuntimeException('Invalid configuration');
 foreach(['db_host','db_name','db_user','db_password'] as $k)if(!is_string($c[$k]??null)||$c[$k]===''||str_starts_with($c[$k],'YOUR_'))throw new RuntimeException('Missing database configuration');
 return $c;
}
function db(): PDO {
 static $pdo;
 if(!$pdo){$c=config();$pdo=new PDO('mysql:host='.$c['db_host'].';dbname='.$c['db_name'].';charset=utf8mb4',$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);$pdo->exec("SET time_zone = '+08:00'");}
 return $pdo;
}
function query(string $sql,array $args=[]): PDOStatement { $q=db()->prepare($sql);$q->execute($args);return $q; }
function one(string $sql,array $args=[]): ?array { return query($sql,$args)->fetch()?:null; }
function all(string $sql,array $args=[]): array { return query($sql,$args)->fetchAll(); }
function json(mixed $v): string { return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE); }
function decoded(?string $v): array { return $v===null?[]:json_decode($v,true,512,JSON_THROW_ON_ERROR); }
function transactional(callable $f): mixed {
 db()->beginTransaction();try{$v=$f();db()->commit();return $v;}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function audit(string $event,?int $employee=null,?int $request=null,array $details=[]): void {
 $s=$_SESSION['identity']??[];
 query('INSERT INTO audit_log(actor_type,actor_id,event,employee_id,request_id,details) VALUES(?,?,?,?,?,?)',[$s['type']??'system',$s['id']??null,$event,$employee,$request,json($details)]);
}
function identity(): ?array {
 $s=$_SESSION['identity']??null;
 if(!$s)return remember_restore();
 $remembered=($s['type']??null)==='staff'&&isset($s['remember_selector']);
 if(!$remembered&&(time()-($s['issued']??0)>28800||time()-($s['last']??0)>1800)){unset($_SESSION['identity']);return null;}
 $table=$s['type']==='staff'?'staff':'employees';
 $row=one("SELECT * FROM $table WHERE id=?",[$s['id']]);
 if(!$row||!$row['enabled']||(int)$row['access_version']!==(int)$s['version']||$row['email']!==$s['email']||$row['google_sub']!==$s['sub']||($table==='employees'&&$row['employment_status']!=='Active')){unset($_SESSION['identity']);return null;}
 if($remembered&&!remember_validate_session($s,$row)){unset($_SESSION['identity']);return null;}
 $_SESSION['identity']['last']=time();
 $row['type']=$s['type'];return $row;
}
function require_identity(string $type,array $roles=[]): array {
 $u=identity();if(!$u||$u['type']!==$type){http_response_code(403);fail('Sign in using your authorized account.');}
 if($roles&&!in_array($u['role']??'', $roles,true)){http_response_code(403);fail('You do not have permission to perform this action.');}return $u;
}
function labels(): array { return ['performance'=>'Performance Evaluation','absences'=>'Absences (Frequency)','tardiness'=>'Tardiness / Undertime','minor'=>'NOD - Minor','serious'=>'NOD - Serious','incentives'=>'Incentives Percentage']; }
function format_value(string $k,mixed $v): string { return (string)$v.match($k){'performance','incentives'=>'%','absences'=>' times','tardiness'=>' mins','minor','serious'=>' NOD',default=>''}; }
function period_text(array $r): string { return 'Q'.$r['quarter'].' '.$r['report_year']; }
function reference(array $r): string { return 'MR-'.$r['report_year'].'-'.str_pad((string)$r['id'],6,'0',STR_PAD_LEFT); }
function state_text(string $s): string { return match($s){'for_approval'=>'Ready to release (legacy)','email_failed'=>'Email Failed',default=>ucfirst($s)}; }
function period_input(): array {
 $y=field('year',4);$q=field('quarter',1);
 if(!preg_match('/^20[0-9]{2}$/',$y)||!in_array($q,['1','2','3','4'],true))fail('Select a valid reporting period.');
 return [(int)$y,(int)$q];
}
// Explicit employee-disclosure allowlist. Internal source mappings retain their
// existing shape and hash so already verified employee links remain valid.
function requestable_labels(): array {
 return array_intersect_key(labels(),array_fill_keys(['performance','absences','tardiness','minor','serious'],true));
}
function request_fields_allowed(array $keys): bool {
 if(!$keys||!array_is_list($keys))return false;
 $allowed=requestable_labels();$seen=[];
 foreach($keys as $k){
  if(!is_string($k)||!isset($allowed[$k])||isset($seen[$k]))return false;
  $seen[$k]=true;
 }
 return true;
}
function assert_releasable_fields(array $keys): void {
 if(!request_fields_allowed($keys))fail('This request includes a record that is no longer available for employee disclosure. Cancel the outstanding request and ask the employee to submit a new request.');
}
function requested_fields(): array {
 $v=$_POST['records']??[];$allowed=requestable_labels();
 if(!is_array($v)||!array_is_list($v)||array_filter($v,fn($k)=>!is_string($k)||!array_key_exists($k,$allowed)))fail('Invalid record selection. Select only the available records.');
 $keys=array_values(array_intersect(array_keys($allowed),$v));if(!$keys)fail('Select at least one record.');return $keys;
}
function values_input(array $keys,bool $required): array {
 $v=$_POST['values']??[];if(!is_array($v))fail('Invalid values.');
 $out=[];foreach($keys as $k){$raw=$v[$k]??'';if(!is_string($raw))fail('Invalid record value.');
 $raw=trim($raw);if($raw===''&&!$required)continue;
 if(!preg_match('/^\d{1,9}(?:\.\d{1,4})?$/',$raw))fail('Enter a valid non-negative value for '.labels()[$k].'.');
 $num=(float)$raw;if(in_array($k,['performance','incentives'],true)&&$num>100)fail('Percentages must be between 0 and 100.');
 if(in_array($k,['minor','serious','tardiness'],true)&&floor($num)!==$num)fail('Enter a whole number for '.labels()[$k].'.');
 $out[$k]=($num===floor($num))?(int)$num:$num;
 }return $out;
}
function http_json(string $url,?array $data=null,?string $token=null): array {
 if(!function_exists('curl_init'))throw new RuntimeException('cURL unavailable');
 $ch=curl_init($url);$headers=['Accept: application/json'];
 if($token)$headers[]='Authorization: Bearer '.$token;
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>$headers]);
 if($data!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);
 $body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if(!is_string($body)||$status!==200)fail('Google sign-in could not be verified. Please try again.');
 return json_decode($body,true,512,JSON_THROW_ON_ERROR);
}
function oauth_start(string $mode,bool $remember=false): never {
 $c=config();if(empty($c['google_client_id'])||empty($c['google_client_secret']))fail('Google sign-in is not configured. Contact HR.');
 $state=bin2hex(random_bytes(32));$verifier=bin2hex(random_bytes(48));$challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
 $_SESSION['oauth']=['state'=>$state,'verifier'=>$verifier,'mode'=>$mode==='staff'?'staff':'employee','remember'=>$mode==='staff'&&$remember&&remember_ready(),'time'=>time()];
 $params=['client_id'=>$c['google_client_id'],'redirect_uri'=>$c['base_url'].'/oauth-callback.php','response_type'=>'code','scope'=>'openid email profile','state'=>$state,'code_challenge'=>$challenge,'code_challenge_method'=>'S256','prompt'=>'select_account'];
 header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params),true,302);exit;
}
function oauth_callback(): never {
 $o=$_SESSION['oauth']??null;unset($_SESSION['oauth']);
 if(!$o||time()-$o['time']>600||!is_string($_GET['state']??null)||!hash_equals($o['state'],$_GET['state'])||!is_string($_GET['code']??null))fail('Google login was cancelled or expired. Please start again.');
 $c=config();
 $token=http_json('https://oauth2.googleapis.com/token',['code'=>$_GET['code'],'client_id'=>$c['google_client_id'],'client_secret'=>$c['google_client_secret'],'redirect_uri'=>$c['base_url'].'/oauth-callback.php','grant_type'=>'authorization_code','code_verifier'=>$o['verifier']]);
 if(!is_string($token['access_token']??null))fail('Google sign-in could not be verified.');
 $g=http_json('https://openidconnect.googleapis.com/v1/userinfo',null,$token['access_token']);
 $email=email_value((string)($g['email']??''));
 if(($g['email_verified']??false)!==true||!is_string($g['sub']??null)||$g['sub']===''||strlen($g['sub'])>255)fail('Use a verified Google account.');
 // Gmail or Google Workspace: Google must be authoritative for the address.
 if(!str_ends_with($email,'@gmail.com')&&empty($g['hd']))fail('Use your registered Gmail or Google Workspace account.');
 $type=$o['mode'];$table=$type==='staff'?'staff':'employees';
 $row=transactional(function()use($table,$email,$g,$type,$c){
 if($type==='staff'&&!empty($c['bootstrap_admin_email'])&&strtolower(trim($c['bootstrap_admin_email']))===$email){
  query("INSERT IGNORE INTO staff(email,role) SELECT ?,'admin' WHERE NOT EXISTS (SELECT 1 FROM staff)",[$email]);
 }
 $r=one("SELECT * FROM $table WHERE email=? FOR UPDATE",[$email]);
 if(!$r||!$r['enabled']||($type==='employee'&&$r['employment_status']!=='Active'))fail('This Google account is not authorized for this portal. Contact HR.');
 if($r['google_sub']!==null&&$r['google_sub']!==$g['sub'])fail('This Google identity requires HR verification.');
 if($r['google_sub']===null){query("UPDATE $table SET google_sub=? WHERE id=?",[$g['sub'],$r['id']]);$r['google_sub']=$g['sub'];}
 return $r;
 });
 go(oauth_finish_login($type,$row,($o['remember']??false)===true));
}
// Only called after Google identity and registered-account checks succeed.
// Keep the post-verification session and audit path testable without contacting Google.
function oauth_finish_login(string $type,array $row,bool $remember=false): string {
 if(!in_array($type,['staff','employee'],true))throw new LogicException('Invalid verified login type');
 remember_revoke_current();
 if(($_SESSION['identity']['type']??null)==='staff'&&($type!=='staff'||(int)($_SESSION['identity']['id']??0)!==(int)$row['id']))hr_push_revoke_current(['id'=>$_SESSION['identity']['id']]);
 session_regenerate_id(true);$_SESSION=[];$_SESSION['identity']=['type'=>$type,'id'=>(int)$row['id'],'email'=>$row['email'],'sub'=>$row['google_sub'],'version'=>(int)$row['access_version'],'issued'=>time(),'last'=>time()];
 if($type==='staff'&&$remember){
  try{if(!remember_issue($row))flash('Trusted-device sign-in is unavailable. Normal session limits apply.','error');}
  catch(DomainException $e){flash($e->getMessage().' Normal session limits apply.','error');}
  catch(Throwable $e){error_log('MyRecords: trusted-device sign-in unavailable');flash('Trusted-device sign-in is unavailable. Normal session limits apply.','error');}
 }
 audit('login',$type==='employee'?(int)$row['id']:null,null,['trusted_device'=>isset($_SESSION['identity']['remember_selector'])]);
 return $type==='staff'?'dashboard':'new';
}
