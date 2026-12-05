<?php
function master_data(?array $user=null): array {
    $units=[];foreach(db()->query('SELECT id,name FROM gjs_live_units ORDER BY id') as $row)$units[(int)$row['id']]=$row['name'];
    $q=db()->prepare('SELECT id,name,unit_id,position FROM gjs_live_personnel'.($user && $user['role']==='member'?' WHERE id=?':'').' ORDER BY name');$q->execute($user && $user['role']==='member'?[$user['personnel_id']]:[]);
    $members=[];foreach($q as $m)$members[]=[$m['id'],$m['name'],(int)$m['unit_id'],$m['position']];return ['members'=>$members,'units'=>(object)$units];
}
function state_data(): array {
    $d=['sessions'=>[],'att'=>[],'faces'=>[],'forms'=>[],'qs'=>[],'cfg'=>[],'photos'=>[],'runs'=>[]];
    foreach(['sessions'=>'gjs_live_training_sessions','att'=>'gjs_live_attendance','forms'=>'gjs_live_questionnaire_answers'] as $c=>$table)foreach(db()->query('SELECT id,payload FROM '.$table) as $r)$d[$c][$r['id']]=json_decode($r['payload'],true);
    foreach(db()->query('SELECT category,id,payload FROM gjs_live_photos') as $r)$d[$r['category']][$r['id']]=json_decode($r['payload'],true);
    foreach(db()->query('SELECT collection,id,payload FROM gjs_live_settings') as $r)if(isset($d[$r['collection']]))$d[$r['collection']][$r['id']]=json_decode($r['payload'],true);
    return $d;
}
function record_get(string $c,string $id): ?array {
    $map=['sessions'=>'gjs_live_training_sessions','att'=>'gjs_live_attendance','forms'=>'gjs_live_questionnaire_answers'];
    if(isset($map[$c])){$sql='SELECT payload FROM '.$map[$c].' WHERE id=?';$args=[$id];}
    elseif(in_array($c,['faces','photos'],true)){$sql='SELECT payload FROM gjs_live_photos WHERE category=? AND id=?';$args=[$c,$id];}
    else{$sql='SELECT payload FROM gjs_live_settings WHERE collection=? AND id=?';$args=[$c,$id];}
    $q=db()->prepare($sql);$q->execute($args);$v=$q->fetchColumn();return $v?json_decode($v,true):null;
}
function participants(array $s): array {
    $q=db()->query('SELECT id,name,unit_id,position FROM gjs_live_personnel');$ut=record_get('cfg','utim')??[];$out=[];
    foreach($q as $m){$unit=$m['unit_id'];if(isset($s['unit']) && $s['unit']!=='' && $s['unit']!==null){if((string)$unit!==(string)$s['unit'])continue;}elseif(!empty($s['tim']) && $ut){if((string)($ut[$unit]??'')!==(string)$s['tim'])continue;}$out[]=$m['id'];}return array_values(array_unique(array_merge($out,$s['extraParticipants']??[])));
}
function save_photo(string $category,string $id,array $v,array &$created): array {
    if(empty($v['img']))throw new RuntimeException('Foto kosong.');
    if(strpos($v['img'],'data:')!==0){$old=record_get($category,$id);if($old && ($old['img']??'')===$v['img'])return $v;throw new RuntimeException('Unggah foto menggunakan data gambar.');}
    if(!preg_match('#^data:(image/(?:jpeg|png|webp));base64,(.+)$#s',$v['img'],$m))throw new RuntimeException('Format foto tidak didukung.');
    $bytes=base64_decode($m[2],true);if($bytes===false || strlen($bytes)>cfg()['max_photo_bytes'])throw new RuntimeException('Foto terlalu besar atau tidak valid.');
    $info=@getimagesizefromstring($bytes);if(!$info || !in_array($info['mime'],['image/jpeg','image/png','image/webp'],true))throw new RuntimeException('Berkas bukan foto yang valid.');
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$info['mime']];$file=bin2hex(random_bytes(16)).'.'.$ext;$path=ROOT_DIR.'/storage/photos/'.$file;
    if(file_put_contents($path,$bytes,LOCK_EX)===false)throw new RuntimeException('Folder storage/photos belum dapat ditulis.');$created[]=$path;
    $v['img']=url('api/index.php?action=photo&file='.rawurlencode($file));
    $q=db()->prepare('INSERT INTO gjs_live_photos(category,id,file_key,mime,payload) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE file_key=VALUES(file_key),mime=VALUES(mime),payload=VALUES(payload)');$q->execute([$category,$id,$file,$info['mime'],payload($v)]);return $v;
}
function save_record(string $c,string $id,array $v,array $user,array &$created): array {
    if(strlen($id)>190 || $id==='')throw new RuntimeException('ID catatan tidak valid.');
    if($c==='sessions'){
        if(empty($v['tgl']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$v['tgl']) || empty($v['materi']) || !preg_match('/^\d{2}:\d{2}$/',$v['jam']??''))throw new RuntimeException('Isi tanggal, materi, dan jam sesi.');
        $unit=isset($v['unit']) && $v['unit']!=='' && $v['unit']!==null?(int)$v['unit']:null;
        $q=db()->prepare('INSERT INTO gjs_live_training_sessions(id,training_date,training_time,material,unit_id,payload) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE training_date=VALUES(training_date),training_time=VALUES(training_time),material=VALUES(material),unit_id=VALUES(unit_id),payload=VALUES(payload)');$q->execute([$id,$v['tgl'],$v['jam'],$v['materi'],$unit,payload($v)]);
    }elseif($c==='att'){
        $session=record_get('sessions',$v['sid']??'');if(!$session||in_array($session['status']??'scheduled',['cancelled','postponed'],true))throw new RuntimeException('Absensi sesi dibatalkan/ditunda tidak dapat diubah.');
        if(!in_array($v['s']??'', ['H','I','S','D','A'],true))throw new RuntimeException('Status absensi tidak valid.');
        $q=db()->prepare('INSERT INTO gjs_live_attendance(id,session_id,personnel_id,status,recorded_at,recorded_by,payload) VALUES(?,?,?,?,NOW(),?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),recorded_at=NOW(),recorded_by=VALUES(recorded_by),payload=VALUES(payload)');$q->execute([$id,$v['sid'],$v['mid'],$v['s'],$user['id'],payload($v)]);
    }elseif($c==='forms'){
        $q=db()->prepare('INSERT INTO gjs_live_questionnaire_answers(id,session_id,personnel_id,payload) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)');$q->execute([$id,$v['sid'],$v['mid'],payload($v)]);
    }elseif(in_array($c,['photos','faces'],true))return save_photo($c,$id,$v,$created);
    elseif(in_array($c,['cfg','qs','runs'],true)){if($c==='runs'){$session=record_get('sessions',$id);if(!$session||in_array($session['status']??'scheduled',['cancelled','postponed'],true))throw new RuntimeException('Kegiatan sesi dibatalkan/ditunda tidak dapat dimulai.');}$q=db()->prepare('INSERT INTO gjs_live_settings(collection,id,payload) VALUES(?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)');$q->execute([$c,$id,payload($v)]);}
    else throw new RuntimeException('Jenis data tidak valid.');return $v;
}
function delete_record(string $c,string $id): void {
    $map=['sessions'=>'gjs_live_training_sessions','att'=>'gjs_live_attendance','forms'=>'gjs_live_questionnaire_answers'];
    if(isset($map[$c])){$q=db()->prepare('DELETE FROM '.$map[$c].' WHERE id=?');$q->execute([$id]);if($c==='sessions'){$q=db()->prepare("DELETE FROM gjs_live_settings WHERE collection='runs' AND id=?");$q->execute([$id]);}}
    elseif(in_array($c,['photos','faces'],true)){$q=db()->prepare('DELETE FROM gjs_live_photos WHERE category=? AND id=?');$q->execute([$c,$id]);}
    elseif(in_array($c,['cfg','qs','runs'],true)){if($c==='runs'){$session=record_get('sessions',$id);if(!$session||in_array($session['status']??'scheduled',['cancelled','postponed'],true))throw new RuntimeException('Kegiatan sesi dibatalkan/ditunda tidak dapat dimulai.');}$q=db()->prepare('DELETE FROM gjs_live_settings WHERE collection=? AND id=?');$q->execute([$c,$id]);}
    else throw new RuntimeException('Jenis data tidak valid.');
}
