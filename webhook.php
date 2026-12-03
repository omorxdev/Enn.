<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/bootstrap.php';
$secret=envv('WEBHOOK_SECRET');if($secret!=='' && !hash_equals($secret,$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'')){http_response_code(403);exit('Forbidden');}
$update=json_decode(file_get_contents('php://input'),true);if(!is_array($update)){http_response_code(400);exit('Bad request');}
try {
 $m=$update['message']??$update['edited_message']??null;if(!$m||empty($m['from']['id'])){http_response_code(200);exit('OK');}
 $uid=(int)$m['from']['id'];$chat=(int)$m['chat']['id'];upsertUser($m['from']);
 $q=db()->prepare('SELECT is_banned FROM users WHERE telegram_id=?');$q->execute([$uid]);if((int)$q->fetchColumn()===1){sendText($chat,'আপনার বট ব্যবহারের অনুমতি সাময়িকভাবে বন্ধ।');exit('OK');}
 $text=trim((string)($m['text']??''));
 if($text==='/start'||$text==='/help'){
  sendText($chat,"<b>স্বাগতম — OMOR EIIN BOT</b>\n\nEIIN নম্বর পাঠান, প্রতিষ্ঠানের প্রধান শিক্ষক ও শিক্ষক-কর্মচারীদের প্রাপ্ত তথ্য খুঁজে দেব।\n\n<b>Commands</b>\n/search 104532 — EIIN খুঁজুন\n/history — আপনার সার্চ ইতিহাস\n/export 104532 — JSON ফাইল\n/help — সাহায্য",['keyboard'=>[['🔎 EIIN Search','🕘 Search History'],['📦 JSON Export','ℹ️ Help']],'resize_keyboard'=>true]);exit('OK');
 }
 if($text==='ℹ️ Help'){$text='/help';}
 if($text==='🕘 Search History'){$text='/history';}
 if($text==='🔎 EIIN Search'){sendText($chat,'যে প্রতিষ্ঠানের তথ্য খুঁজতে চান তার EIIN নম্বর পাঠান।');exit('OK');}
 if($text==='📦 JSON Export'){sendText($chat,'JSON পেতে লিখুন: <code>/export EIIN</code>');exit('OK');}
 if(str_starts_with($text,'/history')){
  $s=db()->prepare('SELECT eiin,status,result_count,created_at FROM searches WHERE telegram_id=? ORDER BY id DESC LIMIT 15');$s->execute([$uid]);$rows=$s->fetchAll();$out="<b>আপনার সাম্প্রতিক সার্চ</b>\n";foreach($rows as $r)$out.='• <code>'.h($r['eiin']).'</code> — '.h($r['status']).' — '.(int)$r['result_count'].' জন — '.h($r['created_at'])."\n";sendText($chat,$rows?$out:'এখনো কোনো সার্চ নেই।');exit('OK');
 }
 if(str_starts_with($text,'/admin')){if(!isAdmin($uid)){sendText($chat,'এই কমান্ড শুধু অ্যাডমিনের জন্য।');exit('OK');}$s=db()->query('SELECT COUNT(*) users FROM users')->fetch();$n=db()->query('SELECT COUNT(*) searches FROM searches')->fetch();sendText($chat,'<b>Admin overview</b>\nUsers: '.(int)$s['users'].'\nSearches: '.(int)$n['searches']."\n\n/adminhelp দেখুন।");exit('OK');}
 if(str_starts_with($text,'/adminhelp')){if(!isAdmin($uid)){sendText($chat,'অনুমতি নেই।');exit('OK');}sendText($chat,"<b>Admin commands</b>\n/admin — পরিসংখ্যান\n/users — ইউজার তালিকা\n/ban USER_ID — ব্লক\n/unban USER_ID — আনব্লক\n/promote USER_ID — অ্যাডমিন\n/demote USER_ID — অ্যাডমিন সরান");exit('OK');}
 if(preg_match('/^\/(users|ban|unban|promote|demote)(?:\s+(\d+))?/',$text,$mm)){
  if(!isAdmin($uid)){sendText($chat,'অনুমতি নেই।');exit('OK');}$cmd=$mm[1];$target=(int)($mm[2]??0);
  if($cmd==='users'){$rows=db()->query('SELECT telegram_id,username,first_name,is_banned FROM users ORDER BY created_at DESC LIMIT 30')->fetchAll();$o='<b>সাম্প্রতিক ইউজার</b>'."\n";foreach($rows as $r)$o.=(int)$r['telegram_id'].' '.h($r['first_name']??'').' '.($r['username']?'@'.h($r['username']):'').' '.((int)$r['is_banned']?'[BANNED]':'')."\n";sendText($chat,$o);exit('OK');}
  if(!$target){sendText($chat,'ব্যবহার: /'.$cmd.' USER_ID');exit('OK');}
  if(in_array($cmd,['ban','unban'],true)){$s=db()->prepare('UPDATE users SET is_banned=? WHERE telegram_id=?');$s->execute([$cmd==='ban'?1:0,$target]);}
  else {$s=db()->prepare('UPDATE users SET is_admin=? WHERE telegram_id=?');$s->execute([$cmd==='promote'?1:0,$target]);}
  sendText($chat,'সম্পন্ন। পরিবর্তিত রেকর্ড: '.$s->rowCount());exit('OK');
 }
 $export=preg_match('/^\/export\s+(\d{4,10})$/',$text,$em);$search=preg_match('/^\/search\s+(\d{4,10})$/',$text,$sm);
 if($export||$search){$eiin=$export?$em[1]:$sm[1];}elseif(preg_match('/^\d{4,10}$/',$text)){$eiin=$text;}else{sendText($chat,'সঠিক EIIN নম্বর পাঠান অথবা /search 104532 লিখুন।');exit('OK');}
 try{$payload=fetchEiin($eiin);$rows=employeeRows($payload);recordSearch($uid,$eiin,'success',count($rows));if($export){exportJson($chat,$payload);exit('OK');}
  $heads=headRows($payload);$msg='<b>EIIN: '.h($eiin)."</b>\nপ্রধান/সহকারী প্রধানের রেকর্ড: ".count($heads).'\nশিক্ষক-কর্মচারীর রেকর্ড: '.count($rows)."\n\n";
  foreach(array_slice($heads,0,5) as $i=>$r){$f=flattenFields($r);if($f!=='')$msg.='<b>প্রধান তথ্য '.($i+1)."</b>\n".h(mb_substr($f,0,850))."\n\n";}
  foreach(array_slice($rows,0,8) as $i=>$r){$f=flattenFields($r);if($f!=='')$msg.='<b>কর্মী '.($i+1)."</b>\n".h(mb_substr($f,0,650))."\n\n";}
  $msg.='পূর্ণ তালিকা/JSON: <code>/export '.h($eiin).'</code>';
  sendText($chat,mb_substr($msg,0,3900));
  $sent=0;foreach(array_merge($heads,$rows) as $r){if($sent>=3)break;$img=$r['image']??'';if(is_string($img)&&filter_var($img,FILTER_VALIDATE_URL)&&str_starts_with($img,'https://')){try{tg('sendPhoto',['chat_id'=>$chat,'photo'=>$img,'caption'=>mb_substr((string)($r['name']??$r['employeeName']??'প্রোফাইল ছবি'),0,900)]);$sent++;}catch(Throwable $e){error_log($e->getMessage());}}}
 }catch(Throwable $e){recordSearch($uid,$eiin,'failed',0);sendText($chat,'তথ্য আনা যায়নি: '.h($e->getMessage()));error_log((string)$e);}
} catch(Throwable $e){error_log((string)$e);http_response_code(200);}
http_response_code(200);echo 'OK';
