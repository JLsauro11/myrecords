<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

// Dynamic, admin-reviewed per-period mappings. Only the matched employee's selected
// record columns are read; no mutation, full-board HR value import or automatic release.
function monday_report_token(): string {return monday_employee_settings(config())['token'];}
function monday_report_titles(): array {
 return ['performance'=>'100%','absences'=>'Absences (Frequency)','tardiness'=>'Tardiness / Undertime','minor'=>'NOD - Minor','serious'=>'NOD - Serious','incentives'=>'Incentives Percentage'];
}
function monday_report_supported(string $type): bool {return in_array($type,['numbers','text','long_text','status','formula'],true);}
function monday_report_config(int $y,int $q,bool $lock=false): ?array {
 try{return one('SELECT * FROM monday_report_sources WHERE report_year=? AND quarter=?'.($lock?' FOR UPDATE':''),[$y,$q]);}
 catch(PDOException $e){if($e->getCode()==='42S02')fail('Run database/upgrade-1.4.0.sql to enable quarterly source validation.');throw $e;}
}
function monday_report_config_key(?array $source): string {
 if(!$source)return 'manual';
 $raw=decoded($source['column_map']);$map=[];
 foreach(labels() as $k=>$label){$c=$raw[$k]??[];$map[$k]=['id'=>$c['id']??null,'title'=>$c['title']??null,'type'=>$c['type']??null];}
 return hash('sha256',json([(int)$source['report_year'],(int)$source['quarter'],$source['board_id'],$source['group_id'],$source['board_title'],$source['group_title'],$map]));
}
function monday_report_metadata(string $board,?array $response=null): array {
 $board=monday_employee_id($board);
 $data=$response??monday_employee_graphql(monday_report_token(),'query { boards(ids: ['.json($board).']) { id name groups { id title } columns { id title type } } }');
 $b=$data['boards'][0]??null;
 if(!is_array($b)||(string)($b['id']??'')!==$board||!is_string($b['name']??null)||!is_array($b['groups']??null)||!is_array($b['columns']??null))fail('Incentive board is not accessible or metadata is incomplete.');
 $groups=[];$columns=[];
 foreach($b['groups'] as $g){
  if(!is_array($g)||!is_string($g['id']??null)||$g['id']===''||strlen($g['id'])>200||!is_string($g['title']??null)||isset($groups[$g['id']]))fail('Invalid incentive group metadata.');
  $groups[$g['id']]=$g['title'];
 }
 foreach($b['columns'] as $c){
  if(!is_array($c)||!is_string($c['id']??null)||$c['id']===''||!is_string($c['title']??null)||!is_string($c['type']??null)||isset($columns[$c['id']]))fail('Invalid incentive column metadata.');
  $columns[$c['id']]=['id'=>$c['id'],'title'=>$c['title'],'type'=>strtolower($c['type'])];
 }
 ksort($groups,SORT_STRING);ksort($columns,SORT_STRING);
 return ['board'=>$board,'title'=>$b['name'],'groups'=>$groups,'columns'=>$columns];
}
function monday_report_mapping(array $meta,string $group,array $selected): array {
 if(!array_key_exists($group,$meta['groups']))fail('Select a valid board group.');
 $map=[];$used=[];
 foreach(labels() as $k=>$label){
  $id=$selected[$k]??null;
  if(!is_string($id)||!isset($meta['columns'][$id])||isset($used[$id]))fail('Select a different valid column for each record.');
  $c=$meta['columns'][$id];
  if(!monday_report_supported($c['type']))fail('Unsupported column type for '.$label.'. Use a scalar numeric, text, status or supported formula column.');
  $used[$id]=true;$map[$k]=$c;
 }
 return $map;
}
function monday_report_validate_mapping(array $cfg,array $meta): array {
 $map=decoded($cfg['column_map']);
 if($meta['board']!==$cfg['board_id']||!isset($meta['groups'][$cfg['group_id']])||$meta['title']!==$cfg['board_title']||$meta['groups'][$cfg['group_id']]!==$cfg['group_title'])fail('Incentive board or group changed. Ask an administrator to verify and remap the reporting period.');
 $selected=[];
 foreach(labels() as $k=>$label){
  $col=$map[$k]??null;
  if(!is_array($col)||!is_string($col['id']??null)||!isset($meta['columns'][$col['id']])||($col['title']??null)!==$meta['columns'][$col['id']]['title']||($col['type']??null)!==$meta['columns'][$col['id']]['type'])fail('Mapped column changed for '.$label.'. Ask an administrator to remap the period.');
  $selected[$k]=$col['id'];
 }
 return monday_report_mapping($meta,$cfg['group_id'],$selected);
}
// Normalize known scalar formats only. Do not extract arbitrary numbers from text.
// Strict scalar parser; only the verified Monday cell resolver may default a blank to zero.
function monday_report_text(mixed $raw): ?string {
 if(!is_string($raw)||strlen($raw)>512||preg_match('//u',$raw)!==1)return null;
 // Monday's rendered units can include non-breaking/narrow spaces.
 $raw=preg_replace('/[\p{Z}\x{200B}\x{FEFF}\t\r\n]+/u',' ',$raw);
 return trim($raw??'');
}
function monday_report_suffix(string $key): string {
 return match($key){
  'performance','incentives'=>'%',
  'absences'=>'times?',
  'tardiness'=>'(?:mins?|minutes?)',
  'minor'=>'(?:(?:minor\s+)?NODs?)',
  'serious'=>'(?:(?:serious\s+)?NODs?)',
 };
}
function monday_report_number(string $key,mixed $raw): int|float {
 if(!array_key_exists($key,labels()))fail('Unknown incentive record.');
 $label=labels()[$key];
 if(is_int($raw)||is_float($raw)){
  $v=(float)$raw;
 }else{
  $text=monday_report_text($raw);
  if($text===null||$text==='')fail($label.' is empty or unavailable from Monday.');
  // Numbers columns may return .56 instead of 0.56. Normalize only the
  // leading decimal separator; the strict unit/precision checks still apply.
  if($text[0]==='.'||$text[0]===',')$text='0'.$text;
  // Accept an unambiguous comma decimal (one or two digits); never guess
  // whether a three-digit comma group denotes thousands.
  $suffix=monday_report_suffix($key);
  if(!preg_match('~^(\d{1,9}(?:\.\d{1,18}|,\d{1,2})?)(?:\s*'.$suffix.')?$~iD',$text,$m))fail($label.' contains an unsupported numeric format or unit in Monday.');
  $v=(float)str_replace(',','.',$m[1]);
 }
 if(!is_finite($v)||$v<0||$v>999999999)fail($label.' is outside the supported non-negative range.');
 if(in_array($key,['performance','incentives'],true)&&$v>100)fail($label.' is outside the supported 0–100% range.');
 if(in_array($key,['tardiness','minor','serious'],true)&&floor($v)!==$v)fail($label.' must be a whole number.');
 // Existing record precision is four decimal places. Only remove floating
 // point representation noise; never round a materially different value.
 $rounded=round($v,4);
 if(abs($v-$rounded)>max(1e-12,abs($v)*PHP_FLOAT_EPSILON*4))fail($label.' exceeds the supported four decimal places. Check the source display precision.');
 // A positive tiny source value must not silently turn into zero.
 if($rounded===0.0&&$v!==0.0)fail($label.' is below the supported record precision.');
 return floor($rounded)===$rounded?(int)$rounded:$rounded;
}
final class MondayReportValueException extends DomainException {
 public function __construct(string $message,public readonly array $detail,public readonly bool $retryable=false){parent::__construct($message);}
}
function monday_report_cell_number(string $key,array $cell,array $col,bool $allowFormulaBlank=false,?bool &$defaulted=null): int|float {
 $defaulted=false;
 $type=$col['type'];$field=$type==='formula'?'display_value':'text';
 $raw=$cell[$field]??null;$text=monday_report_text($raw);
 $empty=$raw===null||($text!==null&&$text==='');
 $retryable=false;
 try{
  // An absent response field is not a blank cell.
  if(!array_key_exists($field,$cell))fail(labels()[$key].' is missing from the Monday API response.');
  if($type==='numbers'&&$empty){
   // Require the requested typed field before declaring a numbers cell empty.
   if(!array_key_exists('number',$cell))fail(labels()[$key].' has an incomplete numeric response from Monday.');
   $number=$cell['number'];
   if(is_int($number)||is_float($number)){
    $raw=$number;$field='number';$empty=false;
   }elseif($number!==null){
    fail(labels()[$key].' has an unsupported typed numeric response from Monday.');
   }
  }
  if($empty){
   if($type==='formula'){
    // Only an explicitly empty display value with no contradictory text may
    // default after a second successful read of the same item and column.
    if(!array_key_exists('text',$cell))fail(labels()[$key].' has an incomplete formula response from Monday.');
    $alternate=$cell['text'];
    if($alternate!==null&&monday_report_text($alternate)!=='')fail(labels()[$key].' has inconsistent formula values in Monday.');
    if(!$allowFormulaBlank){$retryable=true;fail(labels()[$key].' is empty in the Monday formula response; retry required.');}
   }
   $defaulted=true;return 0;
  }
  return monday_report_number($key,$raw);
 }catch(DomainException $e){
  $sample=$empty?'(empty)':(is_int($raw)||is_float($raw)?(string)$raw:($text===null?'(unsupported response type)':(function_exists('mb_substr')?mb_substr($text,0,100,'UTF-8'):preg_replace('/[^\x20-\x7E]/','?',substr($text,0,100)))));
  throw new MondayReportValueException($e->getMessage(),['record'=>labels()[$key],'column'=>$col['title'],'column_id'=>$col['id'],'type'=>$type,'api_field'=>$field,'received'=>$sample],$retryable);
 }
}
function monday_report_choose_item(string $name,array $localNames,array $items): array {
 $key=monday_employee_name_key($name);if($key==='')fail('Employee name is unavailable.');
 $localMatches=0;foreach($localNames as $n)if(monday_employee_name_key($n)===$key)$localMatches++;
 if($localMatches!==1)fail('Employee name is not unique in the masterlist. HR must resolve the identity before release.');
 $matches=array_values(array_filter($items,fn($i)=>monday_employee_name_key($i['name'])===$key));
 if(count($matches)===0)fail('No matching employee record in this incentive group. Verify the name and quarter in Monday. No values were assumed.');
 if(count($matches)!==1)fail('Multiple matching employees in the incentive group. Resolve duplicate names before release.');
 return $matches[0];
}
function monday_report_collect_names(array $first,string $group,callable $next): array {
 $page=$first;$items=[];$seen=[];$cursors=[];
 for($p=0;$p<12;$p++){
  if(!is_array($page['items']??null)||!array_key_exists('cursor',$page))fail('Incomplete incentive employee list.');
  foreach($page['items'] as $i){
   if(!is_array($i)||!array_key_exists('parent_item',$i)||!is_string($i['name']??null))fail('Invalid incentive employee item.');
   if($i['parent_item']!==null)continue;
   if(($i['group']['id']??null)!==$group)fail('Unexpected incentive group.');
   $id=monday_employee_id($i['id']??null);if(isset($seen[$id])||count($items)>=3000)fail('Duplicate item or incentive group too large.');
   $seen[$id]=true;$items[]=['id'=>$id,'name'=>$i['name']];
  }
  $cursor=$page['cursor'];if($cursor===null||$cursor==='')return $items;
  if(!is_string($cursor)||isset($cursors[$cursor]))fail('Invalid incentive pagination.');
  $cursors[$cursor]=true;$page=$next($cursor);
  if(!is_array($page))fail('Incomplete incentive employee page.');
 }
 fail('Incentive pagination did not finish.');
}
function monday_report_values(array $item,array $selected,array $map,bool $allowFormulaBlank=false,?array &$blankDefaults=null): array {
 $byId=[];if(!is_array($item['column_values']??null))fail('Missing requested incentive columns.');
 foreach($item['column_values'] as $c){
  if(!is_array($c)||!is_string($c['id']??null)||isset($byId[$c['id']]))fail('Invalid incentive column response.');
  $byId[$c['id']]=$c;
 }
 $out=[];
 foreach($selected as $k){
  $col=$map[$k];$v=$byId[$col['id']]??null;
  if(!is_array($v)||($v['type']??null)!==$col['type'])fail('Missing or changed source column for '.labels()[$k].'.');
  $out[$k]=monday_report_cell_number($k,$v,$col,$allowFormulaBlank,$defaulted);
  if($defaulted)$defaults[]=$k;
 }
 $blankDefaults=$defaults??[];
 return $out;
}
function monday_report_list_items(array $cfg,?callable $api=null): array {
 $board=monday_employee_id($cfg['board_id']);$group=$cfg['group_id'];
 $api??=function(string $q):array{return monday_employee_graphql(monday_report_token(),$q);};
 // Metadata + names in one query. The group ID, column IDs and types are revalidated.
 $namesFields='cursor items { id name group { id } parent_item { id } }';
 $data=$api('query { boards(ids: ['.json($board).']) { id name groups { id title } columns { id title type } selected: groups(ids: ['.json($group).']) { id items_page(limit: 250) { '.$namesFields.' } } } }');
 $meta=monday_report_metadata($board,$data);$map=monday_report_validate_mapping($cfg,$meta);
 $g=$data['boards'][0]['selected'][0]??null;
 if(!is_array($g)||($g['id']??null)!==$group||!is_array($g['items_page']??null))fail('Mapped incentive group is unavailable.');
 $items=monday_report_collect_names($g['items_page'],$group,function(string $cursor)use($api,$namesFields){$r=$api('query { next_items_page(limit: 250, cursor: '.json($cursor).') { '.$namesFields.' } }');return $r['next_items_page']??null;});
 return ['map'=>$map,'items'=>$items];
}
function monday_report_read(array $cfg,array $employee,array $keys,?callable $api=null,?array $identityLink=null): array {
 if(!$keys||count(array_unique($keys))!==count($keys)||array_diff($keys,array_keys(labels())))fail('Invalid requested incentive records.');
 $board=monday_employee_id($cfg['board_id']);$group=$cfg['group_id'];
 $api??=function(string $q):array{return monday_employee_graphql(monday_report_token(),$q);};
 $link=$identityLink??monday_report_confirmed_link($cfg,$employee);
 monday_report_assert_link($cfg,$employee,$link);
 $list=monday_report_list_items($cfg,$api);$map=$list['map'];
 $item=monday_report_linked_item($link,$list['items']);
 $values=[];$blankDefaults=[];
 // Formula display_value supports at most five formula columns per API request.
 // Chunk the requested columns regardless of type; at most two item queries for six fields.
 foreach(array_chunk($keys,5) as $chunk){
  $ids=array_map(fn($k)=>$map[$k]['id'],$chunk);
  $gql='query { items(ids: ['.json($item['id']).']) { id name board { id } group { id } parent_item { id } column_values(ids: '.json($ids).') { id type text ... on FormulaValue { display_value } ... on NumbersValue { number } } } }';
  $retriedEmptyFormula=false;
  while(true){
   $r=$api($gql);$v=$r['items'][0]??null;
   if(!is_array($v)||(string)($v['id']??'')!==$item['id']||($v['name']??null)!==$item['name']||(string)($v['board']['id']??'')!==$board||($v['group']['id']??null)!==$group||!array_key_exists('parent_item',$v)||$v['parent_item']!==null)fail('Matched employee item changed while loading. Refresh and verify again.');
   try{
    $chunkValues=monday_report_values($v,$chunk,$map,$retriedEmptyFormula,$chunkDefaults);
    $values+=$chunkValues;$blankDefaults=array_merge($blankDefaults,$chunkDefaults);break;
   }catch(MondayReportValueException $e){
    // One additional targeted read per chunk, at most two per six-field load.
    // API errors, missing columns and inconsistent values are never defaulted.
    if(!$e->retryable||$retriedEmptyFormula)throw $e;
    $retriedEmptyFormula=true;
   }
  }
 }
 return ['item_id'=>$item['id'],'item_name'=>$item['name'],'values'=>$values,'blank_defaults'=>$blankDefaults,'source_key'=>monday_report_config_key($cfg),'link_key'=>monday_report_link_key($link)];
}
function monday_report_preview_key(array $r,array $employee,array $report): string {
 return hash('sha256',json([(int)$r['id'],(int)$r['employee_id'],(int)$r['report_year'],(int)$r['quarter'],$employee['full_name'],$employee['email'],(int)$employee['access_version'],decoded($r['requested']),$report]));
}
function monday_report_prepare_release(int $id): array {
 $r=one('SELECT * FROM requests WHERE id=?',[$id]);if(!$r)fail('Request not found.');
 assert_state($r,['pending','processing','for_approval']);
 assert_releasable_fields(decoded($r['requested']));
 $e=one('SELECT * FROM employees WHERE id=?',[$r['employee_id']]);if(!$e)fail('Employee not found.');
 release_identity($e);
 $cfg=monday_report_config((int)$r['report_year'],(int)$r['quarter']);
 if(!$cfg)return ['config_key'=>'manual','report'=>null];
 $report=monday_report_read($cfg,$e,decoded($r['requested']));
 if(!is_string($_POST['report_preview']??null)||!hash_equals(monday_report_preview_key($r,$e,$report),$_POST['report_preview']))fail('Monday records or employee details changed since review. Reopen the request and verify the latest values.');
 return ['config_key'=>monday_report_config_key($cfg),'report'=>$report,'preview_key'=>monday_report_preview_key($r,$e,$report)];
}
function monday_report_release_values(array $prepared,array $r,array $e): array {
 assert_releasable_fields(decoded($r['requested']));
 // Lock the period even when no mapping exists, serializing config changes and release.
 if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=? FOR UPDATE',[$r['report_year'],$r['quarter']]))fail('Reporting period not found.');
 $cfg=monday_report_config((int)$r['report_year'],(int)$r['quarter'],true);
 if(monday_report_config_key($cfg)!==$prepared['config_key'])fail('Reporting source changed. Reopen and verify the request.');
 if(!$cfg)return values_input(decoded($r['requested']),true);
 $report=$prepared['report'];
 if(!is_array($report)||!hash_equals($prepared['preview_key'],monday_report_preview_key($r,$e,$report)))fail('Request or employee changed. Reopen and verify the request.');
 $link=monday_report_confirmed_link($cfg,$e,true);
 if(!hash_equals(monday_report_link_key($link),(string)($report['link_key']??'')))fail('Employee incentive mapping changed. Reopen and verify the request.');
 return $report['values'];
}
function monday_report_discover(): never {
 $u=require_identity('staff',['admin']);[$y,$q]=period_input();$board=monday_employee_id(field('board_id',20));
 unset($_SESSION['monday_report_discovery']);
 try{
  monday_report_config($y,$q);
  if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=?',[$y,$q]))fail('Create this reporting period in System Settings first.');
  if($board===(string)(config()['monday_employee_board_id']??'18403067870'))fail('Choose an incentive reports board, not the employee masterlist.');
  $meta=monday_report_metadata($board);
  $_SESSION['monday_report_discovery']=['actor'=>(string)$u['id'],'time'=>time(),'year'=>$y,'quarter'=>$q,'meta'=>$meta,'nonce'=>bin2hex(random_bytes(24))];
 }catch(DomainException $e){flash($e->getMessage(),'error');}
 go('report_sources',['year'=>$y,'quarter'=>$q,'board_id'=>$board]);
}
function monday_report_save(): never {
 $u=require_identity('staff',['admin']);$d=$_SESSION['monday_report_discovery']??null;
 try{
  if(!is_array($d)||$d['actor']!==(string)$u['id']||time()-$d['time']>900||!is_string($_POST['nonce']??null)||!hash_equals($d['nonce'],$_POST['nonce'])||($_POST['confirmed']??'')!=='yes')fail('Discovery expired or not confirmed. Load the board again.');
  $y=$d['year'];$q=$d['quarter'];$group=field('group_id',200);
  if(!is_array($_POST['columns']??null))fail('Select the six source columns.');
  $meta=monday_report_metadata($d['meta']['board']);
  if($meta!==$d['meta'])fail('Board structure changed after discovery. Load it again before saving.');
  $map=monday_report_mapping($meta,$group,$_POST['columns']);
  transactional(function()use($u,$y,$q,$group,$meta,$map){
   if(!one('SELECT 1 FROM periods WHERE report_year=? AND quarter=? FOR UPDATE',[$y,$q]))fail('Reporting period not found.');
   monday_report_config($y,$q,true);
   $other=one('SELECT report_year,quarter FROM monday_report_sources WHERE board_id=? AND group_id=? FOR UPDATE',[$meta['board'],$group]);
   if($other&&((int)$other['report_year']!==$y||(int)$other['quarter']!==$q))fail('This board group is already mapped to another reporting period.');
   // UPDATE or INSERT explicitly; never overwrite a different period via a unique-key upsert.
   $old=monday_report_config($y,$q,true);
   $new=['report_year'=>$y,'quarter'=>$q,'board_id'=>$meta['board'],'group_id'=>$group,'board_title'=>$meta['title'],'group_title'=>$meta['groups'][$group],'column_map'=>json($map)];
   if(monday_report_config_key($old)!==monday_report_config_key($new))query('UPDATE periods SET is_open=0 WHERE report_year=? AND quarter=?',[$y,$q]);
   $args=[$meta['board'],$group,$meta['title'],$meta['groups'][$group],json($map),$u['id']];
   if(monday_report_config($y,$q,true))query('UPDATE monday_report_sources SET board_id=?,group_id=?,board_title=?,group_title=?,column_map=?,updated_by=? WHERE report_year=? AND quarter=?',[...$args,$y,$q]);
   else query('INSERT INTO monday_report_sources(board_id,group_id,board_title,group_title,column_map,updated_by,report_year,quarter) VALUES(?,?,?,?,?,?,?,?)',[...$args,$y,$q]);
   audit('monday_report_source_saved',null,null,['year'=>$y,'quarter'=>$q,'board_id'=>$meta['board'],'group_id'=>$group,'column_ids'=>array_column($map,'id')]);
  });
  unset($_SESSION['monday_report_discovery']);flash('Incentive source mapped. Verify employee links, then open the period in System Settings. Changed mappings close the period until reviewed.');
 }catch(DomainException $e){flash($e->getMessage(),'error');}
 if(isset($y,$q)&&!isset($_SESSION['monday_report_discovery']))go('report_links',['year'=>$y,'quarter'=>$q]);
 go('report_sources',isset($y,$q)?['year'=>$y,'quarter'=>$q,'board_id'=>$d['meta']['board']??'']:[]);
}
function monday_report_source_panel(array $u): void {
 echo '<div class="between source-heading"><div><h2>Reporting periods</h2><p class="muted">Connect a source, verify employee links, then open requests.</p></div><div class="toolbar">';
 if($u['role']==='admin')echo link_to('settings','Manage periods',[],'secondary').link_to('report_sources','Connect board',['step'=>'board'],'primary');
 echo '</div></div>';
 try{$rows=all('SELECT p.report_year,p.quarter,p.is_open,s.board_title,s.group_title FROM periods p LEFT JOIN monday_report_sources s ON s.report_year=p.report_year AND s.quarter=p.quarter ORDER BY p.report_year DESC,p.quarter DESC');}
 catch(PDOException $e){if($e->getCode()!=='42S02')throw $e;echo '<section class="card"><div class="notice">Run database/upgrade-1.4.0.sql in the existing database.</div></section>';return;}
 if(!$rows){echo '<section class="card">';ui_empty('No reporting periods','Create a reporting period in Settings first.','calendar');echo '</section>';return;}
 echo '<div class="period-grid">';
 foreach($rows as $r){
  $p=['year'=>$r['report_year'],'quarter'=>$r['quarter']];$mapped=$r['board_title']!==null;$n=null;$error='';
  if($mapped){try{$cfg=monday_report_config((int)$r['report_year'],(int)$r['quarter']);$n=monday_report_link_count($cfg);}catch(DomainException $e){$error=$e->getMessage();}}
  echo '<article class="card period-card'.($mapped?' connected':'').'"><div class="period-card-top"><span class="period-icon">'.ui_icon('calendar').'</span><span class="pill '.($r['is_open']?'state-completed':'').'">'.($r['is_open']?'Requests open':'Requests closed').'</span></div><div class="period-title"><span class="overline">REPORTING PERIOD</span><h2>'.h(period_text($r)).'</h2></div><div class="period-source"><span class="source-dot'.($mapped?' linked':'').'"></span><div><strong>'.h($r['board_title']??'No board connected').'</strong><small>'.h($r['group_title']??'Connect a Monday incentive board').'</small></div></div>';
  if($error!=='')echo '<div class="notice error">'.h($error).'</div>';
  echo '<div class="period-metric"><span>Employee identity links</span><strong>'.($n===null?'—':number_format($n)).'</strong></div><div class="period-actions">';
  if($u['role']==='admin'){
   if($mapped){echo link_to('report_links','Review links',$p,'primary').link_to('report_sources','Edit source',$p+['step'=>'board'],'secondary');if($n>0)echo link_to('settings','Request availability',$p+['from'=>'reports'],'text-link');}
   else echo link_to('report_sources','Connect source',$p+['step'=>'board'],'primary');
  }else echo '<span class="muted">Source managed by HR administrator.</span>';
  echo '</div></article>';
 }echo '</div>';
}
function view_monday_report_sources(array $u): void {
 start_page('Incentive report sources',$u,'quarterly');heading('Monday Incentive Reports','Configure source boards dynamically for each year and quarter.');echo link_to('quarterly','← Back to report sources',['tab'=>'sources'],'text-link');$y=get_text('year',4)?:'2026';$q=get_text('quarter',1)?:'3';
 if(!preg_match('/^20\d{2}$/',$y)||!in_array($q,['1','2','3','4'],true)){$y='2026';$q='3';}
 $cfg=null;try{$cfg=monday_report_config((int)$y,(int)$q);}catch(DomainException $e){echo '<section class="card"><div class="notice">'.h($e->getMessage()).'</div></section>';finish_page($u);return;}
 $board=get_text('board_id',20)?:($cfg['board_id']??($y==='2026'&&$q==='3'?'18435892408':''));
 $d=$_SESSION['monday_report_discovery']??null;$mapping=is_array($d)&&($d['actor']??null)===(string)$u['id']&&time()-($d['time']??0)<=900&&(int)$d['year']===(int)$y&&(int)$d['quarter']===(int)$q&&$d['meta']['board']===$board&&get_text('step',10)!=='board';
 ui_steps($mapping?2:1);
 if(!$mapping){echo '<section class="card setup-card"><h2>Connect a report board</h2><p class="muted">Select a reporting period and enter the board ID from its Monday URL. Confirm the actual year and quarter before connecting.</p>';begin_form('monday_report_discover','stack');echo '<div class="two-col">';input_field('year','Year',$y,'number',true,'min="2000" max="2099"');select_field('quarter','Quarter',[1=>'Q1',2=>'Q2',3=>'Q3',4=>'Q4'],$q,true);echo '</div>';input_field('board_id','Monday board ID',$board,'text',true,'inputmode="numeric" maxlength="20"');end_form('Continue to column mapping');echo '</section>';finish_page($u);return;}
 $d=$_SESSION['monday_report_discovery']??null;
 if(!is_array($d)||$d['actor']!==(string)$u['id']||time()-$d['time']>900){unset($_SESSION['monday_report_discovery']);finish_page($u);return;}
 $meta=$d['meta'];$prior=monday_report_config($d['year'],$d['quarter']);$old=$prior&&$prior['board_id']===$meta['board']?decoded($prior['column_map']):[];
 echo '<section class="card setup-card"><h2>Map Q'.h($d['quarter']).' '.h($d['year']).'</h2><p>'.h($meta['title']).' &middot; Board '.h($meta['board']).'</p><p class="muted">Select the actual source group and all six columns. Formula values use the API display value. Blank source cells default to zero; invalid or incomplete responses still block release.</p>';begin_form('monday_report_save','stack');hidden('nonce',$d['nonce']);
 $groupOptions=[''=>'Select group']+$meta['groups'];$defaultGroup=$prior&&$prior['board_id']===$meta['board']?$prior['group_id']:'';
 if($defaultGroup==='')foreach($meta['groups'] as $id=>$title)if(strcasecmp($title,'Q'.$d['quarter'].' List for Incentives')===0)$defaultGroup=$id;
 select_field('group_id','Incentive employee group',$groupOptions,$defaultGroup,true);
 $options=[''=>'Select column'];foreach($meta['columns'] as $id=>$c)if(monday_report_supported($c['type']))$options[$id]=$c['title'].' ('.$c['type'].')';
 echo '<div class="two-col mapping-grid">';foreach(labels() as $k=>$label){
  $default=$old[$k]['id']??'';
  if($default===''){$matches=[];foreach($meta['columns'] as $id=>$c)if(monday_report_supported($c['type'])&&strcasecmp(trim($c['title']),monday_report_titles()[$k])===0)$matches[]=$id;if(count($matches)===1)$default=$matches[0];}
  searchable_select('columns['.$k.']',$label,$options,$default,true);
 }
 echo '</div>';check_field('confirmed','I verified the board, year, quarter, group and all column meanings against the actual incentive report.',false,'yes',true);end_form('Save & verify employees');echo '<p>'.link_to('report_sources','← Change board',['year'=>$y,'quarter'=>$q,'board_id'=>$board,'step'=>'board'],'text-link').'</p></section>';finish_page($u);
}
function monday_report_render_values(array $report,array $keys): void {
 echo '<div class="source-verified">'.ui_icon('link').'<div><strong>'.h($report['item_name']).'</strong><small>Live Monday source &middot; review only</small></div></div><div class="record-metrics">';
 foreach($keys as $k)echo '<div class="record-metric"><span>'.h(labels()[$k]).'</span><strong>'.h(format_value($k,$report['values'][$k])).'</strong></div>';
 echo '</div>';
 $defaults=array_intersect($keys,$report['blank_defaults']??[]);
 if($defaults)echo '<div class="notice">Blank in Monday, shown as zero: '.h(implode(', ',array_map(fn($k)=>labels()[$k],$defaults))).'. Review before sending.</div>';
}
