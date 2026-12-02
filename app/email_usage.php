<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

// Brevo account-wide balance, not a count of MyRecords releases or deliveries.
// https://developers.brevo.com/reference/get-account
const BREVO_FREE_DAILY_LIMIT = 300;
const BREVO_USAGE_TTL = 60;
const BREVO_SESSION_TTL = 120;
require_once __DIR__.'/email_credits.php';

function usage_status(string $status): array {return ['status'=>$status];}

function brevo_credit_number(mixed $v): ?int {
 if(is_string($v)){
  if(!preg_match('/^\d{1,10}$/D',$v))return null;
  $v=(float)$v;
 }
 if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>1000000000||floor((float)$v)!==(float)$v)return null;
 return (int)$v;
}

function brevo_usage_from_account(array $account,string $smtpLogin): array {
 // Refuse to report a different account's balance. Never return account metadata.
 $relay=$account['relay']??null;
 if(!is_array($relay)||($relay['enabled']??false)!==true||!is_array($relay['data']??null))return usage_status('account_unverified');
 $login=$relay['data']['userName']??null;
 if(!is_string($login)||$smtpLogin===''||strcasecmp(trim($login),trim($smtpLogin))!==0)return usage_status('account_mismatch');

 $plans=$account['plan']??null;
 if(!is_array($plans)||!array_is_list($plans)||!$plans)return usage_status('unknown_plan');
 if(($account['enterprise']??false)===true)return usage_status('unknown_plan');
 $buckets=[];
 foreach($plans as $plan){
  if(!is_array($plan)||!is_string($plan['type']??null))return usage_status('unknown_plan');
  $type=strtolower($plan['type']);
  // SMS credits must never be mistaken for email credits.
  if(in_array($type,['sms','whatsapp'],true))continue;
  if(!in_array($type,['free','subscription','payasyougo'],true)||isset($buckets[$type]))return usage_status('unknown_plan');
  if(!is_string($plan['creditsType']??null)||strtolower($plan['creditsType'])!=='sendlimit')return usage_status('unknown_plan');
  $credits=brevo_credit_number($plan['credits']??null);
  if($credits===null)return usage_status('invalid_balance');
  $buckets[$type]=$credits;
 }
 if(count($buckets)===1&&isset($buckets['free'])){
  $remaining=$buckets['free'];
  if($remaining>BREVO_FREE_DAILY_LIMIT)return usage_status('invalid_balance');
  return ['status'=>'daily','limit'=>BREVO_FREE_DAILY_LIMIT,'remaining'=>$remaining,'used'=>BREVO_FREE_DAILY_LIMIT-$remaining];
 }
 // Paid/prepaid balances are not daily quotas; don't manufacture a daily limit.
 if(!$buckets||isset($buckets['free']))return usage_status('unknown_plan');
 $balances=[];
 if(isset($buckets['subscription']))$balances[]=['label'=>'Subscription credits remaining','remaining'=>$buckets['subscription']];
 if(isset($buckets['payasyougo']))$balances[]=['label'=>'Prepaid credits remaining','remaining'=>$buckets['payasyougo']];
 return $balances?['status'=>'other_plan','balances'=>$balances]:usage_status('unknown_plan');
}

function brevo_fetch_usage(string $key,string $smtpLogin): array {
 if(!function_exists('curl_init'))return usage_status('unavailable');
 $ch=curl_init('https://api.brevo.com/v3/account');
 if($ch===false)return usage_status('unavailable');
 try{
  curl_setopt_array($ch,[
   CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6,
   CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
   CURLOPT_HTTPHEADER=>['Accept: application/json','api-key: '.$key],
  ]);
  $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
 }finally{curl_close($ch);}
 if($status===401||$status===403)return usage_status('access_denied');
 if($status===429)return usage_status('rate_limited');
 if($status!==200||!is_string($body))return usage_status('unavailable');
 try{$data=json_decode($body,true,512,JSON_THROW_ON_ERROR);}catch(JsonException $e){return usage_status('unavailable');}
 return is_array($data)?brevo_usage_from_account($data,$smtpLogin):usage_status('unavailable');
}

function usage_cache_hit(mixed $entry,string $fingerprint,int $ttl,int $now): bool {
 if(!is_array($entry)||($entry['fingerprint']??null)!==$fingerprint||!is_array($entry['result']??null))return false;
 $checked=$entry['result']['checked_at']??null;
 return is_int($checked)&&$checked<=$now&&$now-$checked<$ttl;
}

function brevo_account_usage(array $c,?int $maxAge=null): array {
 $host=strtolower(trim((string)($c['smtp_host']??'')));
 if(!in_array($host,['smtp-relay.brevo.com','smtp-relay.sendinblue.com'],true))return usage_status('not_brevo');
 $key=trim((string)($c['brevo_api_key']??''));
 $login=trim((string)($c['smtp_user']??''));
 if($key===''||str_starts_with($key,'YOUR_'))return usage_status('not_configured');
 if(preg_match('/[\x00-\x20\x7f]/',$key)||strlen($key)>2048||$login==='')return usage_status('access_denied');
 $fingerprint=hash('sha256',json([$c['base_url']??'',$host,$login,$key]));
 $fetch=function()use($key,$login): array {
  try{$result=brevo_fetch_usage($key,$login);}catch(Throwable $e){$result=usage_status('unavailable');}
  $result['observed_at']=(int)floor(microtime(true)*1000000);$result['checked_at']=intdiv($result['observed_at'],1000000);return $result;
 };
 // Share a short cache among HR sessions. It contains only sanitized balances,
 // status, timestamps and a configuration fingerprint, never the API key.
 // Store beside the private config, outside the public web root.
 $path=dirname(__DIR__,2).'/.myrecords-brevo-usage-cache.json';
 $fp=@fopen($path,'c+');
 if($fp!==false){
  @chmod($path,0600);
  try{
   if(flock($fp,LOCK_EX)){
    rewind($fp);
    $raw=stream_get_contents($fp,65536);
    $entry=is_string($raw)?json_decode($raw,true):null;
    if(usage_cache_hit($entry,$fingerprint,$maxAge??BREVO_USAGE_TTL,time()))return $entry['result'];
    $result=$fetch();
    $payload=json(['fingerprint'=>$fingerprint,'result'=>$result]);
    rewind($fp);
    if(@ftruncate($fp,0)){@fwrite($fp,$payload);@fflush($fp);}
    $_SESSION['brevo_usage_cache']=['fingerprint'=>$fingerprint,'result'=>$result];
    return $result;
   }
  }finally{fclose($fp);}
 }
 // On a read-only private directory, use a longer session cache rather than
 // make the dashboard or email sending depend on the cache file's permissions.
 $entry=$_SESSION['brevo_usage_cache']??null;
 if(usage_cache_hit($entry,$fingerprint,$maxAge??BREVO_SESSION_TTL,time()))return $entry['result'];
 $result=$fetch();$_SESSION['brevo_usage_cache']=['fingerprint'=>$fingerprint,'result'=>$result];
 return $result;
}

function brevo_invalidate_usage(): void {
 unset($_SESSION['brevo_usage_cache']);
 $path=dirname(__DIR__,2).'/.myrecords-brevo-usage-cache.json';
 // Do not unlink a locked cache file. Mark it empty under its existing lock.
 if(!is_file($path))return;
 $fp=@fopen($path,'r+');if($fp===false)return;
 try{if(flock($fp,LOCK_EX)){@ftruncate($fp,0);@fflush($fp);}}finally{fclose($fp);}
}
function email_usage_endpoint(): never {
 header('Content-Type: application/json; charset=UTF-8');
 if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);header('Allow: GET');echo json(usage_status('unavailable'));exit;}
 try{
  // Background refreshes must not keep otherwise inactive HR sessions alive.
  $last=$_SESSION['identity']['last']??null;
  $u=require_identity('staff',['admin','processor','approver']);
  if(is_int($last))$_SESSION['identity']['last']=$last;
  $usage=brevo_monitored_usage(config(),($_GET['refresh']??null)==='1'?5:null);
  echo json($usage+['credit_level'=>brevo_credit_level($usage)]);
 }catch(DomainException $e){http_response_code(403);echo json(usage_status('unauthorized'));}
 catch(Throwable $e){http_response_code(503);echo json(usage_status('unavailable'));}
 exit;
}
