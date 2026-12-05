<?php
function login_account(string $identifier,string $password,string $role): array {
    $identifier=trim($identifier);$role=in_array($role,['admin','training','member'],true)?$role:'member';
    if($identifier==='' || trim($password)==='' || strlen($identifier)>190 || strlen($password)>128)throw new RuntimeException('Isi identitas dan password dengan benar.');
    $demo=demo_enabled()?1:0;if($role==='member'){$person=lookup_personnel($identifier);if($person)$identifier=$person['id'];}
    $limitKey=hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.$identifier);
    if(!$demo){
        $q=db()->prepare('INSERT INTO gjs_live_auth_attempts(attempt_key,attempts,window_start) VALUES(?,1,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(window_start < NOW()-INTERVAL 15 MINUTE,1,attempts+1),window_start=IF(window_start < NOW()-INTERVAL 15 MINUTE,NOW(),window_start)');$q->execute([$limitKey]);
        $q=db()->prepare('SELECT attempts FROM gjs_live_auth_attempts WHERE attempt_key=?');$q->execute([$limitKey]);if((int)$q->fetchColumn()>15)throw new RuntimeException('Terlalu banyak percobaan. Coba kembali 15 menit lagi.');
    }
    $q=db()->prepare('SELECT * FROM gjs_live_users WHERE identifier=? AND role=? AND is_demo=? AND active=1');$q->execute([$identifier,$role,$demo]);$u=$q->fetch();
    if(!$u && $role==='member' && lookup_personnel($identifier))throw new RuntimeException('EMP ID ditemukan dalam master, tetapi belum memiliki akun. Klik Buat Akun, isi EMP ID dan buat password terlebih dahulu.');
    if(!$u || (!$demo && !password_verify($password,$u['password_hash'])))throw new RuntimeException('ID/email, password, atau pilihan akses belum sesuai.');
    session_regenerate_id(true);$_SESSION['uid']=(int)$u['id'];$_SESSION['auth_version']=(int)$u['auth_version'];$_SESSION['csrf']=bin2hex(random_bytes(24));
    if(!$demo){$q=db()->prepare('DELETE FROM gjs_live_auth_attempts WHERE attempt_key=?');$q->execute([$limitKey]);}
    return $u;
}
function register_member(string $id,string $name,string $password,string $unitName): void {
    $id=trim($id);$person=lookup_personnel($id);
    if(!$person)throw new RuntimeException('EMP ID tidak ditemukan di Master Karyawan. Periksa EMP ID atau hubungi admin.');$id=$person['id'];
    if(strlen($password)<12||strlen($password)>128)throw new RuntimeException('Password minimal 12 karakter dan maksimal 128 karakter.');
    $q=db()->prepare("SELECT id FROM gjs_live_users WHERE personnel_id=? AND role='member' AND is_demo=0");$q->execute([$id]);if($q->fetchColumn()!==false)throw new RuntimeException('Akun EMP ID ini sudah terdaftar. Silakan login atau hubungi admin untuk mengganti password.');
    $q=db()->prepare("INSERT INTO gjs_live_users(identifier,name,password_hash,role,is_demo,personnel_id) VALUES(?,?,?,'member',0,?)");$q->execute([$id,$person['name'],password_hash($password,PASSWORD_DEFAULT),$id]);
}
function register_admin(string $email,string $password): void {
    if(!local_request())throw new RuntimeException('Buat akun admin melalui localhost di komputer server.');
    $email=strtolower(trim($email));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190||substr($email,-10)!=='@gmail.com')throw new RuntimeException('Email admin harus berakhiran @gmail.com, misalnya admingjs@gmail.com.');
    if(strlen($password)<12||strlen($password)>128)throw new RuntimeException('Password minimal 12 karakter dan maksimal 128 karakter.');
    $name=explode('@',$email)[0];
    $q=db()->prepare("SELECT id FROM gjs_live_users WHERE identifier=? AND role='admin' AND is_demo=0");$q->execute([$email]);
    if($q->fetchColumn()!==false)throw new RuntimeException('Email admin sudah terdaftar. Silakan masuk dengan akun tersebut.');
    $q=db()->prepare("INSERT INTO gjs_live_users(identifier,name,password_hash,role,is_demo) VALUES(?,?,?,'admin',0)");$q->execute([$email,$name,password_hash($password,PASSWORD_DEFAULT)]);
}
