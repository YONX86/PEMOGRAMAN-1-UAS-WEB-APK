<?php
require __DIR__.'/app/bootstrap.php';
if(!local_request()){http_response_code(403);exit('Setup hanya dapat dibuka dari komputer localhost.');}
$message='';$done=false;
try {
    $done=(bool)db()->query("SELECT id FROM gjs_live_users WHERE role='admin' AND is_demo=0 LIMIT 1")->fetchColumn();
    if($_SERVER['REQUEST_METHOD']==='POST' && !$done){
        if(!csrf_valid($_POST['csrf']??''))throw new RuntimeException('Muat ulang halaman dan coba lagi.');
        $email=strtolower(trim($_POST['email']??''));$name=trim($_POST['name']??'');$password=$_POST['password']??'';
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||substr($email,-10)!=='@gmail.com'||strlen($name)<2||strlen($password)<12||strlen($password)>128)throw new RuntimeException('Isi nama, email berakhiran @gmail.com, dan password minimal 12 karakter.');
        if($password!==($_POST['confirm']??''))throw new RuntimeException('Konfirmasi password belum sama.');
        db()->beginTransaction();$q=db()->query("SELECT payload FROM gjs_live_settings WHERE collection='system' AND id='setup_complete' FOR UPDATE");$marker=$q->fetchColumn();
        if($marker)throw new RuntimeException('Admin sudah dibuat.');
        $q=db()->prepare("INSERT INTO gjs_live_settings(collection,id,payload) VALUES('system','setup_complete',?)");$q->execute([payload(['done'=>true])]);
        $q=db()->prepare("INSERT INTO gjs_live_users(identifier,name,password_hash,role,is_demo) VALUES(?,?,?,'admin',0)");$q->execute([$email,$name,password_hash($password,PASSWORD_DEFAULT)]);db()->commit();$done=true;$message='Admin berhasil dibuat. Login operasional sudah aktif. Silakan masuk.';
    }
}catch(Throwable $e){if(isset($q) && db()->inTransaction())db()->rollBack();$message=$e instanceof PDOException?'Database belum siap. Impor database/gjs_tms.sql terlebih dahulu.':$e->getMessage();}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setup GJS TMS</title><link rel="stylesheet" href="assets/css/login.css?v=20261105-logo-status"><link rel="stylesheet" href="assets/css/gjs-professional.css?v=20261201"></head><body class="public-page"><main class="setup-box"><img src="assets/gjs-logo.jpg" alt="Logo GJS" width="70"><h1>Setup Admin</h1><p><?=esc($message)?></p><?php if(!$done): ?><form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><label>Nama<input name="name" required></label><label>Email admin<input name="email" type="email" placeholder="admingjs@gmail.com" pattern="[^@\s]+@gmail\.com" required></label><label>Password<input name="password" type="password" minlength="12" maxlength="128" required></label><label>Ulangi password<input name="confirm" type="password" required></label><button>Buat admin</button></form><?php else: ?><p>Admin asli sudah tersedia. Setup ditutup untuk pembuatan admin berikutnya.</p><?php endif; ?><a href="login.php">Kembali ke login</a></main></body></html>
