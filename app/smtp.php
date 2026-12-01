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
  $rows.='<tr><td style="padding:15px 12px;border-bottom:1px solid #e5e8ee;color:#253143;font-size:14px;line-height:1.45">'.h($label).'</td><td align="right" style="padding:15px 12px;border-bottom:1px solid #e5e8ee;color:#182234;font-weight:700;font-size:15px;line-height:1.45;white-space:normal">'.h($value).'</td></tr>';
 }
 $notice='Confidential: these records are intended only for the authorized employee. Please do not forward or share this email. Contact HR for corrections or assistance.';
 $plain.="\r\n".$notice."\r\n\r\nHuman Resources Department\r\nRS8 Moto Corp";
 // Table layout and inline CSS work without images, web fonts, scripts or remote requests.
 $html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"></head><body style="margin:0;padding:0;background:#f1f3f6;color:#182234;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5">
 <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#f1f3f6"><tr><td align="center" style="padding:24px 10px">
 <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:640px;background:#ffffff;border:1px solid #dce2eb;border-radius:16px;border-collapse:separate;overflow:hidden">
 <tr><td bgcolor="#1b202a" style="padding:23px 22px;background-color:#1b202a;background-image:linear-gradient(115deg,#1b202a 0%,#262631 70%,#831328 100%);border-bottom:5px solid #c8102e;border-radius:15px 15px 0 0;color:#ffffff"><table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr><td valign="middle" style="padding-right:15px;border-right:1px solid #757985"><img src="cid:rs8-myrecords-logo@myrecords.local" width="104" height="31" alt="RS8" style="display:block;border:0;color:#ffffff;font-size:20px;font-weight:bold"></td><td valign="middle" style="padding-left:14px;color:#ffffff"><strong style="font-size:22px;line-height:1.1;letter-spacing:-.5px">MyRecords</strong><br><span style="font-size:10px;letter-spacing:1.5px;color:#e0d9e0">PEOPLE OPERATIONS</span></td></tr></table><p style="margin:14px 0 0;font-size:11px;letter-spacing:.7px;color:#e4e0e6">RS8 MOTO CORP &middot; HUMAN RESOURCES</p></td></tr>
 <tr><td style="padding:24px 22px 8px"><span style="display:inline-block;background:#e7f3ec;border:1px solid #cee6d7;border-radius:6px;padding:5px 9px;color:#176244;font-size:11px;font-weight:700;letter-spacing:.7px">&#10003; HR VERIFIED</span><h1 style="font-size:26px;line-height:1.2;letter-spacing:-.55px;margin:13px 0 9px;color:#182234">Your employee records</h1><p style="font-size:14px;line-height:1.6;margin:0 0 18px;color:#596577">Your requested employee records have been verified and approved by HR.</p>
 <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="table-layout:fixed"><tr><td width="54%" valign="top" style="padding:0 5px 0 0"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#faf3f5;border:1px solid #eedbe1;border-radius:10px"><tr><td style="padding:13px 10px;overflow-wrap:anywhere"><span style="font-size:10px;font-weight:700;letter-spacing:.5px;color:#77505c">REQUEST REFERENCE</span><br><strong style="font-size:15px;color:#182234;line-height:1.5">'.h($ref).'</strong></td></tr></table></td><td width="46%" valign="top" style="padding:0 0 0 5px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f5f7fa;border:1px solid #e1e6ee;border-radius:10px"><tr><td style="padding:13px 10px"><span style="font-size:10px;font-weight:700;letter-spacing:.5px;color:#536174">REPORTING PERIOD</span><br><strong style="font-size:15px;color:#182234;line-height:1.5">'.h($period).'</strong></td></tr></table></td></tr></table>
 </td></tr><tr><td style="padding:18px 22px 24px"><h2 style="font-size:18px;margin:0 0 11px;letter-spacing:-.2px;color:#182234">Requested information</h2><table width="100%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid #dce2eb;border-collapse:separate;border-radius:9px;overflow:hidden;font-size:14px"><thead><tr bgcolor="#eef1f5"><th scope="col" width="61%" align="left" style="padding:11px 12px;color:#526174;font-size:10px;letter-spacing:.5px">RECORD</th><th scope="col" width="39%" align="right" style="padding:11px 12px;color:#526174;font-size:10px;letter-spacing:.5px">VERIFIED VALUE</th></tr></thead><tbody>'.$rows.'</tbody></table>
 <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:22px 0 18px;background:#fcf1f3;border:1px solid #f1d9e0;border-left:4px solid #bd1531;border-radius:7px"><tr><td style="padding:12px 13px"><strong style="font-size:13px;color:#9f102a">Confidential employee information</strong><p style="margin:5px 0 0;font-size:12px;line-height:1.6;color:#604853">'.h($notice).'</p></td></tr></table>
 <p style="margin:0;color:#526174;font-size:13px;line-height:1.6">Thank you,<br><strong style="color:#182234">Human Resources Department</strong><br>RS8 Moto Corp</p></td></tr>
 <tr><td bgcolor="#252c37" style="background:#252c37;border-radius:0 0 15px 15px;padding:16px 20px;color:#e2e6ed"><strong style="color:#ffffff;font-size:12px">RS8 MyRecords</strong><br><span style="font-size:10px;color:#d2d7df">Confidential automated email &middot; People Operations</span></td></tr></table></td></tr></table></body></html>';

 return ['plain'=>$plain,'html'=>$html];
}
// PNG rasterization of the existing RS8 brand mark, white/red for the dark email header.
function records_email_logo_b64(): string {return 'iVBORw0KGgoAAAANSUhEUgAAAPAAAABICAMAAAD/Eoi4AAAAwFBMVEUAAAD////sFx7////////////////////////////uFx3tFx7sFyDtFx7tGxztFyDtFx7tFh7sFx7tFSDrFSP/KCj/AADsFyDtFiDfICD/ADPtFiAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAACVXd94AAAAQHRSTlMA/v4MTdKPsW0sKNKTtRCqbY1IKhQGAVNuCAXCAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA7jDTwwAAA7tJREFUeNrtm+uWqyAMhVEURKvWeumcc97/PU8vdtpiEAPBNXbcP2dVyi7xIwkMY7t2bUjVTV3+otOoNvBXcz75i7or0ZVpEprkVcllhLypy7uKF8ULVZysk04mX/tUqimaSKpXtxnwCYQkZ1UZeyq3GfabYxQ9HXPPoS5+u8LXb3yw+FWefq/THEPFf6A89ldhMSx8DUf8R/mN434eOxGRYe+BFPtD4jeeX+CMyrD0HCVl7EjitwiLrIdh34COElbRLPAhLLJGw5xgFJoFjtvAyIoEyQJnbKDxW4dG1n0flv4LfKIxfA6NLEnyw13CpKYxXIVGVkLyZigYWWMiXT5U31UeboKy0MYZWelE9+x6EbLkmJo/a4VnFaG+xW8a5/KFT4vP6EcExB/cNgYji+MLLyCJ/md5pMRuwtxcByyOCRBZEu+3RfMHfOSIQlZqn5eAHuHge41Tg06K2cEbWZm94AetZf4RPeDrvAF4CUpceNrnCVrjKR4Fer8E4s+Fxc1BU/1U6Z1lyfcmjd6mubJ2GbKmgDduv3wmoqnTaDg8uVg3y1JG4DrUSfNvsL4wKcfaNSALn4kTGT4xLLK4xGb8/ukpJzOcMzSyhMtkUwrDZ/947pA7qsQHp6CoqBlNTJeVw47qtMAJiWHv2rDobe13AFnI4EwoKszbXtgT7EpHi2EJ8CfFT9Xb8PVXI+i+2+pCOMtyakcTQLoJn3TAWZbEBzTFNkzTfm8csiwEfySnaRNdhukLEsNnFLLu8bk470jf6j8lDVn0+0nktQMCcQDqzuYz6qoKeuQvClljgmdwLLQujUM/Yyaw0FUeuGk3boUhnEunitEIqi5bfFKcUxWG5mIpoTEMVZdA36IY0K2OwgFZswwSnMAv1BCr8DlEDzzy5YCseceSwLFYiKy2epUOrRZq6HYuyGLzJ/kShtWttzxtkkwvr0i5EFnhD5QUW+SYXAZkkZf+wtpFVqv4NSCL/JbDki7yKo4NyCKvlBadi6zg2IQsB3khi+jO1bLqgwZZBz9kreT42nFgaxwJi6UHSoEdJ4YDlnUKQ/ijMjCiWUfht+z9kRXe8Zi4EbzD9cAIkDVfSpD5JdiGm4GRICus4+9SxLd9VxyxFan1DJw8zUzT18qraiY3WArtJsvjeHQ8MB1PUJvjRZW1XuEOZ+CZNLdtpHatXbv1rl2KV4qiyESJ4vbJpoRC1gfI4drOtuVwbWfbC4xH1ra1I2tH1o6sTWtH1i9DlvxwvzuyPj2ifxuyXv+fYteures/ti5OO8w54mAAAAAASUVORK5CYII=';}
function records_email_mime(array $r,string $boundary): string {
 $parts=records_email_content($r);
 $related=$boundary.'_related';
 // Plain text remains a full alternative. HTML and its inline PNG form a related alternative.
 $body='--'.$boundary."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($parts['plain']),76,"\r\n");
 $body.='--'.$boundary."\r\nContent-Type: multipart/related; type=\"text/html\"; boundary=\"".$related."\"\r\n\r\n";
 $body.='--'.$related."\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($parts['html']),76,"\r\n");
 $body.='--'.$related."\r\nContent-Type: image/png; name=\"rs8-logo.png\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <rs8-myrecords-logo@myrecords.local>\r\nContent-Disposition: inline; filename=\"rs8-logo.png\"\r\n\r\n".chunk_split(records_email_logo_b64(),76,"\r\n");
 return $body.'--'.$related."--\r\n".'--'.$boundary."--\r\n";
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
