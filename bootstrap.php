<?php
declare(strict_types=1);

function envv(string $key, string $default=''): string { $v=getenv($key); return $v===false?$default:$v; }
function db(): PDO {
 static $pdo=null; if($pdo) return $pdo;
 $dir=dirname(__DIR__).'/storage'; if(!is_dir($dir)) mkdir($dir,0750,true);
 $pdo=new PDO('sqlite:'.$dir.'/bot.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $pdo->exec('PRAGMA journal_mode=WAL');
 $pdo->exec("CREATE TABLE IF NOT EXISTS users (telegram_id INTEGER PRIMARY KEY, username TEXT, first_name TEXT, last_name TEXT, is_admin INTEGER DEFAULT 0, is_banned INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, last_seen TEXT DEFAULT CURRENT_TIMESTAMP)");
 $pdo->exec("CREATE TABLE IF NOT EXISTS searches (id INTEGER PRIMARY KEY AUTOINCREMENT, telegram_id INTEGER NOT NULL, eiin TEXT NOT NULL, status TEXT NOT NULL, result_count INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
 $pdo->exec("CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT)");
 $admins=array_filter(array_map('trim',explode(',',envv('ADMIN_IDS'))));
 $s=$pdo->prepare('INSERT INTO users(telegram_id,is_admin) VALUES(?,1) ON CONFLICT(telegram_id) DO UPDATE SET is_admin=1');
 foreach($admins as $id) if(ctype_digit($id)) $s->execute([(int)$id]);
 return $pdo;
}
function h(string $s): string { return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function tg(string $method,array $data=[]): array {
 $token=envv('BOT_TOKEN'); if(!$token) throw new RuntimeException('BOT_TOKEN is not configured');
 $ch=curl_init('https://api.telegram.org/bot'.$token.'/'.$method);
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$data,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>35]);
 $raw=curl_exec($ch); $err=curl_error($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
 if($raw===false) throw new RuntimeException('Telegram request failed: '.$err);
 $j=json_decode($raw,true); if($code>=400||!is_array($j)||empty($j['ok'])) throw new RuntimeException('Telegram API error: '.$raw);
 return $j['result']??[];
}
function sendText(int $chat,string $text,?array $keyboard=null): void {
 $d=['chat_id'=>$chat,'text'=>$text,'parse_mode'=>'HTML','disable_web_page_preview'=>true]; if($keyboard)$d['reply_markup']=json_encode($keyboard,JSON_UNESCAPED_UNICODE); tg('sendMessage',$d);
}
function isAdmin(int $id): bool { $s=db()->prepare('SELECT is_admin FROM users WHERE telegram_id=?');$s->execute([$id]);return (int)$s->fetchColumn()===1; }
function upsertUser(array $from): void {
 $s=db()->prepare('INSERT INTO users(telegram_id,username,first_name,last_name) VALUES(?,?,?,?) ON CONFLICT(telegram_id) DO UPDATE SET username=excluded.username,first_name=excluded.first_name,last_name=excluded.last_name,last_seen=CURRENT_TIMESTAMP');
 $s->execute([(int)$from['id'],$from['username']??null,$from['first_name']??null,$from['last_name']??null]);
}
function apiRequest(string $url,string $method='GET',?array $body=null): array {
 $ch=curl_init($url); $headers=['Accept: application/json','User-Agent: OmorEIINBot/1.0'];
 $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>12,CURLOPT_TIMEOUT=>30,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>$headers];
 if($method==='PUT'){$headers[]='Content-Type: application/json';$opts[CURLOPT_HTTPHEADER]=$headers;$opts[CURLOPT_CUSTOMREQUEST]='PUT';$opts[CURLOPT_POSTFIELDS]=json_encode($body,JSON_UNESCAPED_UNICODE);}
 curl_setopt_array($ch,$opts);$raw=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 if($raw===false) throw new RuntimeException('EMIS API connection error: '.$err);
 if($code<200||$code>=300) throw new RuntimeException('EMIS API HTTP status: '.$code);
 $data=json_decode($raw,true);if(!is_array($data))throw new RuntimeException('EMIS API returned invalid JSON');return $data;
}
function fetchEiin(string $eiin): array {
 if(!preg_match('/^\d{4,10}$/',$eiin))throw new InvalidArgumentException('EIIN অবশ্যই ৪–১০ সংখ্যার হতে হবে।');
 $base='https://apps.emis.gov.bd:9701/api/public/hrm/emp-info/';
 $head=apiRequest($base.'get-head-by-institute-id/0/'.rawurlencode($eiin).'/0');
 $list=apiRequest($base.'get-pageable-emp-list-by-institute','PUT',['listIntParam1'=>[],'page'=>0,'size'=>1000,'searchValue'=>'','intParam1'=>null,'intParam2'=>1,'stringParam1'=>$eiin]);
 $fix=function(&$items){if(!is_array($items))return;foreach($items as &$it){if(!empty($it['image'])&&is_string($it['image'])){$parts=explode('/',$it['image']);$file=basename((string)end($parts));$id=$it['id']??$it['empRefId']??null;if($id&&$file!=='')$it['image']='https://apps.emis.gov.bd:9701/api/public/hrm/file/view/'.rawurlencode((string)$id).'/'.rawurlencode($file).'/10';} }unset($it);};
 if(isset($head['data']))$fix($head['data']);if(isset($list['data']['content']))$fix($list['data']['content']);
 return ['status'=>true,'eiin'=>$eiin,'headInfo'=>$head,'employeeList'=>$list,'Developer'=>'Omor EIIN Bot'];
}
function flattenFields(array $row): string {
 $parts=[];foreach($row as $k=>$v){if(is_scalar($v)&&$v!==''&&$v!==null)$parts[]=(string)$k.': '.(string)$v;}
 return implode("\n",$parts);
}
function employeeRows(array $payload): array { $c=$payload['employeeList']['data']['content']??[];return is_array($c)?$c:[]; }
function headRows(array $payload): array { $d=$payload['headInfo']['data']??[];return is_array($d)?$d:[]; }
function recordSearch(int $uid,string $eiin,string $status,int $count=0): void {$s=db()->prepare('INSERT INTO searches(telegram_id,eiin,status,result_count) VALUES(?,?,?,?)');$s->execute([$uid,$eiin,$status,$count]);}
function exportJson(int $chat,array $payload): void {
 $dir=dirname(__DIR__).'/storage/exports';if(!is_dir($dir))mkdir($dir,0750,true);$file=$dir.'/eiin_'.$payload['eiin'].'_'.date('Ymd_His').'.json';
 file_put_contents($file,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT),LOCK_EX);
 tg('sendDocument',['chat_id'=>$chat,'document'=>new CURLFile($file,'application/json',basename($file)),'caption'=>'EIIN '.$payload['eiin'].' — JSON export']);@unlink($file);
}
