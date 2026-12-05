<?php
require __DIR__.'/app/bootstrap.php';
if(!local_request()){http_response_code(403);exit('Pemasangan hanya dari komputer localhost.');}
$message='';$ready=false;
try {
    $required=['units','personnel','users','training_sessions','attendance','questionnaire_answers','photos','settings','auth_attempts'];
    $present=[];foreach(db()->query('SHOW TABLES') as $row)$present[]=array_values($row)[0];
    $ready=count(array_intersect(array_map(function($t){return 'gjs_live_'.$t;},$required),$present))===count($required);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!csrf_valid($_POST['csrf']??''))throw new RuntimeException('Muat ulang halaman lalu coba lagi.');
        if(!$ready){$sql=file_get_contents(__DIR__.'/database/gjs_tms.sql');$sql=preg_replace('/^--.*$/m','',$sql);$sql=preg_replace('/CREATE DATABASE[^;]+;|USE gjs_tms;/i','',$sql);foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')db()->exec($statement);$ready=true;}
        redirect('setup.php');
    }
}catch(Throwable $e){error_log('[GJS install] '.$e->getMessage());$message='Database belum dapat dipasang. Pastikan MySQL aktif dan database gjs_tms sudah ada di phpMyAdmin. Periksa config/database.php.';}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalasi GJS TMS</title><link rel="stylesheet" href="assets/css/login.css?v=20261105-logo-status"><link rel="stylesheet" href="assets/css/gjs-professional.css?v=20261201"></head><body class="public-page"><main class="setup-box"><img src="assets/gjs-logo.jpg" width="70" alt="GJS"><h1>Pasang GJS TMS</h1><p>Tabel aplikasi menggunakan awalan <b>gjs_live_</b> di database gjs_tms. Tabel lama tetap utuh; data lama belum diimpor otomatis.</p><?php if($message):?><p class="error"><?=esc($message)?></p><?php endif;?><p><?=$ready?'Tabel operasional sudah tersedia. Lanjutkan membuat admin pertama.':'Siapkan tabel operasional tanpa data contoh.'?></p><form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><button class="primary">Pasang dan lanjutkan</button></form><a href="login.php">Kembali ke login</a></main></body></html>
