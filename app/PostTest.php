<?php
function posttest_start(array $user,string $sid): array {
    if($user['role']!=='member')throw new RuntimeException('Post-test hanya untuk anggota.');
    $session=record_get('sessions',$sid);
    if(!$session||in_array($session['status']??'scheduled',['cancelled','postponed'],true))throw new RuntimeException('Sesi post-test tidak tersedia.');
    $att=record_get('att',key_id($sid,$user['personnel_id']));
    if(($att['s']??'')!=='H')throw new RuntimeException('Post-test membutuhkan kehadiran pada sesi.');
    db()->beginTransaction();
    try{
        $q=db()->prepare("SELECT id,status,submitted_at,due_at,answers_json,score,max_score,verification_note FROM gjs_live_posttest_attempts WHERE session_id=? AND personnel_id=? FOR UPDATE");
        $q->execute([$sid,$user['personnel_id']]);$attempt=$q->fetch();
        if($attempt){
            if(!empty($attempt['submitted_at'])){$attempt['submitted_at']=$attempt['submitted_at'];db()->commit();return ['existing'=>true,'attempt'=>$attempt,'questions'=>[]];}
        }
        $questionQuery=db()->prepare("SELECT id,question,options_json,weight FROM gjs_live_posttest_questions WHERE active=1 AND (material=? OR program_id IS NULL) ORDER BY id");
        $questionQuery->execute([$session['materi']??'']);$items=[];
        foreach($questionQuery as $question)$items[]=['id'=>(int)$question['id'],'question'=>$question['question'],'options'=>json_decode($question['options_json'],true)?:[],'weight'=>(float)$question['weight']];
        if(!$items)throw new RuntimeException('Post-test belum tersedia untuk materi sesi ini.');
        if($attempt){
            if($attempt['status']!=='started')throw new RuntimeException('Percobaan post-test tidak aktif.');
        }else{
            $id='pt-'.bin2hex(random_bytes(14));
            $now=(new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')));
            $due=$now->modify('+45 minutes');
            $insert=db()->prepare("INSERT INTO gjs_live_posttest_attempts(id,session_id,personnel_id,version,started_at,due_at,status) VALUES(?,?,?,?,?,?, 'started')");
            $insert->execute([$id,$sid,$user['personnel_id'],1,$now->format('Y-m-d H:i:s'),$due->format('Y-m-d H:i:s')]);
            $attempt=['id'=>$id,'status'=>'started','submitted_at'=>null,'due_at'=>$due->format(DATE_ATOM),'answers_json'=>null,'score'=>null,'max_score'=>null,'verification_note'=>null];
        }
        db()->commit();return ['existing'=>false,'attempt'=>$attempt,'questions'=>$items];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}

function posttest_submit(array $user,string $sid,array $answers): array {
    if($user['role']!=='member')throw new RuntimeException('Post-test hanya untuk anggota.');
    db()->beginTransaction();
    try{
        $q=db()->prepare("SELECT id,status,started_at,due_at FROM gjs_live_posttest_attempts WHERE session_id=? AND personnel_id=? FOR UPDATE");
        $q->execute([$sid,$user['personnel_id']]);$attempt=$q->fetch();
        if(!$attempt)throw new RuntimeException('Mulai post-test terlebih dahulu.');
        if($attempt['status']!=='started'||$attempt['started_at']===null)throw new RuntimeException('Percobaan post-test sudah dikirim atau tidak aktif.');
        $due=new DateTimeImmutable($attempt['due_at'],new DateTimeZone('Asia/Jakarta'));
        $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));
        if($now>$due)throw new RuntimeException('Waktu post-test telah berakhir.');
        $session=record_get('sessions',$sid);if(!$session)throw new RuntimeException('Sesi tidak ditemukan.');
        $q=db()->prepare("SELECT id,correct_option,weight FROM gjs_live_posttest_questions WHERE active=1 AND (material=? OR program_id IS NULL)");
        $q->execute([$session['materi']??'']);$score=0;$max=0;$answerMap=[];
        foreach($q as $row){$weight=(float)$row['weight'];$max+=(float)$row['weight'];$qid=(string)$row['id'];$answer=(string)($answers[$qid]??'');$answerMap[$qid]=$answer;if($answer!==''&&hash_equals((string)$row['correct_option'],$answer))$score+=$weight;}
        $q=db()->prepare("UPDATE gjs_live_posttest_attempts SET submitted_at=?,due_at=due_at,score=?,max_score=?,status='submitted',answers_json=? WHERE id=?");
        $q->execute([$now->format('Y-m-d H:i:s'),$score,$max,payload(['answers'=>$answerMap]),$attempt['id']]);
        db()->commit();
        return ['id'=>$attempt['id'],'score'=>$score,'max_score'=>$max,'status'=>'submitted'];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}

function posttest_personal(array $user,string $sid=''): array {
    if($user['role']!=='member')throw new RuntimeException('Akses Hasil Tes Saya hanya untuk anggota.');
    $where='personnel_id=?';$params=[$user['personnel_id']];
    if($sid!==''){$where.=' AND session_id=?';$params[]=$sid;}
    $q=db()->prepare("SELECT id,session_id,started_at,submitted_at,due_at,score,max_score,status,verification_note FROM gjs_live_posttest_attempts WHERE $where ORDER BY started_at DESC");
    $q->execute($params);return $q->fetchAll();
}
