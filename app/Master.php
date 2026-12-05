<?php
function ensure_master_seed(): void {
    $file=ROOT_DIR.'/database/master_personel.json';
    if(!is_file($file))return;
    $hash=hash_file('sha256',$file);$q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='system' AND id='master_emp_seed'");$q->execute();$old=json_decode($q->fetchColumn()?:'{}',true);if(($old['hash']??'')===$hash)return;
    $data=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($data['records']??null))throw new RuntimeException('Format master EMP ID tidak valid.');
    db()->beginTransaction();
    try {
        $units=[];foreach(db()->query('SELECT id,name FROM gjs_live_units') as $u)$units[strtolower($u['name'])]=(int)$u['id'];$next=$units?max($units)+1:0;
        $insertUnit=db()->prepare('INSERT INTO gjs_live_units(id,name) VALUES(?,?)');
        $person=db()->prepare('INSERT INTO gjs_live_personnel(id,name,unit_id,position) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),unit_id=VALUES(unit_id),position=VALUES(position)');
        $account=db()->prepare("UPDATE gjs_live_users SET name=? WHERE personnel_id=? AND role='member'");
        foreach($data['records'] as $r){
            if(!preg_match('/^[A-Za-z0-9_.@+-]{1,80}$/',$r['id'])||!$r['name']||!$r['unit'])throw new RuntimeException('EMP ID/nama/unit pada paket master tidak valid.');
            $unitKey=strtolower($r['unit']);
            if(!isset($units[$unitKey])){$q=db()->prepare('SELECT id FROM gjs_live_units WHERE name=?');$q->execute([$r['unit']]);$existingUnit=$q->fetchColumn();if($existingUnit!==false)$units[$unitKey]=(int)$existingUnit;else{$insertUnit->execute([$next,$r['unit']]);$units[$unitKey]=$next++;}}
            $targetUnit=$units[$unitKey];
            if($r['unit']==='Perlu konfirmasi unit'){$existingPerson=lookup_personnel($r['id']);if($existingPerson&&$existingPerson['unit']!=='Perlu konfirmasi unit')$targetUnit=(int)$existingPerson['unit_id'];}
            $person->execute([$r['id'],$r['name'],$targetUnit,$r['position']]);$account->execute([$r['name'],$r['id']]);
        }
        $q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('system','master_emp_seed',?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)");$q->execute([payload(['hash'=>$hash,'count'=>count($data['records']),'conflicts'=>count($data['conflicts']??[]),'imported_at'=>date(DATE_ATOM)])]);db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function lookup_personnel(string $id): ?array {
    $id=trim($id);if(!preg_match('/^[A-Za-z0-9_.@+-]{1,80}$/',$id))return null;
    $q=db()->prepare('SELECT p.id,p.name,p.position,u.name AS unit,p.unit_id FROM gjs_live_personnel p JOIN gjs_live_units u ON p.unit_id=u.id WHERE p.id=?');$q->execute([$id]);$person=$q->fetch();if(!$person&&strtoupper($id)!==$id){$q->execute([strtoupper($id)]);$person=$q->fetch();}return $person?:null;
}
