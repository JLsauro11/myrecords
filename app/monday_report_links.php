<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

// Permanent identity is an HR-verified local employee ID + period-specific Monday item ID.
function monday_report_employee_id(array $e): int {return ident($e['employee_id']??$e['id']??null);}
function monday_report_links(array $cfg,bool $lock=false): array {
 try{return all('SELECT * FROM monday_report_employee_links WHERE report_year=? AND quarter=? AND source_key=? ORDER BY employee_id'.($lock?' FOR UPDATE':''),[$cfg['report_year'],$cfg['quarter'],monday_report_config_key($cfg)]);}
 catch(PDOException $e){if($e->getCode()==='42S02')fail('Run database/upgrade-1.5.0.sql before verifying report employee links.');throw $e;}
}
function monday_report_link_count(array $cfg): int {return count(monday_report_links($cfg));}
function monday_report_assert_link(array $cfg,array $employee,array $link): void {
 if((int)($link['employee_id']??0)!==monday_report_employee_id($employee)||($link['source_key']??null)!==monday_report_config_key($cfg)||monday_employee_name_key((string)($link['employee_name']??''))!==monday_employee_name_key($employee['full_name']))fail('Employee identity mapping is missing or needs re-verification by HR.');
 if(!is_string($link['source_name']??null)||monday_employee_name_key($link['source_name'])==='')fail('Invalid verified incentive identity.');
 monday_employee_id($link['item_id']??null);
}
function monday_report_confirmed_link(array $cfg,array $employee,bool $lock=false): array {
 try{$l=one('SELECT * FROM monday_report_employee_links WHERE report_year=? AND quarter=? AND source_key=? AND employee_id=?'.($lock?' FOR UPDATE':''),[$cfg['report_year'],$cfg['quarter'],monday_report_config_key($cfg),monday_report_employee_id($employee)]);}
 catch(PDOException $e){if($e->getCode()==='42S02')fail('Run database/upgrade-1.5.0.sql before verifying report employee links.');throw $e;}
 if(!$l)fail('No verified incentive item is linked to this employee for this period. Ask HR to review employee links.');
 monday_report_assert_link($cfg,$employee,$l);return $l;
}
function monday_report_link_key(array $l): string {
 return hash('sha256',json([(int)$l['employee_id'],$l['source_key'],(string)$l['item_id'],$l['employee_name'],$l['source_name']]));
}
function monday_report_linked_item(array $link,array $items): array {
 foreach($items as $i)if((string)$i['id']===(string)$link['item_id']){
  if(monday_employee_name_key($i['name'])!==monday_employee_name_key($link['source_name']))fail('Linked Monday item name changed. HR must verify the identity again before release.');
  return $i;
 }
 fail('Verified Monday item is no longer in this active incentive group. No values were assumed.');
}
function monday_report_link_proposals(array $employees,array $items,array $links): array {
 $byName=[];$sourceNames=[];$usedEmployee=[];$usedItem=[];$byId=[];
 foreach($employees as $e){$key=monday_employee_name_key($e['full_name']);if($key!=='')$byName[$key][]=$e;$byId[(string)$e['id']]=$e;}
 foreach($items as $i){$key=monday_employee_name_key($i['name']);if($key!=='')$sourceNames[$key][]=$i;}
 foreach($links as $l){$usedEmployee[(string)$l['employee_id']]=true;$usedItem[(string)$l['item_id']]=true;}
 $proposed=[];$unmatched=[];
 foreach($items as $i){
  if(isset($usedItem[(string)$i['id']]))continue;
  $key=monday_employee_name_key($i['name']);$local=$byName[$key]??[];
  if(count($local)===1&&count($sourceNames[$key]??[])===1&&!isset($usedEmployee[(string)$local[0]['id']]))$proposed[]=['employee_id'=>(int)$local[0]['id'],'employee_name'=>$local[0]['full_name'],'department'=>$local[0]['department'],'item_id'=>(string)$i['id'],'source_name'=>$i['name']];
  else $unmatched[]=$i;
 }
 return ['proposed'=>$proposed,'unmatched'=>$unmatched];
}
function monday_report_open_periods(array $employee): array {
 try{$rows=all('SELECT p.report_year,p.quarter,s.* FROM periods p JOIN monday_report_sources s ON s.report_year=p.report_year AND s.quarter=p.quarter WHERE p.is_open=1 ORDER BY p.report_year DESC,p.quarter DESC');}
 catch(PDOException $e){if($e->getCode()==='42S02')return [];throw $e;}
 $out=[];foreach($rows as $r){try{monday_report_confirmed_link($r,$employee);$out[]=$r;}catch(DomainException $e){continue;}}return $out;
}
function monday_report_request_period_input(): array {
 $raw=field('period',6);
 if(!preg_match('/^(20\d{2}):([1-4])$/D',$raw,$m))fail('Select an available reporting period.');
 return [(int)$m[1],(int)$m[2]];
}
function monday_report_require_open_source(int $y,int $q): void {
 $cfg=monday_report_config($y,$q,true);
 if(!$cfg||monday_report_link_count($cfg)<1)fail('Connect this reporting period and verify at least one employee link before opening requests.');
}
function monday_report_link_review(): array {
 $d=$_SESSION['monday_report_link_review']??null;
 if(!is_array($d)||($d['actor']??null)!==(string)($_SESSION['identity']['id']??'')||time()-($d['time']??0)>900||!is_string($_POST['nonce']??null)||!hash_equals($d['nonce'],$_POST['nonce'])||($_POST['confirmed']??'')!=='yes')fail('Identity review expired or was not confirmed. Reload the employee links.');
 return $d;
}
function monday_report_link_write(array $cfg,array $employee,array $item,int $actor): void {
 $id=(int)$employee['id'];$key=monday_report_config_key($cfg);$args=[$cfg['report_year'],$cfg['quarter'],$key];
 $itemId=monday_employee_id($item['id']);
 if(strlen($item['name'])>180||trim($item['name'])==='')fail('Incentive employee name is invalid.');
 $other=one('SELECT employee_id FROM monday_report_employee_links WHERE report_year=? AND quarter=? AND source_key=? AND item_id=? FOR UPDATE',[...$args,$itemId]);
 if($other&&(int)$other['employee_id']!==$id)fail('This Monday item is already linked to another employee. Review existing links first.');
 $old=one('SELECT item_id FROM monday_report_employee_links WHERE report_year=? AND quarter=? AND source_key=? AND employee_id=? FOR UPDATE',[...$args,$id]);
 if($old)query('UPDATE monday_report_employee_links SET item_id=?,employee_name=?,source_name=?,verified_by=?,verified_at=CURRENT_TIMESTAMP WHERE report_year=? AND quarter=? AND source_key=? AND employee_id=?',[$itemId,$employee['full_name'],$item['name'],$actor,...$args,$id]);
 else query('INSERT INTO monday_report_employee_links(report_year,quarter,source_key,employee_id,item_id,employee_name,source_name,verified_by) VALUES(?,?,?,?,?,?,?,?)',[...$args,$id,$itemId,$employee['full_name'],$item['name'],$actor]);
 audit('monday_report_employee_linked',$id,null,['year'=>$cfg['report_year'],'quarter'=>$cfg['quarter'],'item_id'=>$itemId,'previous_item'=>$old['item_id']??null,'source_key'=>$key]);
}
function monday_report_link_save(): never {
 $u=require_identity('staff',['admin']);$d=monday_report_link_review();$y=$d['year'];$q=$d['quarter'];$mode=field('link_mode',12);
 try{
  if(!in_array($mode,['bulk','manual','remove'],true))fail('Invalid identity mapping action.');
  $cfg=monday_report_config($y,$q);
  if(!$cfg||monday_report_config_key($cfg)!==$d['source_key'])fail('Source mapping changed. Reload the identity review.');
  $list=$mode==='remove'?null:monday_report_list_items($cfg);
  $count=transactional(function()use($u,$d,$y,$q,$mode,$list){
   // Follow the employee-before-period lock order used by release and requests.
   $employees=all('SELECT id,full_name,department FROM employees ORDER BY id FOR UPDATE');
   if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=? FOR UPDATE',[$y,$q]))fail('Period not found.');
   $cfg=monday_report_config($y,$q,true);
   if(!$cfg||monday_report_config_key($cfg)!==$d['source_key'])fail('Source mapping changed. Reload the identity review.');
   $links=monday_report_links($cfg,true);$byEmployee=[];$byItem=[];$oldByEmployee=[];$seen=[];
   foreach($employees as $e)$byEmployee[(string)$e['id']]=$e;
   foreach($list['items']??[] as $i)$byItem[(string)$i['id']]=$i;
   foreach($links as $l)$oldByEmployee[(string)$l['employee_id']]=$l;
   if($mode==='remove'){
    $id=ident($_POST['employee_id']??null);$old=$oldByEmployee[(string)$id]??null;
    if(!$old||($d['link_keys'][(string)$id]??null)!==monday_report_link_key($old))fail('Existing link changed. Reload the review.');
    query('DELETE FROM monday_report_employee_links WHERE report_year=? AND quarter=? AND source_key=? AND employee_id=?',[$y,$q,$d['source_key'],$id]);
    audit('monday_report_employee_unlinked',$id,null,['year'=>$y,'quarter'=>$q,'item_id'=>$old['item_id']]);
    if(count($links)===1)query('UPDATE periods SET is_open=0 WHERE report_year=? AND quarter=?',[$y,$q]);
    return 1;
   }
   if($mode==='bulk'){
    $raw=$_POST['pair_ids']??null;if(!is_array($raw)||!array_is_list($raw)||!$raw||count($raw)>3000)fail('Select at least one reviewed match.');
    $fresh=monday_report_link_proposals($employees,$list['items'],$links);$freshPairs=[];
    foreach($fresh['proposed'] as $p)$freshPairs[(string)$p['employee_id']]=$p;
    $pairs=[];
    foreach($raw as $v){
     $id=(string)ident($v);if(isset($seen[$id]))fail('Duplicate selection.');$seen[$id]=true;
     $p=$freshPairs[$id]??null;if(!$p||($d['proposed'][$id]??null)!==$p)fail('A proposed identity changed. Reload and review again.');
     $pairs[]=[$byEmployee[$id],$byItem[$p['item_id']]];
    }
   }else{
    $id=(string)ident($_POST['employee_id']??null);$itemId=monday_employee_id($_POST['item_id']??null);
    $e=$byEmployee[$id]??null;$i=$byItem[$itemId]??null;
    if(!$e||!$i||($d['employee_names'][$id]??null)!==$e['full_name']||($d['source_names'][$itemId]??null)!==$i['name'])fail('Employee or Monday item changed after review.');
    $old=$oldByEmployee[$id]??null;
    if(($old?monday_report_link_key($old):null)!==($d['link_keys'][$id]??null))fail('Existing identity link changed. Reload the review.');
    $pairs=[[$e,$i]];
   }
   foreach($pairs as [$e,$i])monday_report_link_write($cfg,$e,$i,(int)$u['id']);
   return count($pairs);
  });
  unset($_SESSION['monday_report_link_review']);flash($mode==='remove'?'Identity link removed; employee and request records retained.':$count.' employee identity link(s) verified. Open the period when HR is ready.');
 }catch(DomainException $e){flash($e->getMessage(),'error');}
 go('report_links',['year'=>$y,'quarter'=>$q,'tab'=>$mode==='bulk'?'candidates':($mode==='remove'?'verified':'manual')]);
}
function view_monday_report_links(array $u,?callable $api=null): void {
 $year=get_text('year',4);$quarter=get_text('quarter',1);
 if(!preg_match('/^20\d{2}$/D',$year)||!in_array($quarter,['1','2','3','4'],true))fail('Select a valid reporting period.');
 $y=(int)$year;$q=(int)$quarter;
 start_page('Report employee links',$u,'quarterly');heading('Verify employee links','Q'.$q.' '.$y.' · Link incentive rows to permanent employee IDs.');echo link_to('quarterly','← Back to report sources',['tab'=>'sources'],'text-link');
 try{
  $cfg=monday_report_config($y,$q);if(!$cfg)fail('Configure the incentive source first.');
  $links=monday_report_links($cfg);$list=monday_report_list_items($cfg,$api);$items=$list['items'];
  $employees=all('SELECT id,full_name,department FROM employees ORDER BY full_name,id');
  $plan=monday_report_link_proposals($employees,$items,$links);
  $employeeOptions=[''=>'Select employee'];$itemOptions=[''=>'Select Monday item'];$eNames=[];$sNames=[];$linkKeys=[];$proposed=[];$removeOptions=[''=>'Select verified link'];$linkedItems=[];
  foreach($employees as $e){$id=(string)$e['id'];$eNames[$id]=$e['full_name'];$employeeOptions[$id]=$e['full_name'].' · '.$e['department'].' (#'.$id.')';}
  foreach($items as $i){$id=(string)$i['id'];$sNames[$id]=$i['name'];$itemOptions[$id]=$i['name'].' · Item '.$id;}
  foreach($links as $l){$id=(string)$l['employee_id'];$linkKeys[$id]=monday_report_link_key($l);$removeOptions[$id]=($eNames[$id]??$l['employee_name']).' · '.$l['source_name'];$linkedItems[(string)$l['item_id']]=true;}
  foreach($plan['proposed'] as $p)$proposed[(string)$p['employee_id']]=$p;
  $nonce=bin2hex(random_bytes(24));$_SESSION['monday_report_link_review']=['actor'=>(string)$u['id'],'time'=>time(),'year'=>$y,'quarter'=>$q,'source_key'=>monday_report_config_key($cfg),'nonce'=>$nonce,'employee_names'=>$eNames,'source_names'=>$sNames,'link_keys'=>$linkKeys,'proposed'=>$proposed];
  ui_steps(3);echo '<div class="link-overview"><div><span class="overline">IDENTITY REVIEW</span><h2>'.h($cfg['board_title']).'</h2><p>'.count($items).' source rows &middot; '.count($links).' stored links &middot; '.count($proposed).' suggested &middot; '.count($plan['unmatched']).' unmatched</p></div><div class="toolbar">'.link_to('report_sources','Edit source',['year'=>$y,'quarter'=>$q,'step'=>'board'],'secondary').(count($links)?link_to('settings','Manage request availability',['year'=>$y,'quarter'=>$q,'from'=>'reports'],'primary'):'').'</div></div>';
  $tab=workspace_tab(['candidates','manual','unmatched','verified','remove'],count($proposed)?'candidates':(count($plan['unmatched'])?'unmatched':'verified'));workspace_tabs('report_links',['candidates'=>'Suggested ('.count($proposed).')','unmatched'=>'Unmatched ('.count($plan['unmatched']).')','verified'=>'Verified ('.count($links).')','manual'=>'+ Link employee']+($tab==='remove'?['remove'=>'Remove link']:[]),$tab,['year'=>$y,'quarter'=>$q]);
  if($tab==='candidates'){echo '<section class="card"><h2>Review suggested matches</h2><p class="muted">Matching names are suggestions only. Confirm the same person using the HR source before linking. Once verified, the permanent item ID is used for retrieval.</p>';
  if(!$proposed)ui_empty('No suggested matches left','Review unmatched or verified links using the tabs above.','check');
  else{
   begin_form('monday_report_link_save','stack');hidden('nonce',$nonce);hidden('link_mode','bulk');
   echo '<label class="check select-all"><input type="checkbox" data-link-select-all><span>Select all visible candidates</span></label><div class="table-wrap review-table" data-filter-table><table><thead><tr><th>Select</th><th>MyRecords employee</th><th>Monday item</th></tr></thead><tbody>';
   foreach($proposed as $p)echo '<tr><td class="selection-cell"><input type="checkbox" name="pair_ids[]" value="'.h($p['employee_id']).'" aria-label="Select '.h($p['employee_name']).'"></td><td><strong>'.h($p['employee_name']).'</strong><small>'.h($p['department']).'</small></td><td>'.h($p['source_name']).'<small>Item '.h($p['item_id']).'</small></td></tr>';
   echo '</tbody></table></div>';check_field('confirmed','I checked the identities of all selected employees against HR records.',false,'yes',true);end_form('Verify selected links');
  }echo '</section>';}
  if($tab==='manual'){echo '<section class="card"><h2>Manual identity link / correction</h2><p class="muted">For spelling differences or changed names, select the actual employee and matching incentive row. An item already linked to a different employee cannot be reassigned without first removing the incorrect link.</p>';
  begin_form('monday_report_link_save','stack');hidden('nonce',$nonce);hidden('link_mode','manual');echo '<div class="two-col">';searchable_select('employee_id','MyRecords employee',$employeeOptions,get_text('employee_id',20),true);searchable_select('item_id','Monday incentive item',$itemOptions,get_text('item_id',20),true);echo '</div>';check_field('confirmed','I verified this exact employee and incentive row against official HR records.',false,'yes',true);end_form('Save verified identity link');echo '</section>';}
  if($tab==='unmatched'){
   if(!$plan['unmatched']){echo '<section class="card">';empty_state('No unmatched source rows.');echo '</section>';}else{
   echo '<section class="card"><h2>Unmatched source employees</h2><p class="muted">No automatic identity assumption will be made.</p><div class="table-wrap review-table" data-filter-table><table><thead><tr><th>Monday name</th><th>Item ID</th><th>Action</th></tr></thead><tbody>';
   foreach($plan['unmatched'] as $i)echo '<tr><td>'.h($i['name']).'</td><td>'.h($i['id']).'</td><td>'.link_to('report_links','Link employee',['year'=>$y,'quarter'=>$q,'tab'=>'manual','item_id'=>$i['id']],'secondary').'</td></tr>';echo '</tbody></table></div></section>';}
  }
  if($tab==='verified'){
   if(!$links){echo '<section class="card">';empty_state('No verified identity links yet.');echo '</section>';}else{
   echo '<section class="card"><h2>Existing identity links</h2><div class="table-wrap review-table" data-filter-table><table><thead><tr><th>Employee</th><th>Linked item</th><th>Verification</th><th>Action</th></tr></thead><tbody>';
   foreach($links as $l){$id=(string)$l['employee_id'];$valid=isset($eNames[$id],$sNames[(string)$l['item_id']])&&monday_employee_name_key($eNames[$id])===monday_employee_name_key($l['employee_name'])&&monday_employee_name_key($sNames[(string)$l['item_id']])===monday_employee_name_key($l['source_name']);echo '<tr><td>'.h($eNames[$id]??$l['employee_name']).'</td><td>'.h($sNames[(string)$l['item_id']]??$l['source_name']).'<small>Item '.h($l['item_id']).'</small></td><td><span class="pill '.($valid?'state-completed':'state-pending').'">'.($valid?'Verified':'Needs re-verification').'</span></td><td><div class="row-actions">'.link_to('report_links','Edit',['year'=>$y,'quarter'=>$q,'tab'=>'manual','employee_id'=>$id,'item_id'=>$l['item_id']],'secondary').link_to('report_links','Remove',['year'=>$y,'quarter'=>$q,'tab'=>'remove','employee_id'=>$id],'danger-outline').'</div></td></tr>';}
   echo '</tbody></table></div></section>';}
  }
  if($tab==='remove'){echo '<section class="card setup-card"><h2>Remove incorrect link</h2><p class="muted">Remove only the selected identity mapping. This does not delete an employee or request.</p>';begin_form('monday_report_link_save','stack');hidden('nonce',$nonce);hidden('link_mode','remove');searchable_select('employee_id','Verified link',$removeOptions,get_text('employee_id',20),true);check_field('confirmed','Remove this identity link only; retain employee, quarterly records and request history.',false,'yes',true);end_form('Remove selected link','danger-outline');echo '<p>'.link_to('report_links','Cancel',['year'=>$y,'quarter'=>$q,'tab'=>'verified'],'text-link').'</p></section>';
  }
 }catch(DomainException $e){unset($_SESSION['monday_report_link_review']);echo '<section class="card"><div class="notice error">'.h($e->getMessage()).'</div></section>';}
 finish_page($u);
}
