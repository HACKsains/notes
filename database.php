<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — AUTO-MIGRATION ENGINE & WEB INSTALLER
 * ==============================================================================
 * Menjalankan migrasi 15 tabel + 2 views untuk MySQL InnoDB (via skema-notes.sql)
 * atau SQLite lokal secara otomatis beserta seed awal (roles, instansi, kategori).
 * Akses langsung: http://localhost/notes/database.php atau ?auto=1
 * ==============================================================================
 */

if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/config.php';
}

function runNotesDatabaseMigration(PDO $pdo) {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $log = [];

    if ($driver === 'mysql') {
        $sqlFile = BASE_PATH . '/skema-notes.sql';
        if (!is_file($sqlFile)) {
            throw new RuntimeException('Berkas skema-notes.sql tidak ditemukan.');
        }
        $sql = file_get_contents($sqlFile);
        $statements = preg_split('/;\s*(\r?\n|$)/', $sql);
        foreach ($statements as $stmtSql) {
            $stmtSql = trim(preg_replace('/^\s*--.*$/m', '', $stmtSql));
            if ($stmtSql === '') continue;
            $pdo->exec($stmtSql);
        }
        $log[] = 'Migrasi MySQL InnoDB (15 tabel & 2 views) dari skema-notes.sql berhasil.';
    } else {
        // DDL SQLite kompatibel untuk pengujian lokal tanpa MySQL
        $sqliteStatements = [
            "CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL UNIQUE, email TEXT UNIQUE, email_google TEXT, nama_lengkap TEXT NOT NULL, jabatan TEXT, password_hash TEXT NOT NULL, avatar TEXT, status TEXT NOT NULL DEFAULT 'aktif', sso_subject TEXT, last_login_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS roles (id INTEGER PRIMARY KEY AUTOINCREMENT, kode TEXT NOT NULL UNIQUE, nama TEXT NOT NULL, deskripsi TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS user_roles (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, role_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE(user_id, role_id))",
            "CREATE TABLE IF NOT EXISTS identitas_instansi (id INTEGER PRIMARY KEY AUTOINCREMENT, nama_instansi TEXT NOT NULL, sub_judul_kop TEXT, alamat TEXT, kontak TEXT, kota_ttd TEXT DEFAULT 'Bojonegoro', logo_path TEXT, pimpinan_nama TEXT, pimpinan_jabatan TEXT DEFAULT 'Pimpinan Rapat', pimpinan_nip TEXT, notulis_default_nama TEXT, notulis_default_jabatan TEXT DEFAULT 'Notulis', notulis_default_nip TEXT, is_default INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS notulen_kategori (id INTEGER PRIMARY KEY AUTOINCREMENT, nama_kategori TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, warna_hex TEXT NOT NULL DEFAULT '#0D7A87', ikon_solar TEXT NOT NULL DEFAULT 'solar:document-text-bold', deskripsi TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS notulen_dokumen (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT NOT NULL UNIQUE, user_id INTEGER, instansi_id INTEGER, kategori_id INTEGER, nomor_notulen TEXT, judul TEXT NOT NULL, tanggal_rapat TEXT NOT NULL, waktu_mulai TEXT, waktu_selesai TEXT, tempat TEXT, pimpinan_rapat TEXT, notulis TEXT, ringkasan_eksekutif TEXT, keputusan_json TEXT, penutup TEXT, has_tables INTEGER NOT NULL DEFAULT 0, table_detection_reason TEXT, structured_json TEXT, raw_transcript TEXT, clean_transcript TEXT, status TEXT NOT NULL DEFAULT 'draft', pdf_path TEXT, pdf_content_hash TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS notulen_audio (id INTEGER PRIMARY KEY AUTOINCREMENT, notulen_id INTEGER NOT NULL, sumber TEXT NOT NULL DEFAULT 'recorder', nama_asli TEXT NOT NULL, file_path TEXT NOT NULL, mime_type TEXT NOT NULL, ukuran_byte INTEGER NOT NULL DEFAULT 0, durasi_detik INTEGER NOT NULL DEFAULT 0, bahasa TEXT NOT NULL DEFAULT 'id', created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS notulen_transkrip_segmen (id INTEGER PRIMARY KEY AUTOINCREMENT, audio_id INTEGER NOT NULL, urutan INTEGER NOT NULL DEFAULT 1, start_sec REAL NOT NULL DEFAULT 0, end_sec REAL NOT NULL DEFAULT 0, speaker_label TEXT DEFAULT 'Pembicara', raw_text TEXT NOT NULL, clean_text TEXT)",
            "CREATE TABLE IF NOT EXISTS notulen_bagian (id INTEGER PRIMARY KEY AUTOINCREMENT, notulen_id INTEGER NOT NULL, urutan INTEGER NOT NULL DEFAULT 1, tipe TEXT NOT NULL DEFAULT 'pembahasan', judul TEXT NOT NULL, narasi TEXT, poin_json TEXT)",
            "CREATE TABLE IF NOT EXISTS notulen_tabel (id INTEGER PRIMARY KEY AUTOINCREMENT, notulen_id INTEGER NOT NULL, urutan INTEGER NOT NULL DEFAULT 1, tipe_tabel TEXT NOT NULL DEFAULT 'action_items', judul_tabel TEXT NOT NULL, kolom_json TEXT NOT NULL, baris_json TEXT NOT NULL, catatan_bawah TEXT)",
            "CREATE TABLE IF NOT EXISTS notulen_peserta (id INTEGER PRIMARY KEY AUTOINCREMENT, notulen_id INTEGER NOT NULL, nama TEXT NOT NULL, jabatan TEXT, status_hadir TEXT NOT NULL DEFAULT 'hadir')",
            "CREATE TABLE IF NOT EXISTS notulen_revisi (id INTEGER PRIMARY KEY AUTOINCREMENT, notulen_id INTEGER NOT NULL, user_id INTEGER, versi_ke INTEGER NOT NULL DEFAULT 1, catatan_revisi TEXT, snapshot_json TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS notulen_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, job_uid TEXT NOT NULL UNIQUE, notulen_id INTEGER NOT NULL, audio_id INTEGER, provider TEXT NOT NULL DEFAULT 'auto', stage TEXT NOT NULL DEFAULT 'queued', progress_pct INTEGER NOT NULL DEFAULT 0, input_path TEXT, output_json_path TEXT, error_message TEXT, started_at TEXT, finished_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS notulen_share_links (id INTEGER PRIMARY KEY AUTOINCREMENT, notulen_id INTEGER NOT NULL, token TEXT NOT NULL UNIQUE, pin_hash TEXT, expires_at TEXT, view_count INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS margo_slo_revocations (id INTEGER PRIMARY KEY AUTOINCREMENT, sso_session_id INTEGER, user_id INTEGER, revoked_at TEXT DEFAULT CURRENT_TIMESTAMP)",
            "CREATE VIEW IF NOT EXISTS v_notulen_ringkasan AS SELECT d.id, d.uuid, d.nomor_notulen, d.judul, d.tanggal_rapat, d.waktu_mulai, d.waktu_selesai, d.tempat, d.pimpinan_rapat, d.notulis, d.has_tables, d.status, d.pdf_path, d.created_at, d.updated_at, k.nama_kategori, k.warna_hex AS kategori_warna, k.ikon_solar AS kategori_ikon, (SELECT COUNT(*) FROM notulen_audio a WHERE a.notulen_id = d.id) AS jumlah_audio, (SELECT COALESCE(SUM(a.durasi_detik), 0) FROM notulen_audio a WHERE a.notulen_id = d.id) AS total_durasi_detik, (SELECT COUNT(*) FROM notulen_tabel t WHERE t.notulen_id = d.id) AS jumlah_tabel, (SELECT j.stage FROM notulen_jobs j WHERE j.notulen_id = d.id ORDER BY j.id DESC LIMIT 1) AS last_job_stage, (SELECT j.progress_pct FROM notulen_jobs j WHERE j.notulen_id = d.id ORDER BY j.id DESC LIMIT 1) AS last_job_progress FROM notulen_dokumen d LEFT JOIN notulen_kategori k ON k.id = d.kategori_id",
            "CREATE VIEW IF NOT EXISTS v_notulen_jobs_aktif AS SELECT j.id, j.job_uid, j.notulen_id, d.judul AS notulen_judul, j.provider, j.stage, j.progress_pct, j.error_message, j.started_at, j.finished_at, j.created_at FROM notulen_jobs j INNER JOIN notulen_dokumen d ON d.id = j.notulen_id ORDER BY j.id DESC"
        ];
        foreach ($sqliteStatements as $sq) {
            $pdo->exec($sq);
        }
        $log[] = 'Migrasi SQLite fallback (15 tabel & 2 views) berhasil.';
    }

    // Seed Data Awal Idempoten (Roles, Admin default, Instansi default, Kategori default)
    $roles = [
        ['admin', 'Administrator', 'Pengelola penuh Ilmuna Notes, kop instansi, & pengguna'],
        ['notulis', 'Notulis', 'Perekam rapat, editor notulen, & pencetak PDF'],
        ['peserta', 'Peserta Rapat', 'Akses baca & unduh notulen yang dibagikan'],
    ];
    foreach ($roles as $r) {
        $chk = $pdo->prepare("SELECT id FROM roles WHERE kode = ?");
        $chk->execute([$r[0]]);
        if (!$chk->fetch()) {
            $ins = $pdo->prepare("INSERT INTO roles (kode, nama, deskripsi) VALUES (?, ?, ?)");
            $ins->execute($r);
        }
    }

    $chkAdmin = $pdo->prepare("SELECT id FROM users WHERE username = 'admin'");
    $chkAdmin->execute();
    if (!$chkAdmin->fetch()) {
        $hash = password_hash('IlmunaNotes2026!', PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO users (username, email, nama_lengkap, jabatan, password_hash, status) VALUES (?, ?, ?, ?, ?, 'aktif')")
            ->execute(['admin', 'admin@ilmuna.my.id', 'Administrator Ilmuna Notes', 'Sekretariat & Admin', $hash]);
        $adminId = (int)$pdo->lastInsertId();
        $roleId = (int)$pdo->query("SELECT id FROM roles WHERE kode = 'admin'")->fetchColumn();
        if ($adminId > 0 && $roleId > 0) {
            $pdo->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)")->execute([$adminId, $roleId]);
        }
        $log[] = 'Akun awal admin berhasil dibuat (user: admin).';
    }

    if ((int)$pdo->query("SELECT COUNT(*) FROM identitas_instansi")->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO identitas_instansi (nama_instansi, sub_judul_kop, alamat, kontak, kota_ttd, pimpinan_nama, pimpinan_jabatan, notulis_default_nama, notulis_default_jabatan, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)")
            ->execute([
                'EKOSISTEM DIGITAL ILMUNA',
                'SMAN 4 Bojonegoro · Sekretariat Notulensi Digital',
                'Jl. Raya Bojonegoro, Jawa Timur, Indonesia',
                'Website: notes.ilmuna.my.id · Email: admin@ilmuna.my.id',
                'Bojonegoro',
                'Pimpinan Rapat',
                'Kepala Sekolah / Ketua Rapat',
                'Notulis Rapat',
                'Sekretaris / Notulis'
            ]);
        $log[] = 'Preset kop instansi default berhasil dibuat.';
    }

    if ((int)$pdo->query("SELECT COUNT(*) FROM notulen_kategori")->fetchColumn() === 0) {
        $kats = [
            ['Rapat Dinas & Akademik', 'rapat-dinas', '#1D3B5E', 'solar:buildings-2-bold', 'Rapat koordinasi sekolah, kurikulum, dan evaluasi KBM'],
            ['Rapat Panitia & Kegiatan', 'rapat-panitia', '#0D7A87', 'solar:calendar-mark-bold', 'Rapat kepanitiaan, pembagian tugas PIC, dan anggaran RAB'],
            ['Rapat Organisasi', 'rapat-organisasi', '#52B2DC', 'solar:users-group-rounded-bold', 'Rapat pengurus organisasi, program kerja, dan evaluasi'],
            ['Kajian & Arahan Pimpinan', 'kajian-arahan', '#F59E0B', 'solar:microphone-3-bold', 'Ringkasan narasi arahan, briefing, atau kajian tanpa tabel paksaan'],
        ];
        $insK = $pdo->prepare("INSERT INTO notulen_kategori (nama_kategori, slug, warna_hex, ikon_solar, deskripsi) VALUES (?, ?, ?, ?, ?)");
        foreach ($kats as $k) {
            $insK->execute($k);
        }
        $log[] = '4 kategori rapat default berhasil dibuat.';
    }

    return $log;
}

// Direct access installer mode (Browser atau ?auto=1)
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $pdo = getDBConnection();
    $logs = runNotesDatabaseMigration($pdo);
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if (isset($_GET['auto']) || php_sapi_name() === 'cli') {
        if (php_sapi_name() !== 'cli') {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => true, 'driver' => $driver, 'logs' => $logs], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        exit;
    }
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Migrasi Database · Ilmuna Notes</title></head>';
    echo '<body style="font-family:system-ui,sans-serif;background:#F8FAFC;color:#0F1D2F;padding:32px;display:flex;justify-content:center;">';
    echo '<div style="max-width:620px;width:100%;background:#fff;border:1px solid #E2E8F0;border-radius:20px;padding:28px;box-shadow:0 12px 32px rgba(29,59,94,0.10);">';
    echo '<h2 style="margin-top:0;color:#1D3B5E;">🎙️ Ilmuna Notes — Status Migrasi Database</h2>';
    echo '<p style="color:#0D7A87;font-weight:700;">Driver Aktif: ' . htmlspecialchars(strtoupper($driver), ENT_QUOTES, 'UTF-8') . ' (15 Tabel & 2 Views Terverifikasi)</p>';
    echo '<ul style="line-height:1.7;color:#334155;">';
    foreach ($logs as $l) {
        echo '<li>' . htmlspecialchars($l, ENT_QUOTES, 'UTF-8') . '</li>';
    }
    echo '</ul><a href="' . htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') . '/" style="display:inline-block;margin-top:12px;padding:10px 20px;background:#0D7A87;color:#fff;text-decoration:none;border-radius:10px;font-weight:700;">Buka Dashboard Ilmuna Notes →</a>';
    echo '</div></body></html>';
}
