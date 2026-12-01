<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

// Only the employee masterlist group is read. No mutations or subitem data.
function monday_employee_settings(array $c): array {
 $token=trim((string)($c['monday_api_token']??''));
 if($token===''||str_starts_with($token,'YOUR_')||preg_match('/[\x00-\x20\x7f]/',$token))fail('Configure monday_api_token in the private server configuration first.');
 $board=(string)($c['monday_employee_board_id']??'18403067870');
 $group=trim((string)($c['monday_employee_group']??'Master List 2026'));
 if(!preg_match('/^[1-9][0-9]{0,19}$/D',$board)||$group===''||strlen($group)>180)fail('Invalid Monday employee board or group configuration.');
 $domains=$c['monday_google_workspace_domains']??[];
 if(!is_array($domains))fail('Invalid Google Workspace domain configuration.');
 foreach($domains as $domain)if(!is_string($domain)||!preg_match('/^[a-z0-9][a-z0-9.-]+\.[a-z]{2,}$/iD',$domain))fail('Invalid Google Workspace domain configuration.');
 return ['token'=>$token,'board'=>$board,'group'=>$group,'domains'=>array_map('strtolower',$domains)];
}
function monday_employee_graphql(string $token,string $gql): array {
 if(!function_exists('curl_init'))fail('The server needs PHP cURL for Monday sync.');
 $ch=curl_init('https://api.monday.com/v2');
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json(['query'=>$gql]),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Authorization: '.$token,'Content-Type: application/json','Accept: application/json','API-Version: 2026-10']]);
 $body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if(in_array($status,[401,403],true))fail('Monday denied access. Check the private token and board permissions.');
 if($status===429)fail('Monday rate limit reached. Try again later.');
 if($status!==200||!is_string($body)||strlen($body)>12000000)fail('Monday is unavailable. No employee changes were saved.');
 try{$r=json_decode($body,true,512,JSON_THROW_ON_ERROR);}catch(JsonException $e){fail('Monday returned an invalid response.');}
 if(!is_array($r)||!empty($r['errors'])||!is_array($r['data']??null))fail('Monday rejected the query or returned incomplete data. Check board access, API version and column configuration.');
 return $r['data'];
}
function monday_employee_unique(array $rows,string $key,string $expected): array {
 $found=array_values(array_filter($rows,fn($r)=>is_array($r)&&is_string($r[$key]??null)&&strcasecmp(trim($r[$key]),$expected)===0));
 if(count($found)!==1)fail('Expected exactly one Monday '.$expected.' group or column. Check the board setup.');
 return $found[0];
}
function monday_employee_id(mixed $v): string {
 if(!is_string($v)&&!is_int($v))fail('Invalid Monday item identifier.');
 $v=(string)$v;if(!preg_match('/^[1-9][0-9]{0,19}$/D',$v))fail('Invalid Monday item identifier.');return $v;
}
function monday_employee_metadata(array $s,array $meta): array {
 $board=$s['board'];
 $b=$meta['boards'][0]??null;
 if(!is_array($b)||(string)($b['id']??'')!==$board||!is_array($b['groups']??null)||!is_array($b['columns']??null))fail('Employee masterlist board not found or not accessible.');
 $g=monday_employee_unique($b['groups'],'title',$s['group']);$group=$g['id']??null;
 if(!is_string($group)||$group===''||strlen($group)>200)fail('Invalid Monday group identifier.');
 $cols=[];$types=[];
 foreach(['position'=>'Designation','department'=>'Department','email'=>'Email'] as $key=>$title){
  $col=monday_employee_unique($b['columns'],'title',$title);
  if(!is_string($col['id']??null)||$col['id']===''||!is_string($col['type']??null))fail('Invalid Monday column metadata.');
  $allowed=$key==='email'?['email','text','long_text']:['text','long_text','status','dropdown','color'];
  if(!in_array(strtolower($col['type']),$allowed,true))fail('Unsupported column type for '.$title.'.');
  $cols[$key]=$col['id'];$types[$key]=strtolower($col['type']);
 }
 return ['group'=>$group,'cols'=>$cols,'types'=>$types];
}
function monday_employee_cache_key(array $s): string {return hash('sha256',json([$s['board'],$s['group']]));}
function monday_employee_cache_get(string $key): ?array {
 try{$r=one('SELECT metadata_json FROM monday_employee_metadata_cache WHERE cache_key=?',[$key]);return $r?decoded($r['metadata_json']):null;}
 catch(PDOException $e){if($e->getCode()==='42S02')return null;throw $e;}
}
function monday_employee_cache_put(string $key,?array $meta): void {
 try{
  if($meta===null)query('DELETE FROM monday_employee_metadata_cache WHERE cache_key=?',[$key]);
  else query('INSERT INTO monday_employee_metadata_cache(cache_key,metadata_json) VALUES(?,?) ON DUPLICATE KEY UPDATE metadata_json=VALUES(metadata_json)',[$key,json($meta)]);
 }catch(PDOException $e){if($e->getCode()!=='42S02')error_log('MyRecords: employee metadata cache unavailable');}
}
function monday_employee_cached_valid(?array $cached): bool {
 if(!is_array($cached)||!is_string($cached['group']??null)||!is_array($cached['cols']??null)||!is_array($cached['types']??null))return false;
 foreach(['position','department','email'] as $k)if(!is_string($cached['cols'][$k]??null)||$cached['cols'][$k]===''||!is_string($cached['types'][$k]??null))return false;
 return count(array_unique(array_values($cached['cols'])))===3&&count($cached['cols'])===3;
}
function monday_employee_fields(array $cols): string {
 return 'cursor items { id name group { id } parent_item { id } column_values(ids: '.json(array_values($cols)).') { id text ... on EmailValue { email } } }';
}
function monday_employee_source(array $c,?callable $api=null,?array $cached=null,?callable $cacheWrite=null): array {
 $s=monday_employee_settings($c);$board=$s['board'];$key=monday_employee_cache_key($s);
 // Tests inject a transport/cache; production uses the shared metadata-only database cache.
 if($api===null){
  $api=fn(string $q):array=>monday_employee_graphql($s['token'],$q);
  $cached=monday_employee_cache_get($key);
  $cacheWrite=fn(?array $v)=>monday_employee_cache_put($key,$v);
 }
 $cacheWrite??=static function(?array $v):void{};
 $metadata='id name groups { id title } columns { id title type }';
 $first=null;$current=null;
 if(monday_employee_cached_valid($cached)){
  try{
   $fields=monday_employee_fields($cached['cols']);
   $first=$api('query { boards(ids: ['.json($board).']) { '.$metadata.' selected: groups(ids: ['.json($cached['group']).']) { id items_page(limit: 250) { '.$fields.' } } } }');
   $current=monday_employee_metadata($s,$first);
  }catch(Throwable $e){
   // Clear stale metadata; do not retry a provider/network/rate-limit failure in this run.
   $cacheWrite(null);throw $e;
  }
  if($current!=$cached){$cacheWrite(null);$first=null;}
 }
 if($first===null){
  $current??=monday_employee_metadata($s,$api('query { boards(ids: ['.json($board).']) { '.$metadata.' } }'));
  $fields=monday_employee_fields($current['cols']);
  $first=$api('query { boards(ids: ['.json($board).']) { id selected: groups(ids: ['.json($current['group']).']) { id items_page(limit: 250) { '.$fields.' } } } }');
 }
 $group=$current['group'];$cols=$current['cols'];$types=$current['types'];
 $fields=monday_employee_fields($cols);
 $gb=$first['boards'][0]??null;$gg=$gb['selected'][0]??null;
 if(!is_array($gb)||(string)($gb['id']??'')!==$board||!is_array($gg)||($gg['id']??null)!==$group)fail('Monday masterlist group is not accessible.');
 $page=$gg['items_page']??null;$rows=[];$seen=[];$cursors=[];
 for($p=0;$p<12;$p++){
  if(!is_array($page)||!is_array($page['items']??null)||!array_key_exists('cursor',$page))fail('Incomplete Monday employee page. No changes were saved.');
  foreach($page['items'] as $item){
   if(!is_array($item)||!array_key_exists('parent_item',$item))fail('Incomplete Monday employee item.');
   if($item['parent_item']!==null)continue;
   if(($item['group']['id']??null)!==$group)fail('An item was returned from an unexpected Monday group.');
   $id=monday_employee_id($item['id']??null);
   if(isset($seen[$id])||count($rows)>=3000)fail('Duplicate item or too many Monday employees. No changes were saved.');
   $seen[$id]=true;$values=[];
   if(!is_array($item['column_values']??null)||!is_string($item['name']??null))fail('Missing Monday employee fields.');
   foreach($item['column_values'] as $v){
    if(!is_array($v)||!is_string($v['id']??null)||isset($values[$v['id']]))fail('Invalid Monday column value.');
    $values[$v['id']]=$v;
   }
   $r=['item_id'=>$id,'full_name'=>trim($item['name'])];
   foreach($cols as $key=>$colId){
    if(!isset($values[$colId]))fail('A required Monday column was omitted. Check column permissions.');
    $v=$values[$colId];$prop=$key==='email'&&$types[$key]==='email'?'email':'text';
    if(!array_key_exists($prop,$v)||($v[$prop]!==null&&!is_string($v[$prop])))fail('Invalid Monday employee column data.');
    $r[$key]=trim((string)$v[$prop]);
   }
   $rows[]=$r;
  }
  $cursor=$page['cursor'];
  if($cursor===null||$cursor===''){
   if(!$rows)fail('The Monday masterlist is empty. No changes were saved.');
   usort($rows,fn($a,$b)=>strcmp($a['item_id'],$b['item_id']));
   $cacheWrite($current);
   return ['board'=>$board,'group'=>$group,'group_title'=>$s['group'],'rows'=>$rows,'domains'=>$s['domains']];
  }
  if(!is_string($cursor)||isset($cursors[$cursor]))fail('Invalid Monday pagination cursor.');
  $cursors[$cursor]=true;
  $next=$api('query { next_items_page(limit: 250, cursor: '.json($cursor).') { '.$fields.' } }');
  $page=$next['next_items_page']??null;
 }
 fail('Monday pagination did not finish. No changes were saved.');
}
// Conservative exact token comparison, ignoring case/order/punctuation only, not missing words.
function monday_employee_name_key(string $name): string {
 $name=function_exists('mb_strtolower')?mb_strtolower($name,'UTF-8'):strtolower($name);
 $parts=preg_split('/[^\p{L}\p{N}]+/u',$name,-1,PREG_SPLIT_NO_EMPTY);
 if(!$parts)return '';sort($parts,SORT_STRING);return implode(' ',$parts);
}
function monday_employee_email(string $raw,array $domains): array {
 $v=strtolower(trim($raw));if($v==='')return [null,'No email; portal unavailable'];
 if(strlen($v)>254||!filter_var($v,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$v))return [null,'Invalid email; HR verification required'];
 $domain=substr(strrchr($v,'@'),1);
 if($domain!=='gmail.com'&&!in_array($domain,$domains,true))return [null,'Unverified Google/Workspace domain; HR verification required'];
 return [$v,''];
}
// Pure planner. A stable item link is required for automatic registered email changes.
function monday_employee_plan(array $source,array $locals,array $links): array {
 $board=$source['board'];$names=[];$emails=[];$byId=[];$linked=[];$owned=[];$sourceNames=[];$sourceEmails=[];$seenItems=[];
 foreach($locals as $e){
  $id=(string)$e['id'];$byId[$id]=$e;$key=monday_employee_name_key($e['full_name']);
  $names[$key][]=$id;if($e['email']!==null)$emails[strtolower($e['email'])][]=$id;
 }
 foreach($links as $l){$id=(string)$l['employee_id'];$owned[$id]=true;if((string)$l['board_id']===$board)$linked[(string)$l['item_id']]=$id;}
 foreach($source['rows'] as $r){
  $key=monday_employee_name_key($r['full_name']);$sourceNames[$key]=($sourceNames[$key]??0)+1;
  $raw=strtolower(trim($r['email']));if($raw!=='')$sourceEmails[$raw]=($sourceEmails[$raw]??0)+1;
 }
 $plan=[];$covered=[];
 foreach($source['rows'] as $r){
  $item=$r['item_id'];$seenItems[$item]=true;$key=monday_employee_name_key($r['full_name']);$raw=strtolower(trim($r['email']));
  [$email,$warning]=monday_employee_email($r['email'],$source['domains']);
  $nameMatches=$names[$key]??[];$emailMatches=$emails[$raw]??[];$id=$linked[$item]??null;
  if($id===null&&count($emailMatches)===1)$id=$emailMatches[0];
  $existing=$id!==null?($byId[$id]??null):null;
  if($existing)$covered[$id]=true;
  foreach($nameMatches as $candidate)$covered[$candidate]=true;
  $action='create';$reason=$warning;
  if($key===''||$r['department']===''||$r['position']===''||strlen($r['full_name'])>180||strlen($r['department'])>120||strlen($r['position'])>120){
   $action='review';$reason='Missing or too-long name, department or designation.';
  }elseif($sourceNames[$key]>1||($raw!==''&&$sourceEmails[$raw]>1)){
   $action='review';$reason='Duplicate name or email in Monday masterlist.';
  }elseif(isset($linked[$item])){
   if(!$existing){$action='review';$reason='Existing Monday mapping is invalid.';}
   elseif(count(array_diff($nameMatches,[$id]))||count(array_diff($emailMatches,[$id]))){
    $action='review';$reason='Name or email conflicts with another local employee. No conflicting change applied.';
   }elseif($email!==null&&($existing['email']??null)!==$email&&monday_employee_name_key($existing['full_name'])!==$key){
    $action='review';$reason='Name and email changed together. Verify identity before updating this linked item.';
   }else{
    $emailChanged=($existing['email']??null)!==$email;
    $profileChanged=$existing['full_name']!==$r['full_name']||$existing['department']!==$r['department']||$existing['position']!==$r['position'];
    $action=($emailChanged||$profileChanged)?'update':'unchanged';
    if($emailChanged)$reason=$email===null?'Remove registered email; portal access unavailable. '.$warning:'Update registered email; previous Google binding and sessions revoked.';
   }
  }elseif($existing){
   if(isset($owned[$id])||$email===null||$existing['email']!==$email||count($emailMatches)!==1||count($nameMatches)!==1||$nameMatches[0]!==$id){
    $action='review';$reason='Possible existing employee or email conflict. Verify identity and align the name/email in Edit employee before linking.';
   }else{$action='link';$reason='Same registered email and normalized name; preserve existing account and history.';}
  }elseif($nameMatches||$emailMatches){
   $action='review';$reason='Possible existing employee. Review local name/email before creating a new account.';
   if(count($nameMatches)===1){$id=$nameMatches[0];$existing=$byId[$id];}
  }
  $plan[]=['source'=>$r,'action'=>$action,'reason'=>$reason,'email'=>$email,'local_id'=>$id,'local'=>$existing];
 }
 // A local-only employee is never removed, disabled or automatically marked resigned.
 foreach($locals as $e){$id=(string)$e['id'];if(!isset($covered[$id]))$plan[]=['source'=>null,'action'=>'local_only','reason'=>'Not matched in this source. Existing record and access retained; review employment status separately.','email'=>$e['email'],'local_id'=>$id,'local'=>$e];}
 return $plan;
}
function monday_employee_local(bool $lock=false): array {
 try{
  $links=all('SELECT board_id,item_id,employee_id FROM monday_employee_links ORDER BY board_id,item_id'.($lock?' FOR UPDATE':''));
 }catch(PDOException $e){if($e->getCode()==='42S02')fail('Monday sync needs the database upgrade database/upgrade-1.2.0.sql. Existing records are unchanged.');throw $e;}
 $locals=all('SELECT id,full_name,department,position,email,location,employment_status,enabled,access_version FROM employees ORDER BY id'.($lock?' FOR UPDATE':''));
 return [$locals,$links];
}
function monday_employee_digest(array $source,array $plan): string {return hash('sha256',json([$source,$plan]));}
function monday_employee_preview(): never {
 $u=require_identity('staff',['admin']);unset($_SESSION['monday_employee_preview']);
 try{
  [$locals,$links]=monday_employee_local();$source=monday_employee_source(config());$plan=monday_employee_plan($source,$locals,$links);
  $_SESSION['monday_employee_preview']=['actor'=>(string)$u['id'],'time'=>time(),'hash'=>monday_employee_digest($source,$plan),'group'=>$source['group_title'],'board'=>$source['board'],'count'=>count($source['rows']),'plan'=>$plan];
 }catch(DomainException $e){flash($e->getMessage(),'error');}
 go('employee_sync');
}
function monday_employee_apply(array $source,array $plan,string $mode): array {
 if(!db()->inTransaction())throw new RuntimeException('Monday sync requires a transaction');
 $counts=['create'=>0,'link'=>0,'update'=>0,'unchanged'=>0,'review'=>0,'local_only'=>0,'email_changed'=>0,'email_unavailable'=>0];
 foreach($plan as $p){
  $a=$p['action'];$counts[$a]++;$r=$p['source'];$id=$p['local_id'];
  if($r!==null&&$p['email']===null)$counts['email_unavailable']++;
  if($a==='create'){
   query('INSERT INTO employees(full_name,company,department,position,location,email) VALUES(?,?,?,?,?,?)',[$r['full_name'],'Not specified',$r['department'],$r['position'],'',$p['email']]);
   $id=(string)db()->lastInsertId();
   query('INSERT INTO monday_employee_links(board_id,item_id,employee_id) VALUES(?,?,?)',[$source['board'],$r['item_id'],$id]);
   audit('employee_monday_created',(int)$id,null,['board_id'=>$source['board'],'item_id'=>$r['item_id'],'mode'=>$mode]);
  }elseif($a==='link'||$a==='update'){
   $old=$p['local'];$emailChanged=$old['email']!==$p['email'];
   if($emailChanged){
    // The same employee ID survives. Old sessions, bindings and pending approval snapshots do not.
    query('UPDATE employees SET full_name=?,department=?,position=?,email=?,google_sub=NULL,access_version=access_version+1 WHERE id=?',[$r['full_name'],$r['department'],$r['position'],$p['email'],$id]);
    invalidate_employee((int)$id);$counts['email_changed']++;
    audit('employee_email_changed',(int)$id,null,['old_email'=>$old['email'],'new_email'=>$p['email'],'reason'=>'Monday masterlist sync','mode'=>$mode,'item_id'=>$r['item_id']]);
   }else{
    query('UPDATE employees SET full_name=?,department=?,position=? WHERE id=?',[$r['full_name'],$r['department'],$r['position'],$id]);
   }
   if($a==='link')query('INSERT INTO monday_employee_links(board_id,item_id,employee_id) VALUES(?,?,?)',[$source['board'],$r['item_id'],$id]);
   audit($a==='link'?'employee_monday_linked':'employee_monday_updated',(int)$id,null,['board_id'=>$source['board'],'item_id'=>$r['item_id'],'mode'=>$mode]);
  }
 }
 audit('employee_monday_sync',null,null,['board_id'=>$source['board'],'count'=>count($source['rows']),'mode'=>$mode,'results'=>$counts]);
 return $counts;
}
function monday_employee_sync_message(array $counts): string {
 return 'Monday sync completed: '.$counts['create'].' added, '.$counts['link'].' linked, '.$counts['update'].' updated ('.$counts['email_changed'].' email changes), '.$counts['unchanged'].' unchanged, '.$counts['review'].' need review, '.$counts['local_only'].' local-only retained.';
}
function monday_employee_confirm(): never {
 $u=require_identity('staff',['admin']);$preview=$_SESSION['monday_employee_preview']??null;
 unset($_SESSION['monday_employee_preview']);
 try{
  if(!is_array($preview)||$preview['actor']!==(string)$u['id']||time()-$preview['time']>900||($_POST['confirmed']??'')!=='yes'||!is_string($_POST['preview_hash']??null)||!hash_equals($preview['hash'],$_POST['preview_hash']))fail('Preview expired or not confirmed. Run a new preview.');
  $counts=monday_sync_run('reviewed',$preview);
  flash(monday_employee_sync_message($counts));
 }catch(DomainException $e){flash($e->getMessage(),'error');go('employee_sync');}
 go('employees');
}
function monday_employee_cancel(): never {
 require_identity('staff',['admin']);unset($_SESSION['monday_employee_preview']);go('employees');
}
function view_monday_employee_sync(array $u): void {
 start_page('Monday employee sync',$u,'employees');heading('Sync Employees from Monday.com','Manage automatic updates, run an immediate sync or review proposed changes.');
 echo link_to('employees','← Back to employees',[],'text-link');monday_sync_panel(true);
 echo '<section class="card"><div class="between"><div><h2>Monday.com masterlist</h2><p class="muted">Read-only source: employee name, designation, department and email. Subitems and other HR columns are excluded.</p></div></div>';
 begin_form('monday_employee_preview');end_form('Preview sync');echo '</section>';
 $p=$_SESSION['monday_employee_preview']??null;
 if(!is_array($p)||$p['actor']!==(string)$u['id']||time()-$p['time']>900){unset($_SESSION['monday_employee_preview']);finish_page($u);return;}
 $counts=array_count_values(array_column($p['plan'],'action'));$labels=['create'=>'New','link'=>'Link existing','update'=>'Update','unchanged'=>'Unchanged','review'=>'Needs review','local_only'=>'Local only'];
 echo '<section class="card"><div class="between"><h2>'.h($p['group']).' &middot; '.h($p['count']).' source employees</h2><small class="muted">'.h(date('M j, g:i A',$p['time'])).' PHT</small></div><div class="stats">';
 foreach($labels as $a=>$label)echo '<div class="stat"><span>'.h($label).'</span><strong>'.h($counts[$a]??0).'</strong></div>';
 echo '</div><p class="muted">Monday is the source for the four profile fields. Linked email changes revoke old Google bindings and sessions and return pending requests to processing. Invalid or missing email removes registration. Conflicting rows are skipped. Employment status, access setting and local-only records are retained. Review email ownership in Monday before changing it.</p>';
 echo '<div class="table-wrap"><table><thead><tr><th>Employee / Monday item</th><th>Designation / Department</th><th>Source email</th><th>Result / Review</th></tr></thead><tbody>';
 foreach($p['plan'] as $entry){
  $r=$entry['source']??$entry['local'];$a=$entry['action'];$local=$entry['local'];
  $class=in_array($a,['review','local_only'],true)?'pill':($a==='unchanged'?'pill':'pill state-completed');
  echo '<tr><td><strong>'.h($r['full_name']).'</strong><small>'.h($entry['source']?'Item '.$r['item_id']:'Local only').'</small></td><td>'.h($r['position']).'<small>'.h($r['department']).'</small></td><td>'.h(($r['email']??'')!==''&&$r['email']!==null?$r['email']:'Not registered').'</td><td><span class="'.h($class).'">'.h($labels[$a]).'</span><small>'.h($entry['reason']).'</small>';
  if($local)echo '<small>Local: '.h($local['full_name']).' / '.h($local['email']??'No email').'</small>'.link_to('employee','Edit employee',['id'=>$local['id']],'text-link');
  echo '</td></tr>';
 }
 echo '</tbody></table></div>';
 if(($counts['create']??0)+($counts['link']??0)+($counts['update']??0)>0){
  begin_form('monday_employee_confirm','stack');hidden('preview_hash',$p['hash']);check_field('confirmed','I reviewed the proposed changes, including registered email changes, and verified employee identities.',false,'yes',true);end_form('Apply reviewed sync');
 }
 begin_form('monday_employee_cancel');end_form('Cancel / clear preview','secondary');echo '</section>';finish_page($u);
}
