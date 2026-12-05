<?php
function certificate_list(): array {$out=[];foreach(db()->query("SELECT id,payload FROM gjs_live_settings WHERE collection='certificates'") as $r)$out[]=['id'=>$r['id']]+json_decode($r['payload'],true);usort($out,function($a,$b){return strcmp($b['created_at'],$a['created_at']);});return $out;}
function issue_certificate(array $b,array $user): array {
    $sid=(string)($b['sid']??'');$mid=(string)($b['mid']??'');$session=record_get('sessions',$sid);$person=lookup_personnel($mid);$att=record_get('att',key_id($sid,$mid));
    if(!$session||!$person||($att['s']??'')!=='H'||$session['tgl']>date('Y-m-d')||in_array($session['status']??'scheduled',['cancelled','postponed'],true))throw new RuntimeException('Pilih anggota yang hadir pada sesi training yang sudah berlangsung dan tidak dibatalkan/ditunda.');
    $trainer=trim($b['trainer']??($session['pelatih']??''));$signer=trim($b['signer']??$user['name']);if(strlen($trainer)>190||!$signer||strlen($signer)>190)throw new RuntimeException('Isi nama penanggung jawab, maksimal 190 karakter.');
    db()->beginTransaction();try{
        $q=db()->prepare("INSERT IGNORE INTO gjs_live_settings(collection,id,payload) VALUES('system','certificate_seq','0')");$q->execute();$q=db()->query("SELECT payload FROM gjs_live_settings WHERE collection='system' AND id='certificate_seq' FOR UPDATE");$number=(int)$q->fetchColumn()+1;$q=db()->prepare("UPDATE gjs_live_settings SET payload=? WHERE collection='system' AND id='certificate_seq'");$q->execute([(string)$number]);
        $id='cert-'.bin2hex(random_bytes(12));$token=bin2hex(random_bytes(32));$v=['number'=>'GJS/TMS/'.date('Y').'/'.str_pad((string)$number,6,'0',STR_PAD_LEFT),'sid'=>$sid,'mid'=>$mid,'name'=>$person['name'],'unit'=>$person['unit'],'material'=>$session['materi'],'training_date'=>$session['tgl'],'trainer'=>$trainer,'signer'=>$signer,'created_at'=>date(DATE_ATOM),'created_by'=>(int)$user['id'],'status'=>'issued','token'=>$token];
        $q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('certificates',?,?)");$q->execute([$id,payload($v)]);$q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('cert_verify',?,?)");$q->execute([hash('sha256',$token),payload(['id'=>$id])]);db()->commit();return ['id'=>$id]+$v;
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
