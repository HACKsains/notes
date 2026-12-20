# 📋 IMPLEMENTATION PLAN — ILMUNA NOTES (VOICE-TO-NOTULEN → PDF OTOMATIS)

> **Target Folder:** `c:\laragon\www\notes` (Produksi: `https://notes.ilmuna.my.id`)  
> **Stack Hybrid:** PHP Native (PDO Singleton) + Python 3 (AI Audio & Conditional Table Engine) + Vanilla ES6 JS (`MediaRecorder` + `window.Ilmuna`) + Chromium Headless PDF  
> **Standar Acuan Visual & Arsitektur:** 100% Identik [`learn/README.md`](file:///c:/laragon/www/learn/README.md) (Lumina Gold & Sentuhan Nusantara, Data-First Zero Title, Zero Page Reload, Solar Icons, Guardian Dome WAF, Margo One SSO Ready)

---

## 🎯 RINGKASAN TUJUAN PRODUK

Membangun aplikasi web notulensi rapat otomatis yang memungkinkan notulis/guru/admin:
1. **Merekam suara rapat langsung** dari mikrofon laptop/HP (atau mengunggah berkas rekaman audio `.webm/.mp3/.wav/.m4a/.ogg`).
2. **Menjalankan pipeline Python otomatis** untuk transkripsi Bahasa Indonesia, pembersihan kalimat lisan (*filler words* seperti *"eee"*, *"anu"*, *"hmm"*), dan penataan struktur notulen resmi sesuai EYD.
3. **Menerapkan Deteksi Tabel Kondisional Cerdas**:
   - **Ada data tabel nyata** (daftar tugas + PIC + tenggat, rincian anggaran/RAB, jadwal/timeline, atau matriks keputusan) → **otomatis dirender menjadi Tabel Rapi**.
   - **Tidak ada data tabel** (murni narasi, arahan, sambutan, diskusi konseptual) → **TIDAK dipaksa jadi tabel**; tetap dirapikan dalam bentuk sub-judul, paragraf bersih, dan poin-poin bernomor.
4. **Mengekspor langsung ke PDF A4 Resmi** ber-kop instansi, metadata rapat, tanda tangan pimpinan & notulis, serta QR verifikasi dokumen — siap cetak & bagikan.

---

## 🗺️ PETA JALAN IMPLEMENTASI (FASE 0 S/D FASE 6)

### ✅ FASE 0 — PONDASI ARSITEKTUR, DOKUMENTASI & SKELETON *(Dikerjakan Saat Ini)*
**Tujuan:** Menyiapkan seluruh struktur direktori, cetak biru, aset UI 1:1 dari `learn`, skema database, core PHP, skeleton pipeline Python yang bisa dijalankan, dan halaman utama Data-First.

| Status | Deliverable / Berkas | Deskripsi |
| :---: | :--- | :--- |
| `[x]` | `README.md` | Single Source of Truth lengkap (11 Bab, identik format `learn/README.md`). |
| `[x]` | `IMPLEMENTATION_PLAN.md` | Rencana kerja bertahap Fase 0–6 beserta kriteria verifikasi. |
| `[x]` | `ARCHITECTURE_PYTHON_PIPELINE.md` | Kontrak JSON `NotulenDocumentSchema v1.0`, algoritma tabel kondisional & ASR. |
| `[x]` | `assets/*` & `includes/{modal,calendar,table,headless-pdf}*` | Salinan 1:1 aset Tema Lumina Gold, `alert.js`, `gunungan.png`, dan template universal dari `learn`. |
| `[x]` | `skema-notes.sql`, `config.php`, `database.php`, `auth.php`, `.htaccess`, `.env.example`, `manifest.json` | Fondasi SSOT PHP Native, auto-migration 15 tabel & 2 views, `Permissions-Policy: microphone=(self)`. |
| `[x]` | `python/{requirements.txt,schema.py,transcriber.py,notulen_structurer.py,pipeline.py}` | Pondasi mesin Python 3 yang sudah dapat mengeksekusi transkripsi/perapian & deteksi tabel kondisional via CLI. |
| `[x]` | `includes/{header.php,footer.php,python-bridge.php,notulen-pdf.php}` | Shell UI Nusantara, jembatan aman PHP→Python (`proc_open`), dan template cetak PDF A4 kondisional. |
| `[x]` | `assets/css/notes-app.css`, `assets/js/voice-recorder.js`, `index.php`, `api/health.php` | Beranda Data-First Zero Title, perekam suara + waveform, serta endpoint cek kesehatan sistem. |

---

### 🔜 FASE 1 — STUDIO REKAM SUARA & MANAJEMEN UPLOAD AUDIO (JS + PHP)
**Tujuan:** Menyempurnakan perekaman audio jangka panjang (rapat 5–120 menit) dan penerimaan file audio di sisi server dengan keamanan ketat.

- [ ] **`assets/js/voice-recorder.js` (Produksi)**:
  - Dukungan penuh `MediaRecorder` (`audio/webm;codecs=opus` di Chrome/Edge/Firefox Android & Desktop, fallback `audio/mp4` di Safari iOS).
  - Visualisasi spektrum gelombang suara (`AudioContext` + `AnalyserNode` di `<canvas>`) + indikator level dB mikrofon + timer `HH:MM:SS`.
  - Tombol **Rekam**, **Jeda/Lanjut**, **Ulangi**, **Putar Pratinjau**, dan **Simpan & Proses Otomatis**.
  - **Auto-Backup IndexedDB**: Menyimpan potongan audio (*chunks* tiap 10 detik) ke IndexedDB browser agar rekaman rapat 1 jam tidak hilang jika baterai habis atau tab tidak sengaja tertutup.
  - **Pratinjau Live Transcript Opsional** (Web Speech API `id-ID`) saat merekam untuk umpan balik visual cepat.
- [ ] **`api/audio-upload.php`**:
  - Menerima upload rekaman langsung maupun unggahan file eksternal (`.webm`, `.mp3`, `.wav`, `.m4a`, `.ogg`, `.flac`), dukungan chunked upload untuk file > 20 MB.
  - Validasi ketat ukuran maks (`128 MB`), ekstensi, dan **magic-byte header** (mencegah upload file berbahaya).
  - Simpan ke `storage/audio/YYYY/MM/{uuid}.{ext}` (di luar akses HTTP langsung), buat record `notulen_dokumen`, `notulen_audio`, dan `notulen_jobs`.
- [ ] **Verifikasi Fase 1**:
  - Uji rekam 30 detik dari mikrofon browser di desktop & mobile `390px`, jeda/lanjut, unggah ke server, dan pastikan file audio tersimpan valid serta bisa diputar ulang via endpoint streaming terotorisasi (`api/audio-stream.php`).

---

### 🔜 FASE 2 — PIPELINE PYTHON AI ASR & CONDITIONAL TABLE STRUCTURER
**Tujuan:** Menghubungkan `api/notulen.php` + `includes/python-bridge.php` ke mesin Python penuh untuk transkripsi suara akurat dan penataan notulen adaptif.

- [ ] **Mode Provider ASR & Structurer Terintegrasi**:
  1. **Mode Cloud Multimodal (`gemini`) — Rekomendasi Utama cPanel**: Kirim audio langsung ke Gemini Audio API dengan *Structured Output JSON* sesuai `NotulenDocumentSchema v1.0` + prompt sistem ketat anti-halusinasi & aturan tabel kondisional.
  2. **Mode Hybrid Cepat (`groq` / `openai`)**: Whisper Large v3 API untuk transkripsi ultra-cepat Bahasa Indonesia + LLM Structurer.
  3. **Mode Lokal / Offline (`faster-whisper` + `ollama` / `rule`)**: Berjalan 100% lokal di komputer/VPS tanpa biaya API.
  4. **Mode Fallback Tanpa API Key (`rule`)**: Mesin heuristik Python murni untuk merapikan teks transkrip/live-caption menjadi notulen & tabel kondisional secara instan (sudah bekerja sejak Fase 0!).
- [ ] **Background Worker & Differential Status Polling**:
  - PHP memicu worker Python di latar belakang (non-blocking pada Linux/Windows) dan menyimpan progres per tahap ke `notulen_jobs` (`10%` upload → `40%` transkripsi → `75%` perapian & analisis tabel → `95%` render PDF → `100%` selesai).
  - Frontend melakukan polling ringan hanya pada baris job aktif (Zero Flicker, Differential Patch).
- [ ] **Verifikasi Fase 2**:
  - Uji 3 sampel audio nyata Bahasa Indonesia:
    1. Rapat pembagian panitia/tugas (ada PIC & deadline) → hasil `has_tables: true`, tabel Action Items akurat.
    2. Rapat anggaran kegiatan (ada nominal Rp & item) → hasil `has_tables: true`, tabel RAB rapi + total otomatis.
    3. Rapat tausiyah/arahan/evaluasi naratif (tanpa daftar tugas/angka tabular) → hasil `has_tables: false`, 0 tabel paksaan, narasi & poin bersih.

---

### 🔜 FASE 3 — EDITOR NOTULEN INTERAKTIF & SPLIT PREVIEW A4
**Tujuan:** Memungkinkan notulis meninjau, mengoreksi cepat, menambah/menghapus tabel secara manual bila diinginkan, dan memutar ulang segmen audio tepat di menit terkait.

- [ ] **`dashboard/editor.php` & `assets/js/notes-editor.js`**:
  - Tata letak 2 kolom di desktop (Kiri: Editor Struktur + Audio Player ber-timestamp segmen; Kanan: Live Preview Kertas A4 identik hasil PDF). Di mobile (`<= 768px`) menjadi tab switcher `Editor` / `Pratinjau A4`.
  - Fitur **Sunting Metadata Rapat**, **Sunting Ringkasan & Bagian Pembahasan**, **Toggle Tabel Kondisional** (bisa tambah baris/kolom, ubah urutan, atau hapus tabel jika tidak diperlukan), serta **Daftar Peserta & Tanda Tangan**.
  - **Auto-Save Debounced (1.5 detik)** ke `api/notulen.php` + riwayat versi otomatis ke `notulen_revisi`.
  - Tombol **"Rapikan Ulang dengan AI"** (re-structure tanpa perlu transkripsi ulang dari nol).

---

### 🔜 FASE 4 — GENERATOR PDF RESMI A4, KOP INSTANSI & QR VERIFIKASI
**Tujuan:** Menghasilkan PDF notulen setara dokumen resmi sekretariat sekolah/organisasi dalam 2–4 detik.

- [ ] **`api/pdf-export.php` & Penyempurnaan `includes/notulen-pdf.php`**:
  - Dukungan kop instansi dari tabel `identitas_instansi` (logo sekolah/organisasi, nama instansi, alamat, kontak, garis ganda resmi).
  - Penomoran halaman otomatis (`Halaman X dari Y`), aturan `thead { display: table-header-group; }` agar header tabel ikut berulang bila tabel panjang melewati batas halaman A4, dan `break-inside: avoid` pada blok tanda tangan.
  - Penyematan gambar scan TTD PNG transparan (opsional) + QR Code verifikasi keaslian notulen (`qrcode_engine.php` dapat diadopsi dari `learn`).
  - Cache PDF pintar berdasarkan hash konten (`content_hash`): jika dokumen belum diubah, unduhan berikutnya instan (< 50 ms) tanpa render ulang Chrome!

---

### 🔜 FASE 5 — KATEGORI, KOP INSTANSI, SHARE LINK & INTEGRASI MARGO ONE SSO
**Tujuan:** Menyatukan pengalaman pengguna dengan ekosistem `ilmuna.my.id`.

- [ ] **Manajemen Kop & Penandatangan** (Tab di `index.php`): Unggah logo kop, simpan preset beberapa instansi/organisasi (mis. SMAN 4 Bojonegoro, BEM/HMJ, Panitia Kegiatan) agar 1 akun bisa mencetak notulen untuk beragam instansi.
- [ ] **Share Link Aman (`notulen_share_links`)**: Bagikan tautan baca/unduh PDF kepada peserta rapat (opsi publik, pakai PIN, atau kadaluarsa otomatis) + QR Code siap scan di layar proyektor saat rapat selesai!
- [x] **Integrasi Margo One SSO (`login.php`, `sso-callback.php`, `sso-logout-webhook.php`, `logout.php`, `sdk/ilmuna-sso-client.php`)**: Login 1-klik dengan akun `margo-one.ilmuna.my.id` (dan lokal `http://localhost/SSO`), JIT User Provisioning, Global Single Logout (`margo_slo_revocations`), serta registrasi klien `ilmuna-notes` di `SSO/includes/sso-security.php` & `SSO/gateway.php` **sudah terhubung aktif**!

---

### 🔜 FASE 6 — HARDENING PRODUKSI (CPANEL + GUARDIAN DOME) & QA MENYELURUH
**Tujuan:** Memastikan aplikasi stabil, cepat, aman, dan lulus uji di semua ukuran layar.

- [ ] Uji keamanan: CSRF token semua POST, validasi MIME/magic-byte audio, sanitasi argumen Python CLI, blokir akses langsung ke `storage/` dan `python/` via `.htaccess`.
- [ ] Uji kompatibilitas PHP 7.4 (`ea-php74`) & PHP 8.2/8.3 (`php -l` seluruh berkas).
- [ ] Uji responsivitas mobile (`360px`, `390px`, `430px`, `768px`, `1280px`) — Zero horizontal overflow & touch target >= 44px.
- [ ] Uji pembersihan otomatis file audio sementara & log lama via cron/opportunistic cleaner.

---

## 📊 MATRIKS KEBUTUHAN LINGKUNGAN & RISIKO

| Area | Tantangan | Mitigasi Arsitektur |
| :--- | :--- | :--- |
| **cPanel Tanpa GPU** | Whisper lokal berat di CPU shared hosting | Gunakan arsitektur multi-provider (`gemini` / `groq` API di cPanel, `faster-whisper` di lokal/VPS). |
| **Audio Rapat Panjang (>30 mnt)** | Timeout HTTP PHP atau ukuran file besar | Chunked upload JS, timeout 300s di `.htaccess`, background job `notulen_jobs` + polling ringan. |
| **Tabel Palsu / Berantakan** | AI sering memaksa semua teks jadi tabel | Sistem 2-tahap validasi (`schema.py` + `notulen_structurer.py`): tabel **hanya lolos** jika memenuhi syarat struktur kolom & baris nyata (`>= 2 baris`, kolom konsisten). |
| **Guardian Dome WAF Interstitial** | Upload blob audio & unduh PDF bisa terganggu HTML scan | Pengecualian `auto_prepend_file` pada endpoint `api/audio-upload.php` & `api/pdf-export.php` (tetap validasi auth & CSRF di PHP). |
| **Browser iOS Safari** | Safari tidak selalu mendukung `audio/webm` | Auto-deteksi `MediaRecorder.isTypeSupported()` dengan prioritas `audio/webm;codecs=opus` → `audio/webm` → `audio/mp4` → `audio/ogg`. |
