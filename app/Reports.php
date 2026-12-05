<?php
require_once __DIR__.'/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;

function gjs_report_duration_text(?int $seconds): string {
    if($seconds===null)return 'Belum tercatat';
    $seconds=max(0,$seconds);
    return sprintf('%02d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60);
}

function gjs_report_rows(array $filters=[]): array {
    $where=[];$params=[];
    if(!empty($filters['start'])){$where[]='s.training_date >= ?';$params[]=$filters['start'];}
    if(!empty($filters['end'])){$where[]='s.training_date <= ?';$params[]=$filters['end'];}
    $sql="SELECT s.id,s.training_date,s.training_time,s.material,u.name AS unit,s.payload
          FROM gjs_live_training_sessions s LEFT JOIN gjs_live_units u ON u.id=s.unit_id";
    if($where)$sql.=' WHERE '.implode(' AND ',$where).' ';
    $sql.=' ORDER BY s.training_date DESC,s.training_time DESC';
    $q=db()->prepare($sql);$q->execute($params);
    $rows=[];
    foreach($q as $r){
        $payload=json_decode($r['payload'],true)?:[];
        $att=db()->prepare('SELECT status,COUNT(*) n FROM gjs_live_attendance WHERE session_id=? GROUP BY status');
        $att->execute([$r['id']]);$counts=[];foreach($att as $a)$counts[$a['status']]=(int)$a['n'];
        $present=$counts['H']??0;$total=array_sum($counts);
        $start=$payload['mulai']['t']??null;$finish=$payload['selesai']['t']??null;
        $duration=null;
        if($start&&$finish){
            $finishTimestamp=(new DateTimeImmutable($finish))->getTimestamp();
            $startTimestamp=(new DateTimeImmutable($start))->getTimestamp();
            $duration=max(0,$finishTimestamp-$startTimestamp);
        }
        $rows[]=[
            'id'=>$r['id'],'date'=>$r['training_date'],'time'=>$r['training_time'],
            'material'=>$r['material'],'unit'=>$r['unit']??'',
            'trainer'=>$payload['pelatih']??'','location'=>$payload['lokasi']??'',
            'status'=>$payload['status']??'scheduled','present'=>$present,'not_present'=>max(0,$total-$present),
            'attendance_percent'=>$total?round($present/$total*100,2):null,'duration_seconds'=>$duration,
        ];
    }
    return $rows;
}

function gjs_download_xlsx(array $rows): void {
    $book=new Spreadsheet();
    $sheet=$book->getActiveSheet();
    $sheet->setTitle('Rekap Training');
    $headers=['ID Sesi','Tanggal','Jam','Materi','Unit','Trainer','Lokasi','Status','Hadir','Tidak Hadir','Persentase','Durasi Detik'];
    $sheet->fromArray([$headers],null,'A1');
    $sheet->getStyle('A1:L1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFF');
    $sheet->getStyle('A1:L1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('1F3A64');
    $r=2;
    foreach($rows as $row){
        $values=[$row['id'],$row['date'],$row['time'],$row['material'],$row['unit'],$row['trainer'],$row['location'],$row['status'],$row['present'],$row['not_present'],$row['attendance_percent'],$row['duration_seconds']];
        foreach($values as $index=>$value){
            $cell=Coordinate::stringFromColumnIndex($index+1).$r;
            if($index===1&&is_string($value)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)){
                $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
                $sheet->setCellValue($cell,$date?Date::PHPToExcel($date):$value);
            }elseif($index===10&&$value!==null){
                $sheet->setCellValue($cell,(float)$value);
            }elseif($index===11&&$value!==null){
                $sheet->setCellValue($cell,max(0,(int)$value)/86400);
            }elseif(is_string($value)){
                $sheet->setCellValueExplicit($cell,$value,DataType::TYPE_STRING);
            }else{
                $sheet->setCellValue($cell,$value);
            }
        }
        $r++;
    }
    foreach(range('A','L') as $c)$sheet->getColumnDimension($c)->setAutoSize(true);
    $sheet->setAutoFilter('A1:L'.max(1,$r-1));$sheet->freezePane('A2');
    if($r>2){
        $sheet->getStyle('B2:B'.($r-1))->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $sheet->getStyle('K2:K'.($r-1))->getNumberFormat()->setFormatCode('0.00"%"');
        $sheet->getStyle('L2:L'.($r-1))->getNumberFormat()->setFormatCode('[h]:mm:ss');
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="GJS_Rekap_Training.xlsx"');
    header('Cache-Control: no-store');
    (new Xlsx($book))->save('php://output');
}

function gjs_download_docx(array $rows): void {
    $phpWord=new PhpWord();
    $section=$phpWord->addSection(['orientation'=>'landscape','pageSizeW'=>16838,'pageSizeH'=>11906]);
    $section->addText('PT GLOBAL JASA SEJAHTERA',['bold'=>true,'size'=>16]);
    $section->addText('Laporan Rekapitulasi Training',['bold'=>true,'size'=>14]);
    $section->addText('Tanggal pembuatan: '.date('d/m/Y H:i').' WIB');
    $table=$section->addTable(['borderSize'=>6,'borderColor'=>'1F3A64','cellMargin'=>80]);
    $table->addRow();
    foreach(['Tanggal','Materi','Unit','Trainer','Status','Hadir','Tidak Hadir','Persentase','Durasi'] as $h)$table->addCell(1400)->addText($h,['bold'=>true]);
    foreach($rows as $row){
        $table->addRow();
        $dur=gjs_report_duration_text($row['duration_seconds']===null?null:(int)$row['duration_seconds']);
        foreach([$row['date'],$row['material'],$row['unit'],$row['trainer'],$row['status'],$row['present'],$row['not_present'],$row['attendance_percent']===null?'Belum tersedia':$row['attendance_percent'].'%',$dur] as $v)$table->addCell(1400)->addText((string)$v);
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="GJS_Laporan_Training.docx"');
    header('Cache-Control: no-store');
    IOFactory::createWriter($phpWord,'Word2007')->save('php://output');
}
