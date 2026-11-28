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
function send_release_email(string $to,array $r): void {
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
 $link=$c['base_url'].route('release',['id'=>(int)$r['id']]);
 $body="Your employee records request ".reference($r)." has been verified and processed by HR.\r\n\r\nOpen your confidential records:\r\n".$link."\r\n\r\nSign in using your current HR-registered Google account. Do not share this message. Contact HR for assistance.\r\n\r\nHuman Resources Department\r\nRS8 Moto Corp";
 $headers=['From: RS8 HR <'.$from.'>','To: '.$to,'Subject: MyRecords - Request ready','Date: '.date(DATE_RFC2822),'Message-ID: <'.bin2hex(random_bytes(16)).'@'.parse_url($c['base_url'],PHP_URL_HOST).'>','MIME-Version: 1.0','Content-Type: text/plain; charset=UTF-8','Content-Transfer-Encoding: 8bit'];
 $message=implode("\r\n",$headers)."\r\n\r\n".$body;
 $message=preg_replace('/(?m)^\./','..',$message);
 smtp_write($socket,$message."\r\n.\r\n");smtp_reply($socket,[250]);
 // Acceptance by SMTP is sufficient. QUIT failure does not invalidate acceptance.
 try{smtp_command($socket,'QUIT',[221]);}catch(Throwable $ignored){}
 }finally{fclose($socket);}
}
