<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — FOUNDATION VOICE / TRANSCRIPT TO STRUCTURED NOTULEN & PDF API
 * ==============================================================================
 * Menerima rekaman audio (MediaRecorder / upload file) dan/atau transkrip teks,
 * menjalankan python/pipeline.py (Conditional Table Engine), menyimpan ke DB,
 * dan langsung merender PDF A4 resmi via Headless Chrome.
 * ==============================================================================
 */
define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
require_once __DIR__ . '/../config.php';
require_once BASE_PATH . '/auth.php';
require_once BASE_PATH . '/includes/python-bridge.php';
require_once BASE_PATH . '/includes/notulen-pdf.php';

$user = requireRole(['admin', 'notulis']);

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    notes_json_response(false, 'Metode tidak diizinkan. Gunakan POST.', null, 405);
}

if (!notes_verify_csrf()) {
    notes_json_response(false, 'Token keamanan sesi tidak valid. Muat ulang halaman lalu coba kembali.', null, 403);
}

try {
    $pdo = getDBConnection();

    $judul        = trim((string)($_POST['judul'] ?? 'Notulen Rapat'));
    $tanggal      = trim((string)($_POST['tanggal_rapat'] ?? date('Y-m-d')));
    $waktuMulai   = trim((string)($_POST['waktu_mulai'] ?? date('H:i') . ' WIB'));
    $waktuSelesai = trim((string)($_POST['waktu_selesai'] ?? ''));
    $tempat       = trim((string)($_POST['tempat'] ?? 'Ruang Rapat'));
    $pimpinan     = trim((string)($_POST['pimpinan_rapat'] ?? 'Pimpinan Rapat'));
    $notulis      = trim((string)($_POST['notulis'] ?? ($user['nama_lengkap'] ?? 'Notulis')));
    $kategoriId   = (int)($_POST['kategori_id'] ?? 0);
    $instansiId   = (int)($_POST['instansi_id'] ?? 0);
    $transcriptTx = trim((string)($_POST['transcript_text'] ?? ''));
    $durasiDetik  = max(0, (int)($_POST['durasi_detik'] ?? 0));

    if ($judul === '') {
        $judul = 'Notulen Rapat ' . date('d/m/Y');
    }

    // Validasi & simpan berkas audio jika diunggah/direkam
    $savedAudioPath = '';
    $audioMeta = null;
    if (!empty($_FILES['audio_file']) && is_uploaded_file($_FILES['audio_file']['tmp_name'])) {
        $f = $_FILES['audio_file'];
        $maxBytes = NOTES_MAX_AUDIO_MB * 1024 * 1024;
        if ((int)$f['size'] > $maxBytes) {
            notes_json_response(false, 'Ukuran audio melebihi batas maksimal ' . NOTES_MAX_AUDIO_MB . ' MB.', null, 422);
        }
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        $allowedExt = ['webm', 'mp3', 'wav', 'm4a', 'mp4', 'ogg', 'flac'];
        if (!in_array($ext, $allowedExt, true)) {
            $ext = 'webm';
        }
        $subDir = NOTES_STORAGE_AUDIO . DIRECTORY_SEPARATOR . date('Y') . DIRECTORY_SEPARATOR . date('m');
        if (!is_dir($subDir)) {
            @mkdir($subDir, 0755, true);
        }
        $audioUid = notes_uuid_v4();
        $savedAudioPath = $subDir . DIRECTORY_SEPARATOR . $audioUid . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $savedAudioPath)) {
            notes_json_response(false, 'Gagal menyimpan berkas audio ke storage.', null, 500);
        }
        $audioMeta = [
            'sumber'       => trim((string)($_POST['sumber_audio'] ?? 'recorder')) === 'upload' ? 'upload' : 'recorder',
            'nama_asli'    => substr((string)$f['name'], 0, 200),
            'file_path'    => str_replace(BASE_PATH . DIRECTORY_SEPARATOR, '', $savedAudioPath),
            'mime_type'    => (string)($f['type'] ?: 'audio/webm'),
            'ukuran_byte'  => (int)$f['size'],
            'durasi_detik' => $durasiDetik,
        ];
    }

    if ($savedAudioPath === '' && $transcriptTx === '') {
        notes_json_response(false, 'Rekam suara, unggah file audio, atau isi transkrip rapat terlebih dahulu.', null, 422);
    }

    // Ambil kop instansi sesuai pilihan user (atau default aktif di DB)
    $instansi = [];
    if ($instansiId > 0) {
        $stIns = $pdo->prepare("SELECT * FROM identitas_instansi WHERE id = ? LIMIT 1");
        $stIns->execute([$instansiId]);
        $instansi = $stIns->fetch() ?: [];
    }
    if (empty($instansi)) {
        $instansi = $pdo->query("SELECT * FROM identitas_instansi ORDER BY is_default DESC, id ASC LIMIT 1")->fetch() ?: [];
    }
    if ($pimpinan === '' && !empty($instansi['pimpinan_nama'])) {
        $pimpinan = (string)$instansi['pimpinan_nama'];
    }
    if ($notulis === '' && !empty($instansi['notulis_default_nama'])) {
        $notulis = (string)$instansi['notulis_default_nama'];
    }
    $kategoriNama = 'Rapat Resmi';
    if ($kategoriId > 0) {
        $stK = $pdo->prepare("SELECT nama_kategori FROM notulen_kategori WHERE id = ?");
        $stK->execute([$kategoriId]);
        $kRow = $stK->fetch();
        if ($kRow) $kategoriNama = (string)$kRow['nama_kategori'];
    } else {
        $kategoriId = null;
    }

    $uuid = notes_uuid_v4();
    $nomorNotulen = 'NOT/' . date('Y/m') . '/' . strtoupper(substr($uuid, 0, 6));
    $jobUid = notes_uuid_v4();

    // Jalankan Pipeline Python (Transkripsi + Perapian EYD + Conditional Table Engine)
    $pyRes = notes_run_python_pipeline([
        'job_uid'    => $jobUid,
        'audio_path' => $savedAudioPath,
        'text'       => $transcriptTx,
        'metadata'   => [
            'judul'          => $judul,
            'nomor_notulen'  => $nomorNotulen,
            'hari_tanggal'   => $tanggal,
            'waktu_mulai'    => $waktuMulai,
            'waktu_selesai'  => $waktuSelesai,
            'tempat'         => $tempat,
            'pimpinan_rapat' => $pimpinan,
            'notulis'        => $notulis,
            'kategori'       => $kategoriNama,
        ],
    ]);

    if (empty($pyRes['success']) || empty($pyRes['document'])) {
        notes_json_response(false, 'Proses Python gagal: ' . ($pyRes['error'] ?? 'Kesalahan tidak diketahui'), $pyRes, 500);
    }

    $doc = $pyRes['document'];
    $hasTables = !empty($doc['has_tables']) ? 1 : 0;

    // Render PDF Resmi A4 via Headless Chrome
    $pdfFilename = 'notulen_' . date('Ymd_His') . '_' . substr($uuid, 0, 8) . '.pdf';
    $pdfAbsPath  = NOTES_STORAGE_PDF . DIRECTORY_SEPARATOR . $pdfFilename;
    $pdfRes      = notes_generate_notulen_pdf($doc, $instansi, $pdfAbsPath);
    $pdfRelPath  = !empty($pdfRes['success'])
        ? ('storage/pdf/' . $pdfFilename)
        : (!empty($pdfRes['html_path']) ? str_replace(BASE_PATH . DIRECTORY_SEPARATOR, '', $pdfRes['html_path']) : null);

    // Simpan hasil lengkap ke Basis Data
    $stmt = $pdo->prepare(
        "INSERT INTO notulen_dokumen
        (uuid, user_id, instansi_id, kategori_id, nomor_notulen, judul, tanggal_rapat, waktu_mulai, waktu_selesai, tempat, pimpinan_rapat, notulis,
         ringkasan_eksekutif, keputusan_json, penutup, has_tables, table_detection_reason, structured_json, raw_transcript, clean_transcript, status, pdf_path, pdf_content_hash)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'final', ?, ?)"
    );
    $structuredJson = json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt->execute([
        $uuid,
        (int)($user['id'] ?? 1),
        !empty($instansi['id']) ? (int)$instansi['id'] : null,
        $kategoriId,
        $nomorNotulen,
        $doc['metadata']['judul'] ?? $judul,
        $tanggal,
        $waktuMulai,
        $waktuSelesai,
        $tempat,
        $pimpinan,
        $notulis,
        $doc['ringkasan_eksekutif'] ?? '',
        json_encode($doc['keputusan'] ?? [], JSON_UNESCAPED_UNICODE),
        $doc['penutup'] ?? '',
        $hasTables,
        $doc['table_detection_reason'] ?? '',
        $structuredJson,
        $doc['transcript']['raw_text'] ?? $transcriptTx,
        $doc['transcript']['clean_text'] ?? '',
        $pdfRelPath,
        hash('sha256', $structuredJson),
    ]);
    $notulenId = (int)$pdo->lastInsertId();

    $audioId = null;
    if ($audioMeta !== null) {
        $stA = $pdo->prepare("INSERT INTO notulen_audio (notulen_id, sumber, nama_asli, file_path, mime_type, ukuran_byte, durasi_detik) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stA->execute([
            $notulenId,
            $audioMeta['sumber'],
            $audioMeta['nama_asli'],
            str_replace('\\', '/', $audioMeta['file_path']),
            $audioMeta['mime_type'],
            $audioMeta['ukuran_byte'],
            $audioMeta['durasi_detik'],
        ]);
        $audioId = (int)$pdo->lastInsertId();
    }

    // Simpan bagian pembahasan
    $stB = $pdo->prepare("INSERT INTO notulen_bagian (notulen_id, urutan, tipe, judul, narasi, poin_json) VALUES (?, ?, ?, ?, ?, ?)");
    foreach (($doc['sections'] ?? []) as $sec) {
        $stB->execute([
            $notulenId,
            (int)($sec['urutan'] ?? 1),
            (string)($sec['tipe'] ?? 'pembahasan'),
            (string)($sec['judul'] ?? 'Pembahasan'),
            (string)($sec['narasi'] ?? ''),
            json_encode($sec['poin'] ?? [], JSON_UNESCAPED_UNICODE),
        ]);
    }

    // Simpan tabel HANYA jika has_tables === true
    if ($hasTables === 1 && !empty($doc['tables'])) {
        $stT = $pdo->prepare("INSERT INTO notulen_tabel (notulen_id, urutan, tipe_tabel, judul_tabel, kolom_json, baris_json, catatan_bawah) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($doc['tables'] as $tbl) {
            $stT->execute([
                $notulenId,
                (int)($tbl['urutan'] ?? 1),
                (string)($tbl['tipe_tabel'] ?? 'matriks_umum'),
                (string)($tbl['judul'] ?? 'Tabel Data'),
                json_encode($tbl['kolom'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($tbl['baris'] ?? [], JSON_UNESCAPED_UNICODE),
                (string)($tbl['catatan_bawah'] ?? ''),
            ]);
        }
    }

    // Catat histori job Python
    $stJ = $pdo->prepare("INSERT INTO notulen_jobs (job_uid, notulen_id, audio_id, provider, stage, progress_pct, input_path, output_json_path, started_at, finished_at) VALUES (?, ?, ?, ?, 'completed', 100, ?, ?, ?, ?)");
    $now = date('Y-m-d H:i:s');
    $stJ->execute([
        $jobUid,
        $notulenId,
        $audioId,
        (string)($doc['provider']['structurer'] ?? 'rule'),
        $savedAudioPath !== '' ? str_replace('\\', '/', str_replace(BASE_PATH . DIRECTORY_SEPARATOR, '', $savedAudioPath)) : 'text_input',
        str_replace('\\', '/', str_replace(BASE_PATH . DIRECTORY_SEPARATOR, '', (string)$pyRes['output_path'])),
        $now,
        $now,
    ]);

    notes_json_response(true, $hasTables
        ? 'Notulen berhasil dirapikan lengkap dengan ' . count($doc['tables']) . ' tabel otomatis & siap cetak PDF.'
        : 'Notulen berhasil dirapikan dalam format narasi & poin bersih (tanpa tabel paksaan) & siap cetak PDF.', [
        'id'                     => $notulenId,
        'uuid'                   => $uuid,
        'nomor_notulen'          => $nomorNotulen,
        'judul'                  => $doc['metadata']['judul'] ?? $judul,
        'tanggal_rapat'          => $tanggal,
        'tempat'                 => $tempat,
        'notulis'                => $notulis,
        'nama_kategori'          => $kategoriNama,
        'status'                 => 'final',
        'has_tables'             => (bool)$hasTables,
        'jumlah_tabel'           => count($doc['tables'] ?? []),
        'table_detection_reason' => $doc['table_detection_reason'] ?? '',
        'pdf_ready'              => !empty($pdfRes['success']),
        'pdf_url'                => BASE_URL . '/api/pdf-download?uuid=' . urlencode($uuid),
    ]);
} catch (Throwable $e) {
    notes_json_response(false, 'Gagal memproses notulen: ' . $e->getMessage(), null, 500);
}
