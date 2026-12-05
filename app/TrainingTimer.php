<?php
function training_timer_status(string $sid): array {
    $session=record_get('sessions',$sid);
    if(!$session)throw new RuntimeException('Sesi training tidak ditemukan.');
    $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='runs' AND id=?");
    $q->execute([$sid]);$run=json_decode($q->fetchColumn()?:'{}',true);
    $serverNow=(new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')))->format(DATE_ATOM);
    $started=!empty($run['mulai']['t'])?$run['mulai']['t']:null;
    $finished=!empty($run['selesai']['t'])?$run['selesai']['t']:null;
    $target=(int)($session['durasi_target_detik']??0);
    $elapsed=0;
    if($started){
        $end=$finished?:$serverNow;
        $elapsed=max(0,(new DateTimeImmutable($end))->getTimestamp()-(new DateTimeImmutable($started))->getTimestamp());
    }
    $remaining=$target>0?max(0,$target-$elapsed):null;
    $progress=$target>0?min(100,round($elapsed/$target*100,2)):null;
    return ['sid'=>$sid,'server_now'=>$serverNow,'started_at'=>$started,'finished_at'=>$finished,'elapsed_seconds'=>$elapsed,'target_seconds'=>$target>0?$target:null,'remaining_seconds'=>$remaining,'progress_percent'=>$progress,'status'=>$finished?'finished':($started?'running':'scheduled'),'run'=>$run];
}

function training_timer_action(string $sid,string $action,string $reason,array $user): array {
    if(!in_array($user['role'],['admin','training'],true))throw new RuntimeException('Aksi timer hanya untuk Admin atau Training.');
    $session=record_get('sessions',$sid);
    if(!$session)throw new RuntimeException('Sesi training tidak ditemukan.');
    if(in_array($session['status']??'scheduled',['cancelled','postponed'],true))throw new RuntimeException('Sesi dibatalkan atau ditunda tidak dapat dijalankan.');
    db()->beginTransaction();
    try{
        $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='runs' AND id=? FOR UPDATE");
        $q->execute([$sid]);$run=json_decode($q->fetchColumn()?:'{}',true);
        $now=(new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')))->format(DATE_ATOM);
        if($action==='start'){
            if(!empty($run['mulai']))throw new RuntimeException('Training sudah dimulai.');
            $run['mulai']=['t'=>$now,'by'=>(int)$user['id'],'name'=>$user['name']];
            $session['status']='ongoing';$session['started_at']=$now;
        }elseif($action==='finish'){
            if(empty($run['mulai']))throw new RuntimeException('Mulai training terlebih dahulu.');
            if(!empty($run['selesai']))throw new RuntimeException('Training sudah selesai.');
            $elapsed=max(0,(new DateTimeImmutable($now))->getTimestamp()-(new DateTimeImmutable($run['mulai']['t']))->getTimestamp());
            $run['selesai']=['t'=>$now,'by'=>(int)$user['id'],'name'=>$user['name'],'duration_seconds'=>$elapsed];
            $session['status']='completed';$session['finished_at']=$now;$session['durasi_aktual_detik']=$elapsed;
        }elseif($action==='reset'){
            if(empty($run['mulai'])||empty($run['selesai']))throw new RuntimeException('Reset hanya dapat digunakan untuk sesi selesai yang memiliki rekam waktu.');
            if(strlen(trim($reason))<5)throw new RuntimeException('Alasan reset minimal 5 karakter.');
            $reset=['at'=>$now,'by'=>(int)$user['id'],'name'=>$user['name'],'reason'=>trim($reason),'previous'=>$run];
            $run['reset_log'][]=$reset;unset($run['mulai'],$run['selesai'],$run['finished']);
            $session['status']='scheduled';unset($session['started_at'],$session['finished_at'],$session['durasi_aktual_detik']);
        }else throw new RuntimeException('Aksi timer tidak valid.');
        $created=[];save_record('sessions',$sid,$session,$user,$created);save_record('runs',$sid,$run,$user,$created);db()->commit();
        return training_timer_status($sid);
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
