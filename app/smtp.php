<?php
declare(strict_types=1);
defined('MYRECORDS') || exit;
function smtp_reply($socket,array $expected): string {
 $response='';for($i=0;$i<100;$i++){ $line=fgets($socket,4096);if($line===false)throw new RuntimeException('SMTP connection interrupted');$response.=$line;
 if(preg_match('/^(\d{3}) /',$line,$m)){if(!in_array((int)$m[1],$expected,true))throw new RuntimeException('SMTP rejected a command');return $response;}}
 throw new RuntimeException('Invalid SMTP reply');
}
function smtp_write($socket,string $text): void {
 $n=0;while($n<strlen($text)){ $written=fwrite($socket,substr($text,$n));if(!$written)throw new RuntimeException('SMTP write failed');$n+=$written;}
}
function smtp_command($socket,string $command,array $expected): string {smtp_write($socket,$command."\r\n");return smtp_reply($socket,$expected);}
function validated_snapshot(array $r): array {
 $keys=decoded($r['requested']??null);$values=decoded($r['snapshot']??null);
 if(!$keys||count($keys)!==count(array_unique($keys))||count($keys)!==count($values))fail('The record snapshot is incomplete.');
 foreach($keys as $k){
  if(!is_string($k)||!array_key_exists($k,labels())||!array_key_exists($k,$values))fail('Invalid requested record.');
  $v=$values[$k];if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0)fail('Invalid record value.');
  if(in_array($k,['performance','incentives'],true)&&$v>100)fail('Invalid record percentage.');
  if(in_array($k,['minor','serious','tardiness'],true)&&floor((float)$v)!==(float)$v)fail('Invalid whole-number record.');
 }
 return $values;
}
function records_email_content(array $r): array {
 $values=validated_snapshot($r);$ref=reference($r);$period=period_text($r);
 $plain="Your requested employee records have been verified and approved by HR.\r\n\r\nRequest reference: ".$ref."\r\nReporting period: ".$period."\r\n\r\n";
 $rows='';
 foreach(decoded($r['requested']) as $k){
  $label=labels()[$k];$value=format_value($k,$values[$k]);
  $plain.=$label.": ".$value."\r\n";
  $rows.='<tr><td style="padding:14px 12px;border-bottom:1px solid #e4e5e8;color:#34343a">'.h($label).'</td><td style="padding:14px 12px;border-bottom:1px solid #e4e5e8;text-align:right;font-weight:700;color:#19191c">'.h($value).'</td></tr>';
 }
 $notice='Confidential: these records are intended only for the authorized employee. Please do not forward or share this email. Contact HR for corrections or assistance.';
 $plain.="\r\n".$notice."\r\n\r\nHuman Resources Department\r\nRS8 Moto Corp";
 $html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#f3f4f6;color:#19191c;font-family:Arial,sans-serif;font-size:14px;line-height:1.5"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f4f6"><tr><td align="center" style="padding:24px 10px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#fff;border:1px solid #e4e5e8;border-radius:12px;overflow:hidden"><tr><td style="background:#19191c;color:white;padding:20px 24px;border-bottom:4px solid #c8102e"><table role="presentation" cellspacing="0" cellpadding="0"><tr><td style="background:#c8102e;border-radius:7px;padding:8px 12px;font-weight:800;font-size:20px;color:white">RS8</td><td style="padding-left:12px"><strong style="font-size:15px">RS8 MOTO CORP</strong><br><span style="font-size:12px;color:#dddddf">Human Resources Department</span></td></tr></table></td></tr><tr><td style="padding:26px 24px"><p style="margin:0;color:#17663e;font-size:11px;font-weight:700;letter-spacing:1px">HR VERIFIED</p><h1 style="font-size:25px;line-height:1.2;margin:8px 0 14px">Your employee records</h1><p style="margin:0 0 18px;color:#60646c">Your requested employee records have been verified and approved by HR.</p><div style="background:#f5f5f7;padding:14px;border-radius:7px;margin-bottom:22px"><span style="color:#60646c;font-size:12px">Request reference</span><br><strong>'.h($ref).'</strong><br><span style="color:#60646c;font-size:12px">Reporting period</span><br><strong>'.h($period).'</strong></div><h2 style="font-size:16px;margin:0 0 10px">Requested information</h2><table width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e4e5e8;border-collapse:collapse;font-size:14px"><thead><tr style="background:#f5f5f7"><th scope="col" align="left" style="padding:10px 12px;color:#60646c;font-size:12px">RECORD</th><th scope="col" align="right" style="padding:10px 12px;color:#60646c;font-size:12px">VALUE</th></tr></thead><tbody>'.$rows.'</tbody></table><p style="margin:20px 0;color:#60646c;font-size:12px">'.h($notice).'</p><p style="margin:0">Thank you,<br><strong>Human Resources Department</strong><br>RS8 Moto Corp</p></td></tr><tr><td align="center" style="background:#f5f5f7;color:#60646c;font-size:11px;padding:14px">RS8 MyRecords &middot; Confidential automated email</td></tr></table></td></tr></table></body></html>';
 return ['plain'=>$plain,'html'=>$html];
}
function records_email_mime(array $r,string $boundary): string {
 $parts=records_email_content($r);
 $body='';
 foreach(['plain','html'] as $type){
  $body.='--'.$boundary."\r\nContent-Type: text/".$type."; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($parts[$type]),76,"\r\n");
 }
 return $body.'--'.$boundary."--\r\n";
}
function send_release_email(string $to,array $r): void {
 $boundary='mr_'.bin2hex(random_bytes(18));$body=records_email_mime($r,$boundary);
 $c=config();$host=(string)($c['smtp_host']??'');$port=(int)($c['smtp_port']??0);$from=email_value((string)($c['mail_from']??''));
 if(!preg_match('/^[a-zA-Z0-9.-]+$/',$host)||!in_array($port,[465,587],true)||empty($c['smtp_user'])||empty($c['smtp_password']))throw new RuntimeException('SMTP not configured');
 $to=email_value($to);$context=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$host,'allow_self_signed'=>false]]);
 $socket=@stream_socket_client(($port===465?'ssl':'tcp').'://'.$host.':'.$port,$errno,$error,10,STREAM_CLIENT_CONNECT,$context);
 if(!$socket)throw new RuntimeException('SMTP connection failed');
 stream_set_timeout($socket,12);
 try{
 smtp_reply($socket,[220]);smtp_command($socket,'EHLO myrecords.local',[250]);
 if($port===587){smtp_command($socket,'STARTTLS',[220]);if(!stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('TLS unavailable');smtp_command($socket,'EHLO myrecords.local',[250]);}
 smtp_command($socket,'AUTH LOGIN',[334]);smtp_command($socket,base64_encode($c['smtp_user']),[334]);smtp_command($socket,base64_encode($c['smtp_password']),[235]);
 smtp_command($socket,'MAIL FROM:<'.$from.'>',[250]);smtp_command($socket,'RCPT TO:<'.$to.'>',[250,251]);smtp_command($socket,'DATA',[354]);
 $headers=['From: RS8 HR <'.$from.'>','To: '.$to,'Subject: MyRecords - Employee records '.reference($r),'Date: '.date(DATE_RFC2822),'Message-ID: <'.bin2hex(random_bytes(16)).'@'.parse_url($c['base_url'],PHP_URL_HOST).'>','MIME-Version: 1.0','Content-Type: multipart/alternative; boundary="'.$boundary.'"'];
 $message=implode("\r\n",$headers)."\r\n\r\n".$body;
 $message=preg_replace('/(?m)^\./','..',$message);
 smtp_write($socket,$message."\r\n.\r\n");smtp_reply($socket,[250]);
 // Acceptance by SMTP is sufficient. QUIT failure does not invalidate acceptance.
 try{smtp_command($socket,'QUIT',[221]);}catch(Throwable $ignored){}
 }finally{fclose($socket);}
}
