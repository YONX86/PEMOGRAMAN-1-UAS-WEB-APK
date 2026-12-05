<?php
require __DIR__.'/app/bootstrap.php';
require_login();
$user=current_user();
if(($user['role']??'')!=='admin'){http_response_code(403);exit('Ringkasan manajemen hanya tersedia untuk admin.');}
header('Cache-Control: no-store');
$metrics=[
 'personnel'=>['label'=>'Personel dalam master','desc'=>'Seluruh baris personel yang tersimpan','icon'=>'people'],
 'units'=>['label'=>'Unit kerja','desc'=>'Seluruh unit yang tercatat','icon'=>'units'],
 'training_sessions'=>['label'=>'Catatan sesi training','desc'=>'Semua status dan periode jadwal','icon'=>'calendar'],
 'attendance'=>['label'=>'Catatan absensi','desc'=>'Semua status kehadiran, bukan hanya Hadir','icon'=>'check'],
 'users'=>['label'=>'Akun operasional','desc'=>'Admin, Training dan Anggota non-demo','icon'=>'shield'],
];
$values=[];$roles=[];$error=false;
try{
 ensure_schema_ready();
 foreach($metrics as $table=>$m){$sql='SELECT COUNT(*) FROM gjs_live_'.$table.($table==='users'?' WHERE is_demo=0':'');$values[$table]=(int)db()->query($sql)->fetchColumn();}
 foreach(db()->query("SELECT role, COUNT(*) AS total FROM gjs_live_users WHERE is_demo=0 GROUP BY role") as $r){$roles[$r['role']]=(int)$r['total'];}
}catch(Throwable $e){$error=true;error_log('[GJS management] '.$e->getMessage());}
$icons=[
 'people'=>'<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 4v2"/>',
 'units'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h2m4 0h2M8 11h2m4 0h2M8 15h2m4 0h2m-5 6v-3h2v3"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-13 4h3m3 0h3m-9 3h3"/>',
 'check'=>'<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2m-6 9 2 2 4-5"/>',
 'shield'=>'<path d="M12 22s8-3.5 8-11V5l-8-3-8 3v6c0 7.5 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>'];
function gjs_management_icon($name,$icons){return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$icons[$name].'</svg>';}
$stamp=(new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')))->format('d/m/Y · H:i');
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Ringkasan Manajemen | GJS TMS</title><link rel="icon" href="assets/gjs-logo.jpg"><link rel="stylesheet" href="assets/css/gjs-management.css?v=20261201"></head>
<body><header class="top"><a class="brand" href="app.php"><img src="assets/gjs-logo.jpg" alt="Logo GJS"><span><strong>GJS TMS</strong><small>PT Global Jasa Sejahtera</small></span></a><div class="user"><span><?=esc($user['name']??'Administrator')?></span><small>Admin</small></div></header>
<div class="shell"><aside><div class="nav-label">WORKSPACE</div><a href="app.php">‹ Kembali ke menu TMS</a><a class="active" href="ringkasan-eksekutif.php" aria-current="page">Ringkasan Manajemen</a><div class="nav-note"><strong>Training Management System</strong><p>Terlatih · Tertib · Terpercaya</p></div></aside>
<main><div class="heading"><div><div class="eyebrow">TRAINING MANAGEMENT SYSTEM / ADMIN</div><h1>Ringkasan Manajemen</h1><p>Gambaran data operasional pelatihan dan personel GJS.</p></div><a class="button" href="ringkasan-eksekutif.php">↻ Segarkan data</a></div>
<div class="status"><span class="dot <?=$error?'fail':''?>"></span><strong><?=$error?'Data belum sepenuhnya tersedia':'Data operasional MySQL'?></strong><span>Waktu permintaan: <?=esc($stamp)?> WIB</span><span class="period">Seluruh periode</span></div>
<?php if($error):?><div class="warning" role="alert">Sebagian data tidak dapat dibaca. Periksa koneksi dan struktur tabel MySQL. Nilai yang tidak tersedia ditampilkan sebagai —, bukan nol.</div><?php endif;?>
<section class="metrics" aria-label="Indikator operasional"><?php foreach($metrics as $key=>$m):?><article class="metric"><div class="metric-top"><span><?=esc($m['label'])?></span><span class="icon"><?=gjs_management_icon($m['icon'],$icons)?></span></div><strong class="number"><?=isset($values[$key])?number_format($values[$key],0,',','.'):'—'?></strong><p><?=esc($m['desc'])?></p></article><?php endforeach;?></section>
<div class="panels"><section class="panel"><h2>Komposisi akun</h2><p>Akun terdaftar menurut peran, tidak termasuk demo.</p><?php $total=$values['users']??null; foreach(['admin'=>'Admin','training'=>'Training','member'=>'Anggota'] as $key=>$label):$n=isset($roles[$key])?$roles[$key]:($error?null:0);$pct=$total&&$n!==null?min(100,100*$n/$total):0;?><div class="bar-row"><div class="bar-label"><strong><?=esc($label)?></strong><span><?=$n===null?'—':number_format($n,0,',','.')?></span></div><div class="track"><div class="fill <?=$key?>" style="width:<?=number_format($pct,2,'.','')?>%"></div></div></div><?php endforeach;?><div class="footnote">Peran menentukan ruang akses pengguna dalam aplikasi TMS.</div></section>
<section class="panel"><h2>Pusat aktivitas TMS</h2><p>Lanjutkan ke menu kerja yang tersedia pada sistem utama.</p><div class="activity"><span class="icon"><?=gjs_management_icon('calendar',$icons)?></span><div><strong>Jadwal & kegiatan training</strong><small>Kelola agenda, pelaksanaan dan perubahan kegiatan.</small></div></div><div class="activity"><span class="icon"><?=gjs_management_icon('check',$icons)?></span><div><strong>Absensi & riwayat</strong><small>Catat kehadiran, pantau data serta rekap pelatihan.</small></div></div><div class="activity"><span class="icon"><?=gjs_management_icon('shield',$icons)?></span><div><strong>Akun & sertifikat</strong><small>Kelola akses, pemulihan akun dan penerbitan sertifikat.</small></div></div><a class="button primary" href="app.php">Buka aplikasi TMS</a></section></div>
<section class="method"><h2>Catatan indikator</h2><p>Ringkasan menampilkan jumlah catatan yang tersimpan, bukan jumlah kegiatan selesai, peserta unik, atau persentase kehadiran. Status, filter periode, dan detail peserta tetap dapat diperiksa melalui modul TMS asli.</p></section><footer>PT Global Jasa Sejahtera · Training Management System</footer></main></div></body></html>
