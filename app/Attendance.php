<?php
function record_attendance(string $sid,string $mid,array $answers,?string $image,array $actor): array {
    $s=record_get('sessions',$sid);$person=lookup_personnel($mid);
    if(!$s||!$person||!in_array($mid,participants($s),true))throw new RuntimeException('Anggota tidak termasuk peserta sesi ini.');
    if(in_array($s['status']??'scheduled',['cancelled','postponed'],true))throw new RuntimeException('Training dibatalkan atau ditunda. Absensi ditutup.');
    if($s['tgl']>date('Y-m-d'))throw new RuntimeException('Sesi belum berlangsung.');
    if(count($answers)>100)throw new RuntimeException('Jawaban terlalu banyak.');foreach($answers as $answer)if(!is_string($answer)||strlen($answer)>4000)throw new RuntimeException('Jawaban tidak valid atau terlalu panjang.');
    $id=key_id($sid,$mid);$t=date(DATE_ATOM);$created=[];$ownsTransaction=!db()->inTransaction();if($ownsTransaction)db()->beginTransaction();
    try {
        $q=db()->prepare('SELECT status FROM gjs_live_attendance WHERE session_id=? AND personnel_id=? FOR UPDATE');$q->execute([$sid,$mid]);$status=$q->fetchColumn();
        if($status==='H'){if($ownsTransaction)db()->rollBack();return ['ok'=>true,'already'=>true];}
        if($status){$q=db()->prepare('DELETE FROM gjs_live_attendance WHERE session_id=? AND personnel_id=?');$q->execute([$sid,$mid]);}
        $att=['sid'=>$sid,'mid'=>$mid,'s'=>'H','t'=>$t,'via'=>$actor['via']??'anggota-mysql','unit'=>(int)$person['unit_id']];
        $q=db()->prepare("INSERT INTO gjs_live_attendance(id,session_id,personnel_id,status,recorded_at,recorded_by,payload) VALUES(?,?,?,'H',NOW(),?,?)");$q->execute([$id,$sid,$mid,$actor['id']??null,payload($att)]);
        save_record('forms',$id,['sid'=>$sid,'mid'=>$mid,'unit'=>(int)$person['unit_id'],'a'=>$answers,'t'=>$t],$actor,$created);
        if($image)save_record('photos',key_id($sid.'-kegiatan',$mid),['sid'=>$sid,'mid'=>$mid,'unit'=>(int)$person['unit_id'],'kind'=>'kegiatan','img'=>$image,'t'=>$t],$actor,$created);
        if($ownsTransaction)db()->commit();return ['ok'=>true,'already'=>false,'time'=>$t];
    }catch(Throwable $e){if($ownsTransaction&&db()->inTransaction())db()->rollBack();foreach($created as $file)if(is_file($file))@unlink($file);throw $e;}
}
function session_public_token(string $sid): string {
    if(!record_get('sessions',$sid))throw new RuntimeException('Sesi tidak ditemukan.');
    $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='qr_links' AND id=?");$q->execute([$sid]);$old=json_decode($q->fetchColumn()?:'{}',true);if(!empty($old['token']))return $old['token'];
    $token=bin2hex(random_bytes(32));db()->beginTransaction();
    try {$q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('qr_links',?,?) ON DUPLICATE KEY UPDATE payload=payload");$q->execute([$sid,payload(['token'=>$token])]);$q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='qr_links' AND id=? FOR UPDATE");$q->execute([$sid]);$saved=json_decode($q->fetchColumn(),true);$token=$saved['token'];$q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('qr_access',?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)");$q->execute([hash('sha256',$token),payload(['sid'=>$sid])]);db()->commit();return $token;}
    catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function public_session(string $token): ?array {
    if(!preg_match('/^[a-f0-9]{64}$/',$token))return null;
    $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='qr_access' AND id=?");$q->execute([hash('sha256',$token)]);$access=json_decode($q->fetchColumn()?:'{}',true);$sid=$access['sid']??'';
    $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='qr_links' AND id=?");$q->execute([$sid]);$link=json_decode($q->fetchColumn()?:'{}',true);
    if(!isset($link['token'])||!hash_equals($link['token'],$token))return null;
    $s=record_get('sessions',$sid);return $s?['id'=>$sid,'data'=>$s]:null;
}

function record_manual_attendance(string $sid,string $name,string $unitName,string $empId,array $answers,?string $image,array $actor): array {
    $name=trim(preg_replace('/\s+/u',' ',$name));$unitName=trim($unitName);$empId=trim($empId);$session=record_get('sessions',$sid);
    if(!$session||in_array($session['status']??'scheduled',['cancelled','postponed'],true)||$session['tgl']>date('Y-m-d'))throw new RuntimeException('Sesi belum tersedia atau belum berlangsung.');
    if(strlen($name)<2||strlen($name)>190||strlen($unitName)<1||strlen($unitName)>190)throw new RuntimeException('Isi nama manual dan unit dengan benar.');
    if($empId!==''&&!preg_match('/^[A-Za-z0-9_.@+-]{1,80}$/',$empId))throw new RuntimeException('EMP ID manual tidak valid. Boleh dikosongkan.');
    $mid=$empId!==''?$empId:'MAN-'.substr(hash('sha256',strtolower($name).'|'.strtolower($unitName)),0,24);
    $existing=lookup_personnel($mid);if($existing&&(strcasecmp($existing['name'],$name)!==0||strcasecmp($existing['unit'],$unitName)!==0))throw new RuntimeException('EMP ID tersebut sudah dipakai nama/unit lain. Pilih nama yang ada atau periksa EMP ID.');
    db()->beginTransaction();
    try {
        if(!$existing){$q=db()->prepare('SELECT id FROM gjs_live_units WHERE name=?');$q->execute([$unitName]);$unit=$q->fetchColumn();if($unit===false){$unit=(int)db()->query('SELECT COALESCE(MAX(id),-1)+1 FROM gjs_live_units')->fetchColumn();$q=db()->prepare('INSERT INTO gjs_live_units(id,name) VALUES(?,?)');$q->execute([$unit,$unitName]);}
            $q=db()->prepare("INSERT INTO gjs_live_personnel(id,name,unit_id,position) VALUES(?,?,?,'Anggota (input manual)')");$q->execute([$mid,$name,$unit]);}
        if(!in_array($mid,participants($session),true)){$session['extraParticipants']=array_values(array_unique(array_merge($session['extraParticipants']??[],[$mid])));$q=db()->prepare('UPDATE gjs_live_training_sessions SET payload=? WHERE id=?');$q->execute([payload($session),$sid]);}
        $actor['via']='input-manual';$result=record_attendance($sid,$mid,$answers,$image,$actor);db()->commit();return $result+['mid'=>$mid,'manual'=>true];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
