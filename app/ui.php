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
 'close'=>'<path d="m6 6 12 12M18 6 6 18"/>',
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
 'plus'=>'<path d="M12 5v14M5 12h14"/>',
 'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/>',
 'person'=>'<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
 'layers'=>'<path d="m12 3 10 5-10 5L2 8 12 3ZM2 12l10 5 10-5M2 16l10 5 10-5"/>',
 'info'=>'<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
 'trophy'=>'<path d="M8 21h8m-4-5v5M7 4h10v6a5 5 0 0 1-10 0V4ZM7 6H3v2a5 5 0 0 0 5 5m9-7h4v2a5 5 0 0 1-5 5"/>'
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

function ui_google_icon(): string {
 return '<svg class="google-brand-icon" width="22" height="22" viewBox="0 0 48 48" aria-hidden="true"><path fill="#4285F4" d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5h6.6c3.8-3.5 6.1-8.7 6.1-14.9Z"/><path fill="#34A853" d="M24 44c5.4 0 10-1.8 13.5-4.6l-6.6-5c-1.8 1.2-4.1 1.9-6.9 1.9-5.2 0-9.6-3.5-11.2-8.2H6v5.2A20 20 0 0 0 24 44Z"/><path fill="#FBBC05" d="M12.8 28.1a12 12 0 0 1 0-8.2v-5.2H6a20 20 0 0 0 0 18.6l6.8-5.2Z"/><path fill="#EA4335" d="M24 11.7c3 0 5.7 1 7.8 3l5.8-5.8A19.2 19.2 0 0 0 24 4 20 20 0 0 0 6 14.7l6.8 5.2c1.6-4.7 6-8.2 11.2-8.2Z"/></svg>';
}

function ui_hr_notifications(): string {
 return '<div class="hr-notifications" id="hr-notifications" data-csrf="'.h(csrf()).'">
 <button type="button" class="hr-bell" id="hr-bell" aria-label="Notifications" aria-expanded="false" aria-controls="hr-notification-panel">'.ui_icon('bell').'<span id="hr-unread" class="hr-unread" hidden></span></button>
 <section id="hr-notification-panel" class="hr-notification-panel" aria-label="HR notifications" hidden>
 <div class="hr-notification-heading"><span class="hr-heading-icon">'.ui_icon('bell').'</span><div class="hr-heading-copy"><h2>Notifications</h2><small>Employee records requests</small></div><button type="button" class="hr-text-button" id="hr-read-all" disabled>'.ui_icon('check').' Mark all read</button></div>
 <div class="hr-notification-tabs" role="group" aria-label="Filter notifications"><button type="button" id="hr-filter-all" aria-pressed="true">All <span id="hr-count-all">&mdash;</span></button><button type="button" id="hr-filter-unread" aria-pressed="false">Unread <span id="hr-count-unread">&mdash;</span></button></div>
 <div id="hr-notification-message" class="hr-notification-message" role="status"><span class="hr-empty-icon">'.ui_icon('mail').'</span><strong id="hr-message-title">Checking notifications</strong><p id="hr-message-detail">Connecting to your HR inbox.</p></div>
 <div id="hr-notification-list" class="hr-notification-list" aria-label="Recent notifications"></div><p id="hr-feed-note" class="hr-feed-note" hidden></p>
 <div class="hr-notification-footer"><a class="hr-request-link" href="'.h(route('requests')).'"><span class="hr-request-icon">'.ui_icon('requests').'</span><span><strong>View all requests</strong><small>Review and release employee records</small></span>'.ui_icon('arrow').'</a>
 <div class="hr-push-controls"><span class="hr-push-icon">'.ui_icon('bell').'</span><div><strong>Browser push</strong><small>Alerts on this device</small></div><button type="button" id="hr-push-toggle" class="hr-push-toggle" disabled aria-pressed="false"><span id="hr-toggle-label">Enable</span><span class="hr-switch-track" aria-hidden="true"></span></button></div>
 <div class="hr-device-status" id="hr-device-status" data-state="checking"><span class="hr-status-dot"></span><div><strong id="hr-push-state">Checking device support...</strong><p id="hr-push-detail">Browser permission and device registration are checked separately.</p></div></div>
 <p id="hr-scheduler-state" class="hr-scheduler-state" role="status">Checking push scheduler...</p><p class="hr-push-note">'.ui_icon('info').'<span>Enable on trusted devices only. Generic alerts may appear with the tab closed. Disable before using a shared device.</span></p></div></section>
 <div id="hr-notification-toast" class="hr-notification-toast" role="status" hidden></div></div>';
}
