-- ==============================================================================
-- ILMUNA NOTES — SKEMA RESMI BASIS DATA (15 TABEL INNODB & 2 VIEWS)
-- Kompatibel: MySQL 8.0+ / MariaDB 10.4+ (utf8mb4_unicode_ci)
-- Ekosistem : notes.ilmuna.my.id (Selaras Margo One SSO & Ilmuna Learn)
-- ==============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;

-- 1. USERS (Identik struktur dasar SSO Margo One / Ilmuna Learn)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(100) NOT NULL,
    `email` VARCHAR(160) DEFAULT NULL,
    `email_google` VARCHAR(160) DEFAULT NULL,
    `nama_lengkap` VARCHAR(180) NOT NULL,
    `jabatan` VARCHAR(120) DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `avatar` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
    `sso_subject` VARCHAR(128) DEFAULT NULL,
    `last_login_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_users_username` (`username`),
    UNIQUE KEY `uk_users_email` (`email`),
    KEY `idx_users_email_google` (`email_google`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. ROLES
CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `kode` VARCHAR(50) NOT NULL,
    `nama` VARCHAR(100) NOT NULL,
    `deskripsi` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_roles_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. USER_ROLES
CREATE TABLE IF NOT EXISTS `user_roles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `role_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_user_roles_pair` (`user_id`, `role_id`),
    CONSTRAINT `fk_ur_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ur_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. IDENTITAS_INSTANSI (Preset Kop Surat & Penandatangan PDF Resmi)
CREATE TABLE IF NOT EXISTS `identitas_instansi` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nama_instansi` VARCHAR(200) NOT NULL,
    `sub_judul_kop` VARCHAR(220) DEFAULT NULL,
    `alamat` TEXT DEFAULT NULL,
    `kontak` VARCHAR(220) DEFAULT NULL,
    `kota_ttd` VARCHAR(100) DEFAULT 'Bojonegoro',
    `logo_path` VARCHAR(255) DEFAULT NULL,
    `pimpinan_nama` VARCHAR(160) DEFAULT NULL,
    `pimpinan_jabatan` VARCHAR(140) DEFAULT 'Pimpinan Rapat',
    `pimpinan_nip` VARCHAR(80) DEFAULT NULL,
    `notulis_default_nama` VARCHAR(160) DEFAULT NULL,
    `notulis_default_jabatan` VARCHAR(140) DEFAULT 'Notulis',
    `notulis_default_nip` VARCHAR(80) DEFAULT NULL,
    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. APP_SETTINGS
CREATE TABLE IF NOT EXISTS `app_settings` (
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. NOTULEN_KATEGORI
CREATE TABLE IF NOT EXISTS `notulen_kategori` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nama_kategori` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(140) NOT NULL,
    `warna_hex` VARCHAR(16) NOT NULL DEFAULT '#0D7A87',
    `ikon_solar` VARCHAR(80) NOT NULL DEFAULT 'solar:document-text-bold',
    `deskripsi` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_kategori_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. NOTULEN_DOKUMEN (Master Notulen Rapat)
CREATE TABLE IF NOT EXISTS `notulen_dokumen` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `uuid` CHAR(36) NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `instansi_id` INT UNSIGNED DEFAULT NULL,
    `kategori_id` INT UNSIGNED DEFAULT NULL,
    `nomor_notulen` VARCHAR(80) DEFAULT NULL,
    `judul` VARCHAR(255) NOT NULL,
    `tanggal_rapat` DATE NOT NULL,
    `waktu_mulai` VARCHAR(20) DEFAULT NULL,
    `waktu_selesai` VARCHAR(20) DEFAULT NULL,
    `tempat` VARCHAR(200) DEFAULT NULL,
    `pimpinan_rapat` VARCHAR(160) DEFAULT NULL,
    `notulis` VARCHAR(160) DEFAULT NULL,
    `ringkasan_eksekutif` TEXT DEFAULT NULL,
    `keputusan_json` LONGTEXT DEFAULT NULL,
    `penutup` TEXT DEFAULT NULL,
    `has_tables` TINYINT(1) NOT NULL DEFAULT 0,
    `table_detection_reason` VARCHAR(255) DEFAULT NULL,
    `structured_json` LONGTEXT DEFAULT NULL,
    `raw_transcript` LONGTEXT DEFAULT NULL,
    `clean_transcript` LONGTEXT DEFAULT NULL,
    `status` ENUM('draft','processing','review','final','archived','failed') NOT NULL DEFAULT 'draft',
    `pdf_path` VARCHAR(255) DEFAULT NULL,
    `pdf_content_hash` VARCHAR(64) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_notulen_uuid` (`uuid`),
    KEY `idx_notulen_status` (`status`),
    KEY `idx_notulen_tanggal` (`tanggal_rapat`),
    KEY `idx_notulen_has_tables` (`has_tables`),
    CONSTRAINT `fk_nd_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_nd_instansi` FOREIGN KEY (`instansi_id`) REFERENCES `identitas_instansi` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_nd_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `notulen_kategori` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. NOTULEN_AUDIO (Berkas Rekaman Suara)
CREATE TABLE IF NOT EXISTS `notulen_audio` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notulen_id` INT UNSIGNED NOT NULL,
    `sumber` ENUM('recorder','upload') NOT NULL DEFAULT 'recorder',
    `nama_asli` VARCHAR(255) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `ukuran_byte` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `durasi_detik` INT UNSIGNED NOT NULL DEFAULT 0,
    `bahasa` VARCHAR(16) NOT NULL DEFAULT 'id',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audio_notulen` (`notulen_id`),
    CONSTRAINT `fk_na_notulen` FOREIGN KEY (`notulen_id`) REFERENCES `notulen_dokumen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. NOTULEN_TRANSKRIP_SEGMEN (Segmen Timestamp Audio)
CREATE TABLE IF NOT EXISTS `notulen_transkrip_segmen` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `audio_id` INT UNSIGNED NOT NULL,
    `urutan` INT UNSIGNED NOT NULL DEFAULT 1,
    `start_sec` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `end_sec` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `speaker_label` VARCHAR(80) DEFAULT 'Pembicara',
    `raw_text` TEXT NOT NULL,
    `clean_text` TEXT DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_segmen_audio` (`audio_id`, `urutan`),
    CONSTRAINT `fk_nts_audio` FOREIGN KEY (`audio_id`) REFERENCES `notulen_audio` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. NOTULEN_BAGIAN (Struktur Pembahasan Narasi & Poin)
CREATE TABLE IF NOT EXISTS `notulen_bagian` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notulen_id` INT UNSIGNED NOT NULL,
    `urutan` INT UNSIGNED NOT NULL DEFAULT 1,
    `tipe` VARCHAR(40) NOT NULL DEFAULT 'pembahasan',
    `judul` VARCHAR(220) NOT NULL,
    `narasi` LONGTEXT DEFAULT NULL,
    `poin_json` LONGTEXT DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_bagian_notulen` (`notulen_id`, `urutan`),
    CONSTRAINT `fk_nb_notulen` FOREIGN KEY (`notulen_id`) REFERENCES `notulen_dokumen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. NOTULEN_TABEL (Tabel Kondisional — HANYA TERISI BILA has_tables = 1)
CREATE TABLE IF NOT EXISTS `notulen_tabel` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notulen_id` INT UNSIGNED NOT NULL,
    `urutan` INT UNSIGNED NOT NULL DEFAULT 1,
    `tipe_tabel` VARCHAR(50) NOT NULL DEFAULT 'action_items',
    `judul_tabel` VARCHAR(220) NOT NULL,
    `kolom_json` LONGTEXT NOT NULL,
    `baris_json` LONGTEXT NOT NULL,
    `catatan_bawah` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_tabel_notulen` (`notulen_id`, `urutan`),
    CONSTRAINT `fk_nt_notulen` FOREIGN KEY (`notulen_id`) REFERENCES `notulen_dokumen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. NOTULEN_PESERTA (Daftar Hadir Rapat)
CREATE TABLE IF NOT EXISTS `notulen_peserta` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notulen_id` INT UNSIGNED NOT NULL,
    `nama` VARCHAR(160) NOT NULL,
    `jabatan` VARCHAR(140) DEFAULT NULL,
    `status_hadir` ENUM('hadir','izin','daring') NOT NULL DEFAULT 'hadir',
    PRIMARY KEY (`id`),
    KEY `idx_peserta_notulen` (`notulen_id`),
    CONSTRAINT `fk_np_notulen` FOREIGN KEY (`notulen_id`) REFERENCES `notulen_dokumen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. NOTULEN_REVISI (Snapshot Versi Dokumen)
CREATE TABLE IF NOT EXISTS `notulen_revisi` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notulen_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `versi_ke` INT UNSIGNED NOT NULL DEFAULT 1,
    `catatan_revisi` VARCHAR(255) DEFAULT NULL,
    `snapshot_json` LONGTEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_revisi_notulen` (`notulen_id`, `versi_ke`),
    CONSTRAINT `fk_nr_notulen` FOREIGN KEY (`notulen_id`) REFERENCES `notulen_dokumen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. NOTULEN_JOBS (Antrean Pipeline Python AI)
CREATE TABLE IF NOT EXISTS `notulen_jobs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `job_uid` CHAR(36) NOT NULL,
    `notulen_id` INT UNSIGNED NOT NULL,
    `audio_id` INT UNSIGNED DEFAULT NULL,
    `provider` VARCHAR(40) NOT NULL DEFAULT 'auto',
    `stage` ENUM('queued','transcribing','structuring','rendering_pdf','completed','failed') NOT NULL DEFAULT 'queued',
    `progress_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `input_path` VARCHAR(255) DEFAULT NULL,
    `output_json_path` VARCHAR(255) DEFAULT NULL,
    `error_message` TEXT DEFAULT NULL,
    `started_at` DATETIME DEFAULT NULL,
    `finished_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_jobs_uid` (`job_uid`),
    KEY `idx_jobs_stage` (`stage`),
    KEY `idx_jobs_notulen` (`notulen_id`),
    CONSTRAINT `fk_nj_notulen` FOREIGN KEY (`notulen_id`) REFERENCES `notulen_dokumen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. NOTULEN_SHARE_LINKS (Berbagi PDF & QR Verifikasi)
CREATE TABLE IF NOT EXISTS `notulen_share_links` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notulen_id` INT UNSIGNED NOT NULL,
    `token` VARCHAR(64) NOT NULL,
    `pin_hash` VARCHAR(255) DEFAULT NULL,
    `expires_at` DATETIME DEFAULT NULL,
    `view_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_share_token` (`token`),
    CONSTRAINT `fk_nsl_notulen` FOREIGN KEY (`notulen_id`) REFERENCES `notulen_dokumen` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. MARGO_SLO_REVOCATIONS (Pencabutan Sesi Real-Time Global Single Logout Margo One SSO)
CREATE TABLE IF NOT EXISTS `margo_slo_revocations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sso_session_id` BIGINT NULL,
    `user_id` INT NULL,
    `revoked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_slo_sid` (`sso_session_id`),
    KEY `idx_slo_uid` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- VIEW 1: Ringkasan Notulen (Untuk Daftar Data-First Cepat)
CREATE OR REPLACE VIEW `v_notulen_ringkasan` AS
SELECT
    d.id,
    d.uuid,
    d.nomor_notulen,
    d.judul,
    d.tanggal_rapat,
    d.waktu_mulai,
    d.waktu_selesai,
    d.tempat,
    d.pimpinan_rapat,
    d.notulis,
    d.has_tables,
    d.status,
    d.pdf_path,
    d.created_at,
    d.updated_at,
    k.nama_kategori,
    k.warna_hex AS kategori_warna,
    k.ikon_solar AS kategori_ikon,
    (SELECT COUNT(*) FROM notulen_audio a WHERE a.notulen_id = d.id) AS jumlah_audio,
    (SELECT COALESCE(SUM(a.durasi_detik), 0) FROM notulen_audio a WHERE a.notulen_id = d.id) AS total_durasi_detik,
    (SELECT COUNT(*) FROM notulen_tabel t WHERE t.notulen_id = d.id) AS jumlah_tabel,
    (SELECT j.stage FROM notulen_jobs j WHERE j.notulen_id = d.id ORDER BY j.id DESC LIMIT 1) AS last_job_stage,
    (SELECT j.progress_pct FROM notulen_jobs j WHERE j.notulen_id = d.id ORDER BY j.id DESC LIMIT 1) AS last_job_progress
FROM notulen_dokumen d
LEFT JOIN notulen_kategori k ON k.id = d.kategori_id;

-- VIEW 2: Monitoring Antrean Job Python Aktif
CREATE OR REPLACE VIEW `v_notulen_jobs_aktif` AS
SELECT
    j.id,
    j.job_uid,
    j.notulen_id,
    d.judul AS notulen_judul,
    j.provider,
    j.stage,
    j.progress_pct,
    j.error_message,
    j.started_at,
    j.finished_at,
    j.created_at
FROM notulen_jobs j
INNER JOIN notulen_dokumen d ON d.id = j.notulen_id
ORDER BY j.id DESC;

SET FOREIGN_KEY_CHECKS = 1;
