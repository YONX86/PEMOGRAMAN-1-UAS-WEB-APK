<?php
require __DIR__.'/app/bootstrap.php';
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='lookup'){
    try {
        if(!csrf_valid($_POST['csrf']??''))json_out(['error'=>'Muat ulang halaman lalu coba lagi.'],403);
        $window=$_SESSION['lookup_window']??0;if($window<time()-60){$_SESSION['lookup_window']=time();$_SESSION['lookup_count']=0;}
        $_SESSION['lookup_count']=($_SESSION['lookup_count']??0)+1;if($_SESSION['lookup_count']>30)json_out(['error'=>'Terlalu banyak pencarian. Tunggu satu menit.'],429);
        ensure_schema_ready();$m=lookup_personnel($_POST['identifier']??'');if(!$m)json_out(['error'=>'EMP ID tidak ditemukan dalam master.'],404);
        json_out(['id'=>$m['id'],'name'=>$m['name'],'unit'=>$m['unit'],'position'=>$m['position']]);
    }catch(Throwable $e){json_out(['error'=>database_login_error($e)],400);}
}
$error='';$notice=$_SESSION['registration_notice']??'';$savedId=$_SESSION['registered_id']??'';unset($_SESSION['registration_notice'],$_SESSION['registered_id']);
$role=$_POST['role']??$_GET['role']??'admin';if(!in_array($role,['admin','training','member'],true))$role='admin';
$registering=($_POST['action']??'')==='register';
$firstAccount=false;
if($_SERVER['REQUEST_METHOD']!=='POST' && local_request()){
    try {ensure_schema_ready();$firstAccount=!(bool)db()->query("SELECT id FROM gjs_live_users WHERE role='admin' AND is_demo=0 LIMIT 1")->fetchColumn();}
    catch(Throwable $e){$error=database_login_error($e);$firstAccount=true;}
    if($firstAccount && !$notice)$registering=true;
}
try {
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!csrf_valid($_POST['csrf']??''))throw new RuntimeException('Muat ulang halaman lalu coba lagi.');
        ensure_schema_ready();
        if($registering){
            if(($_POST['password']??'')!==($_POST['confirm']??''))throw new RuntimeException('Konfirmasi password belum sama.');
            if($role==='training')throw new RuntimeException('Akun Training dibuat oleh admin melalui menu Akun & Reset Password.');
            if($role==='admin')register_admin($_POST['identifier']??'',$_POST['password']??'');
            else register_member($_POST['identifier']??'',$_POST['name']??'',$_POST['password']??'',$_POST['unit']??'');
            $_SESSION['registration_notice']='Akun berhasil dibuat. Silakan masuk dengan email/ID dan password yang baru Anda buat.';
            $_SESSION['registered_id']=trim($_POST['identifier']??'');redirect('login.php?role='.$role);
        }
        login_account($_POST['identifier']??'',$_POST['password']??'',$role);redirect('app.php');
    }
}catch(Throwable $e){$error=database_login_error($e);}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login | GJS TMS</title><link rel="stylesheet" href="assets/css/login.css?v=20261105-logo-status"><link rel="stylesheet" href="assets/css/gjs-professional.css?v=20261201"></head><body class="gjs-modern-login"><section class="intro"><div class="eyebrow" style="display:flex;align-items:center;gap:12px"><img src="assets/gjs-logo.jpg" alt="Logo GJS" style="width:60px;height:60px;object-fit:contain;border-radius:6px">GLOBAL JASA SEJAHTERA</div><small>GJS · TRAINING MANAGEMENT SYSTEM</small><h1>Jiwa yang tulus,<br>hadir untuk melindungi.</h1><p>Satu sistem untuk pelatihan, kehadiran, dan kesiapan personel GJS.</p><div class="gjs-login-features"><div><span class="gjs-feature-icon" aria-hidden="true">01</span><div><strong>Pelatihan terstruktur</strong><small>Jadwal, materi dan pelaksanaan kegiatan.</small></div></div><div><span class="gjs-feature-icon" aria-hidden="true">02</span><div><strong>Absensi terintegrasi</strong><small>Catatan kehadiran dan riwayat personel.</small></div></div><div><span class="gjs-feature-icon" aria-hidden="true">03</span><div><strong>Dokumentasi terpusat</strong><small>Pengumuman dan verifikasi sertifikat.</small></div></div></div><span class="gjs-login-tagline">TERLATIH · TERTIB · TERPERCAYA</span></section><main class="login-box"><div class="brand"><img src="assets/gjs-logo.jpg" alt="Logo GJS"><div><b>GJS Training</b><small>Global Jasa Sejahtera</small></div></div><h2 id="formTitle">Selamat datang kembali</h2><p class="muted" id="formDescription">Masuk menggunakan akun yang terdaftar.</p><div class="auth-steps"><span id="stepCreate">1 · Buat Akun</span><span id="stepLogin">2 · Login</span><span>3 · Buka TMS</span></div><div class="roles"><button type="button" id="adminRole" onclick="selectRole('admin')"><svg class="gjs-role-icon" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-3.5 8-11V5l-8-3-8 3v6c0 7.5 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/></svg><span>Admin</span></button><button type="button" id="trainingRole" onclick="selectRole('training')"><svg class="gjs-role-icon" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 10 10-5 10 5-10 5-10-5Z"/><path d="M6 12v6c3 3 9 3 12 0v-6M22 10v7"/></svg><span>Training</span></button><button type="button" id="memberRole" onclick="selectRole('member')"><svg class="gjs-role-icon" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 22v-2a8 8 0 0 1 16 0v2"/></svg><span>Anggota</span></button></div>
<?php if($firstAccount && !$error):?><p class="success">Belum ada admin terdaftar. Buat akun terlebih dahulu, lalu login memakai email dan password tersebut.</p><?php endif;?><?php if($error):?><p class="error" role="alert"><?=esc($error)?></p><?php endif;?><?php if($notice):?><p class="success" role="status"><?=esc($notice)?></p><?php endif;?>
<form method="post" id="loginForm"><input type="hidden" name="csrf" value="<?=esc(csrf())?>"><input type="hidden" name="role" id="selectedRole" value="<?=esc($role)?>"><input type="hidden" name="action" id="actionField" value="login">

<label><span id="identityLabel">Email</span><input name="identifier" id="identifier" type="text" required maxlength="190" autocomplete="username" value="<?=esc($_POST['identifier']??$savedId)?>"></label>
<div class="member-lookup" id="memberLookup" hidden><button type="button" onclick="lookupEmpId()">Cari EMP ID</button><span class="lookup-status" id="lookupStatus">Gunakan EMP ID dari Master Karyawan.</span></div><div id="nameField" hidden><label>Nama lengkap<input name="name" id="fullName" maxlength="190" readonly placeholder="Otomatis dari EMP ID" autocomplete="name" value="<?=esc($_POST['name']??'')?>"></label><label>Unit kerja<input name="unit" id="unitName" maxlength="190" readonly placeholder="Otomatis dari Master Karyawan" value="<?=esc($_POST['unit']??'')?>"></label></div><label>Password<input name="password" id="passwordInput" type="password" required maxlength="128" autocomplete="current-password"></label><button class="gjs-show-password" type="button" id="gjsShowPassword" aria-controls="passwordInput" aria-pressed="false">Tampilkan password</button>
<div id="confirmField" hidden><label>Ulangi password<input name="confirm" id="confirmPassword" type="password" maxlength="128" autocomplete="new-password"></label><p class="muted" id="registrationNote">Password minimal 12 karakter.</p></div>
<button id="loginButton" class="primary">Masuk</button></form>
<p><a class="text-button" id="forgotPassword" href="reset-password.php">Lupa / Reset Password</a></p><div class="signup-row"><span id="signupPrompt">Belum punya akun?</span> <button class="text-button" id="registerToggle" type="button" onclick="toggleRegister()">Buat Akun</button></div><p class="muted">Admin: kelola sistem. Training: kegiatan training. Anggota: absensi, pengumuman dan riwayat.</p>
<?php if(local_request()):?><p class="gjs-local-note">Admin lupa email atau password? Gunakan utilitas pemulihan admin pada komputer XAMPP (lihat panduan pembaruan).</p><div class="setup-links"><a class="text-button" href="setup.php">Buat akun admin pertama</a> · <a class="text-button" href="install.php">Pasang database</a></div><?php endif;?>
</main><script src="assets/js/login.js?v=20261105-logo-status"></script><script>window.LOGIN_LOCAL=<?=local_request()?'true':'false'?>;selectRole(<?=json_encode($role)?>);setRegistration(<?=$registering?'true':'false'?>);</script><script src="assets/js/gjs-professional.js?v=20261201"></script></body></html>
