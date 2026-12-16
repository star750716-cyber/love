<?php
declare(strict_types=1);
date_default_timezone_set('UTC');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
function abort_request(int $status, string $msg): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error'=>$msg],JSON_UNESCAPED_UNICODE); exit; }
$path=getenv('WELLNESS_CONFIG') ?: dirname($_SERVER['DOCUMENT_ROOT'] ?? __DIR__) . '/wellness-config.php';
if (!is_file($path)) abort_request(503,'尚未部署正式設定');
$c=require $path;
if (!is_array($c)||empty($c['enabled'])||!preg_match('/^[a-f0-9]{64}$/i',(string)($c['app_key']??''))||!str_starts_with((string)($c['origin']??''),'https://')) abort_request(503,'尚未啟用或設定不完整');
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') abort_request(403,'僅允許 HTTPS');
ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1');
session_name('wellness_sid'); session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
if (!isset($_SESSION['owner'])) $_SESSION['owner']=bin2hex(random_bytes(32));
if (!isset($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
function db(): PDO { global $c; static $pdo=null; if (!$pdo) { $pdo=new PDO($c['dsn'],$c['db_user'],$c['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); $pdo->exec("SET time_zone = '+00:00'"); } return $pdo; }
function run(string $sql,array $params=[]): PDOStatement { $q=db()->prepare($sql); $q->execute($params); return $q; }
function owner(): string { global $c; return hash_hmac('sha256',$_SESSION['owner'],$c['app_key']); }
function csrf(): string { return $_SESSION['csrf']; }
function require_post(): void { global $c; if ($_SERVER['REQUEST_METHOD']!=='POST') abort_request(405,'僅允許 POST'); if (!hash_equals($c['origin'],(string)($_SERVER['HTTP_ORIGIN']??''))) abort_request(403,'來源驗證失敗'); }
function require_csrf(string $token): void { if (!hash_equals(csrf(),$token)) abort_request(403,'驗證失敗，請重新載入'); }
function reply(array $data): never { header('Content-Type: application/json; charset=utf-8'); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); exit; }
function rate_limit(string $action,int $max,int $window=60): void { global $c; $key=hash_hmac('sha256',$action.'|'.($_SERVER['REMOTE_ADDR']??'unknown').'|'.intdiv(time(),$window),$c['app_key']); run('INSERT INTO rate_limits(bucket,hits,expires_at) VALUES(?,1,?) ON DUPLICATE KEY UPDATE hits=hits+1',[$key,gmdate('Y-m-d H:i:s',time()+$window*2)]); $n=run('SELECT hits FROM rate_limits WHERE bucket=?',[$key])->fetchColumn(); if ((int)$n>$max) abort_request(429,'操作過於頻繁'); }
function current_admin(): ?array { if (empty($_SESSION['admin_id']) || time()-(int)($_SESSION['admin_seen']??0)>1800) { unset($_SESSION['admin_id'],$_SESSION['admin_seen']); return null; } $a=run('SELECT id,username FROM admins WHERE id=? AND active=1',[(int)$_SESSION['admin_id']])->fetch(); if (!$a) return null; $_SESSION['admin_seen']=time(); return $a; }
function audit(int $id,string $action,string $target=''): void { run('INSERT INTO audit_logs(admin_id,action,target) VALUES(?,?,?)',[$id,$action,substr($target,0,255)]); }
function h(mixed $s): string { return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function tw(?string $s): string { if (!$s) return '—'; return (new DateTimeImmutable($s,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Taipei'))->format('Y-m-d H:i:s'); }
function bank(): array { global $c; if ($c['question_version']==='PENDING_APPROVAL'||$c['consent_version']==='PENDING_APPROVAL'||!is_file($c['question_bank'])) abort_request(503,'正式題庫及告知版本尚未核定'); $b=json_decode(file_get_contents($c['question_bank']),true,512,JSON_THROW_ON_ERROR); if (($b['version']??null)!==$c['question_version']||count($b['dimensions']??[])!==6||empty($b['questions'])) abort_request(503,'題庫設定錯誤'); return $b; }
function own_assessment(string $id,bool $lock=false): array { if (!preg_match('/^[a-f0-9]{32}$/D',$id)) abort_request(400,'檢測編號無效'); $a=run('SELECT * FROM assessments WHERE id=? AND owner_hash=?'.($lock?' FOR UPDATE':''),[$id,owner()])->fetch(); if (!$a) abort_request(404,'找不到此檢測'); return $a; }
function compute(array $b,array $submitted): array { $sum=[];$count=[];$entries=[];foreach($b['dimensions'] as $d){$sum[$d]=0;$count[$d]=0;} foreach($b['questions'] as $i=>$q){$id=$q['id'];if (!array_key_exists($id,$submitted)) abort_request(422,'尚有題目未填答');$v=$submitted[$id];$vals=is_array($v)?$v:[$v];if (count($vals)<1||count($vals)>count($q['options'])||(!($q['multiple']??false)&&count($vals)!==1)) abort_request(422,'選項數量不符');$selected=[];$seen=[];foreach($vals as $value){if (!is_string($value)&&!is_int($value)) abort_request(422,'選項無效');$key=(string)$value;if (isset($seen[$key])) abort_request(422,'選項重複');$seen[$key]=true;$found=null;foreach($q['options'] as $o){if ((string)$o['val']===$key){$found=$o;break;}}if(!$found)abort_request(422,'選項無效');$selected[]=$found['label'];if($q['scored']??false){$d=$q['dim'];if (!isset($sum[$d])||!isset($found['score'])||!is_numeric($found['score'])||$found['score']<0||$found['score']>100)abort_request(503,'計分設定錯誤');$sum[$d]+=$found['score'];$count[$d]++;}}$entries[]=['id'=>$id,'position'=>$i+1,'dim'=>$q['dim'],'text'=>$q['text'],'selected'=>$selected];}if(count($submitted)!==count($entries))abort_request(422,'題庫版本不符');$scores=[];$raw=[];foreach($sum as $d=>$v){if(!$count[$d])abort_request(503,'構面設定錯誤');$raw[]=$v/$count[$d];$scores[$d]=(int)round($v/$count[$d]);}return ['scores'=>$scores,'total'=>(int)round(array_sum($raw)/count($raw)),'entries'=>$entries];}
