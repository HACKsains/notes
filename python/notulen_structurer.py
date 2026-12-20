"""
Ilmuna Notes — Indonesian Speech Cleaner & Conditional Table Engine
Mengubah transkrip mentah menjadi dokumen notulen resmi yang rapi:
  - Membersihkan kata pengisi lisan (filler words) Bahasa Indonesia
  - Mendeteksi secara objektif apakah isi rapat mengandung data tabel nyata
    (Action Items / PIC+Tenggat, Anggaran/RAB, atau Jadwal/Rundown)
  - Jika ADA tabel  -> has_tables = True  + tables terstruktur rapi
  - Jika TIDAK ADA  -> has_tables = False + tables = [] (narasi & poin bersih, ZERO tabel paksaan!)
"""
from __future__ import annotations

import json
import os
import re
import urllib.request
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

from schema import now_wib_iso, validate_and_normalize_document

FILLER_PATTERNS = [
    r"\b(?:e{2,}|e+h+|e+m+|a+n+u+|h+m+m+|u+h+m+|o+h+h+)\b[,]?",
    r"\b(?:nah\s+jadi\s+gini|jadi\s+gini\s+ya|gitu\s+ya|ya\s+kan|kan\s+ya|kayak\s+gitu)\b[,]?",
    r"\b(\w+)\s+\1\b",  # kata gagap berulang: "yang yang", "untuk untuk"
]

PIC_REGEX = re.compile(
    r"\b(?:oleh|pic|penanggung\s+jawab|pj|dikerjakan|ditangani|koordinator|dikoordinir|tugas)\s*[:\-]?\s*"
    r"((?:Bapak|Ibu|Pak|Bu|Sdr\.?|Sdri\.?|Ustadz|Ustadzah|Tim|Divisi|Sie|Panitia|Waka|Bagian)\s+[A-Za-z0-9.\- ]{2,35})"
    r"|\b((?:Bapak|Ibu|Pak|Bu|Sdr\.?|Sdri\.?|Tim|Divisi|Sie|Panitia|Waka)\s+[A-Z][a-zA-Z0-9.\-]+(?:\s+[A-Z][a-zA-Z0-9.\-]+){0,2})\b",
    re.IGNORECASE,
)

DEADLINE_REGEX = re.compile(
    r"\b(?:maksimal|paling\s+lambat|deadline|tenggat|batas\s+waktu|target|sebelum|pada\s+tanggal|tanggal|hari)\s*[:\-]?\s*"
    r"((?:Senin|Selasa|Rabu|Kamis|Jumat|Jum'at|Sabtu|Minggu)?\s*,?\s*\d{1,2}\s+"
    r"(?:Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)(?:\s+\d{4})?"
    r"|H-\d+|(?:Senin|Selasa|Rabu|Kamis|Jumat|Sabtu|Minggu)(?:\s+depan|\s+ini)?|\d{1,2}[/-]\d{1,2}(?:[/-]\d{2,4})?)",
    re.IGNORECASE,
)

CURRENCY_REGEX = re.compile(
    r"(?:Rp\.?\s*[\d.,]+(?:\s*(?:ribu|juta|rb|jt))?|\b\d+(?:[.,]\d+)?\s*(?:juta|ribu)\s*(?:rupiah)?\b)",
    re.IGNORECASE,
)

TIME_AGENDA_REGEX = re.compile(
    r"\b(?:pukul|jam)?\s*(\d{1,2}[.:]\d{2}(?:\s*(?:[-–]|s\.?d\.?|sampai)\s*\d{1,2}[.:]\d{2})?(?:\s*WIB|WITA|WIT)?)\b",
    re.IGNORECASE,
)

DECISION_KEYWORDS = (
    "disepakati",
    "diputuskan",
    "keputusan",
    "menetapkan",
    "wajib",
    "disetujui",
    "mulai berlaku",
)


def clean_indonesian_speech(raw_text: str) -> str:
    """Membersihkan filler words, spasi ganda, dan merapikan kapitalisasi kalimat."""
    text = (raw_text or "").replace("\r\n", "\n").replace("\r", "\n").strip()
    if not text:
        return ""

    for pat in FILLER_PATTERNS:
        text = re.sub(pat, lambda m: m.group(1) if m.lastindex else "", text, flags=re.IGNORECASE)

    lines = []
    for line in text.split("\n"):
        cleaned = re.sub(r"\s+", " ", line).strip(" ,;-")
        if not cleaned:
            continue
        cleaned = re.sub(r"\s+([.,;:?!])", r"\1", cleaned)
        cleaned = cleaned[0].upper() + cleaned[1:]
        if cleaned[-1] not in ".!?":
            cleaned += "."
        lines.append(cleaned)

    return "\n".join(lines)


def split_sentences(clean_text: str) -> List[str]:
    if not clean_text:
        return []
    chunks: List[str] = []
    for line in clean_text.split("\n"):
        # Lindungi titik di singkatan umum (S.Pd., Rp., Dr., H., jam 08.30)
        protected = re.sub(r"\b(Rp|Dr|Drs|Ir|Prof|S\.Pd|M\.Pd|Sdr|Sdri|No)\.", r"\1<DOT>", line)
        protected = re.sub(r"(\d)\.(\d)", r"\1<DOT>\2", protected)
        for sent in re.split(r"(?<=[.!?])\s+", protected):
            s = sent.replace("<DOT>", ".").strip()
            if len(s) >= 8:
                chunks.append(s)
    return chunks


def _extract_action_items_table(sentences: List[str]) -> Optional[Dict[str, Any]]:
    rows: List[List[str]] = []
    task_verbs = (
        "menyiapkan", "membuat", "menyusun", "mengumpulkan", "mengunggah", "mencetak",
        "mengkoordinir", "menghubungi", "mengirim", "mengecek", "bertugas", "tanggung jawab",
        "pic", "tindak lanjut", "deadline", "paling lambat", "maksimal", "selesai",
    )
    for sent in sentences:
        low = sent.lower()
        pic_m = PIC_REGEX.search(sent)
        dl_m = DEADLINE_REGEX.search(sent)
        has_task_verb = any(v in low for v in task_verbs)
        if pic_m and (dl_m or has_task_verb):
            pic = (pic_m.group(1) or pic_m.group(2) or "-").strip(" ,.")
            deadline = dl_m.group(1).strip(" ,.") if dl_m else "Sesuai Jadwal"
            kegiatan = sent
            # Ringkas kalimat kegiatan agar rapi sebagai isi kolom
            kegiatan = re.sub(r"^\d+[.)]\s*", "", kegiatan).strip()
            rows.append([str(len(rows) + 1), kegiatan, pic, deadline, "Terjadwal"])

    if len(rows) >= 2:
        return {
            "urutan": 1,
            "tipe_tabel": "action_items",
            "judul": "Matriks Tindak Lanjut & Pembagian Tugas",
            "kolom": ["No", "Kegiatan / Tindak Lanjut", "Penanggung Jawab (PIC)", "Tenggat", "Status"],
            "baris": rows,
            "catatan_bawah": "Disarikan otomatis dari pembagian tugas dan tenggat waktu dalam rekaman rapat.",
        }
    return None


def _extract_budget_table(sentences: List[str]) -> Optional[Dict[str, Any]]:
    rows: List[List[str]] = []
    for sent in sentences:
        curr_m = CURRENCY_REGEX.search(sent)
        if not curr_m:
            continue
        nominal = curr_m.group(0).strip()
        uraian = CURRENCY_REGEX.sub("", sent).strip(" ,.:;-")
        uraian = re.sub(r"\b(?:sebesar|senilai|anggaran|biaya|total|dengan\s+biaya)\b", "", uraian, flags=re.IGNORECASE)
        uraian = re.sub(r"\s+", " ", uraian).strip(" ,.:;-")
        if not uraian:
            uraian = sent
        uraian = uraian[0].upper() + uraian[1:]
        rows.append([str(len(rows) + 1), uraian, nominal, "Hasil Rapat"])

    if len(rows) >= 2:
        return {
            "urutan": 1,
            "tipe_tabel": "anggaran",
            "judul": "Rincian Anggaran / Rencana Biaya Rapat",
            "kolom": ["No", "Uraian Item / Kebutuhan", "Estimasi Nominal", "Keterangan"],
            "baris": rows,
            "catatan_bawah": "Nominal dicatat sesuai penyebutan pada rekaman suara rapat.",
        }
    return None


def _extract_schedule_table(sentences: List[str]) -> Optional[Dict[str, Any]]:
    rows: List[List[str]] = []
    for sent in sentences:
        tm = TIME_AGENDA_REGEX.search(sent)
        if not tm:
            continue
        waktu = tm.group(1).strip()
        kegiatan = TIME_AGENDA_REGEX.sub("", sent).strip(" ,.:;-")
        kegiatan = re.sub(r"^(?:pukul|jam|pada)\s+", "", kegiatan, flags=re.IGNORECASE).strip(" ,.:;-")
        if len(kegiatan) < 5:
            continue
        kegiatan = kegiatan[0].upper() + kegiatan[1:]
        rows.append([str(len(rows) + 1), waktu, kegiatan])

    if len(rows) >= 2:
        return {
            "urutan": 1,
            "tipe_tabel": "jadwal",
            "judul": "Susunan Jadwal / Linimasa Kegiatan",
            "kolom": ["No", "Waktu", "Agenda / Kegiatan"],
            "baris": rows,
            "catatan_bawah": "",
        }
    return None


def structure_with_gemini_llm(
    clean_text: str,
    raw_text: str,
    metadata: Dict[str, Any],
    transcript_meta: Dict[str, Any],
) -> Optional[Dict[str, Any]]:
    api_key = os.getenv("GEMINI_API_KEY", "").strip()
    if not api_key:
        return None

    model = os.getenv("GEMINI_MODEL", "gemini-2.5-flash").strip()
    prompt_file = Path(__file__).parent / "prompts" / "notulen_system_prompt.txt"
    sys_prompt = prompt_file.read_text(encoding="utf-8") if prompt_file.is_file() else ""

    user_prompt = (
        f"Metadata rapat awal (gunakan jika tidak disebutkan lain dalam transkrip): {json.dumps(metadata, ensure_ascii=False)}\n\n"
        "Susun JSON dengan kunci tepat: metadata, ringkasan_eksekutif, sections (array {urutan, tipe, judul, narasi, poin}), "
        "has_tables (boolean), table_detection_reason (string), tables (array {urutan, tipe_tabel, judul, kolom, baris, catatan_bawah} — KOSONGKAN [] jika tidak ada data tabular nyata!), "
        "keputusan (array string), penutup (string).\n\n"
        f"TRANSKRIP RAPAT:\n{clean_text}"
    )

    payload = {
        "system_instruction": {"parts": [{"text": sys_prompt}]},
        "contents": [{"parts": [{"text": user_prompt}]}],
        "generationConfig": {
            "temperature": 0.2,
            "responseMimeType": "application/json",
        },
    }
    url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={api_key}"
    req = urllib.request.Request(
        url,
        data=json.dumps(payload).encode("utf-8"),
        headers={"Content-Type": "application/json"},
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=120) as resp:
        data = json.loads(resp.read().decode("utf-8"))

    parts = data.get("candidates", [{}])[0].get("content", {}).get("parts", [])
    raw_json = "".join(str(p.get("text", "")) for p in parts).strip()
    parsed = json.loads(raw_json)
    if not isinstance(parsed, dict):
        return None

    merged_meta = dict(metadata)
    if isinstance(parsed.get("metadata"), dict):
        for k, v in parsed["metadata"].items():
            if v and (not merged_meta.get(k) or k == "peserta"):
                merged_meta[k] = v

    parsed["metadata"] = merged_meta
    parsed["provider"] = {
        "asr": transcript_meta.get("provider", "gemini"),
        "structurer": "gemini",
        "language": "id",
    }
    parsed["transcript"] = {
        "raw_text": raw_text,
        "clean_text": clean_text,
        "duration_sec": transcript_meta.get("duration_sec", 0),
        "segments": transcript_meta.get("segments", []),
    }
    return validate_and_normalize_document(parsed)


def structure_with_rules(
    raw_text: str,
    metadata: Dict[str, Any],
    transcript_meta: Dict[str, Any],
) -> Dict[str, Any]:
    """
    Mesin perapi & Conditional Table Engine berbasis Python murni (0 dependensi eksternal).
    Otomatis mendeteksi tabel RAB/Anggaran, Action Items (PIC+Tenggat), atau Jadwal;
    jika tidak ditemukan, output tetap bersih dalam bentuk narasi & poin tanpa tabel paksaan.
    """
    clean_text = clean_indonesian_speech(raw_text)
    sentences = split_sentences(clean_text)

    tables: List[Dict[str, Any]] = []
    reasons: List[str] = []

    budget_tbl = _extract_budget_table(sentences)
    if budget_tbl:
        tables.append(budget_tbl)
        reasons.append(f"rincian anggaran ({len(budget_tbl['baris'])} item)")

    action_tbl = _extract_action_items_table(sentences)
    if action_tbl:
        tables.append(action_tbl)
        reasons.append(f"matriks tindak lanjut/PIC ({len(action_tbl['baris'])} tugas)")

    sched_tbl = _extract_schedule_table(sentences)
    if sched_tbl and not action_tbl:
        tables.append(sched_tbl)
        reasons.append(f"susunan jadwal ({len(sched_tbl['baris'])} agenda)")

    keputusan: List[str] = []
    narrative_points: List[str] = []
    for sent in sentences:
        low = sent.lower()
        if any(kw in low for kw in DECISION_KEYWORDS):
            keputusan.append(sent)
        else:
            narrative_points.append(sent)

    ringkasan = " ".join(sentences[:2]) if sentences else "Belum ada isi transkrip yang tercatat."
    sections: List[Dict[str, Any]] = []

    if narrative_points:
        opening_narasi = narrative_points[0]
        body_poin = narrative_points[1:] if len(narrative_points) > 1 else []
        sections.append(
            {
                "urutan": 1,
                "tipe": "pembahasan",
                "judul": "Pokok Pembahasan Rapat",
                "narasi": opening_narasi,
                "poin": body_poin,
            }
        )
    elif sentences:
        sections.append(
            {
                "urutan": 1,
                "tipe": "pembahasan",
                "judul": "Pokok Pembahasan Rapat",
                "narasi": ringkasan,
                "poin": [],
            }
        )

    has_tables = len(tables) > 0
    reason_text = (
        "Terdeteksi data tabular nyata: " + ", ".join(reasons) + "."
        if has_tables
        else "Tidak ditemukan data tabular (matriks tugas/PIC, anggaran, atau jadwal); notulen dirapikan dalam format narasi & poin tanpa tabel."
    )

    doc = {
        "schema_version": "1.0",
        "generated_at": now_wib_iso(),
        "provider": {
            "asr": transcript_meta.get("provider", "rule"),
            "structurer": "rule",
            "language": "id",
        },
        "metadata": metadata,
        "ringkasan_eksekutif": ringkasan,
        "sections": sections,
        "has_tables": has_tables,
        "table_detection_reason": reason_text,
        "tables": tables,
        "keputusan": keputusan,
        "penutup": "Demikian notulen rapat ini disusun secara rapi sebagai dokumen resmi untuk diketahui dan ditindaklanjuti bersama.",
        "transcript": {
            "raw_text": raw_text,
            "clean_text": clean_text,
            "duration_sec": transcript_meta.get("duration_sec", 0),
            "segments": transcript_meta.get("segments", []),
        },
    }
    return validate_and_normalize_document(doc)


def build_notulen_document(
    raw_text: str,
    metadata: Dict[str, Any],
    transcript_meta: Dict[str, Any],
    llm_provider: str = "auto",
) -> Dict[str, Any]:
    clean_text = clean_indonesian_speech(raw_text)
    chosen = (llm_provider or "auto").lower().strip()
    if chosen in ("auto", "gemini") and os.getenv("GEMINI_API_KEY", "").strip():
        try:
            llm_doc = structure_with_gemini_llm(clean_text, raw_text, metadata, transcript_meta)
            if llm_doc is not None:
                return llm_doc
        except Exception:
            if chosen == "gemini":
                raise
    return structure_with_rules(raw_text, metadata, transcript_meta)
