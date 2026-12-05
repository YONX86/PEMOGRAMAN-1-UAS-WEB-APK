<?php
declare(strict_types=1);
const ROOT_DIR = __DIR__ . '/..';
$config = require ROOT_DIR . '/config/app.php';
date_default_timezone_set($config['timezone']);
ini_set('session.use_strict_mode', '1');
session_name($config['session_name']);
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','path'=>$config['base_url'] . '/']);
session_start();
function cfg(): array { global $config; return $config; }
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $d = require ROOT_DIR . '/config/database.php';
        $dsn = 'mysql:host='.$d['host'].';port='.$d['port'].';dbname='.$d['name'].';charset='.$d['charset'];
        $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
        try {$pdo = new PDO($dsn,$d['user'],$d['password'],$options);}
        catch(PDOException $e){
            if((int)($e->errorInfo[1]??0)!==1049 || !local_request())throw $e;
            if(!preg_match('/^[A-Za-z0-9_]+$/',$d['name']))throw new RuntimeException('Nama database pada config/database.php harus huruf, angka atau underscore.');
            $server=new PDO('mysql:host='.$d['host'].';port='.$d['port'].';charset='.$d['charset'],$d['user'],$d['password'],$options);
            $server->exec('CREATE DATABASE IF NOT EXISTS `'.$d['name'].'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo=new PDO($dsn,$d['user'],$d['password'],$options);
        }
    }
    static $schemaChecked=false;if(!$schemaChecked){ensure_user_schema($pdo);$schemaChecked=true;}
    return $pdo;
}
function local_request(): bool { return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'],true); }

function ensure_schema_ready(): void {
    $required=['units','personnel','users','training_sessions','attendance','questionnaire_answers','photos','settings','auth_attempts'];
    $present=[];foreach(db()->query('SHOW TABLES') as $row)$present[]=array_values($row)[0];
    $missing=array_diff(array_map(function($t){return 'gjs_live_'.$t;},$required),$present);
    if(!$missing){ensure_master_seed();return;}
    if(!local_request())throw new RuntimeException('Admin perlu membuka halaman login dari localhost komputer server untuk menyiapkan database terlebih dahulu.');
    $sql=file_get_contents(ROOT_DIR.'/database/gjs_tms.sql');
    if($sql===false)throw new RuntimeException('File database/gjs_tms.sql tidak ditemukan. Salin seluruh folder dari ZIP terbaru.');
    $sql=preg_replace('/^--.*$/m','',$sql);
    $sql=preg_replace('/CREATE DATABASE[^;]+;|USE gjs_tms;/i','',$sql);
    foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')db()->exec($statement);
    ensure_master_seed();
}
function database_login_error(Throwable $e): string {
    error_log('[GJS login] '.$e->getMessage());
    if(!($e instanceof PDOException))return $e->getMessage();
    $code=(int)($e->errorInfo[1]??0);
    if(stripos($e->getMessage(),'could not find driver')!==false)return 'Ekstensi pdo_mysql belum aktif pada PHP. Aktifkan di php.ini lalu restart Apache.';
    $messages=[
        1045=>'Koneksi MySQL ditolak (1045). Periksa user dan password MySQL pada config/database.php. Ini berbeda dari password akun TMS.',
        1044=>'Pengguna MySQL tidak memiliki izin database (1044). Gunakan akun MySQL yang berhak membuat/mengakses tabel gjs_live_.',
        1049=>'Database belum ditemukan (1049). Buat database gjs_tms di phpMyAdmin atau buka dari localhost untuk penyiapan otomatis.',
        2002=>'MySQL belum dapat dihubungi (2002). Start MySQL di XAMPP, lalu periksa host/port pada config/database.php.',
        2003=>'MySQL belum dapat dihubungi (2003). Start MySQL di XAMPP dan periksa port.',
        1146=>'Tabel aplikasi belum tersedia (1146). Buka login dari localhost dan salin seluruh isi ZIP terbaru, termasuk folder database.',
        1054=>'Struktur tabel aplikasi berbeda (1054). Jangan hapus database. Kirim kode 1054 dan tampilan Struktur tabel gjs_live_users untuk diperiksa.',
        1062=>'Email/ID sudah terdaftar atau pendaftaran bertabrakan. Jika akun sudah pernah dibuat, kembali ke Login; jika unit baru ditambahkan bersamaan, coba sekali lagi.',
        1005=>'Tabel gagal dibuat (1005). Simpan pesan ini dan periksa struktur tabel gjs_live_ melalui phpMyAdmin.',
        1215=>'Relasi tabel gagal dibuat (1215). Jangan hapus tabel lama; kirim tampilan struktur gjs_live_ untuk diperiksa.'
    ];
    return $messages[$code]??('Penyimpanan akun belum berhasil (kode MySQL '.($code?:$e->getCode()).'). Periksa log Apache/PHP dan config/database.php. Akun belum dinyatakan tersimpan.');
}

function demo_enabled(): bool { return false; }
function csrf(): string { if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(24)); return $_SESSION['csrf']; }
function csrf_valid(string $token): bool { return isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'],$token); }
function esc($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function url(string $path=''): string { return rtrim(cfg()['base_url'],'/') . '/' . ltrim($path,'/'); }
function redirect(string $path): void { header('Location: '.url($path),true,303); exit; }
function current_user(): ?array {
    if(empty($_SESSION['uid']))return null;
    $q=db()->prepare('SELECT id,identifier,name,role,is_demo,personnel_id,active,auth_version FROM gjs_live_users WHERE id=?');$q->execute([$_SESSION['uid']]);$u=$q->fetch();
    if(!$u || (int)($_SESSION['auth_version']??1)!==(int)$u['auth_version'] || !$u['active'] || ($u['is_demo'] && !demo_enabled())) { unset($_SESSION['uid']);return null; }
    return $u;
}
function require_login(): array { $u=current_user();if(!$u)redirect('login.php');return $u; }
function json_out(array $value,int $status=200): void { http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit; }
function key_id(string $a,string $b): string { return preg_replace('/[^A-Za-z0-9_\-.~:@+]/','_',$a.'_'.$b); }
function payload(array $v): string { return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
function read_json(): array { $raw=file_get_contents('php://input');if(strlen($raw)>12*1024*1024)json_out(['error'=>'Permintaan terlalu besar'],413);$b=json_decode($raw,true);if(!is_array($b))json_out(['error'=>'Data JSON tidak valid'],400);return $b; }
require __DIR__ . '/Auth.php';
require __DIR__ . '/Repository.php';

require __DIR__.'/Master.php';
require __DIR__.'/Attendance.php';

require __DIR__.'/Accounts.php';
require __DIR__.'/Portal.php';

require __DIR__.'/Certificates.php';
require __DIR__.'/TrainingTimer.php';
require __DIR__.'/Reports.php';
require __DIR__.'/PostTest.php';
require __DIR__.'/CertificateDocuments.php';
require __DIR__.'/PostTestDocuments.php';
