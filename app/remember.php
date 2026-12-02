<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

const REMEMBER_COOKIE='__Host-MYRECORDS-REMEMBER';
const REMEMBER_LIFETIME=30*86400;
const REMEMBER_RENEW_WINDOW=29*86400;

// A single-use nonce proves the opt-in originated in this browser's HR
// sign-in screen. It is not an authentication or general CSRF token.
function remember_optin_nonce(): string {
 return $_SESSION['remember_optin']??=bin2hex(random_bytes(32));
}
function remember_consume_optin(string $mode,mixed $nonce): bool {
 $stored=$_SESSION['remember_optin']??null;
 unset($_SESSION['remember_optin']);
 return $mode==='staff'&&is_string($stored)&&is_string($nonce)&&hash_equals($stored,$nonce);
}
function remember_ready(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 try{return $ready=(bool)one("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='staff_remember_tokens'");}
 catch(Throwable $e){return $ready=false;}
}
function remember_parts(mixed $value): ?array {
 if(!is_string($value)||!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D',$value,$m))return null;
 return ['selector'=>$m[1],'validator'=>$m[2]];
}
function remember_cookie(?string $value,int $expires=0): void {
 // Host-only HTTPS cookie: no JavaScript or sibling subdomain access.
 if(!setcookie(REMEMBER_COOKIE,$value??'',[
  'expires'=>$value===null?time()-3600:$expires,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax'
 ]))throw new RuntimeException('Unable to update remembered sign-in cookie');
 if($value===null)unset($_COOKIE[REMEMBER_COOKIE]);else $_COOKIE[REMEMBER_COOKIE]=$value;
}
function remember_active(array $token,array $staff,int $now): bool {
 return (int)$token['expires_at']>$now&&(bool)$staff['enabled']
  &&is_string($staff['google_sub']??null)&&$staff['google_sub']!==''
  &&(int)$token['staff_id']===(int)$staff['id']
  &&(int)$token['access_version']===(int)$staff['access_version'];
}
function remember_background(): bool {
 $page=$_GET['page']??'';
 return in_array($page,['hr_notifications','email_usage','sync_status'],true)
  &&(($_SERVER['REQUEST_METHOD']??'GET')==='GET'||($_POST['op']??'')==='device');
}
function remember_session(array $staff,string $selector,?string $push=null): void {
 session_regenerate_id(true);$_SESSION=[];
 $_SESSION['identity']=['type'=>'staff','id'=>(int)$staff['id'],'email'=>$staff['email'],'sub'=>$staff['google_sub'],
  'version'=>(int)$staff['access_version'],'issued'=>time(),'last'=>time(),'remember_selector'=>$selector];
 if(is_string($push)&&preg_match('/^[a-f0-9]{64}$/D',$push))$_SESSION['hr_push_device']=$push;
}
// Called only after a successful, verified Google HR login.
function remember_issue(array $staff): bool {
 if(!remember_ready())return false;
 $selector=bin2hex(random_bytes(16));$validator=bin2hex(random_bytes(32));$expires=time()+REMEMBER_LIFETIME;
 transactional(function()use($staff,$selector,$validator,$expires){
  $current=one('SELECT * FROM staff WHERE id=? FOR UPDATE',[$staff['id']]);
  if(!$current||!$current['enabled']||$current['email']!==$staff['email']||$current['google_sub']!==$staff['google_sub']||(int)$current['access_version']!==(int)$staff['access_version'])fail('HR access changed. Sign in again.');
  query('DELETE FROM staff_remember_tokens WHERE staff_id=? AND (expires_at<=? OR access_version<>?)',[$staff['id'],time(),$staff['access_version']]);
  // Limit remembered logins without silently revoking another active device.
  if((int)one('SELECT COUNT(*) AS n FROM staff_remember_tokens WHERE staff_id=?',[$staff['id']])['n']>=10)fail('Trusted device limit reached. Sign out from an existing device first.');
  query('INSERT INTO staff_remember_tokens(selector,validator_hash,staff_id,access_version,expires_at) VALUES(?,?,?,?,?)',[$selector,hash('sha256',$validator),$staff['id'],$staff['access_version'],$expires]);
 });
 try{remember_cookie($selector.'.'.$validator,$expires);}
 catch(Throwable $e){query('DELETE FROM staff_remember_tokens WHERE selector=?',[$selector]);throw $e;}
 $_SESSION['identity']['remember_selector']=$selector;
 return true;
}
// Renew at most daily on real portal use. Polling cannot keep a token alive.
function remember_validate_session(array $session,array $staff): bool {
 $parts=remember_parts($_COOKIE[REMEMBER_COOKIE]??null);
 $selector=$session['remember_selector']??null;
 if(!$parts||!is_string($selector)||!hash_equals($selector,$parts['selector'])||!remember_ready())return false;
 $token=one('SELECT * FROM staff_remember_tokens WHERE selector=?',[$selector]);
 $now=time();$digest=hash('sha256',$parts['validator']);
 if(!$token||!hash_equals($token['validator_hash'],$digest)||!remember_active($token,$staff,$now))return false;
 if(!remember_background()&&(int)$token['expires_at']<=$now+REMEMBER_RENEW_WINDOW){
  $expires=$now+REMEMBER_LIFETIME;
  $updated=query('UPDATE staff_remember_tokens SET expires_at=? WHERE selector=? AND validator_hash=? AND staff_id=? AND access_version=? AND expires_at>? AND expires_at<=?',[$expires,$selector,$digest,$staff['id'],$staff['access_version'],$now,$now+REMEMBER_RENEW_WINDOW]);
  if($updated->rowCount()===1)remember_cookie($selector.'.'.$parts['validator'],$expires);
 }
 return true;
}
// Restore only safe GET requests; never replay an expired state-changing POST.
// The validator and PHP session ID rotate on each successful restoration.
function remember_restore(): ?array {
 if(PHP_SAPI==='cli'||($_SERVER['REQUEST_METHOD']??'GET')!=='GET'||in_array($_GET['page']??'',['oauth_start','oauth_callback'],true))return null;
 $parts=remember_parts($_COOKIE[REMEMBER_COOKIE]??null);
 if(!$parts||!remember_ready())return null;
 return remember_restore_token($parts);
}
// Separated for disposable database tests; callers must enforce HTTP method.
function remember_restore_token(array $parts): ?array {
 $selector=$parts['selector'];$digest=hash('sha256',$parts['validator']);
 $new=bin2hex(random_bytes(32));$now=time();
 $restored=transactional(function()use($selector,$digest,$new,$now){
  $token=one('SELECT * FROM staff_remember_tokens WHERE selector=? FOR UPDATE',[$selector]);
  if(!$token||!hash_equals($token['validator_hash'],$digest)||(int)$token['expires_at']<=$now)return null;
  $staff=one('SELECT * FROM staff WHERE id=?',[$token['staff_id']]);
  if(!$staff||!remember_active($token,$staff,$now))return null;
  $expires=remember_background()?(int)$token['expires_at']:$now+REMEMBER_LIFETIME;
  query('UPDATE staff_remember_tokens SET validator_hash=?,expires_at=? WHERE selector=?',[hash('sha256',$new),$expires,$selector]);
  return ['staff'=>$staff,'expires'=>$expires,'push'=>$token['push_endpoint_hash']];
 });
 // Do not clear the cookie on a mismatched validator: a concurrent GET may
 // already have rotated it and its response may be arriving at the browser.
 if(!$restored)return null;
 remember_cookie($selector.'.'.$new,$restored['expires']);
 remember_session($restored['staff'],$selector,$restored['push']);
 try{audit('login_restored',null,null,['method'=>'trusted_device']);}catch(Throwable $e){error_log('MyRecords: trusted device login audit unavailable');}
 $staff=$restored['staff'];$staff['type']='staff';return $staff;
}
function remember_bind_push(array $staff,?string $hash): void {
 $selector=$_SESSION['identity']['remember_selector']??null;
 if(!is_string($selector)||!remember_ready())return;
 if($hash!==null&&!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new LogicException('Invalid device hash');
 transactional(function()use($staff,$selector,$hash){
  // Only the latest remembered login owns this push binding.
  if($hash!==null)query('UPDATE staff_remember_tokens SET push_endpoint_hash=NULL WHERE staff_id=? AND push_endpoint_hash=? AND selector<>?',[$staff['id'],$hash,$selector]);
  query('UPDATE staff_remember_tokens SET push_endpoint_hash=? WHERE selector=? AND staff_id=? AND access_version=? AND expires_at>?',[$hash,$selector,$staff['id'],$staff['access_version'],time()]);
 });
}
// Explicit sign-out or successful account switch revokes the trusted-device
// token on the server, not merely the browser cookie. Do not revoke others.
function remember_revoke_current(?array $priorIdentity=null): void {
 $parts=remember_parts($_COOKIE[REMEMBER_COOKIE]??null);
 $s=$priorIdentity??($_SESSION['identity']??[]);
 $selector=($s['type']??null)==='staff'?($s['remember_selector']??null):null;
 if(!$parts&&!is_string($selector))return;
 // Do not silently swallow a database error during explicit revocation.
 // An absent table means no token can be restored, but a failed query
 // must not be mistaken for a successful revocation.
 if(one("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='staff_remember_tokens'")){
  transactional(function()use($parts,$selector,$s){
   $id=is_string($selector)?$selector:($parts['selector']??'');
   $token=one('SELECT * FROM staff_remember_tokens WHERE selector=? FOR UPDATE',[$id]);
   if(!$token)return;
   $sessionOwns=is_string($selector)&&($s['type']??null)==='staff'&&(int)$s['id']===(int)$token['staff_id'];
   $cookieOwns=$parts&&hash_equals($id,$parts['selector'])&&hash_equals($token['validator_hash'],hash('sha256',$parts['validator']));
   if(!$sessionOwns&&!$cookieOwns)return;
   if($token['push_endpoint_hash']!==null&&hr_notice_ready())query('DELETE FROM hr_push_subscriptions WHERE endpoint_hash=? AND staff_id=?',[$token['push_endpoint_hash'],$token['staff_id']]);
   query('DELETE FROM staff_remember_tokens WHERE selector=?',[$id]);
  });
 }
 remember_cookie(null);
}
function remember_revoke_staff(int $staffId): void {
 if(remember_ready())query('DELETE FROM staff_remember_tokens WHERE staff_id=?',[$staffId]);
}
