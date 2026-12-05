<?php
require __DIR__.'/app/bootstrap.php';
if($_SERVER['REQUEST_METHOD']!=='POST' || !csrf_valid($_POST['csrf']??'')){http_response_code(403);exit('Gunakan tombol Keluar akun dari aplikasi.');}
$_SESSION=[];$p=session_get_cookie_params();setcookie(session_name(),'',time()-3600,$p['path'],$p['domain'],$p['secure'],$p['httponly']);session_destroy();redirect('login.php');
