<?php
declare(strict_types=1);

$root=dirname(__DIR__);
define('ROOT_DIR',$root);
$testConfig=['base_url'=>'/gjs-tms','public_url'=>''];
function cfg(): array { global $testConfig; return $testConfig; }
function esc($value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }

require $root.'/app/Reports.php';
require $root.'/app/CertificateDocuments.php';
require $root.'/app/PostTestDocuments.php';

function assert_true(bool $condition,string $message): void {
    if(!$condition)throw new RuntimeException($message);
}

$rows=[[
    'id'=>'=HYPERLINK("https://example.invalid","x")',
    'date'=>'2026-12-01',
    'time'=>'09:00',
    'material'=>'Safety',
    'unit'=>'Operations',
    'trainer'=>'Trainer',
    'location'=>'Room 1',
    'status'=>'completed',
    'present'=>3,
    'not_present'=>1,
    'attendance_percent'=>75.0,
    'duration_seconds'=>90061,
]];

$files=[];
try {
    ob_start();
    gjs_download_xlsx($rows);
    $xlsx=ob_get_clean();
    $xlsxPath=tempnam(sys_get_temp_dir(),'gjs-xlsx-');
    $files[]=$xlsxPath;
    file_put_contents($xlsxPath,$xlsx);
    $book=\PhpOffice\PhpSpreadsheet\IOFactory::load($xlsxPath);
    $sheet=$book->getActiveSheet();
    assert_true($sheet->getCell('A2')->getDataType()===\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,'Untrusted XLSX text must stay a string.');
    assert_true($sheet->getCell('A2')->getValue()===$rows[0]['id'],'Untrusted XLSX text changed unexpectedly.');
    assert_true($sheet->getStyle('L2')->getNumberFormat()->getFormatCode()==='[h]:mm:ss','Duration must use elapsed-time formatting.');
    assert_true(abs((float)$sheet->getCell('L2')->getValue()-(90061/86400))<0.00000001,'XLSX duration value is incorrect.');

    ob_start();
    gjs_download_docx($rows);
    $docx=ob_get_clean();
    $docxPath=tempnam(sys_get_temp_dir(),'gjs-docx-');
    $files[]=$docxPath;
    file_put_contents($docxPath,$docx);
    $zip=new ZipArchive();
    assert_true($zip->open($docxPath)===true,'DOCX must be a valid ZIP package.');
    $document=$zip->getFromName('word/document.xml');
    $zip->close();
    assert_true(is_string($document)&&strpos($document,'25:01:01')!==false,'DOCX duration must preserve hours over 24.');

    assert_true(certificate_status_label(['status'=>'issued'])==='Peserta pelatihan','Issued certificate label is incorrect.');
    assert_true(certificate_status_label(['status'=>'revoked'])==='Sertifikat dicabut','Revoked certificate label is incorrect.');
    assert_true(certificate_training_user_can_access(['pelatih'=>'Trainer'],['name'=>'Trainer']),'Assigned trainer access should be allowed.');
    assert_true(!certificate_training_user_can_access(['pelatih'=>'Trainer'],['name'=>'Other Trainer']),'Unassigned trainer access should be denied.');
    $_SERVER['HTTP_HOST']='attacker.invalid';
    assert_true(certificate_verification_url(str_repeat('a',64))==='http://localhost/gjs-tms/sertifikat.php?token='.str_repeat('a',64),'Certificate QR must not trust the request Host header when public_url is unset.');
    $testConfig['public_url']='https://training.example.test/gjs-tms/';
    assert_true(certificate_verification_url(str_repeat('b',64))==='https://training.example.test/gjs-tms/sertifikat.php?token='.str_repeat('b',64),'Certificate QR must use the configured public URL.');
    $testConfig['public_url']='https://user:secret@training.example.test/gjs-tms';
    try {
        certificate_verification_url(str_repeat('c',64));
        throw new RuntimeException('Certificate QR must reject credentials embedded in public_url.');
    } catch (RuntimeException $error) {
        assert_true(strpos($error->getMessage(),'public_url')!==false,'Invalid public_url must fail explicitly.');
    }
    $testConfig['public_url']='';
    $pdf=certificate_pdf([
        'token'=>str_repeat('a',64),
        'number'=>'GJS/TMS/2026/000001',
        'name'=>'Peserta Uji',
        'material'=>'Safety',
        'training_date'=>'2026-12-01',
        'trainer'=>'Trainer',
        'signer'=>'Pejabat',
        'status'=>'issued',
    ]);
    assert_true(strpos($pdf,'%PDF-')===0&&strlen($pdf)>1000,'Certificate renderer must generate a non-empty PDF.');
    $report=[
        'id'=>'pt-0123456789abcdef0123456789ab',
        'session_id'=>'session-test',
        'personnel_id'=>'EMP-100',
        'participant_name'=>'Peserta Uji',
        'unit_name'=>'Operasional',
        'material'=>'Keselamatan Kerja',
        'training_date'=>'2026-12-01',
        'training_time'=>'09:00',
        'trainer'=>'Trainer Uji',
        'started_at'=>'2026-12-01 09:00:00',
        'submitted_at'=>'2026-12-01 10:01:01',
        'duration_seconds'=>3661,
        'answered_count'=>4,
        'score'=>42.5,
        'max_score'=>50.0,
        'status'=>'submitted',
        'verification_note'=>'',
    ];
    $testPdf=posttest_report_pdf($report);
    assert_true(strpos($testPdf,'%PDF-')===0&&strlen($testPdf)>1000,'Post-test renderer must generate a non-empty PDF.');
    $testDocx=posttest_report_docx($report);
    $testDocxPath=tempnam(sys_get_temp_dir(),'gjs-posttest-docx-');
    $files[]=$testDocxPath;
    file_put_contents($testDocxPath,$testDocx);
    $testZip=new ZipArchive();
    assert_true($testZip->open($testDocxPath)===true,'Post-test DOCX must be a valid ZIP package.');
    $testDocument=$testZip->getFromName('word/document.xml');
    $testZip->close();
    assert_true(is_string($testDocument)&&strpos($testDocument,'Peserta Uji')!==false&&strpos($testDocument,'42.5')!==false,'Post-test DOCX must contain the selected participant and score.');
    echo "PASS: XLSX/DOCX reporting; certificate and post-test documents; certificate QR ignores Host and validates public_url.\n";
} finally {
    foreach($files as $file)if(is_file($file))unlink($file);
}
