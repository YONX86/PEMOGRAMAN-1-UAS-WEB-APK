<?php
function ensure_user_schema(PDO $pdo): void {
    $q=$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='gjs_live_users'");if(!(int)$q->fetchColumn())return;
    $q=$pdo->query("SHOW COLUMNS FROM gjs_live_attendance LIKE 'status'");$statusColumn=$q->fetch();
    if($statusColumn && strpos($statusColumn['Type'], "'D'")===false)$pdo->exec("ALTER TABLE gjs_live_attendance MODIFY status ENUM('H','I','S','D','A') NOT NULL");
    $columns=[];foreach($pdo->query('SHOW COLUMNS FROM gjs_live_users') as $c)$columns[$c['Field']]=$c['Type'];
    if(strpos($columns['role']??'',"'training'")===false)$pdo->exec("ALTER TABLE gjs_live_users MODIFY role ENUM('admin','training','member') NOT NULL");
    if(!isset($columns['auth_version']))$pdo->exec('ALTER TABLE gjs_live_users ADD auth_version INT UNSIGNED NOT NULL DEFAULT 1');
}
function account_list(): array {
    return db()->query("SELECT u.id,u.identifier,u.name,u.role,u.personnel_id,u.active,p.name AS personnel_name,n.name AS unit FROM gjs_live_users u LEFT JOIN gjs_live_personnel p ON p.id=u.personnel_id LEFT JOIN gjs_live_units n ON n.id=p.unit_id WHERE u.is_demo=0 ORDER BY u.role,u.name")->fetchAll();
}
function reset_request(string $identifier,string $role): void {
    $role=in_array($role,['admin','training','member'],true)?$role:'member';$identifier=trim($identifier);
    $key=hash('sha256','reset|'.($_SERVER['REMOTE_ADDR']??''));
    $q=db()->prepare('INSERT INTO gjs_live_auth_attempts(attempt_key,attempts,window_start) VALUES(?,1,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(window_start < NOW()-INTERVAL 15 MINUTE,1,attempts+1),window_start=IF(window_start < NOW()-INTERVAL 15 MINUTE,NOW(),window_start)');$q->execute([$key]);$q=db()->prepare('SELECT attempts FROM gjs_live_auth_attempts WHERE attempt_key=?');$q->execute([$key]);if((int)$q->fetchColumn()>10)throw new RuntimeException('Terlalu banyak permintaan. Coba lagi 15 menit kemudian.');
    $q=db()->prepare('SELECT id,identifier,name,role FROM gjs_live_users WHERE identifier=? AND role=? AND active=1 AND is_demo=0');$q->execute([$identifier,$role]);$u=$q->fetch();if(!$u)return;
    $q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('reset_requests',?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)");$q->execute([(string)$u['id'],payload(['user_id'=>(int)$u['id'],'identifier'=>$u['identifier'],'name'=>$u['name'],'role'=>$role,'requested_at'=>date(DATE_ATOM)])]);
}
function account_password_replace(int $id,string $password): void {
    if(strlen($password)<12||strlen($password)>128)throw new RuntimeException('Password minimal 12 karakter dan maksimal 128 karakter.');
    $q=db()->prepare('UPDATE gjs_live_users SET password_hash=?,auth_version=auth_version+1 WHERE id=? AND is_demo=0 AND active=1');$q->execute([password_hash($password,PASSWORD_DEFAULT),$id]);if(!$q->rowCount())throw new RuntimeException('Akun tidak ditemukan atau tidak aktif.');
    $q=db()->prepare("DELETE FROM gjs_live_settings WHERE collection='reset_requests' AND id=?");$q->execute([(string)$id]);
    $q=db()->prepare('SELECT identifier FROM gjs_live_users WHERE id=?');$q->execute([$id]);$identifier=$q->fetchColumn();$q=db()->prepare('DELETE FROM gjs_live_auth_attempts WHERE attempt_key=?');$q->execute([hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.$identifier)]);
}
function create_reset_token(int $userId): string {
    $q=db()->prepare('SELECT id,auth_version FROM gjs_live_users WHERE id=? AND active=1 AND is_demo=0');$q->execute([$userId]);$u=$q->fetch();if(!$u)throw new RuntimeException('Akun tidak ditemukan.');$token=bin2hex(random_bytes(32));
    $q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('password_reset',?,?)");$q->execute([hash('sha256',$token),payload(['uid'=>$userId,'version'=>(int)$u['auth_version'],'expires'=>time()+86400])]);return $token;
}
function validate_reset_token(string $token,bool $lock=false): ?array {
    if(!preg_match('/^[a-f0-9]{64}$/',$token))return null;
    $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='password_reset' AND id=?".($lock?' FOR UPDATE':''));$q->execute([hash('sha256',$token)]);$v=json_decode($q->fetchColumn()?:'{}',true);if(empty($v['uid'])||($v['expires']??0)<time())return null;
    $q=db()->prepare('SELECT id,identifier,role,auth_version FROM gjs_live_users WHERE id=? AND active=1');$q->execute([$v['uid']]);$u=$q->fetch();return $u&&(int)$u['auth_version']===(int)$v['version']?$u:null;
}
