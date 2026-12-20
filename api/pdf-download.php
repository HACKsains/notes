<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — AUTHORIZED PDF / PRINT PREVIEW DOWNLOAD ENDPOINT
 * ==============================================================================
 */
define('ILMUNA_SKIP_GD_WAF_INTERSTITIAL', true);
require_once __DIR__ . '/../config.php';
require_once BASE_PATH . '/auth.php';
require_once BASE_PATH . '/includes/notulen-pdf.php';

requireRole(['admin', 'notulis', 'peserta']);

$uuid = trim((string)($_GET['uuid'] ?? ''));
if ($uuid === '') {
    http_response_code(400);
    exit('Parameter uuid wajib diisi.');
}

$pdo = getDBConnection();
$st = $pdo->prepare("SELECT * FROM notulen_dokumen WHERE uuid = ? LIMIT 1");
$st->execute([$uuid]);
$row = $st->fetch();
if (!$row) {
    http_response_code(404);
    exit('Dokumen notulen tidak ditemukan.');
}

// Ambil Kop Instansi tertaut (atau fallback ke Kop Default terbaru dari DB)
$instansi = [];
if (!empty($row['instansi_id'])) {
    $stIns = $pdo->prepare("SELECT * FROM identitas_instansi WHERE id = ? LIMIT 1");
    $stIns->execute([(int)$row['instansi_id']]);
    $instansi = $stIns->fetch() ?: [];
}
if (empty($instansi)) {
    $instansi = $pdo->query("SELECT * FROM identitas_instansi ORDER BY is_default DESC, id ASC LIMIT 1")->fetch() ?: [];
}

$pdfRel = trim((string)($row['pdf_path'] ?? ''));
$absPath = $pdfRel !== '' ? (BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($pdfRel, '/\\'))) : '';

// Cek apakah Kop Instansi baru saja diedit lebih baru dari berkas PDF cache (atau diminta ?refresh=1)
$forceRefresh = isset($_GET['refresh']) && $_GET['refresh'] === '1';
$kopUpdatedTs = !empty($instansi['updated_at']) ? (int)strtotime((string)$instansi['updated_at']) : 0;
$pdfMtime     = ($absPath !== '' && is_file($absPath)) ? (int)filemtime($absPath) : 0;
$needsRegen   = $forceRefresh || $absPath === '' || !is_file($absPath) || strtolower(pathinfo($absPath, PATHINFO_EXTENSION)) !== 'pdf' || ($kopUpdatedTs > 0 && $kopUpdatedTs > $pdfMtime);

if ($needsRegen) {
    $doc = json_decode((string)($row['structured_json'] ?? ''), true);
    if (is_array($doc)) {
        $targetFilename = ($pdfRel !== '' && strtolower(pathinfo($pdfRel, PATHINFO_EXTENSION)) === 'pdf')
            ? basename($pdfRel)
            : ('notulen_' . date('Ymd_His') . '_' . substr((string)$row['uuid'], 0, 8) . '.pdf');
        $targetAbs = NOTES_STORAGE_PDF . DIRECTORY_SEPARATOR . $targetFilename;
        $regen = notes_generate_notulen_pdf($doc, $instansi, $targetAbs);
        if (!empty($regen['success']) && is_file($targetAbs)) {
            $absPath = $targetAbs;
            $newRel = 'storage/pdf/' . $targetFilename;
            if ($newRel !== $pdfRel) {
                $pdo->prepare("UPDATE notulen_dokumen SET pdf_path = ? WHERE id = ?")->execute([$newRel, (int)$row['id']]);
            }
        }
    }
}

if ($absPath !== '' && is_file($absPath) && strtolower(pathinfo($absPath, PATHINFO_EXTENSION)) === 'pdf') {
    $safeName = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', (string)$row['judul']) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $safeName . '"');
    header('Content-Length: ' . filesize($absPath));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    readfile($absPath);
    exit;
}

// Render ulang HTML siap cetak / PDF on-the-fly jika Headless Chrome tidak tersedia
$doc = json_decode((string)($row['structured_json'] ?? ''), true);
if (!is_array($doc)) {
    http_response_code(500);
    exit('Data struktur notulen tidak valid.');
}
header('Content-Type: text/html; charset=utf-8');
echo notes_render_notulen_html($doc, $instansi);
