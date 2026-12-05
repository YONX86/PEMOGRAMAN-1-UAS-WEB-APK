<?php
require_once __DIR__ . '/../vendor/autoload.php';

function posttest_report_data(array $user, string $attemptId): ?array
{
    if (!preg_match('/^[A-Za-z0-9_.-]{1,32}$/', $attemptId)) {
        return null;
    }
    $q = db()->prepare(
        "SELECT a.id,a.session_id,a.personnel_id,a.started_at,a.submitted_at,a.score,a.max_score,a.status,a.answers_json,a.verification_note,
                s.training_date,s.training_time,s.material,s.payload AS session_payload,
                p.name AS participant_name,u.name AS unit_name
         FROM gjs_live_posttest_attempts a
         JOIN gjs_live_training_sessions s ON s.id=a.session_id
         JOIN gjs_live_personnel p ON p.id=a.personnel_id
         LEFT JOIN gjs_live_units u ON u.id=p.unit_id
         WHERE a.id=?"
    );
    $q->execute([$attemptId]);
    $row = $q->fetch();
    if (!$row) {
        return null;
    }

    $session = json_decode($row['session_payload'], true) ?: [];
    if ($user['role'] === 'member') {
        if (!hash_equals((string)($user['personnel_id'] ?? ''), (string)$row['personnel_id'])) {
            return null;
        }
    } elseif ($user['role'] === 'training') {
        if (!certificate_training_user_can_access($session, $user)) {
            return null;
        }
    } elseif ($user['role'] !== 'admin') {
        return null;
    }
    if (!in_array($row['status'], ['submitted', 'verified'], true)) {
        throw new RuntimeException('Hasil tes belum dikirim atau belum tersedia.');
    }

    $answerData = json_decode($row['answers_json'] ?: '{}', true) ?: [];
    $answers = is_array($answerData['answers'] ?? null) ? $answerData['answers'] : [];
    $duration = null;
    if ($row['started_at'] && $row['submitted_at']) {
        $zone = new DateTimeZone('Asia/Jakarta');
        $started = new DateTimeImmutable($row['started_at'], $zone);
        $submitted = new DateTimeImmutable($row['submitted_at'], $zone);
        $duration = max(0, $submitted->getTimestamp() - $started->getTimestamp());
    }

    return [
        'id' => (string)$row['id'],
        'session_id' => (string)$row['session_id'],
        'personnel_id' => (string)$row['personnel_id'],
        'participant_name' => (string)$row['participant_name'],
        'unit_name' => (string)($row['unit_name'] ?? ''),
        'material' => (string)$row['material'],
        'training_date' => (string)$row['training_date'],
        'training_time' => (string)$row['training_time'],
        'trainer' => (string)($session['pelatih'] ?? ''),
        'started_at' => (string)$row['started_at'],
        'submitted_at' => (string)$row['submitted_at'],
        'duration_seconds' => $duration,
        'answered_count' => count(array_filter($answers, function ($answer) {
            return is_string($answer) && trim($answer) !== '';
        })),
        'score' => $row['score'] === null ? null : (float)$row['score'],
        'max_score' => $row['max_score'] === null ? null : (float)$row['max_score'],
        'status' => (string)$row['status'],
        'verification_note' => (string)($row['verification_note'] ?? ''),
    ];
}

function posttest_result_rows(array $user, array $filters = []): array
{
    if (!in_array($user['role'], ['admin', 'training'], true)) {
        throw new RuntimeException('Rekap nilai tes hanya untuk Admin atau Training.');
    }
    $where = ["a.status IN ('submitted','verified')"];
    $params = [];
    foreach (['start' => '>=', 'end' => '<='] as $key => $operator) {
        if (empty($filters[$key])) {
            continue;
        }
        $date = (string)$filters[$key];
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new RuntimeException('Format tanggal filter tidak valid.');
        }
        $where[] = 's.training_date ' . $operator . ' ?';
        $params[] = $date;
    }
    if (!empty($filters['unit'])) {
        if (!ctype_digit((string)$filters['unit'])) {
            throw new RuntimeException('Filter unit tidak valid.');
        }
        $where[] = 'p.unit_id=?';
        $params[] = (int)$filters['unit'];
    }
    if (!empty($filters['material'])) {
        $material = trim((string)$filters['material']);
        if (strlen($material) > 190) {
            throw new RuntimeException('Filter materi terlalu panjang.');
        }
        $where[] = 's.material LIKE ?';
        $params[] = '%' . $material . '%';
    }

    $sql = "SELECT a.id,a.session_id,a.personnel_id,a.started_at,a.submitted_at,a.score,a.max_score,a.status,a.verification_note,
                   s.training_date,s.material,s.payload AS session_payload,p.name AS participant_name,u.name AS unit_name
            FROM gjs_live_posttest_attempts a
            JOIN gjs_live_training_sessions s ON s.id=a.session_id
            JOIN gjs_live_personnel p ON p.id=a.personnel_id
            LEFT JOIN gjs_live_units u ON u.id=p.unit_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY a.started_at DESC LIMIT 500";
    $q = db()->prepare($sql);
    $q->execute($params);
    $results = [];
    foreach ($q as $row) {
        $session = json_decode($row['session_payload'], true) ?: [];
        if ($user['role'] === 'training' && !certificate_training_user_can_access($session, $user)) {
            continue;
        }
        $results[] = [
            'id' => (string)$row['id'],
            'session_id' => (string)$row['session_id'],
            'personnel_id' => (string)$row['personnel_id'],
            'participant_name' => (string)$row['participant_name'],
            'unit_name' => (string)($row['unit_name'] ?? ''),
            'material' => (string)$row['material'],
            'training_date' => (string)$row['training_date'],
            'started_at' => (string)$row['started_at'],
            'submitted_at' => (string)$row['submitted_at'],
            'score' => $row['score'] === null ? null : (float)$row['score'],
            'max_score' => $row['max_score'] === null ? null : (float)$row['max_score'],
            'status' => (string)$row['status'],
            'verification_note' => (string)($row['verification_note'] ?? ''),
        ];
    }
    return $results;
}

function posttest_report_pdf(array $report): string
{
    $logoPath = ROOT_DIR . '/assets/gjs-logo.jpg';
    $logo = is_file($logoPath) ? 'data:image/jpeg;base64,' . base64_encode((string)file_get_contents($logoPath)) : '';
    $score = $report['score'] === null || $report['max_score'] === null
        ? 'Belum tersedia'
        : rtrim(rtrim(number_format((float)$report['score'], 2, '.', ''), '0'), '.') . ' / ' . rtrim(rtrim(number_format((float)$report['max_score'], 2, '.', ''), '0'), '.');
    $status = ($report['status'] ?? '') === 'verified' ? 'Terverifikasi' : 'Dikirim';
    $duration = gjs_report_duration_text($report['duration_seconds'] === null ? null : (int)$report['duration_seconds']);
    $rows = [
        ['Nomor hasil', $report['id']],
        ['Nama peserta', $report['participant_name']],
        ['EMP ID', $report['personnel_id']],
        ['Unit kerja', $report['unit_name'] ?: 'Belum tersedia'],
        ['Materi', $report['material']],
        ['Tanggal training', $report['training_date'] . ' ' . $report['training_time']],
        ['Trainer', $report['trainer'] ?: 'Belum tersedia'],
        ['Waktu mulai tes', $report['started_at']],
        ['Waktu kirim', $report['submitted_at']],
        ['Durasi pengerjaan', $duration],
        ['Jumlah jawaban tercatat', (string)$report['answered_count']],
        ['Nilai', $score],
        ['Status verifikasi', $status],
        ['Catatan verifikasi', $report['verification_note'] ?: 'Tidak ada catatan'],
    ];
    $table = '';
    foreach ($rows as [$label, $value]) {
        $table .= '<tr><th>' . esc($label) . '</th><td>' . nl2br(esc($value)) . '</td></tr>';
    }
    $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>@page{size:A4;margin:18mm}body{font-family:DejaVu Sans;color:#20364f;font-size:10pt}.head{text-align:center;border-bottom:2px solid #b89a52;padding-bottom:12px}.logo{height:54px}.title{font-size:18pt;color:#173c65;margin:10px 0 2px}.sub{color:#60748a;font-size:9pt}table{width:100%;border-collapse:collapse;margin-top:18px}th,td{border:1px solid #cbd5df;padding:8px;text-align:left;vertical-align:top}th{width:32%;background:#eef2f6}.note{margin-top:16px;padding:10px;background:#fff8e9;font-size:9pt}</style></head><body><header class="head"><img class="logo" src="' . $logo . '"><div><b>PT GLOBAL JASA SEJAHTERA</b></div><h1 class="title">LAPORAN HASIL POST-TEST</h1><div class="sub">Dibuat ' . esc(date('d/m/Y H:i')) . ' WIB</div></header><table>' . $table . '</table><p class="note">Laporan ini menampilkan nilai yang tercatat dan status verifikasi. Status kelulusan tidak ditentukan karena ambang kebijakan belum dikonfigurasi.</p></body></html>';
    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    $pdf = new \Dompdf\Dompdf($options);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();
    return $pdf->output();
}

function posttest_report_docx(array $report): string
{
    $score = $report['score'] === null || $report['max_score'] === null
        ? 'Belum tersedia'
        : rtrim(rtrim(number_format((float)$report['score'], 2, '.', ''), '0'), '.') . ' / ' . rtrim(rtrim(number_format((float)$report['max_score'], 2, '.', ''), '0'), '.');
    $status = ($report['status'] ?? '') === 'verified' ? 'Terverifikasi' : 'Dikirim';
    $duration = gjs_report_duration_text($report['duration_seconds'] === null ? null : (int)$report['duration_seconds']);
    $word = new \PhpOffice\PhpWord\PhpWord();
    $word->setDefaultFontName('Arial');
    $word->setDefaultFontSize(10);
    $section = $word->addSection(['paperSize' => 'A4', 'marginTop' => 850, 'marginBottom' => 850, 'marginLeft' => 900, 'marginRight' => 900]);
    $logoPath = ROOT_DIR . '/assets/gjs-logo.jpg';
    if (is_file($logoPath)) {
        $section->addImage($logoPath, ['width' => 45, 'height' => 45, 'alignment' => \PhpOffice\PhpWord\SimpleType\Jc::CENTER]);
    }
    $section->addText('PT GLOBAL JASA SEJAHTERA', ['bold' => true, 'size' => 14, 'color' => '1F3A64'], ['alignment' => 'center']);
    $section->addText('LAPORAN HASIL POST-TEST', ['bold' => true, 'size' => 16, 'color' => '1F3A64'], ['alignment' => 'center', 'spaceAfter' => 120]);
    $section->addText('Dibuat ' . date('d/m/Y H:i') . ' WIB', ['size' => 9, 'color' => '60748A'], ['alignment' => 'center', 'spaceAfter' => 240]);
    $table = $section->addTable(['borderSize' => 6, 'borderColor' => 'CBD5DF', 'cellMargin' => 100]);
    $fields = [
        'Nomor hasil' => $report['id'],
        'Nama peserta' => $report['participant_name'],
        'EMP ID' => $report['personnel_id'],
        'Unit kerja' => $report['unit_name'] ?: 'Belum tersedia',
        'Materi' => $report['material'],
        'Tanggal training' => $report['training_date'] . ' ' . $report['training_time'],
        'Trainer' => $report['trainer'] ?: 'Belum tersedia',
        'Waktu mulai tes' => $report['started_at'],
        'Waktu kirim' => $report['submitted_at'],
        'Durasi pengerjaan' => $duration,
        'Jumlah jawaban tercatat' => (string)$report['answered_count'],
        'Nilai' => $score,
        'Status verifikasi' => $status,
        'Catatan verifikasi' => $report['verification_note'] ?: 'Tidak ada catatan',
    ];
    foreach ($fields as $label => $value) {
        $table->addRow();
        $table->addCell(3300, ['bgColor' => 'EEF2F6'])->addText($label, ['bold' => true, 'color' => '1F3A64']);
        $table->addCell(6500)->addText((string)$value);
    }
    $section->addTextBreak(1);
    $section->addText('Status kelulusan tidak ditentukan karena ambang kebijakan belum dikonfigurasi.', ['italic' => true, 'size' => 9, 'color' => '60748A']);

    $path = tempnam(sys_get_temp_dir(), 'gjs-posttest-docx-');
    if ($path === false) {
        throw new RuntimeException('Dokumen sementara tidak dapat dibuat.');
    }
    try {
        \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($path);
        $content = file_get_contents($path);
        if ($content === false || $content === '') {
            throw new RuntimeException('Dokumen Word hasil tes kosong.');
        }
        return $content;
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
}
