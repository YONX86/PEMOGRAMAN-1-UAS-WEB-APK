<?php
require_once __DIR__.'/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

function certificate_public_data(string $token): ?array {
    if(!preg_match('/^[a-f0-9]{64}$/',$token))return null;
    $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='cert_verify' AND id=?");
    $q->execute([hash('sha256',$token)]);$ref=json_decode($q->fetchColumn()?:'{}',true);
    if(empty($ref['id']))return null;
    $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='certificates' AND id=?");
    $q->execute([$ref['id']]);$certificate=json_decode($q->fetchColumn()?:'null',true);
    if(!$certificate)return null;
    return [
        'number'=>$certificate['number']??'',
        'name'=>$certificate['name']??'',
        'material'=>$certificate['material']??'',
        'training_date'=>$certificate['training_date']??'',
        'status'=>$certificate['status']??'revoked',
        'id'=>$ref['id'],
    ];
}

function certificate_authorized(array $user,string $certificateId): ?array {
    $q=db()->prepare("SELECT payload FROM gjs_live_settings WHERE collection='certificates' AND id=?");
    $q->execute([$certificateId]);$certificate=json_decode($q->fetchColumn()?:'null',true);
    if(!$certificate)return null;
    if($user['role']==='admin')return $certificate;
    if($user['role']==='member'){
        $person=$user['personnel_id']??'';
        if(($certificate['mid']??'')!==$person)return null;
        return $certificate;
    }
    if($user['role']==='training'){
        $session=record_get('sessions',(string)($certificate['sid']??''));
        if(!$session||!certificate_training_user_can_access($session,$user))return null;
        return $certificate;
    }
    return null;
}

function certificate_training_user_can_access(array $session,array $user): bool {
    $trainer=trim((string)($session['pelatih']??''));
    $name=trim((string)($user['name']??''));
    return $trainer!==''&&$name!==''&&hash_equals($trainer,$name);
}

function certificate_status_label(array $certificate): string {
    return ($certificate['status']??'')==='issued'?'Peserta pelatihan':'Sertifikat dicabut';
}

function certificate_pdf(array $certificate): string {
    $logo='file://'.str_replace('\\','/',ROOT_DIR.'/assets/gjs-logo.jpg');
    $options=new Options();$options->set('isRemoteEnabled',false);$options->set('defaultFont','DejaVu Sans');
    $qr=new QrCode(certificate_verification_url($certificate['token']));
    $png=(new PngWriter())->write($qr)->getString();
    $base64=base64_encode($png);
    $statusLabel=certificate_status_label($certificate);
    $qrCaption=trim((string)(cfg()['public_url']??''))!==''?'Pindai untuk verifikasi status sertifikat':'Verifikasi lokal · domain publik belum dikonfigurasi';
    $html='<!doctype html><html><head><meta charset="utf-8"><style>@page{size:A4 landscape;margin:10mm}body{font-family:DejaVu Sans;color:#163559}.paper{height:190mm;border:10px double #b89a52;padding:12mm;text-align:center;box-sizing:border-box}.logo{height:20mm}.name{font-size:28pt;font-weight:bold;margin:8mm 0 4mm;overflow-wrap:break-word}.material{font-size:18pt;font-weight:bold}.qr{height:25mm}.small{font-size:9pt}.signatures{width:100%;margin-top:5mm}.signatures td{width:50%;text-align:center;padding:0 12mm}.line{border-top:1px solid #163559;padding-top:2mm;margin-top:8mm}</style></head><body><div class="paper"><img class="logo" src="'.$logo.'"><h2>PT GLOBAL JASA SEJAHTERA</h2><h1>SERTIFIKAT PELATIHAN</h1><div class="small">'.esc($certificate['number']??'').'</div><p>Diberikan kepada</p><div class="name">'.esc($certificate['name']??'').'</div><p>'.esc($statusLabel).'</p><div class="material">'.esc($certificate['material']??'').'</div><p>Tanggal: '.esc($certificate['training_date']??'').'</p><table class="signatures"><tr><td><div class="line">'.esc($certificate['trainer']??'').'<br>Trainer</div></td><td><div class="line">'.esc($certificate['signer']??'').'<br>Pejabat Berwenang</div></td></tr></table><img class="qr" src="data:image/png;base64,'.esc($base64).'"><p class="small">'.esc($qrCaption).'</p></div></body></html>';
    $pdf=new Dompdf($options);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4','landscape');$pdf->render();return $pdf->output();
}

function certificate_verification_url(string $token): string {
    $base=trim((string)(cfg()['public_url']??''));
    if($base===''){
        $path=(string)(cfg()['base_url']??'');
        if($path===''||$path[0]!=='/'||strpbrk($path,'?#')!==false)throw new RuntimeException('Konfigurasi base_url tidak valid.');
        $base='http://localhost'.rtrim($path,'/');
    }else{
        $parts=parse_url($base);
        if(filter_var($base,FILTER_VALIDATE_URL)===false||!is_array($parts)||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])){
            throw new RuntimeException('Konfigurasi public_url harus berupa URL dasar HTTP(S) tanpa kredensial, query, atau fragment.');
        }
    }
    return rtrim($base,'/').'/sertifikat.php?token='.rawurlencode($token);
}

function send_private_attachment(string $filename,string $mime,string $content): void {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: '.$mime);
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Content-Length: '.strlen($content));
    echo $content;
}
