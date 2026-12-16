<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
try {
 if ($_SERVER['REQUEST_METHOD']==='GET' && ($_GET['action']??'')==='session') { reply(['csrf'=>csrf()]); }
 require_post(); require_csrf((string)($_SERVER['HTTP_X_CSRF_TOKEN']??''));
 if ((int)($_SERVER['CONTENT_LENGTH']??0)>100000) abort_request(413,'資料過大');
 $p=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
 if(!is_array($p))abort_request(400,'格式錯誤');
 $act=(string)($p['action']??''); if(!in_array($act,['view','start','complete','pair-create','pair-join','pair-status'],true))abort_request(404,'功能不存在');rate_limit('api-'.$act,60);
 $source=in_array($p['source']??'', $c['sources'],true)?$p['source']:'direct';
 if($act==='view'){if(($p['analyticsConsent']??false)!==true)abort_request(403,'尚未同意統計');run('INSERT INTO visits(source) VALUES(?)',[$source]);reply(['ok'=>true]);}
 if($act==='start'){
  if(($p['analyticsConsent']??false)!==true)abort_request(403,'尚未同意統計');
  bank();$id=bin2hex(random_bytes(16));$consent=($p['saveConsent']??false)===true;
  run('INSERT INTO assessments(id,owner_hash,source,version,consent,consent_version) VALUES(?,?,?,?,?,?)',[$id,owner(),$source,$c['question_version'],(int)$consent,$c['consent_version']]);reply(['id'=>$id]);
 }
 if($act==='complete'){
  $id=(string)($p['id']??'');$b=bank();$stage=$p['lifeStage']??'';
  db()->beginTransaction();$a=own_assessment($id,true);
  if($a['version']!==$b['version'])abort_request(409,'題庫已更新，請重新檢測');
  if($a['completed_at']){db()->commit();reply(['ok'=>true,'saved'=>(bool)$a['consent'],'scores'=>$a['scores_json']?json_decode($a['scores_json'],true):null,'total'=>$a['total']===null?null:(int)$a['total']]);}
  if(!$a['consent']){run('UPDATE assessments SET completed_at=UTC_TIMESTAMP() WHERE id=?',[$id]);db()->commit();reply(['ok'=>true,'saved'=>false]);}
  if(!is_string($stage)||!in_array($stage,$c['life_stages'],true)||!is_array($p['answers']??null))abort_request(422,'資料不符');
  $d=compute($b,$p['answers']);
  if(!$a['completed_at']){
   if($a['consent']){
    foreach($d['entries'] as $e)run('INSERT INTO answers(assessment_id,question_id,position,dimension,question_text,selected_json) VALUES(?,?,?,?,?,?)',[$id,$e['id'],$e['position'],$e['dim'],$e['text'],json_encode($e['selected'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    run('UPDATE assessments SET completed_at=UTC_TIMESTAMP(),life_stage=?,total=?,scores_json=? WHERE id=?',[$stage,$d['total'],json_encode($d['scores'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$id]);
   }else{run('UPDATE assessments SET completed_at=UTC_TIMESTAMP() WHERE id=?',[$id]);}
  }
  db()->commit();reply(['ok'=>true,'saved'=>(bool)$a['consent'],'scores'=>$d['scores'],'total'=>$d['total']]);
 }
 if(in_array($act,['pair-create','pair-join','pair-status'],true)){
  $id=(string)($p['id']??'');$a=own_assessment($id);
  if(!$a['completed_at']||!$a['consent']||!$a['scores_json'])abort_request(403,'需先完成並同意儲存檢測資料');
  if($act!=='pair-status'&&($p['pairConsent']??false)!==true)abort_request(403,'尚未同意分享構面分數');
  if($act==='pair-create'){
   $existing=run('SELECT code,expires_at FROM pairings WHERE creator_id=?',[$id])->fetch();
   if($existing && strtotime($existing['expires_at'])>time())reply(['code'=>$existing['code'],'expiresAt'=>tw($existing['expires_at'])]);
   if($existing)run('DELETE FROM pairings WHERE creator_id=? AND expires_at<=UTC_TIMESTAMP()',[$id]);
   $chars='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
   for($i=0;$i<5;$i++){ $code='';for($j=0;$j<8;$j++)$code.=$chars[random_int(0,strlen($chars)-1)];try{run('INSERT INTO pairings(code,creator_id,expires_at) VALUES(?,?,?)',[$code,$id,gmdate('Y-m-d H:i:s',time()+86400*(int)$c['pairing_days'])]);reply(['code'=>$code]);}catch(PDOException $e){if($e->getCode()!=='23000')throw $e;}}
   abort_request(503,'暫時無法建立配對');
  }
  $code=strtoupper(trim((string)($p['code']??'')));if(!preg_match('/^[A-HJ-NP-Z2-9]{8}$/D',$code))abort_request(400,'配對碼格式錯誤');
  if($act==='pair-join'){
   rate_limit('pair-attempt',10,300);db()->beginTransaction();$pair=run('SELECT * FROM pairings WHERE code=? AND expires_at>UTC_TIMESTAMP() FOR UPDATE',[$code])->fetch();
   if(!$pair||$pair['creator_id']===$id||($pair['joiner_id']&&$pair['joiner_id']!==$id))abort_request(404,'配對碼無法使用');
   $creator=run('SELECT version,owner_hash FROM assessments WHERE id=?',[$pair['creator_id']])->fetch();
   if(!$creator||$creator['version']!==$a['version']||$creator['owner_hash']===$a['owner_hash'])abort_request(409,'無法配對相同使用者或不同題庫版本');
   run('UPDATE pairings SET joiner_id=? WHERE code=?',[$id,$code]);db()->commit();
  }
  $pair=run('SELECT creator_id,joiner_id FROM pairings WHERE code=? AND expires_at>UTC_TIMESTAMP() AND (creator_id=? OR joiner_id=?)',[$code,$id,$id])->fetch();
  if(!$pair)abort_request(404,'配對不存在');$other=$pair['creator_id']===$id?$pair['joiner_id']:$pair['creator_id'];if(!$other)reply(['paired'=>false]);
  $pScore=run('SELECT scores_json FROM assessments WHERE id=? AND consent=1',[$other])->fetchColumn();if(!$pScore)abort_request(404,'配對資料已失效');
  $partner=json_decode($pScore,true,512,JSON_THROW_ON_ERROR);$mine=json_decode($a['scores_json'],true,512,JSON_THROW_ON_ERROR);$diff=0;foreach($mine as $k=>$v)$diff+=abs($v-($partner[$k]??0));
  reply(['paired'=>true,'partnerScores'=>$partner,'compatibility'=>max(0,(int)round(100-$diff/count($mine)))]);
 }
 abort_request(404,'功能不存在');
} catch(Throwable $e){try{if(db()->inTransaction())db()->rollBack();}catch(Throwable $ignored){}error_log('wellness API: '.get_class($e));abort_request(500,'暫時無法處理，請稍後重試');}
