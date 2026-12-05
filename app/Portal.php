<?php
function session_for_member(array $s,string $mid,int $unit,array $teams): bool {
    if(in_array($mid,$s['extraParticipants']??[],true))return true;
    if(isset($s['unit'])&&$s['unit']!==''&&$s['unit']!==null)return (int)$s['unit']===$unit;
    return empty($s['tim'])||!$teams||(string)($teams[$unit]??'')===(string)$s['tim'];
}
function portal_data(array $user): array {
    $member=$user['role']==='member';$person=$member?lookup_personnel($user['personnel_id']):null;$unit=(int)($person['unit_id']??-1);$teams=record_get('cfg','utim')??[];
    $sessions=[];foreach(db()->query('SELECT id,payload FROM gjs_live_training_sessions ORDER BY training_date,training_time') as $r){$s=json_decode($r['payload'],true);if(!$member||session_for_member($s,$user['personnel_id'],$unit,$teams))$sessions[]=['id'=>$r['id']]+$s;}
    $notices=[];foreach(db()->query("SELECT id,payload FROM gjs_live_settings WHERE collection='announcements'") as $r){$n=json_decode($r['payload'],true);if($user['role']!=='admin'&&empty($n['published']))continue;if($member){if(empty($n['published']))continue;if(isset($n['unit'])&&$n['unit']!==''&&(int)$n['unit']!==$unit)continue;if(!empty($n['sid'])&&!in_array($n['sid'],array_column($sessions,'id'),true))continue;}$notices[]=['id'=>$r['id']]+$n;}
    usort($notices,function($a,$b){return strcmp($b['updated_at']??'',$a['updated_at']??'');});
    $history=[];
    if($member){$q=db()->prepare("SELECT a.status,a.recorded_at,s.id,s.payload FROM gjs_live_attendance a JOIN gjs_live_training_sessions s ON s.id=a.session_id WHERE a.personnel_id=? AND a.status='H' ORDER BY s.training_date DESC,s.training_time DESC");$q->execute([$user['personnel_id']]);foreach($q as $r)$history[]=['id'=>$r['id'],'attendance'=>'H','recorded_at'=>$r['recorded_at']]+json_decode($r['payload'],true);}
    else{$runMap=[];foreach(db()->query("SELECT id,payload FROM gjs_live_settings WHERE collection='runs'") as $row)$runMap[$row['id']]=json_decode($row['payload'],true);foreach(array_reverse($sessions) as $s){$run=$runMap[$s['id']]??[];if(($s['status']??'')==='completed'||!empty($run['selesai']))$history[]=$s+['finished_at'=>$run['selesai']['t']??null];}}
    $last=null;foreach($history as $h)if(!in_array($h['status']??'scheduled',['cancelled','postponed'],true)&&$h['tgl']<=date('Y-m-d')){$last=$h;break;}
    $upcoming=array_values(array_filter($sessions,function($s){return $s['tgl']>=date('Y-m-d')&&($s['status']??'scheduled')!=='completed';}));
    $next=null;foreach($upcoming as $s)if(($s['status']??'scheduled')==='scheduled'){$next=$s;break;}
    return ['notices'=>$notices,'sessions'=>$sessions,'upcoming'=>$upcoming,'next'=>$next,'history'=>$history,'last'=>$last,'user_unit'=>$person['unit']??null];
}
function save_announcement(string $id,array $n,array $user): array {
    $title=trim($n['title']??'');$body=trim($n['body']??'');if(!$title||strlen($title)>190||strlen($body)>6000)throw new RuntimeException('Isi judul pengumuman dan batasi isi maksimal 6.000 karakter.');
    $v=['title'=>$title,'body'=>$body,'unit'=>$n['unit']??'','sid'=>(string)($n['sid']??''),'published'=>!empty($n['published']),'updated_at'=>date(DATE_ATOM),'updated_by'=>(int)$user['id'],'type'=>$n['type']??'info'];
    if($v['sid']!==''&&!record_get('sessions',$v['sid']))throw new RuntimeException('Sesi pengumuman tidak ditemukan.');
    $q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('announcements',?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)");$q->execute([$id,payload($v)]);return $v;
}
function change_training_schedule(string $id,array $b,array $user): void {
    $old=record_get('sessions',$id);if(!$old)throw new RuntimeException('Sesi tidak ditemukan.');$status=$b['status']??'scheduled';if(!in_array($status,['scheduled','postponed','cancelled','completed'],true))throw new RuntimeException('Status kegiatan tidak valid.');
    $v=$old;$v['tgl']=$b['date']??$old['tgl'];$v['jam']=$b['time']??$old['jam'];$v['materi']=trim($b['material']??$old['materi']);$v['status']=$status;$v['change_reason']=trim($b['reason']??'');if(strlen($v['change_reason'])>4000)throw new RuntimeException('Alasan terlalu panjang.');
    $log=$old['change_log']??[];$log[]=['at'=>date(DATE_ATOM),'by'=>(int)$user['id'],'from'=>['date'=>$old['tgl'],'time'=>$old['jam'],'status'=>$old['status']??'scheduled'],'to'=>['date'=>$v['tgl'],'time'=>$v['jam'],'status'=>$status],'reason'=>$v['change_reason']];$v['change_log']=array_slice($log,-50);
    db()->beginTransaction();try{$created=[];save_record('sessions',$id,$v,$user,$created);$titles=['scheduled'=>'Jadwal training diperbarui','postponed'=>'Training ditunda','cancelled'=>'Training dibatalkan','completed'=>'Training selesai'];save_announcement('session-'.substr(hash('sha256',$id),0,30),['title'=>$titles[$status].' · '.$v['materi'],'body'=>$v['tgl'].' pukul '.$v['jam'].($v['change_reason']?' — '.$v['change_reason']:''),'sid'=>$id,'unit'=>$v['unit']??'','published'=>true,'type'=>$status],$user);db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function training_activity(string $sid,string $action,string $note,array $user): array {
    $s=record_get('sessions',$sid);if(!$s||in_array($s['status']??'scheduled',['cancelled','postponed'],true))throw new RuntimeException('Training dibatalkan/ditunda atau tidak tersedia.');if($s['tgl']>date('Y-m-d'))throw new RuntimeException('Tanggal training belum berlangsung.');
    db()->beginTransaction();try{$q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='runs' AND id=? FOR UPDATE");$q->execute([$sid]);$run=json_decode($q->fetchColumn()?:'{}',true);$t=date(DATE_ATOM);
        if($action==='start'){if(!empty($run['mulai']))throw new RuntimeException('Training sudah dimulai.');$run['mulai']=['t'=>$t,'by'=>$user['name']];if(empty($s['pelatih'])){$s['pelatih']=$user['name'];$created=[];save_record('sessions',$sid,$s,$user,$created);}}
        elseif($action==='finish'){if(empty($run['mulai'])||!empty($run['selesai']))throw new RuntimeException('Mulai training terlebih dahulu atau training sudah selesai.');$run['selesai']=['t'=>$t,'by'=>$user['name']];$s['status']='completed';$created=[];save_record('sessions',$sid,$s,$user,$created);}
        elseif($action==='note'){if(empty($run['mulai'])||!empty($run['selesai']))throw new RuntimeException('Catatan hanya ditambahkan saat training berlangsung.');$note=trim($note);if(!$note||strlen($note)>4000)throw new RuntimeException('Isi catatan maksimal 4.000 karakter.');$run['log'][]=['t'=>$t,'x'=>$note,'by'=>$user['name']];}
        else throw new RuntimeException('Aksi training tidak valid.');
        $created=[];save_record('runs',$sid,$run,$user,$created);db()->commit();return $run;
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
