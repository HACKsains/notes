<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — OFFICIAL A4 PDF RENDERER (ADAPTIVE CONDITIONAL TABLE ENGINE)
 * ==============================================================================
 * Merender JSON NotulenDocumentSchema v1.0 menjadi HTML/CSS A4 siap cetak PDF
 * melalui Headless Chrome/Chromium (includes/headless-pdf-helper.php).
 *
 * ATURAN UTAMA:
 * - Jika $doc['has_tables'] === true & !empty($doc['tables']):
 *     Render tabel resmi berheader Lumina Navy (#1D3B5E) & zebra stripe.
 * - Jika $doc['has_tables'] === false atau $doc['tables'] kosong:
 *     TIDAK merender tabel paksaan; dokumen tampil sebagai narasi & poin bersih!
 * ==============================================================================
 */

if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/headless-pdf-helper.php';

function notes_pdf_esc($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function notes_render_notulen_html(array $doc, array $instansi = []) {
    $meta     = isset($doc['metadata']) && is_array($doc['metadata']) ? $doc['metadata'] : [];
    $sections = isset($doc['sections']) && is_array($doc['sections']) ? $doc['sections'] : [];
    $tables   = (!empty($doc['has_tables']) && isset($doc['tables']) && is_array($doc['tables'])) ? $doc['tables'] : [];
    $keputusan = isset($doc['keputusan']) && is_array($doc['keputusan']) ? $doc['keputusan'] : [];
    $peserta  = isset($meta['peserta']) && is_array($meta['peserta']) ? $meta['peserta'] : [];

    $namaInstansi = trim((string)($instansi['nama_instansi'] ?? ''));
    $subKop       = trim((string)($instansi['sub_judul_kop'] ?? ''));
    $alamatKop    = trim((string)($instansi['alamat'] ?? ''));
    $kontakKop    = trim((string)($instansi['kontak'] ?? ''));
    $kotaTtd      = trim((string)($instansi['kota_ttd'] ?? ''));

    $logoDataUri = '';
    $logoCandidates = [
        !empty($instansi['logo_path']) ? (BASE_PATH . '/' . ltrim((string)$instansi['logo_path'], '/')) : '',
        BASE_PATH . '/assets/images/logo.png',
    ];
    foreach ($logoCandidates as $lc) {
        if ($lc && is_file($lc)) {
            $ext = strtolower(pathinfo($lc, PATHINFO_EXTENSION));
            $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'png' => 'image/png'];
            $mime = $mimeMap[$ext] ?? 'image/png';
            $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($lc));
            break;
        }
    }

    $judul         = trim((string)($meta['judul'] ?? 'NOTULEN RAPAT'));
    $nomorNotulen  = trim((string)($meta['nomor_notulen'] ?? '-'));
    $hariTanggal   = trim((string)($meta['hari_tanggal'] ?? date('d F Y')));
    $waktuMulai    = trim((string)($meta['waktu_mulai'] ?? ''));
    $waktuSelesai  = trim((string)($meta['waktu_selesai'] ?? ''));
    $waktuGabung   = trim($waktuMulai . ($waktuSelesai !== '' ? ' – ' . $waktuSelesai : '')) ?: '-';
    $tempat        = trim((string)($meta['tempat'] ?? '-'));
    $metaPimpinan  = trim((string)($meta['pimpinan_rapat'] ?? ''));
    $pimpinan      = ($metaPimpinan !== '' && !in_array(strtolower($metaPimpinan), ['pimpinan rapat', 'kepala sekolah'], true))
        ? $metaPimpinan
        : (trim((string)($instansi['pimpinan_nama'] ?? '')) ?: ($metaPimpinan !== '' ? $metaPimpinan : 'Pimpinan Rapat'));
    $pimpinanJab   = trim((string)($instansi['pimpinan_jabatan'] ?? 'Pimpinan Rapat'));
    $pimpinanNip   = trim((string)($instansi['pimpinan_nip'] ?? ''));
    $metaNotulis   = trim((string)($meta['notulis'] ?? ''));
    $notulis       = ($metaNotulis !== '' && !in_array(strtolower($metaNotulis), ['notulis', 'notulis rapat'], true))
        ? $metaNotulis
        : (trim((string)($instansi['notulis_default_nama'] ?? '')) ?: ($metaNotulis !== '' ? $metaNotulis : 'Notulis'));
    $notulisJab    = trim((string)($instansi['notulis_default_jabatan'] ?? 'Notulis Rapat'));
    $notulisNip    = trim((string)($instansi['notulis_default_nip'] ?? ''));
    $ttdTanggalLine = ($kotaTtd !== '' ? ($kotaTtd . ', ') : '') . $hariTanggal;
    $kategori      = trim((string)($meta['kategori'] ?? 'Rapat Resmi'));
    $ringkasan     = trim((string)($doc['ringkasan_eksekutif'] ?? ''));
    $penutup       = trim((string)($doc['penutup'] ?? ''));

    ob_start();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title><?php echo notes_pdf_esc($judul); ?></title>
<style>
    @page {
        size: A4 portrait;
        margin: 16mm 16mm 18mm 16mm;
    }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        padding: 0;
        font-family: 'Segoe UI', 'Plus Jakarta Sans', Arial, sans-serif;
        font-size: 10.5pt;
        line-height: 1.55;
        color: #1E293B;
        background: #FFFFFF;
    }
    /* KOP SURAT RESMI LUMINA NAVY + TEAL */
    .kop-wrap {
        display: flex;
        align-items: center;
        gap: 14px;
        padding-bottom: 10px;
        border-bottom: 3px solid #1D3B5E;
        position: relative;
        margin-bottom: 14px;
    }
    .kop-wrap::after {
        content: '';
        position: absolute;
        left: 0;
        right: 0;
        bottom: -6px;
        height: 1.5px;
        background: #0D7A87;
    }
    .kop-logo {
        width: 58px;
        height: 58px;
        object-fit: contain;
        flex-shrink: 0;
    }
    .kop-text {
        flex: 1;
        text-align: center;
    }
    .kop-instansi {
        font-size: 14pt;
        font-weight: 800;
        color: #1D3B5E;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        margin: 0;
    }
    .kop-sub {
        font-size: 10pt;
        font-weight: 700;
        color: #0D7A87;
        margin: 2px 0;
    }
    .kop-meta {
        font-size: 8.5pt;
        color: #64748B;
        margin: 0;
    }

    /* BANNER JUDUL NOTULEN */
    .doc-banner {
        background: linear-gradient(135deg, #1D3B5E 0%, #0D7A87 100%);
        color: #FFFFFF;
        padding: 11px 16px;
        border-radius: 8px;
        margin: 14px 0 12px 0;
    }
    .doc-banner-kicker {
        font-size: 8pt;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: #BAE6FD;
        font-weight: 700;
        margin: 0 0 3px 0;
    }
    .doc-banner-title {
        font-size: 13pt;
        font-weight: 800;
        margin: 0;
        line-height: 1.3;
    }

    /* METADATA RAPAT 2 KOLOM (BUKAN TABEL DATA ISI) */
    .meta-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 6px 18px;
        background: #F8FAFC;
        border: 1px solid #E2E8F0;
        border-left: 4px solid #0D7A87;
        border-radius: 6px;
        padding: 10px 14px;
        margin-bottom: 14px;
        font-size: 9.5pt;
    }
    .meta-row {
        display: flex;
        gap: 6px;
    }
    .meta-label {
        width: 108px;
        flex-shrink: 0;
        font-weight: 700;
        color: #1D3B5E;
    }
    .meta-val {
        color: #334155;
        flex: 1;
    }

    /* RINGKASAN EKSEKUTIF */
    .summary-box {
        background: #F0FDFA;
        border: 1px solid #99F6E4;
        border-radius: 6px;
        padding: 10px 14px;
        margin-bottom: 14px;
    }
    .summary-label {
        font-size: 8.5pt;
        font-weight: 800;
        color: #0D7A87;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        margin-bottom: 4px;
    }
    .summary-box p {
        margin: 0;
        text-align: justify;
    }

    /* SEKSI PEMBAHASAN */
    .sec-block {
        margin-bottom: 13px;
    }
    .sec-heading {
        font-size: 11pt;
        font-weight: 800;
        color: #1D3B5E;
        border-bottom: 1.5px solid #E2E8F0;
        padding-bottom: 3px;
        margin: 0 0 7px 0;
    }
    .sec-heading span {
        color: #0D7A87;
    }
    .sec-narasi {
        margin: 0 0 6px 0;
        text-align: justify;
    }
    .sec-list {
        margin: 4px 0 0 0;
        padding-left: 20px;
    }
    .sec-list li {
        margin-bottom: 4px;
        text-align: justify;
    }

    /* TABEL KONDISIONAL RESMI (HANYA DIRENDER BILA has_tables === true) */
    .tbl-block {
        margin: 14px 0;
    }
    .tbl-title {
        font-size: 10.5pt;
        font-weight: 800;
        color: #1D3B5E;
        margin: 0 0 6px 0;
    }
    table.notulen-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 9.2pt;
        margin-bottom: 4px;
    }
    table.notulen-table thead {
        display: table-header-group;
    }
    table.notulen-table th {
        background: #1D3B5E;
        color: #FFFFFF;
        font-weight: 700;
        text-align: left;
        padding: 7px 9px;
        border: 1px solid #1D3B5E;
    }
    table.notulen-table td {
        padding: 6.5px 9px;
        border: 1px solid #CBD5E1;
        vertical-align: top;
    }
    table.notulen-table tbody tr:nth-child(even) td {
        background: #F8FAFC;
    }
    .tbl-note {
        font-size: 8.3pt;
        color: #64748B;
        font-style: italic;
        margin: 2px 0 0 0;
    }

    /* KEPUTUSAN RAPAT */
    .decision-box {
        background: #FFFBEB;
        border: 1px solid #FDE68A;
        border-left: 4px solid #F59E0B;
        border-radius: 6px;
        padding: 10px 14px;
        margin: 12px 0;
    }
    .decision-box h4 {
        margin: 0 0 6px 0;
        color: #92400E;
        font-size: 10pt;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .decision-box ol {
        margin: 0;
        padding-left: 18px;
    }
    .decision-box li {
        margin-bottom: 4px;
    }

    /* PENUTUP & TANDA TANGAN */
    .closing-text {
        margin: 12px 0 18px 0;
        text-align: justify;
    }
    .ttd-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 30px;
        margin-top: 18px;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .ttd-col {
        text-align: center;
        font-size: 9.8pt;
    }
    .ttd-space {
        height: 56px;
    }
    .ttd-name {
        font-weight: 800;
        color: #0F1D2F;
        text-decoration: underline;
    }
    .ttd-nip {
        font-size: 8.8pt;
        color: #475569;
    }
    .doc-footer {
        margin-top: 22px;
        padding-top: 8px;
        border-top: 1px dashed #CBD5E1;
        font-size: 8pt;
        color: #64748B;
        display: flex;
        justify-content: space-between;
    }
</style>
</head>
<body>
    <!-- KOP INSTANSI -->
    <div class="kop-wrap">
        <?php if ($logoDataUri !== ''): ?>
            <img src="<?php echo $logoDataUri; ?>" alt="Logo" class="kop-logo">
        <?php endif; ?>
        <div class="kop-text">
            <h1 class="kop-instansi"><?php echo notes_pdf_esc($namaInstansi); ?></h1>
            <?php if ($subKop !== ''): ?><div class="kop-sub"><?php echo notes_pdf_esc($subKop); ?></div><?php endif; ?>
            <p class="kop-meta">
                <?php echo notes_pdf_esc(trim($alamatKop . ($alamatKop !== '' && $kontakKop !== '' ? ' · ' : '') . $kontakKop)); ?>
            </p>
        </div>
    </div>

    <!-- BANNER JUDUL -->
    <div class="doc-banner">
        <div class="doc-banner-kicker">NOTULEN RAPAT RESMI · <?php echo notes_pdf_esc($kategori); ?></div>
        <div class="doc-banner-title"><?php echo notes_pdf_esc($judul); ?></div>
    </div>

    <!-- METADATA RAPAT -->
    <div class="meta-grid">
        <div class="meta-row"><span class="meta-label">Nomor Notulen</span><span class="meta-val">: <?php echo notes_pdf_esc($nomorNotulen); ?></span></div>
        <div class="meta-row"><span class="meta-label">Hari / Tanggal</span><span class="meta-val">: <?php echo notes_pdf_esc($hariTanggal); ?></span></div>
        <div class="meta-row"><span class="meta-label">Waktu</span><span class="meta-val">: <?php echo notes_pdf_esc($waktuGabung); ?></span></div>
        <div class="meta-row"><span class="meta-label">Tempat / Media</span><span class="meta-val">: <?php echo notes_pdf_esc($tempat); ?></span></div>
        <div class="meta-row"><span class="meta-label">Pimpinan Rapat</span><span class="meta-val">: <?php echo notes_pdf_esc($pimpinan); ?></span></div>
        <div class="meta-row"><span class="meta-label">Notulis</span><span class="meta-val">: <?php echo notes_pdf_esc($notulis); ?></span></div>
    </div>

    <?php if ($ringkasan !== ''): ?>
    <div class="summary-box">
        <div class="summary-label">Ringkasan Eksekutif</div>
        <p><?php echo nl2br(notes_pdf_esc($ringkasan)); ?></p>
    </div>
    <?php endif; ?>

    <!-- BAGIAN PEMBAHASAN (NARASI & POIN BERSIH) -->
    <?php foreach ($sections as $idx => $sec): ?>
    <div class="sec-block">
        <h2 class="sec-heading"><span><?php echo (int)($idx + 1); ?>.</span> <?php echo notes_pdf_esc($sec['judul'] ?? 'Pembahasan'); ?></h2>
        <?php if (!empty($sec['narasi'])): ?>
            <p class="sec-narasi"><?php echo nl2br(notes_pdf_esc($sec['narasi'])); ?></p>
        <?php endif; ?>
        <?php if (!empty($sec['poin']) && is_array($sec['poin'])): ?>
            <ul class="sec-list">
                <?php foreach ($sec['poin'] as $pt): ?>
                    <li><?php echo notes_pdf_esc($pt); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <!-- TABEL KONDISIONAL: HANYA DIRENDER JIKA RAPAT MEMANG MEMILIKI DATA TABULAR -->
    <?php if (!empty($tables)): ?>
        <?php foreach ($tables as $tIdx => $tbl): ?>
        <div class="tbl-block">
            <h3 class="tbl-title"><?php echo notes_pdf_esc($tbl['judul'] ?? ('Tabel ' . ($tIdx + 1))); ?></h3>
            <table class="notulen-table">
                <thead>
                    <tr>
                        <?php foreach (($tbl['kolom'] ?? []) as $col): ?>
                            <th><?php echo notes_pdf_esc($col); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($tbl['baris'] ?? []) as $row): ?>
                    <tr>
                        <?php foreach ($row as $cell): ?>
                            <td><?php echo notes_pdf_esc($cell); ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!empty($tbl['catatan_bawah'])): ?>
                <p class="tbl-note">* <?php echo notes_pdf_esc($tbl['catatan_bawah']); ?></p>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- KEPUTUSAN RAPAT -->
    <?php if (!empty($keputusan)): ?>
    <div class="decision-box">
        <h4>Keputusan &amp; Kesepakatan Rapat</h4>
        <ol>
            <?php foreach ($keputusan as $kp): ?>
                <li><?php echo notes_pdf_esc($kp); ?></li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?php endif; ?>

    <!-- DAFTAR PESERTA RINGKAS (JIKA TERCATAT) -->
    <?php if (!empty($peserta)): ?>
    <div class="sec-block">
        <h2 class="sec-heading"><span>•</span> Daftar Peserta Hadir</h2>
        <p class="sec-narasi">
            <?php
            $labels = [];
            foreach ($peserta as $ps) {
                $nm = trim((string)($ps['nama'] ?? ''));
                $jb = trim((string)($ps['jabatan'] ?? ''));
                if ($nm !== '') {
                    $labels[] = $nm . ($jb !== '' && $jb !== 'Peserta' ? ' (' . $jb . ')' : '');
                }
            }
            echo notes_pdf_esc(implode(', ', $labels));
            ?>
        </p>
    </div>
    <?php endif; ?>

    <!-- PENUTUP -->
    <?php if ($penutup !== ''): ?>
        <p class="closing-text"><?php echo nl2br(notes_pdf_esc($penutup)); ?></p>
    <?php endif; ?>

    <!-- BLOK TANDA TANGAN -->
    <div class="ttd-grid">
        <div class="ttd-col">
            <div>Mengetahui,</div>
            <div><?php echo notes_pdf_esc($pimpinanJab); ?></div>
            <div class="ttd-space"></div>
            <div class="ttd-name"><?php echo notes_pdf_esc($pimpinan); ?></div>
            <?php if ($pimpinanNip !== ''): ?><div class="ttd-nip">NIP. <?php echo notes_pdf_esc($pimpinanNip); ?></div><?php endif; ?>
        </div>
        <div class="ttd-col">
            <div><?php echo notes_pdf_esc($ttdTanggalLine); ?></div>
            <div><?php echo notes_pdf_esc($notulisJab); ?></div>
            <div class="ttd-space"></div>
            <div class="ttd-name"><?php echo notes_pdf_esc($notulis); ?></div>
            <?php if ($notulisNip !== ''): ?><div class="ttd-nip">NIP. <?php echo notes_pdf_esc($notulisNip); ?></div><?php endif; ?>
        </div>
    </div>

    <div class="doc-footer">
        <span>Disusun otomatis melalui Ilmuna Notes (<?php echo !empty($tables) ? ('Mode Terstruktur · ' . count($tables) . ' Tabel') : 'Mode Narasi & Poin Bersih'; ?>)</span>
        <span>Dicetak: <?php echo date('d/m/Y H:i'); ?> WIB</span>
    </div>
</body>
</html>
    <?php
    return ob_get_clean();
}

function notes_generate_notulen_pdf(array $doc, array $instansi, $outputPdfPath) {
    $html = notes_render_notulen_html($doc, $instansi);
    $dir = dirname($outputPdfPath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $tmpHtml = preg_replace('/\.pdf$/i', '.tmp.html', $outputPdfPath);
    file_put_contents($tmpHtml, $html);

    if (function_exists('ilmuna_render_html_file_to_pdf')) {
        $res = ilmuna_render_html_file_to_pdf($tmpHtml, $outputPdfPath);
        if (!empty($res['ok']) && is_file($outputPdfPath) && filesize($outputPdfPath) > 500) {
            @unlink($tmpHtml);
            return ['success' => true, 'pdf_path' => $outputPdfPath, 'engine' => 'headless-chrome'];
        }
        $errMsg = (string)($res['error'] ?? 'Gagal merender PDF.');
    } else {
        $errMsg = 'Helper ilmuna_render_html_file_to_pdf tidak tersedia.';
    }

    // Fallback: simpan HTML siap cetak jika Headless Chrome belum terpasang di mesin target
    $htmlFallback = preg_replace('/\.pdf$/i', '.html', $outputPdfPath);
    @rename($tmpHtml, $htmlFallback);
    return [
        'success'   => false,
        'error'     => $errMsg . ' Pratinjau HTML siap cetak disimpan sebagai cadangan.',
        'html_path' => $htmlFallback,
    ];
}
