<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — DASHBOARD UTAMA (DATA-FIRST · ZERO TITLE · DUAL-VIEW · ZERO RELOAD)
 * ==============================================================================
 * Standar Tab   : Mengikuti learn/dashboard/admin/curriculum.php
 * Standar Filter: Mengikuti learn/dashboard/admin/assessment-access.php
 * Standar Data  : Menggunakan .ilm-data-container, .ilm-table, .ilm-card-grid (table-template.php)
 * ==============================================================================
 */
require_once __DIR__ . '/config.php';
require_once BASE_PATH . '/auth.php';

// Dukungan langsung dari Margo One SSO App Launcher (?sso_login=1)
if (isset($_GET['sso_login'])) {
    header('Location: ' . BASE_URL . '/login?sso_login=1');
    exit;
}

$user = requireLogin(isset($_GET['ajax']));
$pdo  = getDBConnection();

// Endpoint AJAX JSON (Lazy Load + Detail + Delete In-Place — Zero Page Reload Policy)
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    $action = (string)($_GET['action'] ?? ($_POST['action'] ?? 'list'));

    if ($action === 'list') {
        $rows = $pdo->query("SELECT * FROM v_notulen_ringkasan ORDER BY id DESC LIMIT 100")->fetchAll();
        $jobs = $pdo->query("SELECT * FROM v_notulen_jobs_aktif LIMIT 50")->fetchAll();
        $kats = $pdo->query("SELECT * FROM notulen_kategori ORDER BY id ASC")->fetchAll();
        $inst = $pdo->query("SELECT * FROM identitas_instansi ORDER BY is_default DESC, id ASC")->fetchAll();
        notes_json_response(true, 'Data notulen berhasil dimuat.', [
            'notulen'  => $rows,
            'jobs'     => $jobs,
            'kategori' => $kats,
            'instansi' => $inst,
        ]);
    }

    if ($action === 'detail') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) notes_json_response(false, 'ID notulen tidak valid.', null, 422);
        $st = $pdo->prepare("SELECT id, uuid, nomor_notulen, judul, tanggal_rapat, tempat, pimpinan_rapat, notulis, has_tables, table_detection_reason, structured_json, status FROM notulen_dokumen WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) notes_json_response(false, 'Notulen tidak ditemukan.', null, 404);
        $row['structured'] = json_decode((string)($row['structured_json'] ?? ''), true) ?: [];
        unset($row['structured_json']);
        notes_json_response(true, 'Detail notulen dimuat.', $row);
    }

    if ($action === 'delete' && strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!notes_verify_csrf()) {
            notes_json_response(false, 'Token CSRF tidak valid.', null, 403);
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            notes_json_response(false, 'ID notulen tidak valid.', null, 422);
        }
        $st = $pdo->prepare("SELECT pdf_path FROM notulen_dokumen WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        if ($row && !empty($row['pdf_path'])) {
            $p = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim((string)$row['pdf_path'], '/\\'));
            if (is_file($p)) @unlink($p);
        }
        $pdo->prepare("DELETE FROM notulen_dokumen WHERE id = ?")->execute([$id]);
        notes_json_response(true, 'Dokumen notulen berhasil dihapus.', ['id' => $id]);
    }

    if ($action === 'save_instansi' && strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!notes_verify_csrf()) {
            notes_json_response(false, 'Token CSRF tidak valid.', null, 403);
        }
        $id           = (int)($_POST['id'] ?? 0);
        $namaInstansi = trim((string)($_POST['nama_instansi'] ?? ''));
        $subKop       = trim((string)($_POST['sub_judul_kop'] ?? ''));
        $alamat       = trim((string)($_POST['alamat'] ?? ''));
        $kontak       = trim((string)($_POST['kontak'] ?? ''));
        $kotaTtd      = trim((string)($_POST['kota_ttd'] ?? ''));
        $pimpNama     = trim((string)($_POST['pimpinan_nama'] ?? ''));
        $pimpJab      = trim((string)($_POST['pimpinan_jabatan'] ?? ''));
        $pimpNip      = trim((string)($_POST['pimpinan_nip'] ?? ''));
        $notNama      = trim((string)($_POST['notulis_default_nama'] ?? ''));
        $notJab       = trim((string)($_POST['notulis_default_jabatan'] ?? ''));
        $notNip       = trim((string)($_POST['notulis_default_nip'] ?? ''));
        $isDefault    = !empty($_POST['is_default']) ? 1 : 0;
        $removeLogo   = !empty($_POST['remove_logo']) ? 1 : 0;

        if ($namaInstansi === '') {
            notes_json_response(false, 'Nama instansi / organisasi wajib diisi.', null, 422);
        }

        $existingLogo = null;
        if ($id > 0) {
            $stOld = $pdo->prepare("SELECT id, logo_path FROM identitas_instansi WHERE id = ? LIMIT 1");
            $stOld->execute([$id]);
            $oldRow = $stOld->fetch();
            if (!$oldRow) {
                notes_json_response(false, 'Data preset kop instansi tidak ditemukan.', null, 404);
            }
            $existingLogo = !empty($oldRow['logo_path']) ? (string)$oldRow['logo_path'] : null;
        }

        $logoPath = $existingLogo;
        if ($removeLogo === 1 && $existingLogo) {
            $oldAbs = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($existingLogo, '/\\'));
            if (strpos(str_replace('\\', '/', $existingLogo), 'uploads/kop/') === 0 && is_file($oldAbs)) {
                @unlink($oldAbs);
            }
            $logoPath = null;
        }

        if (!empty($_FILES['logo_file']) && is_uploaded_file($_FILES['logo_file']['tmp_name'])) {
            $f = $_FILES['logo_file'];
            if ((int)$f['size'] > 2 * 1024 * 1024) {
                notes_json_response(false, 'Ukuran gambar logo kop maksimal 2 MB.', null, 422);
            }
            $imgInfo = @getimagesize($f['tmp_name']);
            $allowedMimes = [
                'image/png'  => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
            ];
            $mime = is_array($imgInfo) ? (string)($imgInfo['mime'] ?? '') : '';
            if (!isset($allowedMimes[$mime])) {
                notes_json_response(false, 'Format logo harus gambar PNG, JPG, atau WEBP yang valid.', null, 422);
            }
            $kopDir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'kop';
            if (!is_dir($kopDir)) {
                @mkdir($kopDir, 0755, true);
            }
            $newName = 'kop_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
            $destAbs = $kopDir . DIRECTORY_SEPARATOR . $newName;
            if (!move_uploaded_file($f['tmp_name'], $destAbs)) {
                notes_json_response(false, 'Gagal menyimpan berkas logo kop ke server.', null, 500);
            }
            if ($existingLogo && strpos(str_replace('\\', '/', $existingLogo), 'uploads/kop/') === 0) {
                $oldAbs = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($existingLogo, '/\\'));
                if (is_file($oldAbs)) @unlink($oldAbs);
            }
            $logoPath = 'uploads/kop/' . $newName;
        }

        $totalRows = (int)$pdo->query("SELECT COUNT(*) FROM identitas_instansi")->fetchColumn();
        if ($totalRows === 0) {
            $isDefault = 1;
        }
        if ($isDefault === 1) {
            $pdo->exec("UPDATE identitas_instansi SET is_default = 0");
        }

        if ($id > 0) {
            $stUp = $pdo->prepare(
                "UPDATE identitas_instansi
                 SET nama_instansi = ?, sub_judul_kop = ?, alamat = ?, kontak = ?, kota_ttd = ?, logo_path = ?,
                     pimpinan_nama = ?, pimpinan_jabatan = ?, pimpinan_nip = ?,
                     notulis_default_nama = ?, notulis_default_jabatan = ?, notulis_default_nip = ?,
                     is_default = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            );
            $stUp->execute([
                $namaInstansi, $subKop, $alamat, $kontak, $kotaTtd, $logoPath,
                $pimpNama, $pimpJab, $pimpNip, $notNama, $notJab, $notNip,
                $isDefault, $id
            ]);
            $savedId = $id;
            $msg = 'Preset kop instansi & penandatangan berhasil diperbarui. PDF akan otomatis memakai kop terbaru.';
        } else {
            $stIn = $pdo->prepare(
                "INSERT INTO identitas_instansi
                (nama_instansi, sub_judul_kop, alamat, kontak, kota_ttd, logo_path,
                 pimpinan_nama, pimpinan_jabatan, pimpinan_nip,
                 notulis_default_nama, notulis_default_jabatan, notulis_default_nip, is_default)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stIn->execute([
                $namaInstansi, $subKop, $alamat, $kontak, $kotaTtd, $logoPath,
                $pimpNama, $pimpJab, $pimpNip, $notNama, $notJab, $notNip, $isDefault
            ]);
            $savedId = (int)$pdo->lastInsertId();
            $msg = 'Preset kop instansi baru berhasil ditambahkan.';
        }

        // Pastikan selalu ada minimal 1 preset default
        $hasDef = (int)$pdo->query("SELECT COUNT(*) FROM identitas_instansi WHERE is_default = 1")->fetchColumn();
        if ($hasDef === 0) {
            $pdo->prepare("UPDATE identitas_instansi SET is_default = 1 WHERE id = ?")->execute([$savedId]);
        }

        $inst = $pdo->query("SELECT * FROM identitas_instansi ORDER BY is_default DESC, id ASC")->fetchAll();
        notes_json_response(true, $msg, ['id' => $savedId, 'instansi' => $inst]);
    }

    if ($action === 'set_default_instansi' && strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!notes_verify_csrf()) {
            notes_json_response(false, 'Token CSRF tidak valid.', null, 403);
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            notes_json_response(false, 'ID preset kop tidak valid.', null, 422);
        }
        $pdo->exec("UPDATE identitas_instansi SET is_default = 0");
        $pdo->prepare("UPDATE identitas_instansi SET is_default = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
        $inst = $pdo->query("SELECT * FROM identitas_instansi ORDER BY is_default DESC, id ASC")->fetchAll();
        notes_json_response(true, 'Preset kop default PDF A4 berhasil diubah.', ['id' => $id, 'instansi' => $inst]);
    }

    if ($action === 'delete_instansi' && strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!notes_verify_csrf()) {
            notes_json_response(false, 'Token CSRF tidak valid.', null, 403);
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            notes_json_response(false, 'ID preset kop tidak valid.', null, 422);
        }
        $totalRows = (int)$pdo->query("SELECT COUNT(*) FROM identitas_instansi")->fetchColumn();
        if ($totalRows <= 1) {
            notes_json_response(false, 'Minimal harus tersisa 1 preset kop instansi. Silakan edit preset yang ada.', null, 422);
        }
        $st = $pdo->prepare("SELECT logo_path, is_default FROM identitas_instansi WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch();
        if ($row && !empty($row['logo_path']) && strpos(str_replace('\\', '/', (string)$row['logo_path']), 'uploads/kop/') === 0) {
            $oldAbs = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim((string)$row['logo_path'], '/\\'));
            if (is_file($oldAbs)) @unlink($oldAbs);
        }
        $pdo->prepare("DELETE FROM identitas_instansi WHERE id = ?")->execute([$id]);
        if ($row && (int)$row['is_default'] === 1) {
            $firstId = (int)$pdo->query("SELECT id FROM identitas_instansi ORDER BY id ASC LIMIT 1")->fetchColumn();
            if ($firstId > 0) {
                $pdo->prepare("UPDATE identitas_instansi SET is_default = 1 WHERE id = ?")->execute([$firstId]);
            }
        }
        $inst = $pdo->query("SELECT * FROM identitas_instansi ORDER BY is_default DESC, id ASC")->fetchAll();
        notes_json_response(true, 'Preset kop instansi berhasil dihapus.', ['id' => $id, 'instansi' => $inst]);
    }

    notes_json_response(false, 'Aksi AJAX tidak dikenali.', null, 400);
}

$kategoriList = $pdo->query("SELECT id, nama_kategori FROM notulen_kategori ORDER BY id ASC")->fetchAll();

$pageTitle = 'Notulen Suara Otomatis';
$pageIcon  = 'solar:microphone-3-bold';

require_once BASE_PATH . '/includes/header.php';
loadCentralTemplates(['modal', 'calendar', 'table']);
$verRec = file_exists(BASE_PATH . '/assets/js/voice-recorder.js') ? filemtime(BASE_PATH . '/assets/js/voice-recorder.js') : APP_VERSION;
?>

<!-- ==========================================================================
     ZERO TITLE -> LANGSUNG SEGMENTED TABS, FILTER TOOLBAR & DATA CONTAINER
     ========================================================================== -->
<div class="ilmuna-app-container">

    <!-- 1. SEGMENTED TABS (KONSISTEN ALA curriculum.php) -->
    <div class="curriculum-main-tabs" id="notesMainTabs" role="tablist">
        <button type="button" class="curriculum-tab-btn is-active" data-tab="notulen">
            <iconify-icon icon="solar:document-text-bold"></iconify-icon>
            <span class="curriculum-tab-label">Daftar Notulen</span>
            <span class="curriculum-tab-counter" id="badgeNotulen">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-tab="antrean">
            <iconify-icon icon="solar:soundwave-bold"></iconify-icon>
            <span class="curriculum-tab-label">Antrean Python AI</span>
            <span class="curriculum-tab-counter" id="badgeJobs">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-tab="kategori">
            <iconify-icon icon="solar:folder-with-files-bold"></iconify-icon>
            <span class="curriculum-tab-label">Kategori Rapat</span>
            <span class="curriculum-tab-counter" id="badgeKategori">0</span>
        </button>
        <button type="button" class="curriculum-tab-btn" data-tab="kop">
            <iconify-icon icon="solar:diploma-verified-bold"></iconify-icon>
            <span class="curriculum-tab-label">Kop &amp; TTD PDF</span>
            <span class="curriculum-tab-counter" id="badgeKop">0</span>
        </button>
    </div>

    <!-- 2. TOOLBAR NAVIGASI & AKSI (KONSISTEN ALA assessment-access.php) -->
    <div class="ilmuna-filter-box" id="toolbarNotulen">
        <div class="ilmuna-filter-topline">
            <div class="ilmuna-pill-group" id="filterFormatPills">
                <button type="button" class="ilmuna-pill-btn is-active" data-format="all">
                    <iconify-icon icon="solar:layers-minimalistic-bold" width="14"></iconify-icon> Semua
                </button>
                <button type="button" class="ilmuna-pill-btn" data-format="table" style="color:#D97706;">
                    <iconify-icon icon="solar:widget-2-bold" width="14"></iconify-icon> Dengan Tabel
                </button>
                <button type="button" class="ilmuna-pill-btn" data-format="narasi" style="color:#0284C7;">
                    <iconify-icon icon="solar:document-text-bold" width="14"></iconify-icon> Narasi Rapi
                </button>
            </div>

            <div class="ilmuna-search-wrap">
                <iconify-icon icon="solar:magnifer-linear" width="18"></iconify-icon>
                <input type="text" id="liveSearchInput" class="ilmuna-search-input" placeholder="Cari judul rapat, nomor notulen, tempat, atau notulis..." autocomplete="off">
            </div>

            <div class="ilmuna-filter-actions">
                <div class="ilmuna-nav-stat-inline" title="Total notulen tampil">
                    <iconify-icon icon="solar:database-bold" width="15" style="color:#0D7A87;"></iconify-icon>
                    <strong id="counterTotal">0</strong>
                    <span>Notulen</span>
                </div>
                <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnOpenStudio">
                    <iconify-icon icon="solar:microphone-3-bold" width="18"></iconify-icon>
                    <span>Rekam / Buat Notulen</span>
                </button>
            </div>
        </div>

        <div class="ilmuna-filter-bottomline">
            <div class="ilmuna-filter-selects">
                <select id="filterKategoriSelect" class="ilmuna-select">
                    <option value="">-- Semua Kategori Rapat --</option>
                    <?php foreach ($kategoriList as $kat): ?>
                        <option value="<?php echo htmlspecialchars($kat['nama_kategori'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($kat['nama_kategori'], ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ilm-view-switcher" role="group" aria-label="Mode Tampilan">
                <button type="button" class="ilm-view-btn is-active" id="btnViewTable" data-view="table">
                    <iconify-icon icon="solar:list-bold" width="15"></iconify-icon> Tabel
                </button>
                <button type="button" class="ilm-view-btn" id="btnViewCard" data-view="card">
                    <iconify-icon icon="solar:widget-2-bold" width="15"></iconify-icon> Kartu
                </button>
            </div>
        </div>
    </div>

    <!-- 3. PANEL 1: DAFTAR NOTULEN (DUAL-VIEW TABEL / KARTU — SINGLE CLEAN CONTAINER) -->
    <div class="ilm-data-container" id="panelNotulen">
        <div class="ilm-data-gunungan" aria-hidden="true"></div>
        <div id="notulenViewHost">
            <div style="text-align:center; padding:42px; color:#64748B;">Memuat daftar notulen…</div>
        </div>
    </div>

    <!-- 4. PANEL 2: ANTREAN PYTHON AI -->
    <div class="ilm-data-container" id="panelAntrean" style="display:none;">
        <div class="ilm-data-gunungan" aria-hidden="true"></div>
        <div class="ilm-data-toolbar">
            <div class="ilm-data-toolbar__left">
                <iconify-icon icon="solar:soundwave-bold" width="18" style="color:#0D7A87;"></iconify-icon>
                <strong style="color:#1D3B5E; font-size:13.5px;">Riwayat Eksekusi Pipeline Python 3</strong>
            </div>
            <div class="ilm-data-toolbar__right">
                <span class="notes-badge notes-badge--narasi">Auto-Clean EYD &amp; Conditional Table</span>
            </div>
        </div>
        <div class="ilm-table-responsive">
            <table class="ilm-table">
                <thead>
                    <tr>
                        <th width="110">Job UID</th>
                        <th>Judul Notulen</th>
                        <th width="130">Provider</th>
                        <th width="130">Tahap</th>
                        <th width="90">Progres</th>
                        <th width="170">Waktu Selesai</th>
                    </tr>
                </thead>
                <tbody id="jobsTableBody"></tbody>
            </table>
        </div>
    </div>

    <!-- 5. PANEL 3: KATEGORI RAPAT -->
    <div class="ilm-data-container" id="panelKategori" style="display:none;">
        <div class="ilm-data-gunungan" aria-hidden="true"></div>
        <div class="ilm-data-toolbar">
            <div class="ilm-data-toolbar__left">
                <iconify-icon icon="solar:folder-with-files-bold" width="18" style="color:#0D7A87;"></iconify-icon>
                <strong style="color:#1D3B5E; font-size:13.5px;">Kategori &amp; Ruang Rapat Tersedia</strong>
            </div>
        </div>
        <div class="ilm-card-grid" id="kategoriGrid"></div>
    </div>

    <!-- 6. PANEL 4: KOP INSTANSI & PENANDATANGAN PDF -->
    <div class="ilm-data-container" id="panelKop" style="display:none;">
        <div class="ilm-data-gunungan" aria-hidden="true"></div>
        <div class="ilm-data-toolbar">
            <div class="ilm-data-toolbar__left">
                <iconify-icon icon="solar:diploma-verified-bold" width="18" style="color:#0D7A87;"></iconify-icon>
                <strong style="color:#1D3B5E; font-size:13.5px;">Preset Kop Instansi &amp; Penandatangan PDF A4</strong>
            </div>
            <div class="ilm-data-toolbar__right">
                <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnAddKop">
                    <iconify-icon icon="solar:add-circle-bold" width="17"></iconify-icon>
                    <span>Tambah Preset Kop</span>
                </button>
            </div>
        </div>
        <div class="ilm-card-grid" id="kopList"></div>
    </div>
</div>

<!-- ==========================================================================
     MODAL UNIVERSAL 1: STUDIO REKAM SUARA & PEMBUATAN NOTULEN PDF OTOMATIS
     ========================================================================== -->
<div class="ilm-modal-backdrop" id="modalVoiceStudio">
    <div class="ilm-modal-dialog" style="max-width: 780px;">
        <div class="ilm-modal-gunungan" aria-hidden="true"></div>
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:microphone-3-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title">Studio Rekam Suara → Notulen PDF</h3>
                    <p class="ilm-modal-header__subtitle">Rekam suara atau unggah audio — Python merapikan EYD &amp; membuat tabel hanya jika ada data tabel</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-header__close" onclick="closeIlmunaModal('modalVoiceStudio')" title="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>

        <form id="formVoiceNotulen">
            <div class="ilm-modal-body">
                <!-- Studio Perekam Mikrofon & Waveform -->
                <div class="voice-studio-card">
                    <div class="voice-studio-top">
                        <div class="voice-timer" id="recTimer">00:00:00</div>
                        <div class="voice-status-pill" id="recStatusPill">
                            <span class="voice-dot"></span>
                            <span class="voice-status-text">Siap Merekam Suara</span>
                        </div>
                    </div>
                    <canvas id="recWaveCanvas" class="voice-wave-canvas" width="680" height="74"></canvas>
                    <div class="voice-controls">
                        <button type="button" class="voice-btn voice-btn--rec" id="btnRecStart">
                            <iconify-icon icon="solar:microphone-3-bold" width="18"></iconify-icon> Mulai Rekam
                        </button>
                        <button type="button" class="voice-btn voice-btn--pause" id="btnRecPause" disabled>
                            <iconify-icon icon="solar:pause-circle-bold" width="18"></iconify-icon> Jeda
                        </button>
                        <button type="button" class="voice-btn voice-btn--stop" id="btnRecStop" disabled>
                            <iconify-icon icon="solar:stop-circle-bold" width="18"></iconify-icon> Selesai Rekam
                        </button>
                        <button type="button" class="voice-btn voice-btn--reset" id="btnRecReset">
                            <iconify-icon icon="solar:refresh-bold" width="17"></iconify-icon> Reset
                        </button>
                    </div>
                    <audio id="recPreviewAudio" controls style="display:none; width:100%; margin-top:12px;"></audio>
                </div>

                <!-- Dropzone Unggah Audio Eksternal -->
                <label class="notes-dropzone" for="inpAudioUpload">
                    <iconify-icon icon="solar:cloud-upload-bold-duotone" width="36" style="color:#0D7A87; flex-shrink:0;"></iconify-icon>
                    <div style="flex:1; min-width:0;">
                        <div style="font-weight:700; color:#1D3B5E; font-size:13px;" id="audioUploadLabel">Atau unggah berkas rekaman audio rapat (Opsional)</div>
                        <div style="font-size:11.5px; color:#64748B;">Mendukung .webm, .mp3, .wav, .m4a, .ogg (maks. 128 MB)</div>
                    </div>
                    <input type="file" id="inpAudioUpload" name="audio_upload" accept="audio/*">
                </label>

                <div class="notes-form-section-title">
                    <span>Identitas &amp; Metadata Rapat</span>
                </div>
                <div class="notes-form-grid">
                    <div class="notes-field" style="grid-column: 1 / -1;">
                        <label for="inpJudul">Judul Rapat *</label>
                        <input type="text" id="inpJudul" name="judul" required placeholder="Contoh: Rapat Koordinasi Persiapan Ujian Semester">
                    </div>
                    <div class="notes-field">
                        <label for="inpKategori">Kategori Rapat</label>
                        <select id="inpKategori" name="kategori_id">
                            <?php foreach ($kategoriList as $kat): ?>
                                <option value="<?php echo (int)$kat['id']; ?>"><?php echo htmlspecialchars($kat['nama_kategori'], ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="notes-field">
                        <label for="inpInstansi">Preset Kop &amp; TTD PDF</label>
                        <select id="inpInstansi" name="instansi_id"></select>
                    </div>
                    <div class="notes-field">
                        <label for="inpTanggal">Tanggal Rapat</label>
                        <input type="text" id="inpTanggal" name="tanggal_rapat" value="<?php echo date('Y-m-d'); ?>" data-ilm-calendar="date" readonly style="cursor:pointer;">
                    </div>
                    <div class="notes-field">
                        <label for="inpTempat">Tempat / Media Rapat</label>
                        <input type="text" id="inpTempat" name="tempat" placeholder="Contoh: Ruang Rapat Utama / Zoom Meeting">
                    </div>
                    <div class="notes-field">
                        <label for="inpPimpinan">Pimpinan Rapat</label>
                        <input type="text" id="inpPimpinan" name="pimpinan_rapat" placeholder="Otomatis dari preset kop (dapat diubah)">
                    </div>
                    <div class="notes-field">
                        <label for="inpNotulis">Notulis</label>
                        <input type="text" id="inpNotulis" name="notulis" value="<?php echo htmlspecialchars((string)($user['nama_lengkap'] ?? 'Notulis'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Nama notulis rapat">
                    </div>
                </div>

                <div class="notes-form-section-title">
                    <span>Transkrip Suara (Live Speech / Teks Rapat)</span>
                    <div class="notes-sample-chips">
                        <button type="button" class="notes-sample-chip" id="btnSampleTable">⚡ Isi Contoh Bertabel</button>
                        <button type="button" class="notes-sample-chip" id="btnSampleNarasi">⚡ Isi Contoh Narasi</button>
                    </div>
                </div>
                <div class="notes-field">
                    <textarea id="inpTranscript" name="transcript_text" placeholder="Otomatis terisi saat Anda merekam suara di Chrome/Edge, atau tempel/isi teks rapat di sini untuk langsung dirapikan Python menjadi PDF resmi..."></textarea>
                </div>
            </div>

            <div class="ilm-modal-footer">
                <button type="button" class="ilm-modal-btn ilm-modal-btn--ghost" onclick="closeIlmunaModal('modalVoiceStudio')">
                    <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
                    <span>Batal</span>
                </button>
                <button type="submit" class="ilm-modal-btn ilm-modal-btn--primary" id="btnSubmitNotulen">
                    <iconify-icon icon="solar:magic-stick-3-bold"></iconify-icon>
                    <span>Proses Python &amp; Buat PDF</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================================================
     MODAL UNIVERSAL 2: PRATINJAU STRUKTUR HASIL NOTULEN
     ========================================================================== -->
<div class="ilm-modal-backdrop" id="modalPreviewNotulen">
    <div class="ilm-modal-dialog" style="max-width: 760px;">
        <div class="ilm-modal-gunungan" aria-hidden="true"></div>
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:document-text-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title" id="previewModalTitle">Pratinjau Notulen</h3>
                    <p class="ilm-modal-header__subtitle" id="previewModalSub">Hasil penataan otomatis Python</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-header__close" onclick="closeIlmunaModal('modalPreviewNotulen')" title="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>
        <div class="ilm-modal-body" id="previewModalBody"></div>
        <div class="ilm-modal-footer">
            <button type="button" class="ilm-modal-btn ilm-modal-btn--ghost" onclick="closeIlmunaModal('modalPreviewNotulen')">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
                <span>Tutup</span>
            </button>
            <a href="#" target="_blank" class="ilm-modal-btn ilm-modal-btn--primary" id="previewPdfBtn">
                <iconify-icon icon="solar:file-download-bold"></iconify-icon>
                <span>Buka / Unduh PDF A4</span>
            </a>
        </div>
    </div>
</div>

<!-- ==========================================================================
     MODAL UNIVERSAL 3: TAMBAH / EDIT PRESET KOP INSTANSI & PENANDATANGAN PDF
     ========================================================================== -->
<div class="ilm-modal-backdrop" id="modalKopInstansi">
    <div class="ilm-modal-dialog" style="max-width: 740px;">
        <div class="ilm-modal-gunungan" aria-hidden="true"></div>
        <div class="ilm-modal-header">
            <div class="ilm-modal-header__brand">
                <div class="ilm-modal-header__icon">
                    <iconify-icon icon="solar:diploma-verified-bold"></iconify-icon>
                </div>
                <div>
                    <h3 class="ilm-modal-header__title" id="kopModalTitle">Edit Preset Kop &amp; TTD PDF</h3>
                    <p class="ilm-modal-header__subtitle">Seluruh data kop surat, logo, pimpinan, dan notulis tersimpan di database tanpa hardcode</p>
                </div>
            </div>
            <button type="button" class="ilm-modal-header__close" onclick="closeIlmunaModal('modalKopInstansi')" title="Tutup">
                <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
            </button>
        </div>

        <form id="formKopInstansi" enctype="multipart/form-data">
            <input type="hidden" id="kopId" name="id" value="0">
            <div class="ilm-modal-body">
                <div class="notes-form-section-title" style="margin-top:0;">
                    <span>Identitas Kop Surat PDF A4</span>
                </div>
                <div class="notes-form-grid">
                    <div class="notes-field">
                        <label for="kopNamaInstansi">Nama Instansi / Organisasi *</label>
                        <input type="text" id="kopNamaInstansi" name="nama_instansi" required placeholder="Contoh: SMA NEGERI 4 BOJONEGORO">
                    </div>
                    <div class="notes-field">
                        <label for="kopSubJudul">Sub Judul / Unit Kerja</label>
                        <input type="text" id="kopSubJudul" name="sub_judul_kop" placeholder="Contoh: Sekretariat Notulensi & Tata Usaha">
                    </div>
                    <div class="notes-field">
                        <label for="kopAlamat">Alamat Lengkap</label>
                        <input type="text" id="kopAlamat" name="alamat" placeholder="Contoh: Jl. Raya Bojonegoro No. 1, Jawa Timur">
                    </div>
                    <div class="notes-field">
                        <label for="kopKontak">Kontak (Website / Telp / Email)</label>
                        <input type="text" id="kopKontak" name="kontak" placeholder="Contoh: Website: notes.ilmuna.my.id · Email: admin@ilmuna.my.id">
                    </div>
                    <div class="notes-field">
                        <label for="kopKotaTtd">Kota Penandatanganan</label>
                        <input type="text" id="kopKotaTtd" name="kota_ttd" placeholder="Contoh: Bojonegoro">
                    </div>
                    <div class="notes-field">
                        <label for="kopLogoFile">Logo Kop Surat (PNG/JPG/WEBP, maks. 2 MB)</label>
                        <div style="display:flex; align-items:center; gap:10px;">
                            <img id="kopLogoPreview" src="<?php echo BASE_URL; ?>/assets/images/logo.png" alt="Logo Kop" style="width:44px; height:44px; object-fit:contain; border-radius:10px; border:1px solid #CBD5E1; background:#F8FAFC; padding:3px; flex-shrink:0;">
                            <input type="file" id="kopLogoFile" name="logo_file" accept="image/png,image/jpeg,image/webp" style="padding:8px 10px; min-height:42px;">
                        </div>
                        <label style="display:inline-flex; align-items:center; gap:6px; margin-top:6px; font-weight:600; font-size:11.5px; color:#64748B; cursor:pointer;" id="kopRemoveLogoWrap">
                            <input type="checkbox" id="kopRemoveLogo" name="remove_logo" value="1" style="width:auto; min-height:0;">
                            <span>Kembalikan ke logo default sistem</span>
                        </label>
                    </div>
                </div>

                <div class="notes-form-section-title">
                    <span>Pejabat Penandatangan (Kiri — Mengetahui)</span>
                </div>
                <div class="notes-form-grid">
                    <div class="notes-field">
                        <label for="kopPimpNama">Nama Pimpinan</label>
                        <input type="text" id="kopPimpNama" name="pimpinan_nama" placeholder="Nama lengkap & gelar pimpinan">
                    </div>
                    <div class="notes-field">
                        <label for="kopPimpJab">Jabatan Pimpinan</label>
                        <input type="text" id="kopPimpJab" name="pimpinan_jabatan" placeholder="Contoh: Kepala Sekolah / Ketua Rapat">
                    </div>
                    <div class="notes-field" style="grid-column: 1 / -1;">
                        <label for="kopPimpNip">NIP / NIY Pimpinan (Opsional — kosongkan bila tidak perlu)</label>
                        <input type="text" id="kopPimpNip" name="pimpinan_nip" placeholder="Contoh: 197501012000011001">
                    </div>
                </div>

                <div class="notes-form-section-title">
                    <span>Penandatangan Notulis (Kanan)</span>
                </div>
                <div class="notes-form-grid">
                    <div class="notes-field">
                        <label for="kopNotNama">Nama Notulis Default</label>
                        <input type="text" id="kopNotNama" name="notulis_default_nama" placeholder="Nama lengkap notulis">
                    </div>
                    <div class="notes-field">
                        <label for="kopNotJab">Jabatan Notulis</label>
                        <input type="text" id="kopNotJab" name="notulis_default_jabatan" placeholder="Contoh: Sekretaris / Notulis Rapat">
                    </div>
                    <div class="notes-field" style="grid-column: 1 / -1;">
                        <label for="kopNotNip">NIP / NIY Notulis (Opsional)</label>
                        <input type="text" id="kopNotNip" name="notulis_default_nip" placeholder="Kosongkan jika tidak menampilkan NIP">
                    </div>
                </div>

                <label style="display:flex; align-items:center; gap:9px; padding:11px 14px; border-radius:12px; background:#F0FDFA; border:1px solid #99F6E4; cursor:pointer; font-size:13px; font-weight:700; color:#0D7A87;">
                    <input type="checkbox" id="kopIsDefault" name="is_default" value="1" style="width:18px; height:18px; min-height:0; accent-color:#0D7A87;">
                    <span>Jadikan sebagai Preset Kop Default untuk pembuatan PDF A4</span>
                </label>
            </div>

            <div class="ilm-modal-footer">
                <button type="button" class="ilm-modal-btn ilm-modal-btn--ghost" onclick="closeIlmunaModal('modalKopInstansi')">
                    <iconify-icon icon="solar:close-circle-bold"></iconify-icon>
                    <span>Batal</span>
                </button>
                <button type="submit" class="ilm-modal-btn ilm-modal-btn--primary" id="btnSaveKop">
                    <iconify-icon icon="solar:diskette-bold"></iconify-icon>
                    <span>Simpan Preset Kop</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script src="<?php echo BASE_URL; ?>/assets/js/voice-recorder.js?v=<?php echo $verRec; ?>" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const state = {
        notulen: [], jobs: [], kategori: [], instansi: [], health: null,
        formatFilter: 'all', kategoriFilter: '', search: '',
        viewMode: localStorage.getItem('ilmuna_notes_view') || 'table'
    };
    const esc = (s) => (window.Ilmuna && Ilmuna.escape) ? Ilmuna.escape(s) : String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

    // 1. Cek Kesehatan Engine (Python + PDF Headless Chrome + SSO)
    const healthBtn = document.getElementById('sysHealthBadge');
    fetch('api/health').then(r => r.json()).then(res => {
        if (!res.data) return;
        state.health = res.data;
        if (healthBtn) {
            healthBtn.innerHTML = `<iconify-icon icon="solar:cpu-bolt-bold" width="15"></iconify-icon><span>Python ${res.data.python_ready ? '✓' : '✗'} · PDF ${res.data.pdf_ready ? '✓' : 'HTML'} · SSO ${res.data.sso_enabled ? '✓' : 'Off'}</span>`;
        }
    }).catch(() => {});

    if (healthBtn) {
        healthBtn.addEventListener('click', () => {
            if (!state.health || !window.Ilmuna) return;
            const h = state.health;
            const asrList = Array.isArray(h.asr_active_engines) && h.asr_active_engines.length
                ? h.asr_active_engines.join(', ')
                : 'Belum ada API Key ASR (.env)';
            Ilmuna.alert('info', 'Diagnostik Engine Ilmuna Notes',
                `PHP ${h.php_version} · DB ${String(h.db_driver || '').toUpperCase()} (${h.db_tables} tabel) · Python 3: ${h.python_ready ? 'Aktif' : 'Belum terdeteksi'} · ASR Cloud: ${asrList} · Chrome PDF: ${h.pdf_ready ? 'Aktif' : 'Fallback HTML'} · SSO: ${h.sso_url}`,
                'Tutup'
            );
        });
    }

    // 2. Tab Switcher (ala curriculum.php)
    const panels = {
        notulen: document.getElementById('panelNotulen'),
        antrean: document.getElementById('panelAntrean'),
        kategori: document.getElementById('panelKategori'),
        kop: document.getElementById('panelKop')
    };
    function switchTab(tabKey) {
        document.querySelectorAll('#notesMainTabs .curriculum-tab-btn').forEach(b => b.classList.toggle('is-active', b.dataset.tab === tabKey));
        document.querySelectorAll('.notes-mobile-dock [data-dock-tab]').forEach(b => b.classList.toggle('is-active', b.dataset.dockTab === tabKey));
        Object.keys(panels).forEach(k => { if (panels[k]) panels[k].style.display = (k === tabKey) ? '' : 'none'; });
        const tb = document.getElementById('toolbarNotulen');
        if (tb) tb.style.display = (tabKey === 'notulen') ? '' : 'none';
    }
    document.querySelectorAll('#notesMainTabs .curriculum-tab-btn').forEach(b => b.addEventListener('click', () => switchTab(b.dataset.tab)));
    document.querySelectorAll('.notes-mobile-dock [data-dock-tab]').forEach(b => b.addEventListener('click', () => switchTab(b.dataset.dockTab)));

    // 3. Dual-View Switcher (Tabel vs Kartu)
    function applyViewButtons() {
        document.getElementById('btnViewTable').classList.toggle('is-active', state.viewMode === 'table');
        document.getElementById('btnViewCard').classList.toggle('is-active', state.viewMode === 'card');
    }
    document.querySelectorAll('.ilm-view-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            state.viewMode = btn.dataset.view || 'table';
            localStorage.setItem('ilmuna_notes_view', state.viewMode);
            applyViewButtons();
            renderNotulenView();
        });
    });
    applyViewButtons();

    // 4. Filter Pills, Kategori & Live Search
    document.querySelectorAll('#filterFormatPills .ilmuna-pill-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#filterFormatPills .ilmuna-pill-btn').forEach(p => p.classList.remove('is-active'));
            btn.classList.add('is-active');
            state.formatFilter = btn.dataset.format || 'all';
            renderNotulenView();
        });
    });
    document.getElementById('filterKategoriSelect').addEventListener('change', (e) => {
        state.kategoriFilter = (e.target.value || '').trim();
        renderNotulenView();
    });
    document.getElementById('liveSearchInput').addEventListener('input', (e) => {
        state.search = (e.target.value || '').toLowerCase().trim();
        renderNotulenView();
    });

    // 5. Render Notulen (Dual-View: Tabel Rapi .ilm-table / Kartu Grid .ilm-card-grid)
    function renderNotulenView() {
        const host = document.getElementById('notulenViewHost');
        const list = state.notulen.filter(item => {
            if (state.formatFilter === 'table' && !Number(item.has_tables)) return false;
            if (state.formatFilter === 'narasi' && Number(item.has_tables)) return false;
            if (state.kategoriFilter && String(item.nama_kategori || '') !== state.kategoriFilter) return false;
            if (state.search) {
                const hay = `${item.judul || ''} ${item.nomor_notulen || ''} ${item.notulis || ''} ${item.tempat || ''}`.toLowerCase();
                if (!hay.includes(state.search)) return false;
            }
            return true;
        });

        document.getElementById('counterTotal').textContent = String(list.length);
        document.getElementById('badgeNotulen').textContent = String(state.notulen.length);

        if (!list.length) {
            host.innerHTML = `<div class="notes-empty-state">
                <div class="notes-empty-state__icon">
                    <iconify-icon icon="solar:microphone-3-bold-duotone" width="34"></iconify-icon>
                </div>
                <h4>Belum Ada Dokumen Notulen</h4>
                <p>Klik <strong>Rekam / Buat Notulen</strong> untuk merekam suara rapat secara langsung atau mengunggah audio. Python otomatis merapikan isi dan membuat tabel hanya jika ada data tabel.</p>
                <button type="button" class="ilmuna-nav-btn ilmuna-nav-btn--primary" id="btnEmptyStart">
                    <iconify-icon icon="solar:microphone-3-bold" width="17"></iconify-icon>
                    <span>Mulai Rekam Suara Sekarang</span>
                </button>
            </div>`;
            const btnEmpty = document.getElementById('btnEmptyStart');
            if (btnEmpty) btnEmpty.addEventListener('click', openStudio);
            return;
        }

        if (state.viewMode === 'card') {
            host.innerHTML = `<div class="ilm-card-grid">` + list.map(item => {
                const hasTbl = Number(item.has_tables) === 1;
                const fmtBadge = hasTbl
                    ? `<span class="notes-badge notes-badge--table"><iconify-icon icon="solar:widget-2-bold" width="13"></iconify-icon> Ada Tabel (${item.jumlah_tabel || 1})</span>`
                    : `<span class="notes-badge notes-badge--narasi"><iconify-icon icon="solar:document-text-bold" width="13"></iconify-icon> Narasi Rapi</span>`;
                const pdfHref = `${window.ILMUNA_BASE_URL}/api/pdf-download?uuid=${encodeURIComponent(item.uuid)}`;
                return `<div class="ilm-compact-card" id="row-notulen-${item.id}">
                    <div>
                        <div class="ilm-compact-card__header">
                            <h4 class="ilm-compact-card__title">${esc(item.judul)}</h4>
                            ${fmtBadge}
                        </div>
                        <div class="ilm-compact-card__meta">
                            <code>${esc(item.nomor_notulen || '-')}</code>
                            <span>·</span>
                            <span>${esc(item.tanggal_rapat || '-')}</span>
                        </div>
                        <p class="ilm-compact-card__desc">${esc(item.tempat || '-')} · Notulis: ${esc(item.notulis || '-')}</p>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding-top:10px; border-top:1px solid #F1F5F9;">
                        <span class="notes-badge notes-badge--final"><iconify-icon icon="solar:check-circle-bold" width="13"></iconify-icon> PDF Siap</span>
                        <div style="display:inline-flex; gap:6px;">
                            <button type="button" class="ilm-table-btn btn-preview-notulen" data-id="${item.id}" title="Pratinjau Isi">
                                <iconify-icon icon="solar:eye-linear" width="16"></iconify-icon>
                            </button>
                            <a href="${pdfHref}" target="_blank" class="ilm-table-btn ilm-table-btn--primary" title="Unduh PDF A4">
                                <iconify-icon icon="solar:file-download-bold" width="15"></iconify-icon>&nbsp;PDF
                            </a>
                            <button type="button" class="ilm-table-btn ilm-table-btn--rose btn-del-notulen" data-id="${item.id}" title="Hapus">
                                <iconify-icon icon="solar:trash-bin-trash-bold" width="15"></iconify-icon>
                            </button>
                        </div>
                    </div>
                </div>`;
            }).join('') + `</div>`;
        } else {
            host.innerHTML = `<div class="ilm-table-responsive"><table class="ilm-table">
                <thead>
                    <tr>
                        <th width="50">No</th>
                        <th>Judul &amp; Nomor Notulen</th>
                        <th>Tanggal &amp; Lokasi</th>
                        <th width="165">Format Otomatis</th>
                        <th width="110">Status</th>
                        <th width="155" style="text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>` + list.map((item, idx) => {
                    const hasTbl = Number(item.has_tables) === 1;
                    const fmtBadge = hasTbl
                        ? `<span class="notes-badge notes-badge--table"><iconify-icon icon="solar:widget-2-bold" width="13"></iconify-icon> Ada Tabel (${item.jumlah_tabel || 1})</span>`
                        : `<span class="notes-badge notes-badge--narasi"><iconify-icon icon="solar:document-text-bold" width="13"></iconify-icon> Narasi Rapi</span>`;
                    const pdfHref = `${window.ILMUNA_BASE_URL}/api/pdf-download?uuid=${encodeURIComponent(item.uuid)}`;
                    return `<tr id="row-notulen-${item.id}">
                        <td style="font-weight:700; color:#64748B;">${idx + 1}</td>
                        <td>
                            <strong style="color:#1D3B5E; display:block; font-size:13.5px;">${esc(item.judul)}</strong>
                            <code style="font-size:11.5px; color:#64748B;">${esc(item.nomor_notulen || '-')}</code>
                            ${item.nama_kategori ? `<span style="margin-left:6px; font-size:11px; color:#0D7A87; font-weight:600;">· ${esc(item.nama_kategori)}</span>` : ''}
                        </td>
                        <td>
                            <div style="font-weight:600; color:#1E293B;">${esc(item.tanggal_rapat || '-')}</div>
                            <small style="color:#64748B;">${esc(item.tempat || '-')} · ${esc(item.notulis || '-')}</small>
                        </td>
                        <td>${fmtBadge}</td>
                        <td><span class="notes-badge notes-badge--final"><iconify-icon icon="solar:check-circle-bold" width="13"></iconify-icon> PDF Siap</span></td>
                        <td style="text-align:center;">
                            <div style="display:inline-flex; align-items:center; gap:6px;">
                                <button type="button" class="ilm-table-btn btn-preview-notulen" data-id="${item.id}" title="Pratinjau Struktur">
                                    <iconify-icon icon="solar:eye-linear" width="16"></iconify-icon>
                                </button>
                                <a href="${pdfHref}" target="_blank" class="ilm-table-btn ilm-table-btn--primary" title="Lihat / Unduh PDF A4">
                                    <iconify-icon icon="solar:file-download-bold" width="15"></iconify-icon>&nbsp;PDF
                                </a>
                                <button type="button" class="ilm-table-btn ilm-table-btn--rose btn-del-notulen" data-id="${item.id}" title="Hapus">
                                    <iconify-icon icon="solar:trash-bin-trash-bold" width="15"></iconify-icon>
                                </button>
                            </div>
                        </td>
                    </tr>`;
                }).join('') + `</tbody></table></div>`;
        }

        // Bind Pratinjau Struktur
        host.querySelectorAll('.btn-preview-notulen').forEach(btn => {
            btn.addEventListener('click', async () => {
                const id = btn.dataset.id;
                try {
                    const r = await fetch(`?ajax=1&action=detail&id=${encodeURIComponent(id)}`);
                    const res = await r.json();
                    if (!res.success) return Ilmuna.error('Gagal', res.message);
                    const d = res.data;
                    const doc = d.structured || {};
                    document.getElementById('previewModalTitle').textContent = d.judul || 'Pratinjau Notulen';
                    document.getElementById('previewModalSub').textContent = `${d.nomor_notulen || '-'} · ${d.tanggal_rapat || '-'} · ${d.has_tables ? 'Mode Tabel Kondisional' : 'Mode Narasi & Poin Bersih'}`;
                    document.getElementById('previewPdfBtn').href = `${window.ILMUNA_BASE_URL}/api/pdf-download?uuid=${encodeURIComponent(d.uuid)}`;

                    let html = `<div style="background:#F0FDFA; border:1px solid #99F6E4; border-radius:12px; padding:12px 14px; margin-bottom:14px;">
                        <div style="font-size:11px; font-weight:800; color:#0D7A87; text-transform:uppercase; margin-bottom:4px;">Ringkasan Eksekutif</div>
                        <p style="margin:0; color:#1E293B;">${esc(doc.ringkasan_eksekutif || '-')}</p>
                    </div>`;

                    (doc.sections || []).forEach((s, i) => {
                        html += `<div style="margin-bottom:12px;">
                            <strong style="color:#1D3B5E; display:block; margin-bottom:4px;">${i + 1}. ${esc(s.judul)}</strong>
                            ${s.narasi ? `<p style="margin:0 0 6px;">${esc(s.narasi)}</p>` : ''}
                            ${(s.poin && s.poin.length) ? `<ul style="margin:0; padding-left:20px;">${s.poin.map(p => `<li>${esc(p)}</li>`).join('')}</ul>` : ''}
                        </div>`;
                    });

                    if (doc.has_tables && doc.tables && doc.tables.length) {
                        doc.tables.forEach(t => {
                            html += `<div style="margin:14px 0;">
                                <strong style="color:#1D3B5E; display:block; margin-bottom:6px;">${esc(t.judul)}</strong>
                                <div class="ilm-table-responsive"><table class="ilm-table">
                                    <thead><tr>${(t.kolom || []).map(c => `<th>${esc(c)}</th>`).join('')}</tr></thead>
                                    <tbody>${(t.baris || []).map(rw => `<tr>${rw.map(cl => `<td>${esc(cl)}</td>`).join('')}</tr>`).join('')}</tbody>
                                </table></div>
                            </div>`;
                        });
                    } else {
                        html += `<div style="font-size:12px; color:#0369A1; background:#E0F2FE; border-radius:10px; padding:9px 12px; margin-top:10px;">
                            <iconify-icon icon="solar:info-circle-bold" width="15" style="vertical-align:middle;"></iconify-icon>
                            ${esc(d.table_detection_reason || 'Tidak ada data tabel — dirapikan dalam narasi & poin bersih.')}
                        </div>`;
                    }
                    document.getElementById('previewModalBody').innerHTML = html;
                    openIlmunaModal('modalPreviewNotulen');
                } catch (_) {
                    Ilmuna.error('Kesalahan', 'Gagal memuat pratinjau notulen.');
                }
            });
        });

        // Bind Hapus In-Place (Zero Reload)
        host.querySelectorAll('.btn-del-notulen').forEach(btn => {
            btn.addEventListener('click', async () => {
                const id = btn.dataset.id;
                const ok = await Ilmuna.confirm('error', 'Hapus Notulen?', 'Dokumen notulen dan berkas PDF terkait akan dihapus permanen.', 'Ya, Hapus', 'Batal');
                if (!ok) return;
                const fd = new FormData();
                fd.append('action', 'delete');
                fd.append('id', id);
                fd.append('_csrf', window.NOTES_CSRF);
                const r = await fetch('?ajax=1', { method: 'POST', body: fd });
                const res = await r.json();
                if (!res.success) return Ilmuna.error('Gagal', res.message);
                const el = document.getElementById(`row-notulen-${id}`);
                if (el) {
                    el.classList.add('row-smooth-out');
                    setTimeout(() => {
                        state.notulen = state.notulen.filter(x => String(x.id) !== String(id));
                        renderNotulenView();
                    }, 300);
                }
                Ilmuna.success('Berhasil Dihapus', res.message);
            });
        });
    }

    function renderAuxTabs() {
        document.getElementById('badgeJobs').textContent = String(state.jobs.length);
        document.getElementById('badgeKategori').textContent = String(state.kategori.length);
        document.getElementById('badgeKop').textContent = String(state.instansi.length);

        const jb = document.getElementById('jobsTableBody');
        jb.innerHTML = state.jobs.length
            ? state.jobs.map(j => `<tr>
                <td><code>${esc((j.job_uid || '').slice(0, 8))}</code></td>
                <td><strong style="color:#1D3B5E;">${esc(j.notulen_judul)}</strong></td>
                <td><span class="notes-badge notes-badge--narasi">${esc(j.provider)}</span></td>
                <td><span class="notes-badge notes-badge--final">${esc(j.stage)}</span></td>
                <td><strong>${esc(j.progress_pct)}%</strong></td>
                <td style="color:#64748B;">${esc(j.finished_at || '-')}</td>
              </tr>`).join('')
            : '<tr><td colspan="6" style="text-align:center; padding:32px; color:#64748B;">Belum ada riwayat antrean Python AI.</td></tr>';

        document.getElementById('kategoriGrid').innerHTML = state.kategori.map(k => `
            <div class="ilm-compact-card" style="border-top: 4px solid ${esc(k.warna_hex)};">
                <div style="display:flex; align-items:center; gap:9px; margin-bottom:8px; color:${esc(k.warna_hex)};">
                    <iconify-icon icon="${esc(k.ikon_solar)}" width="22"></iconify-icon>
                    <strong style="color:#1D3B5E; font-family:'Outfit',sans-serif; font-size:15px;">${esc(k.nama_kategori)}</strong>
                </div>
                <p style="margin:0; font-size:12.5px; color:#64748B; line-height:1.5;">${esc(k.deskripsi || '')}</p>
            </div>
        `).join('');

        document.getElementById('kopList').innerHTML = state.instansi.length
            ? state.instansi.map(ins => {
                const isDef = Number(ins.is_default) === 1;
                const logoSrc = ins.logo_path
                    ? `${window.ILMUNA_BASE_URL}/${String(ins.logo_path).replace(/^\/+/, '')}`
                    : `${window.ILMUNA_BASE_URL}/assets/images/logo.png`;
                return `<div class="ilm-compact-card" id="card-kop-${ins.id}" style="border-left: 4px solid ${isDef ? '#0D7A87' : '#CBD5E1'};">
                    <div>
                        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:10px; margin-bottom:10px;">
                            <div style="display:flex; align-items:center; gap:11px; min-width:0;">
                                <img src="${esc(logoSrc)}" alt="Logo" style="width:42px; height:42px; object-fit:contain; border-radius:10px; border:1px solid #E2E8F0; background:#F8FAFC; padding:3px; flex-shrink:0;">
                                <div style="min-width:0;">
                                    <strong style="color:#1D3B5E; font-family:'Outfit',sans-serif; font-size:15px; display:block; line-height:1.25;">${esc(ins.nama_instansi)}</strong>
                                    <div style="color:#0D7A87; font-size:12.5px; font-weight:700; margin-top:2px;">${esc(ins.sub_judul_kop || '-')}</div>
                                </div>
                            </div>
                            ${isDef ? '<span class="notes-badge notes-badge--final"><iconify-icon icon="solar:star-bold" width="12"></iconify-icon> Default Kop PDF</span>' : ''}
                        </div>
                        <div style="color:#64748B; font-size:12.5px; line-height:1.55;">
                            <div>${esc(ins.alamat || '-')}</div>
                            <div>${esc(ins.kontak || '-')} ${ins.kota_ttd ? `· Kota TTD: <strong>${esc(ins.kota_ttd)}</strong>` : ''}</div>
                        </div>
                        <div style="margin-top:10px; padding:10px 12px; border-radius:11px; background:#F8FAFC; border:1px solid #E2E8F0; font-size:12px; color:#334155; display:grid; gap:4px;">
                            <div><strong>Pimpinan:</strong> ${esc(ins.pimpinan_nama || '-')} <span style="color:#64748B;">(${esc(ins.pimpinan_jabatan || '-')}${ins.pimpinan_nip ? ' · NIP. ' + esc(ins.pimpinan_nip) : ''})</span></div>
                            <div><strong>Notulis:</strong> ${esc(ins.notulis_default_nama || '-')} <span style="color:#64748B;">(${esc(ins.notulis_default_jabatan || '-')}${ins.notulis_default_nip ? ' · NIP. ' + esc(ins.notulis_default_nip) : ''})</span></div>
                        </div>
                    </div>
                    <div class="ilm-compact-card__footer" style="margin-top:12px;">
                        <div>
                            ${!isDef ? `<button type="button" class="ilm-table-btn btn-default-kop" data-id="${ins.id}" style="width:auto; padding:0 11px; font-size:11.5px; font-weight:700; gap:5px;" title="Jadikan Default Kop PDF">
                                <iconify-icon icon="solar:star-linear" width="14"></iconify-icon> Jadikan Default
                            </button>` : '<span style="font-size:11.5px; color:#0D7A87; font-weight:700;">Aktif pada PDF A4</span>'}
                        </div>
                        <div style="display:inline-flex; gap:6px;">
                            <button type="button" class="ilm-table-btn ilm-table-btn--primary btn-edit-kop" data-id="${ins.id}" title="Edit Kop & TTD">
                                <iconify-icon icon="solar:pen-new-square-bold" width="15"></iconify-icon>&nbsp;Edit
                            </button>
                            ${state.instansi.length > 1 ? `<button type="button" class="ilm-table-btn ilm-table-btn--rose btn-del-kop" data-id="${ins.id}" title="Hapus Preset Kop">
                                <iconify-icon icon="solar:trash-bin-trash-bold" width="15"></iconify-icon>
                            </button>` : ''}
                        </div>
                    </div>
                </div>`;
            }).join('')
            : '<div style="grid-column:1/-1; text-align:center; padding:32px; color:#64748B;">Belum ada preset kop instansi. Klik <strong>Tambah Preset Kop</strong>.</div>';

        // Sinkronkan dropdown Preset Kop di Studio Rekam Suara
        syncInstansiDropdown();

        // Bind aksi Edit / Set Default / Hapus Kop (Zero Page Reload)
        document.querySelectorAll('.btn-edit-kop').forEach(btn => {
            btn.addEventListener('click', () => {
                const found = state.instansi.find(x => String(x.id) === String(btn.dataset.id));
                if (found) openKopModal(found);
            });
        });

        document.querySelectorAll('.btn-default-kop').forEach(btn => {
            btn.addEventListener('click', async () => {
                const fd = new FormData();
                fd.append('action', 'set_default_instansi');
                fd.append('id', btn.dataset.id);
                fd.append('_csrf', window.NOTES_CSRF);
                try {
                    const r = await fetch('?ajax=1', { method: 'POST', body: fd });
                    const res = await r.json();
                    if (!res.success) return Ilmuna.error('Gagal', res.message);
                    state.instansi = res.data.instansi || [];
                    renderAuxTabs();
                    Ilmuna.success('Default Diperbarui', res.message);
                } catch (_) {
                    Ilmuna.error('Kesalahan', 'Gagal mengubah preset kop default.');
                }
            });
        });

        document.querySelectorAll('.btn-del-kop').forEach(btn => {
            btn.addEventListener('click', async () => {
                const ok = await Ilmuna.confirm('error', 'Hapus Preset Kop?', 'Preset kop instansi ini akan dihapus dari database.', 'Ya, Hapus', 'Batal');
                if (!ok) return;
                const fd = new FormData();
                fd.append('action', 'delete_instansi');
                fd.append('id', btn.dataset.id);
                fd.append('_csrf', window.NOTES_CSRF);
                try {
                    const r = await fetch('?ajax=1', { method: 'POST', body: fd });
                    const res = await r.json();
                    if (!res.success) return Ilmuna.error('Gagal', res.message);
                    state.instansi = res.data.instansi || [];
                    renderAuxTabs();
                    Ilmuna.success('Berhasil Dihapus', res.message);
                } catch (_) {
                    Ilmuna.error('Kesalahan', 'Gagal menghapus preset kop.');
                }
            });
        });
    }

    function syncInstansiDropdown() {
        const sel = document.getElementById('inpInstansi');
        if (!sel) return;
        const prev = sel.value;
        sel.innerHTML = state.instansi.map(ins =>
            `<option value="${ins.id}" ${Number(ins.is_default) === 1 ? 'selected' : ''}>${esc(ins.nama_instansi)}${Number(ins.is_default) === 1 ? ' (Default)' : ''}</option>`
        ).join('');
        if (prev && state.instansi.some(x => String(x.id) === String(prev))) {
            sel.value = prev;
        }
        applyKopDefaultsToStudio(false);
    }

    function applyKopDefaultsToStudio(force) {
        const sel = document.getElementById('inpInstansi');
        const pimpInp = document.getElementById('inpPimpinan');
        const notInp = document.getElementById('inpNotulis');
        if (!sel) return;
        const chosen = state.instansi.find(x => String(x.id) === String(sel.value)) || state.instansi[0];
        if (!chosen) return;
        if (pimpInp && (force || !pimpInp.value.trim())) {
            pimpInp.value = chosen.pimpinan_nama || '';
        }
        if (notInp && (force || !notInp.value.trim())) {
            notInp.value = chosen.notulis_default_nama || notInp.defaultValue || '';
        }
    }

    function openKopModal(item = null) {
        const isEdit = !!item;
        document.getElementById('kopModalTitle').textContent = isEdit ? 'Edit Preset Kop & TTD PDF' : 'Tambah Preset Kop & TTD PDF';
        document.getElementById('kopId').value = isEdit ? String(item.id) : '0';
        document.getElementById('kopNamaInstansi').value = isEdit ? (item.nama_instansi || '') : '';
        document.getElementById('kopSubJudul').value = isEdit ? (item.sub_judul_kop || '') : '';
        document.getElementById('kopAlamat').value = isEdit ? (item.alamat || '') : '';
        document.getElementById('kopKontak').value = isEdit ? (item.kontak || '') : '';
        document.getElementById('kopKotaTtd').value = isEdit ? (item.kota_ttd || '') : '';
        document.getElementById('kopPimpNama').value = isEdit ? (item.pimpinan_nama || '') : '';
        document.getElementById('kopPimpJab').value = isEdit ? (item.pimpinan_jabatan || '') : '';
        document.getElementById('kopPimpNip').value = isEdit ? (item.pimpinan_nip || '') : '';
        document.getElementById('kopNotNama').value = isEdit ? (item.notulis_default_nama || '') : '';
        document.getElementById('kopNotJab').value = isEdit ? (item.notulis_default_jabatan || '') : '';
        document.getElementById('kopNotNip').value = isEdit ? (item.notulis_default_nip || '') : '';
        document.getElementById('kopIsDefault').checked = isEdit ? (Number(item.is_default) === 1) : (state.instansi.length === 0);
        document.getElementById('kopLogoFile').value = '';
        document.getElementById('kopRemoveLogo').checked = false;
        const hasCustomLogo = isEdit && !!item.logo_path;
        document.getElementById('kopRemoveLogoWrap').style.display = hasCustomLogo ? 'inline-flex' : 'none';
        document.getElementById('kopLogoPreview').src = hasCustomLogo
            ? `${window.ILMUNA_BASE_URL}/${String(item.logo_path).replace(/^\/+/, '')}`
            : `${window.ILMUNA_BASE_URL}/assets/images/logo.png`;
        openIlmunaModal('modalKopInstansi');
    }

    document.getElementById('btnAddKop').addEventListener('click', () => openKopModal(null));
    document.getElementById('inpInstansi').addEventListener('change', () => applyKopDefaultsToStudio(true));
    document.getElementById('kopLogoFile').addEventListener('change', function () {
        if (this.files && this.files[0]) {
            const reader = new FileReader();
            reader.onload = (ev) => { document.getElementById('kopLogoPreview').src = ev.target.result; };
            reader.readAsDataURL(this.files[0]);
            document.getElementById('kopRemoveLogo').checked = false;
        }
    });

    document.getElementById('formKopInstansi').addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('btnSaveKop');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<iconify-icon icon="solar:refresh-bold"></iconify-icon> <span>Menyimpan…</span>';
        try {
            const fd = new FormData(this);
            fd.append('action', 'save_instansi');
            fd.append('_csrf', window.NOTES_CSRF);
            const r = await fetch('?ajax=1', { method: 'POST', body: fd });
            const res = await r.json();
            if (!res.success) return Ilmuna.error('Gagal Menyimpan', res.message);
            state.instansi = res.data.instansi || [];
            renderAuxTabs();
            closeIlmunaModal('modalKopInstansi');
            const card = document.getElementById(`card-kop-${res.data.id}`);
            if (card) card.classList.add('row-flash');
            Ilmuna.success('Preset Kop Disimpan', res.message);
        } catch (_) {
            Ilmuna.error('Kesalahan Jaringan', 'Gagal menyimpan preset kop instansi.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    });

    async function loadAllData() {
        try {
            const resp = await fetch('?ajax=1&action=list');
            const res = await resp.json();
            if (!res.success) return Ilmuna.error('Gagal Memuat', res.message);
            state.notulen = res.data.notulen || [];
            state.jobs = res.data.jobs || [];
            state.kategori = res.data.kategori || [];
            state.instansi = res.data.instansi || [];
            renderNotulenView();
            renderAuxTabs();
        } catch (err) {
            Ilmuna.error('Koneksi Gagal', 'Tidak dapat memuat data dari server.');
        }
    }

    // 6. Studio Rekam Suara + Contoh Cepat Uji Tabel vs Narasi
    let recorder = null;
    function ensureRecorder() {
        if (recorder) return recorder;
        recorder = new IlmunaVoiceRecorder({
            canvas: document.getElementById('recWaveCanvas'),
            timerEl: document.getElementById('recTimer'),
            statusEl: document.getElementById('recStatusPill'),
            transcriptEl: document.getElementById('inpTranscript'),
            previewAudioEl: document.getElementById('recPreviewAudio'),
            onStateChange: (st) => {
                document.getElementById('btnRecStart').disabled = (st === 'recording' || st === 'paused');
                document.getElementById('btnRecPause').disabled = (st !== 'recording' && st !== 'paused');
                document.getElementById('btnRecStop').disabled = (st !== 'recording' && st !== 'paused');
            }
        });
        return recorder;
    }

    const openStudio = () => { ensureRecorder(); applyKopDefaultsToStudio(false); openIlmunaModal('modalVoiceStudio'); };
    document.getElementById('btnOpenStudio').addEventListener('click', openStudio);
    document.getElementById('btnDockRecord').addEventListener('click', openStudio);
    document.getElementById('btnRecStart').addEventListener('click', () => ensureRecorder().start());
    document.getElementById('btnRecPause').addEventListener('click', () => ensureRecorder().togglePause());
    document.getElementById('btnRecStop').addEventListener('click', () => ensureRecorder().stop());
    document.getElementById('btnRecReset').addEventListener('click', () => ensureRecorder().reset());

    document.getElementById('inpAudioUpload').addEventListener('change', function () {
        const lbl = document.getElementById('audioUploadLabel');
        if (this.files && this.files[0]) {
            lbl.textContent = `Berkas dipilih: ${this.files[0].name} (${(this.files[0].size / 1024 / 1024).toFixed(2)} MB)`;
        } else {
            lbl.textContent = 'Atau unggah berkas rekaman audio rapat (Opsional)';
        }
    });

    document.getElementById('btnSampleTable').addEventListener('click', () => {
        document.getElementById('inpJudul').value = 'Rapat Panitia Peringatan Hari Besar Islam';
        document.getElementById('inpTranscript').value = 'Eee assalamualaikum bapak ibu, anu hari ini kita membahas persiapan kegiatan PHBI sekolah. Bapak Ahmad bertugas menyusun proposal kegiatan maksimal tanggal 24 Desember 2026. Ibu Siti bertugas menyiapkan konsumsi dan daftar hadir paling lambat tanggal 26 Desember 2026. Tim Media bertugas mencetak spanduk dan dokumentasi deadline tanggal 27 Desember 2026. Estimasi biaya konsumsi sebesar Rp 1.500.000. Estimasi biaya dekorasi dan spanduk sebesar Rp 750.000. Disepakati kegiatan dilaksanakan hari Minggu pagi di aula sekolah.';
        Ilmuna.info('Contoh Terisi', 'Klik "Proses Python & Buat PDF" untuk melihat tabel tugas & RAB otomatis.');
    });

    document.getElementById('btnSampleNarasi').addEventListener('click', () => {
        document.getElementById('inpJudul').value = 'Briefing & Refleksi Pembelajaran Semester Ganjil';
        document.getElementById('inpTranscript').value = 'Hmm selamat pagi rekan-rekan guru semuanya, eee hari ini kita mengadakan evaluasi ringan pembelajaran semester ganjil. Secara umum suasana kelas sudah sangat kondusif dan siswa aktif dalam diskusi kelompok. Komunikasi hangat dengan wali murid perlu terus dijaga agar perkembangan karakter siswa terpantau dengan baik. Disepakati budaya salam pagi dan doa bersama sebelum jam pertama tetap dipertahankan di semua rombel.';
        Ilmuna.info('Contoh Terisi', 'Klik "Proses Python & Buat PDF" untuk melihat hasil narasi bersih tanpa tabel paksaan.');
    });

    // 7. Submit ke PHP -> Python Pipeline -> PDF A4 (Zero Reload In-Place)
    document.getElementById('formVoiceNotulen').addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('btnSubmitNotulen');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<iconify-icon icon="solar:refresh-bold"></iconify-icon> <span>Memproses Python &amp; PDF…</span>';

        try {
            const fd = new FormData(this);
            fd.append('_csrf', window.NOTES_CSRF);

            const rec = ensureRecorder();
            const uploadInp = document.getElementById('inpAudioUpload');
            if (uploadInp && uploadInp.files && uploadInp.files[0]) {
                fd.append('audio_file', uploadInp.files[0]);
                fd.append('sumber_audio', 'upload');
            } else if (rec.audioBlob) {
                fd.append('audio_file', rec.audioBlob, 'rekaman_rapat.webm');
                fd.append('sumber_audio', 'recorder');
                fd.append('durasi_detik', String(rec.seconds || 0));
            }

            const resp = await fetch('api/quick-process', { method: 'POST', body: fd });
            const res = await resp.json();
            if (!res.success) {
                Ilmuna.error('Proses Gagal', res.message || 'Gagal memproses notulen.');
                return;
            }

            closeIlmunaModal('modalVoiceStudio');
            rec.reset();
            this.reset();
            document.getElementById('audioUploadLabel').textContent = 'Atau unggah berkas rekaman audio rapat (Opsional)';
            await loadAllData();
            const newEl = document.getElementById(`row-notulen-${res.data.id}`);
            if (newEl) newEl.classList.add('row-smooth-in');

            Ilmuna.success('Notulen PDF Siap!', res.message);
        } catch (err) {
            Ilmuna.error('Kesalahan Jaringan', 'Gagal mengirim data ke pipeline server.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    });

    loadAllData();
});
</script>

<?php require_once BASE_PATH . '/includes/footer.php'; ?>
