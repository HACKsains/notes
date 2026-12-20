# 🐍 ARCHITECTURE PYTHON PIPELINE — ILMUNA NOTES

> **Dokumen Spesifikasi Teknis Jembatan PHP Native ↔ Python 3 ↔ Chromium PDF**  
> Menjelaskan kontrak data JSON resmi (`NotulenDocumentSchema v1.0`), strategi **ASR Multi-Provider**, serta algoritma **Conditional Table Engine** (*ada data tabel → pakai tabel rapi; tidak ada data tabel → narasi & poin bersih tanpa tabel paksaan*).

---

## 1. ARSITEKTUR PIPELINE 4 TAHAP

```mermaid
flowchart LR
    A["Input Audio / Teks\n(.webm / .mp3 / .wav / .m4a)"] --> B["Stage 1: Transcriber\n(python/transcriber.py)"]
    B --> C["Stage 2: Cleaner & Structurer\n(python/notulen_structurer.py)"]
    C --> D{"Stage 3: Conditional\nTable Classifier"}
    D -->|"Data Tabular Terdeteksi\n(>=2 baris, >=2 kolom nyata)"| E["has_tables = true\nRender Narasi + Tabel Resmi"]
    D -->|"Murni Narasi / Diskusi\n(Tidak ada struktur tabel)"| F["has_tables = false\nRender Narasi & Poin Bersih\n(ZERO Tabel Paksaan)"]
    E --> G["Stage 4: Validated JSON v1.0\n-> PHP includes/notulen-pdf.php\n-> Chromium Headless A4 PDF"]
    F --> G
```

---

## 2. KONTRAK DATA JSON RESMI (`NotulenDocumentSchema v1.0`)

Setiap eksekusi `python/pipeline.py` **WAJIB** mengeluarkan berkas JSON valid UTF-8 dengan struktur baku berikut (di-validasi oleh `python/schema.py` dan dibaca langsung oleh `includes/python-bridge.php` serta `includes/notulen-pdf.php`):

```json
{
  "schema_version": "1.0",
  "generated_at": "2026-12-20T09:15:00+07:00",
  "provider": {
    "asr": "gemini|faster-whisper|openai|groq|rule",
    "structurer": "gemini|openai|rule",
    "language": "id"
  },
  "metadata": {
    "judul": "Rapat Koordinasi Persiapan Asesmen Sumatif Semester Ganjil",
    "nomor_notulen": "NOT/2026/12/001",
    "hari_tanggal": "Minggu, 20 Desember 2026",
    "waktu_mulai": "08:30 WIB",
    "waktu_selesai": "10:15 WIB",
    "tempat": "Ruang Guru SMAN 4 Bojonegoro",
    "pimpinan_rapat": "Kepala Sekolah",
    "notulis": "Syahriel Andika",
    "kategori": "Rapat Akademik",
    "peserta": [
      { "nama": "Ahmad Fauzi", "jabatan": "Waka Kurikulum" },
      { "nama": "Siti Aminah", "jabatan": "Koordinator CBT" }
    ]
  },
  "ringkasan_eksekutif": "Rapat membahas jadwal pelaksanaan Asesmen Sumatif, pembagian tugas panitia, dan kesiapan perangkat CBT.",
  "sections": [
    {
      "urutan": 1,
      "tipe": "pembukaan",
      "judul": "Pembukaan dan Arahan Pimpinan Rapat",
      "narasi": "Rapat dibuka pukul 08.30 WIB dengan penekanan pada ketertiban administrasi ujian dan kesiapan soal berbasis Kurikulum Merdeka.",
      "poin": [
        "Seluruh guru wajib mengunggah naskah soal maksimal H-5.",
        "Pengawas ruang memastikan siswa menggunakan Exam Browser resmi."
      ]
    }
  ],
  "has_tables": true,
  "table_detection_reason": "Terdeteksi 3 item tindak lanjut terstruktur lengkap dengan penanggung jawab (PIC) dan tenggat waktu.",
  "tables": [
    {
      "urutan": 1,
      "tipe_tabel": "action_items",
      "judul": "Daftar Tindak Lanjut & Pembagian Tugas",
      "kolom": ["No", "Kegiatan / Tindak Lanjut", "Penanggung Jawab", "Tenggat", "Status"],
      "baris": [
        ["1", "Finalisasi bank soal PAI Kelas X–XII", "Bapak Ahmad", "23 Desember 2026", "Terjadwal"],
        ["2", "Cetak kartu peserta ujian 4-in-1", "Ibu Siti", "24 Desember 2026", "Terjadwal"]
      ],
      "catatan_bawah": ""
    }
  ],
  "keputusan": [
    "Pelaksanaan Asesmen Sumatif dimulai tanggal 28 Desember 2026.",
    "Simulasi Exam Browser dilakukan dua hari sebelum ujian."
  ],
  "penutup": "Rapat ditutup pukul 10.15 WIB dengan bacaan hamdalah bersama.",
  "transcript": {
    "raw_text": "Ee jadi gini bapak ibu...",
    "clean_text": "Bapak Ibu sekalian, rapat hari ini membahas...",
    "duration_sec": 630,
    "segments": [
      { "start_sec": 0.0, "end_sec": 12.4, "speaker": "Pembicara 1", "text": "Assalamualaikum warahmatullahi wabarakatuh..." }
    ]
  }
}
```

### Contoh Output Saat Rapat TIDAK Mengandung Tabel (`has_tables: false`)
```json
{
  "has_tables": false,
  "table_detection_reason": "Isi rapat bersifat naratif/diskusi tanpa rincian matriks tugas, anggaran, atau jadwal multi-kolom.",
  "tables": []
}
```
Pada kondisi ini, [`includes/notulen-pdf.php`](file:///c:/laragon/www/notes/includes/notulen-pdf.php) **TIDAK MERENDER ELEMEN `<table>` ISI SAMA SEKALI** (selain tabel header metadata kop formal bila dipilih), sehingga hasil PDF menjadi dokumen narasi & poin-poin bernomor yang sangat bersih!

---

## 3. ALGORITMA CONDITIONAL TABLE ENGINE (`python/notulen_structurer.py`)

### 3.1 Tahap Pembersihan Bahasa Lisan (Indonesian Speech Normalizer)
Sebelum dianalisis strukturnya, teks transkrip dibersihkan dari kebisingan lisan:
- Menghapus *filler words* Indonesia: `eee`, `emm`, `anu`, `hmm`, `ehh`, `gitu ya`, `ya kan`, `nah jadi gini`, pengulangan kata gagap (`yang yang`, `itu itu`).
- Menormalkan kapitalisasi awal kalimat, penulisan gelar/singkatan umum (`S.Pd.`, `WIB`, `Rp`, `PDF`, `CBT`, `SOP`), dan tanda baca akhir kalimat.

### 3.2 Aturan Ketat Deteksi Tabel (Anti False-Positive)
Sebuah kandidat tabel **HANYA diterima** (`has_tables = true`) jika memenuhi **SEMUA** syarat berikut:
1. Termasuk salah satu kategori tabular nyata:
   - **`action_items` (Tindak Lanjut / Pembagian Tugas)**: minimal 2 kalimat yang memuat kombinasi *(tugas/kegiatan)* + *(PIC/penanggung jawab: "Pak/Bu/Sdr/Divisi/Sie/Tim ...")* atau *(tenggat waktu: "maksimal/deadline/tanggal/hari ...")*.
   - **`anggaran` (RAB / Keuangan)**: minimal 2 item yang memuat *(uraian barang/kegiatan)* + *(nominal rupiah: `Rp`, `ribu`, `juta`)*.
   - **`jadwal` (Rundown / Linimasa)**: minimal 2 baris berurutan yang memuat *(jam/tanggal spesifik)* + *(nama agenda/kegiatan)*.
   - **`matriks_umum` (Perbandingan / Data Terstruktur eksplisit)**: pembicara menyebutkan daftar berkolom berulang secara eksplisit (mis. "nomor satu ..., nomor dua ... dengan jumlah ...").
2. Jumlah baris data valid `>= 2`.
3. Jumlah kolom `>= 2` dan `<= 6` (menjaga keterbacaan cetak kertas A4 portrait).
4. Minimal 60% sel kolom non-nomor terisi (bukan tanda `-` kosong melulu). Jika lebih dari 40% sel kosong, kandidat tabel **ditolak otomatis** dan dikonversi kembali menjadi daftar poin biasa!

---

## 4. MATRIKS PEMILIHAN PROVIDER PYTHON (LOKAL vs CPANEL)

| Provider (`--provider`) | Kebutuhan | Cocok Untuk | Kelebihan |
| :--- | :--- | :--- | :--- |
| **`gemini`** | `GEMINI_API_KEY` + `google-genai` / `urllib` | **cPanel Shared Hosting & Lokal** | Audio langsung diproses multimodal (transkripsi + notulen + deteksi tabel 1 langkah), hemat RAM cPanel! |
| **`faster-whisper`** | Python + `faster-whisper` + `ffmpeg` | **Laragon Lokal / VPS Linux** | 100% offline/gratis, privasi penuh, akurasi tinggi untuk Bahasa Indonesia (`medium`/`large-v3`). |
| **`groq` / `openai`** | `GROQ_API_KEY` / `OPENAI_API_KEY` | **cPanel & Produksi Cepat** | Whisper Large v3 super cepat (<5 detik untuk 15 menit audio) + LLM JSON mode. |
| **`rule`** | **Python 3 Stdlib Saja (0 paket!)** | **Fallback / Pengujian Pondasi** | Berjalan instan tanpa API key dan tanpa pip install; mendukung input teks transkrip / Live Speech API dari browser! |

> [!TIP]
> **Keunggulan Hybrid Mode `browser-speech + python-rule`:**  
> Bahkan di server cPanel paling sederhana tanpa API key berbayar sekalipun, browser JS dapat menangkap teks via Web Speech API saat merekam, mengirimnya bersama file audio ke PHP, lalu Python `rule` langsung merapikan struktur narasi & tabel kondisionalnya dan mencetak PDF A4 resmi! Ketika API Key (`GEMINI_API_KEY`) atau `faster-whisper` diaktifkan, sistem otomatis naik kelas ke transkripsi audio penuh tanpa mengubah antarmuka.

---

## 5. PROTOKOL JEMBATAN PHP ↔ PYTHON (`includes/python-bridge.php`)

1. **Eksekusi Aman Tanpa Shell Injection**:
   - Menggunakan `proc_open($cmdArray, ...)` (atau argumen ter-escape `escapeshellarg` untuk PHP 7.4 fallback), melarang keras penggabungan input user langsung ke string shell.
2. **Isolasi I/O & Timeout**:
   - Input dikirim via path file tervalidasi (`storage/audio/...` atau `storage/jobs/{job_id}_input.txt`).
   - Output ditulis atomik ke `storage/jobs/{job_id}_result.json`.
   - Batas waktu eksekusi (`NOTES_PYTHON_TIMEOUT`, default `240` detik) dengan terminasi proses bersih bila melebihi batas.
3. **Logging Diagnostik**:
   - Seluruh `stderr` Python direkam ke `storage/logs/python_{date}.log` dan kolom `error_message` pada `notulen_jobs` untuk debugging cepat.
