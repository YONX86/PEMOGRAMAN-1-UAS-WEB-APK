<?php
require __DIR__ . '/../app/bootstrap.php';
header('Cache-Control: no-store');
$action=$_GET['action']??'';try{$user=current_user();}catch(Throwable $e){json_out(['error'=>'Koneksi database belum siap. Periksa MySQL dan config/database.php.'],503);}if(!$user)json_out(['error'=>'Silakan login terlebih dahulu.'],401);
$method=$_SERVER['REQUEST_METHOD'];
if($method!=='GET' && !csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN']??''))json_out(['error'=>'Sesi form kedaluwarsa. Muat ulang halaman.'],403);
function active_session_for(array $user,string $requested=''): ?array {
    $active=record_get('cfg','active');$id=$requested!==''?$requested:($active['sid']??'');
    if(!$id){$q=db()->query('SELECT id FROM gjs_live_training_sessions ORDER BY training_date DESC LIMIT 1');$id=$q->fetchColumn();}
    if(!$id)return null;$s=record_get('sessions',(string)$id);if(!$s||in_array($s['status']??'scheduled',['cancelled','postponed'],true))return null;
    if($user['role']==='member' && !in_array($user['personnel_id'],participants($s),true))return null;
    return ['id'=>(string)$id,'data'=>$s];
}
$created=[];
try {
    ensure_master_seed();
    if($action==='state' && $method==='GET'){
        if($user['role']==='admin')json_out(['state'=>state_data(),'master'=>master_data(),'user'=>$user,'portal'=>portal_data($user)]);
        if($user['role']==='training'){$all=state_data();$d=['sessions'=>$all['sessions'],'runs'=>$all['runs'],'att'=>[],'faces'=>[],'forms'=>[],'qs'=>[],'cfg'=>[],'photos'=>[]];json_out(['state'=>$d,'master'=>['members'=>[],'units'=>(object)[]],'user'=>$user,'portal'=>portal_data($user)]);}
        $active=active_session_for($user,(string)($_GET['session']??''));$d=['sessions'=>[],'att'=>[],'faces'=>[],'forms'=>[],'qs'=>[],'cfg'=>[],'photos'=>[],'runs'=>[]];
        if($active){$d['sessions'][$active['id']]=$active['data'];$d['cfg']['active']=['sid'=>$active['id']];$own=record_get('att',key_id($active['id'],$user['personnel_id']));if($own)$d['att'][key_id($active['id'],$user['personnel_id'])]=$own;}
        $master=master_data($user);$unit=$master['members'][0][2]??0;foreach(['default',(string)$unit] as $q){$v=record_get('qs',$q);if($v)$d['qs'][$q]=$v;}
        json_out(['state'=>$d,'master'=>$master,'user'=>$user,'portal'=>portal_data($user)]);
    }
    if($action==='certificates' && $method==='GET'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);json_out(['certificates'=>certificate_list()]);
    }
    if($action==='certificates-mine' && $method==='GET'){
        if($user['role']!=='member')json_out(['error'=>'Akses khusus anggota.'],403);
        $certificates=array_values(array_filter(certificate_list(),function($certificate)use($user){return ($certificate['mid']??'')===$user['personnel_id'];}));
        $certificates=array_map(function($certificate){return array_intersect_key($certificate,array_flip(['id','number','name','material','training_date','status','trainer','signer','created_at']));},$certificates);
        json_out(['certificates'=>$certificates]);
    }
    if($action==='certificate-create' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);json_out(['certificate'=>issue_certificate(read_json(),$user)]);
    }
    if($action==='certificate-revoke' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);$b=read_json();$q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='certificates' AND id=?");$q->execute([$b['id']??'']);$v=json_decode($q->fetchColumn()?:'null',true);if(!$v)throw new RuntimeException('Sertifikat tidak ditemukan.');$v['status']='revoked';$v['revoked_at']=date(DATE_ATOM);$q=db()->prepare("UPDATE gjs_live_settings SET payload=? WHERE collection='certificates' AND id=?");$q->execute([payload($v),$b['id']]);json_out(['ok'=>true]);
    }
    if($action==='accounts' && $method==='GET'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);$requests=[];foreach(db()->query("SELECT payload FROM gjs_live_settings WHERE collection='reset_requests'") as $r)$requests[]=json_decode($r['payload'],true);json_out(['accounts'=>account_list(),'requests'=>$requests]);
    }
    if($action==='account-reset' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);$b=read_json();$id=(int)($b['id']??0);
        if(($b['mode']??'')==='link')json_out(['token'=>create_reset_token($id)]);
        $password=$b['password']??'';if($password==='')$password='Gjs-'.bin2hex(random_bytes(7));db()->beginTransaction();try{account_password_replace($id,$password);db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}json_out(['ok'=>true,'identifier_id'=>$id,'replacement_password'=>$password,'self'=>$id===(int)$user['id']]);
    }
    if($action==='training-account' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);$b=read_json();$email=strtolower(trim($b['email']??''));$name=trim($b['name']??'');$password=$b['password']??'';
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190||strlen($name)<2||strlen($name)>190||strlen($password)<12||strlen($password)>128)throw new RuntimeException('Isi nama, email dan password minimal 12 karakter.');
        $q=db()->prepare("INSERT INTO gjs_live_users(identifier,name,password_hash,role,is_demo) VALUES(?,?,?,'training',0)");$q->execute([$email,$name,password_hash($password,PASSWORD_DEFAULT)]);json_out(['ok'=>true]);
    }
    if($action==='announcement' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);$b=read_json();$id=(string)($b['id']??'');if(!$id)$id='notice-'.bin2hex(random_bytes(10));if(strlen($id)>190)throw new RuntimeException('ID tidak valid.');json_out(['ok'=>true,'value'=>save_announcement($id,$b,$user)]);
    }
    if($action==='schedule-update' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);$b=read_json();change_training_schedule((string)($b['sid']??''),$b,$user);json_out(['ok'=>true]);
    }
    if($action==='training-action' && $method==='POST'){
        if(!in_array($user['role'],['admin','training'],true))json_out(['error'=>'Akses khusus Training.'],403);$b=read_json();json_out(['ok'=>true,'run'=>training_activity((string)($b['sid']??''),(string)($b['action']??''),(string)($b['note']??''),$user)]);
    }
    if($action==='timer-status' && $method==='GET'){
        if(!in_array($user['role'],['admin','training'],true))json_out(['error'=>'Akses khusus Admin atau Training.'],403);
        json_out(['timer'=>training_timer_status((string)($_GET['sid']??''))]);
    }
    if($action==='timer-action' && $method==='POST'){
        $b=read_json();json_out(['ok'=>true,'timer'=>training_timer_action((string)($b['sid']??''),(string)($b['action']??''),(string)($b['reason']??''),$user)]);
    }
    if($action==='report-export' && $method==='GET'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);
        $format=(string)($_GET['format']??'xlsx');
        if(!in_array($format,['xlsx','docx'],true))json_out(['error'=>'Format laporan tidak didukung.'],400);
        $filters=['start'=>$_GET['start']??'','end'=>$_GET['end']??''];
        $rows=gjs_report_rows($filters);
        if($format==='docx'){gjs_download_docx($rows);exit;}
        gjs_download_xlsx($rows);
        exit;
    }
    if($action==='posttest-start' && $method==='POST'){
        $b=read_json();json_out(posttest_start($user,(string)($b['sid']??'')));
    }
    if($action==='posttest-submit' && $method==='POST'){
        $b=read_json();json_out(posttest_submit($user,(string)($b['sid']??''),$b['answers']??[]));
    }
    if($action==='posttest-personal' && $method==='GET'){
        json_out(['attempts'=>posttest_personal($user,(string)($_GET['sid']??''))]);
    }
    if($action==='posttest-results' && $method==='GET'){
        if(!in_array($user['role'],['admin','training'],true))json_out(['error'=>'Rekap nilai tes hanya untuk Admin atau Training.'],403);
        $filters=['start'=>$_GET['start']??'','end'=>$_GET['end']??'','unit'=>$_GET['unit']??'','material'=>$_GET['material']??''];
        json_out(['results'=>posttest_result_rows($user,$filters)]);
    }
    if($action==='posttest-report' && $method==='GET'){
        $report=posttest_report_data($user,(string)($_GET['id']??''));
        if(!$report)json_out(['error'=>'Hasil tes tidak ditemukan atau Anda tidak berhak mengunduhnya.'],404);
        $format=(string)($_GET['format']??'pdf');
        if($format==='pdf'){
            send_private_attachment('GJS-Hasil-Tes-'.preg_replace('/[^A-Za-z0-9_.-]/','-', $report['id']).'.pdf','application/pdf',posttest_report_pdf($report));
        }elseif($format==='docx'){
            send_private_attachment('GJS-Hasil-Tes-'.preg_replace('/[^A-Za-z0-9_.-]/','-', $report['id']).'.docx','application/vnd.openxmlformats-officedocument.wordprocessingml.document',posttest_report_docx($report));
        }else{
            json_out(['error'=>'Format laporan hasil tes tidak didukung.'],400);
        }
        exit;
    }
    if($action==='posttest-package' && $method==='GET'){
        $report=posttest_report_data($user,(string)($_GET['id']??''));
        if(!$report)json_out(['error'=>'Hasil tes tidak ditemukan atau Anda tidak berhak mengunduhnya.'],404);
        if(!class_exists(ZipArchive::class))json_out(['error'=>'Ekstensi ZIP PHP belum aktif.'],503);
        $certificate=null;
        foreach(certificate_list() as $item){
            if(($item['sid']??'')===$report['session_id']&&($item['mid']??'')===$report['personnel_id']&&($item['status']??'')==='issued'){
                $certificate=certificate_authorized($user,(string)$item['id']);
                if($certificate&&($certificate['status']??'')==='issued')break;
                $certificate=null;
            }
        }
        if(!$certificate)json_out(['error'=>'Paket memerlukan sertifikat aktif untuk peserta dan sesi ini. Sertifikat belum tersedia atau telah dicabut.'],409);
        $path=tempnam(sys_get_temp_dir(),'gjs-posttest-package-');
        if($path===false)throw new RuntimeException('File sementara paket tidak dapat dibuat.');
        try{
            $archive=new ZipArchive();
            if($archive->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Paket ZIP tidak dapat dibuat.');
            try{
                $entries=[
                    'Sertifikat.pdf'=>certificate_pdf($certificate),
                    'Hasil-Tes.pdf'=>posttest_report_pdf($report),
                    'Hasil-Tes.docx'=>posttest_report_docx($report),
                ];
                foreach($entries as $name=>$content)if(!$archive->addFromString($name,$content))throw new RuntimeException('File '.$name.' gagal ditambahkan ke paket ZIP.');
            }catch(Throwable $e){
                $archive->close();
                throw $e;
            }
            if(!$archive->close())throw new RuntimeException('Paket ZIP gagal disimpan.');
            $content=file_get_contents($path);
            if($content===false||$content==='')throw new RuntimeException('Paket ZIP kosong.');
            send_private_attachment('GJS-Paket-Hasil-Tes-'.preg_replace('/[^A-Za-z0-9_.-]/','-', $report['id']).'.zip','application/zip',$content);
        }finally{
            if(is_file($path))unlink($path);
        }
        exit;
    }
    if($action==='certificate-download' && $method==='GET'){
        $certificate=certificate_authorized($user,(string)($_GET['id']??''));
        if(!$certificate)json_out(['error'=>'Sertifikat tidak ditemukan atau Anda tidak berhak mengunduhnya.'],403);
        if(($certificate['status']??'')!=='issued')json_out(['error'=>'Sertifikat dicabut dan tidak dapat diunduh sebagai sertifikat aktif.'],410);
        $pdf=certificate_pdf($certificate);
        send_private_attachment(preg_replace('/[^A-Za-z0-9_.-]/','-',($certificate['number']??'certificate')).'.pdf','application/pdf',$pdf);
        exit;
    }
    if($action==='photo' && $method==='GET'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);
        $file=$_GET['file']??'';if(!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/',$file))json_out(['error'=>'Foto tidak valid.'],400);
        $q=db()->prepare('SELECT mime FROM gjs_live_photos WHERE file_key=?');$q->execute([$file]);$mime=$q->fetchColumn();$path=ROOT_DIR.'/storage/photos/'.$file;
        if(!$mime || !is_file($path))json_out(['error'=>'Foto tidak ditemukan.'],404);header('Content-Type: '.$mime);header('X-Content-Type-Options: nosniff');readfile($path);exit;
    }
    if($action==='records' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);$b=read_json();$changes=$b['changes']??null;if(!is_array($changes)||count($changes)>100)json_out(['error'=>'Maksimal 100 perubahan per permintaan.'],400);
        $result=[];db()->beginTransaction();foreach($changes as $x){$c=$x['collection']??'';$id=(string)($x['id']??'');if(!empty($x['remove'])){delete_record($c,$id);$result[]=['collection'=>$c,'id'=>$id,'remove'=>true];}else{if(!is_array($x['value']??null))throw new RuntimeException('Data catatan tidak valid.');$v=save_record($c,$id,$x['value'],$user,$created);$result[]=['collection'=>$c,'id'=>$id,'value'=>$v];}}db()->commit();json_out(['changes'=>$result]);
    }
    if($action==='manual-attendance' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin. Gunakan form barcode untuk absensi tamu/manual.'],403);
        $b=read_json();if(!is_array($b['answers']??[]))throw new RuntimeException('Jawaban tidak valid.');
        json_out(record_manual_attendance((string)($b['sid']??''),(string)($b['name']??''),(string)($b['unit']??''),(string)($b['emp_id']??''),$b['answers']??[],!empty($b['image'])?(string)$b['image']:null,$user));
    }
    if($action==='session-link' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);$b=read_json();$sid=(string)($b['sid']??'');json_out(['token'=>session_public_token($sid)]);
    }
    if($action==='attendance' && $method==='POST'){
        if($user['role']!=='member')json_out(['error'=>'Gunakan kontrol absensi admin.'],403);$b=read_json();
        $active=active_session_for($user,(string)($b['sid']??''));if(!$active)json_out(['error'=>'Sesi tidak tersedia untuk anggota ini.'],400);
        if(!is_array($b['answers']??[]))throw new RuntimeException('Jawaban tidak valid.');
        $result=record_attendance($active['id'],$user['personnel_id'],$b['answers']??[],!empty($b['image'])?(string)$b['image']:null,$user);
        if($result['already'])json_out(['error'=>'Anda sudah tercatat hadir pada sesi ini.'],409);json_out($result);
    }
    if($action==='save-member' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);
        $b=read_json();$id=trim($b['id']??'');$name=trim($b['name']??'');$unitName=trim($b['unit']??'');$position=trim($b['position']??'Anggota');$password=$b['password']??'';
        if(!preg_match('/^[A-Za-z0-9_.@+-]{1,80}$/',$id)||strlen($name)<2||strlen($name)>190||strlen($unitName)<1||strlen($unitName)>190||strlen($position)>190)throw new RuntimeException('Isi ID, nama, unit, dan jabatan dengan benar.');
        if($password!=='' && (strlen($password)<12||strlen($password)>128))throw new RuntimeException('Password minimal 12 karakter.');
        db()->beginTransaction();
        $q=db()->prepare('SELECT id FROM gjs_live_units WHERE name=?');$q->execute([$unitName]);$unit=$q->fetchColumn();
        if($unit===false){$unit=(int)db()->query('SELECT COALESCE(MAX(id),-1)+1 FROM gjs_live_units')->fetchColumn();$q=db()->prepare('INSERT INTO gjs_live_units(id,name) VALUES(?,?)');$q->execute([$unit,$unitName]);}
        $q=db()->prepare('INSERT INTO gjs_live_personnel(id,name,unit_id,position) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),unit_id=VALUES(unit_id),position=VALUES(position)');$q->execute([$id,$name,$unit,$position]);
        if($password!==''){$q=db()->prepare("INSERT INTO gjs_live_users(identifier,name,password_hash,role,is_demo,personnel_id) VALUES(?,?,?,'member',0,?) ON DUPLICATE KEY UPDATE name=VALUES(name),password_hash=VALUES(password_hash),personnel_id=VALUES(personnel_id),active=1,auth_version=auth_version+1");$q->execute([$id,$name,password_hash($password,PASSWORD_DEFAULT),$id]);}
        db()->commit();json_out(['ok'=>true]);
    }
    if($action==='import-master' && $method==='POST'){
        if($user['role']!=='admin')json_out(['error'=>'Akses khusus admin.'],403);
        if(empty($_FILES['csv'])||$_FILES['csv']['error']!==UPLOAD_ERR_OK||$_FILES['csv']['size']>5*1024*1024)json_out(['error'=>'Pilih CSV master dengan ukuran maksimal 5 MB.'],400);
        $f=fopen($_FILES['csv']['tmp_name'],'r');$head=fgetcsv($f);if(!$head)throw new RuntimeException('CSV kosong.');$head[0]=preg_replace('/^\xEF\xBB\xBF/','',$head[0]);$head=array_map('trim',$head);$required=['ID','Nama','Unit','Jabatan'];foreach($required as $h)if(!in_array($h,$head,true))throw new RuntimeException('Header CSV harus ID,Nama,Unit,Jabatan.');$map=array_flip($head);$rows=[];
        while(($r=fgetcsv($f))!==false){if(count($r)===1&&trim($r[0])==='')continue;$v=[];foreach($required as $h)$v[$h]=trim($r[$map[$h]]??'');if(!$v['ID']||!$v['Nama']||!$v['Unit']||!preg_match('/^[A-Za-z0-9_.@+-]{1,80}$/',$v['ID']))throw new RuntimeException('Baris CSV memuat ID/nama/unit kosong atau ID terlalu panjang.');$rows[]=$v;if(count($rows)>20000)throw new RuntimeException('Maksimal 20.000 baris per impor.');}fclose($f);
        db()->beginTransaction();foreach($rows as $v){$q=db()->prepare('SELECT id FROM gjs_live_units WHERE name=?');$q->execute([$v['Unit']]);$unit=$q->fetchColumn();if($unit===false){$unit=(int)db()->query('SELECT COALESCE(MAX(id),-1)+1 FROM gjs_live_units')->fetchColumn();$q=db()->prepare('INSERT INTO gjs_live_units(id,name) VALUES(?,?)');$q->execute([$unit,$v['Unit']]);}$q=db()->prepare('INSERT INTO gjs_live_personnel(id,name,unit_id,position) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),unit_id=VALUES(unit_id),position=VALUES(position)');$q->execute([$v['ID'],$v['Nama'],$unit,$v['Jabatan']]);}db()->commit();json_out(['ok'=>true,'count'=>count($rows)]);
    }
    json_out(['error'=>'Endpoint tidak ditemukan.'],404);
} catch(Throwable $e){
    if(db()->inTransaction())db()->rollBack();foreach($created as $file)if(is_file($file))@unlink($file);error_log('[GJS TMS] '.$e->getMessage());
    if($e instanceof PDOException)json_out(['error'=>'Data gagal disimpan. Periksa koneksi MySQL, ID personel, dan sesi training.'],500);
    json_out(['error'=>$e->getMessage()],400);
}
