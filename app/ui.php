<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;
function ui_icon(string $name): string {
 $paths=[
 'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
 'requests'=>'<path d="M7 3h10a2 2 0 0 1 2 2v16H5V5a2 2 0 0 1 2-2Z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
 'quarterly'=>'<path d="M4 20V4M4 20h17M8 16v-4M13 16V8M18 16V5"/>',
 'employees'=>'<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M17 14a5 5 0 0 1 4 5"/>',
 'staff'=>'<path d="M12 3 4 6v6c0 5 4 8 8 10 4-2 8-5 8-10V6Z"/><path d="m9 12 2 2 4-4"/>',
 'audit'=>'<path d="M6 3h12v18H6zM9 8h6M9 12h6M9 16h4"/>',
 'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M19 5l-2 2M7 17l-2 2"/>',
 'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
 'arrow'=>'<path d="M5 12h14m-6-6 6 6-6 6"/>',
 'chevron'=>'<path d="m9 18 6-6-6-6"/>',
 'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
 'progress'=>'<path d="M20 11a8 8 0 1 0-2 6m2-11v5h-5"/>',
 'check'=>'<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
 'alert'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 3h.01"/>',
 'mail'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/>',
 'link'=>'<path d="m10 13 4-4m-6 7-2 2a4 4 0 0 1-6-6l5-5a4 4 0 0 1 6 0m2 4 2-2a4 4 0 0 1 6 6l-5 5a4 4 0 0 1-6 0" transform="translate(1 -1)"/>',
 'shield'=>'<path d="M12 3 4 6v6c0 5 4 8 8 10 4-2 8-5 8-10V6Z"/><path d="m9 12 2 2 4-4"/>',
 'search'=>'<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/>',
 'logout'=>'<path d="M10 17v4H4V3h6v4m4 10 5-5-5-5m-6 5h11"/>',
 'plus'=>'<path d="M12 5v14M5 12h14"/>'
 ];
 return '<svg class="ui-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths['requests']).'</svg>';
}
function ui_brand(): string {return '<span class="logo"><img src="/assets/rs8-logo.svg" alt="RS8" width="116" height="35"></span><span class="brand-copy"><strong>MyRecords</strong><small>PEOPLE OPERATIONS</small></span>';}
function ui_stat(string $label,int $number,string $icon,string $tone,string $url='',string $hint=''): void {
 $tag=$url!==''?'a':'div';
 echo '<'.$tag.' class="stat tone-'.h($tone).'"'.($url!==''?' href="'.h($url).'"':'').'><div class="stat-top"><span class="stat-icon">'.ui_icon($icon).'</span>'.($url!==''?'<span class="stat-arrow">'.ui_icon('arrow').'</span>':'').'</div><span>'.h($label).'</span><strong>'.number_format($number).'</strong>'.($hint!==''?'<small>'.h($hint).'</small>':'').'</'.$tag.'>';
}
function ui_empty(string $title,string $message='',string $icon='requests'): void {
 echo '<div class="empty"><span class="empty-icon">'.ui_icon($icon).'</span><strong>'.h($title).'</strong>'.($message!==''?'<p>'.h($message).'</p>':'').'</div>';
}
function ui_steps(int $step): void {
 echo '<ol class="setup-steps" aria-label="Report setup progress">';
 foreach(['Connect board','Map columns','Verify identities','Open period'] as $i=>$label){
  $n=$i+1;echo '<li class="'.($n<$step?'done':($n===$step?'current':'')).'"'.($n===$step?' aria-current="step"':'').'><span class="step-number">'.($n<$step?'&#10003;':$n).'</span><span>'.h($label).'</span></li>';
 }
 echo '</ol>';
}
