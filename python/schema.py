"""
Ilmuna Notes — Kontrak & Validator Skema JSON (NotulenDocumentSchema v1.0)
Memastikan hasil Python 100% konsisten dibaca oleh PHP Native & PDF Renderer,
serta membuang paksa tabel kosong/tidak valid (anti tabel paksaan).
"""
from __future__ import annotations

from datetime import datetime, timezone, timedelta
from typing import Any, Dict, List

WIB = timezone(timedelta(hours=7))


def now_wib_iso() -> str:
    return datetime.now(WIB).isoformat(timespec="seconds")


def sanitize_tables(raw_tables: Any) -> List[Dict[str, Any]]:
    """
    Validasi ketat aturan tabel kondisional:
    - Wajib >= 2 kolom dan <= 6 kolom (aman cetak A4 portrait)
    - Wajib >= 2 baris data valid
    - Minimal 60% sel non-nomor harus terisi (bukan '-', '', 'N/A')
    """
    if not isinstance(raw_tables, list):
        return []

    valid_tables: List[Dict[str, Any]] = []
    for idx, tbl in enumerate(raw_tables, start=1):
        if not isinstance(tbl, dict):
            continue
        kolom = [str(c).strip() for c in (tbl.get("kolom") or []) if str(c).strip()]
        if len(kolom) < 2 or len(kolom) > 6:
            continue

        raw_rows = tbl.get("baris") or []
        if not isinstance(raw_rows, list) or len(raw_rows) < 2:
            continue

        clean_rows: List[List[str]] = []
        non_empty_cells = 0
        total_content_cells = 0
        has_no_col = kolom[0].lower() in ("no", "no.", "#")

        for r_idx, row in enumerate(raw_rows, start=1):
            if not isinstance(row, list):
                continue
            padded = [str(cell).strip() for cell in row[: len(kolom)]]
            while len(padded) < len(kolom):
                padded.append("-")
            if has_no_col and (not padded[0] or padded[0] == "-"):
                padded[0] = str(r_idx)

            content_slice = padded[1:] if has_no_col else padded
            row_filled = sum(1 for v in content_slice if v and v not in ("-", "—", "N/A", "n/a"))
            if row_filled == 0:
                continue
            non_empty_cells += row_filled
            total_content_cells += len(content_slice)
            clean_rows.append(padded)

        if len(clean_rows) < 2 or total_content_cells == 0:
            continue

        fill_ratio = non_empty_cells / total_content_cells
        if fill_ratio < 0.60:
            continue

        valid_tables.append(
            {
                "urutan": len(valid_tables) + 1,
                "tipe_tabel": str(tbl.get("tipe_tabel") or "matriks_umum").strip(),
                "judul": str(tbl.get("judul") or f"Tabel Data {idx}").strip(),
                "kolom": kolom,
                "baris": clean_rows,
                "catatan_bawah": str(tbl.get("catatan_bawah") or "").strip(),
            }
        )

    return valid_tables


def validate_and_normalize_document(doc: Dict[str, Any]) -> Dict[str, Any]:
    """Menormalisasi hasil pipeline menjadi kontrak NotulenDocumentSchema v1.0 yang pasti aman."""
    meta = doc.get("metadata") if isinstance(doc.get("metadata"), dict) else {}
    provider = doc.get("provider") if isinstance(doc.get("provider"), dict) else {}
    transcript = doc.get("transcript") if isinstance(doc.get("transcript"), dict) else {}

    clean_tables = sanitize_tables(doc.get("tables"))
    has_tables = len(clean_tables) > 0

    raw_sections = doc.get("sections") if isinstance(doc.get("sections"), list) else []
    clean_sections: List[Dict[str, Any]] = []
    for idx, sec in enumerate(raw_sections, start=1):
        if not isinstance(sec, dict):
            continue
        judul = str(sec.get("judul") or f"Pembahasan {idx}").strip()
        narasi = str(sec.get("narasi") or "").strip()
        poin = [str(p).strip() for p in (sec.get("poin") or []) if str(p).strip()]
        if not narasi and not poin:
            continue
        clean_sections.append(
            {
                "urutan": len(clean_sections) + 1,
                "tipe": str(sec.get("tipe") or "pembahasan").strip(),
                "judul": judul,
                "narasi": narasi,
                "poin": poin,
            }
        )

    keputusan = [str(k).strip() for k in (doc.get("keputusan") or []) if str(k).strip()]
    peserta_raw = meta.get("peserta") if isinstance(meta.get("peserta"), list) else []
    peserta: List[Dict[str, str]] = []
    for p in peserta_raw:
        if isinstance(p, dict) and str(p.get("nama") or "").strip():
            peserta.append(
                {
                    "nama": str(p.get("nama")).strip(),
                    "jabatan": str(p.get("jabatan") or "Peserta").strip(),
                }
            )
        elif isinstance(p, str) and p.strip():
            peserta.append({"nama": p.strip(), "jabatan": "Peserta"})

    reason = str(doc.get("table_detection_reason") or "").strip()
    if has_tables and not reason:
        reason = f"Terdeteksi {len(clean_tables)} tabel data terstruktur yang valid pada isi rapat."
    elif not has_tables:
        reason = (
            reason
            if reason and "tidak" in reason.lower()
            else "Isi rapat bersifat naratif/diskusi tanpa struktur tabel multi-kolom; dirapikan dalam narasi & poin bersih."
        )

    return {
        "schema_version": "1.0",
        "generated_at": str(doc.get("generated_at") or now_wib_iso()),
        "provider": {
            "asr": str(provider.get("asr") or "rule"),
            "structurer": str(provider.get("structurer") or "rule"),
            "language": str(provider.get("language") or "id"),
        },
        "metadata": {
            "judul": str(meta.get("judul") or "Notulen Rapat").strip(),
            "nomor_notulen": str(meta.get("nomor_notulen") or "").strip(),
            "hari_tanggal": str(meta.get("hari_tanggal") or "").strip(),
            "waktu_mulai": str(meta.get("waktu_mulai") or "").strip(),
            "waktu_selesai": str(meta.get("waktu_selesai") or "").strip(),
            "tempat": str(meta.get("tempat") or "-").strip(),
            "pimpinan_rapat": str(meta.get("pimpinan_rapat") or "Pimpinan Rapat").strip(),
            "notulis": str(meta.get("notulis") or "Notulis").strip(),
            "kategori": str(meta.get("kategori") or "Rapat Umum").strip(),
            "peserta": peserta,
        },
        "ringkasan_eksekutif": str(doc.get("ringkasan_eksekutif") or "").strip(),
        "sections": clean_sections,
        "has_tables": has_tables,
        "table_detection_reason": reason,
        "tables": clean_tables,
        "keputusan": keputusan,
        "penutup": str(doc.get("penutup") or "Demikian notulen rapat ini disusun sebagai dokumentasi resmi untuk ditindaklanjuti sebagaimana mestinya.").strip(),
        "transcript": {
            "raw_text": str(transcript.get("raw_text") or "").strip(),
            "clean_text": str(transcript.get("clean_text") or "").strip(),
            "duration_sec": float(transcript.get("duration_sec") or 0),
            "segments": transcript.get("segments") if isinstance(transcript.get("segments"), list) else [],
        },
    }
