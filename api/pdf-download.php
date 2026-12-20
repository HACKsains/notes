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

$pdfRel = trim((string)($row['pdf_path'] ?? ''));
$absPath = $pdfRel !== '' ? (BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($pdfRel, '/\\'))) : '';

if ($absPath !== '' && is_file($absPath) && strtolower(pathinfo($absPath, PATHINFO_EXTENSION)) === 'pdf') {
    $safeName = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', (string)$row['judul']) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $safeName . '"');
    header('Content-Length: ' . filesize($absPath));
    readfile($absPath);
    exit;
}

// Render ulang HTML siap cetak / PDF on-the-fly jika file PDF cache belum ada
$doc = json_decode((string)($row['structured_json'] ?? ''), true);
if (!is_array($doc)) {
    http_response_code(500);
    exit('Data struktur notulen tidak valid.');
}
$instansi = $pdo->query("SELECT * FROM identitas_instansi ORDER BY is_default DESC, id ASC LIMIT 1")->fetch() ?: [];
header('Content-Type: text/html; charset=utf-8');
echo notes_render_notulen_html($doc, $instansi);
