<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;

// Suggestions are local, read-only name comparisons. They never authorize a link or release.
// Exact-match rules used by the existing bulk planner are intentionally unchanged.
function monday_report_name_tokens(string $name): array {
 $key=monday_employee_name_key($name);
 return $key===''?[]:explode(' ',$key);
}
function monday_report_name_compact(string $name): string {
 $name=function_exists('mb_strtolower')?mb_strtolower($name,'UTF-8'):strtolower($name);
 return preg_replace('/[^\p{L}\p{N}]+/u','',$name)??'';
}
function monday_report_initial_variant(string $a,string $b): bool {
 return $a!==$b&&((preg_match('/^\p{L}$/u',$a)===1&&str_starts_with($b,$a))||(preg_match('/^\p{L}$/u',$b)===1&&str_starts_with($a,$b)));
}
function monday_report_spelling_variant(string $a,string $b): bool {
 // Byte-based Levenshtein is safe only for ASCII here. Do not transliterate real names.
 if(!preg_match('/^[a-z]{4,}$/D',$a)||!preg_match('/^[a-z]{4,}$/D',$b))return false;
 $max=min(strlen($a),strlen($b))>=7?2:1;
 $distance=levenshtein($a,$b);
 // Recognize a single adjacent transposition, also in shorter names.
 if(strlen($a)===strlen($b)&&$distance===2){
  $diff=[];for($i=0;$i<strlen($a);$i++)if($a[$i]!==$b[$i])$diff[]=$i;
  if(count($diff)===2&&$diff[1]===$diff[0]+1&&$a[$diff[0]]===$b[$diff[1]]&&$a[$diff[1]]===$b[$diff[0]])return true;
 }
 return $distance>0&&$distance<=$max;
}
function monday_report_name_hint(string $source,string $employee): ?array {
 $a=monday_report_name_tokens($source);$b=monday_report_name_tokens($employee);
 if(!$a||!$b)return null;
 if($a===$b)return ['rank'=>100,'label'=>'Exact normalized name'];
 $compact=monday_report_name_compact($source);
 if(count($a)>=2&&count($b)>=2&&$compact!==''&&$compact===monday_report_name_compact($employee))return ['rank'=>90,'label'=>'Spacing / punctuation variation'];
 // Cancel shared components as a multiset; initials alone are not meaningful identity evidence.
 $left=$a;$right=$b;$shared=[];
 foreach($a as $k=>$token){$j=array_search($token,$right,true);if($j!==false){$shared[]=$token;unset($left[$k],$right[$j]);}}
 $left=array_values($left);$right=array_values($right);
 $full=array_values(array_unique(array_filter($shared,fn($t)=>preg_match('/^\p{L}{2,}$/u',$t)===1)));
 $n=count($full);
 if($n>=2&&count($left)===1&&count($right)===1&&monday_report_initial_variant($left[0],$right[0]))return ['rank'=>85,'label'=>'Initial / full-name variation'];
 if($n>=2&&(!$left||!$right)&&max(count($left),count($right))<=2)return ['rank'=>80,'label'=>'Missing / additional name component'];
 if($n>=1&&count($left)===1&&count($right)===1&&monday_report_spelling_variant($left[0],$right[0]))return ['rank'=>75,'label'=>'Possible spelling variation'];
 if($n>=2&&count($left)===1&&count($right)===1)return ['rank'=>55,'label'=>'Shared name components; one differs'];
 return null;
}
function monday_report_match_diagnostics(array $employees,array $items,array $links,array $unmatched): array {
 $used=[];$sourceKeys=[];$locals=[];
 foreach($links as $l)$used[(string)$l['employee_id']]=(string)$l['item_id'];
 foreach($items as $i){$key=monday_employee_name_key($i['name']);if($key!=='')$sourceKeys[$key][]=(string)$i['id'];}
 foreach($employees as $e){$key=monday_employee_name_key($e['full_name']);if($key!=='')$locals[$key][]=$e;}
 $out=[];
 foreach($unmatched as $i){
  $itemId=(string)$i['id'];$key=monday_employee_name_key($i['name']);
  $exact=$locals[$key]??[];$reasons=[];
  if($key==='')$reasons[]=['code'=>'invalid_name','label'=>'Source name is blank or invalid'];
  if(count($sourceKeys[$key]??[])>1)$reasons[]=['code'=>'duplicate_source','label'=>'Duplicate normalized name in this incentive group'];
  if(count($exact)>1)$reasons[]=['code'=>'duplicate_master','label'=>'Multiple employees share this normalized name'];
  foreach($exact as $e)if(isset($used[(string)$e['id']])){$reasons[]=['code'=>'already_linked','label'=>'An exact-name employee is already linked to another item'];break;}
  if(!$exact&&$key!=='')$reasons[]=['code'=>'no_exact','label'=>'No exact normalized name in the employee masterlist'];
  $candidates=[];
  foreach($employees as $e){
   $hint=monday_report_name_hint($i['name'],$e['full_name']);if(!$hint)continue;
   $eid=(string)$e['id'];$localKey=monday_employee_name_key($e['full_name']);
   $otherExact=array_values(array_diff($sourceKeys[$localKey]??[],[$itemId]));
   $candidates[]=['employee_id'=>$eid,'employee_name'=>$e['full_name'],'department'=>$e['department'],'rank'=>$hint['rank'],'label'=>$hint['label'],'linked_item'=>$used[$eid]??null,'other_exact'=>count($otherExact)>0];
  }
  usort($candidates,static function(array $a,array $b):int {
   return ($b['rank']<=>$a['rank'])?:((int)($a['linked_item']!==null)<=>(int)($b['linked_item']!==null))?:strcasecmp($a['employee_name'],$b['employee_name'])?:strcmp($a['employee_id'],$b['employee_id']);
  });
  if(!$reasons)$reasons[]=['code'=>'manual_review','label'=>'Identity requires manual review'];
  $out[$itemId]=['reasons'=>$reasons,'candidates'=>array_slice($candidates,0,3),'count'=>count($candidates)];
 }
 return $out;
}
// An unmatched-row review is additive only. Corrections of existing links are a separate flow.
function monday_report_resolution_guard(mixed $reviewItem,string $itemId,?array $old,array $links): void {
 if(!is_string($reviewItem)||$reviewItem!==$itemId)fail('The reviewed incentive item changed. Reopen the unmatched row.');
 if($old!==null)fail('This employee already has an incentive link. Review the existing link before making a correction.');
 foreach($links as $l)if((string)$l['item_id']===$itemId)fail('This incentive item is already linked. Reload the identity review.');
}
